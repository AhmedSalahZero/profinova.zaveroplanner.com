<?php

namespace Tests\Unit\LoanEngine;

use Carbon\Carbon;
use PHPUnit\Framework\TestCase;
use Tests\Concerns\BuildsLoans;

// ══════════════════════════════════════════════════════════════════
//  FinVero NBFS — LoanEngine: CBE corridor (interest rate) changes
//  Location: tests/Unit/LoanEngine/CorridorChangesTest.php
//
//  Rule: new rate = corridor_rate + margin, from the FIRST PERIOD WHOSE
//  ACCRUAL MONTH IS ON OR AFTER the change date.
//  Paying at the END, interest of a payment row accrued in the month
//  BEFORE it — so a change dated 1 July shows from the AUGUST payment.
// ══════════════════════════════════════════════════════════════════
class CorridorChangesTest extends TestCase
{
    use BuildsLoans;

    private function change(string $date, float $corridor, float $margin): array
    {
        return ['date' => $date, 'corridor_rate' => $corridor, 'margin' => $margin];
    }

    /** @return array<string,float> payment date → rate used */
    private function rates(array $result): array
    {
        $rates = [];
        foreach ($this->payments($result) as $row) {
            $rates[$row['date']] = $row['annual_rate_raw'];
        }

        return $rates;
    }

    public function test_without_changes_every_payment_uses_the_base_rate(): void
    {
        foreach ($this->rates($this->loan(['term_months' => 12])) as $date => $rate) {
            $this->assertEqualsWithDelta(0.18, $rate, 1e-12, $date);
        }
    }

    public function test_new_rate_is_the_corridor_rate_plus_the_margin(): void
    {
        $rates = $this->rates($this->loan(['term_months' => 12, 'corridor_changes' => [$this->change('2026-07-01', 0.20, 0.02)]]));

        $this->assertEqualsWithDelta(0.22, $rates['2026-08-01'], 1e-12);
        $this->assertEqualsWithDelta(0.22, $rates['2027-01-01'], 1e-12);
    }

    public function test_paying_at_the_end_a_july_change_first_shows_on_the_august_payment(): void
    {
        $rates = $this->rates($this->loan(['term_months' => 12, 'corridor_changes' => [$this->change('2026-07-01', 0.20, 0.02)]]));

        $this->assertEqualsWithDelta(0.18, $rates['2026-07-01'], 1e-12, 'July payment accrued in June');
        $this->assertEqualsWithDelta(0.22, $rates['2026-08-01'], 1e-12, 'August payment accrued in July');
    }

    public function test_the_change_is_matched_to_the_accrual_month_not_the_payment_month(): void
    {
        $rates = $this->rates($this->loan(['term_months' => 12, 'corridor_changes' => [$this->change('2026-02-01', 0.10, 0.02)]]));

        $this->assertEqualsWithDelta(0.18, $rates['2026-02-01'], 1e-12, 'paid in Feb, accrued in Jan');
        $this->assertEqualsWithDelta(0.12, $rates['2026-03-01'], 1e-12, 'paid in Mar, accrued in Feb');
    }

    public function test_paying_at_the_beginning_the_change_shows_in_the_same_month(): void
    {
        $rates = $this->rates($this->loan(['term_months' => 12, 'payment_timing' => 'begin', 'corridor_changes' => [$this->change('2026-07-01', 0.20, 0.02)]]));

        $this->assertEqualsWithDelta(0.18, $rates['2026-06-01'], 1e-12);
        $this->assertEqualsWithDelta(0.22, $rates['2026-07-01'], 1e-12);
    }

    public function test_interest_follows_the_new_rate(): void
    {
        $result = $this->loan(['term_months' => 12, 'corridor_changes' => [$this->change('2026-07-01', 0.20, 0.02)]]);

        foreach ($this->payments($result) as $row) {
            $days = Carbon::parse($row['date'])->subMonth()->daysInMonth;
            $this->assertMoney(round($row['opening_balance'] * $row['annual_rate_raw'] * $days / 360, 2), $row['interest'], $row['date']);
        }
    }

