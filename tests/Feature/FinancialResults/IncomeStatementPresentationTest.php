<?php

namespace Tests\Feature\FinancialResults;

use Illuminate\Support\Facades\DB;
use Tests\Concerns\BuildsFinancialResults;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  FinVero NBFS — where each line sits on the income statement (phase 8)
//  Location: tests/Feature/FinancialResults/IncomeStatementPresentationTest.php
//
//  The presentation both systems share (the user's decision): the ECL comes after EBITDA with the depreciation and
//  the right-of-use amortisation (as Vero; it was a cost above Gross Profit); the expenses of a cost-of-service
//  category are above Gross Profit, like the cost-of-service salaries (as Vero; they were all below it); the surplus
//  cash interest and the lease interest stay below EBIT. Net profit does not move.
//  Example (January): interest 100,000, ECL 3,000, a cost-of-service expense 5,000 and an admin expense 15,000 →
//  Gross Profit 95,000, EBITDA 80,000, EBIT 77,000.
// ══════════════════════════════════════════════════════════════════
class IncomeStatementPresentationTest extends TestCase
{
    use BuildsFinancialResults;

    private function statements(): array
    {
        $companyId = DB::table('companies')->insertGetId(['name' => 'Presentation Co '.uniqid()]);
        $service = DB::table('expense_categories')->insertGetId(['company_id' => $companyId, 'category_name' => 'Cost of Service', 'cost_center' => 'cost_of_service']);
        $admin = DB::table('expense_categories')->insertGetId(['company_id' => $companyId, 'category_name' => 'General', 'cost_center' => 'admin_general']);

        return $this->scenario([
            'company_id' => $companyId,
            'tax' => 0,
            'streams' => ['leasing'],
            'results' => ['leasing_projection_results' => array_merge(
                [['month' => '2026-01-01', 'interest_income' => 100000, 'new_disbursements' => 1000000, 'outstanding_portfolio' => 1000000, 'ecl_provision' => 3000]],
                array_map(fn ($i) => ['month' => sprintf('2026-%02d-01', $i), 'outstanding_portfolio' => 1000000], range(2, 12)),
            )],
            'opening' => ['cash' => 2000000, 'equity' => ['paid_up_capital' => 2000000]],
            'expenses' => [
                ['tab_type' => 'fixed_recurring', 'amount' => 5000, 'frequency' => 'monthly', 'expense_category_id' => $service, 'end_date' => '2026-01'],
                ['tab_type' => 'fixed_recurring', 'amount' => 15000, 'frequency' => 'monthly', 'expense_category_id' => $admin, 'end_date' => '2026-01'],
            ],
        ]);
    }

    public function test_the_ecl_is_after_ebitda_and_a_cost_of_service_expense_above_gross_profit(): void
    {
        $m = $this->statements();

        $this->assertMoney(100000, $this->at($m, '2026-01', 'total_revenue'));
        $this->assertMoney(5000, $this->at($m, '2026-01', 'cos_expenses'));
        // before phase 8: Gross Profit 97,000 (100,000 − the 3,000 ECL; every expense below it), EBITDA 77,000
        $this->assertMoney(95000, $this->at($m, '2026-01', 'gross_profit'));
        $this->assertMoney(80000, $this->at($m, '2026-01', 'ebitda'));
        $this->assertMoney(77000, $this->at($m, '2026-01', 'ebit'));           // the same as before
        // the costs between Gross Profit and EBIT: the 15,000 admin expense and the 3,000 ECL
        $this->assertMoney(18000, $this->at($m, '2026-01', 'total_opex'));
        $this->assertMoney(77000, $this->at($m, '2026-01', 'net_profit'));
        $this->assertBalanced($m);
    }

    public function test_the_expense_lines_say_which_ones_are_cost_of_service(): void
    {
        $m = $this->statements();

        $this->assertSame(['cost_of_service', 'opex'], array_column($m['__expense_lines'], 'cost_center'));
    }
}
