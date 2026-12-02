<?php

namespace Tests\Feature\Studies;

use App\Services\LoanEngine;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ActsOnStudies;
use Tests\Concerns\BuildsCompany;
use Tests\Concerns\BuildsStreamPages;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  FinVero NBFS — The Portfolio Mortgage page (Save, Calculate)
//  Location: tests/Feature/Studies/PortfolioMortgagePageTest.php
//
//  Example: the company buys a portfolio of 12 monthly cheques worth 1,200,000 in total
//  in January 2026 (100,000 falls due each month from February 2026 to January 2027).
//  CBE 22 % + spread 2 % = 24 %, each cheque discounted by whole months at 24 % ÷ 12 = 2 % a month (Vero's rule since
//  phase 4; it used to compound 24 % ÷ 360 over the actual days): paid 1,057,534.12, discount 142,465.88.
//  The discount of each cheque is earned in equal parts from the month after the purchase to its due month.
//  The bank lends 80 % of what was paid out as ONE amortising loan over the 12 months.
//
//  Business rules proven here (from the project reference):
//   • The portfolio is carried at FACE value, the unearned discount is a Deferred Revenue liability
//   • Collections are the face value only (the discount fee is never cash)
//   • One bank loan per portfolio row, opening balance = the loan's first row
// ══════════════════════════════════════════════════════════════════
class PortfolioMortgagePageTest extends TestCase
{
    use ActsOnStudies;
    use BuildsCompany;
    use BuildsStreamPages;

    private function setupPm(array $studyOverride = []): array
    {
        return $this->streamSetup('portfolio_mortgage', 'sales/portfolio-mortgage', $studyOverride);
    }

    private function pmRow(array $override = []): array
    {
        return array_merge([
            'portfolio_name'   => 'Portfolio 1',
            'total_face_value' => 1200000,
            'tenor_months'     => 12,
            'spread_rate'      => 2,
            'purchase_month'   => 0,
        ], $override);
    }

    private function calculated(array $rowOverride = [], array $studyOverride = []): array
    {
        [$company, $user, $study, $url] = $this->setupPm($studyOverride);
        $this->actingAs($user)->post($url, ['rows' => [$this->pmRow($rowOverride)]])->assertRedirect();
        $this->actingAs($user)->post($url . '/calculate')->assertRedirect();

        return [$company, $user, $study, $url];
    }

    private function res(int $studyId, string $month): object
    {
        return $this->resultRow('portfolio_mortgage_projection_results', $studyId, $month);
    }

    /** Net amount paid for cheque number $due (falls due $due months after the purchase), calculated independently:
     *  discounted by whole months at the rate ÷ 12 (100,000 due in 6 months at 24 % → 100,000 ÷ 1.02^6 = 88,797.14). */
    private function netOfCheque(int $due, float $face = 100000, float $rate = 0.24): float
    {
        return $face / pow(1 + $rate / 12, $due);
    }

    private function totalNet(int $cheques = 12, float $face = 100000): float
    {
        $sum = 0.0;
        for ($due = 1; $due <= $cheques; $due++) {
            $sum += $this->netOfCheque($due, $face);
        }

        return $sum;
    }

    private function month(int $index): string
    {
        return \Carbon\Carbon::parse('2026-01-01')->addMonths($index)->format('Y-m');
    }

    // ── The page and Save ────────────────────────────────────────────────────

    public function test_the_page_opens_with_what_it_needs(): void
    {
        [, $user, , $url] = $this->setupPm();

        $response = $this->actingAs($user)->get($url)->assertOk();
        $props    = $this->props($response);

        $this->assertSame('FinancialStudies/Sales/PortfolioMortgageProjection', $this->pageName($response));
        foreach (['company', 'study', 'sectionStatuses', 'savedRows', 'savedResults', 'cbeCorridor', 'cbeChanges', 'gaMarginPM'] as $key) {
            $this->assertArrayHasKey($key, $props);
        }
    }

