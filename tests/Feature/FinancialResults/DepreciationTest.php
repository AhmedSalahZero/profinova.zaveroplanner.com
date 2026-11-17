<?php

namespace Tests\Feature\FinancialResults;

use Tests\Concerns\BuildsFinancialResults;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  FinVero NBFS — Fixed assets and depreciation
//  Location: tests/Feature/FinancialResults/DepreciationTest.php
//
//  Straight line: cost ÷ (years × 12) a month, starting the month after the
//  asset is bought (bought at the end of the month, Vero's convention since
//  phase 4; it used to start in the purchase month), for its whole useful
//  life. Opening-balance assets
//  depreciate by their own monthly amount for their remaining months.
//  Per-employee assets: one unit per new hire of the manpower plan (phase 6).
//  Replacement cost: the replacement % of the gross every interval (phase 6).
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

    public function test_a_new_asset_depreciates_cost_over_years_times_twelve_from_the_month_after_the_purchase(): void
    {
        $m = $this->scenario(['tax' => 0, 'opening' => $this->opening(), 'assets' => [['total' => 120000, 'depreciation_duration' => 5, 'start_date' => '2026-03']]]);

        $this->assertMoney(0, $this->at($m, '2026-02', 'dep_new_fa'));
        $this->assertMoney(0, $this->at($m, '2026-03', 'dep_new_fa'), 'bought in March: nothing in the purchase month');
        $this->assertMoney(2000, $this->at($m, '2026-04', 'dep_new_fa'));                       // 120,000 ÷ 60
        $this->assertMoney(2000, $this->at($m, '2026-12', 'dep_new_fa'));
        $this->assertMoney(18000, array_sum($this->series($m, 'dep_new_fa')));                  // April–December: 9 months
    }

    public function test_the_asset_cost_is_added_to_gross_assets_in_the_purchase_month(): void
    {
        $m = $this->scenario(['tax' => 0, 'opening' => $this->opening(), 'assets' => [['total' => 120000, 'depreciation_duration' => 5, 'start_date' => '2026-03']]]);

        $this->assertMoney(0, $this->at($m, '2026-02', 'new_fa_additions'));
        $this->assertMoney(120000, $this->at($m, '2026-03', 'new_fa_additions'));
        $this->assertMoney(120000, $this->at($m, '2026-03', 'bs_gross_fa'));
        $this->assertMoney(120000, $this->at($m, '2026-03', 'bs_net_fa'), 'no depreciation in the purchase month');
        $this->assertMoney(118000, $this->at($m, '2026-04', 'bs_net_fa'));
        $this->assertMoney(102000, $this->at($m, '2026-12', 'bs_net_fa'));                      // 120,000 − 9 × 2,000
    }

    /** A manpower plan row: the headcount of each month of the first two years (the page's y1_count / y2_count). */
    private function staff(int $titleId, array $monthlyHeadcount, int $departmentId = 1): array
    {
        $monthlyHeadcount = array_pad($monthlyHeadcount, 24, end($monthlyHeadcount) ?: 0);

        return [
            'company_id' => 1, 'manpower_title_id' => $titleId, 'manpower_department_id' => $departmentId,
            'title_name' => "Title {$titleId}", 'department_name' => "Department {$departmentId}", 'net_salary' => 0,
            'y1_count' => json_encode(array_slice($monthlyHeadcount, 0, 12)), 'y2_count' => json_encode(array_slice($monthlyHeadcount, 12, 12)),
            'annual_count' => json_encode([]),
        ];
    }

    private function laptop(array $extra = []): array
    {
        return array_merge(['unit_amount' => 12000, 'depreciation_duration' => 3, 'applied_departments' => [], 'applied_titles' => []], $extra);
    }

    // Rule changed (phase 6, Vero's rule, and what the page says): a per-employee asset is bought for each new hire in
    // the month of the hire. It used to be one unit at the study start (or the count and date of an old saved row).
    // 3 laptops of 12,000 for the 3 people hired in June 2026, 3 years: 36,000 ÷ 36 = 1,000 a month from July.
    public function test_a_per_employee_asset_also_depreciates_from_the_month_after_the_purchase(): void
    {
        $m = $this->scenario(['tax' => 0, 'opening' => $this->opening(), 'per_employee_assets' => [$this->laptop()],
            'results' => ['manpower_projection_rows' => [$this->staff(1, [0, 0, 0, 0, 0, 3])]]]);

        $this->assertMoney(36000, $this->at($m, '2026-06', 'new_fa_additions'));
        $this->assertMoney(36000, -$this->at($m, '2026-06', 'cf_capex'));
        $this->assertMoney(0, $this->at($m, '2026-01', 'new_fa_additions'));
        $this->assertMoney(0, $this->at($m, '2026-06', 'dep_new_fa'));
        $this->assertMoney(1000, $this->at($m, '2026-07', 'dep_new_fa'));
        $this->assertMoney(6000, array_sum($this->series($m, 'dep_new_fa')));                   // July–December
        $this->assertBalanced($m, 'per-employee asset');
    }

    // 2 people from January, 5 from April, 4 from May (one left): a new company buys 2 laptops in January and 3 in April
    // (a leaver gives nothing back); an existing company's January staff are already equipped: only the 3 of April.
    public function test_a_per_employee_asset_is_bought_for_each_new_hire_only(): void
    {
        $plan = ['manpower_projection_rows' => [$this->staff(1, [2, 2, 2, 5, 4])]];
        $new = $this->scenario(['tax' => 0, 'opening' => $this->opening(), 'per_employee_assets' => [$this->laptop()], 'results' => $plan]);
        $existing = $this->scenario(['tax' => 0, 'opening' => $this->opening(), 'per_employee_assets' => [$this->laptop()], 'results' => $plan,
            'ga' => ['new_company' => false]]);

        $this->assertMoney(24000, $this->at($new, '2026-01', 'new_fa_additions'));
        $this->assertMoney(36000, $this->at($new, '2026-04', 'new_fa_additions'));
        $this->assertMoney(0, $this->at($new, '2026-05', 'new_fa_additions'));
        $this->assertMoney(60000, array_sum($this->series($new, 'new_fa_additions')));
        $this->assertMoney(0, $this->at($existing, '2026-01', 'new_fa_additions'));
        $this->assertMoney(36000, $this->at($existing, '2026-04', 'new_fa_additions'));
        $this->assertBalanced($new);
        $this->assertBalanced($existing);
    }

    // The manpower page's "Employed at Start" (Vero's existing staff): 42 people in January of whom 39 were already
    // employed → 3 laptops in January, whatever the company is; 4 more in March → 4 laptops.
    public function test_the_staff_employed_at_the_start_get_no_new_asset(): void
    {
        $row = $this->staff(1, [42, 42, 46]) + ['existing_count' => 39];
        $m = $this->scenario(['tax' => 0, 'opening' => $this->opening(), 'per_employee_assets' => [$this->laptop()],
            'results' => ['manpower_projection_rows' => [$row]]]);

        $this->assertMoney(36000, $this->at($m, '2026-01', 'new_fa_additions'));
        $this->assertMoney(48000, $this->at($m, '2026-03', 'new_fa_additions'));
        $this->assertBalanced($m);
    }

    public function test_a_per_employee_asset_goes_to_the_titles_it_applies_to_and_its_price_rises_each_year(): void
    {
        // titles 1 and 2 hire 1 person each in January 2026 and in January 2027; the asset applies to title 2 only and
        // costs 10 % more after 12 months: 12,000 in January 2026, 13,200 in January 2027
        $m = $this->scenario(['years' => 2, 'tax' => 0, 'opening' => $this->opening(),
            'per_employee_assets' => [$this->laptop(['applied_titles' => [2], 'unit_amount_increase_pct' => 10])],
            'results' => ['manpower_projection_rows' => [
                $this->staff(1, array_merge(array_fill(0, 12, 1), array_fill(0, 12, 2))),
                $this->staff(2, array_merge(array_fill(0, 12, 1), array_fill(0, 12, 2))),
            ]]]);

        $this->assertMoney(12000, $this->at($m, '2026-01', 'new_fa_additions'));
        $this->assertMoney(13200, $this->at($m, '2027-01', 'new_fa_additions'));
        $this->assertMoney(25200, array_sum($this->series($m, 'new_fa_additions')));
        $this->assertBalanced($m);
    }

    // Phase 6 (Vero's rule): the replacement cost — every interval after the purchase, the replacement % of the asset's
    // gross so far is spent again, paid in cash, added to the assets and depreciated over the useful life from the month
    // after. 2,000,000 bought in January 2026 over 8 years, 1 % every year: 20,000 in January 2027, 20,200 in January 2028.
    // (FinVero stored the two fields and never used them.)
    public function test_an_asset_with_a_replacement_cost_is_partly_bought_again_every_interval(): void
    {
        $m = $this->scenario(['years' => 3, 'tax' => 0, 'opening' => $this->opening(), 'assets' => [
            ['total' => 2000000, 'depreciation_duration' => 8, 'start_date' => '2026-01', 'replacement_cost_pct' => 1, 'replacement_interval' => '1y'],
        ]]);

        $this->assertMoney(20000, $this->at($m, '2027-01', 'fa_replacement_cost'));
        $this->assertMoney(20200, $this->at($m, '2028-01', 'fa_replacement_cost'));
        $this->assertMoney(20000, -$this->at($m, '2027-01', 'cf_capex'));
        $this->assertMoney(2000000 / 96, $this->at($m, '2027-01', 'dep_new_fa'));
        $this->assertMoney((2000000 + 20000) / 96, $this->at($m, '2027-02', 'dep_new_fa'));
        $this->assertMoney(0, array_sum($this->series($m, 'fa_replacement_cost')) - 40200);
        $this->assertBalanced($m);
    }

    // Phase 6 (as Vero): an asset bought before the operation starts depreciates from the operation start, and its
    // replacements count from it. 1,200,000 over 5 years bought in January 2026, operation from April 2026: 20,000 a
    // month from April (not February); 1 % every year → the first replacement in April 2027.
    public function test_an_asset_bought_before_the_operation_starts_depreciates_from_it(): void
    {
        $m = $this->scenario(['years' => 2, 'tax' => 0, 'operation_start' => '2026-04', 'opening' => $this->opening(), 'assets' => [
            ['total' => 1200000, 'depreciation_duration' => 5, 'start_date' => '2026-01', 'replacement_cost_pct' => 1, 'replacement_interval' => '1y'],
        ]]);

        $this->assertMoney(0, $this->at($m, '2026-03', 'dep_new_fa'));
        $this->assertMoney(20000, $this->at($m, '2026-04', 'dep_new_fa'));
        $this->assertMoney(0, $this->at($m, '2027-01', 'fa_replacement_cost'));
        $this->assertMoney(12000, $this->at($m, '2027-04', 'fa_replacement_cost'));
        $this->assertMoney(1200000, $this->at($m, '2026-03', 'bs_net_fa'));
        $this->assertBalanced($m);
    }

    public function test_a_per_employee_asset_has_its_replacement_cost_too(): void
    {
        // the 2 laptops of January 2026 (24,000), 5 % every year: 1,200 in January 2027
        $m = $this->scenario(['years' => 2, 'tax' => 0, 'opening' => $this->opening(),
            'per_employee_assets' => [$this->laptop(['replacement_cost_pct' => 5, 'replacement_interval' => '1y'])],
            'results' => ['manpower_projection_rows' => [$this->staff(1, [2])]]]);

        $this->assertMoney(1200, $this->at($m, '2027-01', 'fa_replacement_cost'));
        $this->assertMoney(24000 / 36 + 1200 / 36, $this->at($m, '2027-02', 'dep_new_fa'));
        $this->assertBalanced($m);
    }

    public function test_depreciation_stops_when_the_useful_life_is_over(): void
    {
        $m = $this->scenario([
            'years' => 2, 'tax' => 0, 'opening' => $this->opening(),
            'assets' => [['total' => 12000, 'depreciation_duration' => 1, 'start_date' => '2026-01']],
        ]);

        // Bought in January 2026: 12 months of 1,000 from February 2026 to January 2027.
        $this->assertMoney(0, $this->at($m, '2026-01', 'dep_new_fa'));
        $this->assertMoney(1000, $this->at($m, '2026-02', 'dep_new_fa'));
        $this->assertMoney(1000, $this->at($m, '2027-01', 'dep_new_fa'), 'the twelfth month');
        $this->assertMoney(0, $this->at($m, '2027-02', 'dep_new_fa'));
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

    // Rule changed (fix A, compared with Vero): an asset bought in cash is paid from the company's cash; it used to
    // be booked as new shareholder capital of the same amount.
    public function test_buying_an_asset_in_cash_is_paid_from_the_company_cash_in_the_purchase_month(): void
    {
        $m = $this->scenario(['tax' => 0, 'opening' => $this->opening(), 'assets' => [['total' => 120000, 'depreciation_duration' => 5, 'start_date' => '2026-03']]]);

        $this->assertMoney(120000, $this->at($m, '2026-03', 'cf_fa_supplier_payment'));
        $this->assertMoney(0, $this->at($m, '2026-03', 'cf_fa_equity_injection'));
        $this->assertMoney(0, $this->at($m, '2026-03', 'bs_extra_equity_injections'));
        $this->assertMoney(
            $this->at($m, '2026-02', 'cf_cumulative_cash') - 120000,
            $this->at($m, '2026-03', 'cf_cumulative_cash') - $this->at($m, '2026-03', 'cf_extra_oda_withdrawal'),
            'the purchase leaves the company cash (any shortfall is an overdraft draw)'
        );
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
