<?php

namespace Tests\Feature\Studies;

use App\Services\LoanEngine;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ActsOnStudies;
use Tests\Concerns\BuildsCompany;
use Tests\Concerns\BuildsStreamPages;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  FinVero NBFS — The Reverse Factoring page (Save, Calculate, report)
//  Location: tests/Feature/Studies/ReverseFactoringPageTest.php
//
//  Example: 1,000,000 financed in January 2026 for 12 months, CBE 22 % + spread 2 % = 24 %,
//  the client repays the principal in 12 equal slices (variable schedule) plus interest on the falling balance.
//  The bank funds 80 % (800,000) at CBE + bank margin 2 % = 24 %.
//
//  Payment structures (interest / installment): monthly-monthly, quarterly-quarterly, semi-annual…
// ══════════════════════════════════════════════════════════════════
class ReverseFactoringPageTest extends TestCase
{
    use ActsOnStudies;
    use BuildsCompany;
    use BuildsStreamPages;

    private function setupRf(array $studyOverride = []): array
    {
        return $this->streamSetup('reverse_factoring', 'sales/reverse-factoring', $studyOverride);
    }

    private function rfRow(array $override = []): array
    {
        return array_merge([
            'client_name'       => 'Anchor A',
            'tenor_months'      => 12,
            'spread_rate'       => 2,
            'payment_structure' => 'm_interest_m_installment',
            'portfolio_by_year' => [1000000],
        ], $override);
    }

    private function calculated(array $rowOverride = [], array $studyOverride = []): array
    {
        [$company, $user, $study, $url] = $this->setupRf($studyOverride);
        $this->actingAs($user)->post($url, ['rows' => [$this->rfRow($rowOverride)]])->assertRedirect();
        $this->actingAs($user)->post($url . '/calculate')->assertRedirect();

        return [$company, $user, $study, $url];
    }

    private function res(int $studyId, string $month): object
    {
        return $this->resultRow('reverse_factoring_projection_results', $studyId, $month);
    }

    private function variable(float $principal, string $interval = 'monthly'): array
    {
        return LoanEngine::generate([
            'principal' => $principal, 'annual_rate' => 0.24, 'term_months' => 12, 'disbursement_date' => '2026-01-01',
            'payment_timing' => 'end', 'installment_interval' => $interval, 'schedule_type' => 'variable',
            'corridor_changes' => [['date' => '2026-01-01', 'corridor_rate' => 0.22, 'margin' => 0.02]],
        ]);
    }

    private function total(string $column, int $studyId): float
    {
        return (float) DB::table('reverse_factoring_projection_results')->where('study_id', $studyId)->sum($column);
    }

    // ── The page and Save ────────────────────────────────────────────────────

    public function test_the_page_opens_with_what_it_needs(): void
    {
        [, $user, , $url] = $this->setupRf();

        $response = $this->actingAs($user)->get($url)->assertOk();
        $props    = $this->props($response);

        $this->assertSame('FinancialStudies/Sales/ReverseFactoringProjection', $this->pageName($response));
        foreach (['company', 'study', 'sectionStatuses', 'savedRows', 'savedResults'] as $key) {
            $this->assertArrayHasKey($key, $props);
        }
    }

    public function test_saving_stores_the_row_and_the_payment_structure(): void
    {
        [, $user, $study, $url] = $this->setupRf();

        $this->actingAs($user)->post($url, ['rows' => [$this->rfRow(['payment_structure' => 'q_interest_q_installment', 'tenor_months' => 18])]])->assertRedirect();

        $row = DB::table('reverse_factoring_projection_rows')->where('study_id', $study->id)->first();
        $this->assertSame('Anchor A', $row->investing_category);
        $this->assertSame(18, (int) $row->tenor_months);
        $this->assertSame('q_interest_q_installment', $row->loan_nature);
        $this->assertSame('quarterly', $row->installment_interval);          // the structure decides the installment interval
        $this->assertSame('variable', $row->loan_type);                      // reverse factoring always repays equal principal slices
        $amounts = json_decode($row->portfolio_by_year, true);
        $this->assertCount(24, $amounts);
        $this->assertEquals(1000000, $amounts[0]);
        $this->assertEquals(80, json_decode($row->funding_loans_pct, true)[0]);
    }