    public function test_saving_stores_the_portfolio_with_its_defaults(): void
    {
        [, $user, $study, $url] = $this->setupPm();

        $this->actingAs($user)->post($url, ['rows' => [$this->pmRow(['purchase_month' => 3, 'spread_rate' => 3.5])]])->assertRedirect();

        $row = DB::table('portfolio_mortgage_projection_rows')->where('study_id', $study->id)->first();
        $this->assertSame('Portfolio 1', $row->portfolio_name);              // the column is portfolio_name, not investing_category
        $this->assertEquals(1200000, $row->total_face_value);
        $this->assertSame(12, (int) $row->tenor_months);
        $this->assertEquals(3.5, $row->spread_rate);
        $this->assertSame(3, (int) $row->purchase_month);
        $this->assertCount(24, json_decode($row->admin_fee_monthly, true));
        $this->assertEquals(1, json_decode($row->admin_fee_monthly, true)[0]);
        $this->assertEquals(80, json_decode($row->funding_loans_pct, true)[0]);
    }

    public function test_saving_again_replaces_the_old_rows(): void
    {
        [, $user, $study, $url] = $this->setupPm();
        $this->actingAs($user)->post($url, ['rows' => [$this->pmRow(), $this->pmRow(['portfolio_name' => 'Portfolio 2'])]]);
        $this->assertSame(2, DB::table('portfolio_mortgage_projection_rows')->where('study_id', $study->id)->count());

        $this->actingAs($user)->post($url, ['rows' => [$this->pmRow(['portfolio_name' => 'Only one'])]]);

        $this->assertSame(['Only one'], DB::table('portfolio_mortgage_projection_rows')->where('study_id', $study->id)->pluck('portfolio_name')->all());
    }

    public function test_calculating_without_saved_rows_asks_to_save_first(): void
    {
        [, $user, $study, $url] = $this->setupPm();

        $this->actingAs($user)->post($url . '/calculate')->assertSessionHasErrors('rows');

        $this->assertSame(0, DB::table('portfolio_mortgage_projection_results')->where('study_id', $study->id)->count());
    }

    // ── Calculate: the purchase and the portfolio ────────────────────────────

    public function test_calculating_stores_one_result_row_per_study_month(): void
    {
        [, , $study] = $this->calculated();

        $months = DB::table('portfolio_mortgage_projection_results')->where('study_id', $study->id)->orderBy('month')->pluck('month')->map(fn ($m) => substr($m, 0, 7))->all();
        $this->assertCount(24, $months);
        $this->assertSame('2026-01', $months[0]);
        $this->assertSame('2027-12', $months[23]);
    }

    public function test_the_purchase_month_shows_the_face_value_and_what_was_paid_for_it(): void
    {
        [, , $study] = $this->calculated();

        $january = $this->res($study->id, '2026-01');

        $this->assertEqualsWithDelta(1200000, (float) $january->new_face_value, 0.05);
        $this->assertEqualsWithDelta(1057534.12, (float) $january->new_disbursements, 0.1);                 // Σ 100,000 ÷ 1.02^n, n = 1…12
        $this->assertEqualsWithDelta($this->totalNet(), (float) $january->new_disbursements, 0.1);
        $this->assertLessThan(1200000, (float) $january->new_disbursements);
        $this->assertSame(0.0, (float) $this->res($study->id, '2026-02')->new_face_value);
    }

    public function test_the_portfolio_is_carried_at_face_value_and_falls_by_one_cheque_a_month(): void
    {
        [, , $study] = $this->calculated();

        $this->assertEqualsWithDelta(1200000, (float) $this->res($study->id, '2026-01')->outstanding_portfolio, 0.05);      // face value, not the net paid
        $this->assertEqualsWithDelta(1100000, (float) $this->res($study->id, '2026-02')->outstanding_portfolio, 0.05);
        $this->assertEqualsWithDelta(100000, (float) $this->res($study->id, '2026-12')->outstanding_portfolio, 0.05);
        $this->assertSame(0.0, (float) $this->res($study->id, '2027-01')->outstanding_portfolio);                           // the last cheque has been collected
    }

