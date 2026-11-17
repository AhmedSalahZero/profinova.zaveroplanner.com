<?php

namespace Tests\Feature\FinancialResults;

use App\Http\Controllers\MicrofinanceProjectionController;
use App\Services\FinancialResults\FinancialResultsAggregator;
use App\Services\LoanEngine;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\BuildsMicrofinanceLoans;
use Tests\Concerns\BuildsFinancialResults;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  FinVero NBFS — Microfinance (existing branches) in the financial statements
//  Location: tests/Feature/FinancialResults/MicrofinanceStatementsTest.php
//
//  Example: 1,000,000 disbursed in Jan 2026 (1 officer × 40 loans × 25,000), flat 24 % a year, 24 months,
//  80 % funded by the bank at CBE 22 % + 3 % = 25 %. These tests press "Calculate" through the REAL Microfinance
//  calculation, then read the REAL Financial Results engine.
// ══════════════════════════════════════════════════════════════════
class MicrofinanceStatementsTest extends TestCase
{
    use BuildsMicrofinanceLoans;
    use BuildsFinancialResults;

    private function micro(array $o = []): array
    {
        $years       = $o['years'] ?? 3;
        $totalMonths = $years * 12;
        $months      = $this->months($totalMonths);
        $ga = [
            'cbe_corridor'         => array_fill(0, $totalMonths, 22),
            'cbe_changes'          => array_fill(0, $totalMonths, 0),
            'margin_micro_finance' => array_fill(0, $totalMonths, 3),
            'odas_margin'          => array_fill(0, $totalMonths, 2.75),
            'credit_interest'      => array_fill(0, $totalMonths, 0),
            'reserve'              => ['legal_reserve_rate' => 0],
        ];
        $products  = ['micro_finance'];
        $companyId = DB::table('companies')->insertGetId(['name' => 'MF Test Co ' . uniqid()]);
        $studyId   = DB::table('financial_studies')->insertGetId([
            'company_id'          => $companyId,
            'name'                => 'MF Test Study',
            'study_start_date'    => '2026-01-01',
            'duration_years'      => $years,
            'corporate_tax_rate'  => 0,
            'general_assumptions' => json_encode($ga),
            'products'            => json_encode($products),
            'expenses_data'       => json_encode([]),
            'fixed_assets_data'   => json_encode([]),
        ]);

        $cases    = array_fill(0, $totalMonths, 0);
        $cases[0] = 40;
        DB::table('microfinance_projection_configs')->insert([
            'study_id'                => $studyId,
            'planning_mode'           => 'all_branches',
            'existing_branches_count' => 1,
            'admin_fee_monthly'       => json_encode(array_fill(0, $totalMonths, 0)),
            'ecl_rate_monthly'        => json_encode(array_fill(0, $totalMonths, 0)),
            'manpower_hiring'         => json_encode([]),
            'loan_officers_hiring'    => json_encode([['title' => 'Loan Officer', 'net_salary' => 0, 'initial_count' => 1, 'hiring' => array_fill(0, $totalMonths, 0), 'cases' => $cases]]),
            'created_at'              => now(),
            'updated_at'              => now(),
        ]);
        DB::table('microfinance_projection_rows')->insert([
            'study_id'                         => $studyId,
            'scope_type'                       => 'all_branches',
            'row_order'                        => 0,
            'product_name'                     => 'Micro Loan',
            'tenor_months'                     => 24,
            'grace_months'                     => 0,
            'early_payment_installments_count' => $o['early'] ?? 0,
            'funded_by'                        => $o['funded_by'] ?? 'by_bank',
            'flat_rate_monthly'                => json_encode(array_fill(0, $totalMonths, 24)),
            'portfolio_by_year'                => json_encode([]),
            'product_mix_monthly'              => json_encode(array_fill(0, $totalMonths, 100)),
            'avg_amount_monthly'               => json_encode(array_fill(0, $totalMonths, 25000)),
            'setup_fee_rate_monthly'           => json_encode(array_fill(0, $totalMonths, 0)),
            'setup_fee_duration_monthly'       => json_encode(array_fill(0, $totalMonths, 12)),
            'created_at'                       => now(),
            'updated_at'                       => now(),
        ]);
        DB::table('study_opening_balances')->insert([
            'financial_study_id' => $studyId,
            'cash_bank'          => 0,
            'equity_data'        => json_encode(['paid_up_capital' => 0]),
            'fixed_assets'       => json_encode([]),
            'portfolio'          => json_encode([]),
            'liabilities_data'   => json_encode([]),
        ]);

        (new MicrofinanceProjectionController())->calculate($companyId, $studyId, false);

        $study = DB::table('financial_studies')->find($studyId);

        return ['m' => FinancialResultsAggregator::build($studyId, $months, $study, $ga, $products), 'studyId' => $studyId, 'ga' => $ga, 'months' => $months];
    }

