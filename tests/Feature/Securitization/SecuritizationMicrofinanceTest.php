<?php

namespace Tests\Feature\Securitization;

use App\Http\Controllers\MicrofinanceProjectionController;
use App\Services\FinancialResults\FinancialResultsAggregator;
use App\Services\LoanEngine;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\BuildsFinancialResults;
use Tests\Concerns\BuildsSecuritization;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  FinVero NBFS — Securitization of a Microfinance cohort
//  Location: tests/Feature/Securitization/SecuritizationMicrofinanceTest.php
//
//  The sale must be built from the SAME loans the Microfinance pages calculate:
//    • cohort = what the loan officers lend that month (officers x cases x mix x average loan), existing AND new branches
//    • client loan: 24 % FLAT converted to a decreasing rate, locked at origination
//    • bank loan: 80 % of the cohort at CBE 22 % + the microfinance bank margin (3 %)
//  Two cohorts: January 2026 (1,000,000) and February 2026 (500,000), 24 months each.
//  The JANUARY cohort is sold on 1 April 2026: discount 10 %, collection fee 1 %, settlement fee 1 %, expense 5,000.
// ══════════════════════════════════════════════════════════════════
class SecuritizationMicrofinanceTest extends TestCase
{
    use BuildsFinancialResults;
    use BuildsSecuritization;

