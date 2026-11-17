<?php

namespace App\Services;

use App\Http\Controllers\MicrofinanceProjectionController;
use Carbon\Carbon;

// ══════════════════════════════════════════════════════════════════
//  FinVero NBFS — the client loan of a microfinance product
//  Location: app/Services/MicrofinanceLoanSchedule.php
//
//  Vero's rule (MicrofinanceProductSalesProject::generateDecreasingRate + CalculateFixedLoanAtEndService), decided in
//  phase 4: the flat rate is all-in, the setup fee is part of it.
//   • The loan is paid in equal monthly installments at the end of each month, at a decreasing rate converted from a
//     flat rate over the whole tenor: (flat − setup fee) for the first "setup fee duration" months — the disbursement
//     month counts as the first — then the full flat rate on the balance left (the installment is set again).
//   • Interest = balance × rate ÷ 12 (30 days of a 360-day year, whatever the days of the month).
//   • The setup fee itself is booked by the pages at disbursement, in the place of that month's interest.
//
//  Example: 100,000 for 17 months at 26 % flat, fee 1 %, duration 12: the first 12 installments at the decreasing
//  equivalent of 25 % flat over 17 months, the last 5 at the equivalent of 26 % flat on the balance after the 12th.
//
//  Rows have LoanEngine's shape (row_type, date = the first of the payment month, opening_balance, interest, principal,
//  installment, closing_balance) so the pages, the reports and securitization read them as before. Amounts are not rounded
//  (as Vero); the pages round what they store.
// ══════════════════════════════════════════════════════════════════
final class MicrofinanceLoanSchedule
{
    /**
     * @param  float  $flatPct         flat rate in percent a year (26 = 26 %)
     * @param  float  $setupFeePct     setup fee in percent of the amount lent, part of the flat rate
     * @param  int    $setupFeeMonths  months (from the disbursement month) priced at flat − setup fee
     * @return list<array<string, mixed>> one disbursement row, then one payment row a month; [] without a loan
     */
    public static function client(float $principal, float $flatPct, float $setupFeePct, int $setupFeeMonths, int $tenor, Carbon $disbursementMonth): array
    {
        if ($principal <= 0 || $tenor < 1) {
            return [];
        }

        $start = $disbursementMonth->copy()->startOfMonth();
        $reducedRate = MicrofinanceProjectionController::flatToDecreasing($flatPct - $setupFeePct, $tenor);
        $fullRate = MicrofinanceProjectionController::flatToDecreasing($flatPct, $tenor);

        $rows = [[
            'row_type' => 'disbursement', 'period' => 0, 'date' => $start->format('Y-m-d'), 'days' => 0,
            'opening_balance' => 0.0, 'interest' => 0.0, 'principal' => 0.0, 'installment' => 0.0,
            'closing_balance' => $principal, 'annual_rate' => $setupFeeMonths > 0 ? $reducedRate : $fullRate, 'is_adjusted' => false,
        ]];

        $balance = $principal;
        $installment = 0.0;
        $rateOfPreviousRow = null;
        for ($period = 1; $period <= $tenor; $period++) {
            // the installment of month `period` carries the interest of the month before it
            $annualRate = $period <= $setupFeeMonths ? $reducedRate : $fullRate;
            if ($annualRate !== $rateOfPreviousRow) {
                $installment = self::installment($balance, $annualRate / 12, $tenor - $period + 1);
                $rateOfPreviousRow = $annualRate;
            }

            $interest = $balance * $annualRate / 12;
            $isLast = $period === $tenor;
            $principalPaid = $isLast ? $balance : $installment - $interest;
            // dated on the first of the payment month, as LoanEngine's rows
            $paymentDate = $start->copy()->addMonthsNoOverflow($period)->format('Y-m-d');

            $rows[] = [
                'row_type' => 'payment', 'period' => $period, 'date' => $paymentDate, 'days' => 30,
                'opening_balance' => $balance, 'interest' => $interest, 'principal' => $principalPaid,
                'installment' => $isLast ? $balance + $interest : $installment,
                'closing_balance' => $isLast ? 0.0 : $balance - $principalPaid, 'annual_rate' => $annualRate, 'is_adjusted' => false,
            ];
            $balance -= $principalPaid;
        }

        return $rows;
    }

    /** Totals of a schedule from client(), in the shape of LoanEngine's summary. */
    public static function summary(array $schedule): array
    {
        $payments = array_filter($schedule, fn (array $row): bool => $row['row_type'] === 'payment');

        return [
            'original_principal' => (float) ($schedule[0]['closing_balance'] ?? 0),
            'total_interest' => array_sum(array_column($payments, 'interest')),
            'total_principal_paid' => array_sum(array_column($payments, 'principal')),
            'total_principal' => array_sum(array_column($payments, 'principal')),
            'total_installments' => array_sum(array_column($payments, 'installment')),
            'total_paid' => array_sum(array_column($payments, 'installment')),
            'periods' => count($payments),
        ];
    }

    /** Equal installment that repays $balance over $periods at $periodRate a period. */
    private static function installment(float $balance, float $periodRate, int $periods): float
    {
        if (abs($periodRate) < 1e-15) {
            return $balance / $periods;
        }

        return $balance * $periodRate / (1 - pow(1 + $periodRate, -$periods));
    }
}
