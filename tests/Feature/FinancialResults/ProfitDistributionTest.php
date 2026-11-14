<?php

namespace Tests\Feature\FinancialResults;

use Tests\Concerns\BuildsFinancialResults;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  FinVero NBFS — Profit distribution
//  Location: tests/Feature/FinancialResults/ProfitDistributionTest.php
//
//  Study used: 3 years, no tax, net profit 60,000 a month = 720,000 a year.
//
//  Legal reserve        = legal_reserve_pct × net profit, booked in DECEMBER, limited by
//                         the cap (max_legal_reserve_pct × opening paid-up capital).
//  Employee share       = rate × net profit
//  Shareholders 1st div = rate × net profit
//  Board share          = rate × (net profit − legal reserve − employee share − 1st dividend)
//  Shareholders dividend= rate × the same reduced base — in CASH or in SHARES
//  All of them are recognised in JANUARY of the next year; cash ones are paid in APRIL;
//  shares dividend increases paid-up capital in January.
//  Nothing is distributed from a loss year; apart from the legal reserve, nothing is
//  distributed while retained earnings brought forward + this year's profit is not positive.
// ══════════════════════════════════════════════════════════════════
class ProfitDistributionTest extends TestCase
{
    use BuildsFinancialResults;

    private function distribution(array $override = []): array
    {
        return array_merge([
            'max_legal_reserve_pct'       => 50,
            'employee_profit_share_rate'  => 10,
            'shareholders_first_div_rate' => 5,
            'board_profit_share_rate'     => 3,
            'shareholders_div_rate'       => 20,
            'shareholders_div_type'       => 'cash',
        ], $override);
    }

    /** @param list<float|int>|float|int $interest per month, or one amount for all months */
    private function run3(array $distribution, array|float|int $interest = 100000, array $override = []): array
    {
        $rows = [];
        for ($i = 0; $i < 36; $i++) {
            $rows[] = ['month' => sprintf('%04d-%02d-01', 2026 + intdiv($i, 12), ($i % 12) + 1), 'interest_income' => is_array($interest) ? $interest[$i] : $interest];
        }

        return $this->scenario(array_merge([
            'years'    => 3,
            'tax'      => 0,
            'streams'  => ['leasing'],
            'results'  => ['leasing_projection_results' => $rows],
            'opening'  => ['cash' => 1000000, 'equity' => ['paid_up_capital' => 1000000]],
            'expenses' => [['tab_type' => 'fixed_recurring', 'amount' => 40000, 'frequency' => 'monthly']],
            'ga'       => ['legal_reserve_pct' => 5, 'profit_distribution' => $distribution],
        ], $override));
    }

    public function test_legal_reserve_is_booked_in_december_at_the_legal_reserve_percent_of_the_years_profit(): void
    {
        $m = $this->run3($this->distribution());

        $this->assertMoney(0, $this->at($m, '2026-11', 'legal_reserve_transfer'));
        $this->assertMoney(36000, $this->at($m, '2026-12', 'legal_reserve_transfer'));         // 5 % × 720,000
        $this->assertMoney(36000, $this->at($m, '2027-12', 'legal_reserve_transfer'));
        $this->assertMoney(36000, $this->at($m, '2026-12', 'bs_legal_reserve'));
        $this->assertMoney(72000, $this->at($m, '2027-12', 'bs_legal_reserve'));
        $this->assertMoney(108000, $this->at($m, '2028-12', 'bs_legal_reserve'));
    }

    public function test_the_legal_reserve_percent_is_the_one_in_the_assumptions(): void
    {
        $m = $this->run3($this->distribution(), 100000, ['ga' => ['legal_reserve_pct' => 10, 'profit_distribution' => $this->distribution()]]);

        $this->assertMoney(72000, $this->at($m, '2026-12', 'legal_reserve_transfer'));
    }

