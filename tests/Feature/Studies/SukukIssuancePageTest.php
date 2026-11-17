<?php

namespace Tests\Feature\Studies;

use Illuminate\Support\Facades\DB;
use Tests\Concerns\ActsOnStudies;
use Tests\Concerns\BuildsCompany;
use Tests\Concerns\BuildsStreamPages;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  FinVero NBFS — The Sukuk page, "Issued" tab (Save, Calculate)
//  Location: tests/Feature/Studies/SukukIssuancePageTest.php
//
//  Example: the company ISSUES Sukuk of 1,000,000 in January 2026. Fixed rate 12 % a year, 12 months,
//  paid quarterly, issued at 100 %, repaid in one payment at the end (bullet).
//
//  Business rules proven here:
//   • Cost of a month = outstanding × rate × days of the month / 360
//   • Cash comes in at issuance, distributions go out on payment months, the face value goes out at maturity
//   • The unpaid distribution is a liability that grows between payments and is cleared on the payment month
//   • Issued at a DISCOUNT the difference is an extra cost; at a PREMIUM it lowers the cost
//   • The issuance cost is expensed and paid in the month of issuance
//   • A variable rate follows the CBE corridor + margin; an amortising tranche repays in slices
//   • The Issued tab has its own Save / Calculate status, independent of the Purchase tab
// ══════════════════════════════════════════════════════════════════
class SukukIssuancePageTest extends TestCase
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
            'tranche_name'           => 'Sukuk Issue 1',
            'sukuk_structure'        => 'ijara',
            'rate_type'              => 'fixed',
            'distribution_rate'      => 12,
            'margin_over_cbe'        => 2,
            'repayment_type'         => 'bullet',
            'tenor_months'           => 12,
            'distribution_frequency' => 'quarterly',
            'issue_price_pct'        => 100,
            'issuance_cost'          => 0,
            'monthly_amounts'        => $this->amounts(),
        ], $o);
    }

    private function calculated(?array $rows = null, array $ga = []): array
    {
        [$company, $user, $study, $url] = $this->streamSetup('sukuk', 'sales/sukuk', ['general_assumptions' => $ga]);
        $this->actingAs($user)->post($url . '/save-issuance', ['rows' => $rows ?? [$this->tranche()]])->assertRedirect();
        $this->actingAs($user)->post($url . '/calculate-issuance')->assertRedirect();

        return [$company, $user, $study, $url];
    }

    private function res(int $studyId, string $ym): object
    {
        return $this->resultRow('sukuk_issuance_projection_results', $studyId, $ym);
    }

    private function total(string $column, int $studyId): float
    {
        return (float) DB::table('sukuk_issuance_projection_results')->where('study_id', $studyId)->sum($column);
    }

    public function test_saving_stores_the_rows_and_marks_only_the_issued_section(): void
    {
        [, $user, $study, $url] = $this->streamSetup('sukuk', 'sales/sukuk');

        $this->actingAs($user)->post($url . '/save-issuance', ['rows' => [$this->tranche()]])->assertRedirect();

        $row = DB::table('sukuk_issuance_projection_rows')->where('study_id', $study->id)->first();
        $this->assertNotNull($row);
        $this->assertSame('Sukuk Issue 1', $row->tranche_name);
        $this->assertSame(24, count(json_decode($row->monthly_amounts, true)));
        $this->assertSame(['is_saved' => true, 'is_calculated' => false, 'needs_recalculation' => false], $this->sectionFlags($study->id, 'sukuk_issuance'));
        $this->assertFalse($this->sectionFlags($study->id, 'sukuk')['is_saved'], 'the Purchase tab is independent');
    }

    public function test_calculate_without_rows_is_refused_with_a_message(): void
    {
        [, $user, $study, $url] = $this->streamSetup('sukuk', 'sales/sukuk');

        $this->actingAs($user)->post($url . '/calculate-issuance')->assertSessionHasErrors('calculate');
        $this->assertSame(0, DB::table('sukuk_issuance_projection_results')->where('study_id', $study->id)->count());
    }

    public function test_calculate_makes_one_row_per_month_and_marks_the_issued_section_calculated(): void
    {
        [, , $study] = $this->calculated();

        $this->assertSame(24, DB::table('sukuk_issuance_projection_results')->where('study_id', $study->id)->count());
        $this->assertTrue($this->sectionFlags($study->id, 'sukuk_issuance')['is_calculated']);
        $this->assertFalse($this->sectionFlags($study->id, 'sukuk')['is_calculated']);
    }

    public function test_the_cash_comes_in_at_issuance_and_the_liability_is_the_face_value(): void
    {
        [, , $study] = $this->calculated();

        $this->assertEqualsWithDelta(1000000, (float) $this->res($study->id, '2026-01')->proceeds_received, 0.01);
        $this->assertEqualsWithDelta(1000000, (float) $this->res($study->id, '2026-01')->new_issuances, 0.01);
        $this->assertEqualsWithDelta(1000000, (float) $this->res($study->id, '2026-06')->outstanding_liability, 0.01);
        $this->assertEqualsWithDelta(0, (float) $this->res($study->id, '2026-02')->proceeds_received, 0.01);
    }

    public function test_the_monthly_distribution_cost_is_outstanding_times_rate_times_days_over_360(): void
    {
        [, , $study] = $this->calculated();

        $this->assertEqualsWithDelta(1000000 * 0.12 * 31 / 360, (float) $this->res($study->id, '2026-01')->distribution_cost, 0.01);
        $this->assertEqualsWithDelta(1000000 * 0.12 * 28 / 360, (float) $this->res($study->id, '2026-02')->distribution_cost, 0.01);
    }

    public function test_distributions_are_paid_every_quarter_and_the_accrual_builds_between_payments(): void
    {
        [, , $study] = $this->calculated();

        $jan = 1000000 * 0.12 * 31 / 360;
        $feb = 1000000 * 0.12 * 28 / 360;
        $mar = 1000000 * 0.12 * 31 / 360;

        $this->assertEqualsWithDelta(0, (float) $this->res($study->id, '2026-01')->distribution_paid, 0.01);
        $this->assertEqualsWithDelta($jan + $feb + $mar, (float) $this->res($study->id, '2026-03')->distribution_paid, 0.05, 'March pays the quarter');

        $this->assertEqualsWithDelta($jan, (float) $this->res($study->id, '2026-01')->accrued_distribution, 0.05, 'unpaid after January');
        $this->assertEqualsWithDelta($jan + $feb, (float) $this->res($study->id, '2026-02')->accrued_distribution, 0.05, 'unpaid after February');
        $this->assertEqualsWithDelta(0, (float) $this->res($study->id, '2026-03')->accrued_distribution, 0.05, 'cleared by the March payment');
    }

    public function test_over_the_whole_life_all_the_cost_is_paid_in_cash(): void
    {
        [, , $study] = $this->calculated();

        $this->assertEqualsWithDelta($this->total('distribution_cost', $study->id), $this->total('distribution_paid', $study->id), 0.1);
    }

    public function test_a_bullet_repays_the_face_value_once_at_maturity(): void
    {
        [, , $study] = $this->calculated();

        $this->assertEqualsWithDelta(1000000, (float) $this->res($study->id, '2026-12')->principal_repaid, 0.01);
        $this->assertEqualsWithDelta(1000000, $this->total('principal_repaid', $study->id), 0.01);
        $this->assertEqualsWithDelta(0, (float) $this->res($study->id, '2026-12')->outstanding_liability, 0.01, 'gone in the maturity month');
        $this->assertEqualsWithDelta(0, (float) $this->res($study->id, '2027-03')->outstanding_liability, 0.01);
    }

    public function test_an_amortising_tranche_repays_in_equal_slices_each_distribution_date(): void
    {
        [, , $study] = $this->calculated([$this->tranche(['repayment_type' => 'amortising'])]);

        // 12 months quarterly = 4 payments of 250,000
        foreach (['2026-03', '2026-06', '2026-09', '2026-12'] as $ym) {
            $this->assertEqualsWithDelta(250000, (float) $this->res($study->id, $ym)->principal_repaid, 0.01, $ym);
        }
        $this->assertEqualsWithDelta(1000000, $this->total('principal_repaid', $study->id), 0.01);
        $this->assertEqualsWithDelta(750000, (float) $this->res($study->id, '2026-03')->outstanding_liability, 0.01);
        $this->assertEqualsWithDelta(0, (float) $this->res($study->id, '2026-12')->outstanding_liability, 0.01);
    }

    public function test_issued_at_a_discount_the_difference_is_an_extra_cost_and_less_cash_comes_in(): void
    {
        [, , $study] = $this->calculated([$this->tranche(['issue_price_pct' => 98])]);

        $this->assertEqualsWithDelta(980000, (float) $this->res($study->id, '2026-01')->proceeds_received, 0.01);
        $this->assertEqualsWithDelta(20000 / 12, (float) $this->res($study->id, '2026-05')->prem_disc_amortisation, 0.01);
    }

    public function test_issued_at_a_premium_the_difference_lowers_the_cost(): void
    {
        [, , $study] = $this->calculated([$this->tranche(['issue_price_pct' => 102])]);

        $this->assertEqualsWithDelta(1020000, (float) $this->res($study->id, '2026-01')->proceeds_received, 0.01);
        $this->assertEqualsWithDelta(-20000 / 12, (float) $this->res($study->id, '2026-05')->prem_disc_amortisation, 0.01);
    }

    public function test_the_issuance_cost_is_expensed_and_paid_in_the_month_of_issuance_only(): void
    {
        [, , $study] = $this->calculated([$this->tranche(['issuance_cost' => 5000])]);

        $jan = $this->res($study->id, '2026-01');
        $this->assertEqualsWithDelta(5000, (float) $jan->issuance_cost_expense, 0.01);
        $this->assertEqualsWithDelta(5000, (float) $jan->issuance_cost_cash, 0.01);
        $this->assertEqualsWithDelta(5000, $this->total('issuance_cost_cash', $study->id), 0.01, 'only once');
    }

    public function test_the_net_financing_cost_adds_distribution_amortisation_and_issuance_cost(): void
    {
        [, , $study] = $this->calculated([$this->tranche(['issue_price_pct' => 98, 'issuance_cost' => 5000])]);

        $r = $this->res($study->id, '2026-01');
        $this->assertEqualsWithDelta(
            (float) $r->distribution_cost + (float) $r->prem_disc_amortisation + (float) $r->issuance_cost_expense,
            (float) $r->net_financing_cost,
            0.02
        );
    }

    public function test_a_variable_rate_follows_the_cbe_corridor_plus_the_margin(): void
    {
        [, , $study] = $this->calculated(
            [$this->tranche(['rate_type' => 'variable', 'margin_over_cbe' => 2])],
            ['cbe_corridor' => array_fill(0, 24, 20), 'cbe_changes' => array_fill(0, 24, 0)]
        );

        // 20 % + 2 % = 22 %
        $this->assertEqualsWithDelta(1000000 * 0.22 * 31 / 360, (float) $this->res($study->id, '2026-01')->distribution_cost, 0.01);
    }

    public function test_a_corridor_change_moves_the_variable_rate_from_that_month(): void
    {
        $changes      = array_fill(0, 24, 0);
        $changes[1]   = 1;      // +1 % from February
        [, , $study]  = $this->calculated(
            [$this->tranche(['rate_type' => 'variable', 'margin_over_cbe' => 2])],
            ['cbe_corridor' => array_fill(0, 24, 20), 'cbe_changes' => $changes]
        );

        $this->assertEqualsWithDelta(1000000 * 0.22 * 31 / 360, (float) $this->res($study->id, '2026-01')->distribution_cost, 0.01);
        $this->assertEqualsWithDelta(1000000 * 0.23 * 28 / 360, (float) $this->res($study->id, '2026-02')->distribution_cost, 0.01);
    }

    public function test_the_page_shows_the_saved_issuance_rows_and_results(): void
    {
        [, $user, $study, $url] = $this->calculated();

        $props = $this->props($this->actingAs($user)->get($url)->assertOk());

        $this->assertCount(1, $props['savedIssuanceRows']);
        $this->assertCount(24, $props['savedIssuanceResults']);
    }

    public function test_calculating_twice_does_not_duplicate_months(): void
    {
        [, $user, $study, $url] = $this->calculated();
        $first = $this->total('distribution_cost', $study->id);

        $this->actingAs($user)->post($url . '/calculate-issuance')->assertRedirect();

        $this->assertSame(24, DB::table('sukuk_issuance_projection_results')->where('study_id', $study->id)->count());
        $this->assertEqualsWithDelta($first, $this->total('distribution_cost', $study->id), 0.001);
    }

    // ── Round 3 (review of the Sukuk page) ──────────────────────────────

    public function test_a_tenor_below_one_month_is_refused(): void
    {
        [, $user, $study, $url] = $this->streamSetup('sukuk', 'sales/sukuk');

        $this->actingAs($user)->post($url . '/save-issuance', ['rows' => [$this->tranche(['tenor_months' => 0])]])
            ->assertSessionHasErrors('rows.0.tenor_months');

        $this->assertSame(0, DB::table('sukuk_issuance_projection_rows')->where('study_id', $study->id)->count());
    }

    // nothing issued any more: the last calculation goes too, or the statements keep reading it (it stayed)
    public function test_saving_no_rows_or_calculating_without_rows_removes_the_last_calculation(): void
    {
        [, $user, $study, $url] = $this->calculated();
        $this->actingAs($user)->post($url . '/save-issuance', ['rows' => []])->assertRedirect();
        $this->assertSame(0, DB::table('sukuk_issuance_projection_results')->where('study_id', $study->id)->count());

        [, $user, $other, $otherUrl] = $this->calculated();
        DB::table('sukuk_issuance_projection_rows')->where('study_id', $other->id)->delete();
        $this->actingAs($user)->post($otherUrl . '/calculate-issuance')->assertSessionHasErrors('calculate');
        $this->assertSame(0, DB::table('sukuk_issuance_projection_results')->where('study_id', $other->id)->count());
    }

    // nothing is issued before the operation start (as every other input since round 2): a study operating from April
    // 2026 refuses an issue in February, and one stored there before the operation start was moved is not calculated
    public function test_nothing_is_issued_before_the_operation_start(): void
    {
        [, $user, $study, $url] = $this->streamSetup('sukuk', 'sales/sukuk', ['operation_start_date' => '2026-04-01']);

        $this->actingAs($user)->post($url . '/save-issuance', ['rows' => [$this->tranche(['monthly_amounts' => $this->amounts([1 => 1000000])])]])
            ->assertSessionHasErrors('rows.0.monthly_amounts');
        $this->assertSame(0, DB::table('sukuk_issuance_projection_rows')->where('study_id', $study->id)->count());

        $this->actingAs($user)->post($url . '/save-issuance', ['rows' => [$this->tranche(['monthly_amounts' => $this->amounts([4 => 1000000])])]])->assertRedirect();
        DB::table('sukuk_issuance_projection_rows')->where('study_id', $study->id)->update(['monthly_amounts' => json_encode($this->amounts([1 => 500000, 4 => 1000000]))]);
        $this->actingAs($user)->post($url . '/calculate-issuance')->assertRedirect();

        $this->assertEqualsWithDelta(0, (float) $this->res($study->id, '2026-02')->new_issuances, 0.01, 'the February issue stored before is ignored');
        $this->assertEqualsWithDelta(1000000, (float) $this->res($study->id, '2026-05')->new_issuances, 0.01);
    }

    // a variable rate in a month with no corridor saved takes the month before it (App\Support\MonthlySeries): the
    // corridor saved for 2026 only (20 %), an issue of February 2027 at 20 % + 2 % → 1,000,000 × 22 % × 28 ÷ 360 =
    // 17,111.11 (it took 22 % + 2 % = 18,666.67)
    public function test_a_variable_rate_in_a_month_with_no_corridor_saved_takes_the_month_before(): void
    {
        [, , $study] = $this->calculated(
            [$this->tranche(['rate_type' => 'variable', 'margin_over_cbe' => 2, 'monthly_amounts' => $this->amounts([13 => 1000000])])],
            ['cbe_corridor' => array_fill(0, 12, 20), 'cbe_changes' => array_fill(0, 12, 0)]
        );

        $this->assertEqualsWithDelta(17111.11, (float) $this->res($study->id, '2027-02')->distribution_cost, 0.01);
    }

    // the liability at amortised cost (round 3): issued at 98 %, 981,666.67 after January (980,000 + 20,000 ÷ 12), while
    // the face value outstanding stays 1,000,000
    public function test_the_results_carry_the_liability_at_amortised_cost(): void
    {
        [, , $study] = $this->calculated([$this->tranche(['issue_price_pct' => 98])]);

        $this->assertEqualsWithDelta(981666.67, (float) $this->res($study->id, '2026-01')->carrying_liability, 0.01);
        $this->assertEqualsWithDelta(1000000, (float) $this->res($study->id, '2026-01')->outstanding_liability, 0.01);
        $this->assertEqualsWithDelta(0, (float) $this->res($study->id, '2026-12')->carrying_liability, 0.01);
    }

    // the same for an issue: a tranche of 0 months saved before the check stopped the calculation with a division by 0
    public function test_a_saved_issue_of_zero_months_stops_the_calculation_with_the_reason(): void
    {
        [, $user, $study, $url] = $this->calculated([$this->tranche(['distribution_frequency' => 'at_maturity'])]);
        DB::table('sukuk_issuance_projection_rows')->where('study_id', $study->id)->update(['tenor_months' => 0]);

        $this->actingAs($user)->post($url . '/calculate-issuance')->assertSessionHasErrors(['calculate' => 'Sukuk Issue 1: the tenor must be at least 1 month.']);
    }
}
