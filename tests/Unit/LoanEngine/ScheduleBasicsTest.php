<?php

namespace Tests\Unit\LoanEngine;

use Carbon\Carbon;
use PHPUnit\Framework\TestCase;
use Tests\Concerns\BuildsLoans;

// ══════════════════════════════════════════════════════════════════
//  FinVero NBFS — LoanEngine: the normal (fixed-installment) loan
//  Location: tests/Unit/LoanEngine/ScheduleBasicsTest.php
//  Interest = opening balance × annual rate × actual days ÷ 360.
//  Every figure below is re-calculated independently by the test.
// ══════════════════════════════════════════════════════════════════
class ScheduleBasicsTest extends TestCase
{
    use BuildsLoans;

    public function test_the_first_row_is_the_disbursement(): void
    {
        $first = $this->rows($this->loan())[0];

        $this->assertSame('disbursement', $first['row_type']);
        $this->assertSame(0, $first['period']);
        $this->assertSame('2026-01-01', $first['date']);
        $this->assertMoney(1000000, $first['disbursement']);
        $this->assertMoney(1000000, $first['closing_balance']);
    }

    public function test_one_payment_row_per_month_on_a_monthly_loan(): void
    {
        $result = $this->loan(['term_months' => 12]);

        $this->assertCount(12, $this->payments($result));
        $this->assertCount(0, $this->accruals($result));
        $this->assertCount(13, $this->rows($result));
    }

    public function test_paying_at_the_end_the_first_payment_is_one_month_after_disbursement(): void
    {
        $payments = $this->payments($this->loan(['term_months' => 12]));

        $this->assertSame('2026-02-01', $payments[0]['date']);
        $this->assertSame('2027-01-01', $payments[11]['date']);
    }

    public function test_first_month_interest_uses_the_actual_31_days_of_january(): void
    {
        $first = $this->payments($this->loan(['term_months' => 12]))[0];

        $this->assertSame(31, $first['days_in_period']);
        $this->assertMoney(15500.00, $first['interest']);                    // 1,000,000 × 18 % × 31 ÷ 360
    }

    public function test_second_month_interest_uses_the_28_days_of_february(): void
    {
        $second = $this->payments($this->loan(['term_months' => 12]))[1];

        $this->assertSame(28, $second['days_in_period']);
        $this->assertMoney(round($second['opening_balance'] * 0.18 * 28 / 360, 2), $second['interest']);
    }

    public function test_every_payment_interest_is_balance_times_rate_times_days_over_360(): void
    {
        foreach ($this->payments($this->loan()) as $row) {
            $days = Carbon::parse($row['date'])->subMonth()->daysInMonth;   // paid at the end → interest of the month before

            $this->assertSame($days, $row['days_in_period'], $row['date']);
            $this->assertMoney(round($row['opening_balance'] * 0.18 * $days / 360, 2), $row['interest'], $row['date']);
        }
    }

    public function test_the_installment_is_the_same_every_month_except_the_last_few_cents(): void
    {
        $payments = $this->payments($this->loan(['term_months' => 12]));
        $first    = $payments[0]['installment'];

        $this->assertMoney(91762.60, $first);
        foreach (array_slice($payments, 0, 11) as $row) {
            $this->assertMoney($first, $row['installment'], $row['date']);
        }
        $this->assertMoney($first, $payments[11]['installment'], 'last installment', 0.25);
    }

    public function test_each_month_the_balance_falls_by_installment_minus_interest(): void
    {
        foreach ($this->payments($this->loan()) as $row) {
            $this->assertMoney($row['installment'] - $row['interest'], $row['principal'], $row['date']);
            $this->assertMoney($row['opening_balance'] - $row['principal'], $row['closing_balance'], $row['date']);
        }
    }

    public function test_the_loan_is_fully_repaid_and_the_last_balance_is_exactly_zero(): void
    {
        $rows = $this->rows($this->loan());
        $last = end($rows);

        $this->assertSame(0.0, (float) $last['closing_balance']);
        $this->assertTrue($last['is_last']);
        $this->assertCount(1, array_filter($rows, fn ($r) => $r['is_last']));
    }

    public function test_principal_repaid_adds_up_to_the_amount_lent(): void
    {
        $this->assertMoney(1000000, $this->sum($this->payments($this->loan()), 'principal'), '', 0.05);
    }

    public function test_summary_totals_agree_with_the_rows(): void
    {
        $result   = $this->loan();
        $summary  = $result['summary'];
        $payments = $this->payments($result);

        $this->assertMoney(1000000, $summary['original_principal']);
        $this->assertMoney($this->sum($payments, 'interest'), $summary['total_interest'], '', 0.05);
        $this->assertMoney($this->sum($payments, 'principal'), $summary['total_principal_paid'], '', 0.05);
        $this->assertMoney($this->sum($payments, 'installment'), $summary['total_installments'], '', 0.05);
        $this->assertMoney(1000000 + $summary['total_interest'], $summary['total_installments'], '', 0.05);
        $this->assertSame(25, $summary['periods']);                         // 24 payments + the disbursement row
    }

    public function test_paying_at_the_beginning_the_first_payment_is_in_the_disbursement_month(): void
    {
        $payments = $this->payments($this->loan(['term_months' => 12, 'payment_timing' => 'begin']));

        $this->assertSame('2026-01-01', $payments[0]['date']);
        $this->assertSame('2026-12-01', $payments[11]['date']);
    }

