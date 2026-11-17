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
//  FinVero NBFS — Microfinance NEW BRANCHES (calculation and statements)
//  Location: tests/Feature/FinancialResults/MicrofinanceNewBranchesTest.php
//
//  Existing branches: 1 officer x 40 loans x 25,000 = 1,000,000 in January 2026 (flat 24 %, 24 months).
//  New branches:      1 officer x 10 loans x 20,000 =   200,000 in January 2026 (flat 30 %, 12 months).
//  Both 80 % funded by the bank at CBE 22 % + 3 % = 25 %. Admin fee 1 %, setup fee 0.
//  The two calculations are stored apart (source = existing / new_branches) and the statements add them up.
// ══════════════════════════════════════════════════════════════════
class MicrofinanceNewBranchesTest extends TestCase
{
    use BuildsMicrofinanceLoans;
    use BuildsFinancialResults;

    private function both(string $newFundedBy = 'by_bank', int $early = 0, array $newBranchExpenses = []): array
    {
        $totalMonths = 36;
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
        $companyId = DB::table('companies')->insertGetId(['name' => 'MF NB Co ' . uniqid()]);
        $studyId   = DB::table('financial_studies')->insertGetId([
            'company_id'          => $companyId,
            'name'                => 'MF NB Study',
            'study_start_date'    => '2026-01-01',
            'duration_years'      => 3,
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
            'admin_fee_monthly'       => json_encode(array_fill(0, $totalMonths, 1)),
            'ecl_rate_monthly'        => json_encode(array_fill(0, $totalMonths, 0)),
            'manpower_hiring'         => json_encode([]),
            'loan_officers_hiring'    => json_encode([['title' => 'Loan Officer', 'net_salary' => 0, 'initial_count' => 1, 'hiring' => array_fill(0, $totalMonths, 0), 'cases' => $cases]]),
            'created_at'              => now(),
            'updated_at'              => now(),
        ]);
        DB::table('microfinance_projection_rows')->insert([
            'study_id' => $studyId, 'scope_type' => 'all_branches', 'row_order' => 0, 'product_name' => 'Micro Loan',
            'tenor_months' => 24, 'grace_months' => 0, 'early_payment_installments_count' => $early, 'funded_by' => 'by_bank',
            'flat_rate_monthly' => json_encode(array_fill(0, $totalMonths, 24)), 'portfolio_by_year' => json_encode([]),
            'product_mix_monthly' => json_encode(array_fill(0, $totalMonths, 100)), 'avg_amount_monthly' => json_encode(array_fill(0, $totalMonths, 25000)),
            'setup_fee_rate_monthly' => json_encode(array_fill(0, $totalMonths, 0)), 'setup_fee_duration_monthly' => json_encode(array_fill(0, $totalMonths, 12)),
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $nbCases    = array_fill(0, $totalMonths, 0);
        $nbCases[0] = 10;
        DB::table('microfinance_new_branch_configs')->insert([
            'study_id'                 => $studyId,
            'scope_type'               => 'all_branches',
            'branch_openings'          => json_encode([]),
            'manpower_hiring'          => json_encode([]),
            'new_loan_officers_hiring' => json_encode([['title' => 'Loan Officer', 'initial_count' => 1, 'hiring_by_month' => array_fill(0, $totalMonths, 0)]]),
            'new_loan_officers_cases'  => json_encode([['cases_by_month' => $nbCases]]),
            'branch_expenses'          => json_encode($newBranchExpenses),
            'product_mix_config'       => json_encode([[
                'tenor_months' => 12, 'grace_months' => 0, 'funded_by' => $newFundedBy, 'early_payment_installments_count' => $early,
                'avg_amount_monthly' => array_fill(0, $totalMonths, 20000), 'product_mix_monthly' => array_fill(0, $totalMonths, 100),
                'flat_rate_monthly' => array_fill(0, $totalMonths, 30),
                'setup_fee_rate_monthly' => array_fill(0, $totalMonths, 0), 'setup_fee_duration_monthly' => array_fill(0, $totalMonths, 12),
            ]]),
            'created_at'               => now(),
            'updated_at'               => now(),
        ]);
        DB::table('study_opening_balances')->insert([
            'financial_study_id' => $studyId, 'cash_bank' => 0, 'equity_data' => json_encode(['paid_up_capital' => 0]),
            'fixed_assets' => json_encode([]), 'portfolio' => json_encode([]), 'liabilities_data' => json_encode([]),
        ]);

        $controller = new MicrofinanceProjectionController();
        $controller->calculate($companyId, $studyId, false);
        $controller->newBranchesCalculate($companyId, $studyId, false);

        $study = DB::table('financial_studies')->find($studyId);

        return ['m' => FinancialResultsAggregator::build($studyId, $months, $study, $ga, $products), 'studyId' => $studyId, 'companyId' => $companyId];
    }

    private function nb(int $studyId, int $monthIndex): object
    {
        $row = DB::table('microfinance_projection_results')->where('study_id', $studyId)->where('source', 'new_branches')->where('month_index', $monthIndex)->first();
        $this->assertNotNull($row, "no new branches result for month {$monthIndex}");

        return $row;
    }

    private function loan(float $principal, float $rate, int $tenor, array $changes = []): array
    {
        return LoanEngine::generate([
            'principal' => $principal, 'annual_rate' => $rate, 'term_months' => $tenor, 'grace_months' => 0, 'disbursement_date' => '2026-01-01',
            'schedule_type' => 'normal', 'payment_timing' => 'end', 'installment_interval' => 'monthly', 'step_pct' => 0, 'step_interval' => 'annual',
            'corridor_changes' => $changes,
        ])['schedule'];
    }

    // Phase 4: the client loan follows Vero's rule (BuildsMicrofinanceLoans): 30 % flat with no setup fee over 12 months,
    // interest = balance × rate ÷ 12 (it used to be LoanEngine's actual days ÷ 360)
    private function client(): array
    {
        return $this->microfinanceClient(200000, 30, 12);
    }

    private function bank(float $principal, int $tenor): array
    {
        return $this->loan($principal, 0.25, $tenor, [['date' => '2026-01-01', 'corridor_rate' => 0.22, 'margin' => 0.03]]);
    }

    private function idx(array $row): int
    {
        return (((int) substr($row['date'], 0, 4)) - 2026) * 12 + ((int) substr($row['date'], 5, 2)) - 1;
    }

    // ── The new branches calculation ─────────────────────────────────────────

    public function test_the_new_branches_are_stored_apart_from_the_existing_branches(): void
    {
        $id = $this->both()['studyId'];

        $this->assertSame(36, DB::table('microfinance_projection_results')->where('study_id', $id)->where('source', 'new_branches')->count());
        $this->assertSame(36, DB::table('microfinance_projection_results')->where('study_id', $id)->where('source', 'existing')->count());
        $this->assertEqualsWithDelta(1000000, (float) DB::table('microfinance_projection_results')->where('study_id', $id)->where('source', 'existing')->sum('new_disbursements'), 0.01);
        $this->assertEqualsWithDelta(200000, (float) DB::table('microfinance_projection_results')->where('study_id', $id)->where('source', 'new_branches')->sum('new_disbursements'), 0.01);
    }

    public function test_the_disbursement_is_the_new_officers_times_cases_times_mix_times_the_average_loan(): void
    {
        $id = $this->both()['studyId'];

        $this->assertEqualsWithDelta(200000, (float) $this->nb($id, 0)->new_disbursements, 0.01);   // 1 x 10 x 100 % x 20,000
        $this->assertSame(10, (int) $this->nb($id, 0)->new_contracts);
        $this->assertEqualsWithDelta(2000, (float) $this->nb($id, 0)->admin_fee_income, 0.01);       // 1 %
    }

    public function test_the_client_interest_and_principal_follow_the_flat_rate_conversion_over_its_own_tenor(): void
    {
        $id = $this->both()['studyId'];

        foreach ($this->client() as $row) {
            if ($row['row_type'] === 'payment' && $this->idx($row) < 36) {
                $mi = $this->idx($row);
                $this->assertEqualsWithDelta($row['interest'], (float) $this->nb($id, $mi)->interest_income, 0.05, "interest {$mi}");
                $this->assertEqualsWithDelta($row['principal'], (float) $this->nb($id, $mi)->principal_collected, 0.05, "principal {$mi}");
            }
        }
    }

    public function test_the_bank_interest_and_principal_are_those_of_the_bank_loan_schedule(): void
    {
        $id = $this->both()['studyId'];

        $this->assertEqualsWithDelta(160000, (float) $this->nb($id, 0)->new_disbursements_bank, 0.01);
        foreach ($this->bank(160000, 12) as $row) {
            if ($row['row_type'] === 'payment' && $this->idx($row) < 36) {
                $mi = $this->idx($row);
                $this->assertEqualsWithDelta($row['interest'], (float) $this->nb($id, $mi)->bank_funding_cost, 0.05, "bank interest {$mi}");
                $this->assertEqualsWithDelta($row['principal'], (float) $this->nb($id, $mi)->bank_principal_repaid, 0.05, "bank principal {$mi}");
            }
        }
    }

    public function test_calculating_the_new_branches_twice_does_not_double_the_results(): void
    {
        $id = $this->both()['studyId'];
        $study = DB::table('financial_studies')->find($id);
        (new MicrofinanceProjectionController())->newBranchesCalculate($study->company_id, $id, false);

        $this->assertSame(36, DB::table('microfinance_projection_results')->where('study_id', $id)->where('source', 'new_branches')->count());
        $this->assertEqualsWithDelta(200000, (float) DB::table('microfinance_projection_results')->where('study_id', $id)->where('source', 'new_branches')->sum('new_disbursements'), 0.01);
    }

    public function test_an_oda_funded_new_product_borrows_from_the_oda_only(): void
    {
        $id = $this->both('by_odas')['studyId'];

        $this->assertEqualsWithDelta(160000, (float) $this->nb($id, 0)->new_disbursements_oda, 0.01);
        $this->assertEqualsWithDelta(0, (float) DB::table('microfinance_projection_results')->where('study_id', $id)->where('source', 'new_branches')->sum('new_disbursements_bank'), 0.01);
        $this->assertEqualsWithDelta(0, (float) DB::table('microfinance_projection_results')->where('study_id', $id)->where('source', 'new_branches')->sum('bank_funding_cost'), 0.01);
    }

    // ── The statements add existing and new branches ─────────────────────────

    public function test_the_statements_show_the_disbursement_of_both_kinds_of_branches(): void
    {
        $m = $this->both()['m'];

        $this->assertMoney(1200000, $this->at($m, '2026-01', 'new_disbursements'), '', 0.01);
    }

    public function test_the_bank_loan_on_the_balance_sheet_is_the_sum_of_both_bank_loan_schedules(): void
    {
        $m        = $this->both()['m'];
        $existing = $this->bank(800000, 24);
        $new      = $this->bank(160000, 12);

        $newClosing = [];
        foreach ($new as $row) {
            $newClosing[substr($row['date'], 0, 7)] = (float) $row['closing_balance'];
        }
        foreach ($existing as $row) {
            $month = substr($row['date'], 0, 7);
            if ($month > '2028-12') {
                continue;
            }
            $this->assertMoney($row['closing_balance'] + ($newClosing[$month] ?? 0.0), $this->at($m, $month, 'bs_portfolio_loans'), $month, 0.15);
        }
    }

    public function test_the_principal_repaid_to_the_bank_is_that_of_both_bank_loans(): void
    {
        $m   = $this->both()['m'];
        $new = [];
        foreach ($this->bank(160000, 12) as $row) {
            if ($row['row_type'] === 'payment') {
                $new[substr($row['date'], 0, 7)] = (float) $row['principal'];
            }
        }

        foreach ($this->bank(800000, 24) as $row) {
            $month = substr($row['date'], 0, 7);
            if ($row['row_type'] === 'payment' && $month <= '2028-12') {
                $this->assertMoney($row['principal'] + ($new[$month] ?? 0.0), $this->at($m, $month, 'bank_funding_repayment'), $month, 0.1);
            }
        }
    }

    public function test_the_balance_sheet_balances_every_month(): void
    {
        $this->assertBalanced($this->both()['m']);
    }

    // Fix H3: an installment paid in advance at disbursement lowers the portfolio of the disbursement month
    // (200,000 lent by the new branch in January → 200,000 − the first installment's principal).
    public function test_an_installment_paid_in_advance_lowers_the_new_branches_portfolio_of_the_disbursement_month(): void
    {
        $id = $this->both('by_bank', 1)['studyId'];
        $first = array_values(array_filter($this->client(), fn ($r) => $r['row_type'] === 'payment'))[0];

        $this->assertMoney((float) $first['principal'], (float) $this->nb($id, 0)->principal_collected, '', 0.05);
        $this->assertMoney(200000 - (float) $first['principal'], (float) $this->nb($id, 0)->outstanding_portfolio, '', 0.05);
    }

    public function test_the_balance_sheet_balances_every_month_with_installments_paid_in_advance(): void
    {
        $this->assertBalanced($this->both('by_bank', 1)['m']);
    }

    // Fix X1: calculating the existing branches again used to delete the new branches' expense results too
    // (until the new branches were calculated again), so their 5,000 rent left the statements.
    public function test_calculating_the_existing_branches_again_keeps_the_new_branches_expenses(): void
    {
        $x = $this->both('by_bank', 0, [['expense_category' => 'Rent', 'expense_name' => 'Branch rent', 'monthly_amount' => 5000, 'payment_terms' => 'Cash']]);
        $newBranchRows = fn () => DB::table('microfinance_branch_expense_results')->where('study_id', $x['studyId'])->where('expense_key', 'like', 'mf_nb_expense_%')->get();
        $before = $newBranchRows();
        $this->assertGreaterThan(0, $before->count());
        $this->assertEqualsWithDelta(5000, (float) $before->firstWhere('month_index', 0)->pl_amount, 0.01);

        (new MicrofinanceProjectionController())->calculate($x['companyId'], $x['studyId'], false);

        $this->assertEquals($before->pluck('pl_amount', 'month_index')->all(), $newBranchRows()->pluck('pl_amount', 'month_index')->all());
    }

    public function test_the_balance_sheet_balances_every_month_when_the_new_product_is_funded_by_the_oda(): void
    {
        $this->assertBalanced($this->both('by_odas')['m']);
    }
}
