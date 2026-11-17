<?php

namespace Tests\Feature\Studies;

use Illuminate\Support\Facades\DB;
use Tests\Concerns\ActsOnStudies;
use Tests\Concerns\BuildsCompany;
use Tests\Concerns\BuildsStreamPages;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  FinVero NBFS — The Sukuk page, "Purchase" tab (Save, Calculate)
//  Location: tests/Feature/Studies/SukukPurchasePageTest.php
//
//  Example: the company buys Sukuk of 1,000,000 in January 2026. Distribution rate 12 % a year, 12 months,
//  paid quarterly, bought at 100 %. ECL 1 %, custody fee 0.12 % a year.
//
//  Business rules proven here:
//   • Income of a month = face value × rate × days of the month / 360
//   • Cash is received on payment months only (the months before are accrued)
//   • The portfolio is outstanding during the 12 months and the face value returns at maturity
//   • ECL reserve = rate × outstanding portfolio; the provision is the monthly change (released at maturity)
//   • Bought at a DISCOUNT (below 100 %) the difference is extra income; at a PREMIUM it is a cost
//   • The page opens (it reads the General Assumptions) and the section status follows Save / Calculate
// ══════════════════════════════════════════════════════════════════
class SukukPurchasePageTest extends TestCase
{
    use ActsOnStudies;
    use BuildsCompany;
    use BuildsStreamPages;

    private function amounts(array $byMonth = [0 => 1000000], int $count = 24): array
    {
        $out = array_fill(0, $count, 0);
        foreach ($byMonth as $i => $v) {
            $out[$i] = $v;
        }

        return $out;
    }

    private function tranche(array $o = []): array
    {
        return array_merge([
            'issuer_name'            => 'Government Sukuk',
            'sukuk_structure'        => 'ijara',
            'distribution_rate'      => 12,
            'tenor_months'           => 12,
            'distribution_frequency' => 'quarterly',
            'purchase_price_pct'     => 100,
            'monthly_amounts'        => $this->amounts(),
            'ecl_rate_monthly'       => array_fill(0, 24, 1),
            'custody_fee_monthly'    => array_fill(0, 24, 0.12),
            'funding_bank_pct'       => array_fill(0, 24, 0),
            'funding_oda_pct'        => array_fill(0, 24, 0),
        ], $o);
    }

    /** @return array{0:\App\Models\Company,1:\App\Models\User,2:\App\Models\FinancialStudy,3:string} */
    private function calculated(?array $rows = null): array
    {
        [$company, $user, $study, $url] = $this->streamSetup('sukuk', 'sales/sukuk');
        $this->actingAs($user)->post($url, ['rows' => $rows ?? [$this->tranche()]])->assertRedirect();
        $this->actingAs($user)->post($url . '/calculate')->assertRedirect();

        return [$company, $user, $study, $url];
    }

    private function res(int $studyId, string $ym): object
    {
        return $this->resultRow('sukuk_projection_results', $studyId, $ym);
    }

    public function test_the_page_opens_and_carries_the_saved_rows_and_the_general_assumption_rates(): void
    {
        [$company, $user, $study, $url] = $this->streamSetup('sukuk', 'sales/sukuk', [
            'general_assumptions' => ['margin_sukuk' => array_fill(0, 24, 1.5), 'cbe_corridor' => array_fill(0, 24, 21)],
        ]);

        $response = $this->actingAs($user)->get($url)->assertOk();
        $props    = $this->props($response);

        $this->assertSame('FinancialStudies/Sales/SukukProjection', $this->pageName($response));
        $this->assertEqualsWithDelta(1.5, $props['gaMarginSukuk'][0], 0.0001, 'the page must read the General Assumptions');
        $this->assertEqualsWithDelta(21, $props['cbeCorridor'][0], 0.0001);
        $this->assertSame([], $props['savedRows']);
    }

    public function test_saving_stores_the_rows_and_marks_the_section_saved_not_calculated(): void
    {
        [, $user, $study, $url] = $this->streamSetup('sukuk', 'sales/sukuk');

        $this->actingAs($user)->post($url, ['rows' => [$this->tranche()]])->assertRedirect();

        $row = DB::table('sukuk_projection_rows')->where('study_id', $study->id)->first();
        $this->assertNotNull($row);
        $this->assertSame('Government Sukuk', $row->issuer_name);
        $this->assertEqualsWithDelta(12, (float) $row->distribution_rate, 0.0001);
        $this->assertSame(24, count(json_decode($row->monthly_amounts, true)), 'amounts are padded to the study length');
        $this->assertSame(['is_saved' => true, 'is_calculated' => false, 'needs_recalculation' => false], $this->sectionFlags($study->id, 'sukuk'));
    }

