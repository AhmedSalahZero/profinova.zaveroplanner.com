<?php

namespace Tests\Feature\Studies;

use App\Services\LoanEngine;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ActsOnStudies;
use Tests\Concerns\BuildsCompany;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  FinVero NBFS — The Leasing projection page (Save, Calculate, report)
//  Location: tests/Feature/Studies/LeasingPageTest.php
//
//  Example (the one on the Leasing page): 1,000,000 disbursed in January 2026, 24 months, monthly,
//  CBE 22 % + client spread 2 % = 24 %, 20 % equity / 80 % bank loan at CBE + bank margin 2 % = 24 %.
//  Every request goes through the real page handlers.
// ══════════════════════════════════════════════════════════════════
class LeasingPageTest extends TestCase
{
    use ActsOnStudies;
    use BuildsCompany;

    private function setup2(): array
    {
        $company = $this->makeCompany();
        $user    = $this->makeUser('manager', $company);
        $study   = $this->makeStudy($company, ['products' => ['leasing'], 'duration_years' => 2, 'study_end_date' => '2027-12-31']);

        return [$company, $user, $study, $this->studyUrl($company, $study->id, 'sales/leasing')];
    }

    public function test_the_page_opens_with_what_it_needs(): void
    {
        [, $user, , $url] = $this->setup2();

        $response = $this->actingAs($user)->get($url)->assertOk();
        $props    = $this->props($response);

        $this->assertSame('FinancialStudies/Sales/LeasingProjection', $this->pageName($response));
        foreach (['company', 'study', 'sectionStatuses', 'savedRows', 'savedResults', 'gaMarginLeasing', 'cbeCorridor', 'cbeChanges'] as $key) {
            $this->assertArrayHasKey($key, $props);
        }
    }

    public function test_saving_stores_the_rows_with_a_value_for_every_month(): void
    {
        [, $user, $study, $url] = $this->setup2();

        $this->actingAs($user)->post($url, ['rows' => [$this->leasingRow(['tenor_months' => 36, 'spread_rate' => 3.5])]])->assertRedirect();

        $row = DB::table('leasing_projection_rows')->where('study_id', $study->id)->first();
        $this->assertSame(36, (int) $row->tenor_months);
        $this->assertEquals(3.5, $row->spread_rate);
        $amounts = json_decode($row->portfolio_by_year, true);
        $this->assertCount(24, $amounts);                                              // 2 years × 12 months
        $this->assertEquals(1000000, $amounts[0]);
        $this->assertEquals(0, $amounts[1]);
        $this->assertEquals(1, json_decode($row->admin_fee_monthly, true)[0]);         // defaults: admin fee 1 %, ECL 1 %
        $this->assertEquals(1, json_decode($row->ecl_rate_monthly, true)[0]);
        $this->assertEquals(20, json_decode($row->funding_equity_pct, true)[0]);       // 20 % equity / 80 % bank
        $this->assertEquals(80, json_decode($row->funding_loans_pct, true)[0]);
    }

    // Round 2 (scenario "leasing-loan-types"): a loan paid at the beginning has its first installment in the disbursement
    // month; that month's portfolio held both the amount lent and the balance after the installment (and the ECL on
    // both), so FinVero's balance sheet was out by every such loan of the month. One loan: 1,000,000 → 2 × in January.
    public function test_a_loan_paid_at_the_beginning_is_in_the_portfolio_once_in_its_first_month(): void
    {
        [, $user, $study, $url] = $this->setup2();
        $this->actingAs($user)->post($url, ['rows' => [$this->leasingRow(['loan_nature' => 'fixed_at_beginning'])]])->assertRedirect();
        $this->actingAs($user)->post($url.'/calculate')->assertRedirect();

        $january = DB::table('leasing_projection_results')->where('study_id', $study->id)->where('month', '2026-01-01')->first();
        $this->assertGreaterThan(0, (float) $january->principal_collected, 'the first installment is paid in January');
        $this->assertEqualsWithDelta(1000000 - (float) $january->principal_collected, (float) $january->outstanding_portfolio, 0.01);
    }

