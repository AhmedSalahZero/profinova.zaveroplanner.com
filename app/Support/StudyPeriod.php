<?php

namespace App\Support;

use Carbon\Carbon;

// ══════════════════════════════════════════════════════════════════
//  FinVero NBFS — the months of a study (round 3, the user's decision: as Vero)
//  Location: app/Support/StudyPeriod.php
//
//  Rule: a study ends in December of the year in which start + duration × 12 − 1 months falls, as Vero's studies do.
//  A study starting in January keeps its 12 × years months; one starting later runs on to that December:
//  12 × years + 13 − start month. Examples: July 2026 for 1 year = 18 months (to December 2027); March 2026 for 3 years
//  = 46 months (to December 2029). The end year is the one the old rule ended in, so the calendar years a study spans
//  do not change; only its last year now runs to December. It used to be 12 × years months from the start (a July
//  study ended in June), counted in every page and calculation separately.
//  The pages count the same way: resources/js/Utils/studyCalendar.js (studyMonthCount).
// ══════════════════════════════════════════════════════════════════
final class StudyPeriod
{
    /** Months of a study starting on $start ('YYYY-MM-DD' or 'YYYY-MM') for $years years; 0 when there is no year. */
    public static function monthsFor(string $start, int $years): int
    {
        if ($years <= 0) {
            return 0;
        }
        $month = Carbon::parse(self::firstOfMonth($start))->month;

        return $month === 1 ? 12 * $years : 12 * $years + 13 - $month;
    }

    /** Months of the study (study_start_date, duration_years); 0 when it has no start date. */
    public static function months(object $study): int
    {
        $start = self::start($study);

        return $start === null ? 0 : self::monthsFor($start, self::years0($study));
    }

    /** The last day of the study: 'YYYY-12-31'. */
    public static function endDateFor(string $start, int $years): string
    {
        return sprintf('%04d-12-31', self::endYearFor($start, $years));
    }

    /** The study's last calendar year. */
    public static function endYear(object $study): int
    {
        $start = self::start($study);

        return $start === null ? 0 : self::endYearFor($start, self::years0($study));
    }

    /** The calendar years a study spans: 1 year from January → 1, from July → 2. */
    public static function yearsFor(string $start, int $years): int
    {
        return $years <= 0 ? 0 : self::endYearFor($start, $years) - Carbon::parse(self::firstOfMonth($start))->year + 1;
    }

    /** The calendar years the study spans. */
    public static function years(object $study): int
    {
        $start = self::start($study);

        return $start === null ? 0 : self::yearsFor($start, self::years0($study));
    }

    /**
     * The study's months, 'YYYY-MM' from the start month to December of its last year.
     *
     * @return list<string>
     */
    public static function monthKeys(object $study): array
    {
        $start = self::start($study);
        if ($start === null) {
            return [];
        }
        $current = Carbon::parse(self::firstOfMonth($start));
        $keys = [];
        for ($i = 0, $n = self::monthsFor($start, self::years0($study)); $i < $n; $i++) {
            $keys[] = $current->format('Y-m');
            $current->addMonth();
        }

        return $keys;
    }

    private static function endYearFor(string $start, int $years): int
    {
        $first = Carbon::parse(self::firstOfMonth($start));

        return $years <= 0 ? $first->year : $first->copy()->addMonths(12 * $years - 1)->year;
    }

    /** study_start_date as 'YYYY-MM-DD' (a row's string or the model's Carbon), or null. */
    private static function start(object $study): ?string
    {
        $start = $study->study_start_date ?? null;
        if ($start instanceof \DateTimeInterface) {
            return $start->format('Y-m-d');
        }

        return ($start === null || $start === '') ? null : (string) $start;
    }

    private static function years0(object $study): int
    {
        return (int) ($study->duration_years ?? 1);
    }

    private static function firstOfMonth(string $date): string
    {
        return substr($date, 0, 7).'-01';
    }
}
