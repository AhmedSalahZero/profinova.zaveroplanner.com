<?php

namespace Tests\Feature\Studies;

use App\Http\Controllers\MicrofinanceProjectionController;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ActsOnStudies;
use Tests\Concerns\BuildsCompany;
use Tests\Concerns\BuildsStreamPages;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  FinVero NBFS — Microfinance funding page and its loan report: the new branches' loans
//  Location: tests/Feature/Studies/MicrofinanceFundingNewBranchesTest.php
//
//  January 2026: the existing branches lend 1 officer × 40 cases × 25,000 = 1,000,000 (funded by the bank), the new
//  branches 1 officer × 10 cases × 20,000 = 200,000 (funded by ODAs). The calculation lends both (1,200,000), as Vero,
//  whose loans page sums every product, existing and new branches, by funding (MicrofinanceLoanController::store). The
//  funding page showed the existing branches only (it read a column that does not exist for the new ones) and so did
//  the loan report (the user's decision, 2026-12-02: as the calculation).
// ══════════════════════════════════════════════════════════════════
class MicrofinanceFundingNewBranchesTest extends TestCase
{
    use ActsOnStudies;
    use BuildsCompany;
    use BuildsStreamPages;

    private function study(): array
    {
        [$company, $user, $study, $url] = $this->streamSetup('micro_finance', 'sales/microfinance/funding');
        $cases = array_fill(0, 24, 0);
        $cases[0] = 40;
        DB::table('microfinance_projection_configs')->insert([
            'study_id' => $study->id, 'planning_mode' => 'all_branches', 'existing_branches_count' => 1,
            'admin_fee_monthly' => json_encode(array_fill(0, 24, 0)), 'ecl_rate_monthly' => json_encode(array_fill(0, 24, 0)),
            'manpower_hiring' => json_encode([]),
            'loan_officers_hiring' => json_encode([['title' => 'Loan Officer', 'net_salary' => 0, 'initial_count' => 1, 'hiring' => array_fill(0, 24, 0), 'cases' => $cases]]),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('microfinance_projection_rows')->insert([
            'study_id' => $study->id, 'scope_type' => 'all_branches', 'row_order' => 0, 'product_name' => 'Existing Loan',
            'tenor_months' => 12, 'grace_months' => 0, 'early_payment_installments_count' => 0, 'funded_by' => 'by_bank',
            'flat_rate_monthly' => json_encode(array_fill(0, 24, 24)), 'portfolio_by_year' => json_encode([]),
            'product_mix_monthly' => json_encode(array_fill(0, 24, 100)), 'avg_amount_monthly' => json_encode(array_fill(0, 24, 25000)),
            'setup_fee_rate_monthly' => json_encode(array_fill(0, 24, 0)), 'setup_fee_duration_monthly' => json_encode(array_fill(0, 24, 12)),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $nbCases = array_fill(0, 24, 0);
        $nbCases[0] = 10;
        DB::table('microfinance_new_branch_configs')->insert([
            'study_id' => $study->id, 'scope_type' => 'all_branches', 'branch_openings' => json_encode([]), 'manpower_hiring' => json_encode([]),
            'new_loan_officers_hiring' => json_encode([['title' => 'Loan Officer', 'initial_count' => 1, 'hiring_by_month' => array_fill(0, 24, 0)]]),
            'new_loan_officers_cases' => json_encode([['cases_by_month' => $nbCases]]),
            'branch_expenses' => json_encode([]),
            'product_mix_config' => json_encode([[
                'product_name' => 'New Branch Loan', 'tenor_months' => 12, 'grace_months' => 0, 'funded_by' => 'by_odas',
                'avg_amount_monthly' => array_fill(0, 24, 20000), 'product_mix_monthly' => array_fill(0, 24, 100),
                'flat_rate_monthly' => array_fill(0, 24, 24),
                'setup_fee_rate_monthly' => array_fill(0, 24, 0), 'setup_fee_duration_monthly' => array_fill(0, 24, 12),
            ]]),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $controller = new MicrofinanceProjectionController();
        $controller->calculate($company->id, $study->id, false);
        $controller->newBranchesCalculate($company->id, $study->id, false);

        return [$user, $url, $study];
    }

    public function test_the_funding_page_splits_what_the_calculation_lends_existing_and_new_branches(): void
    {
        [$user, $url, $study] = $this->study();
        $lent = (float) DB::table('microfinance_projection_results')->where('study_id', $study->id)->where('month_index', 0)->sum('new_disbursements');
        $this->assertEqualsWithDelta(1200000, $lent, 0.01, 'the calculation lends both');

        $props = $this->props($this->actingAs($user)->get($url)->assertOk());

        $this->assertEqualsWithDelta(1000000, $props['mtlDisbursements'][0], 0.01, 'the existing branches, funded by the bank');
        $this->assertEqualsWithDelta(200000, $props['odaDisbursements'][0], 0.01, 'the new branches, funded by ODAs');
        $this->assertEqualsWithDelta(1200000, $props['aggregatedDisbursements'][0], 0.01);
    }

    public function test_the_loan_report_has_the_new_branches_loans_with_their_own_product(): void
    {
        [$user, $url] = $this->study();

        $loans = $this->actingAs($user)->getJson($url . '/report')->assertOk()->json('loans');

        $this->assertEqualsCanonicalizing(['Existing Loan', 'New Branch Loan'], array_column($loans, 'product_name'));
        $byName = array_column($loans, null, 'product_name');
        $this->assertEqualsWithDelta(1000000, $byName['Existing Loan']['client_principal'], 0.01);
        $this->assertEqualsWithDelta(200000, $byName['New Branch Loan']['client_principal'], 0.01);
        $this->assertSame('by_odas', $byName['New Branch Loan']['funded_by']);
        $this->assertSame(10, $byName['New Branch Loan']['num_loans']);
    }
}