    public function test_saving_again_replaces_the_old_rows(): void
    {
        [, $user, $study, $url] = $this->streamSetup('sukuk', 'sales/sukuk');

        $this->actingAs($user)->post($url, ['rows' => [$this->tranche(), $this->tranche(['issuer_name' => 'Second'])]])->assertRedirect();
        $this->actingAs($user)->post($url, ['rows' => [$this->tranche(['issuer_name' => 'Only One'])]])->assertRedirect();

        $this->assertSame(['Only One'], DB::table('sukuk_projection_rows')->where('study_id', $study->id)->pluck('issuer_name')->all());
    }

    public function test_calculate_without_rows_is_refused_with_a_message(): void
    {
        [, $user, $study, $url] = $this->streamSetup('sukuk', 'sales/sukuk');

        $this->actingAs($user)->post($url . '/calculate')->assertSessionHasErrors('calculate');
        $this->assertSame(0, DB::table('sukuk_projection_results')->where('study_id', $study->id)->count());
    }

    public function test_calculate_makes_one_result_row_per_month_and_marks_the_section_calculated(): void
    {
        [, , $study] = $this->calculated();

        $this->assertSame(24, DB::table('sukuk_projection_results')->where('study_id', $study->id)->count());
        $this->assertSame(['is_saved' => true, 'is_calculated' => true, 'needs_recalculation' => false], $this->sectionFlags($study->id, 'sukuk'));
    }

    public function test_the_monthly_income_is_face_times_rate_times_days_over_360(): void
    {
        [, , $study] = $this->calculated();

        $this->assertEqualsWithDelta(1000000 * 0.12 * 31 / 360, (float) $this->res($study->id, '2026-01')->distribution_income, 0.01, 'January has 31 days');
        $this->assertEqualsWithDelta(1000000 * 0.12 * 28 / 360, (float) $this->res($study->id, '2026-02')->distribution_income, 0.01, 'February has 28 days');
    }

    public function test_the_portfolio_is_outstanding_for_the_tenor_then_returns_at_maturity(): void
    {
        [, , $study] = $this->calculated();

        $this->assertEqualsWithDelta(1000000, (float) $this->res($study->id, '2026-01')->new_investments, 0.01);
        $this->assertEqualsWithDelta(1000000, (float) $this->res($study->id, '2026-06')->outstanding_portfolio, 0.01);
        $this->assertEqualsWithDelta(1000000, (float) $this->res($study->id, '2026-12')->outstanding_portfolio, 0.01, 'still outstanding in the last month of the tenor');
        $this->assertEqualsWithDelta(1000000, (float) $this->res($study->id, '2026-12')->principal_matured, 0.01);
        $this->assertEqualsWithDelta(0, (float) $this->res($study->id, '2027-01')->outstanding_portfolio, 0.01, 'gone after maturity');
        $this->assertEqualsWithDelta(0, (float) DB::table('sukuk_projection_results')->where('study_id', $study->id)->where('month', '<', '2026-12-01')->sum('principal_matured'), 0.01);
    }

    public function test_cash_is_received_every_quarter_and_equals_the_income_earned_since_the_last_payment(): void
    {
        [, , $study] = $this->calculated();

        $expectedMarch = 1000000 * 0.12 * (31 + 28 + 31) / 360;
        $this->assertEqualsWithDelta(0, (float) $this->res($study->id, '2026-01')->cash_received, 0.01, 'nothing received in January');
        $this->assertEqualsWithDelta(0, (float) $this->res($study->id, '2026-02')->cash_received, 0.01);
        $this->assertEqualsWithDelta($expectedMarch, (float) $this->res($study->id, '2026-03')->cash_received, 0.05, 'March pays Jan + Feb + Mar');

        // Over the whole life: all the income is eventually received
        $income = (float) DB::table('sukuk_projection_results')->where('study_id', $study->id)->sum('distribution_income');
        $cash   = (float) DB::table('sukuk_projection_results')->where('study_id', $study->id)->sum('cash_received');
        $this->assertEqualsWithDelta($income, $cash, 0.1);
    }

    // Rule changed (round 3): the reserve goes in the month of maturity, when the face value is paid back (December 2026
    // for a 12-month tranche bought in January). It was released the month after (January 2027), so the balance sheet held
    // a 10,000 reserve in December against a sukuk no longer there.
    public function test_the_ecl_reserve_is_built_with_the_purchase_and_released_at_maturity(): void
    {
        [, , $study] = $this->calculated();

        $this->assertEqualsWithDelta(10000, (float) $this->res($study->id, '2026-01')->ecl_provision, 0.01, '1 % of 1,000,000 in the first month');
        $this->assertEqualsWithDelta(0, (float) $this->res($study->id, '2026-02')->ecl_provision, 0.01);
        $this->assertEqualsWithDelta(-10000, (float) $this->res($study->id, '2026-12')->ecl_provision, 0.01, 'released at maturity');
        $this->assertEqualsWithDelta(0, (float) $this->res($study->id, '2027-01')->ecl_provision, 0.01, 'nothing left after it');
        $this->assertEqualsWithDelta(0, (float) DB::table('sukuk_projection_results')->where('study_id', $study->id)->sum('ecl_provision'), 0.05, 'over the life the reserve returns to zero');
    }