    // Phase 4 (the user's decision): only the Grace loan types have a grace period. A normal or step row sent with one is
    // refused and the saved rows stay as they were; a Grace type keeps its grace.
    public function test_a_normal_or_step_row_with_a_grace_is_refused(): void
    {
        [, $user, $study, $url] = $this->setup2();
        $this->actingAs($user)->post($url, ['rows' => [$this->leasingRow(['tenor_months' => 12])]])->assertRedirect();

        foreach (['normal', 'step_up', 'step_down'] as $type) {
            $this->actingAs($user)->post($url, ['rows' => [$this->leasingRow(['loan_type' => $type, 'grace_months' => 3])]])
                ->assertSessionHasErrors('rows.0.grace_months');
        }
        $this->assertSame([12], DB::table('leasing_projection_rows')->where('study_id', $study->id)->pluck('tenor_months')->map(fn ($v) => (int) $v)->all());

        $this->actingAs($user)->post($url, ['rows' => [$this->leasingRow(['loan_type' => 'grace_cap', 'grace_months' => 3])]])->assertSessionHasNoErrors();
        $this->assertSame(3, (int) DB::table('leasing_projection_rows')->where('study_id', $study->id)->value('grace_months'));
    }

    public function test_saving_again_replaces_the_old_rows(): void
    {
        [, $user, $study, $url] = $this->setup2();
        $this->actingAs($user)->post($url, ['rows' => [$this->leasingRow(), $this->leasingRow(['tenor_months' => 12])]]);
        $this->assertSame(2, DB::table('leasing_projection_rows')->where('study_id', $study->id)->count());

        $this->actingAs($user)->post($url, ['rows' => [$this->leasingRow(['tenor_months' => 48])]]);

        $this->assertSame([48], DB::table('leasing_projection_rows')->where('study_id', $study->id)->pluck('tenor_months')->map(fn ($v) => (int) $v)->all());
    }

    public function test_calculating_without_saved_rows_asks_to_save_first(): void
    {
        [, $user, $study, $url] = $this->setup2();

        $this->actingAs($user)->post($url . '/calculate')->assertSessionHasErrors('rows');

        $this->assertSame(0, DB::table('leasing_projection_results')->where('study_id', $study->id)->count());
    }

    public function test_calculating_stores_one_result_row_per_study_month(): void
    {
        [, $user, $study, $url] = $this->setup2();
        $this->actingAs($user)->post($url, ['rows' => [$this->leasingRow()]]);

        $this->actingAs($user)->post($url . '/calculate')->assertRedirect();

        $months = DB::table('leasing_projection_results')->where('study_id', $study->id)->orderBy('month')->pluck('month')->map(fn ($m) => substr($m, 0, 7))->all();
        $this->assertCount(24, $months);
        $this->assertSame('2026-01', $months[0]);
        $this->assertSame('2027-12', $months[23]);
    }

    public function test_the_january_disbursement_fee_and_provision_are_calculated(): void
    {
        [, $user, $study, $url] = $this->setup2();
        $this->actingAs($user)->post($url, ['rows' => [$this->leasingRow()]]);
        $this->actingAs($user)->post($url . '/calculate');

        $january = DB::table('leasing_projection_results')->where('study_id', $study->id)->where('month', '2026-01-01')->first();

        $this->assertEquals(1000000, $january->new_disbursements);
        $this->assertEquals(1000000, $january->outstanding_portfolio);
        $this->assertEquals(10000, $january->admin_fee_income);                        // 1 %
        $this->assertEquals(10000, $january->ecl_provision);                           // 1 % of the portfolio
        $this->assertEquals(0, $january->interest_income);                             // interest starts one month later (paid at the end)
    }

