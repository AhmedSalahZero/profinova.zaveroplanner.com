<?php

namespace App\Services\FinancialStudies;

use App\Support\MonthlySeries;
use App\Support\StudyPeriod;
use Carbon\Carbon;

// ══════════════════════════════════════════════════════════════════
//  FinVero NBFS — General Assumptions when the study's dates change
//  Location: app/Services/FinancialStudies/GeneralAssumptionsTimeline.php
//
//  Rule (decided with the client): the CBE corridor, bank margins, surplus
//  credit rate and minimum-cash policy are market data and stay on their
//  calendar months when the study start moves; the plan's yearly inputs
//  (profit sharing) keep their order. Every array is fitted to the new
//  length, new months take the nearest saved value. Before this, a saved
//  row whose length no longer matched was replaced by the standard values
//  on the next Save (client complaint: "the corridor does not keep the old
//  data").
// ══════════════════════════════════════════════════════════════════
final class GeneralAssumptionsTimeline
{
    /** Month arrays (index 0 = study start month) that are market data. */
    public const CALENDAR_MONTH_KEYS = [
        'cbe_corridor', 'cbe_changes',
        'margin_leasing', 'margin_direct_factoring', 'margin_reverse_factoring', 'margin_ijara_mortgage',
        'margin_portfolio_mortgage', 'margin_micro', 'margin_micro_finance', 'margin_consumer', 'margin_sukuk',
        'margin_sukuk_issuance', 'margin_securitization', 'odas_margin', 'credit_interest',
        'cash_disbursement', 'cash_costs', 'cash_fixed',
    ];

    /** Year arrays (index 0 = first study year) of the plan: kept in their order. */
    public const YEAR_KEYS = [
        'profit_employee_share', 'profit_bod_share', 'profit_first_dividend', 'profit_dividend_payout',
        'profit_dividend_type', 'profit_mixed_cash_pct', 'profit_mixed_shares_pct',
    ];

    /**
     * @param  array<string, mixed>  $ga  the saved general_assumptions
     * @return array<string, mixed>       the same assumptions, fitted to the new start date and duration
     */
    public static function reshape(array $ga, string $oldStartDate, string $newStartDate, int $newDurationYears): array
    {
        $old = Carbon::parse($oldStartDate)->startOfMonth();
        $new = Carbon::parse($newStartDate)->startOfMonth();
        // a month that was at index i is at index i + $shift now (positive when the study starts earlier)
        $shift = ($old->year - $new->year) * 12 + ($old->month - $new->month);
        // the study ends in December of its last year (round 3, as Vero): its months, and its calendar years for the
        // yearly inputs (a July study of 1 year: 18 months over 2 calendar years; a January study as before)
        $months = StudyPeriod::monthsFor($newStartDate, $newDurationYears);
        $years  = StudyPeriod::yearsFor($newStartDate, $newDurationYears);

        foreach (self::CALENDAR_MONTH_KEYS as $key) {
            if (is_array($ga[$key] ?? null) && $ga[$key] !== []) {
                $ga[$key] = MonthlySeries::shiftAndFit($ga[$key], $shift, $months);
            }
        }
        foreach (self::YEAR_KEYS as $key) {
            if (is_array($ga[$key] ?? null) && $ga[$key] !== []) {
                $ga[$key] = MonthlySeries::fit($ga[$key], $years);
            }
        }

        return $ga;
    }
}