    public function test_the_custody_fee_is_a_percentage_of_the_outstanding_portfolio(): void
    {
        [, , $study] = $this->calculated();

        $this->assertEqualsWithDelta(1000000 * 0.0012 / 12, (float) $this->res($study->id, '2026-05')->custody_fee_cost, 0.01);
        $this->assertEqualsWithDelta(0, (float) $this->res($study->id, '2027-03')->custody_fee_cost, 0.01);
    }

    public function test_bought_at_a_discount_the_difference_is_extra_income(): void
    {
        [, , $study] = $this->calculated([$this->tranche(['purchase_price_pct' => 98])]);

        // Pays 980,000 for 1,000,000 face → 20,000 gained over 12 months
        $this->assertEqualsWithDelta(20000 / 12, (float) $this->res($study->id, '2026-04')->premium_amortisation, 0.01);
        $this->assertGreaterThan(0, (float) $this->res($study->id, '2026-04')->premium_amortisation, 'a discount raises the income');
    }

    public function test_bought_at_a_premium_the_difference_is_a_cost(): void
    {
        [, , $study] = $this->calculated([$this->tranche(['purchase_price_pct' => 102])]);

        $this->assertEqualsWithDelta(-20000 / 12, (float) $this->res($study->id, '2026-04')->premium_amortisation, 0.01);
        $this->assertLessThan(0, (float) $this->res($study->id, '2026-04')->premium_amortisation, 'a premium lowers the income');
    }

    public function test_the_net_investment_income_is_income_less_the_costs(): void
    {
        [, , $study] = $this->calculated();

        $r        = $this->res($study->id, '2026-05');
        $expected = (float) $r->distribution_income + (float) $r->premium_amortisation - (float) $r->ecl_provision
            - (float) $r->custody_fee_cost - (float) $r->bank_funding_cost - (float) $r->oda_funding_cost;
        $this->assertEqualsWithDelta($expected, (float) $r->net_investment_income, 0.02);
    }

    public function test_two_purchases_in_different_months_run_side_by_side(): void
    {
        [, , $study] = $this->calculated([$this->tranche(['monthly_amounts' => $this->amounts([0 => 1000000, 2 => 500000])])]);

        $this->assertEqualsWithDelta(1000000, (float) $this->res($study->id, '2026-02')->outstanding_portfolio, 0.01);
        $this->assertEqualsWithDelta(1500000, (float) $this->res($study->id, '2026-03')->outstanding_portfolio, 0.01);
        $this->assertEqualsWithDelta(500000, (float) $this->res($study->id, '2027-01')->outstanding_portfolio, 0.01, 'the first purchase matured, the second is still running');
    }

    public function test_calculating_twice_gives_the_same_result_and_no_duplicate_months(): void
    {
        [, $user, $study, $url] = $this->calculated();
        $first = (float) DB::table('sukuk_projection_results')->where('study_id', $study->id)->sum('distribution_income');

        $this->actingAs($user)->post($url . '/calculate')->assertRedirect();

        $this->assertSame(24, DB::table('sukuk_projection_results')->where('study_id', $study->id)->count());
        $this->assertEqualsWithDelta($first, (float) DB::table('sukuk_projection_results')->where('study_id', $study->id)->sum('distribution_income'), 0.001);
    }

    public function test_a_viewer_cannot_save_or_calculate_and_another_company_cannot_touch_the_study(): void
    {
        [$company, , $study, $url] = $this->streamSetup('sukuk', 'sales/sukuk');

        $viewer = $this->makeUser('viewer', $company);
        $this->actingAs($viewer)->post($url, ['rows' => [$this->tranche()]]);
        $this->assertSame(0, DB::table('sukuk_projection_rows')->where('study_id', $study->id)->count(), 'a viewer must not save');

        $stranger = $this->makeUser('manager', $this->makeCompany());
        $this->actingAs($stranger)->post($url, ['rows' => [$this->tranche()]]);
        $this->assertSame(0, DB::table('sukuk_projection_rows')->where('study_id', $study->id)->count(), 'another company must not save');
    }

    // ── Round 3 (review of the Sukuk page) ──────────────────────────────