    public function test_the_legal_reserve_stops_at_the_cap(): void
    {
        $m = $this->run3($this->distribution(['max_legal_reserve_pct' => 5]));                // cap = 5 % × 1,000,000 = 50,000

        $this->assertMoney(36000, $this->at($m, '2026-12', 'legal_reserve_transfer'));
        $this->assertMoney(14000, $this->at($m, '2027-12', 'legal_reserve_transfer'));         // only the room left
        $this->assertMoney(0, $this->at($m, '2028-12', 'legal_reserve_transfer'));             // cap reached
        $this->assertMoney(50000, $this->at($m, '2028-12', 'bs_legal_reserve'));
    }

    public function test_an_opening_legal_reserve_counts_towards_the_cap(): void
    {
        $m = $this->run3($this->distribution(['max_legal_reserve_pct' => 5]), 100000, [
            'opening' => ['cash' => 1000000, 'equity' => ['paid_up_capital' => 960000, 'legal_reserve' => 40000]],
        ]);

        // the cap is 5 % of the OPENING PAID-UP CAPITAL (960,000) = 48,000; 40,000 is already there
        $this->assertMoney(8000, $this->at($m, '2026-12', 'legal_reserve_transfer'));
        $this->assertMoney(48000, $this->at($m, '2026-12', 'bs_legal_reserve'));
    }

    public function test_the_other_items_are_calculated_in_january_of_the_next_year(): void
    {
        $m = $this->run3($this->distribution());

        foreach (['employee_profit_share', 'shareholders_first_dividend', 'board_profit_share', 'shareholders_dividend_cash'] as $key) {
            $this->assertMoney(0, $this->at($m, '2026-12', $key), "{$key} in 2026-12");
            $this->assertMoney(0, $this->at($m, '2027-02', $key), "{$key} in 2027-02");
        }
        $this->assertMoney(72000, $this->at($m, '2027-01', 'employee_profit_share'));          // 10 % × 720,000
        $this->assertMoney(36000, $this->at($m, '2027-01', 'shareholders_first_dividend'));    // 5 %
        $this->assertMoney(72000, $this->at($m, '2028-01', 'employee_profit_share'));
    }

    public function test_board_share_and_shareholders_dividend_use_the_reduced_base(): void
    {
        $m = $this->run3($this->distribution());
        $base = 720000 - 36000 - 72000 - 36000;                                                // profit − legal reserve − employee share − 1st dividend

        $this->assertMoney(576000, $base);
        $this->assertMoney($base * 0.03, $this->at($m, '2027-01', 'board_profit_share'));      // 17,280
        $this->assertMoney($base * 0.20, $this->at($m, '2027-01', 'shareholders_dividend_cash'));   // 115,200
    }

    public function test_cash_items_are_scheduled_for_payment_in_april(): void
    {
        $m = $this->run3($this->distribution());

        $this->assertMoney(72000, $this->at($m, '2027-04', 'cf_employee_profit_share_paid'));
        $this->assertMoney(36000, $this->at($m, '2027-04', 'cf_shareholders_first_div_paid'));
        $this->assertMoney(17280, $this->at($m, '2027-04', 'cf_board_profit_share_paid'));
        $this->assertMoney(115200, $this->at($m, '2027-04', 'cf_shareholders_div_paid'));
        foreach (['2027-01', '2027-03', '2027-05'] as $month) {
            $this->assertMoney(0, $this->at($m, $month, 'cf_employee_profit_share_paid'), $month);
        }
    }

    public function test_the_payables_exist_from_january_until_they_are_paid_in_april(): void
    {
        $m = $this->run3($this->distribution());

        foreach (['2027-01', '2027-02', '2027-03'] as $month) {
            $this->assertMoney(72000, $this->at($m, $month, 'bs_employee_profit_share_payable'), $month);
            $this->assertMoney(36000, $this->at($m, $month, 'bs_shareholders_first_div_payable'), $month);
            $this->assertMoney(17280, $this->at($m, $month, 'bs_board_profit_share_payable'), $month);
            $this->assertMoney(115200, $this->at($m, $month, 'bs_shareholders_div_payable'), $month);
        }
        foreach (['2026-12', '2027-04', '2027-12'] as $month) {
            $this->assertMoney(0, $this->at($m, $month, 'bs_employee_profit_share_payable'), $month);
            $this->assertMoney(0, $this->at($m, $month, 'bs_shareholders_div_payable'), $month);
        }
    }

