<?php

namespace App\Support;

use Carbon\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * The month a study's business starts operating (financial_studies.operation_start_date, phase 6, as Vero's study).
 * Empty or outside the study = the study start. Before it there is no minimum cash to hold (CashFlowBuilder) and an
 * asset bought before it depreciates from it (DepreciationAggregator).
 *
 * Round 2 (the user's decision: "as Vero", whose pages show the operation months only): nothing is lent and nobody is
 * hired before it. The pages lock those months, a save with an amount in them is refused (rejectBefore), and the
 * calculation ignores an amount stored there before the operation start was moved later (ignoreBefore). Expenses,
 * fixed assets and equity injections stay open from the study start, as in Vero.
 * Example: a study from January 2026 operating from September 2026 → index 8; a leasing disbursement typed under March
 * 2026 is refused, and one stored there earlier lends nothing.
 */
final class OperationStart
{
    /** @param list<string> $studyMonths 'YYYY-MM', the study's months in order */
    public static function monthIndex(object $study, array $studyMonths): int
    {
        $date = $study->operation_start_date ?? null;
        if (! $date) {
            return 0;
        }
        $index = array_search(substr((string) $date, 0, 7), $studyMonths, true);

        return $index === false ? 0 : (int) $index;
    }

    /** The same index from the study row alone (study_start_date, duration_years, operation_start_date). */
    public static function index(object $study): int
    {
        $date = $study->operation_start_date ?? null;
        $start = $study->study_start_date ?? null;
        if (! $date || ! $start) {
            return 0;
        }
        $months = Carbon::parse($start)->startOfMonth()->diffInMonths(Carbon::parse($date)->startOfMonth(), false);
        $total = StudyPeriod::monthsFor($start, (int) ($study->duration_years ?? 0));   // to December of the last year (round 3)

        return ($months <= 0 || ($total > 0 && $months >= $total)) ? 0 : (int) $months;
    }

    /**
     * @param array<int|string, mixed> $monthly 0-based study month => amount
     * @return array<int|string, mixed> the same, with every month before the operation start at 0
     */
    public static function ignoreBefore(array $monthly, int $operationStartIndex): array
    {
        foreach ($monthly as $month => $value) {
            if (is_numeric($month) && (int) $month < $operationStartIndex) {
                $monthly[$month] = 0;
            }
        }

        return $monthly;
    }

    /**
     * Refuses rows with an amount in a month before the operation start: $rows[i][$field] is a 0-based monthly list.
     *
     * @param array<int, array<string, mixed>> $rows
     * @throws ValidationException naming the first row and month, e.g. "Row 2: the operation starts in Sep 2026, so the
     *                             disbursement of Mar 2026 must be 0."
     */
    public static function rejectBefore(object $study, array $rows, string $field, string $what, string $errorKey = 'rows'): void
    {
        $operationStart = self::index($study);
        if ($operationStart === 0) {
            return;
        }
        foreach ($rows as $i => $row) {
            foreach ((array) ($row[$field] ?? []) as $month => $value) {
                if (is_numeric($month) && (int) $month < $operationStart && (float) $value != 0.0) {
                    throw ValidationException::withMessages([
                        "{$errorKey}.{$i}.{$field}" => 'Row '.($i + 1).': the operation starts in '.self::label($study, $operationStart)
                            ."; the {$what} of ".self::label($study, (int) $month).' must be 0.',
                    ]);
                }
            }
        }
    }

    /**
     * The same check for rows with a single month: $rows[i][$monthField] is a 0-based study month, and the row only
     * counts when $rows[i][$amountField] is not 0 (e.g. a portfolio bought in purchase_month for total_face_value).
     *
     * @param array<int, array<string, mixed>> $rows
     * @throws ValidationException
     */
    public static function rejectMonthBefore(object $study, array $rows, string $monthField, string $amountField, string $what, string $errorKey = 'rows'): void
    {
        $operationStart = self::index($study);
        if ($operationStart === 0) {
            return;
        }
        foreach ($rows as $i => $row) {
            $month = (int) ($row[$monthField] ?? 0);
            if ($month < $operationStart && (float) ($row[$amountField] ?? 0) != 0.0) {
                throw ValidationException::withMessages([
                    "{$errorKey}.{$i}.{$monthField}" => 'Row '.($i + 1).': the operation starts in '.self::label($study, $operationStart)
                        ."; the {$what} cannot be in ".self::label($study, $month).'.',
                ]);
            }
        }
    }

    /**
     * The same check for rows with a date: $rows[i][$dateField] is 'YYYY-MM' or 'YYYY-MM-DD' (e.g. a new branch's
     * opening month). An empty date is left to the page's own rules.
     *
     * @param array<int, array<string, mixed>> $rows
     * @throws ValidationException
     */
    public static function rejectDateBefore(object $study, array $rows, string $dateField, string $what, string $errorKey = 'rows'): void
    {
        $operationStart = self::index($study);
        if ($operationStart === 0) {
            return;
        }
        $firstMonth = Carbon::parse($study->study_start_date)->startOfMonth()->addMonths($operationStart)->format('Y-m');
        foreach ($rows as $i => $row) {
            $date = substr((string) ($row[$dateField] ?? ''), 0, 7);
            if ($date !== '' && $date < $firstMonth) {
                throw ValidationException::withMessages([
                    "{$errorKey}.{$i}.{$dateField}" => 'Row '.($i + 1).': the operation starts in '.self::label($study, $operationStart)
                        ."; the {$what} cannot be in ".Carbon::parse($date.'-01')->format('M Y').'.',
                ]);
            }
        }
    }

    /** "Sep 2026" for study month $index. */
    public static function label(object $study, int $index): string
    {
        return Carbon::parse($study->study_start_date)->startOfMonth()->addMonths($index)->format('M Y');
    }
}
