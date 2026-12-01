<?php

namespace Tests\Feature\Studies;

use App\Services\LoanEngine;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ActsOnStudies;
use Tests\Concerns\BuildsCompany;
use Tests\Concerns\BuildsStreamPages;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  FinVero NBFS — The Ijara Mortgage page (Save, Calculate, report)
//  Location: tests/Feature/Studies/IjaraPageTest.php
//
//  Example (same as Leasing): 1,000,000 disbursed in January 2026, 24 months, monthly, interest paid
//  at the end, CBE 22 % + client spread 2 % = 24 %, 20 % equity / 80 % bank loan.
//  Every request goes through the real page handlers.
// ══════════════════════════════════════════════════════════════════
class IjaraPageTest extends TestCase
{
    use ActsOnStudies;
    use BuildsCompany;
    use BuildsStreamPages;

    private function setupIjara(array $studyOverride = []): array
    {
        return $this->streamSetup('ijara_mortgage', 'sales/ijara-mortgage', $studyOverride);
    }

    private function ijaraRow(array $override = []): array
    {
        return array_merge([
            'property_type'        => 'Residential',
            'loan_nature'          => 'fixed_at_end',
            'loan_type'            => 'normal',
            'installment_interval' => 'monthly',
            'tenor_months'         => 24,
            'grace_months'         => 0,
            'spread_rate'          => 2,
            'monthly_amounts'      => [1000000],
        ], $override);
    }

    private function calculated(array $rowOverride = [], array $studyOverride = []): array
    {
        [$company, $user, $study, $url] = $this->setupIjara($studyOverride);
        $this->actingAs($user)->post($url, ['rows' => [$this->ijaraRow($rowOverride)]])->assertRedirect();
        $this->actingAs($user)->post($url . '/calculate')->assertRedirect();

        return [$company, $user, $study, $url];
    }

    private function res(int $studyId, string $month): object
    {
        return $this->resultRow('ijara_projection_results', $studyId, $month);
    }

    private function clientSchedule(array $override = []): array
    {
        return LoanEngine::generate(array_merge([
            'principal' => 1000000, 'annual_rate' => 0.24, 'term_months' => 24, 'disbursement_date' => '2026-01-01',
            'payment_timing' => 'end', 'installment_interval' => 'monthly', 'schedule_type' => 'normal',
            'corridor_changes' => [['date' => '2026-01-01', 'corridor_rate' => 0.22, 'margin' => 0.02]],
        ], $override))['schedule'];
    }

    // ── The page and Save ────────────────────────────────────────────────────

    public function test_the_page_opens_with_what_it_needs(): void
    {
        [, $user, , $url] = $this->setupIjara();

        $response = $this->actingAs($user)->get($url)->assertOk();
        $props    = $this->props($response);

        $this->assertSame('FinancialStudies/Sales/IjaraProjection', $this->pageName($response));
        foreach (['company', 'study', 'sectionStatuses', 'savedRows', 'savedResults', 'gaMarginIjara', 'cbeCorridor', 'cbeChanges'] as $key) {
            $this->assertArrayHasKey($key, $props);
        }
    }

    public function test_saving_stores_the_row_with_a_value_for_every_month_and_the_default_rates(): void
    {
        [, $user, $study, $url] = $this->setupIjara();

        $this->actingAs($user)->post($url, ['rows' => [$this->ijaraRow(['tenor_months' => 120, 'spread_rate' => 3.5])]])->assertRedirect();

        $row = DB::table('ijara_projection_rows')->where('study_id', $study->id)->first();
        $this->assertSame('Residential', $row->property_type);
        $this->assertSame(120, (int) $row->tenor_months);
        $this->assertEquals(3.5, $row->spread_rate);
        $amounts = json_decode($row->portfolio_by_year, true);
        $this->assertCount(24, $amounts);
        $this->assertEquals(1000000, $amounts[0]);
        $this->assertEquals(0, $amounts[1]);
        $this->assertEquals(1, json_decode($row->admin_fee_monthly, true)[0]);
        $this->assertEquals(1, json_decode($row->ecl_rate_monthly, true)[0]);
        $this->assertEquals(20, json_decode($row->funding_equity_pct, true)[0]);
        $this->assertEquals(80, json_decode($row->funding_loans_pct, true)[0]);
    }

