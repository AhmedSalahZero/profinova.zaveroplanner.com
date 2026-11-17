<?php

namespace Tests\Unit\Support;

use App\Support\MonthlySeries;
use PHPUnit\Framework\TestCase;

// ══════════════════════════════════════════════════════════════════
//  FinVero NBFS — saved month-by-month series
//  Location: tests/Unit/Support/MonthlySeriesTest.php
//
//  Rule: a rate stays until it changes. A month with nothing saved takes
//  the month before it; a series moved to a new start date keeps every
//  value on its calendar month.
// ══════════════════════════════════════════════════════════════════
class MonthlySeriesTest extends TestCase
{
    public function test_a_saved_month_is_read_as_it_is(): void
    {
        $this->assertSame(27.25, MonthlySeries::valueAt([22, '27.25'], 1, 22));
        $this->assertSame(0.0, MonthlySeries::valueAt([0, 0], 1, 16));   // a saved 0 stays 0
    }

    public function test_a_month_with_nothing_saved_takes_the_month_before_it(): void
    {
        $this->assertSame(26.25, MonthlySeries::valueAt([27.25, 26.25], 30, 22));
        $this->assertSame(27.25, MonthlySeries::valueAt([0 => 27.25, 5 => 26.25], 3, 22));
    }

    public function test_the_standard_value_is_used_only_when_nothing_was_saved_before(): void
    {
        $this->assertSame(22.0, MonthlySeries::valueAt([], 4, 22));
        $this->assertSame(22.0, MonthlySeries::valueAt(null, 0, 22));
        $this->assertSame(16.0, MonthlySeries::valueAt([5 => 20], 2, 16));
    }

    public function test_a_series_moved_one_year_later_on_the_index_keeps_each_value_on_its_month(): void
    {
        // the study now starts a year earlier: January of the old first year is month 12
        $old = array_merge(array_fill(0, 12, 27.25), array_fill(0, 12, 26.25));
        $moved = MonthlySeries::shiftAndFit($old, 12, 36);

        $this->assertCount(36, $moved);
        $this->assertSame(27.25, $moved[0]);    // the new first year takes the first known rate
        $this->assertSame(27.25, $moved[12]);
        $this->assertSame(26.25, $moved[24]);
        $this->assertSame(26.25, $moved[35]);
    }

    public function test_a_series_moved_to_a_later_start_drops_the_months_before_it(): void
    {
        $old = [20, 21, 22, 23, 24, 25];
        $this->assertSame([22, 23, 24, 25, 25, 25], MonthlySeries::shiftAndFit($old, -2, 6));
    }

    public function test_a_series_whose_months_are_all_before_the_new_start_takes_the_last_known_value(): void
    {
        $this->assertSame([25, 25, 25], MonthlySeries::shiftAndFit([20, 25], -24, 3));
    }

    public function test_a_yearly_series_keeps_its_order_and_fits_the_new_number_of_years(): void
    {
        $this->assertSame([10, 12, 12], MonthlySeries::fit([10, 12], 3));
        $this->assertSame([10], MonthlySeries::fit([10, 12], 1));
        $this->assertSame(['cash', 'cash'], MonthlySeries::fit([], 2, 'cash'));
    }
}
