<?php

namespace Tests\Feature\FinancialResults;

use Tests\Concerns\BuildsFinancialResults;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  FinVero NBFS — April payments of tax and profit distributions
//  Location: tests/Feature/FinancialResults/SettlementPaymentsTest.php
//
//  The tax of year Y and the profit distributions of year Y are paid in APRIL of
//  year Y+1. The cash must really leave in that month (Cash Flow), the payables
//  must fall on the balance sheet in the same month, and the cash that left must
//  stop earning interest from then on — so the balance sheet balances every month.
//  (These tests protect the fix for the problem found in Batch 3.)
// ══════════════════════════════════════════════════════════════════
class SettlementPaymentsTest extends TestCase
{
    use BuildsFinancialResults;

    private function rows(int $years, float $monthly): array
    {
        $rows = [];
        for ($i = 0; $i < $years * 12; $i++) {
            $rows[] = ['month' => sprintf('%04d-%02d-01', 2026 + intdiv($i, 12), ($i % 12) + 1), 'interest_income' => $monthly];
        }

        return $rows;
    }

    /** Legal reserve 5 % (cap 50 %), employees 10 %, first dividend 5 %, board 3 %, dividend 20 % — as the General Assumptions page saves them (fix K). */
    private function distribution(string $type = 'cash'): array
    {
        return [
            'reserve' => ['legal_reserve_rate' => 5, 'max_legal_reserve' => 50],
            'profit_employee_share' => [10], 'profit_first_dividend' => [5], 'profit_bod_share' => [3],
            'profit_dividend_payout' => [20], 'profit_dividend_type' => [$type],
        ];
    }

    /** Interest 50,000 − rent 20,000 = 30,000 profit a month; 22.5 % tax. */
    private function taxStudy(int $years, array $ga = []): array
    {
        return $this->scenario([
            'years'    => $years,
            'tax'      => 22.5,
            'streams'  => ['leasing'],
            'results'  => ['leasing_projection_results' => $this->rows($years, 50000)],
            'opening'  => ['cash' => 1000000, 'equity' => ['paid_up_capital' => 1000000]],
            'expenses' => [['tab_type' => 'fixed_recurring', 'amount' => 20000, 'frequency' => 'monthly']],
            'ga'       => $ga,
        ]);
    }

    /** Interest 100,000 − rent 40,000 = 60,000 profit a month, no tax, all distributions on. */
    private function distributionStudy(int $years, string $type = 'cash'): array
    {
        return $this->scenario([
            'years'    => $years,
            'tax'      => 0,
            'streams'  => ['leasing'],
            'results'  => ['leasing_projection_results' => $this->rows($years, 100000)],
            'opening'  => ['cash' => 1000000, 'equity' => ['paid_up_capital' => 1000000]],
            'expenses' => [['tab_type' => 'fixed_recurring', 'amount' => 40000, 'frequency' => 'monthly']],
            'ga'       => $this->distribution($type),
        ]);
    }

    // ── Tax ───────────────────────────────────────────────────────────────────

    public function test_the_cash_of_april_falls_by_last_years_tax(): void
    {
        $m = $this->taxStudy(2);

        $this->assertMoney(1450000, $this->at($m, '2027-03', 'bs_cash'));                       // 1,000,000 + 15 months × 30,000
        $this->assertMoney(1399000, $this->at($m, '2027-04', 'bs_cash'));                       // + 30,000 − 81,000 tax of 2026
        $this->assertMoney(-51000, $this->at($m, '2027-04', 'cf_net_operating'));
        $this->assertMoney(1639000, $this->at($m, '2027-12', 'bs_cash'));                       // 1,720,000 before the fix
    }

    public function test_every_years_tax_is_paid_in_the_following_april(): void
    {
        $m = $this->taxStudy(3);

        $this->assertMoney(-81000, $this->at($m, '2027-04', 'cf_tax_paid'));
        $this->assertMoney(-81000, $this->at($m, '2028-04', 'cf_tax_paid'));
        $this->assertMoney(1918000, $this->at($m, '2028-12', 'bs_cash'));                       // 1,000,000 + 36 × 30,000 − 2 × 81,000
        $this->assertMoney(81000, $this->at($m, '2028-12', 'bs_tax_payable'));                  // 2028's tax is still owed after the study
    }

    public function test_the_cash_flow_and_the_balance_sheet_show_the_same_tax_payment_every_month(): void
    {
        $m = $this->taxStudy(3);

        foreach (array_keys($this->series($m, 'tax_paid')) as $month) {
            $this->assertMoney($this->at($m, $month, 'tax_paid'), -$this->at($m, $month, 'cf_tax_paid'), $month);
        }
    }

    public function test_the_tax_paid_in_april_is_the_tax_of_the_previous_calendar_year(): void
    {
        $m = $this->taxStudy(2, ['credit_interest' => $this->each(12, 24)]);                    // interest on cash changes the tax

        $taxOf2026 = 0.0;
        foreach ($this->series($m, 'income_tax') as $month => $tax) {
            if (str_starts_with($month, '2026')) {
                $taxOf2026 += $tax;
            }
        }
        $this->assertMoney($taxOf2026, $this->at($m, '2027-04', 'tax_paid'), '', 0.05);
        $this->assertGreaterThan(81000, $taxOf2026);                                             // more than without interest
    }