    // Phase 4 (the user's decision): only the Grace loan types have a grace period. A normal or step row sent with one is
    // refused and the saved rows stay as they were; a Grace type keeps its grace.
    public function test_a_normal_or_step_row_with_a_grace_is_refused(): void
    {
        [, $user, $study, $url] = $this->setupIjara();
        $this->actingAs($user)->post($url, ['rows' => [$this->ijaraRow(['tenor_months' => 12])]])->assertRedirect();

        foreach (['normal', 'step_up', 'step_down'] as $type) {
            $this->actingAs($user)->post($url, ['rows' => [$this->ijaraRow(['loan_type' => $type, 'grace_months' => 3])]])
                ->assertSessionHasErrors('rows.0.grace_months');
        }
        $this->assertSame([12], DB::table('ijara_projection_rows')->where('study_id', $study->id)->pluck('tenor_months')->map(fn ($v) => (int) $v)->all());

        $this->actingAs($user)->post($url, ['rows' => [$this->ijaraRow(['loan_type' => 'grace_cap', 'grace_months' => 3])]])->assertSessionHasNoErrors();
        $this->assertSame(3, (int) DB::table('ijara_projection_rows')->where('study_id', $study->id)->value('grace_months'));
    }

    public function test_saving_again_replaces_the_old_rows(): void
    {
        [, $user, $study, $url] = $this->setupIjara();
        $this->actingAs($user)->post($url, ['rows' => [$this->ijaraRow(), $this->ijaraRow(['tenor_months' => 12])]]);
        $this->assertSame(2, DB::table('ijara_projection_rows')->where('study_id', $study->id)->count());

        $this->actingAs($user)->post($url, ['rows' => [$this->ijaraRow(['tenor_months' => 48])]]);

        $this->assertSame([48], DB::table('ijara_projection_rows')->where('study_id', $study->id)->pluck('tenor_months')->map(fn ($v) => (int) $v)->all());
    }

    public function test_calculating_without_saved_rows_asks_to_save_first(): void
    {
        [, $user, $study, $url] = $this->setupIjara();

        $this->actingAs($user)->post($url . '/calculate')->assertSessionHasErrors('rows');

        $this->assertSame(0, DB::table('ijara_projection_results')->where('study_id', $study->id)->count());
    }

    // ── Calculate: the client side ───────────────────────────────────────────

    public function test_calculating_stores_one_result_row_per_study_month(): void
    {
        [, , $study] = $this->calculated();

        $months = DB::table('ijara_projection_results')->where('study_id', $study->id)->orderBy('month')->pluck('month')->map(fn ($m) => substr($m, 0, 7))->all();
        $this->assertCount(24, $months);
        $this->assertSame('2026-01', $months[0]);
        $this->assertSame('2027-12', $months[23]);
    }

    public function test_the_january_disbursement_fee_and_provision_are_calculated(): void
    {
        [, , $study] = $this->calculated();

        $january = $this->res($study->id, '2026-01');

        $this->assertEquals(1000000, $january->new_disbursements);
        $this->assertEquals(1000000, $january->outstanding_portfolio);
        $this->assertEquals(10000, $january->admin_fee_income);                      // 1 %
        $this->assertEquals(10000, $january->ecl_provision);                         // 1 % of the portfolio
        $this->assertEquals(0, $january->interest_income);                           // interest starts one month later (paid at the end)
    }

    public function test_the_client_interest_is_the_cbe_rate_plus_the_spread(): void
    {
        [, , $study] = $this->calculated();

        $february = $this->res($study->id, '2026-02');

        $this->assertEqualsWithDelta(20666.67, (float) $february->interest_income, 0.01);          // 1,000,000 × 24 % × 31 ÷ 360
        $this->assertSame(1, (int) $february->active_contracts);                                    // one open contract
    }

