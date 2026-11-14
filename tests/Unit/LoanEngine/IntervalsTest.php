<?php

namespace Tests\Unit\LoanEngine;

use PHPUnit\Framework\TestCase;
use Tests\Concerns\BuildsLoans;

// ══════════════════════════════════════════════════════════════════
//  FinVero NBFS — LoanEngine: monthly, quarterly and semi-annual loans
//  Location: tests/Unit/LoanEngine/IntervalsTest.php
//
//  Quarterly / semi-annual loans are shown one row per calendar month:
//  "accrual" rows (interest building up, nothing paid) and one "payment"
//  row at the end of each period.
//
//  WHERE THE CASH INTEREST SITS (important — see the project notes):
//    monthly loans            → payment row, field `interest`        (`interest_payment` = 0)
//    quarterly / semi-annual  → payment row, field `interest_payment` (`interest` = 0)
//    the month-by-month slice → field `monthly_interest`, on every row
// ══════════════════════════════════════════════════════════════════
class IntervalsTest extends TestCase
{
    use BuildsLoans;

    // ── Row layout ────────────────────────────────────────────────────────────

    public function test_quarterly_loan_has_one_payment_and_two_accrual_rows_per_quarter(): void
    {
        $result = $this->loan(['installment_interval' => 'quarterly', 'term_months' => 12]);

        $this->assertCount(13, $this->rows($result));                       // disbursement + 12 months
        $this->assertCount(4, $this->payments($result));
        $this->assertCount(8, $this->accruals($result));
        $this->assertTrue($result['params']['is_expanded']);
        $this->assertSame(3, $result['params']['months_per_period']);
    }

    public function test_quarterly_payments_fall_every_third_month(): void
    {
        $dates = array_column($this->payments($this->loan(['installment_interval' => 'quarterly', 'term_months' => 12])), 'date');

        $this->assertSame(['2026-04-01', '2026-07-01', '2026-10-01', '2027-01-01'], $dates);
    }

    public function test_semi_annual_loan_has_one_payment_and_five_accrual_rows_per_half_year(): void
    {
        $result = $this->loan(['installment_interval' => 'semi_annual', 'term_months' => 12]);

        $this->assertCount(2, $this->payments($result));
        $this->assertCount(10, $this->accruals($result));
        $this->assertSame(['2026-07-01', '2027-01-01'], array_column($this->payments($result), 'date'));
        $this->assertSame(6, $result['params']['months_per_period']);
    }

    public function test_every_calendar_month_has_exactly_one_row_and_numbering_is_continuous(): void
    {
        $rows = $this->rows($this->loan(['installment_interval' => 'quarterly', 'term_months' => 12]));

        foreach (array_slice($rows, 1) as $i => $row) {
            $this->assertSame($i + 1, $row['month_num']);
            $this->assertSame(intdiv($i, 3) + 1, $row['period']);
        }
    }

    public function test_a_term_that_is_not_a_whole_number_of_periods_is_rounded_up(): void
    {
        $result = $this->loan(['installment_interval' => 'quarterly', 'term_months' => 10]);

        $this->assertSame(4, $result['params']['total_periods']);           // 10 months → 4 quarters = 12 months
        $this->assertCount(4, $this->payments($result));
    }

    // ── Which field carries the cash interest ─────────────────────────────────

    public function test_on_monthly_loans_cash_interest_is_in_interest_and_interest_payment_is_zero(): void
    {
        foreach ($this->payments($this->loan()) as $row) {
            $this->assertGreaterThan(0, $row['interest'], $row['date']);
            $this->assertSame(0.0, (float) $row['interest_payment'], $row['date']);
        }
    }

    public function test_on_quarterly_and_semi_annual_loans_cash_interest_is_in_interest_payment_and_interest_is_zero(): void
    {
        foreach (['quarterly', 'semi_annual'] as $interval) {
            foreach ($this->payments($this->loan(['installment_interval' => $interval])) as $row) {
                $this->assertGreaterThan(0, $row['interest_payment'], "{$interval} {$row['date']}");
                $this->assertSame(0.0, (float) $row['interest'], "{$interval} {$row['date']}");
            }
        }
    }

    public function test_accrual_rows_pay_nothing(): void
    {
        foreach (['quarterly', 'semi_annual'] as $interval) {
            foreach ($this->accruals($this->loan(['installment_interval' => $interval])) as $row) {
                $this->assertSame(0.0, (float) $row['interest_payment'], $row['date']);
                $this->assertSame(0.0, (float) $row['interest'], $row['date']);
                $this->assertSame(0.0, (float) $row['principal'], $row['date']);
                $this->assertSame(0.0, (float) $row['installment'], $row['date']);
                $this->assertGreaterThan(0, $row['monthly_interest'], $row['date']);
                $this->assertMoney($row['opening_balance'], $row['closing_balance'], $row['date']);
            }
        }
    }

    // ── The amounts ───────────────────────────────────────────────────────────

