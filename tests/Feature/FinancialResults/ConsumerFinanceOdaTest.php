<?php

namespace Tests\Feature\FinancialResults;

use App\Http\Controllers\ConsumerFinanceProjectionController;
use App\Services\FinancialResults\FinancialResultsAggregator;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\BuildsFinancialResults;
use Tests\Concerns\ReportsKnownIssues;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  FinVero NBFS — Consumer Finance funded partly by ODA: the ODA in the statements
//  Location: tests/Feature/FinancialResults/ConsumerFinanceOdaTest.php
//
//  Example: 1,000,000 disbursed in Jan 2026, 24 months, funded 60 % by the bank, 20 % by ODA, 20 % by equity:
//  750,000 of a product funded By MTLs and 250,000 of a product funded By ODAs, both 20 % equity → the bank lends
//  600,000, the ODA 200,000. (A product is funded by the bank OR the ODA — fix A2; this example used to be one
//  product funded By MTLs that also drew 20 % on the ODA, which the page cannot enter.)
//
//  How the statements treat ODA (the "ODA Statement"):
//    ODA end balance = beginning balance + ODA drawn − ODA settled + interest of the month
//    • ODA drawn = the ODA share of each disbursement (plus any extra ODA needed to hold the minimum cash)
//    • ODA is settled from SURPLUS CASH above the minimum cash, as far as the balance goes (the opening balance and
//      the month's drawdowns)
//    • interest = (CBE + ODA margin) ÷ 12 × the month's average balance: (beginning + the balance after the month's
//      drawdowns for disbursements and its settlement) ÷ 2; the extra ODA for the minimum cash is drawn at the month
//      end and earns from the next month (phase 5, as Vero; it was the balance × ÷ 360 × days of the month)
//    • the end balance is the ODA liability on the Balance Sheet
// ══════════════════════════════════════════════════════════════════
class ConsumerFinanceOdaTest extends TestCase
{
    use BuildsFinancialResults;
    use ReportsKnownIssues;

    private function oda(): array
    {
        $totalMonths = 36;
        $months      = $this->months($totalMonths);
        $ga = [
            'cbe_corridor'      => array_fill(0, $totalMonths, 22),
            'cbe_changes'       => array_fill(0, $totalMonths, 0),
            'margin_consumer'   => array_fill(0, $totalMonths, 3),
            'odas_margin'       => array_fill(0, $totalMonths, 2.75),
            'credit_interest'   => array_fill(0, $totalMonths, 0),
            'reserve' => ['legal_reserve_rate' => 0],
        ];
        $products  = ['consumer_finance'];
        $companyId = DB::table('companies')->insertGetId(['name' => 'CF ODA Co ' . uniqid()]);
        $studyId   = DB::table('financial_studies')->insertGetId([
            'company_id'          => $companyId,
            'name'                => 'CF ODA Study',
            'study_start_date'    => '2026-01-01',
            'duration_years'      => 3,
            'corporate_tax_rate'  => 0,
            'general_assumptions' => json_encode($ga),
            'products'            => json_encode($products),
            'expenses_data'       => json_encode([]),
            'fixed_assets_data'   => json_encode([]),
        ]);

        foreach ([['Personal Loan', 'by_bank', 750000], ['Durables', 'by_odas', 250000]] as $order => [$product, $fundedBy, $amount]) {
            $portfolio    = array_fill(0, $totalMonths, 0);
            $portfolio[0] = $amount;
            DB::table('consumer_finance_projection_rows')->insert([
                'study_id'           => $studyId,
                'product_id'         => null,
                'product_name'       => $product,
                'flat_rate_monthly'  => json_encode(array_fill(0, $totalMonths, 24)),
                'tenor_months'       => 24,
                'grace_months'       => 0,
                'funded_by'          => $fundedBy,
                'row_order'          => $order,
                'portfolio_by_year'  => json_encode($portfolio),
                'admin_fee_monthly'  => json_encode(array_fill(0, $totalMonths, 0)),
                'ecl_rate_monthly'   => json_encode(array_fill(0, $totalMonths, 0)),
                // as the page sends them: the same debt share in both columns, the product's "Funded by" picks one
                'funding_equity_pct' => json_encode(array_fill(0, $totalMonths, 20)),
                'funding_loans_pct'  => json_encode(array_fill(0, $totalMonths, 80)),
                'funding_loans_rate' => json_encode(array_fill(0, $totalMonths, 25)),
                'funding_oda_pct'    => json_encode(array_fill(0, $totalMonths, 80)),
                'funding_oda_rate'   => json_encode(array_fill(0, $totalMonths, 5)),
                'created_at'         => now(),
                'updated_at'         => now(),
            ]);
        }
        DB::table('study_opening_balances')->insert([
            'financial_study_id' => $studyId,
            'cash_bank'          => 0,
            'equity_data'        => json_encode(['paid_up_capital' => 0]),
            'fixed_assets'       => json_encode([]),
            'portfolio'          => json_encode([]),
            'liabilities_data'   => json_encode([]),
        ]);

        (new ConsumerFinanceProjectionController())->calculate(Request::create('/'), $companyId, $studyId);

        $study = DB::table('financial_studies')->find($studyId);

        return ['m' => FinancialResultsAggregator::build($studyId, $months, $study, $ga, $products), 'studyId' => $studyId, 'months' => $months];
    }