    public function test_the_results_agree_with_an_independent_loan_schedule(): void
    {
        [, , $study] = $this->calculated();

        foreach ($this->clientSchedule() as $row) {
            if ($row['row_type'] !== 'payment' || substr($row['date'], 0, 7) > '2027-12') {
                continue;
            }
            $result = $this->res($study->id, substr($row['date'], 0, 7));
            $this->assertEqualsWithDelta($row['interest'], (float) $result->interest_income, 0.01, $row['date']);
            $this->assertEqualsWithDelta($row['closing_balance'], (float) $result->outstanding_portfolio, 0.01, $row['date']);
            $this->assertEqualsWithDelta($row['principal'], (float) $result->principal_collected, 0.01, $row['date']);
        }
    }

    public function test_the_loan_is_fully_repaid_at_the_end_of_its_term(): void
    {
        [, , $study] = $this->calculated(['tenor_months' => 12]);

        $this->assertEqualsWithDelta(0, (float) $this->res($study->id, '2027-01')->outstanding_portfolio, 0.01);
        $this->assertEqualsWithDelta(1000000, (float) DB::table('ijara_projection_results')->where('study_id', $study->id)->sum('principal_collected'), 0.1);
    }

    public function test_paying_at_the_beginning_collects_the_first_installment_in_the_disbursement_month(): void
    {
        [, , $study] = $this->calculated(['loan_nature' => 'fixed_at_beginning']);

        $this->assertGreaterThan(0, (float) $this->res($study->id, '2026-01')->principal_collected);
    }

    public function test_a_loan_paid_at_the_beginning_is_in_the_portfolio_once_in_its_first_month(): void
    {
        // Round 2 (scenario "leasing-loan-types"): the first installment of a loan paid at the beginning falls in its
        // disbursement month, and January held both the 1,000,000 lent and the balance after that installment, so the
        // balance sheet was out by the amount lent. Example (LoanEngine): 1,000,000 at 24 % over 24 months, paid at the
        // beginning → January's installment 51,956.51 = 19,592.90 interest + 32,363.61 principal, so January's balance is
        // 1,000,000 − 32,363.61 = 967,636.39 (it was 1,967,636.39).
        [, , $study] = $this->calculated(['loan_nature' => 'fixed_at_beginning']);
        $january = $this->res($study->id, '2026-01');

        $this->assertEqualsWithDelta(32363.61, (float) $january->principal_collected, 0.01);
        $this->assertEqualsWithDelta(967636.39, (float) $january->outstanding_portfolio, 0.01, 'it was 1,967,636.39');
        // paid at the end, the first installment is in February: January holds the 1,000,000 lent, as before
        [, , $atEnd] = $this->calculated();
        $this->assertEqualsWithDelta(1000000, (float) $this->res($atEnd->id, '2026-01')->outstanding_portfolio, 0.01);
    }

    public function test_the_general_assumptions_change_the_client_rate(): void
    {
        [, , $study] = $this->calculated([], ['general_assumptions' => ['cbe_corridor' => array_fill(0, 24, 25)]]);

        $this->assertEqualsWithDelta(1000000 * 0.27 * 31 / 360, (float) $this->res($study->id, '2026-02')->interest_income, 0.01);
    }

    public function test_a_quarterly_loan_pays_interest_every_third_month_but_earns_it_every_month(): void
    {
        [, , $study] = $this->calculated(['installment_interval' => 'quarterly', 'tenor_months' => 12]);

        $this->assertEquals(0, $this->res($study->id, '2026-02')->interest_income);                  // no cash
        $this->assertEquals(0, $this->res($study->id, '2026-03')->interest_income);
        $this->assertEqualsWithDelta(1000000 * 0.24 * 90 / 360, (float) $this->res($study->id, '2026-04')->interest_income, 0.01);   // 90 days of interest in cash
        $earned = (float) $this->res($study->id, '2026-02')->accrued_revenue
            + (float) $this->res($study->id, '2026-03')->accrued_revenue
            + (float) $this->res($study->id, '2026-04')->accrued_revenue;
        $this->assertEqualsWithDelta(60000, $earned, 0.05);                                           // the monthly slices add up to the cash
    }