    public function test_collections_are_the_face_value_only_one_cheque_each_month(): void
    {
        [, , $study] = $this->calculated();

        $this->assertSame(0.0, (float) $this->res($study->id, '2026-01')->principal_collected);
        for ($i = 1; $i <= 12; $i++) {
            $this->assertEqualsWithDelta(100000, (float) $this->res($study->id, $this->month($i))->principal_collected, 0.01, $this->month($i));
        }
        $this->assertSame(0.0, (float) $this->res($study->id, '2027-02')->principal_collected);
        $total = DB::table('portfolio_mortgage_projection_results')->where('study_id', $study->id)->sum('principal_collected');
        $this->assertEqualsWithDelta(1200000, (float) $total, 0.05);                       // no discount fee in cash
    }

    public function test_the_unearned_discount_is_a_deferred_revenue_liability_that_is_fully_earned_by_the_last_cheque(): void
    {
        [, , $study] = $this->calculated();
        $totalFee = 1200000 - $this->totalNet();

        $january = $this->res($study->id, '2026-01');

        // face value − net disbursement is booked, then earned month by month
        $this->assertEqualsWithDelta($totalFee, (float) $january->deferred_revenue + (float) $january->discount_fee_recognised, 0.1);
        $this->assertGreaterThan((float) $this->res($study->id, '2026-06')->deferred_revenue, (float) $january->deferred_revenue);
        $this->assertEqualsWithDelta(0, (float) $this->res($study->id, '2027-01')->deferred_revenue, 0.1);                  // all earned at the last due date
        $earned = DB::table('portfolio_mortgage_projection_results')->where('study_id', $study->id)->sum('discount_fee_recognised');
        $this->assertEqualsWithDelta($totalFee, (float) $earned, 0.15);
    }

    // Phase 4 (Vero's rule): the discount is earned from the month after the purchase, like the interest of the bank
    // loan that funds it, up to and including each cheque's due month. It used to start in the purchase month.
    // February 2026 earns 1/n of every cheque's discount: Σ (100,000 − 100,000 ÷ 1.02^n) ÷ n = 22,314.17;
    // January 2027 earns only the last part of the 12th cheque: (100,000 − 100,000 ÷ 1.02^12) ÷ 12 = 1,762.56.
    public function test_the_discount_is_earned_from_the_month_after_the_purchase_to_each_due_month(): void
    {
        [, , $study] = $this->calculated();

        $this->assertEquals(0, $this->res($study->id, '2026-01')->discount_fee_recognised, 'nothing in the purchase month');
        $this->assertEqualsWithDelta(22314.17, (float) $this->res($study->id, '2026-02')->discount_fee_recognised, 0.02);
        $this->assertEqualsWithDelta(1762.56, (float) $this->res($study->id, '2027-01')->discount_fee_recognised, 0.02);
        $this->assertEqualsWithDelta(142465.88, (float) DB::table('portfolio_mortgage_projection_results')->where('study_id', $study->id)->sum('discount_fee_recognised'), 0.15);
    }

    public function test_the_admin_fee_is_charged_once_in_the_purchase_month(): void
    {
        [, , $study] = $this->calculated();

        $this->assertEqualsWithDelta(12000, (float) $this->res($study->id, '2026-01')->admin_fee_income, 0.01);   // 1 % of 1,200,000
        $this->assertSame(0.0, (float) $this->res($study->id, '2026-02')->admin_fee_income);
    }