    public function test_a_shares_dividend_increases_paid_up_capital_in_january_and_is_never_a_payable(): void
    {
        $m = $this->run3($this->distribution(['shareholders_div_type' => 'shares']));

        $this->assertMoney(0, $this->at($m, '2027-01', 'shareholders_dividend_cash'));
        $this->assertMoney(115200, $this->at($m, '2027-01', 'shareholders_dividend_shares'));
        $this->assertMoney(1000000, $this->at($m, '2026-12', 'bs_paid_up_capital'));
        $this->assertMoney(1115200, $this->at($m, '2027-01', 'bs_paid_up_capital'));
        $this->assertMoney(1230400, $this->at($m, '2028-01', 'bs_paid_up_capital'));
        $this->assertMoney(0, $this->at($m, '2027-02', 'bs_shareholders_div_payable'));
        $this->assertMoney(0, $this->at($m, '2027-04', 'cf_shareholders_div_paid'));
    }

    public function test_nothing_is_distributed_from_a_loss_year(): void
    {
        // year 1 loses 10,000 a month; years 2 and 3 earn 60,000 a month
        $interest = array_merge(array_fill(0, 12, 30000), array_fill(0, 24, 100000));
        $m = $this->run3($this->distribution(), $interest);

        $this->assertMoney(0, $this->at($m, '2026-12', 'legal_reserve_transfer'));
        foreach (['employee_profit_share', 'shareholders_first_dividend', 'board_profit_share', 'shareholders_dividend_cash'] as $key) {
            $this->assertMoney(0, $this->at($m, '2027-01', $key), "{$key} after the loss year");
        }
        $this->assertMoney(36000, $this->at($m, '2027-12', 'legal_reserve_transfer'));          // year 2 is profitable
        $this->assertMoney(72000, $this->at($m, '2028-01', 'employee_profit_share'));
    }

    public function test_only_the_legal_reserve_is_taken_while_retained_earnings_are_deeply_negative(): void
    {
        $m = $this->run3($this->distribution(), 100000, [
            'opening' => ['cash' => 1000000, 'equity' => ['paid_up_capital' => 3000000, 'retained_earnings' => -2000000]],
        ]);

        $this->assertMoney(36000, $this->at($m, '2026-12', 'legal_reserve_transfer'));
        foreach (['employee_profit_share', 'shareholders_first_dividend', 'board_profit_share', 'shareholders_dividend_cash'] as $key) {
            $this->assertMoney(0, $this->at($m, '2027-01', $key), $key);
        }
    }

    public function test_items_with_a_zero_rate_are_not_distributed(): void
    {
        $m = $this->run3($this->distribution(['employee_profit_share_rate' => 0, 'board_profit_share_rate' => 0, 'shareholders_div_rate' => 0]));

        $this->assertMoney(0, $this->at($m, '2027-01', 'employee_profit_share'));
        $this->assertMoney(0, $this->at($m, '2027-01', 'board_profit_share'));
        $this->assertMoney(0, $this->at($m, '2027-01', 'shareholders_dividend_cash'));
        $this->assertMoney(36000, $this->at($m, '2027-01', 'shareholders_first_dividend'));
    }

    public function test_the_last_years_distribution_falls_after_the_study_and_is_not_shown(): void
    {
        $m = $this->run3($this->distribution());

        $this->assertMoney(36000, $this->at($m, '2028-12', 'legal_reserve_transfer'));         // booked in December
        $this->assertCount(36, $this->series($m, 'net_profit'));                              // nothing beyond December 2028
    }

    public function test_the_balance_sheet_balances_in_january_when_the_items_are_recognised(): void
    {
        $m = $this->run3($this->distribution());

        foreach (['2026-12', '2027-01', '2027-02', '2027-03'] as $month) {
            $this->assertEqualsWithDelta(0.0, $this->at($m, $month, 'bs_check'), 0.05, "balance sheet check in {$month}");
        }
    }
}