    public function test_unpaid_client_interest_builds_up_on_the_balance_sheet_and_clears_when_it_is_paid(): void
    {
        [, , $study] = $this->calculated(['installment_interval' => 'quarterly', 'tenor_months' => 12]);

        $february = (float) $this->res($study->id, '2026-02')->bs_accrued_revenue;
        $march    = (float) $this->res($study->id, '2026-03')->bs_accrued_revenue;

        $this->assertGreaterThan(0, $february);
        $this->assertGreaterThan($february, $march);
        $this->assertEqualsWithDelta(0, (float) $this->res($study->id, '2026-04')->bs_accrued_revenue, 0.01);
    }

    public function test_two_disbursement_months_each_follow_their_own_loan(): void
    {
        [, , $study] = $this->calculated(['monthly_amounts' => [1000000, 500000]]);

        $this->assertEquals(500000, $this->res($study->id, '2026-02')->new_disbursements);
        $this->assertEqualsWithDelta(5000, (float) $this->res($study->id, '2026-02')->admin_fee_income, 0.01);
        $this->assertGreaterThan(20666.67, (float) $this->res($study->id, '2026-03')->interest_income);   // both loans pay interest in March
    }

    public function test_calculating_twice_does_not_double_the_results(): void
    {
        [, $user, $study, $url] = $this->calculated();

        $this->actingAs($user)->post($url . '/calculate');

        $this->assertSame(24, DB::table('ijara_projection_results')->where('study_id', $study->id)->count());
    }

    public function test_the_section_walks_through_saved_calculated_and_stale(): void
    {
        [, $user, $study, $url] = $this->setupIjara();

        $this->actingAs($user)->post($url, ['rows' => [$this->ijaraRow()]]);
        $this->assertSame(['is_saved' => true, 'is_calculated' => false, 'needs_recalculation' => false], $this->sectionFlags($study->id, 'ijara_mortgage'));

        $this->actingAs($user)->post($url . '/calculate');
        $this->assertSame(['is_saved' => true, 'is_calculated' => true, 'needs_recalculation' => false], $this->sectionFlags($study->id, 'ijara_mortgage'));

        $this->actingAs($user)->post($url, ['rows' => [$this->ijaraRow(['tenor_months' => 36])]]);
        $this->assertTrue($this->sectionFlags($study->id, 'ijara_mortgage')['needs_recalculation']);
    }

    // ── The loan report ──────────────────────────────────────────────────────

    public function test_the_loan_report_shows_the_client_loan_and_the_bank_loan_side_by_side(): void
    {
        [, $user, , $url] = $this->calculated();

        $loan = $this->actingAs($user)->getJson($url . '/report')->assertOk()->json('loans.0');

        $this->assertEquals(1000000, $loan['client_principal']);
        $this->assertEquals(800000, $loan['bank_principal']);                       // 80 % funded by the bank
        $this->assertEqualsWithDelta(24.0, $loan['client_rate_pct'], 0.0001);
        $this->assertEqualsWithDelta(24.0, $loan['bank_rate_pct'], 0.0001);         // CBE 22 % + bank margin 2 %
        $this->assertEqualsWithDelta(2.0, $loan['bank_margin_pct'], 0.0001);
    }

    public function test_the_loan_report_can_be_downloaded_as_excel(): void
    {
        [, $user, , $url] = $this->calculated();

        $response = $this->actingAs($user)->get($url . '/report/export')->assertOk();

        $this->assertStringContainsString('spreadsheetml', $response->headers->get('content-type'));
        $this->assertStringContainsString('.xlsx', $response->headers->get('content-disposition'));
    }

