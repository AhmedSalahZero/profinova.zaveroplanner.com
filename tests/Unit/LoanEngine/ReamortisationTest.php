<?php

namespace Tests\Unit\LoanEngine;

use Carbon\Carbon;
use PHPUnit\Framework\TestCase;
use Tests\Concerns\BuildsLoans;

// ══════════════════════════════════════════════════════════════════
//  FinVero NBFS — LoanEngine: the installment when the CBE corridor changes
//  Location: tests/Unit/LoanEngine/ReamortisationTest.php
//
//  Rule (fix E, decided with the client, the same in Vero): the installment is set with the rate known at the
//  time — at disbursement for the first installments, then again from the first period that accrues at a new
//  rate, on the balance and the installments left (a step loan keeps its steps, a grace period stays a grace
//  period). It used to be set once, at disbursement, with every future rate already known.
//
//  Example: 1,000,000 at 18 % over 12 monthly installments paid at the end, the corridor rises to 22 % on
//  1 July 2026 — the August installment (July's interest) is the first at 22 %.
// ══════════════════════════════════════════════════════════════════
class ReamortisationTest extends TestCase
{
    use BuildsLoans;

    private function change(string $date, float $corridor, float $margin = 0.0): array
    {
        return ['date' => $date, 'corridor_rate' => $corridor, 'margin' => $margin];
    }

    /** The installment that repays $balance over the given periods (accrual days each) at $rate, paid at the end. */
    private function installment(float $balance, float $rate, array $daysPerPeriod, array $multipliers = []): float
    {
        $discount = 1.0;
        $weights = 0.0;
        foreach ($daysPerPeriod as $i => $days) {
            $discount *= 1 + $rate * $days / 360;
            $weights += ($multipliers[$i] ?? 1.0) / $discount;
        }

        return $balance / $weights;
    }

    /** Days of the accrual month of each payment row from $fromDate on (paying at the end: the month before). */
    private function accrualDays(array $payments, string $fromDate): array
    {
        $days = [];
        foreach ($payments as $row) {
            if ($row['date'] >= $fromDate) {
                $days[] = Carbon::parse($row['date'])->subMonth()->daysInMonth;
            }
        }

        return $days;
    }

    public function test_the_installments_before_the_change_are_the_ones_set_at_disbursement(): void
    {
        $changed   = $this->payments($this->loan(['term_months' => 12, 'corridor_changes' => [$this->change('2026-07-01', 0.22)]]));
        $unchanged = $this->payments($this->loan(['term_months' => 12]));

        // February to July accrue at 18 %: nobody knew in January that the rate would rise
        for ($i = 0; $i < 6; $i++) {
            $this->assertMoney($unchanged[$i]['installment'], $changed[$i]['installment'], $changed[$i]['date']);
        }
    }

    public function test_from_the_change_the_installment_repays_the_balance_left_over_the_installments_left(): void
    {
        $payments = $this->payments($this->loan(['term_months' => 12, 'corridor_changes' => [$this->change('2026-07-01', 0.22)]]));
        $august = $payments[6];
        $this->assertSame('2026-08-01', $august['date']);

        $expected = $this->installment($august['opening_balance'], 0.22, $this->accrualDays($payments, '2026-08-01'));
        foreach (array_slice($payments, 6, 5) as $row) {
            $this->assertMoney(round($expected, 2), $row['installment'], $row['date']);
        }
        $this->assertMoney(round($expected, 2), $payments[11]['installment'], 'the last installment', 1.0);
        $this->assertSame(0.0, (float) $payments[11]['closing_balance']);
        $this->assertGreaterThan($payments[5]['installment'], $august['installment']);     // the rise costs more from August
    }

    public function test_every_later_change_sets_the_installment_again(): void
    {
        $payments = $this->payments($this->loan(['term_months' => 12, 'corridor_changes' => [
            $this->change('2026-04-01', 0.20), $this->change('2026-09-01', 0.15),
        ]]));
        $may = $payments[3];
        $october = $payments[8];

        $this->assertMoney(round($this->installment($may['opening_balance'], 0.20, $this->accrualDays($payments, '2026-05-01')), 2), $may['installment']);
        $this->assertMoney(round($this->installment($october['opening_balance'], 0.15, $this->accrualDays($payments, '2026-10-01')), 2), $october['installment']);
        $this->assertSame(0.0, (float) $payments[11]['closing_balance']);
    }

