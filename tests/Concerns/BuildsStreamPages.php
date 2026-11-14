<?php

namespace Tests\Concerns;

use Illuminate\Support\Facades\DB;

// ══════════════════════════════════════════════════════════════════
//  FinVero NBFS — helpers for the sales-stream page tests
//  Location: tests/Concerns/BuildsStreamPages.php
//  Use together with ActsOnStudies and BuildsCompany.
//
//  streamSetup() gives a manager, a 2-year study (Jan 2026 – Dec 2027) that
//  has the stream switched on, and the address of the stream page.
// ══════════════════════════════════════════════════════════════════
trait BuildsStreamPages
{
    /** @return array{0:\App\Models\Company,1:\App\Models\User,2:\App\Models\FinancialStudy,3:string} */
    protected function streamSetup(string $product, string $page, array $studyOverride = []): array
    {
        $company = $this->makeCompany();
        $user    = $this->makeUser('manager', $company);
        $study   = $this->makeStudy($company, array_merge([
            'products'       => [$product],
            'duration_years' => 2,
            'study_end_date' => '2027-12-31',
        ], $studyOverride));

        return [$company, $user, $study, $this->studyUrl($company, $study->id, $page)];
    }

    /** One stored result row, e.g. resultRow('direct_factoring_projection_results', $study->id, '2026-01'). */
    protected function resultRow(string $table, int $studyId, string $month): object
    {
        $row = DB::table($table)->where('study_id', $studyId)->where('month', $month . '-01')->first();
        $this->assertNotNull($row, "no result row for {$month} in {$table}");

        return $row;
    }

    /** The three status flags of a section: is_saved, is_calculated, needs_recalculation. */
    protected function sectionFlags(int $studyId, string $section): array
    {
        $row = DB::table('study_section_statuses')->where('study_id', $studyId)->where('section', $section)->first();

        return [
            'is_saved'            => (bool) ($row->is_saved ?? false),
            'is_calculated'       => (bool) ($row->is_calculated ?? false),
            'needs_recalculation' => (bool) ($row->needs_recalculation ?? false),
        ];
    }

    /** Actual days of the month number $index (0 = January 2026). */
    protected function daysIn(int $index): int
    {
        return (int) \Carbon\Carbon::parse('2026-01-01')->addMonths($index)->daysInMonth;
    }
}
