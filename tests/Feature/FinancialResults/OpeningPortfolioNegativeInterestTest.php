<?php

namespace Tests\Feature\FinancialResults;

use Tests\Concerns\BuildsFinancialResults;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  FinVero NBFS — a negative month in the opening portfolio's interest schedule (round 2)
//  Location: tests/Feature/FinancialResults/OpeningPortfolioNegativeInterestTest.php
//
//  Found with Vero study 107 (all 48 production studies through the gate): the user typed −1,318,886 as December's
//  interest (a correction). The cash flow took it, the income statement only took positive months, so FinVero's balance
//  sheet was out by 1,318,886; Vero books it in both. Example: 1,000 in January and −300 in February → revenue 1,000
//  then −300, cash in 1,000 then out 300, and the balance sheet balances.
// ══════════════════════════════════════════════════════════════════
class OpeningPortfolioNegativeInterestTest extends TestCase
{
    use BuildsFinancialResults;

    public function test_a_negative_interest_month_is_booked_as_the_cash_flow_books_it(): void
    {
        $m = $this->scenario([
            'tax'     => 0,
            'streams' => ['leasing'],
            'results' => ['leasing_projection_results' => array_map(fn ($i) => ['month' => sprintf('2026-%02d-01', $i)], range(1, 12))],
            'opening' => [
                'cash'      => 1000000,
                'portfolio' => ['performing' => ['amount' => 60000, 'principal_schedule' => [], 'interest_schedule' => [
                    ['month' => '2026-01', 'amount' => 1000], ['month' => '2026-02', 'amount' => -300],
                ]]],
                'equity'    => ['paid_up_capital' => 1060000],
            ],
        ]);

        $this->assertMoney(1000, $this->at($m, '2026-01', 'ob_portfolio_interest_income'));
        $this->assertMoney(-300, $this->at($m, '2026-02', 'ob_portfolio_interest_income'), 'it was 0');
        $this->assertMoney(-300, $this->at($m, '2026-02', 'total_revenue'));
        $this->assertBalanced($m, 'it was out by 300 from February');
    }

    public function test_a_negative_interest_month_of_the_opening_bank_loans_is_booked(): void
    {
        // Vero study 107 again: −3,009,932 typed as December's interest on the opening bank loans; FinVero dropped it
        // from both the cost and the cash. Example: 2,000 in January and −500 in February.
        $m = $this->scenario([
            'tax'     => 0,
            'streams' => ['leasing'],
            'results' => ['leasing_projection_results' => array_map(fn ($i) => ['month' => sprintf('2026-%02d-01', $i)], range(1, 12))],
            'opening' => [
                'cash'        => 1000000,
                'liabilities' => ['portfolio_loans_amount' => 100000, 'portfolio_loans_principal_schedule' => [], 'portfolio_loans_interest_schedule' => [
                    ['month' => '2026-01', 'amount' => 2000], ['month' => '2026-02', 'amount' => -500],
                ]],
                'equity'      => ['paid_up_capital' => 900000],
            ],
        ]);

        $this->assertMoney(2000, $this->at($m, '2026-01', 'ob_portfolio_loan_interest'));
        $this->assertMoney(-500, $this->at($m, '2026-02', 'ob_portfolio_loan_interest'), 'it was 0');
        $this->assertBalanced($m);
    }
}
