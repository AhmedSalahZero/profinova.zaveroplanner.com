<?php

namespace Tests\Feature\FinancialResults;

use Tests\Concerns\BuildsFinancialResults;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  FinVero NBFS — a right-of-use asset in the opening balance
//  Location: tests/Feature/FinancialResults/OpeningRightOfUseAssetTest.php
//
//  Rule (fix R1, compared with Vero's right_of_user_amortization; found in study 149): the right-of-use asset
//  of a lease is used up along its schedule. Each month's amount is an amortisation expense below EBITDA (with
//  the depreciation) and reduces the asset; no cash moves. It used to be booked as cash coming back in the
//  investing section, with no expense, so profit and cash were both too high by the amortisation.
//
//  Example: an opening right-of-use asset of 1,200,000 amortised 100,000 a month over 2026, with 1,200,000 of
//  capital against it and no cash; no other activity, no tax.
// ══════════════════════════════════════════════════════════════════
class OpeningRightOfUseAssetTest extends TestCase
{
    use BuildsFinancialResults;

    private function withRightOfUse(): array
    {
        $schedule = array_map(fn (string $month) => ['month' => $month, 'amount' => 100000], $this->months(12));

        return $this->scenario([
            'tax' => 0,
            'ga' => ['reserve' => ['legal_reserve_rate' => 0]],
            'opening' => [
                'cash' => 0,
                'equity' => ['paid_up_capital' => 1200000],
                'rou_assets' => [['label' => 'Branch leases', 'amount' => 1200000, 'settlement_schedule' => $schedule]],
            ],
        ]);
    }

    public function test_each_month_of_the_schedule_is_an_amortisation_expense_below_ebitda(): void
    {
        $m = $this->withRightOfUse();

        foreach ($this->months(12) as $month) {
            $this->assertMoney(100000, $this->at($m, $month, 'ob_rou_amortisation'), $month);
            $this->assertMoney(0, $this->at($m, $month, 'ebitda'), $month);
            $this->assertMoney(-100000, $this->at($m, $month, 'ebit'), $month);
            $this->assertMoney(-100000, $this->at($m, $month, 'net_profit'), $month);
        }
    }

    public function test_no_cash_moves_and_the_asset_falls_along_its_schedule(): void
    {
        $m = $this->withRightOfUse();

        foreach ($this->months(12) as $i => $month) {
            $this->assertMoney(0, $this->at($m, $month, 'cf_ob_rou_settled'), $month);       // it used to be 100,000 of cash a month
            $this->assertMoney(0, $this->at($m, $month, 'bs_cash'), $month);
            $this->assertMoney(1200000 - 100000 * ($i + 1), $this->at($m, $month, 'bs_rou_assets'), $month);
        }
        $this->assertBalanced($m);
    }
}
