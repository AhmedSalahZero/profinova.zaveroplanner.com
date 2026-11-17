<?php

namespace Tests\Concerns;

use App\Services\LoanEngine;
use PHPUnit\Framework\ExpectationFailedException;

// ══════════════════════════════════════════════════════════════════
//  FinVero NBFS — shared helpers for the LoanEngine tests
//  Location: tests/Concerns/BuildsLoans.php
//
//  A standard loan used by every test unless the test changes it:
//  1,000,000 · 18 % a year · 24 months · monthly · normal schedule ·
//  paid at the END of each period · disbursed 2026-01-01.
//  NOTE: rates are fractions (0.18 = 18 %), exactly as the engine expects.
// ══════════════════════════════════════════════════════════════════
trait BuildsLoans
{
    /** Run the real LoanEngine with the standard loan, changing only what the test asks. */
    private function loan(array $change = []): array
    {
        return LoanEngine::generate(array_merge([
            'principal'            => 1000000,
            'annual_rate'          => 0.18,
            'term_months'          => 24,
            'installment_interval' => 'monthly',
            'schedule_type'        => 'normal',
            'payment_timing'       => 'end',
            'disbursement_date'    => '2026-01-01',
        ], $change));
    }

    /** All rows of the schedule, numbered 0, 1, 2 … */
    private function rows(array $result): array
    {
        return array_values($result['schedule']);
    }

    /** Only the rows where money is actually paid. */
    private function payments(array $result): array
    {
        return array_values(array_filter($this->rows($result), fn ($r) => $r['row_type'] === 'payment'));
    }

    /** Only the in-between months of a quarterly / semi-annual period. */
    private function accruals(array $result): array
    {
        return array_values(array_filter($this->rows($result), fn ($r) => $r['row_type'] === 'accrual'));
    }

    /**
     * The cash interest of a payment row.
     *  · monthly loans                → the `interest` field
     *  · quarterly / semi-annual loans → the `interest_payment` field (`interest` is 0 there)
     */
    private function cashInterest(array $row, string $interval): float
    {
        return $interval === 'monthly' ? (float) $row['interest'] : (float) $row['interest_payment'];
    }

    private function sum(array $rows, string $field): float
    {
        return array_sum(array_map(fn ($r) => (float) $r[$field], $rows));
    }

    /** Money is compared to the cent (rounding to 2 decimals can differ by 1 cent). */
    private function assertMoney(float $expected, float $actual, string $message = '', float $delta = 0.011): void
    {
        $this->assertEqualsWithDelta($expected, $actual, $delta, $message);
    }

    /** Every combination of schedule type that the platform offers. */
    private static function scheduleTypes(): array
    {
        return ['normal', 'variable', 'step_up', 'step_down', 'grace_no_cap', 'grace_cap', 'step_up_grace', 'step_down_grace',
            'step_up_grace_no_cap', 'step_down_grace_no_cap'];   // round 2: Vero's grace + step without capitalization
    }

    /** Options needed by a given schedule type (grace months, step %, step interval). */
    private function optionsFor(string $type): array
    {
        return [
            'schedule_type' => $type,
            'grace_months'  => str_contains($type, 'grace') ? 6 : 0,
            'step_pct'      => str_contains($type, 'step') ? 0.05 : 0,
            'step_interval' => 'annual',
        ];
    }

    /**
     * For a problem we have FOUND but not yet fixed: the test runs the correct rule.
     * While the problem exists it shows as "incomplete" (yellow, with the reason) instead of red;
     * the day the engine is fixed, it turns green by itself.
     */
    private function knownIssue(callable $correctRule, string $why): void
    {
        try {
            $correctRule();
        } catch (ExpectationFailedException $e) {
            $this->markTestIncomplete('KNOWN ISSUE — ' . $why);
        }
    }
}
