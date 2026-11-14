<?php

namespace Tests\Feature\FinancialResults;

use Tests\Concerns\BuildsFinancialResults;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  FinVero NBFS — Expected credit loss (IFRS 9)
//  Location: tests/Feature/FinancialResults/EclTest.php
//
//  · ECL balance (balance sheet) = outstanding portfolio × ECL rate.
//  · ECL cost (income statement) = this month's balance − last month's.
//    Positive = charge, negative = release.
//  · The balance sheet reserve = the opening reserve + all charges/releases so far.
//  Opening portfolio used: 1,000,000 · ECL 2 % · opening reserve 20,000 ·
//  100,000 of principal collected in each of the first 10 months.
// ══════════════════════════════════════════════════════════════════
class EclTest extends TestCase
{
    use BuildsFinancialResults;

    private function openingPortfolio(array $override = []): array
    {
        $schedule = [];
        for ($mo = 1; $mo <= 10; $mo++) {
            $schedule[] = ['month' => sprintf('2026-%02d', $mo), 'amount' => 100000];
        }

        return [
            'cash'   => 500000,
            'equity' => ['paid_up_capital' => 1480000],                    // 500,000 cash + 1,000,000 loans − 20,000 reserve
            'portfolio' => ['performing' => array_merge([
                'amount' => 1000000, 'ecl_rate' => 2, 'ecl_amount' => 20000, 'principal_schedule' => $schedule, 'interest_schedule' => [],
            ], $override)],
        ];
    }

    public function test_the_ecl_cost_is_the_change_of_the_balance_month_by_month(): void
    {
        $m = $this->scenario(['opening' => $this->openingPortfolio()]);

        // remaining 900,000 × 2 % = 18,000 against 20,000 last month → release of 2,000
        $this->assertMoney(-2000, $this->at($m, '2026-01', 'ecl_provision'));
        $this->assertMoney(-2000, $this->at($m, '2026-02', 'ecl_provision'));
        $this->assertMoney(-2000, $this->at($m, '2026-10', 'ecl_provision'));
        $this->assertMoney(0, $this->at($m, '2026-11', 'ecl_provision'));
    }

    public function test_the_reserve_on_the_balance_sheet_is_the_remaining_portfolio_times_the_rate(): void
    {
        $m = $this->scenario(['opening' => $this->openingPortfolio()]);

        $this->assertMoney(18000, $this->at($m, '2026-01', 'bs_ecl_reserve'));
        $this->assertMoney(16000, $this->at($m, '2026-02', 'bs_ecl_reserve'));
        $this->assertMoney(2000, $this->at($m, '2026-09', 'bs_ecl_reserve'));
        $this->assertMoney(0, $this->at($m, '2026-10', 'bs_ecl_reserve'));
        $this->assertMoney(0, $this->at($m, '2026-12', 'bs_ecl_reserve'));
    }

    public function test_the_opening_portfolio_shrinks_as_principal_is_collected(): void
    {
        $m = $this->scenario(['opening' => $this->openingPortfolio()]);

        $this->assertMoney(900000, $this->at($m, '2026-01', 'bs_ob_portfolio'));
        $this->assertMoney(500000, $this->at($m, '2026-05', 'bs_ob_portfolio'));
        $this->assertMoney(0, $this->at($m, '2026-10', 'bs_ob_portfolio'));
        $this->assertMoney(100000, $this->at($m, '2026-01', 'cf_ob_portfolio_principal_collected'));
    }

    public function test_a_release_adds_to_profit_a_charge_reduces_it(): void
    {
        $m = $this->scenario(['tax' => 0, 'opening' => $this->openingPortfolio()]);

        // 2,000 release in month 1; the rest of the cash earns nothing here
        $this->assertMoney(2000, $this->at($m, '2026-01', 'net_profit'));

        $charge = $this->scenario(['tax' => 0, 'opening' => $this->openingPortfolio(['ecl_rate' => 3, 'ecl_amount' => 20000])]);
        $this->assertMoney(27000 - 20000, $this->at($charge, '2026-01', 'ecl_provision'));          // 900,000 × 3 % = 27,000
        $this->assertMoney(-7000, $this->at($charge, '2026-01', 'net_profit'));
    }

    public function test_with_a_zero_rate_there_is_no_provision(): void
    {
        $m = $this->scenario(['opening' => $this->openingPortfolio(['ecl_rate' => 0, 'ecl_amount' => 0])]);

        foreach ($this->series($m, 'ecl_provision') as $month => $ecl) {
            $this->assertMoney(0, $ecl, $month);
        }
    }

    public function test_the_opening_ecl_figures_keep_the_balance_sheet_balanced(): void
    {
        $this->assertBalanced($this->scenario(['opening' => $this->openingPortfolio()]));
    }

    public function test_the_reserve_of_a_stream_is_the_running_total_of_its_monthly_charges(): void
    {
        $rows = [
            ['month' => '2026-01-01', 'new_disbursements' => 1000000, 'outstanding_portfolio' => 1000000, 'ecl_provision' => 20000],
            ['month' => '2026-02-01', 'outstanding_portfolio' => 1000000, 'ecl_provision' => 5000],
            ['month' => '2026-03-01', 'outstanding_portfolio' => 900000, 'principal_collected' => 100000, 'ecl_provision' => -2000],
        ];
        $m = $this->scenario([
            'streams' => ['leasing'],
            'results' => ['leasing_projection_results' => $rows],
            'opening' => ['cash' => 2000000, 'equity' => ['paid_up_capital' => 2000000]],
        ]);

        $this->assertMoney(20000, $this->at($m, '2026-01', 'bs_ecl_reserve'));
        $this->assertMoney(25000, $this->at($m, '2026-02', 'bs_ecl_reserve'));
        $this->assertMoney(23000, $this->at($m, '2026-03', 'bs_ecl_reserve'));
        $this->assertMoney(23000, $this->at($m, '2026-12', 'bs_ecl_reserve'));
        $this->assertMoney(-20000, $this->at($m, '2026-01', 'net_profit'));                    // the charge hits profit; no tax on a loss
    }

    public function test_the_opening_reserve_and_a_streams_reserve_add_up_on_the_balance_sheet(): void
    {
        $m = $this->scenario([
            'streams' => ['leasing'],
            'results' => ['leasing_projection_results' => [
                ['month' => '2026-01-01', 'new_disbursements' => 500000, 'outstanding_portfolio' => 500000, 'ecl_provision' => 10000],
            ]],
            'opening' => $this->openingPortfolio(),
        ]);

        $this->assertMoney(18000 + 10000, $this->at($m, '2026-01', 'bs_ecl_reserve'));
        $this->assertMoney(8000, $this->at($m, '2026-01', 'ecl_provision'));                 // 10,000 charge − 2,000 release
    }
}