    public function test_saving_again_replaces_the_old_rows(): void
    {
        [, $user, $study, $url] = $this->setupRf();
        $this->actingAs($user)->post($url, ['rows' => [$this->rfRow(), $this->rfRow(['client_name' => 'Anchor B'])]]);
        $this->assertSame(2, DB::table('reverse_factoring_projection_rows')->where('study_id', $study->id)->count());

        $this->actingAs($user)->post($url, ['rows' => [$this->rfRow(['client_name' => 'Anchor C'])]]);

        $this->assertSame(['Anchor C'], DB::table('reverse_factoring_projection_rows')->where('study_id', $study->id)->pluck('investing_category')->all());
    }

    public function test_calculating_without_saved_rows_asks_to_save_first(): void
    {
        [, $user, $study, $url] = $this->setupRf();

        $this->actingAs($user)->post($url . '/calculate')->assertSessionHasErrors('rows');

        $this->assertSame(0, DB::table('reverse_factoring_projection_results')->where('study_id', $study->id)->count());
    }

    // ── Calculate: the client side ───────────────────────────────────────────

    public function test_calculating_stores_one_result_row_per_study_month(): void
    {
        [, , $study] = $this->calculated();

        $months = DB::table('reverse_factoring_projection_results')->where('study_id', $study->id)->orderBy('month')->pluck('month')->map(fn ($m) => substr($m, 0, 7))->all();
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
        $this->assertEquals(10000, $january->admin_fee_income);
        $this->assertEquals(10000, $january->ecl_provision);
        $this->assertEquals(0, $january->interest_income);
    }

    public function test_the_principal_comes_back_in_twelve_equal_slices_with_interest_on_the_falling_balance(): void
    {
        [, , $study] = $this->calculated();

        $february = $this->res($study->id, '2026-02');
        $march    = $this->res($study->id, '2026-03');

        $this->assertEqualsWithDelta(1000000 / 12, (float) $february->principal_collected, 0.01);
        $this->assertEqualsWithDelta(1000000 / 12, (float) $march->principal_collected, 0.01);
        $this->assertEqualsWithDelta(1000000 * 0.24 * 31 / 360, (float) $february->interest_income, 0.01);               // on the full balance, 31 days
        $this->assertEqualsWithDelta((1000000 - 1000000 / 12) * 0.24 * 28 / 360, (float) $march->interest_income, 0.01);  // then on the smaller balance, 28 days
    }

    public function test_the_client_results_agree_with_an_independent_loan_schedule(): void
    {
        [, , $study] = $this->calculated();

        foreach ($this->variable(1000000)['schedule'] as $row) {
            if ($row['row_type'] !== 'payment') {
                continue;
            }
            $result = $this->res($study->id, substr($row['date'], 0, 7));
            $this->assertEqualsWithDelta($row['interest'], (float) $result->interest_income, 0.01, $row['date']);
            $this->assertEqualsWithDelta($row['closing_balance'], (float) $result->outstanding_portfolio, 0.01, $row['date']);
        }
        $this->assertEqualsWithDelta(1000000, $this->total('principal_collected', $study->id), 0.1);                      // everything comes back
        $this->assertEqualsWithDelta(0, (float) $this->res($study->id, '2027-01')->outstanding_portfolio, 0.01);
    }

    public function test_the_general_assumptions_change_the_client_rate(): void
    {
        [, , $study] = $this->calculated([], ['general_assumptions' => ['cbe_corridor' => array_fill(0, 24, 25)]]);

        $this->assertEqualsWithDelta(1000000 * 0.27 * 31 / 360, (float) $this->res($study->id, '2026-02')->interest_income, 0.01);
    }