    public function test_a_user_of_another_company_cannot_use_this_study(): void
    {
        [, , $study, $url] = $this->calculated();
        $stranger = $this->makeUser('manager');

        $this->assertContains($this->actingAs($stranger)->get($url)->getStatusCode(), [403, 404]);
        $this->assertContains($this->actingAs($stranger)->post($url, ['rows' => [$this->ijaraRow(['property_type' => 'Hacked'])]])->getStatusCode(), [403, 404]);
        $this->assertSame(['Residential'], DB::table('ijara_projection_rows')->where('study_id', $study->id)->pluck('property_type')->all());
    }

    // ── Bank interest follows the bank loan schedule (same as Leasing) ─────────────

    public function test_the_bank_interest_is_the_interest_of_the_bank_loan_schedule(): void
    {
        // The bank lends 80 % (800,000) at CBE 22 % + bank margin 2 %, actual days / 360.
        [, , $study] = $this->calculated();
        $bank = $this->clientSchedule(['principal' => 800000]);

        foreach ($bank as $row) {
            $month = substr($row['date'], 0, 7);
            if ($row['row_type'] !== 'payment' || $month > '2027-12') {
                continue;
            }
            $this->assertEqualsWithDelta($row['interest'], (float) $this->res($study->id, $month)->debt_funding_cost, 0.02, $month);
        }
    }

    public function test_the_principal_repaid_to_the_bank_is_the_principal_of_the_bank_loan_schedule(): void
    {
        [, , $study] = $this->calculated();

        foreach ($this->clientSchedule(['principal' => 800000]) as $row) {
            $month = substr($row['date'], 0, 7);
            if ($row['row_type'] === 'payment' && $month <= '2027-12') {
                $this->assertEqualsWithDelta($row['principal'], (float) $this->res($study->id, $month)->bank_principal_repaid, 0.02, $month);
            }
        }
    }

    public function test_a_loan_without_grace_capitalises_no_bank_interest(): void
    {
        [, , $study] = $this->calculated();

        $this->assertEqualsWithDelta(0, (float) DB::table('ijara_projection_results')->where('study_id', $study->id)->sum('bank_interest_capitalised'), 0.001);
    }

    public function test_a_quarterly_loan_pays_the_bank_every_third_month_only(): void
    {
        [, , $study] = $this->calculated(['installment_interval' => 'quarterly']);
        $bank = $this->clientSchedule(['principal' => 800000, 'installment_interval' => 'quarterly']);

        foreach ($bank as $row) {
            $month = substr($row['date'], 0, 7);
            if ($row['row_type'] === 'disbursement' || $month > '2027-12') {
                continue;
            }
            $expected = $row['row_type'] === 'payment' ? $row['interest_payment'] : 0;
            $this->assertEqualsWithDelta($expected, (float) $this->res($study->id, $month)->debt_funding_cost, 0.02, $month);
        }
    }

    public function test_the_general_assumptions_bank_margin_changes_the_bank_interest(): void
    {
        [, , $study] = $this->calculated([], ['general_assumptions' => ['margin_ijara_mortgage' => array_fill(0, 24, 4)]]);   // bank margin 4 % instead of 2 %
        $bank = $this->clientSchedule(['principal' => 800000, 'annual_rate' => 0.26, 'corridor_changes' => [['date' => '2026-01-01', 'corridor_rate' => 0.22, 'margin' => 0.04]]]);

        foreach ($bank as $row) {
            $month = substr($row['date'], 0, 7);
            if ($row['row_type'] === 'payment' && $month <= '2027-12') {
                $this->assertEqualsWithDelta($row['interest'], (float) $this->res($study->id, $month)->debt_funding_cost, 0.02, $month);
            }
        }
    }

