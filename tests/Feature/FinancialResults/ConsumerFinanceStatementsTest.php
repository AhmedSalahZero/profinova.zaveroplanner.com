<?php

namespace Tests\Feature\FinancialResults;

use App\Http\Controllers\ConsumerFinanceProjectionController;
use App\Services\FinancialResults\FinancialResultsAggregator;
use App\Services\LoanEngine;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\BuildsFinancialResults;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  FinVero NBFS — Consumer Finance in the financial statements
//  Location: tests/Feature/FinancialResults/ConsumerFinanceStatementsTest.php
//
//  Example: 1,000,000 disbursed in Jan 2026, flat 24 % a year, 24 months, 80 % funded by the bank
//  at CBE 22 % + 3 % = 25 %. These tests press "Calculate" through the REAL Consumer Finance
//  calculation, then read the REAL Financial Results engine.
// ══════════════════════════════════════════════════════════════════
class ConsumerFinanceStatementsTest extends TestCase
{
    use BuildsFinancialResults;

    private function consumer(array $o = []): array
    {
        $years       = $o['years'] ?? 3;
        $totalMonths = $years * 12;
        $months      = $this->months($totalMonths);
        $ga = [
            'cbe_corridor'      => array_fill(0, $totalMonths, 22),
            'cbe_changes'       => array_fill(0, $totalMonths, 0),
            'margin_consumer'   => array_fill(0, $totalMonths, 3),
            'credit_interest'   => array_fill(0, $totalMonths, 0),
            'reserve' => ['legal_reserve_rate' => 0],
        ];
        $products  = ['consumer_finance'];
        $companyId = DB::table('companies')->insertGetId(['name' => 'CF Test Co ' . uniqid()]);
        $studyId   = DB::table('financial_studies')->insertGetId([
            'company_id'          => $companyId,
            'name'                => 'CF Test Study',
            'study_start_date'    => '2026-01-01',
            'duration_years'      => $years,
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
            'funding_loans_pct'  => json_encode(array_fill(0, $totalMonths, 80)),
            'funding_loans_rate' => json_encode(array_fill(0, $totalMonths, 25)),
            'funding_oda_pct'    => json_encode(array_fill(0, $totalMonths, 0)),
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

        return ['m' => FinancialResultsAggregator::build($studyId, $months, $study, $ga, $products), 'studyId' => $studyId];
    }

    private function clientSchedule(): array
    {
        return LoanEngine::generate([
            'principal' => 1000000, 'annual_rate' => ConsumerFinanceProjectionController::flatToDecreasing(24, 24), 'term_months' => 24,
            'grace_months' => 0, 'disbursement_date' => '2026-01-01', 'schedule_type' => 'normal', 'payment_timing' => 'end',
            'installment_interval' => 'monthly', 'step_pct' => 0, 'step_interval' => 'annual', 'corridor_changes' => [],
        ])['schedule'];
    }

    private function bankSchedule(): array
    {
        return LoanEngine::generate([
            'principal' => 800000, 'annual_rate' => 0.25, 'term_months' => 24, 'grace_months' => 0, 'disbursement_date' => '2026-01-01',
            'schedule_type' => 'normal', 'payment_timing' => 'end', 'installment_interval' => 'monthly', 'step_pct' => 0, 'step_interval' => 'annual',
            'corridor_changes' => [['date' => '2026-01-01', 'corridor_rate' => 0.22, 'margin' => 0.03]],
        ])['schedule'];
    }

    public function test_the_client_interest_reaches_the_income_statement(): void
    {
        $m = $this->consumer()['m'];

        foreach ($this->clientSchedule() as $row) {
            $month = substr($row['date'], 0, 7);
            if ($row['row_type'] === 'payment' && $month <= '2028-12') {
                $this->assertMoney($row['interest'], $this->at($m, $month, 'interest_income'), $month, 0.02);
            }
        }
    }

    public function test_the_bank_interest_reaches_the_income_statement(): void
    {
        $m = $this->consumer()['m'];

        foreach ($this->bankSchedule() as $row) {
            $month = substr($row['date'], 0, 7);
            if ($row['row_type'] === 'payment' && $month <= '2028-12') {
                $this->assertMoney($row['interest'], $this->at($m, $month, 'bank_funding_cost'), $month, 0.02);
            }
        }
    }

    public function test_the_portfolio_on_the_balance_sheet_is_the_balance_of_the_client_loan(): void
    {
        $m = $this->consumer()['m'];

        foreach ($this->clientSchedule() as $row) {
            $month = substr($row['date'], 0, 7);
            if ($row['row_type'] === 'payment' && $month <= '2028-12') {
                $this->assertMoney($row['closing_balance'], $this->at($m, $month, 'bs_portfolio_consumer_finance'), $month, 0.05);
            }
        }
    }

    public function test_the_balance_sheet_balances_every_month(): void
    {
        $this->assertBalanced($this->consumer()['m']);
    }

    public function test_the_whole_portfolio_is_collected_and_nothing_is_left_after_the_last_installment(): void
    {
        $m = $this->consumer()['m'];

        $this->assertMoney(1000000, array_sum($this->series($m, 'principal_collected')), '', 0.5);
        $this->assertMoney(0, $this->at($m, '2028-01', 'bs_portfolio_consumer_finance'), '', 0.05);
    }

    // ── The bank loan follows the bank loan schedule (same as Leasing and Ijara) ─────────────

    public function test_the_bank_loan_on_the_balance_sheet_is_the_balance_of_the_bank_loan_schedule(): void
    {
        $m = $this->consumer()['m'];

        foreach ($this->bankSchedule() as $row) {
            $month = substr($row['date'], 0, 7);
            if ($month <= '2028-12') {
                $this->assertMoney($row['closing_balance'], $this->at($m, $month, 'bs_portfolio_loans'), $month, 0.05);
            }
        }
    }

    public function test_the_principal_repaid_to_the_bank_is_the_principal_of_the_bank_loan_schedule(): void
    {
        $m = $this->consumer()['m'];

        foreach ($this->bankSchedule() as $row) {
            $month = substr($row['date'], 0, 7);
            if ($row['row_type'] === 'payment' && $month <= '2028-12') {
                $this->assertMoney($row['principal'], $this->at($m, $month, 'bank_funding_repayment'), $month, 0.02);
            }
        }
    }

    public function test_the_cash_paid_to_the_bank_each_month_is_the_installment_of_the_bank_loan(): void
    {
        $m = $this->consumer()['m'];

        foreach ($this->bankSchedule() as $row) {
            $month = substr($row['date'], 0, 7);
            if ($row['row_type'] === 'payment' && $month <= '2028-12') {
                $this->assertMoney($row['installment'], -$this->at($m, $month, 'cf_bank_funding_payment'), $month, 0.05);
            }
        }
    }

    public function test_the_bank_loan_ends_at_zero_when_it_is_fully_repaid(): void
    {
        $m = $this->consumer()['m'];

        $this->assertMoney(0, $this->at($m, '2028-01', 'bs_portfolio_loans'), '', 0.05);
        $this->assertMoney(800000, array_sum($this->series($m, 'bank_funding_repayment')), '', 0.5);
    }

    public function test_a_study_calculated_before_this_change_keeps_the_old_rule_until_it_is_calculated_again(): void
    {
        $r = $this->consumer();
        DB::table('consumer_finance_projection_results')->where('study_id', $r['studyId'])->update(['bank_principal_repaid' => null]);   // as saved before the change
        $study = DB::table('financial_studies')->find($r['studyId']);
        $ga    = json_decode($study->general_assumptions, true);

        $old = FinancialResultsAggregator::build($r['studyId'], $this->months(36), $study, $ga, ['consumer_finance']);

        foreach (['2026-03', '2026-09'] as $month) {
            $this->assertMoney(round($this->at($old, $month, 'principal_collected') * 0.8, 2), $this->at($old, $month, 'bank_funding_repayment'), $month, 0.02);
        }
        $this->assertBalanced($old);
    }
}
