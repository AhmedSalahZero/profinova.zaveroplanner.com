<?php

namespace Tests\Feature\FinancialResults;

use Tests\Concerns\BuildsFinancialResults;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  FinVero NBFS — Operating expenses (Expenses page → Income Statement)
//  Location: tests/Feature/FinancialResults/ExpensesTest.php
//
//  Expense types tested: fixed recurring (monthly / quarterly / annual,
//  with start date, end date and yearly increase), one-time (spread over
//  months, paid in cash on the start date) and percentage of revenue.
//  Each expense becomes the line  expense_<n>  (n = its position, from 0).
// ══════════════════════════════════════════════════════════════════
class ExpensesTest extends TestCase
{
    use BuildsFinancialResults;

    private function run2(array $expenses, int $years = 2, float $monthlyInterest = 0): array
    {
        $rows = [];
        for ($i = 0; $i < $years * 12; $i++) {
            $rows[] = ['month' => sprintf('%04d-%02d-01', 2026 + intdiv($i, 12), ($i % 12) + 1), 'interest_income' => $monthlyInterest];
        }

        return $this->scenario([
            'years'    => $years,
            'tax'      => 0,
            'streams'  => ['leasing'],
            'results'  => ['leasing_projection_results' => $rows],
            'opening'  => ['cash' => 1000000, 'equity' => ['paid_up_capital' => 1000000]],
            'expenses' => $expenses,
        ]);
    }

    public function test_a_monthly_expense_is_charged_every_month(): void
    {
        $m = $this->run2([['tab_type' => 'fixed_recurring', 'amount' => 10000, 'frequency' => 'monthly']]);

        foreach ($this->series($m, 'expense_0') as $month => $amount) {
            $this->assertMoney(10000, $amount, $month);
        }
    }

    public function test_a_quarterly_expense_is_charged_three_months_worth_at_the_end_of_each_quarter(): void
    {
        $m = $this->run2([['tab_type' => 'fixed_recurring', 'amount' => 1000, 'frequency' => 'quarterly']]);

        $this->assertMoney(0, $this->at($m, '2026-01', 'expense_0'));
        $this->assertMoney(3000, $this->at($m, '2026-03', 'expense_0'));
        $this->assertMoney(3000, $this->at($m, '2026-06', 'expense_0'));
        $this->assertMoney(3000, $this->at($m, '2026-12', 'expense_0'));
        $this->assertMoney(12000, array_sum(array_slice($this->series($m, 'expense_0'), 0, 12)));
    }

    public function test_an_annual_expense_is_charged_twelve_months_worth_in_december(): void
    {
        $m = $this->run2([['tab_type' => 'fixed_recurring', 'amount' => 500, 'frequency' => 'annual']]);

        $this->assertMoney(0, $this->at($m, '2026-11', 'expense_0'));
        $this->assertMoney(6000, $this->at($m, '2026-12', 'expense_0'));
        $this->assertMoney(6000, $this->at($m, '2027-12', 'expense_0'));
    }

    public function test_an_expense_starts_on_its_start_date_and_stops_after_its_end_date(): void
    {
        $m = $this->run2([['tab_type' => 'fixed_recurring', 'amount' => 1000, 'frequency' => 'monthly', 'start_date' => '2026-03', 'end_date' => '2026-08']]);

        $this->assertMoney(0, $this->at($m, '2026-02', 'expense_0'));
        $this->assertMoney(1000, $this->at($m, '2026-03', 'expense_0'));
        $this->assertMoney(1000, $this->at($m, '2026-08', 'expense_0'));
        $this->assertMoney(0, $this->at($m, '2026-09', 'expense_0'));
        $this->assertMoney(6000, array_sum($this->series($m, 'expense_0')));
    }

    public function test_the_yearly_increase_applies_from_the_second_study_year(): void
    {
        $m = $this->run2([['tab_type' => 'fixed_recurring', 'amount' => 1000, 'frequency' => 'monthly', 'annual_increase_pct' => 10]]);

        $this->assertMoney(1000, $this->at($m, '2026-12', 'expense_0'));
        $this->assertMoney(1100, $this->at($m, '2027-01', 'expense_0'));
        $this->assertMoney(1100, $this->at($m, '2027-12', 'expense_0'));
    }

    public function test_a_one_time_expense_is_spread_over_its_amortisation_months(): void
    {
        $m = $this->run2([['tab_type' => 'one_time', 'amount' => 12000, 'amortization_months' => 6, 'start_date' => '2026-02']]);

        $this->assertMoney(0, $this->at($m, '2026-01', 'expense_0'));
        foreach (['2026-02', '2026-03', '2026-04', '2026-05', '2026-06', '2026-07'] as $month) {
            $this->assertMoney(2000, $this->at($m, $month, 'expense_0'), $month);
        }
        $this->assertMoney(0, $this->at($m, '2026-08', 'expense_0'));
    }

