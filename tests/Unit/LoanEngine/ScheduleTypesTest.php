<?php

namespace Tests\Unit\LoanEngine;

use App\Services\LoanEngine;
use Carbon\Carbon;
use PHPUnit\Framework\TestCase;
use Tests\Concerns\BuildsLoans;

// ══════════════════════════════════════════════════════════════════
//  FinVero NBFS — LoanEngine: the 8 schedule types
//  Location: tests/Unit/LoanEngine/ScheduleTypesTest.php
//  normal · variable · step_up · step_down · grace_no_cap · grace_cap
//  · step_up_grace · step_down_grace   (monthly loans, 12 or 24 months)
// ══════════════════════════════════════════════════════════════════
class ScheduleTypesTest extends TestCase
{
    use BuildsLoans;

    // ── Variable: fixed principal slice, interest falls with the balance ──────

    public function test_variable_repays_the_same_principal_slice_every_month(): void
    {
        $payments = $this->payments($this->loan(['schedule_type' => 'variable', 'term_months' => 12]));

        foreach (array_slice($payments, 0, 11) as $row) {
            $this->assertMoney(83333.33, $row['principal'], $row['date']);   // 1,000,000 ÷ 12
        }
        $this->assertMoney(83333.37, $payments[11]['principal'], 'the last slice absorbs the rounding');
    }

    public function test_variable_installment_is_the_principal_slice_plus_that_months_interest(): void
    {
        $payments = $this->payments($this->loan(['schedule_type' => 'variable', 'term_months' => 12]));

        $this->assertMoney(98833.33, $payments[0]['installment']);          // 83,333.33 + 15,500
        $this->assertMoney(96166.66, $payments[1]['installment']);          // 83,333.33 + 12,833.33
        foreach ($payments as $row) {
            $days = Carbon::parse($row['date'])->subMonth()->daysInMonth;
            $this->assertMoney(round($row['opening_balance'] * 0.18 * $days / 360, 2), $row['interest'], $row['date']);
            $this->assertMoney($row['principal'] + $row['interest'], $row['installment'], $row['date']);
        }
    }

    public function test_variable_ends_at_zero_and_costs_less_interest_than_a_normal_loan(): void
    {
        $variable = $this->loan(['schedule_type' => 'variable']);
        $normal   = $this->loan(['schedule_type' => 'normal']);
        $rows     = $this->rows($variable);

        $this->assertSame(0.0, (float) end($rows)['closing_balance']);
        $this->assertLessThan($normal['summary']['total_interest'], $variable['summary']['total_interest']);
        $this->assertTrue($variable['params']['is_variable']);
    }

    public function test_variable_with_grace_pays_interest_only_then_slices_the_remaining_months(): void
    {
        $payments = $this->payments($this->loan(['schedule_type' => 'variable', 'term_months' => 12, 'grace_months' => 3]));

        foreach (array_slice($payments, 0, 3) as $row) {
            $this->assertTrue($row['is_grace'], $row['date']);
            $this->assertMoney(0, $row['principal'], $row['date']);
            $this->assertMoney($row['interest'], $row['installment'], $row['date']);
            $this->assertMoney(1000000, $row['closing_balance'], $row['date']);
        }
        $this->assertFalse($payments[3]['is_grace']);
        $this->assertMoney(111111.11, $payments[3]['principal']);            // 1,000,000 ÷ 9 months left
        $this->assertSame(0.0, (float) end($payments)['closing_balance']);
    }

    // ── Step up / step down: the INSTALLMENT steps, never the interest rate ───

    public function test_step_up_raises_the_installment_by_the_step_percent_every_six_months(): void
    {
        $payments = $this->payments($this->loan(['schedule_type' => 'step_up', 'step_pct' => 0.10, 'step_interval' => 'semi_annual']));
        $first    = $payments[0]['installment'];

        $this->assertMoney(43583.27, $first);
        foreach (range(0, 5) as $i) {
            $this->assertMoney($first, $payments[$i]['installment'], "payment " . ($i + 1));
            $this->assertMoney($first * 1.10, $payments[$i + 6]['installment'], "payment " . ($i + 7), 0.02);
            $this->assertMoney($first * 1.21, $payments[$i + 12]['installment'], "payment " . ($i + 13), 0.03);
        }
    }

    public function test_step_down_lowers_the_installment_by_the_step_percent_every_year(): void
    {
        $payments = $this->payments($this->loan(['schedule_type' => 'step_down', 'step_pct' => 0.10, 'step_interval' => 'annual']));
        $first    = $payments[0]['installment'];

        $this->assertMoney(52408.88, $first);
        foreach (range(0, 10) as $i) {
            $this->assertMoney($first, $payments[$i]['installment'], "payment " . ($i + 1));
        }
        foreach (range(12, 22) as $i) {
            $this->assertMoney($first * 0.90, $payments[$i]['installment'], "payment " . ($i + 1), 0.02);
        }
    }

