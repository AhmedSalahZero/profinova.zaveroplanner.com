<?php

namespace Tests\Feature\FinancialResults;

use Tests\Concerns\BuildsFinancialResults;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  FinVero NBFS — The balance sheet must balance
//  Location: tests/Feature/FinancialResults/BalanceSheetBalancesTest.php
//
//  bs_check = Total Assets − Total Liabilities & Equity. It must be 0 in
//  EVERY month. Each test builds a small study, runs the real engine and
//  checks all months.
// ══════════════════════════════════════════════════════════════════
class BalanceSheetBalancesTest extends TestCase
{
    use BuildsFinancialResults;

    private function rent(int $amount = 10000): array
    {
        return [['tab_type' => 'fixed_recurring', 'amount' => $amount, 'frequency' => 'monthly']];
    }

    private function interestRows(int $years, float $monthly, array $extra = []): array
    {
        $rows = [];
        for ($y = 2026; $y < 2026 + $years; $y++) {
            for ($mo = 1; $mo <= 12; $mo++) {
                $rows[] = array_merge(['month' => sprintf('%04d-%02d-01', $y, $mo), 'interest_income' => $monthly], $extra);
            }
        }

        return $rows;
    }

    public function test_a_company_with_only_an_opening_balance_and_a_monthly_expense_balances(): void
    {
        $m = $this->scenario([
            'opening'  => ['cash' => 1000000, 'equity' => ['paid_up_capital' => 1000000]],
            'expenses' => $this->rent(),
        ]);

        $this->assertBalanced($m);
        $this->assertMoney(990000, $this->at($m, '2026-01', 'bs_cash'));
        $this->assertMoney(880000, $this->at($m, '2026-12', 'bs_cash'));
        $this->assertMoney(880000, $this->at($m, '2026-12', 'bs_total_assets'));
    }

    public function test_the_cash_on_the_balance_sheet_is_the_cash_of_the_cash_flow(): void
    {
        $m = $this->scenario([
            'opening'  => ['cash' => 1000000, 'equity' => ['paid_up_capital' => 1000000]],
            'expenses' => $this->rent(),
        ]);

        foreach ($this->series($m, 'bs_cash') as $month => $cash) {
            $this->assertMoney($this->at($m, $month, 'cf_cumulative_cash'), $cash, $month);
        }
    }

    public function test_a_leasing_portfolio_with_credit_loss_provisions_balances(): void
    {
        $rows   = [];
        $rows[] = ['month' => '2026-01-01', 'new_disbursements' => 1000000, 'outstanding_portfolio' => 1000000, 'ecl_provision' => 20000];
        $rows[] = ['month' => '2026-02-01', 'interest_income' => 10000, 'outstanding_portfolio' => 1000000, 'ecl_provision' => 5000];
        $rows[] = ['month' => '2026-03-01', 'interest_income' => 10000, 'outstanding_portfolio' => 900000, 'principal_collected' => 100000, 'ecl_provision' => -2000];
        for ($mo = 4; $mo <= 12; $mo++) {
            $rows[] = ['month' => sprintf('2026-%02d-01', $mo), 'outstanding_portfolio' => 900000];
        }

        $m = $this->scenario([
            'streams' => ['leasing'],
            'results' => ['leasing_projection_results' => $rows],
            'opening' => ['cash' => 2000000, 'equity' => ['paid_up_capital' => 2000000]],
        ]);

        $this->assertBalanced($m);
        $this->assertMoney(900000, $this->at($m, '2026-12', 'bs_portfolio'));
        $this->assertMoney(23000, $this->at($m, '2026-12', 'bs_ecl_reserve'));
    }

    public function test_profitable_year_with_tax_still_accruing_balances(): void
    {
        $m = $this->scenario([
            'tax'      => 22.5,
            'streams'  => ['leasing'],
            'results'  => ['leasing_projection_results' => $this->interestRows(1, 50000)],
            'opening'  => ['cash' => 1000000, 'equity' => ['paid_up_capital' => 1000000]],
            'expenses' => $this->rent(20000),
        ]);

        $this->assertBalanced($m);
        $this->assertMoney(81000, $this->at($m, '2026-12', 'bs_tax_payable'));
    }

    public function test_new_fixed_assets_with_depreciation_balance(): void
    {
        $m = $this->scenario([
            'tax'    => 0,
            'opening' => [
                'cash'         => 1000000,
                'equity'       => ['paid_up_capital' => 1090000],
                'fixed_assets' => [['gross_amount' => 120000, 'accum_dep' => 30000, 'monthly_dep' => 1500, 'dep_months_remaining' => 6]],
            ],
            'assets' => [['total' => 120000, 'depreciation_duration' => 5, 'start_date' => '2026-03']],
        ]);

        $this->assertBalanced($m);
    }

    public function test_three_profitable_years_balance_when_there_is_no_tax_and_no_distribution(): void
    {
        $m = $this->scenario([
            'years'    => 3,
            'tax'      => 0,
            'streams'  => ['leasing'],
            'results'  => ['leasing_projection_results' => $this->interestRows(3, 100000)],
            'opening'  => ['cash' => 1000000, 'equity' => ['paid_up_capital' => 1000000]],
            'expenses' => $this->rent(40000),
        ]);

        $this->assertBalanced($m);
        $this->assertMoney(36000, $this->at($m, '2026-12', 'bs_legal_reserve'));      // 5 % of 720,000
        $this->assertMoney(108000, $this->at($m, '2028-12', 'bs_legal_reserve'));
    }

    // ── Tax and profit distributions are PAID in April of the next year ───────

    public function test_the_balance_sheet_still_balances_after_the_first_tax_payment_in_april(): void
    {
        $m = $this->scenario([
            'years'    => 2,
            'tax'      => 22.5,
            'streams'  => ['leasing'],
            'results'  => ['leasing_projection_results' => $this->interestRows(2, 50000)],
            'opening'  => ['cash' => 1000000, 'equity' => ['paid_up_capital' => 1000000]],
            'expenses' => $this->rent(20000),
        ]);

        $this->assertBalanced($m);
    }

    public function test_the_balance_sheet_still_balances_after_profit_distributions_are_paid_in_april(): void
    {
        $m = $this->scenario([
            'years'    => 3,
            'tax'      => 0,
            'streams'  => ['leasing'],
            'results'  => ['leasing_projection_results' => $this->interestRows(3, 100000)],
            'opening'  => ['cash' => 1000000, 'equity' => ['paid_up_capital' => 1000000]],
            'expenses' => $this->rent(40000),
            // as the General Assumptions page saves them (fix K)
            'ga'       => [
                'reserve' => ['legal_reserve_rate' => 5, 'max_legal_reserve' => 50],
                'profit_employee_share' => [10], 'profit_first_dividend' => [5], 'profit_bod_share' => [3],
                'profit_dividend_payout' => [20], 'profit_dividend_type' => ['cash'],
            ],
        ]);

        $this->assertBalanced($m);
    }
}
