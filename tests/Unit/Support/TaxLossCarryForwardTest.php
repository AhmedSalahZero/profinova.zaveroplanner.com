<?php

namespace Tests\Unit\Support;

use App\Support\TaxLossCarryForward;
use PHPUnit\Framework\TestCase;

// ══════════════════════════════════════════════════════════════════
//  FinVero NBFS — corporate tax year by year, losses carried forward 5 years
//  Location: tests/Unit/Support/TaxLossCarryForwardTest.php
//
//  Rule (phase 5, Income Tax Law 91/2005 art. 29, the same in Vero): each calendar year is taxed on its own profit
//  less the losses of the five years before it, oldest first; a loss not used by the fifth year after it is lost.
//  Each month's tax = the month's profit × (the year's tax ÷ the year's profit).
// ══════════════════════════════════════════════════════════════════
class TaxLossCarryForwardTest extends TestCase
{
    public function test_a_loss_is_deducted_from_the_next_years_profit(): void
    {
        // 2026 loses 100, 2027 earns 300 → taxed on 200
        $this->assertSame([2026 => 0.0, 2027 => 200.0], TaxLossCarryForward::taxableProfits([2026 => -100, 2027 => 300]));
    }

    public function test_a_loss_bigger_than_the_profit_is_used_over_several_years(): void
    {
        // 2026 loses 500: 2027 (200) and 2028 (200) are not taxed, 2029 uses the last 100 of it
        $this->assertSame(
            [2026 => 0.0, 2027 => 0.0, 2028 => 0.0, 2029 => 200.0],
            TaxLossCarryForward::taxableProfits([2026 => -500, 2027 => 200, 2028 => 200, 2029 => 300])
        );
    }

    public function test_the_oldest_loss_is_used_first_and_a_loss_lapses_after_five_years(): void
    {
        // 2026 loses 100 and 2027 loses 50; 2028–2031 make nothing; 2032 earns 1,000: the 2026 loss lapsed at the end of
        // 2031 (its fifth year), the 2027 loss is still usable (2032 is its fifth year) → 1,000 − 50 = 950
        $taxable = TaxLossCarryForward::taxableProfits([2026 => -100, 2027 => -50, 2028 => 0, 2029 => 0, 2030 => 0, 2031 => 0, 2032 => 1000]);

        $this->assertSame(950.0, $taxable[2032]);

        // 2028 earns 120: it uses the 100 of 2026 first, then 20 of 2027; the 30 left of 2027 still counts in 2032 →
        // 970 (newest first would have left 30 of 2026, lapsed by 2032 → 1,000)
        $taxable = TaxLossCarryForward::taxableProfits([2026 => -100, 2027 => -50, 2028 => 120, 2029 => 0, 2030 => 0, 2031 => 0, 2032 => 1000]);
        $this->assertSame(0.0, $taxable[2028]);
        $this->assertSame(970.0, $taxable[2032]);
    }

    public function test_a_loss_is_used_in_its_fifth_year_after(): void
    {
        $this->assertSame(900.0, TaxLossCarryForward::taxableProfits([2026 => -100, 2031 => 1000])[2031]);
        $this->assertSame(1000.0, TaxLossCarryForward::taxableProfits([2026 => -100, 2032 => 1000])[2032]);
    }

    public function test_the_months_share_the_tax_of_their_year(): void
    {
        // 2026: −1,200 (−100 a month); 2027: +2,400 (+200 a month) taxed on 1,200 at 22.5 % = 270, i.e. 22.50 a month
        $months = [];
        for ($i = 1; $i <= 12; $i++) {
            $months[sprintf('2026-%02d', $i)] = -100.0;
        }
        for ($i = 1; $i <= 12; $i++) {
            $months[sprintf('2027-%02d', $i)] = 200.0;
        }

        $tax = TaxLossCarryForward::monthlyTax($months, 0.225);

        $this->assertSame(0.0, $tax['2026-06']);
        $this->assertEqualsWithDelta(22.5, $tax['2027-06'], 1e-9);
        $this->assertEqualsWithDelta(270.0, array_sum(array_filter($tax, fn ($k) => str_starts_with($k, '2027'), ARRAY_FILTER_USE_KEY)), 1e-9);
    }

    public function test_a_losing_month_in_a_profitable_year_lowers_its_tax(): void
    {
        // January −100, February +300: the year earns 200, tax 45 at 22.5 % → January −22.50, February 67.50
        $tax = TaxLossCarryForward::monthlyTax(['2026-01' => -100.0, '2026-02' => 300.0], 0.225);

        $this->assertEqualsWithDelta(-22.5, $tax['2026-01'], 1e-9);
        $this->assertEqualsWithDelta(67.5, $tax['2026-02'], 1e-9);
    }

    public function test_a_study_starting_in_july_has_a_first_tax_year_of_six_months(): void
    {
        $tax = TaxLossCarryForward::monthlyTax(['2026-07' => -600.0, '2026-12' => 0.0, '2027-01' => 1000.0], 0.2);

        $this->assertEqualsWithDelta(80.0, $tax['2027-01'], 1e-9);   // (1,000 − 600) × 20 %
    }
}