    // Phase 4: the client loan follows Vero's rule (BuildsMicrofinanceLoans): 24 % flat with no setup fee, converted over
    // the 24 months, interest = balance × rate ÷ 12 (it used to be LoanEngine's actual days ÷ 360)
    private function clientSchedule(): array
    {
        return $this->microfinanceClient(1000000, 24, 24);
    }

    private function bankSchedule(): array
    {
        return LoanEngine::generate([
            'principal' => 800000, 'annual_rate' => 0.25, 'term_months' => 24, 'grace_months' => 0, 'disbursement_date' => '2026-01-01',
            'schedule_type' => 'normal', 'payment_timing' => 'end', 'installment_interval' => 'monthly', 'step_pct' => 0, 'step_interval' => 'annual',
            'corridor_changes' => [['date' => '2026-01-01', 'corridor_rate' => 0.22, 'margin' => 0.03]],
        ])['schedule'];
    }

    // Fix H3 (found in study 149): an installment paid in advance at disbursement is collected in the disbursement
    // month, so the portfolio at the end of that month is the amount lent less its principal. It used to stay at
    // the full amount lent while the principal was already in cash, so the balance sheet did not balance.
    // Example: 1,000,000 lent in January 2026 with 1 installment paid in advance → January principal collected =
    // the first installment's principal, portfolio = 1,000,000 − that principal.
    public function test_an_installment_paid_in_advance_lowers_the_portfolio_of_the_disbursement_month(): void
    {
        $x = $this->micro(['early' => 1]);
        $first = array_values(array_filter($this->clientSchedule(), fn ($r) => $r['row_type'] === 'payment'))[0];
        $january = DB::table('microfinance_projection_results')->where('study_id', $x['studyId'])->where('source', 'existing')->where('month_index', 0)->first();

        $this->assertGreaterThan(0, (float) $first['principal']);
        $this->assertMoney((float) $first['principal'], (float) $january->principal_collected, '', 0.05);
        $this->assertMoney(1000000 - (float) $first['principal'], (float) $january->outstanding_portfolio, '', 0.05);
        $this->assertMoney(1000000 - (float) $first['principal'], $this->at($x['m'], '2026-01', 'bs_portfolio'), '', 0.05);
    }

    public function test_the_balance_sheet_balances_every_month_with_installments_paid_in_advance(): void
    {
        $this->assertBalanced($this->micro(['early' => 1])['m']);
        $this->assertBalanced($this->micro(['early' => 2])['m']);
    }

    public function test_the_client_interest_reaches_the_income_statement(): void
    {
        $m = $this->micro()['m'];

        foreach ($this->clientSchedule() as $row) {
            $month = substr($row['date'], 0, 7);
            if ($row['row_type'] === 'payment' && $month <= '2028-12') {
                $this->assertMoney($row['interest'], $this->at($m, $month, 'interest_income'), $month, 0.05);
            }
        }
    }

    public function test_the_bank_interest_reaches_the_income_statement(): void
    {
        $m = $this->micro()['m'];

        foreach ($this->bankSchedule() as $row) {
            $month = substr($row['date'], 0, 7);
            if ($row['row_type'] === 'payment' && $month <= '2028-12') {
                $this->assertMoney($row['interest'], $this->at($m, $month, 'bank_funding_cost'), $month, 0.05);
            }
        }
    }

    public function test_the_portfolio_on_the_balance_sheet_is_the_balance_of_the_client_loan(): void
    {
        $m = $this->micro()['m'];

        foreach ($this->clientSchedule() as $row) {
            $month = substr($row['date'], 0, 7);
            if ($row['row_type'] === 'payment' && $month <= '2028-12') {
                $this->assertMoney($row['closing_balance'], $this->at($m, $month, 'bs_portfolio_micro_finance'), $month, 0.1);
            }
        }
    }

