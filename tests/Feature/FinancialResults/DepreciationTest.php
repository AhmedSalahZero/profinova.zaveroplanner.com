<?php

namespace Tests\Feature\FinancialResults;

use Tests\Concerns\BuildsFinancialResults;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  FinVero NBFS — Fixed assets and depreciation
//  Location: tests/Feature/FinancialResults/DepreciationTest.php
//
//  Straight line: cost ÷ (years × 12) a month, starting in the month the
//  asset is bought, for its whole useful life. Opening-balance assets
//  depreciate by their own monthly amount for their remaining months.
//  (Per-employee and new-branch assets are covered with the Microfinance
//   and Manpower tests.)
// ══════════════════════════════════════════════════════════════════
class DepreciationTest extends TestCase
{
    use BuildsFinancialResults;

    private function opening(array $assets = []): array
    {
        $netAssets = array_sum(array_map(fn ($a) => $a['gross_amount'] - $a['accum_dep'], $assets));   // so the opening balance sheet balances

        return ['cash' => 1000000, 'equity' => ['paid_up_capital' => 1000000 + $netAssets], 'fixed_assets' => $assets];
    }

    private function oldAsset(): array
    {
        return ['gross_amount' => 120000, 'accum_dep' => 30000, 'monthly_dep' => 1500, 'dep_months_remaining' => 6];
    }

    public function test_an_opening_asset_depreciates_by_its_monthly_amount_for_its_remaining_months(): void
    {
        $m = $this->scenario(['tax' => 0, 'opening' => $this->opening([$this->oldAsset()])]);

        foreach (['2026-01', '2026-03', '2026-06'] as $month) {
            $this->assertMoney(1500, $this->at($m, $month, 'dep_existing_fa'), $month);
        }
        $this->assertMoney(0, $this->at($m, '2026-07', 'dep_existing_fa'));
        $this->assertMoney(9000, array_sum($this->series($m, 'dep_existing_fa')));
    }

    public function test_opening_assets_start_the_balance_sheet_at_gross_cost_less_accumulated_depreciation(): void
    {
        $m = $this->scenario(['tax' => 0, 'opening' => $this->opening([$this->oldAsset()])]);

        $this->assertMoney(120000, $this->at($m, '2026-01', 'bs_gross_fa'));
        $this->assertMoney(31500, $this->at($m, '2026-01', 'bs_accum_dep'));                    // 30,000 + 1,500
        $this->assertMoney(88500, $this->at($m, '2026-01', 'bs_net_fa'));
        $this->assertMoney(39000, $this->at($m, '2026-12', 'bs_accum_dep'));                    // 30,000 + 6 × 1,500
    }

    public function test_a_new_asset_depreciates_cost_over_years_times_twelve_from_the_purchase_month(): void
    {
        $m = $this->scenario(['tax' => 0, 'opening' => $this->opening(), 'assets' => [['total' => 120000, 'depreciation_duration' => 5, 'start_date' => '2026-03']]]);

        $this->assertMoney(0, $this->at($m, '2026-02', 'dep_new_fa'));
        $this->assertMoney(2000, $this->at($m, '2026-03', 'dep_new_fa'));                       // 120,000 ÷ 60
        $this->assertMoney(2000, $this->at($m, '2026-12', 'dep_new_fa'));
        $this->assertMoney(20000, array_sum($this->series($m, 'dep_new_fa')));                  // 10 months
    }

    public function test_the_asset_cost_is_added_to_gross_assets_in_the_purchase_month(): void
    {
        $m = $this->scenario(['tax' => 0, 'opening' => $this->opening(), 'assets' => [['total' => 120000, 'depreciation_duration' => 5, 'start_date' => '2026-03']]]);

        $this->assertMoney(0, $this->at($m, '2026-02', 'new_fa_additions'));
        $this->assertMoney(120000, $this->at($m, '2026-03', 'new_fa_additions'));
        $this->assertMoney(120000, $this->at($m, '2026-03', 'bs_gross_fa'));
        $this->assertMoney(118000, $this->at($m, '2026-03', 'bs_net_fa'));
        $this->assertMoney(100000, $this->at($m, '2026-12', 'bs_net_fa'));                      // 120,000 − 10 × 2,000
    }

    public function test_depreciation_stops_when_the_useful_life_is_over(): void
    {
        $m = $this->scenario([
            'years' => 2, 'tax' => 0, 'opening' => $this->opening(),
            'assets' => [['total' => 12000, 'depreciation_duration' => 1, 'start_date' => '2026-01']],
        ]);

        $this->assertMoney(1000, $this->at($m, '2026-01', 'dep_new_fa'));
        $this->assertMoney(1000, $this->at($m, '2026-12', 'dep_new_fa'));
        $this->assertMoney(0, $this->at($m, '2027-01', 'dep_new_fa'));
        $this->assertMoney(12000, array_sum($this->series($m, 'dep_new_fa')));
        $this->assertMoney(0, $this->at($m, '2027-12', 'bs_net_fa'));
    }

    public function test_depreciation_reduces_profit_and_is_not_a_cash_item(): void
    {
        $m = $this->scenario(['tax' => 0, 'opening' => $this->opening([$this->oldAsset()])]);

        $this->assertMoney(1500, $this->at($m, '2026-01', 'total_depreciation'));
        $this->assertMoney(-1500, $this->at($m, '2026-01', 'ebit'));
        $this->assertMoney(-1500, $this->at($m, '2026-01', 'net_profit'));
        $this->assertMoney(1000000, $this->at($m, '2026-01', 'bs_cash'));                       // cash untouched
    }

    public function test_buying_an_asset_in_cash_is_funded_by_the_shareholders_and_paid_in_the_purchase_month(): void
    {
        $m = $this->scenario(['tax' => 0, 'opening' => $this->opening(), 'assets' => [['total' => 120000, 'depreciation_duration' => 5, 'start_date' => '2026-03']]]);

        $this->assertMoney(120000, $this->at($m, '2026-03', 'cf_fa_supplier_payment'));
        $this->assertMoney(120000, $this->at($m, '2026-03', 'cf_fa_equity_injection'));
        $this->assertMoney(0, $this->at($m, '2026-04', 'cf_fa_supplier_payment'));
        $this->assertBalanced($m);
    }

    public function test_an_asset_with_no_cost_or_no_life_is_ignored(): void
    {
        $m = $this->scenario(['tax' => 0, 'opening' => $this->opening(), 'assets' => [
            ['total' => 0, 'depreciation_duration' => 5, 'start_date' => '2026-03'],
            ['total' => 50000, 'depreciation_duration' => 0, 'start_date' => '2026-03'],
        ]]);

        $this->assertMoney(0, array_sum($this->series($m, 'dep_new_fa')));
        $this->assertMoney(0, array_sum($this->series($m, 'new_fa_additions')));
    }
}