    public function test_the_credit_loss_reserve_follows_the_portfolio_down(): void
    {
        [, , $study] = $this->calculated();

        $this->assertEqualsWithDelta(12000, (float) $this->res($study->id, '2026-01')->ecl_provision, 0.01);      // 1 % of 1,200,000
        $this->assertEqualsWithDelta(-1000, (float) $this->res($study->id, '2026-02')->ecl_provision, 0.01);      // portfolio fell by 100,000
        $sum = DB::table('portfolio_mortgage_projection_results')->where('study_id', $study->id)->sum('ecl_provision');
        $this->assertEqualsWithDelta(0, (float) $sum, 0.15);                                                       // everything is released by the end
    }

    public function test_the_purchase_can_be_made_in_a_later_month(): void
    {
        [, , $study] = $this->calculated(['purchase_month' => 3]);

        $this->assertSame(0.0, (float) $this->res($study->id, '2026-03')->new_face_value);
        $this->assertEqualsWithDelta(1200000, (float) $this->res($study->id, '2026-04')->new_face_value, 0.05);
        $this->assertEqualsWithDelta(100000, (float) $this->res($study->id, '2026-05')->principal_collected, 0.01);
    }

    public function test_the_general_assumptions_change_the_discount_rate(): void
    {
        [, , $study] = $this->calculated([], ['general_assumptions' => ['cbe_corridor' => array_fill(0, 24, 25)]]);   // CBE 25 %

        $this->assertEqualsWithDelta($this->totalNetAt(0.27), (float) $this->res($study->id, '2026-01')->new_disbursements, 0.1);   // 25 % + 2 % spread
        $this->assertLessThan($this->totalNet(), (float) $this->res($study->id, '2026-01')->new_disbursements);          // a higher rate pays out less
    }

    private function totalNetAt(float $rate): float
    {
        $sum = 0.0;
        for ($due = 1; $due <= 12; $due++) {
            $sum += $this->netOfCheque($due, 100000, $rate);
        }

        return $sum;
    }

    // ── Calculate: the bank loan ─────────────────────────────────────────────

    public function test_one_bank_loan_funds_the_portfolio_and_follows_its_own_schedule(): void
    {
        [, , $study] = $this->calculated();
        $bank     = round($this->totalNet() * 0.8, 2);
        $schedule = LoanEngine::generate([
            'principal' => $bank, 'annual_rate' => 0.24, 'term_months' => 12, 'disbursement_date' => '2026-01-01',
            'payment_timing' => 'end', 'installment_interval' => 'monthly', 'schedule_type' => 'normal',
        ]);

        $this->assertEqualsWithDelta($bank, (float) $this->res($study->id, '2026-01')->bank_loan_closing, 0.01);          // opening balance = the loan's disbursement row
        foreach ($schedule['schedule'] as $row) {
            if ($row['row_type'] !== 'payment') {
                continue;
            }
            $result = $this->resultRow('portfolio_mortgage_projection_results', $study->id, substr($row['date'], 0, 7));
            $this->assertEqualsWithDelta($row['interest'], (float) $result->bank_interest_expense, 0.01, $row['date']);
            $this->assertEqualsWithDelta($row['principal'], (float) $result->bank_principal_repaid, 0.01, $row['date']);
            $this->assertEqualsWithDelta($row['installment'], (float) $result->bank_installment, 0.01, $row['date']);
            $this->assertEqualsWithDelta($row['closing_balance'], (float) $result->bank_loan_closing, 0.01, $row['date']);
        }
        $this->assertEqualsWithDelta(0, (float) $this->res($study->id, '2027-01')->bank_loan_closing, 0.01);               // fully repaid with the last cheque
        $this->assertEqualsWithDelta($schedule['summary']['total_interest'], (float) DB::table('portfolio_mortgage_projection_results')->where('study_id', $study->id)->sum('bank_interest_expense'), 0.15);
    }

    public function test_the_bank_share_follows_the_funding_percentage(): void
    {
        [, , $study] = $this->calculated(['funding_loans_pct' => array_fill(0, 24, 50)]);

        $this->assertEqualsWithDelta(round($this->totalNet() * 0.5, 2), (float) $this->res($study->id, '2026-01')->bank_loan_closing, 0.01);
    }