    public function test_the_client_interest_is_the_cbe_rate_plus_the_spread(): void
    {
        [, $user, $study, $url] = $this->setup2();
        $this->actingAs($user)->post($url, ['rows' => [$this->leasingRow()]]);
        $this->actingAs($user)->post($url . '/calculate');

        $february = DB::table('leasing_projection_results')->where('study_id', $study->id)->where('month', '2026-02-01')->first();

        $this->assertEqualsWithDelta(20666.67, (float) $february->interest_income, 0.01);              // 1,000,000 × (22 % + 2 %) × 31 ÷ 360
        $this->assertEqualsWithDelta(1000000 - 32342.84, (float) $february->outstanding_portfolio, 1);
    }

    public function test_the_bank_interest_is_the_bank_share_at_the_cbe_rate_plus_the_bank_margin(): void
    {
        [, $user, $study, $url] = $this->setup2();
        $this->actingAs($user)->post($url, ['rows' => [$this->leasingRow()]]);
        $this->actingAs($user)->post($url . '/calculate');

        $february = DB::table('leasing_projection_results')->where('study_id', $study->id)->where('month', '2026-02-01')->first();

        $this->assertEqualsWithDelta(16533.33, (float) $february->bank_funding_cost, 0.01);          // 800,000 × (22 % + 2 %) × 31 ÷ 360
    }

    public function test_the_results_agree_with_an_independent_loan_schedule(): void
    {
        [, $user, $study, $url] = $this->setup2();
        $this->actingAs($user)->post($url, ['rows' => [$this->leasingRow()]]);
        $this->actingAs($user)->post($url . '/calculate');

        $schedule = LoanEngine::generate([
            'principal' => 1000000, 'annual_rate' => 0.24, 'term_months' => 24, 'disbursement_date' => '2026-01-01',
            'payment_timing' => 'end', 'installment_interval' => 'monthly', 'schedule_type' => 'normal',
            'corridor_changes' => [['date' => '2026-01-01', 'corridor_rate' => 0.22, 'margin' => 0.02]],
        ])['schedule'];

        foreach ($schedule as $row) {
            if ($row['row_type'] !== 'payment' || substr($row['date'], 0, 7) > '2027-12') {
                continue;
            }
            $result = DB::table('leasing_projection_results')->where('study_id', $study->id)->where('month', $row['date'])->first();
            $this->assertEqualsWithDelta($row['interest'], (float) $result->interest_income, 0.01, $row['date']);
            $this->assertEqualsWithDelta($row['closing_balance'], (float) $result->outstanding_portfolio, 0.01, $row['date']);
        }
    }

    public function test_the_general_assumptions_change_the_client_rate(): void
    {
        [$company, $user, $study, $url] = $this->setup2();
        $this->actingAs($user)->post($this->studyUrl($company, $study->id, 'general-assumptions'), [
            'assumptions' => ['cbe_corridor' => array_fill(0, 24, 25)],                              // CBE 25 % instead of 22 %
        ]);
        $this->actingAs($user)->post($url, ['rows' => [$this->leasingRow()]]);
        $this->actingAs($user)->post($url . '/calculate');

        $february = DB::table('leasing_projection_results')->where('study_id', $study->id)->where('month', '2026-02-01')->first();

        $this->assertEqualsWithDelta(1000000 * 0.27 * 31 / 360, (float) $february->interest_income, 0.01);   // 25 % + 2 %
    }

    public function test_calculating_twice_does_not_double_the_results(): void
    {
        [, $user, $study, $url] = $this->setup2();
        $this->actingAs($user)->post($url, ['rows' => [$this->leasingRow()]]);

        $this->actingAs($user)->post($url . '/calculate');
        $this->actingAs($user)->post($url . '/calculate');

        $this->assertSame(24, DB::table('leasing_projection_results')->where('study_id', $study->id)->count());
    }