    public function test_first_quarterly_payment_covers_90_days_of_interest(): void
    {
        $first = $this->payments($this->loan(['installment_interval' => 'quarterly', 'term_months' => 12]))[0];

        $this->assertMoney(45000.00, $first['interest_payment']);           // Jan 31 + Feb 28 + Mar 31 = 90 days → 1,000,000 × 18 % × 90 ÷ 360
        $this->assertMoney($first['principal'] + 45000.00, $first['installment']);
    }

    public function test_first_semi_annual_payment_covers_181_days_of_interest(): void
    {
        $first = $this->payments($this->loan(['installment_interval' => 'semi_annual', 'term_months' => 12]))[0];

        $this->assertMoney(90500.00, $first['interest_payment']);           // Jan–Jun = 181 days
    }

    public function test_the_monthly_slices_add_up_exactly_to_the_cash_interest_of_the_period(): void
    {
        foreach (['quarterly', 'semi_annual'] as $interval) {
            $months = $interval === 'quarterly' ? 3 : 6;
            $rows   = $this->rows($this->loan(['installment_interval' => $interval, 'term_months' => 24]));

            foreach (array_chunk(array_slice($rows, 1), $months) as $period) {
                $payment = end($period);
                $this->assertMoney($payment['interest_payment'], $this->sum($period, 'monthly_interest'), "{$interval} period {$payment['period']}", 0.005);
            }
        }
    }

    public function test_the_quarterly_slices_of_the_first_quarter(): void
    {
        $rows = $this->rows($this->loan(['installment_interval' => 'quarterly', 'term_months' => 12]));

        $this->assertMoney(15500.00, $rows[1]['monthly_interest']);         // January, 31 days
        $this->assertMoney(14000.00, $rows[2]['monthly_interest']);         // February, 28 days
        $this->assertMoney(15500.00, $rows[3]['monthly_interest']);         // March, 31 days
    }

    public function test_accrued_interest_receivable_builds_up_and_clears_to_zero_on_every_payment(): void
    {
        foreach (['quarterly', 'semi_annual'] as $interval) {
            $accrued = 0.0;
            foreach (array_slice($this->rows($this->loan(['installment_interval' => $interval, 'term_months' => 24])), 1) as $row) {
                $accrued += $row['monthly_interest'] - $row['interest_payment'];

                if ($row['row_type'] === 'payment') {
                    $this->assertEqualsWithDelta(0.0, $accrued, 0.005, "{$interval} {$row['date']}");
                    $accrued = 0.0;
                } else {
                    $this->assertGreaterThan(0, $accrued, "{$interval} {$row['date']}");
                }
            }
        }
    }

    public function test_installment_is_principal_plus_cash_interest_on_every_interval(): void
    {
        foreach (['monthly', 'quarterly', 'semi_annual'] as $interval) {
            foreach ($this->payments($this->loan(['installment_interval' => $interval])) as $row) {
                $this->assertMoney($row['principal'] + $this->cashInterest($row, $interval), $row['installment'], "{$interval} {$row['date']}");
            }
        }
    }

    public function test_every_interval_repays_the_loan_in_full(): void
    {
        foreach (['monthly', 'quarterly', 'semi_annual'] as $interval) {
            $result = $this->loan(['installment_interval' => $interval]);
            $rows   = $this->rows($result);

            $this->assertSame(0.0, (float) end($rows)['closing_balance'], $interval);
            $this->assertMoney(1000000, $this->sum($this->payments($result), 'principal'), $interval, 0.05);
        }
    }

    public function test_the_summary_total_interest_equals_the_cash_interest_paid(): void
    {
        foreach (['monthly', 'quarterly', 'semi_annual'] as $interval) {
            $result = $this->loan(['installment_interval' => $interval]);
            $cash   = array_sum(array_map(fn ($r) => $this->cashInterest($r, $interval), $this->payments($result)));

            $this->assertMoney($cash, $result['summary']['total_interest'], $interval, 0.05);
        }
    }

    public function test_paying_less_often_costs_more_interest(): void
    {
        $monthly   = $this->loan(['installment_interval' => 'monthly'])['summary']['total_interest'];
        $quarterly = $this->loan(['installment_interval' => 'quarterly'])['summary']['total_interest'];
        $semi      = $this->loan(['installment_interval' => 'semi_annual'])['summary']['total_interest'];

        $this->assertLessThan($quarterly, $monthly);
        $this->assertLessThan($semi, $quarterly);
    }

    public function test_step_interval_counts_payments_on_a_quarterly_loan(): void
    {
        // semi-annual step on a quarterly loan = the installment changes every 2nd payment
        $payments = $this->payments($this->loan([
            'installment_interval' => 'quarterly', 'schedule_type' => 'step_up', 'step_pct' => 0.10, 'step_interval' => 'semi_annual', 'term_months' => 24,
        ]));

        $this->assertMoney($payments[0]['installment'], $payments[1]['installment']);
        $this->assertMoney($payments[0]['installment'] * 1.10, $payments[2]['installment'], '', 0.02);
        $this->assertMoney($payments[2]['installment'], $payments[3]['installment']);
        $this->assertMoney($payments[0]['installment'] * 1.21, $payments[4]['installment'], '', 0.03);
    }
}