    public function test_with_no_bank_share_there_is_no_bank_loan(): void
    {
        [, , $study] = $this->calculated(['funding_loans_pct' => array_fill(0, 24, 0)]);

        $this->assertSame(0.0, (float) DB::table('portfolio_mortgage_projection_results')->where('study_id', $study->id)->sum('bank_interest_expense'));
        $this->assertSame(0.0, (float) $this->res($study->id, '2026-01')->bank_loan_closing);
    }

    public function test_the_bank_interest_follows_the_cbe_plus_the_bank_margin(): void
    {
        [, , $study] = $this->calculated([], ['general_assumptions' => ['margin_portfolio_mortgage' => array_fill(0, 24, 4)]]);   // bank margin 4 % → 26 %
        $bank     = round($this->totalNet() * 0.8, 2);
        $schedule = LoanEngine::generate([
            'principal' => $bank, 'annual_rate' => 0.26, 'term_months' => 12, 'disbursement_date' => '2026-01-01',
            'payment_timing' => 'end', 'installment_interval' => 'monthly', 'schedule_type' => 'normal',
        ]);

        $this->assertEqualsWithDelta($schedule['summary']['total_interest'], (float) DB::table('portfolio_mortgage_projection_results')->where('study_id', $study->id)->sum('bank_interest_expense'), 0.15);
    }

    // ── A rate change, status dots, safety ───────────────────────────────────

    // Rule changed (fix D1, compared with Vero): the cheques were bought at a discount fixed on the purchase day, so a
    // corridor change while they are open does not revalue them — no gain, no loss, the discount income is unchanged
    // (only the bank loan follows the new rate). These two tests used to expect the change in the cheques' present
    // value booked as a loss (rate rise) or a gain (rate fall) in April. The statements:
    // tests/Feature/FinancialResults/PortfolioMortgageStatementsTest.php
    public function test_a_rate_rise_while_cheques_are_open_is_not_booked_as_a_loss(): void
    {
        $changes = array_merge([0, 0, 0], array_fill(0, 21, 2));                // CBE +2 % from April
        [, , $study] = $this->calculated([], ['general_assumptions' => ['cbe_changes' => $changes]]);
        [, , $same]  = $this->calculated();

        $this->assertSame(0.0, (float) DB::table('portfolio_mortgage_projection_results')->where('study_id', $study->id)->sum('accrued_expense'));
        $this->assertSame(0.0, (float) DB::table('portfolio_mortgage_projection_results')->where('study_id', $study->id)->sum('accrued_revenue'));
        $this->assertEqualsWithDelta((float) $this->res($same->id, '2026-04')->discount_fee_recognised, (float) $this->res($study->id, '2026-04')->discount_fee_recognised, 0.001);
    }

    public function test_a_rate_fall_while_cheques_are_open_is_not_booked_as_a_gain(): void
    {
        $changes = array_merge([0, 0, 0], array_fill(0, 21, -2));
        [, , $study] = $this->calculated([], ['general_assumptions' => ['cbe_changes' => $changes]]);

        $this->assertSame(0.0, (float) DB::table('portfolio_mortgage_projection_results')->where('study_id', $study->id)->sum('accrued_revenue'));
        $this->assertSame(0.0, (float) DB::table('portfolio_mortgage_projection_results')->where('study_id', $study->id)->sum('accrued_expense'));
    }

    public function test_no_rate_change_means_no_gain_or_loss(): void
    {
        [, , $study] = $this->calculated();

        $this->assertSame(0.0, (float) DB::table('portfolio_mortgage_projection_results')->where('study_id', $study->id)->sum('accrued_revenue'));
        $this->assertSame(0.0, (float) DB::table('portfolio_mortgage_projection_results')->where('study_id', $study->id)->sum('accrued_expense'));
    }

