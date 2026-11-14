<?php

namespace Tests\Feature\FinancialResults;

use Carbon\Carbon;
use Tests\Concerns\BuildsFinancialResults;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  FinVero NBFS — Cash flow: surplus cash interest and minimum cash
//  Location: tests/Feature/FinancialResults/CashFlowTest.php
//
//  · Surplus cash earns interest: opening cash of the month × credit rate × actual days ÷ 360.
//  · Minimum cash balance = fixed amount
//        + % of the disbursements of the next N months
//        + % of the costs (manpower + expenses + bank funding) of the next N months.
//  · Disbursements are paid by the shareholders when no bank funding is set.
// ══════════════════════════════════════════════════════════════════
class CashFlowTest extends TestCase
{
    use BuildsFinancialResults;

    private function disbursements(array $monthly): array
    {
        $rows = [];
        $outstanding = 0;
        foreach ($monthly as $i => $amount) {
            $outstanding += $amount;
            $rows[] = ['month' => sprintf('2026-%02d-01', $i + 1), 'new_disbursements' => $amount, 'outstanding_portfolio' => $outstanding];
        }

        return $rows;
    }

    private function cashPolicy(array $ga = []): array
    {
        return array_merge([
            'cash_fixed'        => array_fill(0, 12, 50000),
            'cash_disbursement' => array_fill(0, 12, 10),
            'cash_costs'        => array_fill(0, 12, 100),
        ], $ga);
    }

    private function policyScenario(array $ga = []): array
    {
        return $this->scenario([
            'streams'  => ['leasing'],
            'results'  => ['leasing_projection_results' => $this->disbursements([0, 0, 300000, 0, 0, 200000, 0, 0, 0, 0, 0, 0])],
            'opening'  => ['cash' => 100000, 'equity' => ['paid_up_capital' => 100000]],
            'expenses' => [['tab_type' => 'fixed_recurring', 'amount' => 10000, 'frequency' => 'monthly']],
            'ga'       => $this->cashPolicy($ga),
        ]);
    }

    public function test_cash_falls_by_the_cash_paid_out_each_month(): void
    {
        $m = $this->scenario([
            'opening'  => ['cash' => 1000000, 'equity' => ['paid_up_capital' => 1000000]],
            'expenses' => [['tab_type' => 'fixed_recurring', 'amount' => 10000, 'frequency' => 'monthly']],
        ]);

        $this->assertMoney(1000000, $this->at($m, '2026-01', 'cf_cash_beginning_balance'));
        $this->assertMoney(-10000, $this->at($m, '2026-01', 'cf_net_change'));
        $this->assertMoney(990000, $this->at($m, '2026-01', 'cf_cumulative_cash'));
        $this->assertMoney(990000, $this->at($m, '2026-02', 'cf_cash_beginning_balance'));
        $this->assertMoney(880000, $this->at($m, '2026-12', 'cf_cumulative_cash'));
    }

    public function test_surplus_cash_earns_interest_on_the_opening_cash_with_actual_days(): void
    {
        $m = $this->scenario([
            'opening' => ['cash' => 1000000, 'equity' => ['paid_up_capital' => 1000000]],
            'ga'      => ['credit_interest' => array_fill(0, 12, 12)],                            // 12 % a year
        ]);

        $january = round(1000000 * 0.12 * 31 / 360, 2);                                          // 10,333.33
        $this->assertMoney($january, $this->at($m, '2026-01', 'surplus_cash_interest_income'));
        $february = round((1000000 + $january) * 0.12 * 28 / 360, 2);                            // 9,429.78
        $this->assertMoney($february, $this->at($m, '2026-02', 'surplus_cash_interest_income'));
    }

    public function test_surplus_interest_is_profit_and_cash(): void
    {
        $m = $this->scenario([
            'tax'     => 0,
            'opening' => ['cash' => 1000000, 'equity' => ['paid_up_capital' => 1000000]],
            'ga'      => ['credit_interest' => array_fill(0, 12, 12)],
        ]);

        $this->assertMoney(10333.33, $this->at($m, '2026-01', 'ebt'));
        $this->assertMoney(10333.33, $this->at($m, '2026-01', 'cf_surplus_cash_interest'));
        $this->assertMoney(1010333.33, $this->at($m, '2026-01', 'bs_cash'));
        $this->assertBalanced($m);
    }