    public function test_the_loan_report_shows_the_client_loan_and_the_bank_loan_side_by_side(): void
    {
        [, $user, , $url] = $this->setup2();
        $this->actingAs($user)->post($url, ['rows' => [$this->leasingRow()]]);

        $report = $this->actingAs($user)->getJson($url . '/report')->assertOk()->json();
        $loan   = $report['loans'][0];

        $this->assertSame(1, $report['total_loans']);
        $this->assertEquals(1000000, $loan['full_disbursement']);
        $this->assertEquals(1000000, $loan['client_principal']);
        $this->assertEquals(800000, $loan['bank_principal']);                          // 80 % funded by the bank
        $this->assertEquals(24.0, $loan['client_rate_pct']);                           // CBE 22 % + spread 2 %
        $this->assertEquals(24.0, $loan['bank_rate_pct']);                             // CBE 22 % + bank margin 2 %
        $this->assertEquals(2.0, $loan['bank_margin_pct']);
    }

    public function test_the_loan_report_can_be_downloaded_as_excel(): void
    {
        [, $user, , $url] = $this->setup2();
        $this->actingAs($user)->post($url, ['rows' => [$this->leasingRow()]]);

        $response = $this->actingAs($user)->get($url . '/report/export')->assertOk();

        $this->assertStringContainsString('spreadsheetml', $response->headers->get('content-type'));
        $this->assertStringContainsString('.xlsx', $response->headers->get('content-disposition'));
    }

    /** A Leasing row calculated, and a sale of its January loans (1,000,000) saved and calculated on the Securitization page. */
    private function soldStudy(): array
    {
        $company = $this->makeCompany();
        $user    = $this->makeUser('manager', $company);
        $study   = $this->makeStudy($company, [
            'products' => ['leasing', 'securitization'], 'duration_years' => 2, 'study_end_date' => '2027-12-31',
            'general_assumptions' => ['cbe_corridor' => array_fill(0, 24, 20), 'cbe_changes' => array_fill(0, 24, 0), 'margin_leasing' => array_fill(0, 24, 2)],
        ]);
        $url    = $this->studyUrl($company, $study->id, 'sales/leasing');
        $secUrl = $this->studyUrl($company, $study->id, 'sales/securitization');
        $this->actingAs($user)->post($url, ['rows' => [$this->leasingRow()]])->assertRedirect();
        $this->actingAs($user)->post($url . '/calculate')->assertRedirect();
        $this->actingAs($user)->post($secUrl, ['rows' => [[
            'revenue_stream' => 'leasing', 'disbursement_date' => '2026-01', 'securitization_date' => '2026-04-01',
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
    // kept its interest, ECL and portfolio, and a sale of leasing loans kept selling the loans of the rows removed.
    public function test_saving_no_rows_or_calculating_without_rows_removes_the_last_calculation(): void
    {
        [$user, $study, $url] = $this->soldStudy();
        $this->assertSame(24, DB::table('leasing_projection_results')->where('study_id', $study->id)->count());
        // saving rows keeps the last calculation until Calculate is pressed
        $this->actingAs($user)->post($url, ['rows' => [$this->leasingRow()]])->assertRedirect();
        $this->assertSame(24, DB::table('leasing_projection_results')->where('study_id', $study->id)->count());

        $this->actingAs($user)->post($url, ['rows' => []])->assertRedirect();

        $this->assertSame(0, DB::table('leasing_projection_results')->where('study_id', $study->id)->count());
        $this->assertTheSaleSellsNothing($study->id);
        $this->assertNothingLeftOnTheStatements($user, $study);

        [$user, $other, $otherUrl] = $this->soldStudy();
        DB::table('leasing_projection_rows')->where('study_id', $other->id)->delete();

        $this->actingAs($user)->post($otherUrl . '/calculate')->assertSessionHasErrors('rows');

        $this->assertSame(0, DB::table('leasing_projection_results')->where('study_id', $other->id)->count());
        $this->assertTheSaleSellsNothing($other->id);
        $this->assertNothingLeftOnTheStatements($user, $other);
    }
}