    /** An Ijara row calculated, and a sale of its January loans (1,000,000) saved and calculated on the Securitization page. */
    private function soldStudy(): array
    {
        [$company, $user, $study, $url] = $this->calculated([], [
            'products' => ['ijara_mortgage', 'securitization'],
            'general_assumptions' => ['cbe_corridor' => array_fill(0, 24, 20), 'cbe_changes' => array_fill(0, 24, 0), 'margin_ijara_mortgage' => array_fill(0, 24, 2)],
        ]);
        $secUrl = $this->studyUrl($company, $study->id, 'sales/securitization');
        $this->actingAs($user)->post($secUrl, ['rows' => [[
            'revenue_stream' => 'ijara_mortgage', 'disbursement_date' => '2026-01', 'securitization_date' => '2026-04-01',
            'annual_discount_rate' => 10, 'collection_revenue_rate' => 1, 'mtl_early_settlement_rate' => 2, 'securitization_expense' => 5000,
        ]]])->assertRedirect();
        $this->actingAs($user)->post($secUrl . '/calculate')->assertRedirect();
        $this->assertEqualsWithDelta(1000000, (float) DB::table('securitization_results')->where('study_id', $study->id)->value('disbursement_amount'), 0.01);

        return [$user, $study, $url];
    }

    private function assertTheSaleSellsNothing(int $studyId): void
    {
        $sale = DB::table('securitization_results')->where('study_id', $studyId)->first();
        $this->assertEqualsWithDelta(0, (float) $sale->disbursement_amount, 0.001, 'the sale kept the loans of the rows removed');
        $this->assertEqualsWithDelta(0, (float) $sale->net_present_value, 0.001);
        $this->assertEqualsWithDelta(0, (float) $sale->securitization_expense, 0.001);
    }

    /** Every month of the results page: no revenue, no ECL, no portfolio, and the balance sheet balances. */
    private function assertNothingLeftOnTheStatements($user, $study): void
    {
        $monthly = $this->props($this->actingAs($user)->get($this->studyUrl($study->company_id, $study->id, 'results'))->assertOk())['monthly'];
        foreach ($monthly as $month => $row) {
            $this->assertEqualsWithDelta(0, $row['total_revenue'], 0.001, "revenue of {$month}");
            $this->assertEqualsWithDelta(0, $row['ecl_provision'], 0.001, "ECL of {$month}");
            $this->assertEqualsWithDelta(0, $row['bs_portfolio'], 0.001, "portfolio of {$month}");
            $this->assertEqualsWithDelta(0, $row['bs_check'], 0.05, "balance sheet of {$month}");
        }
    }

    // no row lends any more: the last calculation goes too, as on the Consumer Finance page. It stayed, so the statements
    // kept its income, ECL and portfolio, and a sale of Ijara loans kept selling the loans of the rows removed.
    public function test_saving_no_rows_or_calculating_without_rows_removes_the_last_calculation(): void
    {
        [$user, $study, $url] = $this->soldStudy();
        $this->assertSame(24, DB::table('ijara_projection_results')->where('study_id', $study->id)->count());
        // saving rows keeps the last calculation until Calculate is pressed
        $this->actingAs($user)->post($url, ['rows' => [$this->ijaraRow()]])->assertRedirect();
        $this->assertSame(24, DB::table('ijara_projection_results')->where('study_id', $study->id)->count());

        $this->actingAs($user)->post($url, ['rows' => []])->assertRedirect();

        $this->assertSame(0, DB::table('ijara_projection_results')->where('study_id', $study->id)->count());
        $this->assertTheSaleSellsNothing($study->id);
        $this->assertNothingLeftOnTheStatements($user, $study);

        [$user, $other, $otherUrl] = $this->soldStudy();
        DB::table('ijara_projection_rows')->where('study_id', $other->id)->delete();

        $this->actingAs($user)->post($otherUrl . '/calculate')->assertSessionHasErrors('rows');

        $this->assertSame(0, DB::table('ijara_projection_results')->where('study_id', $other->id)->count());
        $this->assertTheSaleSellsNothing($other->id);
        $this->assertNothingLeftOnTheStatements($user, $other);
    }
}