    public function test_no_credit_rate_means_no_surplus_interest(): void
    {
        $m = $this->scenario(['opening' => ['cash' => 1000000, 'equity' => ['paid_up_capital' => 1000000]]]);

        $this->assertMoney(0, $this->at($m, '2026-01', 'surplus_cash_interest_income'));
    }

    public function test_the_minimum_cash_has_three_parts(): void
    {
        $m = $this->policyScenario();

        // month 1: fixed 50,000 + 10 % × next month's disbursements (0) + 100 % × next month's costs (10,000)
        $this->assertMoney(50000, $this->at($m, '2026-01', 'cf_min_cash_fixed'));
        $this->assertMoney(0, $this->at($m, '2026-01', 'cf_min_cash_from_disbursements'));
        $this->assertMoney(10000, $this->at($m, '2026-01', 'cf_min_cash_from_costs'));
        $this->assertMoney(60000, $this->at($m, '2026-01', 'cf_min_cash_balance'));
    }

    public function test_the_disbursement_part_looks_at_the_next_months_disbursements(): void
    {
        $m = $this->policyScenario();

        // month 2: next month (March) disburses 300,000 × 10 % = 30,000
        $this->assertMoney(30000, $this->at($m, '2026-02', 'cf_min_cash_from_disbursements'));
        $this->assertMoney(90000, $this->at($m, '2026-02', 'cf_min_cash_balance'));            // 50,000 + 30,000 + 10,000
        // month 5: next month (June) disburses 200,000 × 10 % = 20,000
        $this->assertMoney(20000, $this->at($m, '2026-05', 'cf_min_cash_from_disbursements'));
        $this->assertMoney(80000, $this->at($m, '2026-05', 'cf_min_cash_balance'));
        $this->assertMoney(60000, $this->at($m, '2026-06', 'cf_min_cash_balance'));
    }

    public function test_a_longer_look_ahead_counts_more_months(): void
    {
        $m = $this->policyScenario(['cash_disbursement_of' => 'next_2', 'cash_costs_of' => 'next_2']);

        // month 1 looks at February + March: disbursements 300,000 × 10 % = 30,000 · costs 2 × 10,000
        $this->assertMoney(30000, $this->at($m, '2026-01', 'cf_min_cash_from_disbursements'));
        $this->assertMoney(20000, $this->at($m, '2026-01', 'cf_min_cash_from_costs'));
        $this->assertMoney(100000, $this->at($m, '2026-01', 'cf_min_cash_balance'));
    }

    public function test_the_cost_part_uses_the_costs_percentage(): void
    {
        $m = $this->policyScenario(['cash_costs' => array_fill(0, 12, 50)]);

        $this->assertMoney(5000, $this->at($m, '2026-01', 'cf_min_cash_from_costs'));          // 50 % of 10,000
    }

    public function test_the_minimum_cash_is_the_sum_of_its_three_parts_in_every_month(): void
    {
        $m = $this->policyScenario();

        foreach (array_keys($this->series($m, 'cf_min_cash_balance')) as $month) {
            $sum = $this->at($m, $month, 'cf_min_cash_fixed') + $this->at($m, $month, 'cf_min_cash_from_disbursements') + $this->at($m, $month, 'cf_min_cash_from_costs');
            $this->assertMoney($sum, $this->at($m, $month, 'cf_min_cash_balance'), $month);
        }
    }

    public function test_cash_never_falls_below_the_minimum_cash(): void
    {
        $m = $this->policyScenario();

        foreach ($this->series($m, 'cf_cumulative_cash') as $month => $cash) {
            $this->assertGreaterThanOrEqual($this->at($m, $month, 'cf_min_cash_balance') - 0.01, $cash, $month);
        }
    }

    public function test_disbursements_without_bank_funding_are_paid_by_the_shareholders(): void
    {
        $m = $this->policyScenario();

        $this->assertMoney(-300000, $this->at($m, '2026-03', 'cf_total_disbursements'));
        $this->assertMoney(300000, $this->at($m, '2026-03', 'cf_total_portfolio_equity_injection'));
        $this->assertMoney(300000, $this->at($m, '2026-03', 'bs_extra_equity_injections'));
        $this->assertMoney(500000, $this->at($m, '2026-06', 'bs_extra_equity_injections'));
        $this->assertMoney(500000, $this->at($m, '2026-12', 'bs_extra_equity_injections'));
        $this->assertBalanced($m);
    }
}