    public function test_a_tenor_below_one_month_is_refused_and_the_rows_saved_before_stay(): void
    {
        [, $user, $study, $url] = $this->streamSetup('sukuk', 'sales/sukuk');
        $this->actingAs($user)->post($url, ['rows' => [$this->tranche()]])->assertRedirect();

        $this->actingAs($user)->post($url, ['rows' => [$this->tranche(['tenor_months' => 0, 'issuer_name' => 'Bad'])]])
            ->assertSessionHasErrors('rows.0.tenor_months');

        $this->assertSame(['Government Sukuk'], DB::table('sukuk_projection_rows')->where('study_id', $study->id)->pluck('issuer_name')->all());
    }

    // nothing bought any more: the last calculation goes too, or the statements keep reading it (it stayed)
    public function test_saving_no_rows_or_calculating_without_rows_removes_the_last_calculation(): void
    {
        [, $user, $study, $url] = $this->calculated();
        $this->actingAs($user)->post($url, ['rows' => []])->assertRedirect();
        $this->assertSame(0, DB::table('sukuk_projection_results')->where('study_id', $study->id)->count());

        [, $user, $other, $otherUrl] = $this->calculated();
        DB::table('sukuk_projection_rows')->where('study_id', $other->id)->delete();
        $this->actingAs($user)->post($otherUrl . '/calculate')->assertSessionHasErrors('calculate');
        $this->assertSame(0, DB::table('sukuk_projection_results')->where('study_id', $other->id)->count());
    }

    // the user's decision: the funding works in the statements. 60 % from the bank at 18 % of a tranche bought at 98 %:
    // 588,000 lent with the purchase (980,000 × 60 %), 588,000 × 18 % ÷ 12 = 8,820 of interest every month of the
    // tranche, repaid in December; 10 % from the ODA = 98,000. The cash paid is 980,000 and the amortised cost after
    // January 980,000 + 20,000 ÷ 12 = 981,666.67. (The page took the interest as outstanding face × 60 % × 18 % ÷ 12 =
    // 9,000 and nothing reached the statements.)
    public function test_the_results_carry_the_price_paid_the_amortised_cost_and_the_loans_of_the_purchase(): void
    {
        [, , $study] = $this->calculated([$this->tranche(['purchase_price_pct' => 98, 'funding_bank_pct' => array_fill(0, 24, 60),
            'funding_oda_pct' => array_fill(0, 24, 10), 'funding_equity_pct' => array_fill(0, 24, 30), 'funding_bank_rate' => array_fill(0, 24, 18)])]);

        $jan = $this->res($study->id, '2026-01');
        $this->assertEqualsWithDelta(980000, (float) $jan->cash_paid, 0.01);
        $this->assertEqualsWithDelta(981666.67, (float) $jan->carrying_value, 0.01);
        $this->assertEqualsWithDelta(588000, (float) $jan->bank_loan_drawn, 0.01);
        $this->assertEqualsWithDelta(98000, (float) $jan->oda_drawn, 0.01);
        $this->assertEqualsWithDelta(8820, (float) $jan->bank_funding_cost, 0.01);
        $this->assertEqualsWithDelta(8820, (float) $this->res($study->id, '2026-12')->bank_funding_cost, 0.01);
        $this->assertEqualsWithDelta(0, (float) $this->res($study->id, '2027-01')->bank_funding_cost, 0.01);
        $this->assertEqualsWithDelta(588000, (float) $this->res($study->id, '2026-12')->bank_principal_repaid, 0.01);
        $this->assertEqualsWithDelta(0, (float) $this->res($study->id, '2026-12')->carrying_value, 0.01, 'repaid at maturity');
    }

    // a month with nothing saved takes the month before it (App\Support\MonthlySeries): an ECL rate of 1 % saved for
    // January only (a row saved before the study was made longer) is 1 % every month; it took 0.5 % from February
    public function test_a_month_with_no_rate_saved_takes_the_rate_of_the_month_before(): void
    {
        [, $user, $study, $url] = $this->calculated();
        DB::table('sukuk_projection_rows')->where('study_id', $study->id)->update(['ecl_rate_monthly' => json_encode([1])]);
        $this->actingAs($user)->post($url . '/calculate')->assertRedirect();

        $this->assertEqualsWithDelta(0, (float) $this->res($study->id, '2026-02')->ecl_provision, 0.01, 'it was −5,000');
    }

    // a row saved before the save checked the tenor (round 3) stops the calculation with the reason: a tranche of 0
    // months was bought and never repaid, so the balance sheet was out by its price every month
    public function test_a_saved_tranche_of_zero_months_stops_the_calculation_with_the_reason(): void
    {
        [, $user, $study, $url] = $this->calculated();
        DB::table('sukuk_projection_rows')->where('study_id', $study->id)->update(['tenor_months' => 0]);

        $this->actingAs($user)->post($url . '/calculate')->assertSessionHasErrors(['calculate' => 'Government Sukuk: the tenor must be at least 1 month.']);
        $this->assertEqualsWithDelta(1000000, (float) $this->res($study->id, '2026-01')->new_investments, 0.01, 'the last calculation stays');
    }
}