    public function test_a_step_up_loan_keeps_its_steps_after_the_change(): void
    {
        $payments = $this->payments($this->loan([
            'term_months' => 24, 'schedule_type' => 'step_up', 'step_pct' => 0.10, 'step_interval' => 'annual',
            'corridor_changes' => [$this->change('2026-07-01', 0.22)],
        ]));

        // the second year's installments stay 10 % above the first year's, also after the August reset
        $this->assertEqualsWithDelta(1.10, $payments[12]['installment'] / $payments[6]['installment'], 0.0001);
        $this->assertMoney($payments[6]['installment'], $payments[11]['installment']);
        $this->assertSame(0.0, (float) end($payments)['closing_balance']);
    }

    public function test_a_change_during_the_grace_period_sets_the_first_installment_with_the_new_rate(): void
    {
        $payments = $this->payments($this->loan([
            'term_months' => 12, 'grace_months' => 3, 'schedule_type' => 'grace_cap',
            'corridor_changes' => [$this->change('2026-02-01', 0.22)],
        ]));
        $first = $payments[3];                                   // May: the first installment after three months of grace

        $this->assertTrue($payments[2]['is_grace']);
        $this->assertFalse($first['is_grace']);
        $this->assertMoney(round($this->installment($first['opening_balance'], 0.22, $this->accrualDays($payments, '2026-05-01')), 2), $first['installment']);
        $this->assertSame(0.0, (float) end($payments)['closing_balance']);
    }

    public function test_a_rate_that_moves_during_the_grace_and_comes_back_still_sets_the_first_installment_on_the_real_balance(): void
    {
        // 25 %, six months of grace with the interest added to the balance; the corridor is 30 % in February and March
        // only. The grace added more interest than planned, so the installments are set again on the real balance
        // when they start, instead of leaving it to the last installment (+13,286.94 before this rule)
        foreach (['end', 'begin'] as $timing) {
            $payments = $this->payments($this->loan([
                'annual_rate' => 0.25, 'term_months' => 24, 'grace_months' => 6, 'schedule_type' => 'grace_cap', 'payment_timing' => $timing,
                'corridor_changes' => [$this->change('2026-02-01', 0.30), $this->change('2026-04-01', 0.25)],
            ]));
            $last = end($payments);
            $this->assertLessThan(1.0, abs($last['installment'] - $payments[6]['installment']), "{$timing}: the last installment is the regular one");
            $this->assertSame(0.0, (float) $last['closing_balance'], $timing);
        }
    }

    public function test_a_quarterly_loan_is_set_again_from_the_quarter_that_accrues_at_the_new_rate(): void
    {
        $rows = $this->rows($this->loan(['term_months' => 12, 'installment_interval' => 'quarterly', 'corridor_changes' => [$this->change('2026-07-01', 0.22)]]));
        $quarters = array_values(array_filter($rows, fn ($r) => $r['row_type'] === 'payment'));
        $unchanged = array_values(array_filter($this->rows($this->loan(['term_months' => 12, 'installment_interval' => 'quarterly'])), fn ($r) => $r['row_type'] === 'payment'));

        $this->assertMoney($unchanged[0]['installment'], $quarters[0]['installment']);    // April and July: set at disbursement
        $this->assertMoney($unchanged[1]['installment'], $quarters[1]['installment']);
        // October: the quarter July–September accrues at 22 %; two quarters are left on the balance after July
        $days = [31 + 31 + 30, 31 + 30 + 31];
        $this->assertMoney(round($this->installment($quarters[1]['closing_balance'], 0.22, $days), 2), $quarters[2]['installment']);
        $this->assertSame(0.0, (float) end($quarters)['closing_balance']);
    }

    public function test_a_corridor_entry_that_keeps_the_same_rate_changes_nothing(): void
    {
        $with    = $this->loan(['term_months' => 12, 'corridor_changes' => [$this->change('2026-01-01', 0.18), $this->change('2026-06-01', 0.18)]]);
        $without = $this->loan(['term_months' => 12]);

        $this->assertSame(array_column($without['schedule'], 'installment'), array_column($with['schedule'], 'installment'));
    }
}
