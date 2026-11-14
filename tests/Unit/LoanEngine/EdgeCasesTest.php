<?php

namespace Tests\Unit\LoanEngine;

use Carbon\Carbon;
use PHPUnit\Framework\TestCase;
use Tests\Concerns\BuildsLoans;

// ══════════════════════════════════════════════════════════════════
//  FinVero NBFS — LoanEngine: awkward dates and sizes
//  Location: tests/Unit/LoanEngine/EdgeCasesTest.php
// ══════════════════════════════════════════════════════════════════
class EdgeCasesTest extends TestCase
{
    use BuildsLoans;

    public function test_a_loan_disbursed_on_the_31st_does_not_skip_or_repeat_months(): void
    {
        $dates = array_column($this->payments($this->loan(['disbursement_date' => '2026-01-31', 'term_months' => 12])), 'date');

        $this->assertSame([
            '2026-02-01', '2026-03-01', '2026-04-01', '2026-05-01', '2026-06-01', '2026-07-01',
            '2026-08-01', '2026-09-01', '2026-10-01', '2026-11-01', '2026-12-01', '2027-01-01',
        ], $dates);
    }

    public function test_the_disbursement_date_is_kept_on_the_disbursement_row(): void
    {
        $this->assertSame('2026-01-31', $this->rows($this->loan(['disbursement_date' => '2026-01-31']))[0]['date']);
    }

    public function test_a_leap_year_february_counts_29_days(): void
    {
        $second = $this->payments($this->loan(['disbursement_date' => '2028-01-15', 'term_months' => 12]))[1];

        $this->assertSame('2028-03-01', $second['date']);
        $this->assertSame(29, $second['days_in_period']);
        $this->assertMoney(round($second['opening_balance'] * 0.18 * 29 / 360, 2), $second['interest']);
    }

    public function test_a_loan_disbursed_in_december_crosses_into_the_next_year(): void
    {
        $payments = $this->payments($this->loan(['disbursement_date' => '2026-12-10', 'term_months' => 6]));

        $this->assertSame('2027-01-01', $payments[0]['date']);
        $this->assertSame(31, $payments[0]['days_in_period']);              // December
        $this->assertSame('2027-06-01', $payments[5]['date']);
    }

    public function test_the_actual_days_of_every_month_are_used_over_a_full_year(): void
    {
        foreach ($this->payments($this->loan(['term_months' => 12, 'disbursement_date' => '2027-01-01'])) as $row) {
            $this->assertSame(Carbon::parse($row['date'])->subMonth()->daysInMonth, $row['days_in_period'], $row['date']);
        }
    }

    public function test_a_very_large_loan_still_closes_at_exactly_zero(): void
    {
        $rows = $this->rows($this->loan(['principal' => 5000000000, 'term_months' => 60]));

        $this->assertSame(0.0, (float) end($rows)['closing_balance']);
    }

    public function test_a_very_small_loan_still_closes_at_exactly_zero(): void
    {
        $rows = $this->rows($this->loan(['principal' => 1500, 'term_months' => 6]));

        $this->assertSame(0.0, (float) end($rows)['closing_balance']);
    }

    public function test_a_ten_year_loan_is_built_correctly(): void
    {
        $result   = $this->loan(['term_months' => 120]);
        $payments = $this->payments($result);

        $this->assertCount(120, $payments);
        $this->assertMoney(1000000, $this->sum($payments, 'principal'), '', 0.1);
        $this->assertSame('2036-01-01', end($payments)['date']);
    }

    public function test_a_very_high_rate_still_repays_in_full(): void
    {
        $rows = $this->rows($this->loan(['annual_rate' => 0.45, 'term_months' => 36]));

        $this->assertSame(0.0, (float) end($rows)['closing_balance']);
    }

    public function test_the_same_inputs_always_give_the_same_schedule(): void
    {
        $this->assertSame($this->loan(['schedule_type' => 'step_up', 'step_pct' => 0.1]), $this->loan(['schedule_type' => 'step_up', 'step_pct' => 0.1]));
    }

    public function test_the_loan_date_does_not_change_the_amount_only_the_days(): void
    {
        $january = $this->loan(['disbursement_date' => '2026-01-01', 'term_months' => 12])['summary']['total_interest'];
        $july    = $this->loan(['disbursement_date' => '2026-07-01', 'term_months' => 12])['summary']['total_interest'];

        $this->assertEqualsWithDelta($january, $july, $january * 0.01, 'a different start month moves interest by under 1 %');
    }
}