    public function test_the_credit_loss_reserve_follows_the_balance_down(): void
    {
        [, , $study] = $this->calculated();

        $this->assertEqualsWithDelta(0.01 * 1000000, (float) $this->res($study->id, '2026-01')->ecl_provision, 0.01);
        $february = $this->res($study->id, '2026-02');
        $this->assertEqualsWithDelta(0.01 * ((float) $february->outstanding_portfolio - 1000000), (float) $february->ecl_provision, 0.02);   // a release
        $this->assertEqualsWithDelta(0, $this->total('ecl_provision', $study->id), 0.15);                                                      // all released by the end
    }

    // ── Quarterly interest ───────────────────────────────────────────────────

    public function test_quarterly_interest_is_earned_every_month_and_received_every_third_month(): void
    {
        [, , $study] = $this->calculated(['payment_structure' => 'q_interest_q_installment']);
        $client = $this->variable(1000000, 'quarterly')['summary']['total_interest'];

        $this->assertEquals(0, $this->res($study->id, '2026-02')->interest_income);
        $this->assertEquals(0, $this->res($study->id, '2026-03')->interest_income);
        $this->assertGreaterThan(0, (float) $this->res($study->id, '2026-04')->interest_income);
        $this->assertEqualsWithDelta($client, $this->total('interest_income', $study->id), 0.1);                // all the interest is received in the end
        $this->assertEqualsWithDelta($this->total('interest_income', $study->id), $this->total('accrued_revenue', $study->id), 0.1);   // and was earned month by month
    }

    public function test_unpaid_client_interest_builds_up_and_clears_on_the_balance_sheet(): void
    {
        [, , $study] = $this->calculated(['payment_structure' => 'q_interest_q_installment']);

        $february = (float) $this->res($study->id, '2026-02')->bs_accrued_revenue;
        $march    = (float) $this->res($study->id, '2026-03')->bs_accrued_revenue;

        $this->assertGreaterThan(0, $february);
        $this->assertGreaterThan($february, $march);
        $this->assertEqualsWithDelta(0, (float) $this->res($study->id, '2026-04')->bs_accrued_revenue, 0.01);
        $this->assertEqualsWithDelta(0, (float) $this->res($study->id, '2027-01')->bs_accrued_revenue, 0.01);
    }

    public function test_monthly_interest_leaves_nothing_on_the_balance_sheet(): void
    {
        [, , $study] = $this->calculated();

        $this->assertEqualsWithDelta(0, $this->total('bs_accrued_revenue', $study->id), 0.001);
        $this->assertEqualsWithDelta(0, $this->total('bs_accrued_expense', $study->id), 0.001);
    }

    public function test_a_semi_annual_structure_pays_the_interest_twice_a_year(): void
    {
        [, , $study] = $this->calculated(['payment_structure' => 's_interest_s_installment']);

        $paid = DB::table('reverse_factoring_projection_results')->where('study_id', $study->id)->where('interest_income', '>', 0)->count();

        $this->assertSame(2, $paid);
    }

    // ── Interest collected more often than the installments (fix G, as Vero) ─────────────────
    // LoanEngine collects interest only with the installments, so these structures used to collect their interest
    // every 3 (or 6) months like the installments. Example: 1,000,000 for 12 months at 24 %, principal 250,000 a
    // quarter: February collects January's interest 1,000,000 × 24 % × 31 ÷ 360 = 20,666.67.

    public function test_monthly_interest_with_quarterly_installments_is_collected_every_month(): void
    {
        [, , $study] = $this->calculated(['payment_structure' => 'm_interest_q_installment']);
        $schedule = $this->variable(1000000, 'quarterly');

        foreach (['2026-02' => 31, '2026-03' => 28] as $month => $days) {
            $this->assertEqualsWithDelta(1000000 * 0.24 * $days / 360, (float) $this->res($study->id, $month)->interest_income, 0.01, $month);
            $this->assertEquals(0, $this->res($study->id, $month)->principal_collected, $month);         // the principal stays quarterly
            $this->assertEqualsWithDelta(0, (float) $this->res($study->id, $month)->bs_accrued_revenue, 0.01, $month);
        }
        $this->assertEqualsWithDelta(250000, (float) $this->res($study->id, '2026-04')->principal_collected, 0.01);
        $this->assertEqualsWithDelta(1000000 * 0.24 * 31 / 360, (float) $this->res($study->id, '2026-04')->interest_income, 0.02);  // March's interest
        // the same interest in total, and in the income statement month by month
        $this->assertEqualsWithDelta($schedule['summary']['total_interest'], $this->total('interest_income', $study->id), 0.1);
        $this->assertEqualsWithDelta($this->total('accrued_revenue', $study->id), $this->total('interest_income', $study->id), 0.1);
        $this->assertEqualsWithDelta(0, $this->total('bs_accrued_revenue', $study->id), 0.05);
    }

