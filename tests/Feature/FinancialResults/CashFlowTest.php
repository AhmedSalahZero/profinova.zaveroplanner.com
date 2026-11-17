<?php

namespace Tests\Feature\FinancialResults;

use Carbon\Carbon;
use Tests\Concerns\BuildsFinancialResults;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  FinVero NBFS — Cash flow: surplus cash interest and minimum cash
//  Location: tests/Feature/FinancialResults/CashFlowTest.php
//
//  · Surplus cash earns interest on the month's average balance: (opening + cash before interest) ÷ 2 × credit
//    rate ÷ 12 (phase 5, as Vero; it used to be the opening cash × actual days ÷ 360).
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

    // Rule changed (phase 5): the month's average balance × rate ÷ 12. No flow: January (1,000,000 + 1,000,000) ÷ 2
    // × 12 % ÷ 12 = 10,000; February starts with 1,010,000 → 10,100. (It was 1,000,000 × 12 % × 31 ÷ 360 = 10,333.33.)
    public function test_surplus_cash_earns_interest_on_the_average_cash_of_the_month(): void
    {
        $m = $this->scenario([
            'opening' => ['cash' => 1000000, 'equity' => ['paid_up_capital' => 1000000]],
            'ga'      => ['credit_interest' => array_fill(0, 12, 12)],                            // 12 % a year
        ]);

        $this->assertMoney(10000.00, $this->at($m, '2026-01', 'surplus_cash_interest_income'));
        $this->assertMoney(10100.00, $this->at($m, '2026-02', 'surplus_cash_interest_income'));
    }

    // 10,000 paid out in January: the month starts with 1,000,000 and has 990,000 before the interest, so the average
    // is 995,000 → 9,950. February: 999,950 → 989,950, average 994,950 → 9,949.50.
    public function test_the_cash_paid_out_in_the_month_lowers_its_average_balance(): void
    {
        $m = $this->scenario([
            'opening'  => ['cash' => 1000000, 'equity' => ['paid_up_capital' => 1000000]],
            'expenses' => [['tab_type' => 'fixed_recurring', 'amount' => 10000, 'frequency' => 'monthly']],
            'ga'       => ['credit_interest' => array_fill(0, 12, 12)],
        ]);

        $this->assertMoney(9950.00, $this->at($m, '2026-01', 'surplus_cash_interest_income'));
        $this->assertMoney(999950.00, $this->at($m, '2026-01', 'cf_cumulative_cash'));
        $this->assertMoney(9949.50, $this->at($m, '2026-02', 'surplus_cash_interest_income'));
    }

    // an average below zero earns nothing: opening 100,000, 300,000 paid → −200,000 before interest, average −50,000
    public function test_a_negative_average_earns_no_interest(): void
    {
        $m = $this->scenario([
            'opening'  => ['cash' => 100000, 'equity' => ['paid_up_capital' => 100000]],
            'expenses' => [['tab_type' => 'fixed_recurring', 'amount' => 300000, 'frequency' => 'monthly']],
            'ga'       => ['credit_interest' => array_fill(0, 12, 12)],
        ]);

        $this->assertMoney(0.0, $this->at($m, '2026-01', 'surplus_cash_interest_income'));
        $this->assertBalanced($m);
    }

    public function test_surplus_interest_is_profit_and_cash(): void
    {
        $m = $this->scenario([
            'tax'     => 0,
            'opening' => ['cash' => 1000000, 'equity' => ['paid_up_capital' => 1000000]],
            'ga'      => ['credit_interest' => array_fill(0, 12, 12)],
        ]);

        // 1,000,000 × 12 % ÷ 12 (phase 5 average balance; it was 10,333.33 with 31 days ÷ 360)
        $this->assertMoney(10000.00, $this->at($m, '2026-01', 'ebt'));
        $this->assertMoney(10000.00, $this->at($m, '2026-01', 'cf_surplus_cash_interest'));
        $this->assertMoney(1010000.00, $this->at($m, '2026-01', 'bs_cash'));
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

    // Phase 6 (as Vero): before the operation starts (April) there is no minimum cash to hold. Opening 100,000, costs
    // 10,000 a month: January 90,000 and February 80,000 with no overdraft (February used to draw 10,000 to hold
    // 90,000); March pays 300,000 → −230,000, the overdraft only brings it back to 0 (it used to draw 280,000 to hold
    // 60,000). From April the minimum is held again.
    public function test_no_minimum_cash_is_held_before_the_operation_starts(): void
    {
        $m = $this->scenario([
            'operation_start' => '2026-04',
            'streams'  => ['leasing'],
            'results'  => ['leasing_projection_results' => $this->disbursements([0, 0, 300000, 0, 0, 200000, 0, 0, 0, 0, 0, 0])],
            'opening'  => ['cash' => 100000, 'equity' => ['paid_up_capital' => 100000]],
            'expenses' => [['tab_type' => 'fixed_recurring', 'amount' => 10000, 'frequency' => 'monthly']],
            'ga'       => $this->cashPolicy(),
        ]);

        foreach (['2026-01', '2026-02', '2026-03'] as $month) {
            $this->assertMoney(0, $this->at($m, $month, 'cf_min_cash_balance'), $month);
        }
        $this->assertMoney(80000, $this->at($m, '2026-02', 'cf_cumulative_cash'));
        $this->assertMoney(0, $this->at($m, '2026-02', 'cf_extra_oda_withdrawal'));
        $this->assertMoney(230000, $this->at($m, '2026-03', 'cf_extra_oda_withdrawal'));
        $this->assertMoney(0, $this->at($m, '2026-03', 'cf_cumulative_cash'));
        $this->assertMoney(80000, $this->at($m, '2026-05', 'cf_min_cash_balance'));                // 50,000 + 20,000 + 10,000
        $this->assertGreaterThanOrEqual(80000 - 0.01, $this->at($m, '2026-05', 'cf_cumulative_cash'));
        $this->assertBalanced($m);
    }

    // Rule changed (fix A, compared with Vero): the share of a disbursement the bank does not fund is paid from the
    // company's cash and a shortfall is drawn on the overdraft. It used to be booked as new shareholder capital.
    // Opening cash 100,000, costs 10,000 a month, minimum cash 50,000 + 10 % of next month's disbursements + next
    // month's costs: February needs 90,000 (80,000 left → 10,000 overdraft); March pays 300,000 and needs 60,000
    // (−220,000 → 280,000 overdraft).
    // Overdraft interest (phase 5): (22 % + 2.75 %) ÷ 12 × the month's average balance. The February drawdown comes at
    // the month end, so February has none (it was 10,000 × 24.75 % × 28 ÷ 360 = 192.50); March: (10,000 + 10,000) ÷ 2
    // × 24.75 % ÷ 12 = 206.25 (its own 280,000 at the month end earns from April).
    public function test_disbursements_without_bank_funding_are_paid_from_cash_and_a_shortfall_from_the_overdraft(): void
    {
        $m = $this->policyScenario();

        $this->assertMoney(-300000, $this->at($m, '2026-03', 'cf_total_disbursements'));
        $this->assertMoney(0, $this->at($m, '2026-03', 'cf_total_portfolio_equity_injection'));
        $this->assertMoney(10000, $this->at($m, '2026-02', 'cf_extra_oda_withdrawal'));
        $this->assertMoney(280000, $this->at($m, '2026-03', 'cf_extra_oda_withdrawal'));
        $this->assertMoney(0.0, $this->at($m, '2026-02', 'oda_funding_cost'));
        $this->assertMoney(206.25, $this->at($m, '2026-03', 'oda_funding_cost'));
        $this->assertMoney(10000 + 206.25 + 280000, $this->at($m, '2026-03', 'bs_oda'));
        $this->assertMoney(60000, $this->at($m, '2026-03', 'cf_cumulative_cash'));
        foreach (['2026-03', '2026-06', '2026-12'] as $month) {
            $this->assertMoney(0, $this->at($m, $month, 'bs_extra_equity_injections'), $month);
        }
        $this->assertBalanced($m);
    }
}
