<?php

namespace Tests\Feature\FinancialResults;

use App\Http\Controllers\ConsumerFinanceProjectionController;
use App\Services\FinancialResults\FinancialResultsAggregator;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\BuildsFinancialResults;
use Tests\Concerns\ReportsKnownIssues;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  FinVero NBFS — Consumer Finance funded partly by ODA: the ODA in the statements
//  Location: tests/Feature/FinancialResults/ConsumerFinanceOdaTest.php
//
//  Example: 1,000,000 disbursed in Jan 2026, 24 months, funded 60 % by the bank, 20 % by ODA, 20 % by equity.
//
//  How the statements treat ODA (the "ODA Statement"):
//    ODA end balance = beginning balance + ODA drawn − ODA settled + interest of the month
//    • ODA drawn = the ODA share of each disbursement (plus any extra ODA needed to hold the minimum cash)
//    • ODA is settled from SURPLUS CASH above the minimum cash, as far as the balance goes
//    • interest = (balance after drawing and settling) × (CBE + ODA margin) ÷ 360 × days of the month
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
            'legal_reserve_pct' => 0,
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

        $portfolio    = array_fill(0, $totalMonths, 0);
        $portfolio[0] = 1000000;
        DB::table('consumer_finance_projection_rows')->insert([
            'study_id'           => $studyId,
            'product_id'         => null,
            'product_name'       => 'Personal Loan',
            'flat_rate_monthly'  => json_encode(array_fill(0, $totalMonths, 24)),
            'tenor_months'       => 24,
            'grace_months'       => 0,
            'funded_by'          => 'by_bank',
            'row_order'          => 0,
            'portfolio_by_year'  => json_encode($portfolio),
            'admin_fee_monthly'  => json_encode(array_fill(0, $totalMonths, 0)),
            'ecl_rate_monthly'   => json_encode(array_fill(0, $totalMonths, 0)),
            'funding_equity_pct' => json_encode(array_fill(0, $totalMonths, 20)),
            'funding_loans_pct'  => json_encode(array_fill(0, $totalMonths, 60)),
            'funding_loans_rate' => json_encode(array_fill(0, $totalMonths, 25)),
            'funding_oda_pct'    => json_encode(array_fill(0, $totalMonths, 20)),
            'funding_oda_rate'   => json_encode(array_fill(0, $totalMonths, 5)),
            'created_at'         => now(),
            'updated_at'         => now(),
        ]);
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

        $this->assertMoney(200000, $this->at($m, '2026-01', 'cf_oda_received_consumer_finance'));         // 20 % of 1,000,000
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

    public function test_the_oda_interest_is_cbe_plus_the_oda_margin_on_the_balance_for_the_actual_days(): void
    {
        $m = $this->oda()['m'];

        foreach ($this->months(36) as $month) {
            $balance = $this->at($m, $month, 'oda_beginning_balance') + $this->at($m, $month, 'oda_withdrawals') - $this->at($m, $month, 'oda_settlements');
            $days    = Carbon::parse($month . '-01')->daysInMonth;
            $this->assertMoney(round($balance * (22 + 2.75) / 100 / 360 * $days, 2), $this->at($m, $month, 'oda_interest_expense'), $month, 0.02);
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