    private function sold(array $o = []): array
    {
        $totalMonths = 36;
        $months      = $this->months($totalMonths);
        $ga = [
            'cbe_corridor'         => array_fill(0, $totalMonths, 22),
            'cbe_changes'          => array_fill(0, $totalMonths, 0),
            'margin_micro_finance' => array_fill(0, $totalMonths, $o['margin'] ?? 3),
            'credit_interest'      => array_fill(0, $totalMonths, 0),
            'legal_reserve_pct'    => 0,
        ];
        $products  = ['micro_finance', 'securitization'];
        $companyId = DB::table('companies')->insertGetId(['name' => 'MF Sec Co ' . uniqid()]);
        $studyId   = DB::table('financial_studies')->insertGetId([
            'company_id'          => $companyId,
            'name'                => 'MF Sec Study',
            'study_start_date'    => '2026-01-01',
            'duration_years'      => 3,
            'corporate_tax_rate'  => 0,
            'general_assumptions' => json_encode($ga),
            'products'            => json_encode($products),
            'expenses_data'       => json_encode([]),
            'fixed_assets_data'   => json_encode([]),
        ]);

        $cases    = array_fill(0, $totalMonths, 0);
        $cases[0] = 40;      // January: 40 x 25,000 = 1,000,000
        $cases[1] = 20;      // February: 20 x 25,000 = 500,000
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
            'early_payment_installments_count' => 0,
            'funded_by'                        => 'by_bank',
            'flat_rate_monthly'                => json_encode(array_fill(0, $totalMonths, 24)),
            'portfolio_by_year'                => json_encode([]),
            'product_mix_monthly'              => json_encode(array_fill(0, $totalMonths, 100)),
            'avg_amount_monthly'               => json_encode(array_fill(0, $totalMonths, 25000)),
            'setup_fee_rate_monthly'           => json_encode(array_fill(0, $totalMonths, 0)),
            'setup_fee_duration_monthly'       => json_encode(array_fill(0, $totalMonths, 12)),
            'created_at'                       => now(),
            'updated_at'                       => now(),
        ]);
        if (!empty($o['new_branches'])) {
            $nbCases    = array_fill(0, $totalMonths, 0);
            $nbCases[0] = 10;   // January: 10 x 20,000 = 200,000 more from the new branches
            DB::table('microfinance_new_branch_configs')->insert([
                'study_id'                 => $studyId,
                'scope_type'               => 'all_branches',
                'branch_openings'          => json_encode([]),
                'manpower_hiring'          => json_encode([]),
                'new_loan_officers_hiring' => json_encode([['title' => 'Loan Officer', 'initial_count' => 1, 'hiring_by_month' => array_fill(0, $totalMonths, 0)]]),
                'new_loan_officers_cases'  => json_encode([['cases_by_month' => $nbCases]]),
                'branch_expenses'          => json_encode([]),
                'product_mix_config'       => json_encode([[
                    'tenor_months' => 24, 'grace_months' => 0, 'funded_by' => 'by_bank',
                    'avg_amount_monthly' => array_fill(0, $totalMonths, 20000), 'product_mix_monthly' => array_fill(0, $totalMonths, 100),
                    'flat_rate_monthly' => array_fill(0, $totalMonths, 24),
                    'setup_fee_rate_monthly' => array_fill(0, $totalMonths, 0), 'setup_fee_duration_monthly' => array_fill(0, $totalMonths, 12),
                ]]),
                'created_at'               => now(),
                'updated_at'               => now(),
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
        DB::table('securitization_configs')->insert([
            'study_id'                  => $studyId,
            'revenue_stream'            => 'micro_finance',
            'disbursement_date'         => '2026-01',
            'securitization_date'       => '2026-04-01',
            'annual_discount_rate'      => 10,
            'collection_revenue_rate'   => 1,
            'mtl_early_settlement_rate' => 1,
            'securitization_expense'    => 5000,
            'row_order'                 => 0,
        ]);

        // Press "Calculate" (existing branches, then new branches): each one also recalculates the securitization.
        $controller = new MicrofinanceProjectionController();
        $controller->calculate($companyId, $studyId);
        if (!empty($o['new_branches'])) {
            $controller->newBranchesCalculate($companyId, $studyId);
        }

        $study = DB::table('financial_studies')->find($studyId);

        return [
            'm'       => FinancialResultsAggregator::build($studyId, $months, $study, $ga, $products),
            'result'  => DB::table('securitization_results')->where('study_id', $studyId)->first(),
            'results' => DB::table('securitization_results')->where('study_id', $studyId)->get()->all(),
            'studyId' => $studyId,
        ];
    }

    private function mfClient(float $principal, string $disbursement): array
    {
        return LoanEngine::generate([
            'principal' => $principal, 'annual_rate' => MicrofinanceProjectionController::flatToDecreasing(24, 24), 'term_months' => 24,
            'grace_months' => 0, 'disbursement_date' => $disbursement, 'schedule_type' => 'normal', 'payment_timing' => 'end',
            'installment_interval' => 'monthly', 'step_pct' => 0, 'step_interval' => 'annual', 'corridor_changes' => [],
        ])['schedule'];
    }

    private function mfBank(float $principal, string $disbursement, float $margin = 0.03): array
    {
        return LoanEngine::generate([
            'principal' => $principal, 'annual_rate' => 0.22 + $margin, 'term_months' => 24, 'grace_months' => 0, 'disbursement_date' => $disbursement,
            'schedule_type' => 'normal', 'payment_timing' => 'end', 'installment_interval' => 'monthly', 'step_pct' => 0, 'step_interval' => 'annual',
            'corridor_changes' => [['date' => $disbursement, 'corridor_rate' => 0.22, 'margin' => $margin]],
        ])['schedule'];
    }

    private function interestByMonth(array $schedule): array
    {
        $out = [];
        foreach ($schedule as $row) {
            if ($row['row_type'] === 'payment') {
                $month       = substr($row['date'], 0, 7);
                $out[$month] = ($out[$month] ?? 0.0) + $row['interest'];
            }
        }

        return $out;
    }

    public function test_one_entry_gives_one_result_for_the_january_cohort_only(): void
    {
        $r = $this->sold()['results'];

        $this->assertCount(1, $r);
        $this->assertSame('micro_finance', $r[0]->revenue_stream);
        $this->assertMoney(1000000, $r[0]->disbursement_amount);                       // not the February 500,000
    }

    public function test_schedule_amounts_are_the_installments_of_the_decreasing_rate_loan_from_the_sale_date(): void
    {
        $r        = $this->sold()['result'];
        $expected = $this->expectedSale($this->mfClient(1000000, '2026-01-01'), '2026-04-01', 10, 1);

        $this->assertMoney($expected['amounts'], $r->schedule_amounts, '', 0.05);
        $this->assertMoney($expected['interest'], $r->interest_in_schedule, '', 0.05);
    }

    public function test_the_npv_and_the_gain_follow_the_schedule(): void
    {
        $r        = $this->sold()['result'];
        $expected = $this->expectedSale($this->mfClient(1000000, '2026-01-01'), '2026-04-01', 10, 1);

        $this->assertMoney($expected['npv'], $r->net_present_value, '', 0.05);
        $this->assertMoney($r->net_present_value - ($r->schedule_amounts - $r->interest_in_schedule), $r->profit_or_loss, '', 0.05);
    }

    public function test_the_bank_balance_at_the_sale_is_that_of_the_bank_loan_at_cbe_plus_the_microfinance_margin(): void
    {
        $r        = $this->sold()['result'];
        $expected = $this->balanceBefore($this->mfBank(800000, '2026-01-01'), '2026-04');

        $this->assertMoney($expected, $r->bank_facility_balance_at_sec, '', 0.05);
        $this->assertMoney(round($expected * 0.01, 2), $r->settlement_expense, '', 0.05);
    }

    public function test_the_microfinance_margin_in_the_general_assumptions_is_the_one_used(): void
    {
        $r        = $this->sold(['margin' => 5])['result'];
        $expected = $this->balanceBefore($this->mfBank(800000, '2026-01-01', 0.05), '2026-04');

        $this->assertMoney($expected, $r->bank_facility_balance_at_sec, '', 0.05);
    }

    public function test_the_sale_cash_reaches_the_cash_flow_in_the_sale_month_only(): void
    {
        $x = $this->sold();
        $m = $x['m'];

        $this->assertMoney($x['result']->net_present_value, $this->at($m, '2026-04', 'cf_securitization_npv'), '', 0.05);
        $this->assertMoney(0, $this->at($m, '2026-03', 'cf_securitization_npv'));
        $this->assertMoney(0, $this->at($m, '2026-05', 'cf_securitization_npv'));
    }

    public function test_after_the_sale_only_the_february_cohort_earns_interest(): void
    {
        $m        = $this->sold()['m'];
        $january  = $this->interestByMonth($this->mfClient(1000000, '2026-01-01'));
        $february = $this->interestByMonth($this->mfClient(500000, '2026-02-01'));

        foreach ($this->months(36) as $month) {
            $expected = ($month < '2026-04' ? ($january[$month] ?? 0.0) : 0.0) + ($february[$month] ?? 0.0);
            $this->assertMoney($expected, $this->at($m, $month, 'interest_income'), $month, 0.05);
        }
    }

    public function test_after_the_sale_the_bank_loan_is_what_the_february_bank_loan_owes(): void
    {
        $m        = $this->sold()['m'];
        $january  = $this->mfBank(800000, '2026-01-01');
        $february = $this->mfBank(400000, '2026-02-01');

        foreach ($february as $row) {
            $month = substr($row['date'], 0, 7);
            if ($month < '2026-04' || $month > '2028-12') {
                continue;
            }
            $this->assertMoney($row['closing_balance'], $this->at($m, $month, 'bs_portfolio_loans'), $month, 0.1);
        }
        $this->assertMoney($this->balanceBefore($january, '2026-04') + $this->balanceBefore($february, '2026-04'), $this->at($m, '2026-03', 'bs_portfolio_loans'), '', 0.1);
    }

    public function test_the_cash_paid_to_the_bank_after_the_sale_is_that_of_the_february_loan_only(): void
    {
        $m = $this->sold()['m'];

        foreach ($this->mfBank(400000, '2026-02-01') as $row) {
            $month = substr($row['date'], 0, 7);
            if ($row['row_type'] === 'payment' && $month >= '2026-04' && $month <= '2028-12') {
                $this->assertMoney($row['installment'], -$this->at($m, $month, 'cf_bank_funding_payment'), $month, 0.1);
            }
        }
    }

    public function test_the_balance_sheet_balances_every_month(): void
    {
        $this->assertBalanced($this->sold()['m']);
    }

    public function test_the_cohort_of_a_month_includes_what_the_new_branches_lend_that_month(): void
    {
        $r = $this->sold(['new_branches' => true])['result'];

        $this->assertMoney(1200000, $r->disbursement_amount);                          // 1,000,000 existing + 200,000 new branches
    }

    public function test_the_balance_sheet_balances_when_the_cohort_includes_new_branches(): void
    {
        $this->assertBalanced($this->sold(['new_branches' => true])['m']);
    }
}
