<?php

namespace Tests\Unit\Streams;

use App\Http\Controllers\ConsumerFinanceProjectionController;
use App\Http\Controllers\MicrofinanceProjectionController;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

// ══════════════════════════════════════════════════════════════════
//  FinVero NBFS — Flat rate → decreasing (reducing-balance) rate
//  Location: tests/Unit/Streams/FlatToDecreasingRateTest.php
//
//  Consumer Finance and Microfinance quote a FLAT yearly rate (interest on the original amount).
//  The engines need the equivalent DECREASING rate (interest on the falling balance).
//  A flat rate of 24 % over 12 months is really about 41.7 % on a decreasing balance.
//
//  Proof used here: with equal monthly installments of  flat ÷ 12 + 1 ÷ months  (per 1 lent),
//  the present value of those installments at the decreasing monthly rate is exactly 1.
//  Both screens must give the same answer because they use "the same algorithm".
// ══════════════════════════════════════════════════════════════════
class FlatToDecreasingRateTest extends TestCase
{
    /** @return array<string, array{0: float, 1: int, 2: float}> flat %, months, decreasing % (reference) */
    public static function references(): array
    {
        return [
            '24 % flat for 12 months' => [24, 12, 41.703],
            '18 % flat for 24 months' => [18, 24, 31.459],
            '12 % flat for 36 months' => [12, 36, 21.200],
            '30 % flat for 6 months'  => [30, 6, 49.746],
        ];
    }

    #[DataProvider('references')]
    public function test_consumer_finance_gives_the_known_decreasing_rate(float $flat, int $months, float $decreasing): void
    {
        $this->assertEqualsWithDelta($decreasing, ConsumerFinanceProjectionController::flatToDecreasing($flat, $months) * 100, 0.01);
    }

    #[DataProvider('references')]
    public function test_microfinance_gives_the_known_decreasing_rate(float $flat, int $months, float $decreasing): void
    {
        $this->assertEqualsWithDelta($decreasing, MicrofinanceProjectionController::flatToDecreasing($flat, $months) * 100, 0.01);
    }

    #[DataProvider('references')]
    public function test_the_installments_at_that_rate_are_worth_exactly_the_amount_lent(float $flat, int $months): void
    {
        $monthly     = ConsumerFinanceProjectionController::flatToDecreasing($flat, $months) / 12;
        $installment = $flat / 100 / 12 + 1 / $months;
        $presentValue = $installment * (1 - pow(1 + $monthly, -$months)) / $monthly;

        $this->assertEqualsWithDelta(1.0, $presentValue, 0.000001);
    }

    public function test_a_one_month_loan_has_the_same_flat_and_decreasing_rate(): void
    {
        $this->assertEqualsWithDelta(0.24, ConsumerFinanceProjectionController::flatToDecreasing(24, 1), 0.000001);
    }

    public function test_the_decreasing_rate_is_always_higher_than_the_flat_rate_for_longer_loans(): void
    {
        foreach ([6, 12, 24, 36, 60] as $months) {
            $this->assertGreaterThan(0.18, ConsumerFinanceProjectionController::flatToDecreasing(18, $months), "{$months} months");
        }
    }

    public function test_the_gap_grows_for_short_loans_then_eases_for_very_long_ones(): void
    {
        // Real behaviour of the maths (flat 24 %): 3 months 35.7 %, 6 months 40.0 %, 12 months 41.7 % (the peak),
        // then 24 months 40.9 % and 36 months 39.4 % - the balance falls more slowly on a long loan.
        $rate = fn (int $months) => ConsumerFinanceProjectionController::flatToDecreasing(24, $months);

        $this->assertLessThan($rate(6), $rate(3));
        $this->assertLessThan($rate(12), $rate(6));
        $this->assertGreaterThan($rate(36), $rate(12));
        $this->assertGreaterThan($rate(24), $rate(12));
        $this->assertGreaterThan(0.24, $rate(36));                       // but always above the flat rate
    }

    public function test_a_higher_flat_rate_gives_a_higher_decreasing_rate(): void
    {
        $this->assertGreaterThan(
            ConsumerFinanceProjectionController::flatToDecreasing(18, 24),
            ConsumerFinanceProjectionController::flatToDecreasing(24, 24)
        );
    }

    public function test_no_rate_or_no_months_gives_zero(): void
    {
        foreach ([[0, 12], [-5, 12], [24, 0], [24, -3]] as [$flat, $months]) {
            $this->assertSame(0.0, ConsumerFinanceProjectionController::flatToDecreasing($flat, $months), "{$flat} / {$months}");
            $this->assertSame(0.0, MicrofinanceProjectionController::flatToDecreasing($flat, $months), "{$flat} / {$months}");
        }
    }

    public function test_both_screens_always_agree(): void
    {
        foreach ([[12, 12], [20, 18], [27.5, 30], [36, 48], [9, 60]] as [$flat, $months]) {
            $this->assertEqualsWithDelta(
                ConsumerFinanceProjectionController::flatToDecreasing($flat, $months),
                MicrofinanceProjectionController::flatToDecreasing($flat, $months),
                0.0000001,
                "{$flat} % / {$months} months"
            );
        }
    }
}
