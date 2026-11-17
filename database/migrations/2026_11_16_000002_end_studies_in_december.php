<?php

use App\Services\FinancialStudies\GeneralAssumptionsTimeline;
use App\Services\StudySectionStatus;
use App\Support\StudyPeriod;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Round 3 (the user's decision, as Vero): a study ends in December of its last year (App\Support\StudyPeriod). Studies
// that start in January are not touched (their end and months do not change). For the others:
//  • study_end_date becomes December of the last year (a July 2026 study of 1 year: 2027-12-31, it was 2027-06-30);
//  • the General Assumptions arrays are fitted to the new months (the corridor, margins and cash policy of the added
//    months take the last saved month) and the yearly inputs to the calendar years;
//  • the sections that read the General Assumptions are flagged for recalculation, so each page is saved and calculated
//    again on the longer study (the statements read the results of the last calculation until then).
// down() puts the old end date back; the longer arrays are harmless.
return new class extends Migration
{
    public function up(): void
    {
        foreach ($this->studiesNotStartingInJanuary() as $study) {
            $start = substr((string) $study->study_start_date, 0, 10);
            $years = (int) $study->duration_years;
            $update = ['study_end_date' => StudyPeriod::endDateFor($start, $years)];
            $ga = json_decode($study->general_assumptions ?? '{}', true);
            if (is_array($ga) && $ga !== []) {
                $update['general_assumptions'] = json_encode(GeneralAssumptionsTimeline::reshape($ga, $start, $start, $years));
            }
            DB::table('financial_studies')->where('id', $study->id)->update($update);
            $this->extendManpower((int) $study->id, StudyPeriod::monthsFor($start, $years), $years);
            StudySectionStatus::flagDependentsOfGA((int) $study->id);
        }
    }

    /**
     * The manpower page holds year 1 and year 2 month by month and one headcount per year after. A headcount stays
     * until it changes, so the months a study gains keep the last headcount it had: year 2 of a study that had 1 year
     * (its 12 cells were saved as 0 and never read) and the yearly headcounts it now needs. Example: July 2026 for 1
     * year, 5 staff in June 2027 → 5 from July to December 2027 (it would have been nobody).
     */
    private function extendManpower(int $studyId, int $months, int $years): void
    {
        $slots = max(0, (int) ceil($months / 12) - 2);
        foreach (DB::table('manpower_projection_rows')->where('study_id', $studyId)->get() as $row) {
            $y1 = array_values((array) json_decode($row->y1_count ?? '[]', true));
            $y2 = array_values((array) json_decode($row->y2_count ?? '[]', true));
            $annual = array_values((array) json_decode($row->annual_count ?? '[]', true));
            $last = (int) (end($y1) ?: 0);
            $update = [];
            // only a study of 1 year never read year 2 (a longer study's year 2 is what the user entered, zeros included)
            if ($years === 1 && $months > 12 && $last > 0) {
                $y2 = array_fill(0, 12, $last);
                $update['y2_count'] = json_encode($y2);
            }
            if (count($annual) < $slots) {
                $carry = (int) ($annual !== [] ? end($annual) : (end($y2) ?: $last));
                $update['annual_count'] = json_encode(array_pad($annual, $slots, $carry));
            }
            if ($update !== []) {
                DB::table('manpower_projection_rows')->where('id', $row->id)->update($update);
            }
        }
    }

    public function down(): void
    {
        foreach ($this->studiesNotStartingInJanuary() as $study) {
            $start = substr((string) $study->study_start_date, 0, 10);
            DB::table('financial_studies')->where('id', $study->id)
                ->update(['study_end_date' => date('Y-m-t', strtotime("+{$study->duration_years} years -1 month", strtotime($start)))]);
        }
    }

    /** @return iterable<object> */
    private function studiesNotStartingInJanuary(): iterable
    {
        return DB::table('financial_studies')
            ->whereNotNull('study_start_date')
            ->where('duration_years', '>', 0)
            ->get(['id', 'study_start_date', 'duration_years', 'general_assumptions'])
            ->filter(fn ($s) => (int) substr((string) $s->study_start_date, 5, 2) !== 1);
    }
};