    public function test_monthly_interest_takes_a_corridor_change_inside_the_quarter(): void
    {
        // The corridor falls from 22 % to 20 % in February. Monthly interest is priced month by month, also inside the
        // quarterly installment (phase 3, same rule in Vero): February's row (January, 31 days) at 24 % = 20,666.67,
        // March's (February, 28 days) at 22 % = 17,111.11, April's (March, 31 days) at 22 % = 18,944.44.
        // It used to keep the quarter's first rate: 18,666.67 in March and 20,666.67 in April.
        [, , $study] = $this->calculated(['payment_structure' => 'm_interest_q_installment'],
            ['general_assumptions' => ['cbe_corridor' => array_merge([22], array_fill(0, 23, 20))]]);

        $this->assertEqualsWithDelta(20666.67, (float) $this->res($study->id, '2026-02')->interest_income, 0.01);
        $this->assertEqualsWithDelta(17111.11, (float) $this->res($study->id, '2026-03')->interest_income, 0.01);
        $this->assertEqualsWithDelta(18944.44, (float) $this->res($study->id, '2026-04')->interest_income, 0.01);
    }

    public function test_quarterly_interest_keeps_the_rate_of_the_quarter_it_started_with(): void
    {
        // the same change for interest paid quarterly: January–March stays at 24 % (earned 20,666.67 + 18,666.67 +
        // 20,666.66 = 60,000.00, received in April), the quarter April–June is the first at 22 %: May earns April's
        // 30 days on 750,000 = 13,750.00
        [, , $study] = $this->calculated(['payment_structure' => 'q_interest_q_installment'],
            ['general_assumptions' => ['cbe_corridor' => array_merge([22], array_fill(0, 23, 20))]]);

        $this->assertEqualsWithDelta(18666.67, (float) $this->res($study->id, '2026-03')->accrued_revenue, 0.01);
        $this->assertEqualsWithDelta(20666.66, (float) $this->res($study->id, '2026-04')->accrued_revenue, 0.02);
        $this->assertEqualsWithDelta(60000.00, (float) $this->res($study->id, '2026-04')->interest_income, 0.01);
        $this->assertEqualsWithDelta(13750.00, (float) $this->res($study->id, '2026-05')->accrued_revenue, 0.01);
    }

    public function test_quarterly_interest_with_semi_annual_installments_is_collected_every_third_month(): void
    {
        [, , $study] = $this->calculated(['payment_structure' => 'q_interest_s_installment']);

        $collected = DB::table('reverse_factoring_projection_results')->where('study_id', $study->id)->where('interest_income', '>', 0)
            ->orderBy('month')->pluck('month')->map(fn ($m) => substr($m, 0, 7))->all();
        $this->assertSame(['2026-04', '2026-07', '2026-10', '2027-01'], $collected);
        // April collects February to April's interest on the full 1,000,000 (Jan + Feb + Mar days)
        $this->assertEqualsWithDelta(1000000 * 0.24 * (31 + 28 + 31) / 360, (float) $this->res($study->id, '2026-04')->interest_income, 0.02);
        $this->assertEquals(0, $this->res($study->id, '2026-04')->principal_collected);                    // the first installment is in July
        $this->assertEqualsWithDelta(500000, (float) $this->res($study->id, '2026-07')->principal_collected, 0.01);
        $this->assertEqualsWithDelta(0, (float) $this->res($study->id, '2026-04')->bs_accrued_revenue, 0.01);
        $this->assertGreaterThan(0, (float) $this->res($study->id, '2026-05')->bs_accrued_revenue);
    }