    public function test_a_later_change_replaces_an_earlier_one_from_its_own_date(): void
    {
        $rates = $this->rates($this->loan(['term_months' => 12, 'corridor_changes' => [
            $this->change('2026-04-01', 0.19, 0.01),
            $this->change('2026-09-01', 0.15, 0.01),
        ]]));

        $this->assertEqualsWithDelta(0.18, $rates['2026-04-01'], 1e-12);
        $this->assertEqualsWithDelta(0.20, $rates['2026-05-01'], 1e-12);
        $this->assertEqualsWithDelta(0.20, $rates['2026-09-01'], 1e-12);
        $this->assertEqualsWithDelta(0.16, $rates['2026-10-01'], 1e-12);
        $this->assertEqualsWithDelta(0.16, $rates['2027-01-01'], 1e-12);
    }

    public function test_a_change_dated_before_the_loan_applies_to_every_payment(): void
    {
        foreach ($this->rates($this->loan(['term_months' => 12, 'corridor_changes' => [$this->change('2025-06-01', 0.10, 0.02)]])) as $date => $rate) {
            $this->assertEqualsWithDelta(0.12, $rate, 1e-12, $date);
        }
    }

    public function test_a_change_dated_after_the_loan_ends_has_no_effect(): void
    {
        $with    = $this->loan(['term_months' => 12, 'corridor_changes' => [$this->change('2028-06-01', 0.10, 0.02)]]);
        $without = $this->loan(['term_months' => 12]);

        $this->assertSame($without['schedule'], $with['schedule']);
    }

    public function test_the_change_only_changes_interest_on_a_variable_loan_the_principal_slice_stays_fixed(): void
    {
        $payments = $this->payments($this->loan([
            'schedule_type' => 'variable', 'term_months' => 12, 'corridor_changes' => [$this->change('2026-07-01', 0.20, 0.02)],
        ]));

        foreach (array_slice($payments, 0, 11) as $row) {
            $this->assertMoney(83333.33, $row['principal'], $row['date']);
        }
        $this->assertMoney(8750.00, $payments[5]['interest'], 'July, old rate');          // 583,333.34 × 18 % × 30 ÷ 360
        $this->assertMoney(9472.22, $payments[6]['interest'], 'August, new rate');        // 500,000.01 × 22 % × 31 ÷ 360
    }

    public function test_a_rate_rise_costs_more_interest_and_a_fall_costs_less(): void
    {
        $base = $this->loan(['term_months' => 12])['summary']['total_interest'];
        $up   = $this->loan(['term_months' => 12, 'corridor_changes' => [$this->change('2026-04-01', 0.22, 0.02)]]);
        $down = $this->loan(['term_months' => 12, 'corridor_changes' => [$this->change('2026-04-01', 0.10, 0.02)]]);

        $this->assertGreaterThan($base, $up['summary']['total_interest']);
        $this->assertLessThan($base, $down['summary']['total_interest']);
    }

    public function test_every_schedule_type_still_ends_at_zero_after_a_rate_change(): void
    {
        foreach (self::scheduleTypes() as $type) {
            $result = $this->loan(array_merge($this->optionsFor($type), [
                'term_months' => 24, 'corridor_changes' => [$this->change('2026-08-01', 0.20, 0.01), $this->change('2027-03-01', 0.14, 0.02)],
            ]));
            $rows = $this->rows($result);

            $this->assertSame(0.0, (float) end($rows)['closing_balance'], $type);
        }
    }

    public function test_on_a_quarterly_loan_the_whole_period_moves_to_the_new_rate(): void
    {
        $rows = $this->rows($this->loan([
            'installment_interval' => 'quarterly', 'term_months' => 12, 'corridor_changes' => [$this->change('2026-07-01', 0.20, 0.02)],
        ]));

        foreach (array_slice($rows, 1) as $row) {
            $expected = $row['period'] >= 3 ? 0.22 : 0.18;                 // period 3 accrues Jul–Sep
            $this->assertEqualsWithDelta($expected, $row['annual_rate_raw'], 1e-12, "period {$row['period']} {$row['date']}");
        }
    }
}