    public function test_calculating_twice_does_not_double_the_results(): void
    {
        [, $user, $study, $url] = $this->calculated();

        $this->actingAs($user)->post($url . '/calculate');

        $this->assertSame(24, DB::table('portfolio_mortgage_projection_results')->where('study_id', $study->id)->count());
        $this->assertEqualsWithDelta(1200000, (float) $this->res($study->id, '2026-01')->new_face_value, 0.05);
    }

    public function test_the_section_walks_through_saved_calculated_and_stale(): void
    {
        [, $user, $study, $url] = $this->setupPm();

        $this->actingAs($user)->post($url, ['rows' => [$this->pmRow()]]);
        $this->assertSame(['is_saved' => true, 'is_calculated' => false, 'needs_recalculation' => false], $this->sectionFlags($study->id, 'portfolio_mortgage'));

        $this->actingAs($user)->post($url . '/calculate');
        $this->assertSame(['is_saved' => true, 'is_calculated' => true, 'needs_recalculation' => false], $this->sectionFlags($study->id, 'portfolio_mortgage'));

        $this->actingAs($user)->post($url, ['rows' => [$this->pmRow(['total_face_value' => 2400000])]]);
        $this->assertTrue($this->sectionFlags($study->id, 'portfolio_mortgage')['needs_recalculation']);
    }

    public function test_a_user_of_another_company_cannot_use_this_study(): void
    {
        [, , $study, $url] = $this->calculated();
        $stranger = $this->makeUser('manager');

        $this->assertContains($this->actingAs($stranger)->get($url)->getStatusCode(), [403, 404]);
        $this->assertContains($this->actingAs($stranger)->post($url, ['rows' => [$this->pmRow(['portfolio_name' => 'Hacked'])]])->getStatusCode(), [403, 404]);
        $this->assertSame(['Portfolio 1'], DB::table('portfolio_mortgage_projection_rows')->where('study_id', $study->id)->pluck('portfolio_name')->all());
    }

    // ── A portfolio longer than the study: calculated in full, statements show the study window ─────────────

    private function sixtyCheques(): int
    {
        // 60 monthly cheques of 100,000 (6,000,000 face value) bought in January 2026 in a 24-month study.
        [, , $study] = $this->calculated(['total_face_value' => 6000000, 'tenor_months' => 60]);

        return $study->id;
    }

    public function test_a_portfolio_longer_than_the_study_is_still_bought_in_full(): void
    {
        $january = $this->res($this->sixtyCheques(), '2026-01');

        $this->assertEqualsWithDelta(6000000, (float) $january->new_face_value, 1.0);
        $this->assertEqualsWithDelta(6000000, (float) $january->outstanding_portfolio, 1.0);
    }

    public function test_only_the_cheques_collected_inside_the_study_appear_as_collections(): void
    {
        $id = $this->sixtyCheques();

        // cheque i falls due at purchase + i + 1 months: 23 of them fall due by December 2027 (month 24)
        $collected = (float) DB::table('portfolio_mortgage_projection_results')->where('study_id', $id)->sum('principal_collected');
        $this->assertEqualsWithDelta(23 * 100000, $collected, 1.0);
    }

    public function test_the_cheques_not_yet_due_stay_outstanding_at_the_end_of_the_study(): void
    {
        $december = $this->res($this->sixtyCheques(), '2027-12');

        $this->assertEqualsWithDelta(6000000 - 23 * 100000, (float) $december->outstanding_portfolio, 1.0);
    }

    public function test_the_months_after_the_study_are_not_written_to_the_results(): void
    {
        $id = $this->sixtyCheques();

        $this->assertSame(24, DB::table('portfolio_mortgage_projection_results')->where('study_id', $id)->distinct()->count('month'));
    }