    public function test_the_bank_pays_its_interest_on_the_same_interval_and_the_report_shows_it(): void
    {
        [, $user, $study, $url] = $this->calculated(['payment_structure' => 'm_interest_q_installment']);

        // the bank lends 80 % at CBE 22 % + 2 %: February pays January's interest 800,000 × 24 % × 31 ÷ 360
        $this->assertEqualsWithDelta(800000 * 0.24 * 31 / 360, (float) $this->res($study->id, '2026-02')->bank_funding_cost, 0.01);
        $this->assertEqualsWithDelta(0, (float) $this->res($study->id, '2026-02')->bs_accrued_expense, 0.01);

        $loan = $this->actingAs($user)->getJson($url . '/report')->assertOk()->json('loans.0');
        $february = collect($loan['client_schedule'])->firstWhere('date', '2026-02-01');
        $this->assertEqualsWithDelta(1000000 * 0.24 * 31 / 360, (float) $february['interest_payment'], 0.01);
        $this->assertEqualsWithDelta((float) $this->res($study->id, '2026-02')->bank_funding_cost,
            (float) collect($loan['bank_schedule'])->firstWhere('date', '2026-02-01')['interest_payment'], 0.01);
    }

    // ── The bank side ────────────────────────────────────────────────────────

    // Fix RF2: the principal repaid to the bank comes from the bank loan's own schedule (it used to be the client's
    // principal × the bank share in the Financial Results). Quarterly: 800,000 ÷ 4 = 200,000 each quarter.
    public function test_the_principal_repaid_to_the_bank_comes_from_the_bank_loan_schedule(): void
    {
        [, , $study] = $this->calculated(['payment_structure' => 'q_interest_q_installment']);

        $this->assertEquals(0, $this->res($study->id, '2026-02')->bank_principal_repaid);
        $this->assertEqualsWithDelta(200000, (float) $this->res($study->id, '2026-04')->bank_principal_repaid, 0.01);
        $this->assertEqualsWithDelta(800000, $this->total('bank_principal_repaid', $study->id), 0.05);
    }

    public function test_the_bank_funds_its_share_and_the_bank_interest_is_paid_with_the_client_schedule(): void
    {
        [, , $study] = $this->calculated(['payment_structure' => 'q_interest_q_installment']);

        $this->assertEquals(0, $this->res($study->id, '2026-02')->bank_funding_cost);                              // quarterly: no cash in the first two months
        $this->assertGreaterThan(0, (float) $this->res($study->id, '2026-04')->bank_funding_cost);
        $this->assertLessThan($this->total('interest_income', $study->id), $this->total('bank_funding_cost', $study->id));   // the bank costs less than the client pays
    }

    public function test_with_no_bank_share_there_is_no_bank_interest(): void
    {
        [, , $study] = $this->calculated(['funding_loans_pct' => array_fill(0, 24, 0)]);

        $this->assertSame(0.0, $this->total('bank_funding_cost', $study->id));
        $this->assertSame(0.0, $this->total('accrued_expense', $study->id));
    }

    // ── Status dots, report, safety ──────────────────────────────────────────

    public function test_calculating_twice_does_not_double_the_results(): void
    {
        [, $user, $study, $url] = $this->calculated();

        $this->actingAs($user)->post($url . '/calculate');

        $this->assertSame(24, DB::table('reverse_factoring_projection_results')->where('study_id', $study->id)->count());
        $this->assertEqualsWithDelta(1000000, $this->total('principal_collected', $study->id), 0.1);
    }

    public function test_the_section_walks_through_saved_calculated_and_stale(): void
    {
        [, $user, $study, $url] = $this->setupRf();

        $this->actingAs($user)->post($url, ['rows' => [$this->rfRow()]]);
        $this->assertSame(['is_saved' => true, 'is_calculated' => false, 'needs_recalculation' => false], $this->sectionFlags($study->id, 'reverse_factoring'));

        $this->actingAs($user)->post($url . '/calculate');
        $this->assertSame(['is_saved' => true, 'is_calculated' => true, 'needs_recalculation' => false], $this->sectionFlags($study->id, 'reverse_factoring'));

        $this->actingAs($user)->post($url, ['rows' => [$this->rfRow(['tenor_months' => 6])]]);
        $this->assertTrue($this->sectionFlags($study->id, 'reverse_factoring')['needs_recalculation']);
    }