    public function test_the_oda_share_of_the_disbursement_is_drawn_in_the_disbursement_month(): void
    {
        $m = $this->oda()['m'];

        $this->assertMoney(200000, $this->at($m, '2026-01', 'cf_oda_received_consumer_finance'));         // 80 % of the 250,000 funded By ODAs
        $this->assertMoney(600000, $this->at($m, '2026-01', 'cf_bank_received_consumer_finance'));        // 80 % of the 750,000 funded By MTLs
        $this->assertGreaterThanOrEqual(200000, $this->at($m, '2026-01', 'oda_withdrawals'));
        $this->assertMoney(0, $this->at($m, '2026-02', 'cf_oda_received_consumer_finance'));
    }

    public function test_the_oda_statement_adds_up_every_month(): void
    {
        $m    = $this->oda()['m'];
        $prev = 0.0;

        foreach ($this->months(36) as $month) {
            $this->assertMoney($prev, $this->at($m, $month, 'oda_beginning_balance'), "{$month} beginning", 0.02);
            $expectedEnd = $this->at($m, $month, 'oda_beginning_balance') + $this->at($m, $month, 'oda_withdrawals')
                         - $this->at($m, $month, 'oda_settlements') + $this->at($m, $month, 'oda_interest_expense');
            $this->assertMoney($expectedEnd, $this->at($m, $month, 'oda_end_balance'), "{$month} end", 0.02);
            $prev = $this->at($m, $month, 'oda_end_balance');
        }
    }

    // Rule changed (phase 5): January opens with nothing and draws 200,000 for the disbursement, and the cash it is short
    // of at the month end: interest (0 + 200,000) ÷ 2 × 24.75 % ÷ 12 = 2,062.50 (it was the January end balance × 31 ÷ 360).
    public function test_the_oda_interest_is_cbe_plus_the_oda_margin_on_the_average_balance_of_the_month(): void
    {
        $m = $this->oda()['m'];

        $this->assertMoney(200000 / 2 * 0.2475 / 12, $this->at($m, '2026-01', 'oda_interest_expense'), 'January', 0.01);
        foreach ($this->months(36) as $month) {
            $opening = $this->at($m, $month, 'oda_beginning_balance');
            $beforeInterest = $opening + $this->at($m, $month, 'cf_oda_received_consumer_finance') - $this->at($m, $month, 'oda_settlements');
            $this->assertMoney(round(($opening + $beforeInterest) / 2 * (22 + 2.75) / 100 / 12, 2), $this->at($m, $month, 'oda_interest_expense'), $month, 0.02);
        }
    }

    public function test_the_oda_interest_is_the_oda_cost_of_the_income_statement(): void
    {
        $m = $this->oda()['m'];

        foreach ($this->months(36) as $month) {
            $this->assertMoney($this->at($m, $month, 'oda_interest_expense'), $this->at($m, $month, 'oda_funding_cost'), $month, 0.01);
        }
        $this->assertGreaterThan(0, array_sum($this->series($m, 'oda_funding_cost')));
    }

    public function test_the_oda_on_the_balance_sheet_is_the_end_balance_of_the_oda_statement(): void
    {
        $m = $this->oda()['m'];

        foreach ($this->months(36) as $month) {
            $this->assertMoney($this->at($m, $month, 'oda_end_balance'), $this->at($m, $month, 'bs_oda'), $month, 0.01);
        }
    }

    public function test_the_cash_flow_shows_the_oda_drawn_and_the_oda_settled(): void
    {
        $m = $this->oda()['m'];

        foreach ($this->months(36) as $month) {
            $this->assertMoney($this->at($m, $month, 'oda_withdrawals'), $this->at($m, $month, 'cf_total_oda_received'), "{$month} drawn", 0.01);
            $this->assertMoney(-$this->at($m, $month, 'oda_settlements'), $this->at($m, $month, 'cf_oda_settlements'), "{$month} settled", 0.01);
        }
    }

    public function test_the_oda_balance_is_never_negative_and_nothing_is_settled_beyond_what_is_owed(): void
    {
        $m = $this->oda()['m'];

        foreach ($this->months(36) as $month) {
            $this->assertGreaterThanOrEqual(-0.01, $this->at($m, $month, 'oda_end_balance'), $month);
            $this->assertLessThanOrEqual($this->at($m, $month, 'oda_beginning_balance') + $this->at($m, $month, 'oda_withdrawals') + 0.01, $this->at($m, $month, 'oda_settlements'), $month);
        }
    }

    public function test_the_balance_sheet_balances_every_month(): void
    {
        $this->assertBalanced($this->oda()['m']);
    }

    // ── KNOWN ISSUE (found while writing these tests — please confirm the business rule) ─────────────

    public function test_the_statements_use_the_oda_statement_and_not_the_indicative_oda_loan_of_the_page(): void
    {
        // The page shows an indicative ODA loan (fixed rate, own schedule). The cost in the statements comes from the ODA Statement only.
        $x = $this->oda();

        $page      = (float) DB::table('consumer_finance_projection_results')->where('study_id', $x['studyId'])->sum('oda_funding_cost');
        $statement = array_sum($this->series($x['m'], 'oda_funding_cost'));

        foreach ($x['months'] as $ym) {
            $this->assertMoney($this->at($x['m'], $ym, 'oda_interest_expense'), $this->at($x['m'], $ym, 'oda_funding_cost'), $ym);
        }

        $this->assertGreaterThan(0, $statement);
        $this->assertGreaterThan(0, $page);
        $this->assertNotEqualsWithDelta($page, $statement, 1.0, 'the statements must not copy the indicative page figure');
    }
}
