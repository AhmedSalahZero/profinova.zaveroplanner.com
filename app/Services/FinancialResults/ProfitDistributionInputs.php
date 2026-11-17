<?php

namespace App\Services\FinancialResults;

use App\Support\MonthlySeries;

/**
 * The reserves and the profit distribution of a study, as the General Assumptions page saves them (fix K):
 *
 *   reserve: { legal_reserve_rate, max_legal_reserve, fra_reserve_rate, max_fra_reserve }   — % of the year's
 *            net profit, and the cap as a % of paid-up capital (0 = no cap)
 *   profit_employee_share, profit_bod_share, profit_first_dividend, profit_dividend_payout,
 *   profit_dividend_type ('cash' | 'shares' | 'mixed'), profit_mixed_cash_pct, profit_mixed_shares_pct
 *            — one value per study year, the first being the calendar year the study starts in
 *
 * The engine used to read other keys (legal_reserve_pct, default 5 %, and profit_distribution.*) that the page
 * never writes, so every study booked a 5 % legal reserve whatever was entered and no distribution was ever
 * posted. Rates are returned as fractions (5 % → 0.05). A year after the last one entered takes the last value.
 */
final class ProfitDistributionInputs
{
    private function __construct(private readonly array $ga, private readonly int $firstYear)
    {
    }

    public static function fromGeneralAssumptions(array $ga, int $firstCalendarYear): self
    {
        return new self($ga, $firstCalendarYear);
    }

    public function legalReserveRate(): float
    {
        return $this->reserve('legal_reserve_rate');
    }

    /** The legal reserve cap as a fraction of paid-up capital; 0 = no cap. */
    public function legalReserveCap(): float
    {
        return $this->reserve('max_legal_reserve');
    }

    public function fraReserveRate(): float
    {
        return $this->reserve('fra_reserve_rate');
    }

    /** The Financial Regulatory Authority reserve cap as a fraction of paid-up capital; 0 = no cap. */
    public function fraReserveCap(): float
    {
        return $this->reserve('max_fra_reserve');
    }

    public function employeeShare(int $calendarYear): float
    {
        return $this->yearly('profit_employee_share', $calendarYear) / 100;
    }

    public function boardShare(int $calendarYear): float
    {
        return $this->yearly('profit_bod_share', $calendarYear) / 100;
    }

    public function firstDividend(int $calendarYear): float
    {
        return $this->yearly('profit_first_dividend', $calendarYear) / 100;
    }

    public function dividendPayout(int $calendarYear): float
    {
        return $this->yearly('profit_dividend_payout', $calendarYear) / 100;
    }

    /**
     * The part of the shareholders' dividend paid in cash (the rest is paid in shares): 1 for 'cash', 0 for 'shares',
     * and for 'mixed' the cash % of the year over cash % + shares % (50 / 50 when neither is entered).
     */
    public function dividendCashPart(int $calendarYear): float
    {
        $type = $this->dividendType($calendarYear);

        if ($type === 'shares') {
            return 0.0;
        }
        if ($type !== 'mixed') {
            return 1.0;
        }
        $cash = max(0.0, $this->yearly('profit_mixed_cash_pct', $calendarYear, 50));
        $shares = max(0.0, $this->yearly('profit_mixed_shares_pct', $calendarYear, 50));

        return $cash + $shares > 0 ? $cash / ($cash + $shares) : 0.5;
    }

    /** 'cash', 'shares' or 'mixed' for the year; a year with nothing entered takes the year before it (cash at first). */
    private function dividendType(int $calendarYear): string
    {
        $series = (array) ($this->ga['profit_dividend_type'] ?? []);
        for ($i = $this->index($calendarYear); $i >= 0; $i--) {
            if (in_array($series[$i] ?? null, ['cash', 'shares', 'mixed'], true)) {
                return $series[$i];
            }
        }

        return 'cash';
    }

    private function reserve(string $key): float
    {
        return max(0.0, (float) (((array) ($this->ga['reserve'] ?? []))[$key] ?? 0)) / 100;
    }

    private function yearly(string $key, int $calendarYear, float $default = 0.0): float
    {
        return (float) MonthlySeries::valueAt((array) ($this->ga[$key] ?? []), $this->index($calendarYear), $default);
    }

    private function index(int $calendarYear): int
    {
        return max(0, $calendarYear - $this->firstYear);
    }
}
