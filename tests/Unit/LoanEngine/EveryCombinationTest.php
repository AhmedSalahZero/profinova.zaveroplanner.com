<?php

namespace Tests\Unit\LoanEngine;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Concerns\BuildsLoans;

// ══════════════════════════════════════════════════════════════════
//  FinVero NBFS — LoanEngine: rules that must hold for EVERY loan
//  Location: tests/Unit/LoanEngine/EveryCombinationTest.php
//
//  8 schedule types × 3 payment intervals × 2 payment timings × 2 terms
//  = 96 different loans. Each of the rules below is checked on all 96.
//  If someone changes the engine and breaks one combination, the name of
//  that exact loan (e.g. "grace_cap/quarterly/end/36m") is shown.
// ══════════════════════════════════════════════════════════════════
class EveryCombinationTest extends TestCase
{
    use BuildsLoans;

    public static function everyLoan(): array
    {
        $sets = [];
        foreach ([12, 36] as $term) {
            foreach (self::scheduleTypes() as $type) {
                foreach (['monthly', 'quarterly', 'semi_annual'] as $interval) {
                    foreach (['end', 'begin'] as $timing) {
                        $sets["{$type}/{$interval}/{$timing}/{$term}m"] = [$type, $interval, $timing, $term];
                    }
                }
            }
        }

        return $sets;
    }

    private function build(string $type, string $interval, string $timing, int $term): array
    {
        return $this->loan(array_merge($this->optionsFor($type), [
            'installment_interval' => $interval, 'payment_timing' => $timing, 'term_months' => $term,
        ]));
    }

    #[DataProvider('everyLoan')]
    public function test_the_loan_is_fully_repaid_the_last_balance_is_exactly_zero(string $type, string $interval, string $timing, int $term): void
    {
        $rows = $this->rows($this->build($type, $interval, $timing, $term));

        $this->assertSame(0.0, (float) end($rows)['closing_balance']);
        $this->assertCount(1, array_filter($rows, fn ($r) => $r['is_last']));
        $this->assertTrue(end($rows)['is_last']);
    }

    #[DataProvider('everyLoan')]
    public function test_the_schedule_starts_with_one_disbursement_row(string $type, string $interval, string $timing, int $term): void
    {
        $rows = $this->rows($this->build($type, $interval, $timing, $term));

        $this->assertSame('disbursement', $rows[0]['row_type']);
        $this->assertCount(1, array_filter($rows, fn ($r) => $r['row_type'] === 'disbursement'));
        $this->assertMoney(1000000, $rows[0]['closing_balance']);
    }

    #[DataProvider('everyLoan')]
    public function test_the_balance_is_never_negative(string $type, string $interval, string $timing, int $term): void
    {
        foreach ($this->rows($this->build($type, $interval, $timing, $term)) as $row) {
            $this->assertGreaterThanOrEqual(-0.001, $row['closing_balance'], $row['date']);
            $this->assertGreaterThanOrEqual(-0.001, $row['opening_balance'], $row['date']);
        }
    }

    #[DataProvider('everyLoan')]
    public function test_each_rows_opening_balance_is_the_previous_rows_closing_balance(string $type, string $interval, string $timing, int $term): void
    {
        $check = function () use ($type, $interval, $timing, $term) {
            $rows = $this->rows($this->build($type, $interval, $timing, $term));
            foreach (array_slice($rows, 1) as $i => $row) {
                $this->assertMoney($rows[$i]['closing_balance'], $row['opening_balance'], $row['date'], 0.011);
            }
        };

        $check();
    }

    #[DataProvider('everyLoan')]
    public function test_installment_is_principal_plus_cash_interest_on_every_payment(string $type, string $interval, string $timing, int $term): void
    {
        foreach ($this->payments($this->build($type, $interval, $timing, $term)) as $row) {
            if ($row['is_grace'] && $row['installment'] == 0.0) {
                continue;                                                   // capitalised grace: nothing is paid
            }
            $this->assertMoney($row['principal'] + $this->cashInterest($row, $interval), $row['installment'], $row['date']);
        }
    }

    #[DataProvider('everyLoan')]
    public function test_principal_repaid_equals_the_balance_when_repayment_starts(string $type, string $interval, string $timing, int $term): void
    {
        $result = $this->build($type, $interval, $timing, $term);
        $repaying = array_values(array_filter($this->payments($result), fn ($r) => $r['principal'] > 0));

        // = the amount lent, or the amount lent plus the interest added during a capitalised grace period
        $this->assertMoney($repaying[0]['opening_balance'], $this->sum($this->payments($result), 'principal'), '', 0.05);
        $this->assertGreaterThanOrEqual(1000000 - 0.05, $repaying[0]['opening_balance']);
    }

    #[DataProvider('everyLoan')]
    public function test_the_summary_installments_equal_the_installments_paid(string $type, string $interval, string $timing, int $term): void
    {
        $result = $this->build($type, $interval, $timing, $term);

        $this->assertMoney($this->sum($this->payments($result), 'installment'), $result['summary']['total_installments'], '', 0.05);
    }

    #[DataProvider('everyLoan')]
    public function test_the_summary_interest_equals_all_the_interest_earned_month_by_month(string $type, string $interval, string $timing, int $term): void
    {
        $check = function () use ($type, $interval, $timing, $term) {
            $result = $this->build($type, $interval, $timing, $term);
            $earned = $this->sum(array_slice($this->rows($result), 1), 'monthly_interest');

            $this->assertMoney($earned, $result['summary']['total_interest'], '', 0.05);
        };

        $check();
    }

    #[DataProvider('everyLoan')]
    public function test_cash_interest_is_never_negative_and_sits_in_the_right_field(string $type, string $interval, string $timing, int $term): void
    {
        foreach ($this->payments($this->build($type, $interval, $timing, $term)) as $row) {
            $this->assertGreaterThanOrEqual(0.0, $this->cashInterest($row, $interval), $row['date']);
            $other = $interval === 'monthly' ? $row['interest_payment'] : $row['interest'];
            $this->assertSame(0.0, (float) $other, "the other interest field must stay 0 on {$row['date']}");
        }
    }

    #[DataProvider('everyLoan')]
    public function test_all_money_amounts_are_rounded_to_two_decimals(string $type, string $interval, string $timing, int $term): void
    {
        foreach ($this->rows($this->build($type, $interval, $timing, $term)) as $row) {
            foreach (['opening_balance', 'interest', 'interest_payment', 'monthly_interest', 'principal', 'installment', 'closing_balance'] as $field) {
                $this->assertEqualsWithDelta(round($row[$field], 2), $row[$field], 1e-9, "{$field} on {$row['date']}");
            }
        }
    }
}
