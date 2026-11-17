<?php

namespace Tests\Unit\Support;

use App\Support\SalaryGrossUp;
use PHPUnit\Framework\TestCase;

// ══════════════════════════════════════════════════════════════════
//  FinVero NBFS — gross salary from the net salary
//  Location: tests/Unit/Support/SalaryGrossUpTest.php
//
//  Rule (Vero's, decided in phase 4): the salary tax and the social insurance are deducted from the gross,
//  so gross = net ÷ (1 − tax − social insurance), and the gross less the deductions is the net.
// ══════════════════════════════════════════════════════════════════
class SalaryGrossUpTest extends TestCase
{
    public function test_the_gross_leaves_exactly_the_net_after_the_deductions(): void
    {
        // Net 10,000, tax 20 %, social insurance 10 % → gross 14,285.71; tax 2,857.14; social insurance 1,428.57.
        $gross = 10000 * SalaryGrossUp::multiplier(20, 10);

        $this->assertEqualsWithDelta(14285.71, $gross, 0.005);
        $this->assertEqualsWithDelta(10000, $gross - $gross * 0.20 - $gross * 0.10, 1e-9);
    }

    public function test_no_rates_means_the_gross_is_the_net(): void
    {
        $this->assertSame(1.0, SalaryGrossUp::multiplier(0, 0));
    }

    public function test_rates_below_100_percent_together_are_accepted(): void
    {
        $this->assertNull(SalaryGrossUp::invalidRatesMessage(10, 20));
        $this->assertNull(SalaryGrossUp::invalidRatesMessage('59.99', '40'));
        $this->assertNull(SalaryGrossUp::invalidRatesMessage(null, null));   // nothing entered = 0 %
    }

    public function test_rates_that_take_the_whole_gross_or_are_negative_are_refused(): void
    {
        $this->assertNotNull(SalaryGrossUp::invalidRatesMessage(60, 40));
        $this->assertNotNull(SalaryGrossUp::invalidRatesMessage(80, 30));
        $this->assertNotNull(SalaryGrossUp::invalidRatesMessage(-5, 10));
        $this->assertStringContainsString('(Manager)', SalaryGrossUp::invalidRatesMessage(70, 30, 'Manager'));
    }
}