    public function test_paying_at_the_beginning_interest_is_charged_on_the_balance_after_the_payment(): void
    {
        $payments = $this->payments($this->loan(['term_months' => 12, 'payment_timing' => 'begin']));

        $this->assertMoney(14098.98, $payments[0]['interest']);            // (1,000,000 − 90,388.50) × 18 % × 31 ÷ 360
        foreach (array_slice($payments, 0, 11) as $row) {
            $days = Carbon::parse($row['date'])->daysInMonth;
            $this->assertMoney(round(($row['opening_balance'] - $row['installment']) * 0.18 * $days / 360, 2), $row['interest'], $row['date']);
        }
    }

    public function test_paying_at_the_beginning_the_last_payment_is_only_the_remaining_balance(): void
    {
        $payments = $this->payments($this->loan(['term_months' => 12, 'payment_timing' => 'begin']));
        $last     = end($payments);

        $this->assertMoney(0, $last['interest']);
        $this->assertMoney($last['opening_balance'], $last['principal']);
        $this->assertSame(0.0, (float) $last['closing_balance']);
    }

    // Round 2 (the user's decision, as Vero): a quarterly loan paid at the beginning pays in the FIRST month of each quarter
    // (January, April, July, October for a January loan) and earns that quarter's interest over its months; the schedule
    // ends with the last installment. It paid in March, June… (one month before the loan paid at the end). Example:
    // 1,000,000 at 24 % over 12 months → 272,414.93 in January with 43,655.10 interest for January–March, earned
    // 14,551.70 a month (a third each month, as Vero).
    public function test_a_quarterly_loan_paid_at_the_beginning_pays_in_the_first_month_of_each_quarter(): void
    {
        $result   = $this->loan(['payment_timing' => 'begin', 'installment_interval' => 'quarterly', 'annual_rate' => 0.24, 'term_months' => 12]);
        $rows     = array_slice($result['schedule'], 1);
        $payments = array_values(array_filter($rows, fn ($r) => $r['row_type'] === 'payment'));

        $this->assertSame(['2026-01', '2026-04', '2026-07', '2026-10'], array_map(fn ($r) => substr($r['date'], 0, 7), $payments));
        $this->assertMoney(272414.93, $payments[0]['installment']);
        $this->assertMoney(43655.10, $payments[0]['interest_payment']);
        $this->assertSame([14551.7, 14551.7, 14551.7], array_map(fn ($r) => $r['monthly_interest'], array_slice($rows, 0, 3)));
        $this->assertSame('2026-10', substr(end($rows)['date'], 0, 7), 'nothing after the last installment');
        $this->assertSame(0.0, (float) end($rows)['closing_balance']);
    }

    public function test_paying_at_the_beginning_costs_less_interest_than_paying_at_the_end(): void
    {
        $end   = $this->loan(['payment_timing' => 'end'])['summary']['total_interest'];
        $begin = $this->loan(['payment_timing' => 'begin'])['summary']['total_interest'];

        $this->assertLessThan($end, $begin);
        $this->assertMoney(182624.03, $begin, 'begin', 0.05);
        $this->assertMoney(200602.51, $end, 'end', 0.05);
    }

    public function test_when_timing_type_and_interval_are_left_out_the_defaults_are_end_normal_monthly(): void
    {
        $explicit = $this->loan();
        $defaults = \App\Services\LoanEngine::generate([
            'principal' => 1000000, 'annual_rate' => 0.18, 'term_months' => 24, 'disbursement_date' => '2026-01-01',
        ]);

        $this->assertSame($explicit['schedule'], $defaults['schedule']);
    }

    public function test_a_higher_rate_or_a_longer_term_means_more_interest(): void
    {
        $base = $this->loan()['summary']['total_interest'];

        $this->assertGreaterThan($base, $this->loan(['annual_rate' => 0.25])['summary']['total_interest']);
        $this->assertGreaterThan($base, $this->loan(['term_months' => 36])['summary']['total_interest']);
        $this->assertLessThan($base, $this->loan(['annual_rate' => 0.10])['summary']['total_interest']);
    }

    public function test_a_loan_with_no_interest_repays_equal_slices(): void
    {
        $result   = $this->loan(['annual_rate' => 0, 'term_months' => 12]);
        $payments = $this->payments($result);

        $this->assertMoney(0, $result['summary']['total_interest']);
        $this->assertMoney(83333.33, $payments[0]['installment']);
        $this->assertSame(0.0, (float) end($payments)['closing_balance']);
    }

    public function test_a_one_month_loan_is_repaid_in_a_single_payment(): void
    {
        $result   = $this->loan(['term_months' => 1]);
        $payments = $this->payments($result);

        $this->assertCount(1, $payments);
        $this->assertMoney(1000000, $payments[0]['principal']);
        $this->assertMoney(15500, $payments[0]['interest']);
        $this->assertSame(0.0, (float) $payments[0]['closing_balance']);
    }

    public function test_the_parameters_that_describe_the_loan_are_returned(): void
    {
        $params = $this->loan(['term_months' => 12])['params'];

        $this->assertSame(12, $params['total_periods']);
        $this->assertSame(1, $params['months_per_period']);
        $this->assertSame(360, $params['day_count_basis']);
        $this->assertFalse($params['is_expanded']);
        $this->assertFalse($params['is_variable']);
        $this->assertFalse($params['is_stepped']);
    }

    public function test_all_money_amounts_are_rounded_to_two_decimals(): void
    {
        foreach ($this->rows($this->loan(['term_months' => 36, 'annual_rate' => 0.2375, 'principal' => 987654.321])) as $row) {
            foreach (['opening_balance', 'interest', 'principal', 'installment', 'closing_balance', 'monthly_interest'] as $field) {
                $this->assertEqualsWithDelta(round($row[$field], 2), $row[$field], 1e-9, "{$field} on {$row['date']}");
            }
        }
    }
}
