<?php

namespace Tests\Unit\LoanEngine;

use App\Services\LoanEngine;
use PHPUnit\Framework\TestCase;

// ══════════════════════════════════════════════════════════════════
//  FinVero NBFS — LoanEngine: only the grace loan types have a grace period (phase 4)
//  Location: tests/Unit/LoanEngine/NoGraceOnNormalLoansTest.php
//
//  A normal or step loan cannot have a grace period (the user's decision): a grace given with it is not used.
//  It used to solve the installments on the amount lent while the grace interest was added to the balance, so the
//  last installment paid it all: 1,000,000 at 22 % over 24 months with 3 months of grace → 57,967.32 × 20 and a
//  last installment of 140,492.26. The four grace types and the variable schedule keep their grace.
// ══════════════════════════════════════════════════════════════════
class NoGraceOnNormalLoansTest extends TestCase
{
    private function loan(string $type, int $grace): array
    {
        return LoanEngine::generate([
            'principal' => 1000000, 'annual_rate' => 0.22, 'term_months' => 24, 'grace_months' => $grace, 'disbursement_date' => '2026-01-01',
            'schedule_type' => $type, 'payment_timing' => 'end', 'installment_interval' => 'monthly',
            'step_pct' => 0.05, 'step_interval' => 'annual', 'corridor_changes' => [],
        ]);
    }

    public function test_a_normal_or_step_loan_is_the_same_with_or_without_a_grace(): void
    {
        foreach (['normal', 'step_up', 'step_down'] as $type) {
            $this->assertSame($this->loan($type, 0)['schedule'], $this->loan($type, 3)['schedule'], $type);
        }
        $last = array_values(array_filter($this->loan('normal', 3)['schedule'], fn ($r) => $r['row_type'] === 'payment'));
        $this->assertCount(24, $last);
        $this->assertEqualsWithDelta($last[0]['installment'], $last[23]['installment'], 1.0, 'no balloon at the end (it used to be 140,492.26)');
    }

    public function test_the_grace_types_and_the_variable_schedule_keep_their_grace(): void
    {
        foreach (['grace_no_cap', 'grace_cap', 'step_up_grace', 'step_down_grace', 'variable'] as $type) {
            $this->assertNotSame($this->loan($type, 0)['schedule'], $this->loan($type, 3)['schedule'], $type);
            $this->assertTrue(LoanEngine::takesGrace($type), $type);
        }
        $this->assertFalse(LoanEngine::takesGrace('normal'));
        $this->assertFalse(LoanEngine::takesGrace('STEP_UP'));
    }
}
