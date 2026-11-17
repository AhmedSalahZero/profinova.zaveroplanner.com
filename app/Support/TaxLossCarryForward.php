<?php

namespace App\Support;

/**
 * Corporate tax year by year, with the losses carried forward (Income Tax Law 91/2005, article 29): a year's loss
 * is deducted from the profits of the five years after it, the oldest loss first, and what is left of it after
 * the fifth year is lost.
 *
 * Example at 22.5 %: 2026 loses 100, 2027 earns 300 → 2027 is taxed on 300 − 100 = 200, tax 45 (not 67.5).
 *
 * A study year is a calendar year (a study starting in July has a first tax year of six months). Vero has the same
 * rule (App\ReadyFunctions\TaxLossCarryForward).
 */
final class TaxLossCarryForward
{
    public const YEARS = 5;

    /**
     * @param  array<int, float>  $profitBeforeTaxByYear  calendar year => the year's profit before tax
     * @return array<int, float>  calendar year => the taxable profit after the losses of the five years before it
     */
    public static function taxableProfits(array $profitBeforeTaxByYear): array
    {
        ksort($profitBeforeTaxByYear);
        $losses = [];   // [year => loss still to deduct], oldest first
        $taxable = [];
        foreach ($profitBeforeTaxByYear as $year => $profit) {
            $losses = array_filter($losses, fn (float $loss, int $lossYear) => $loss > 0 && $year - $lossYear <= self::YEARS, ARRAY_FILTER_USE_BOTH);
            $profit = (float) $profit;
            if ($profit <= 0) {
                $taxable[$year] = 0.0;
                if ($profit < 0) {
                    $losses[$year] = -$profit;
                }

                continue;
            }
            foreach ($losses as $lossYear => $loss) {
                $used = min($loss, $profit);
                $losses[$lossYear] -= $used;
                $profit -= $used;
            }
            $taxable[$year] = $profit;
        }

        return $taxable;
    }

    /**
     * The tax of each month: the month's profit × (the year's tax ÷ the year's profit), so the months add up to the
     * year's tax. A year with no taxable profit has no tax in any month.
     *
     * @param  array<string, float>  $profitBeforeTaxByMonth  'YYYY-MM' => the month's profit before tax
     * @return array<string, float>  'YYYY-MM' => the month's tax
     */
    public static function monthlyTax(array $profitBeforeTaxByMonth, float $rate): array
    {
        $byYear = [];
        foreach ($profitBeforeTaxByMonth as $ym => $profit) {
            $year = (int) substr($ym, 0, 4);
            $byYear[$year] = ($byYear[$year] ?? 0.0) + (float) $profit;
        }
        $taxable = self::taxableProfits($byYear);

        $tax = [];
        foreach ($profitBeforeTaxByMonth as $ym => $profit) {
            $year = (int) substr($ym, 0, 4);
            $tax[$ym] = $byYear[$year] > 0 ? (float) $profit * $taxable[$year] * $rate / $byYear[$year] : 0.0;
        }

        return $tax;
    }
}
