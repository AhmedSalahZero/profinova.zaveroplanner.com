<?php

namespace App\Services\FinancialResults;

use Illuminate\Support\Facades\DB;

/**
 * The headcount of a study's manpower plan (manpower_projection_rows), by department, title and month, and the hires
 * it implies. Used by the per-employee expenses (headcount) and the per-employee assets (one unit per new hire).
 *
 * The page enters a headcount per month for the first two years and one per year after (y1_count, y2_count,
 * annual_count). A hire is a rise in a title's headcount from one month to the next (a fall is a leaver: nothing
 * to buy). Of the first month's headcount, the staff already employed at the start are not hires: the row's
 * "employed at start" figure (existing_count, as Vero's manpowers.existing_count) when it is entered, otherwise
 * everyone for an existing company (their assets are in the opening balance) and nobody for a new one.
 * Example: 42, 42, 46 with 39 employed at the start → 3 hires in month 0, 0, then 4.
 */
final class ManpowerHeadcount
{
    /**
     * @param array<int, array<int, array<int, int>>> $map      [dept_id][title_id][month_index] = headcount
     * @param array<int, array<int, int>>             $existing [dept_id][title_id] = employed at the start (when entered)
     */
    private function __construct(private readonly array $map, private readonly array $existing = [])
    {
    }

    /**
     * The headcount the page entered for study month $mi: y1_count for the first year, y2_count for the second, one
     * annual_count per year after. Before the operation start nobody is hired and nobody leaves (round 2, as Vero, whose
     * manpower page shows the operation months only): those months keep the first month's headcount, the staff at the
     * start, whatever is stored there. Example: operation from month 8, counts 5, 5, 7 … → months 0-7 are 5.
     *
     * @param array<int, mixed> $y1
     * @param array<int, mixed> $y2
     * @param array<int, mixed> $annual
     */
    public static function countAt(array $y1, array $y2, array $annual, int $mi, int $operationStart = 0): int
    {
        if ($mi > 0 && $mi < $operationStart) {
            return (int) ($y1[0] ?? 0);
        }
        $yearIndex = intdiv($mi, 12);

        return match (true) {
            $yearIndex === 0 => (int) ($y1[$mi] ?? 0),
            $yearIndex === 1 => (int) ($y2[$mi - 12] ?? 0),
            default => (int) ($annual[$yearIndex - 2] ?? 0),
        };
    }

    public static function forStudy(int $studyId, int $totalMonths, int $operationStart = 0): self
    {
        $map = [];
        $existing = [];
        foreach (DB::table('manpower_projection_rows')->where('study_id', $studyId)->get() as $row) {
            $titleId = (int) ($row->manpower_title_id ?? 0);
            $deptId = (int) ($row->manpower_department_id ?? 0);
            $y1 = json_decode($row->y1_count ?? '[]', true) ?? [];
            $y2 = json_decode($row->y2_count ?? '[]', true) ?? [];
            $annual = json_decode($row->annual_count ?? '[]', true) ?? [];

            $map[$deptId][$titleId] ??= array_fill(0, $totalMonths, 0);
            if (($row->existing_count ?? null) !== null) {
                $existing[$deptId][$titleId] = max($existing[$deptId][$titleId] ?? 0, (int) $row->existing_count);
            }
            // with an operation start, nobody is hired before it: the first month's staff are all employed at the start
            // (the page and the save make "employed at start" that headcount; a row saved before gets it here)
            if ($operationStart > 0) {
                $existing[$deptId][$titleId] = max($existing[$deptId][$titleId] ?? 0, self::countAt($y1, $y2, $annual, 0));
            }
            for ($mi = 0; $mi < $totalMonths; $mi++) {
                $count = self::countAt($y1, $y2, $annual, $mi, $operationStart);
                $map[$deptId][$titleId][$mi] = max($map[$deptId][$titleId][$mi], $count);
            }
        }

        return new self($map, $existing);
    }

    /** The headcount of the selected departments / titles in a month (none selected = all). */
    public function headcount(int $monthIndex, array $departments = [], array $titles = []): int
    {
        $total = 0;
        foreach ($this->selected($departments, $titles) as [$monthCounts]) {
            $total += (int) ($monthCounts[$monthIndex] ?? 0);
        }

        return $total;
    }

    /**
     * The hires of the selected departments / titles in every month (none selected = all), title by title.
     *
     * @return array<int, int> month index => hires
     */
    public function hires(int $totalMonths, bool $newCompany, array $departments = [], array $titles = []): array
    {
        $hires = array_fill(0, $totalMonths, 0);
        foreach ($this->selected($departments, $titles) as [$monthCounts, $existing]) {
            $before = $existing ?? ($newCompany ? 0 : (int) ($monthCounts[0] ?? 0));
            for ($mi = 0; $mi < $totalMonths; $mi++) {
                $count = (int) ($monthCounts[$mi] ?? 0);
                $hires[$mi] += max(0, $count - $before);
                $before = $count;
            }
        }

        return $hires;
    }

    /** @return list<array{0: array<int, int>, 1: ?int}> the month series and the staff employed at the start of the selected (department, title) pairs */
    private function selected(array $departments, array $titles): array
    {
        $out = [];
        foreach ($this->map as $deptId => $titleMap) {
            if ($departments && ! in_array($deptId, $departments)) {
                continue;
            }
            foreach ($titleMap as $titleId => $monthCounts) {
                if ($titles && ! in_array($titleId, $titles)) {
                    continue;
                }
                $out[] = [$monthCounts, $this->existing[$deptId][$titleId] ?? null];
            }
        }

        return $out;
    }
}
