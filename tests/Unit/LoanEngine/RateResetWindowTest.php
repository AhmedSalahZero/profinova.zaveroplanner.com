<?php

namespace Tests\Unit\LoanEngine;

use PHPUnit\Framework\TestCase;
use Tests\Concerns\BuildsLoans;

// ══════════════════════════════════════════════════════════════════
//  FinVero NBFS — LoanEngine: a variable loan whose interest is set more often than its installments
//  Location: tests/Unit/LoanEngine/RateResetWindowTest.php
//
//  Rule (phase 3, the same in Vero): the rate is set at the start of each interest period. Reverse factoring
//  "monthly interest, quarterly installment" re-prices every month, also inside the quarter; a loan whose interest
//  is quarterly keeps the quarter's first rate for the whole quarter (that one did not change).
//
//  Example: 1,000,000 variable, 12 months from January 2026, quarterly principal, 24 % until the corridor falls by
//  2 points in February:
//    · rate_reset_months = 1: February's row (January's 31 days) 20,666.67 at 24 %, March's (February, 28 days)
//      17,111.11 at 22 %, April's (March, 31 days) 18,944.44 at 22 % — the quarter collects 56,722.22;
//    · as before (one rate per quarter): 20,666.67 + 18,666.67 + 20,666.67 = 60,000.00 at 24 %.
// ══════════════════════════════════════════════════════════════════
class RateResetWindowTest extends TestCase
{
    use BuildsLoans;

    private function rfLoan(array $change = []): array
    {
        return $this->loan(array_merge([
            'annual_rate' => 0.24, 'term_months' => 12, 'installment_interval' => 'quarterly', 'schedule_type' => 'variable',
            'corridor_changes' => [['date' => '2026-02-01', 'corridor_rate' => 0.20, 'margin' => 0.02]],
        ], $change));
    }

    public function test_monthly_interest_inside_a_quarterly_installment_takes_the_rate_of_each_month(): void
    {
        $rows = $this->rows($this->rfLoan(['rate_reset_months' => 1]));

        $this->assertMoney(20666.67, $rows[1]['monthly_interest'], 'February: January at 24 %');
        $this->assertMoney(17111.11, $rows[2]['monthly_interest'], 'March: February at 22 %');
        $this->assertMoney(18944.44, $rows[3]['monthly_interest'], 'April: March at 22 %');
        $this->assertMoney(56722.22, $rows[3]['interest_payment'], 'the quarter is the sum of its months');
        $this->assertMoney(250000.0, $rows[3]['principal']);
        $this->assertMoney(250000.0 + 56722.22, $rows[3]['installment']);
        $this->assertSame('22%', $rows[2]['annual_rate']);
    }

    public function test_without_the_option_the_quarter_keeps_its_first_rate(): void
    {
        $rows = $this->rows($this->rfLoan());

        $this->assertMoney(20666.67, $rows[1]['monthly_interest']);
        $this->assertMoney(18666.67, $rows[2]['monthly_interest']);
        $this->assertMoney(60000.0, $rows[3]['interest_payment']);
        // the next quarter (April–June) starts after the change: 22 % on the 750,000 left
        $this->assertMoney(750000 * 0.22 * (30 + 31 + 30) / 360, $rows[6]['interest_payment']);
    }

    public function test_quarterly_interest_inside_a_semi_annual_installment_takes_the_rate_of_each_quarter(): void
    {
        // semi-annual principal, quarterly interest: January–March keeps 24 % (the change is inside it),
        // April–June is at 22 %
        $rows = $this->rows($this->rfLoan(['installment_interval' => 'semi_annual', 'rate_reset_months' => 3]));

        $this->assertMoney(1000000 * 0.24 * 31 / 360, $rows[1]['monthly_interest']);
        $this->assertMoney(1000000 * 0.24 * 28 / 360, $rows[2]['monthly_interest']);
        $this->assertMoney(1000000 * 0.22 * 30 / 360, $rows[4]['monthly_interest'], 'May: April at 22 %');
        $this->assertMoney(1000000 * (0.24 * 90 + 0.22 * 91) / 360, $rows[6]['interest_payment'], 'the half year');
    }

    public function test_the_option_changes_nothing_without_a_corridor_change(): void
    {
        $with    = $this->rfLoan(['corridor_changes' => [], 'rate_reset_months' => 1]);
        $without = $this->rfLoan(['corridor_changes' => []]);

        $this->assertSame(array_column($without['schedule'], 'monthly_interest'), array_column($with['schedule'], 'monthly_interest'));
        $this->assertSame(array_column($without['schedule'], 'installment'), array_column($with['schedule'], 'installment'));
    }
}