    public function test_stepping_changes_the_installment_not_the_interest_rate(): void
    {
        foreach (['step_up', 'step_down'] as $type) {
            foreach ($this->rows($this->loan(['schedule_type' => $type, 'step_pct' => 0.10, 'step_interval' => 'semi_annual'])) as $row) {
                if ($row['row_type'] === 'payment') {
                    $this->assertEqualsWithDelta(0.18, $row['annual_rate_raw'], 1e-12, "{$type} {$row['date']}");
                }
            }
        }
    }

    public function test_step_up_costs_more_interest_and_step_down_less_than_a_normal_loan(): void
    {
        $normal = $this->loan()['summary']['total_interest'];
        $up     = $this->loan(['schedule_type' => 'step_up', 'step_pct' => 0.10, 'step_interval' => 'semi_annual']);
        $down   = $this->loan(['schedule_type' => 'step_down', 'step_pct' => 0.10, 'step_interval' => 'semi_annual']);

        $this->assertGreaterThan($normal, $up['summary']['total_interest']);
        $this->assertLessThan($normal, $down['summary']['total_interest']);
        $this->assertTrue($up['params']['is_stepped']);
    }

    public function test_step_schedules_repay_the_whole_loan(): void
    {
        foreach (['step_up', 'step_down'] as $type) {
            $result = $this->loan(['schedule_type' => $type, 'step_pct' => 0.07, 'step_interval' => 'annual', 'term_months' => 36]);
            $rows   = $this->rows($result);

            $this->assertMoney(1000000, $this->sum($this->payments($result), 'principal'), $type, 0.05);
            $this->assertSame(0.0, (float) end($rows)['closing_balance'], $type);
        }
    }

    public function test_step_with_no_percent_behaves_like_a_normal_loan(): void
    {
        $stepped = $this->loan(['schedule_type' => 'step_up', 'step_pct' => 0]);
        $normal  = $this->loan();

        $this->assertMoney($normal['summary']['total_interest'], $stepped['summary']['total_interest'], '', 0.05);
    }

    // ── Grace without capitalising: interest paid, principal waits ────────────

    public function test_grace_no_cap_pays_interest_only_during_grace(): void
    {
        $payments = $this->payments($this->loan(['schedule_type' => 'grace_no_cap', 'grace_months' => 3, 'term_months' => 12]));

        foreach (array_slice($payments, 0, 3) as $row) {
            $this->assertTrue($row['is_grace'], $row['date']);
            $this->assertMoney(0, $row['principal'], $row['date']);
            $this->assertMoney($row['interest'], $row['installment'], $row['date']);
            $this->assertMoney(1000000, $row['closing_balance'], $row['date']);
        }
        $this->assertMoney(15500, $payments[0]['interest']);
        $this->assertMoney(14000, $payments[1]['interest']);
    }

    public function test_grace_no_cap_starts_repaying_principal_after_the_grace_period(): void
    {
        $result   = $this->loan(['schedule_type' => 'grace_no_cap', 'grace_months' => 3, 'term_months' => 12]);
        $payments = $this->payments($result);

        $this->assertFalse($payments[3]['is_grace']);
        $this->assertGreaterThan(0, $payments[3]['principal']);
        $this->assertMoney(104756.91, $payments[3]['principal']);
        $this->assertMoney(1000000, $this->sum($payments, 'principal'), '', 0.05);
        $this->assertSame(0.0, (float) end($payments)['closing_balance']);
        $this->assertSame(3, $result['params']['grace_periods']);
        $this->assertSame(9, $result['params']['amort_periods']);
    }

    // ── Grace with capitalising: interest is added to the balance ─────────────

    public function test_grace_cap_pays_nothing_and_adds_the_interest_to_the_balance(): void
    {
        $payments = $this->payments($this->loan(['schedule_type' => 'grace_cap', 'grace_months' => 3, 'term_months' => 12]));
        $balance  = 1000000.0;

        foreach (array_slice($payments, 0, 3) as $row) {
            $balance += $row['interest'];

            $this->assertTrue($row['is_grace'], $row['date']);
            $this->assertMoney(0, $row['installment'], $row['date']);
            $this->assertMoney(0, $row['principal'], $row['date']);
            $this->assertMoney($balance, $row['closing_balance'], $row['date'], 0.03);
        }
        $this->assertMoney(1015500.00, $payments[0]['closing_balance']);
        $this->assertMoney(1029717.00, $payments[1]['closing_balance']);     // 1,015,500 × (1 + 18 % × 28 ÷ 360)
    }

    public function test_grace_cap_then_repays_the_principal_plus_the_capitalised_interest(): void
    {
        $result   = $this->loan(['schedule_type' => 'grace_cap', 'grace_months' => 3, 'term_months' => 12]);
        $payments = $this->payments($result);
        $startOfRepayment = $payments[3]['opening_balance'];

        $this->assertGreaterThan(1000000, $startOfRepayment);
        $this->assertMoney($startOfRepayment, $this->sum($payments, 'principal'), '', 0.05);
        $this->assertSame(0.0, (float) end($payments)['closing_balance']);
    }

