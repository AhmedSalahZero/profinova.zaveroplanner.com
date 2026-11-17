<?php

namespace Tests\Feature\FinancialResults;

use Tests\Concerns\BuildsFinancialResults;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  FinVero NBFS — an expense charged per new contract ("Cost per Contract")
//  Location: tests/Feature/FinancialResults/CostPerContractTest.php
//
//  Rule: the expense = its amount × the new contracts of the month, of the streams and products it applies to
//  (products as the Expenses page sends them: "stream::product"). A leasing, reverse factoring, ijara or factoring
//  row counts one contract in each month it lends; microfinance counts its new loans, by product.
//  Fix M1: leasing and reverse factoring were read from a column their pages never fill (never counted);
//  microfinance was read one month early (the first month's contracts were lost) and only as "all products",
//  so an expense applied to one product counted nothing.
// ══════════════════════════════════════════════════════════════════
class CostPerContractTest extends TestCase
{
    use BuildsFinancialResults;

    /** @param array<string, list<float|int>> $leasing product → monthly amounts */
    private function study(array $expense, array $results): array
    {
        return $this->scenario([
            'tax'      => 0,
            'streams'  => ['leasing', 'reverse_factoring', 'micro_finance'],
            'expenses' => [array_merge(['tab_type' => 'percentage', 'pct_basis' => 'cost_per_contract', 'rate' => 100], $expense)],
            'results'  => $results,
        ]);
    }

    private function lendingRows(): array
    {
        return [
            'leasing_projection_rows' => [
                ['investing_category' => 'Cars',   'portfolio_by_year' => json_encode([100000, 0, 50000])],
                ['investing_category' => 'Trucks', 'portfolio_by_year' => json_encode([30000])],
            ],
            'reverse_factoring_projection_rows' => [
                ['investing_category' => 'Anchor', 'portfolio_by_year' => json_encode([0, 20000])],
            ],
        ];
    }

    private function microfinanceRows(?array $byProductJan, ?array $byProductFeb): array
    {
        return ['microfinance_projection_results' => [
            ['month_index' => 0, 'source' => 'existing', 'new_contracts' => 40, 'new_contracts_by_product' => $byProductJan === null ? null : json_encode($byProductJan)],
            ['month_index' => 1, 'source' => 'existing', 'new_contracts' => 20, 'new_contracts_by_product' => $byProductFeb === null ? null : json_encode($byProductFeb)],
        ]];
    }

    public function test_leasing_and_reverse_factoring_count_one_contract_per_row_and_month_they_lend(): void
    {
        // 100 a contract: January 2 leasing rows = 200, February the RF row = 100, March Cars = 100
        $m = $this->study(['applied_streams' => ['leasing', 'reverse_factoring']], $this->lendingRows());

        $this->assertMoney(200, $this->at($m, '2026-01', 'expense_0'));
        $this->assertMoney(100, $this->at($m, '2026-02', 'expense_0'));
        $this->assertMoney(100, $this->at($m, '2026-03', 'expense_0'));
        $this->assertMoney(0, $this->at($m, '2026-04', 'expense_0'));
    }

    public function test_an_expense_applied_to_one_product_counts_only_its_contracts(): void
    {
        $m = $this->study(['applied_streams' => ['leasing'], 'applied_products' => ['leasing::Cars']], $this->lendingRows());

        $this->assertMoney(100, $this->at($m, '2026-01', 'expense_0'));
        $this->assertMoney(0, $this->at($m, '2026-02', 'expense_0'));
        $this->assertMoney(100, $this->at($m, '2026-03', 'expense_0'));
    }

    public function test_microfinance_contracts_are_counted_in_their_own_month_and_by_product(): void
    {
        // 10 a contract; January 40 loans (30 Micro Loan + 10 SME), February 20 Micro Loan
        $results = $this->microfinanceRows(['Micro Loan' => 30, 'SME' => 10], ['Micro Loan' => 20]);

        $all = $this->study(['rate' => 10, 'applied_streams' => ['micro_finance']], $results);
        $this->assertMoney(400, $this->at($all, '2026-01', 'expense_0'));          // it used to be February's 200, in January
        $this->assertMoney(200, $this->at($all, '2026-02', 'expense_0'));

        $sme = $this->study(['rate' => 10, 'applied_streams' => ['micro_finance'], 'applied_products' => ['micro_finance::SME']], $results);
        $this->assertMoney(100, $this->at($sme, '2026-01', 'expense_0'));          // it used to be 0
        $this->assertMoney(0, $this->at($sme, '2026-02', 'expense_0'));
    }

    public function test_microfinance_results_calculated_before_the_products_were_saved_count_all_the_loans(): void
    {
        $m = $this->study(['rate' => 10, 'applied_streams' => ['micro_finance']], $this->microfinanceRows(null, null));

        $this->assertMoney(400, $this->at($m, '2026-01', 'expense_0'));
        $this->assertMoney(200, $this->at($m, '2026-02', 'expense_0'));
    }
}