    // ── Profit distributions ──────────────────────────────────────────────────

    public function test_the_four_cash_distributions_leave_cash_in_april(): void
    {
        $m = $this->distributionStudy(3);

        $this->assertMoney(-240480, $this->at($m, '2027-04', 'cf_net_financing'));              // 72,000 + 36,000 + 17,280 + 115,200
        $this->assertMoney(-240480, $this->at($m, '2028-04', 'cf_net_financing'));
        $this->assertMoney(0, $this->at($m, '2027-03', 'cf_net_financing'));
        $this->assertMoney(0, $this->at($m, '2027-05', 'cf_net_financing'));
        $this->assertMoney(1719520, $this->at($m, '2027-04', 'bs_cash'));                       // 1,900,000 + 60,000 − 240,480
        $this->assertMoney(2679040, $this->at($m, '2028-12', 'bs_cash'));                       // 3,160,000 before the fix
    }

    public function test_a_shares_dividend_uses_no_cash(): void
    {
        $m = $this->distributionStudy(3, 'shares');

        $this->assertMoney(-125280, $this->at($m, '2027-04', 'cf_net_financing'));              // only the three cash items
        $this->assertBalanced($m);
    }

    // ── Everything together ───────────────────────────────────────────────────

    public function test_five_years_with_tax_interest_on_cash_and_all_distributions_balance_every_month(): void
    {
        $m = $this->scenario([
            'years'    => 5,
            'tax'      => 22.5,
            'streams'  => ['leasing'],
            'results'  => ['leasing_projection_results' => $this->rows(5, 100000)],
            'opening'  => ['cash' => 1000000, 'equity' => ['paid_up_capital' => 1000000]],
            'expenses' => [['tab_type' => 'fixed_recurring', 'amount' => 40000, 'frequency' => 'monthly']],
            'ga'       => ['credit_interest' => $this->each(12, 60)] + $this->distribution(),
        ]);

        $this->assertBalanced($m);
        $this->assertCount(60, $this->series($m, 'bs_check'));
    }

    public function test_the_same_study_gives_the_same_answer_every_time(): void
    {
        $first  = $this->series($this->taxStudy(3, ['credit_interest' => $this->each(12, 36)]), 'bs_cash');
        $second = $this->series($this->taxStudy(3, ['credit_interest' => $this->each(12, 36)]), 'bs_cash');

        $this->assertEquals($first, $second);
    }

    public function test_cash_that_has_left_no_longer_earns_interest(): void
    {
        $m = $this->taxStudy(2, ['credit_interest' => $this->each(12, 24)]);

        // Rule changed (phase 5): the interest is on the month's average balance, (opening + cash before the interest)
        // ÷ 2 × 12 % ÷ 12, so the cash paid out in a month earns half a month and nothing after (it was the opening
        // cash × 12 % × days ÷ 360). Example: opening 1,000,000 and 900,000 before the interest → 9,500.
        foreach ($this->series($m, 'surplus_cash_interest_income') as $month => $interest) {
            $beforeInterest = $this->at($m, $month, 'cf_cumulative_cash') - $interest;
            $this->assertMoney(round(($this->at($m, $month, 'cf_cash_beginning_balance') + $beforeInterest) / 2 * 0.12 / 12, 2), $interest, $month);
        }
        // May 2027 starts from the cash AFTER the April payment, and April's cash movement is much smaller than March's
        $this->assertMoney(
            $this->at($m, '2027-04', 'cf_cash_beginning_balance') + $this->at($m, '2027-04', 'cf_net_change'),
            $this->at($m, '2027-05', 'cf_cash_beginning_balance')
        );
        $this->assertLessThan($this->at($m, '2027-03', 'cf_net_change') - 100000, $this->at($m, '2027-04', 'cf_net_change'));
    }

    public function test_a_loss_making_study_has_no_april_payments_and_nothing_changes(): void
    {
        $m = $this->scenario([
            'years'    => 3,
            'tax'      => 22.5,
            'streams'  => ['leasing'],
            'results'  => ['leasing_projection_results' => $this->rows(3, 10000)],
            'opening'  => ['cash' => 1000000, 'equity' => ['paid_up_capital' => 1000000]],
            'expenses' => [['tab_type' => 'fixed_recurring', 'amount' => 20000, 'frequency' => 'monthly']],
            'ga'       => $this->distribution(),
        ]);

        foreach (['2026-04', '2027-04', '2028-04'] as $month) {
            $this->assertMoney(0, $this->at($m, $month, 'cf_tax_paid'), $month);
            $this->assertMoney(0, $this->at($m, $month, 'cf_net_financing'), $month);
        }
        $this->assertMoney(640000, $this->at($m, '2028-12', 'bs_cash'));                        // 1,000,000 − 36 × 10,000
        $this->assertBalanced($m);
    }
}
