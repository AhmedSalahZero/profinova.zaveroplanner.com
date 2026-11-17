<?php

namespace Tests\Feature\FinancialResults;

use Tests\Concerns\BuildsFinancialResults;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  FinVero NBFS — when and by how much an expense rises (round 2, the user's decision: Vero's model)
//  Location: tests/Feature/FinancialResults/ExpenseIncreaseTest.php
//
//  As Vero (MonthlyFixedRepeatingAmountEquation): the amount rises every 3, 6 or 12 months counted from the expense's
//  own start month, each time by the rate of the study year the rise falls in (a rate per year from the second year;
//  none in the first). FinVero raised every expense each January by one rate: found with Vero studies 132 and 137
//  (all production studies through the gate), whose Basic Salary rises 45 % then 25 %.
// ══════════════════════════════════════════════════════════════════
class ExpenseIncreaseTest extends TestCase
{
    use BuildsFinancialResults;

    private function study(array $expense, int $years = 3): array
    {
        return $this->scenario([
            'tax'      => 0,
            'years'    => $years,
            'opening'  => ['cash' => 2000000000, 'equity' => ['paid_up_capital' => 2000000000]],
            'expenses' => [array_merge(['tab_type' => 'fixed_recurring', 'frequency' => 'monthly', 'start_date' => '2026-01'], $expense)],
        ]);
    }

    public function test_each_study_year_has_its_own_rate(): void
    {
        // Vero study 132: 16,348,865 a month, +45 % in 2027, +25 % in 2028 → 23,705,854.25 then 29,632,317.83
        // (FinVero took 45 % twice: 34,373,488.66 in 2028)
        $m = $this->study(['amount' => 16348865, 'increase_rates' => [45, 25]]);

        $this->assertMoney(16348865, $this->at($m, '2026-12', 'expense_0'));
        $this->assertMoney(23705854.25, $this->at($m, '2027-01', 'expense_0'));
        $this->assertMoney(29632317.81, $this->at($m, '2028-01', 'expense_0'), '', 0.02);
    }

    public function test_an_expense_rises_a_year_after_its_own_start(): void
    {
        // from March 2026, 10 % a year: 1,000 until February 2027, 1,100 from March 2027 (it rose in January)
        $m = $this->study(['amount' => 1000, 'start_date' => '2026-03', 'annual_increase_pct' => 10], 2);

        $this->assertMoney(1000, $this->at($m, '2027-01', 'expense_0'), 'it was 1,100');
        $this->assertMoney(1000, $this->at($m, '2027-02', 'expense_0'));
        $this->assertMoney(1100, $this->at($m, '2027-03', 'expense_0'));
    }

    public function test_a_quarterly_increase_rises_every_three_months_from_the_second_year(): void
    {
        // every 3 months from January 2026, 4 % in 2027 and 8 % in 2028: the rises of April, July and October 2026 fall in
        // the first year (no rate), then 1,000 × 1.04 = 1,040 in January 2027, 1,081.60 in April, 1,124.86 in July,
        // 1,169.86 in October, and × 1.08 = 1,263.45 in January 2028
        $m = $this->study(['amount' => 1000, 'increase_interval' => 'quarterly', 'increase_rates' => [4, 8]]);

        $this->assertMoney(1000, $this->at($m, '2026-12', 'expense_0'));
        $this->assertMoney(1040, $this->at($m, '2027-01', 'expense_0'));
        $this->assertMoney(1081.60, $this->at($m, '2027-04', 'expense_0'));
        $this->assertMoney(1169.86, $this->at($m, '2027-10', 'expense_0'), '', 0.02);
        $this->assertMoney(1263.45, $this->at($m, '2028-01', 'expense_0'), '', 0.02);
        $this->assertBalanced($m);
    }
}