    public function test_grace_cap_on_monthly_loans_counts_the_capitalised_interest_in_total_interest(): void
    {
        $result = $this->loan(['schedule_type' => 'grace_cap', 'grace_months' => 3, 'term_months' => 12]);

        $this->assertMoney($this->sum($this->payments($result), 'monthly_interest'), $result['summary']['total_interest'], '', 0.05);
        $this->assertMoney(1000000 + $result['summary']['total_interest'], $result['summary']['total_installments'], '', 0.05);
    }

    // ── Grace + steps ─────────────────────────────────────────────────────────

    public function test_step_up_grace_capitalises_first_then_steps_the_installment_up(): void
    {
        $payments = $this->payments($this->loan([
            'schedule_type' => 'step_up_grace', 'grace_months' => 6, 'step_pct' => 0.10, 'step_interval' => 'semi_annual', 'term_months' => 24,
        ]));

        foreach (array_slice($payments, 0, 6) as $row) {
            $this->assertMoney(0, $row['installment'], $row['date']);
        }
        $first = $payments[6]['installment'];                                // first repayment month
        foreach (range(6, 11) as $i) {
            $this->assertMoney($first, $payments[$i]['installment'], 'payment ' . ($i + 1));
        }
        $this->assertMoney($first * 1.10, $payments[12]['installment'], 'after the first step', 0.02);
        $this->assertSame(0.0, (float) end($payments)['closing_balance']);
    }

    public function test_step_down_grace_capitalises_first_then_steps_the_installment_down(): void
    {
        $payments = $this->payments($this->loan([
            'schedule_type' => 'step_down_grace', 'grace_months' => 6, 'step_pct' => 0.10, 'step_interval' => 'semi_annual', 'term_months' => 24,
        ]));

        foreach (array_slice($payments, 0, 6) as $row) {
            $this->assertMoney(0, $row['installment'], $row['date']);
        }
        $first = $payments[6]['installment'];
        $this->assertMoney($first * 0.90, $payments[12]['installment'], 'after the first step', 0.02);
        $this->assertSame(0.0, (float) end($payments)['closing_balance']);
    }

    // Round 2 (the user's decision): Vero's "grace + step-up / step-down without capitalization" — the grace interest is
    // paid in cash (as grace_no_cap) and the principal is then repaid with stepped installments (as step_up_grace on the
    // amount lent, not on a capitalised balance). Example: 1,000,000 at 18 %, January's grace interest
    // 1,000,000 × 18 % × 31 ÷ 360 = 15,500 paid, the balance stays 1,000,000 until July.

    public function test_step_up_grace_without_capitalising_pays_the_grace_interest_then_steps_the_installment_up(): void
    {
        $result   = $this->loan([
            'schedule_type' => 'step_up_grace_no_cap', 'grace_months' => 6, 'step_pct' => 0.10, 'step_interval' => 'semi_annual', 'term_months' => 24,
        ]);
        $payments = $this->payments($result);

        foreach (array_slice($payments, 0, 6) as $row) {
            $this->assertTrue($row['is_grace'], $row['date']);
            $this->assertMoney($row['interest'], $row['installment'], $row['date']);          // interest only, paid
            $this->assertMoney(1000000, $row['closing_balance'], $row['date']);                // nothing added to the balance
        }
        $this->assertMoney(15500, $payments[0]['installment']);
        $first = $payments[6]['installment'];
        foreach (range(6, 11) as $i) {
            $this->assertMoney($first, $payments[$i]['installment'], 'payment ' . ($i + 1));
        }
        $this->assertMoney($first * 1.10, $payments[12]['installment'], 'after the first step', 0.02);
        $this->assertMoney(1000000, $this->sum($payments, 'principal'), 'the amount lent, no capitalised interest', 0.05);
        $this->assertSame(0.0, (float) end($payments)['closing_balance']);
        $this->assertTrue(LoanEngine::takesGrace('step_up_grace_no_cap'));
    }

    public function test_step_down_grace_without_capitalising_pays_the_grace_interest_then_steps_the_installment_down(): void
    {
        $payments = $this->payments($this->loan([
            'schedule_type' => 'step_down_grace_no_cap', 'grace_months' => 6, 'step_pct' => 0.10, 'step_interval' => 'semi_annual', 'term_months' => 24,
        ]));

        $this->assertMoney(15500, $payments[0]['installment'], 'January\'s interest, paid');
        $this->assertMoney(1000000, $payments[5]['closing_balance']);
        $first = $payments[6]['installment'];
        $this->assertMoney($first * 0.90, $payments[12]['installment'], 'after the first step', 0.02);
        $this->assertMoney(1000000, $this->sum($payments, 'principal'), '', 0.05);
        $this->assertSame(0.0, (float) end($payments)['closing_balance']);
    }

    public function test_the_grace_variants_cost_more_than_the_same_loan_without_grace(): void
    {
        $normal = $this->loan()['summary']['total_interest'];

        foreach (['grace_no_cap', 'grace_cap'] as $type) {
            $this->assertGreaterThan($normal, $this->loan(['schedule_type' => $type, 'grace_months' => 6])['summary']['total_interest'], $type);
        }
    }
}
