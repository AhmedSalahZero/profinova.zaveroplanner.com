<?php

namespace Tests\Feature\FinancialResults;

use Tests\Concerns\BuildsFinancialResults;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  FinVero NBFS — the base of a "% of collection / portfolio / disbursement" expense (round 2)
//  Location: tests/Feature/FinancialResults/ExpensePercentageBaseTest.php
//
//  Found with Vero study 110 (all production studies through the gate): with no stream selected the page means "All
//  active streams", so the base is the study's streams, as for "% of revenue" (phase 6) and as Vero. It took the global
//  totals, which also hold the opening portfolio. Example: a leasing study with an opening portfolio collecting 50,000
//  principal + 10,000 interest in January, and leasing loans collecting 30,000 + 6,000 → 2 % of collection is
//  2 % × 36,000 = 720, not 2 % × 96,000 = 1,920.
// ══════════════════════════════════════════════════════════════════
class ExpensePercentageBaseTest extends TestCase
{
    use BuildsFinancialResults;

    private function study(array $expense): array
    {
        return $this->scenario([
            'tax'      => 0,
            'streams'  => ['leasing'],
            'results'  => ['leasing_projection_results' => array_merge(
                [['month' => '2026-01-01', 'interest_income' => 6000, 'principal_collected' => 30000, 'new_disbursements' => 100000, 'outstanding_portfolio' => 70000]],
                array_map(fn ($i) => ['month' => sprintf('2026-%02d-01', $i), 'outstanding_portfolio' => 70000], range(2, 12)),
            )],
            'opening'  => [
                'cash'      => 1000000,
                'portfolio' => ['performing' => ['amount' => 200000,
                    'principal_schedule' => [['month' => '2026-01', 'amount' => 50000]],
                    'interest_schedule'  => [['month' => '2026-01', 'amount' => 10000]]]],
                'equity'    => ['paid_up_capital' => 1200000],
            ],
            'expenses' => [array_merge(['tab_type' => 'percentage', 'start_date' => '2026-01', 'applied_streams' => []], $expense)],
        ]);
    }

    public function test_a_percentage_of_collection_with_no_stream_is_on_the_streams_not_the_opening_portfolio(): void
    {
        $m = $this->study(['rate' => 2, 'pct_basis' => 'pct_collection']);

        $this->assertMoney(720, $this->at($m, '2026-01', 'expense_0'), '2 % × (30,000 + 6,000); it was 2 % × 96,000 = 1,920');
    }

    public function test_a_percentage_of_portfolio_and_of_disbursement_with_no_stream_are_on_the_streams(): void
    {
        $this->assertMoney(700, $this->at($this->study(['rate' => 1, 'pct_basis' => 'pct_portfolio']), '2026-01', 'expense_0'), '1 % × 70,000 of leasing');
        $this->assertMoney(1000, $this->at($this->study(['rate' => 1, 'pct_basis' => 'pct_disbursement']), '2026-01', 'expense_0'), '1 % × 100,000');
    }

    public function test_a_percentage_of_microfinance_revenue_holds_the_setup_fee(): void
    {
        // Vero study 132: a microfinance loan's first instalment carries its setup fee instead of the month's interest,
        // so 1.5 % of revenue is on interest + setup fee. Example: 3,417,267 interest + 861,120 fee → 1.5 % = 64,176
        // (it was 1.5 % × 3,417,267 = 51,259).
        $m = $this->scenario([
            'tax'      => 0,
            'streams'  => ['micro_finance'],
            'results'  => ['microfinance_projection_results' => [['month_index' => 0, 'source' => 'existing', 'interest_income' => 3417267, 'setup_fee_income' => 861120]]],
            'opening'  => ['cash' => 1000000, 'equity' => ['paid_up_capital' => 1000000]],
            'expenses' => [['tab_type' => 'percentage', 'rate' => 1.5, 'pct_basis' => 'pct_revenue', 'start_date' => '2026-01', 'applied_streams' => ['micro_finance']]],
        ]);

        $this->assertMoney(64175.81, $this->at($m, '2026-01', 'expense_0'), '1.5 % × 4,278,387');
    }
}
