<?php

namespace Tests\Unit\FinancialResults;

use App\Services\FinancialResults\ProfitDistributionInputs;
use PHPUnit\Framework\TestCase;

// ══════════════════════════════════════════════════════════════════
//  FinVero NBFS — the reserve and profit-distribution inputs of the General Assumptions page
//  Location: tests/Unit/FinancialResults/ProfitDistributionInputsTest.php
//
//  Rule (fix K): the engine reads the keys the page saves — "reserve" and the yearly "profit_*" rows (the first
//  value is the calendar year the study starts in, a later year takes the last value entered). Nothing entered
//  means nothing is booked (the engine used to apply a 5 % legal reserve from a key the page never writes).
// ══════════════════════════════════════════════════════════════════
class ProfitDistributionInputsTest extends TestCase
{
    private function inputs(array $ga): ProfitDistributionInputs
    {
        return ProfitDistributionInputs::fromGeneralAssumptions($ga, 2026);
    }

    public function test_the_reserves_are_read_as_fractions(): void
    {
        $in = $this->inputs(['reserve' => ['legal_reserve_rate' => 5, 'max_legal_reserve' => 50, 'fra_reserve_rate' => 2.5, 'max_fra_reserve' => 10]]);

        $this->assertSame([0.05, 0.5, 0.025, 0.1], [$in->legalReserveRate(), $in->legalReserveCap(), $in->fraReserveRate(), $in->fraReserveCap()]);
    }

    public function test_nothing_entered_means_nothing_is_booked(): void
    {
        $in = $this->inputs([]);

        $this->assertSame(0.0, $in->legalReserveRate());
        $this->assertSame(0.0, $in->legalReserveCap());
        $this->assertSame(0.0, $in->employeeShare(2026));
        $this->assertSame(0.0, $in->dividendPayout(2026));
        $this->assertSame(1.0, $in->dividendCashPart(2026));          // a dividend is paid in cash unless told otherwise
    }

    public function test_each_calendar_year_reads_its_study_year_and_later_years_keep_the_last_value(): void
    {
        $in = $this->inputs(['profit_employee_share' => [10, 12], 'profit_first_dividend' => [5], 'profit_bod_share' => [3, 4, 6], 'profit_dividend_payout' => [20, 25]]);

        $this->assertSame([0.1, 0.12, 0.12], [$in->employeeShare(2026), $in->employeeShare(2027), $in->employeeShare(2028)]);
        $this->assertSame([0.05, 0.05], [$in->firstDividend(2026), $in->firstDividend(2030)]);
        $this->assertSame(0.06, $in->boardShare(2028));
        $this->assertSame(0.25, $in->dividendPayout(2027));
        $this->assertSame(0.1, $in->employeeShare(2025));             // a year before the study reads the first one
    }

    public function test_the_dividend_is_paid_in_cash_in_shares_or_both(): void
    {
        $in = $this->inputs([
            'profit_dividend_type' => ['cash', 'shares', 'mixed', 'mixed'],
            'profit_mixed_cash_pct' => [50, 50, 60, 30], 'profit_mixed_shares_pct' => [50, 50, 40, 30],
        ]);

        $this->assertSame(1.0, $in->dividendCashPart(2026));
        $this->assertSame(0.0, $in->dividendCashPart(2027));
        $this->assertEqualsWithDelta(0.6, $in->dividendCashPart(2028), 1e-12);
        $this->assertEqualsWithDelta(0.5, $in->dividendCashPart(2029), 1e-12);   // 30 / 30 → half and half
        $this->assertEqualsWithDelta(0.5, $in->dividendCashPart(2031), 1e-12);   // later years keep the last entry
    }

    public function test_an_unknown_dividend_type_is_ignored(): void
    {
        $this->assertSame(0.0, $this->inputs(['profit_dividend_type' => ['shares', 'gold']])->dividendCashPart(2027));   // takes 2026's
    }
}