    public function test_a_one_time_expense_is_paid_in_cash_up_front_and_carried_as_a_prepayment(): void
    {
        $m = $this->run2([['tab_type' => 'one_time', 'amount' => 12000, 'amortization_months' => 6, 'start_date' => '2026-02']]);

        $this->assertMoney(-12000, $this->at($m, '2026-02', 'cf_expense_0'));                  // all the cash leaves in February
        $this->assertMoney(0, $this->at($m, '2026-03', 'cf_expense_0'));
        $this->assertMoney(10000, $this->at($m, '2026-02', 'bs_exp_debtor_0'));                // 12,000 paid − 2,000 charged so far
        $this->assertMoney(8000, $this->at($m, '2026-03', 'bs_exp_debtor_0'));
        $this->assertMoney(0, $this->at($m, '2026-07', 'bs_exp_debtor_0'));
        $this->assertBalanced($m);
    }

    public function test_a_percentage_expense_is_a_share_of_the_months_revenue(): void
    {
        $m = $this->run2([['tab_type' => 'percentage', 'rate' => 10, 'pct_basis' => 'pct_revenue']], 1, 10000);

        foreach ($this->series($m, 'expense_0') as $month => $amount) {
            $this->assertMoney(1000, $amount, $month);                                         // 10 % of 10,000
        }
    }

    // Phase 6 (as Vero): the base is the interest revenue of the streams only. Leasing earns 10,000 of interest and
    // 2,000 of admin fees, the opening portfolio 5,000 of interest: 10 % of 10,000 = 1,000 a month, with the leasing
    // stream selected or none (= all the study's streams). It used to be 1,200 with the stream selected (the admin fee
    // was in the base) and 1,700 with none (the total revenue).
    public function test_a_percentage_of_revenue_is_on_the_streams_interest_only(): void
    {
        $rows = [];
        for ($i = 0; $i < 12; $i++) {
            $rows[] = ['month' => sprintf('2026-%02d-01', $i + 1), 'interest_income' => 10000, 'admin_fee_income' => 2000];
        }
        $m = $this->scenario([
            'tax'      => 0,
            'streams'  => ['leasing'],
            'results'  => ['leasing_projection_results' => $rows],
            'opening'  => [
                'cash' => 1000000,
                'portfolio' => ['performing' => ['amount' => 60000, 'principal_schedule' => [], 'interest_schedule' => array_map(
                    fn ($i) => ['month' => sprintf('2026-%02d', $i + 1), 'amount' => 5000], range(0, 11))]],
                'equity' => ['paid_up_capital' => 1060000],
            ],
            'expenses' => [
                ['tab_type' => 'percentage', 'rate' => 10, 'pct_basis' => 'pct_revenue', 'applied_streams' => ['leasing']],
                ['tab_type' => 'percentage', 'rate' => 10, 'pct_basis' => 'pct_revenue', 'applied_streams' => []],
            ],
        ]);

        $this->assertMoney(17000, $this->at($m, '2026-03', 'total_revenue'));
        $this->assertMoney(1000, $this->at($m, '2026-03', 'expense_0'));
        $this->assertMoney(1000, $this->at($m, '2026-03', 'expense_1'));
        $this->assertBalanced($m);
    }

    public function test_the_total_expenses_line_is_the_sum_of_all_expense_lines(): void
    {
        $m = $this->run2([
            ['tab_type' => 'fixed_recurring', 'amount' => 1000, 'frequency' => 'quarterly'],
            ['tab_type' => 'fixed_recurring', 'amount' => 500, 'frequency' => 'annual'],
            ['tab_type' => 'fixed_recurring', 'amount' => 1000, 'frequency' => 'monthly', 'annual_increase_pct' => 10, 'start_date' => '2026-03'],
            ['tab_type' => 'one_time', 'amount' => 12000, 'amortization_months' => 6, 'start_date' => '2026-02'],
            ['tab_type' => 'percentage', 'rate' => 10, 'pct_basis' => 'pct_revenue'],
        ], 2, 10000);

        foreach (array_keys($this->series($m, 'total_expenses')) as $month) {
            $sum = 0.0;
            foreach (range(0, 4) as $n) {
                $sum += $this->at($m, $month, "expense_{$n}");
            }
            $this->assertMoney($sum, $this->at($m, $month, 'total_expenses'), $month);
        }
        $this->assertMoney(7000, $this->at($m, '2026-03', 'total_expenses'));                   // 3,000 + 1,000 + 2,000 + 1,000
        $this->assertBalanced($m);
    }

    public function test_expenses_reduce_profit_and_cash(): void
    {
        $m = $this->run2([['tab_type' => 'fixed_recurring', 'amount' => 10000, 'frequency' => 'monthly']], 1);

        $this->assertMoney(-10000, $this->at($m, '2026-01', 'ebitda'));
        $this->assertMoney(-10000, $this->at($m, '2026-01', 'net_profit'));
        $this->assertMoney(-10000, $this->at($m, '2026-01', 'cf_expenses_paid'));
        $this->assertMoney(880000, $this->at($m, '2026-12', 'bs_cash'));
    }
}