    public function test_the_balance_sheet_balances_every_month(): void
    {
        $this->assertBalanced($this->micro()['m']);
    }

    public function test_the_whole_portfolio_is_collected_and_nothing_is_left_after_the_last_installment(): void
    {
        $m = $this->micro()['m'];

        $this->assertMoney(1000000, array_sum($this->series($m, 'principal_collected')), '', 0.5);
        $this->assertMoney(0, $this->at($m, '2028-01', 'bs_portfolio_micro_finance'), '', 0.1);
    }

    // ── The bank loan follows the bank loan schedule ─────────────────────────

    public function test_the_bank_loan_on_the_balance_sheet_is_the_balance_of_the_bank_loan_schedule(): void
    {
        $m = $this->micro()['m'];

        foreach ($this->bankSchedule() as $row) {
            $month = substr($row['date'], 0, 7);
            if ($month <= '2028-12') {
                $this->assertMoney($row['closing_balance'], $this->at($m, $month, 'bs_portfolio_loans'), $month, 0.1);
            }
        }
    }

    public function test_the_principal_repaid_to_the_bank_is_the_principal_of_the_bank_loan_schedule(): void
    {
        $m = $this->micro()['m'];

        foreach ($this->bankSchedule() as $row) {
            $month = substr($row['date'], 0, 7);
            if ($row['row_type'] === 'payment' && $month <= '2028-12') {
                $this->assertMoney($row['principal'], $this->at($m, $month, 'bank_funding_repayment'), $month, 0.05);
            }
        }
    }

    public function test_the_cash_paid_to_the_bank_each_month_is_the_installment_of_the_bank_loan(): void
    {
        $m = $this->micro()['m'];

        foreach ($this->bankSchedule() as $row) {
            $month = substr($row['date'], 0, 7);
            if ($row['row_type'] === 'payment' && $month <= '2028-12') {
                $this->assertMoney($row['installment'], -$this->at($m, $month, 'cf_bank_funding_payment'), $month, 0.1);
            }
        }
    }

    public function test_the_bank_loan_ends_at_zero_when_it_is_fully_repaid(): void
    {
        $m = $this->micro()['m'];

        $this->assertMoney(0, $this->at($m, '2028-01', 'bs_portfolio_loans'), '', 0.1);
        $this->assertMoney(800000, array_sum($this->series($m, 'bank_funding_repayment')), '', 0.5);
    }

    public function test_an_oda_funded_product_gets_no_bank_loan(): void
    {
        $m = $this->micro(['funded_by' => 'by_odas'])['m'];

        $this->assertMoney(0, array_sum($this->series($m, 'bank_funding_repayment')), '', 0.01);
        $this->assertMoney(0, array_sum($this->series($m, 'micro_finance_bank_loan_received')), '', 0.01);
        foreach ($this->series($m, 'bs_portfolio_loans') as $month => $value) {
            $this->assertMoney(0, $value, $month, 0.05);
        }
        $this->assertMoney(800000, $this->at($m, '2026-01', 'cf_oda_received_micro_finance'), '', 0.01);
    }

    public function test_the_balance_sheet_balances_every_month_when_the_product_is_funded_by_the_oda(): void
    {
        $this->assertBalanced($this->micro(['funded_by' => 'by_odas'])['m']);
    }

    public function test_a_study_calculated_before_this_change_keeps_the_old_rule_until_it_is_calculated_again(): void
    {
        $r = $this->micro();
        DB::table('microfinance_projection_results')->where('study_id', $r['studyId'])->update(['bank_principal_repaid' => null, 'new_disbursements_bank' => null]);   // as saved before the change
        $study = DB::table('financial_studies')->find($r['studyId']);

        $old = FinancialResultsAggregator::build($r['studyId'], $r['months'], $study, $r['ga'], ['micro_finance']);

        foreach (['2026-03', '2026-09'] as $month) {
            $this->assertMoney(round($this->at($old, $month, 'principal_collected') * 0.8, 2), $this->at($old, $month, 'bank_funding_repayment'), $month, 0.02);
        }
        $this->assertBalanced($old);
    }
}
