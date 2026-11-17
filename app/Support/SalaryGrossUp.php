<?php

namespace App\Support;

// ══════════════════════════════════════════════════════════════════
//  FinVero NBFS — gross salary from the net salary
//  Location: app/Support/SalaryGrossUp.php
//
//  The employee receives the net; the salary tax and the social insurance are deducted from the gross:
//    gross = net ÷ (1 − tax − social insurance),  tax = gross × tax,  social insurance = gross × social insurance.
//  Net 10,000, tax 20%, social insurance 10% → gross 10,000 ÷ 0.7 = 14,285.71,
//  tax 2,857.14, social insurance 1,428.57, and 14,285.71 − 2,857.14 − 1,428.57 = 10,000.
//  The same rule as Vero (Study::calculateManpowerResult).
// ══════════════════════════════════════════════════════════════════
final class SalaryGrossUp
{
    /** Gross ÷ net for rates in percent (20 = 20%). Call invalidRatesMessage() first: the rates must leave something to divide by. */
    public static function multiplier(float $taxPct, float $socialInsurancePct): float
    {
        return 1 / (1 - $taxPct / 100 - $socialInsurancePct / 100);
    }

    /** The refusal message when the rates cannot be used (a negative rate, or tax + social insurance ≥ 100%), else null. */
    public static function invalidRatesMessage(mixed $taxPct, mixed $socialInsurancePct, string $title = ''): ?string
    {
        $tax = (float) $taxPct;
        $socialInsurance = (float) $socialInsurancePct;
        if ($tax >= 0 && $socialInsurance >= 0 && $tax + $socialInsurance < 100) {
            return null;
        }

        return 'Salary tax and social insurance must each be at least 0% and together less than 100%'
            . ($title !== '' ? " ({$title})" : '') . '.';
    }
}
