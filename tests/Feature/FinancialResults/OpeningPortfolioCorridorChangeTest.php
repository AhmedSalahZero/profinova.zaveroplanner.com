<?php

namespace Tests\Feature\FinancialResults;

use Tests\Concerns\BuildsFinancialResults;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  FinVero NBFS — a CBE corridor change on the opening portfolio
//  Location: tests/Feature/FinancialResults/OpeningPortfolioCorridorChangeTest.php
//
//  Rule: the corridor change is a yearly rate, so one month of it on the
//  opening portfolio is the outstanding at the start of the month × change ÷ 12.
//  Without ÷ 12 the monthly effect was twelve times too big (Vero had the same bug).
//  Example: 1,200,000 outstanding, corridor −1 % → −1,000 a month.
//  The opening portfolio's bank loans pay the same change on their balance (phase 5).
// ══════════════════════════════════════════════════════════════════
class OpeningPortfolioCorridorChangeTest extends TestCase
{
    use BuildsFinancialResults;

    public function test_one_month_of_a_corridor_change_is_one_twelfth_of_the_yearly_change(): void
    {
        $m = $this->scenario([
            'ga' => ['cbe_changes' => array_merge([-1, -1], array_fill(0, 10, 0))],
            'opening' => [
                'cash' => 1000000,
                'portfolio' => ['performing' => ['amount' => 1200000, 'principal_schedule' => []]],
                'equity' => ['paid_up_capital' => 2200000],
            ],
        ]);

        $this->assertMoney(-1000.0, $this->at($m, '2026-01', 'ob_corridor_change_gain_loss'));
        $this->assertMoney(-1000.0, $this->at($m, '2026-02', 'ob_corridor_change_gain_loss'));
        $this->assertMoney(0.0, $this->at($m, '2026-03', 'ob_corridor_change_gain_loss'));
        $this->assertMoney(-1000.0, $this->at($m, '2026-01', 'cf_ob_corridor_change'));
        $this->assertBalanced($m);
    }

    // Phase 5 (as Vero): the month's effect is on the balance at the START of the month, before the month's principal
    // is collected — 600,000 of the 1,200,000 is collected in January: January −1,000, February 600,000 × −1 % ÷ 12
    // = −500. (It used to be the balance after the collection: January −500.)
    public function test_the_effect_is_on_the_balance_at_the_start_of_the_month(): void
    {
        $m = $this->scenario([
            'ga' => ['cbe_changes' => array_merge([-1, -1], array_fill(0, 10, 0))],
            'opening' => [
                'cash' => 1000000,
                'portfolio' => ['performing' => ['amount' => 1200000, 'principal_schedule' => [['month' => '2026-01', 'amount' => 600000]]]],
                'equity' => ['paid_up_capital' => 2200000],
            ],
        ]);

        $this->assertMoney(-1000.0, $this->at($m, '2026-01', 'ob_corridor_change_gain_loss'));
        $this->assertMoney(-500.0, $this->at($m, '2026-02', 'ob_corridor_change_gain_loss'));
        $this->assertBalanced($m);
    }

    // Phase 5 (as Vero, "Existing Portfolio Corridor Changes"): the bank loans that fund the opening portfolio are
    // re-priced too — 1,200,000 owed, 600,000 repaid in January, corridor +1 %: January 1,200,000 × 1 % ÷ 12 = 1,000
    // more interest, February 500, paid with the month's bank payment. FinVero did not charge it.
    public function test_the_opening_portfolio_loans_pay_the_corridor_change_on_their_balance(): void
    {
        $m = $this->scenario([
            'tax' => 0,
            'ga' => ['cbe_changes' => array_merge([1, 1], array_fill(0, 10, 0))],
            'opening' => [
                'cash' => 1200000,
                'portfolio' => ['performing' => ['amount' => 1200000, 'principal_schedule' => []]],
                'liabilities' => [
                    'portfolio_loans_amount' => 1200000,
                    'portfolio_loans_principal_schedule' => [['month' => '2026-01', 'amount' => 600000]],
                ],
                'equity' => ['paid_up_capital' => 1200000],
            ],
        ]);

        $this->assertMoney(1000.0, $this->at($m, '2026-01', 'ob_portfolio_loan_corridor_change'));
        $this->assertMoney(500.0, $this->at($m, '2026-02', 'ob_portfolio_loan_corridor_change'));
        $this->assertMoney(0.0, $this->at($m, '2026-03', 'ob_portfolio_loan_corridor_change'));
        $this->assertMoney(1000.0, $this->at($m, '2026-01', 'bank_funding_cost'));
        // the portfolio itself gains the same change: +1,000 a month on its 1,200,000
        $this->assertMoney(0.0, $this->at($m, '2026-01', 'ebt'));
        $this->assertMoney(-(600000 + 1000), $this->at($m, '2026-01', 'cf_bank_funding_payment'));
        $this->assertMoney(500.0, $this->at($m, '2026-02', 'ebt'));
        $this->assertBalanced($m);
    }
}
