<?php

namespace Tests\Concerns;

use App\Http\Controllers\MicrofinanceProjectionController;
use Carbon\Carbon;

// ══════════════════════════════════════════════════════════════════
//  FinVero NBFS — the client loan of a microfinance product, worked out by the tests on their own
//  Location: tests/Concerns/BuildsMicrofinanceLoans.php
//
//  Vero's rule (phase 4): the flat rate includes the setup fee. The flat rate is converted to a decreasing rate over the
//  whole tenor; the first $feeMonths installments are at the equivalent of (flat − fee), the rest at the full flat on the
//  balance left (the installment is set again); interest = balance × rate ÷ 12; one installment a month from the month
//  after the disbursement. Rows have LoanEngine's shape (row_type, date = first of the payment month, interest,
//  principal, installment, closing_balance), not rounded.
// ══════════════════════════════════════════════════════════════════
trait BuildsMicrofinanceLoans
{
    protected function microfinanceClient(float $principal, float $flat, int $tenor, string $disbursement = '2026-01-01', float $fee = 0, int $feeMonths = 12): array
    {
        $rates = [
            MicrofinanceProjectionController::flatToDecreasing($flat - $fee, $tenor) / 12,
            MicrofinanceProjectionController::flatToDecreasing($flat, $tenor) / 12,
        ];
        $start = Carbon::parse($disbursement)->startOfMonth();
        $rows = [['row_type' => 'disbursement', 'date' => $start->format('Y-m-d'), 'interest' => 0.0, 'principal' => 0.0, 'installment' => 0.0, 'closing_balance' => $principal]];
        $balance = $principal;
        $installment = 0.0;
        $rateBefore = null;
        for ($p = 1; $p <= $tenor; $p++) {
            $rate = $p <= $feeMonths ? $rates[0] : $rates[1];
            if ($rate !== $rateBefore) {
                $installment = $balance * $rate / (1 - (1 + $rate) ** -($tenor - $p + 1));
                $rateBefore = $rate;
            }
            $interest = $balance * $rate;
            $principalPaid = $p === $tenor ? $balance : $installment - $interest;
            $balance -= $principalPaid;
            $rows[] = [
                'row_type' => 'payment', 'date' => $start->copy()->addMonthsNoOverflow($p)->format('Y-m-d'),
                'interest' => $interest, 'principal' => $principalPaid, 'installment' => $principalPaid + $interest,
                'closing_balance' => max(0.0, $balance),
            ];
        }

        return $rows;
    }
}