    public function test_the_loan_report_shows_the_client_loan_and_the_bank_loan_side_by_side(): void
    {
        [, $user, , $url] = $this->calculated();

        $loan = $this->actingAs($user)->getJson($url . '/report')->assertOk()->json('loans.0');

        $this->assertSame('Anchor A', $loan['client_name']);
        $this->assertSame('m_interest_m_installment', $loan['payment_structure']);
        $this->assertEquals(1000000, $loan['client_principal']);
        $this->assertEquals(800000, $loan['bank_principal']);
        $this->assertEqualsWithDelta(24.0, $loan['client_rate_pct'], 0.0001);
        $this->assertEqualsWithDelta(80.0, $loan['bank_loans_pct'], 0.0001);
    }

    public function test_the_loan_report_can_be_downloaded_as_excel(): void
    {
        [, $user, , $url] = $this->calculated();

        $response = $this->actingAs($user)->get($url . '/report/export')->assertOk();

        $this->assertStringContainsString('spreadsheetml', $response->headers->get('content-type'));
    }

    public function test_a_user_of_another_company_cannot_use_this_study(): void
    {
        [, , $study, $url] = $this->calculated();
        $stranger = $this->makeUser('manager');

        $this->assertContains($this->actingAs($stranger)->get($url)->getStatusCode(), [403, 404]);
        $this->assertContains($this->actingAs($stranger)->post($url, ['rows' => [$this->rfRow(['client_name' => 'Hacked'])]])->getStatusCode(), [403, 404]);
        $this->assertSame(['Anchor A'], DB::table('reverse_factoring_projection_rows')->where('study_id', $study->id)->pluck('investing_category')->all());
    }

    // ── Bank interest: the bank share is applied once ─────────────

    public function test_the_bank_interest_is_the_interest_of_the_bank_loan_on_its_share_only_once(): void
    {
        // The bank lends 800,000 (80 %). Its interest is the interest of THAT loan (24 % on 800,000 → 16,533.33 in February).
        [, , $study] = $this->calculated();
        $bank = $this->variable(800000);

        $this->assertEqualsWithDelta(16533.33, (float) $this->res($study->id, '2026-02')->bank_funding_cost, 0.01);
        $this->assertEqualsWithDelta($bank['summary']['total_interest'], $this->total('bank_funding_cost', $study->id), 0.1);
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
    // kept its interest, ECL and portfolio.
    public function test_saving_no_rows_or_calculating_without_rows_removes_the_last_calculation(): void
    {
        [, $user, $study, $url] = $this->calculated();
        $this->assertSame(24, DB::table('reverse_factoring_projection_results')->where('study_id', $study->id)->count());
        // saving rows keeps the last calculation until Calculate is pressed
        $this->actingAs($user)->post($url, ['rows' => [$this->rfRow()]])->assertRedirect();
        $this->assertSame(24, DB::table('reverse_factoring_projection_results')->where('study_id', $study->id)->count());

        $this->actingAs($user)->post($url, ['rows' => []])->assertRedirect();

        $this->assertSame(0, DB::table('reverse_factoring_projection_results')->where('study_id', $study->id)->count());
        $this->assertNothingLeftOnTheStatements($user, $study);

        [, $user, $other, $otherUrl] = $this->calculated();
        DB::table('reverse_factoring_projection_rows')->where('study_id', $other->id)->delete();

        $this->actingAs($user)->post($otherUrl . '/calculate')->assertSessionHasErrors('rows');

        $this->assertSame(0, DB::table('reverse_factoring_projection_results')->where('study_id', $other->id)->count());
        $this->assertNothingLeftOnTheStatements($user, $other);
    }
}