    /**
     * A portfolio bought in January and calculated, with a sale of it saved BEFORE 2026-12-02 (Portfolio Mortgage cannot be
     * securitized since, as in Vero: the page no longer saves it), and the Securitization page's Calculate pressed.
     */
    private function soldStudy(string $sale = '2026-04-01'): array
    {
        [$company, $user, $study, $url] = $this->calculated([], [
            'products' => ['portfolio_mortgage', 'securitization'],
            'general_assumptions' => ['cbe_corridor' => array_fill(0, 24, 22), 'cbe_changes' => array_fill(0, 24, 0), 'margin_portfolio_mortgage' => array_fill(0, 24, 2)],
        ]);
        DB::table('securitization_configs')->insert([
            'study_id' => $study->id, 'revenue_stream' => 'portfolio_mortgage', 'disbursement_date' => '2026-01', 'securitization_date' => $sale,
            'annual_discount_rate' => 10, 'collection_revenue_rate' => 1, 'mtl_early_settlement_rate' => 2, 'securitization_expense' => 5000, 'row_order' => 0,
        ]);
        $this->actingAs($user)->post($this->studyUrl($company, $study->id, 'sales/securitization') . '/calculate')->assertRedirect();

        return [$user, $study, $url];
    }

    // A sale of cheques saved before sells nothing: it left the cheques, the unearned discount and the bank loan on the
    // balance sheet (out by 1,086,027 every month from a sale in January, 876,768 from April). The cheques stay the
    // company's, and the balance sheet balances.
    public function test_a_sale_of_cheques_saved_before_sells_nothing_and_the_balance_sheet_balances(): void
    {
        foreach (['2026-01-01', '2026-04-01'] as $sale) {
            [$user, $study] = $this->soldStudy($sale);

            $this->assertTheSaleSellsNothing($study->id);
            $monthly = $this->props($this->actingAs($user)->get($this->studyUrl($study->company_id, $study->id, 'results'))->assertOk())['monthly'];
            $this->assertEqualsWithDelta(1200000, $monthly['2026-01']['bs_portfolio'], 0.01, "sold {$sale}: the cheques are still the company's");
            foreach ($monthly as $month => $row) {
                $this->assertEqualsWithDelta(0, $row['bs_check'], 0.05, "sold {$sale}: balance sheet of {$month}");
            }
        }
    }

    private function assertTheSaleSellsNothing(int $studyId): void
    {
        $this->assertSame(0, DB::table('securitization_results')->where('study_id', $studyId)->count(), 'a sale of cheques has no result');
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

    // no portfolio is bought any more: the last calculation goes too, as on the Consumer Finance page. It stayed, so the
    // statements kept its discount income, ECL and portfolio (study 155: the rows went from 10 to 0, the 60 results stayed,
    // the balance sheet was out by 2,429,481,223), and a sale of the cheques kept selling the rows removed.
    public function test_saving_no_rows_or_calculating_without_rows_removes_the_last_calculation(): void
    {
        [$user, $study, $url] = $this->soldStudy();
        $this->assertSame(24, DB::table('portfolio_mortgage_projection_results')->where('study_id', $study->id)->count());
        // saving rows keeps the last calculation until Calculate is pressed
        $this->actingAs($user)->post($url, ['rows' => [$this->pmRow()]])->assertRedirect();
        $this->assertSame(24, DB::table('portfolio_mortgage_projection_results')->where('study_id', $study->id)->count());

        $this->actingAs($user)->post($url, ['rows' => []])->assertRedirect();

        $this->assertSame(0, DB::table('portfolio_mortgage_projection_results')->where('study_id', $study->id)->count());
        $this->assertTheSaleSellsNothing($study->id);
        $this->assertNothingLeftOnTheStatements($user, $study);

        [$user, $other, $otherUrl] = $this->soldStudy();
        DB::table('portfolio_mortgage_projection_rows')->where('study_id', $other->id)->delete();

        $this->actingAs($user)->post($otherUrl . '/calculate')->assertSessionHasErrors('rows');

        $this->assertSame(0, DB::table('portfolio_mortgage_projection_results')->where('study_id', $other->id)->count());
        $this->assertTheSaleSellsNothing($other->id);
        $this->assertNothingLeftOnTheStatements($user, $other);
    }
}
