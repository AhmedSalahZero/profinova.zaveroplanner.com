<?php

namespace Tests\Feature\Studies;

use App\Services\FinancialStudies\GeneralAssumptionsTimeline;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ActsOnStudies;
use Tests\Concerns\BuildsCompany;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  FinVero NBFS — a study ends in December of its last year (round 3, the user's decision: as Vero)
//  Location: tests/Feature/Studies/StudyPeriodTest.php
//
//  Example: a Leasing study starting in July 2026 for 1 year runs to December 2027, 18 months: 1,000,000 lent in July
//  2026 and 500,000 in December 2027. It used to end in June 2027 (12 months), so the pages and the statements had no
//  room for July–December 2027. A January study is as before (every other test).
// ══════════════════════════════════════════════════════════════════
class StudyPeriodTest extends TestCase
{
    use ActsOnStudies;
    use BuildsCompany;

    public function test_a_study_saved_from_july_ends_in_december_of_the_next_year(): void
    {
        $company = $this->makeCompany();
        $user = $this->makeUser('manager', $company);

        $this->actingAs($user)->post($this->studyUrl($company), $this->studyForm(['name' => 'July', 'start_date' => '2026-07', 'duration_years' => 1]));

        $this->assertSame('2027-12-31', DB::table('financial_studies')->where('name', 'July')->value('study_end_date'));   // it was 2027-06-30
    }

    public function test_a_july_leasing_study_has_eighteen_months_from_its_page_to_its_statements(): void
    {
        $company = $this->makeCompany();
        $user = $this->makeUser('manager', $company);
        $study = $this->makeStudy($company, ['products' => ['leasing'], 'study_start_date' => '2026-07-01', 'duration_years' => 1, 'study_end_date' => '2027-12-31']);
        $url = $this->studyUrl($company, $study->id, 'sales/leasing');

        $this->assertSame(18, $this->props($this->actingAs($user)->get($url))['study']['total_months']);

        $amounts = array_fill(0, 18, 0);
        $amounts[0] = 1000000;
        $amounts[17] = 500000;
        $this->actingAs($user)->post($url, ['rows' => [$this->leasingRow(['monthly_amounts' => $amounts])]])->assertSessionHasNoErrors();
        $saved = json_decode(DB::table('leasing_projection_rows')->where('study_id', $study->id)->value('portfolio_by_year'), true);
        $this->assertCount(18, $saved, 'the save kept all 18 months (it cut them to 12)');
        $this->assertEquals(500000, $saved[17]);

        $this->actingAs($user)->post($url.'/calculate')->assertSessionHasNoErrors();
        $this->assertSame(18, DB::table('leasing_projection_results')->where('study_id', $study->id)->count());

        $props = $this->props($this->actingAs($user)->get($this->studyUrl($company, $study->id, 'results')));
        $this->assertCount(18, $props['studyMonths']);
        $this->assertSame('2026-07', $props['studyMonths'][0]);
        $this->assertSame('2027-12', $props['studyMonths'][17]);
        $this->assertEquals(500000, $props['monthly']['2027-12']['new_disbursements'], 'the December 2027 loan reaches the statements');
        foreach ($props['monthly'] as $month => $row) {
            $this->assertEqualsWithDelta(0, (float) $row['bs_check'], 0.05, "balance sheet of {$month}");
        }
    }

    public function test_the_general_assumptions_of_a_march_study_of_three_years_cover_its_46_months_and_4_calendar_years(): void
    {
        // saved on 36 months and 3 years (the old length): the added months take the last saved month, the yearly
        // inputs the last saved year
        $ga = ['cbe_corridor' => array_merge(array_fill(0, 35, 22), [24]), 'profit_employee_share' => [10, 10, 12]];

        $reshaped = GeneralAssumptionsTimeline::reshape($ga, '2026-03-01', '2026-03-01', 3);

        $this->assertCount(46, $reshaped['cbe_corridor']);
        $this->assertSame(24, $reshaped['cbe_corridor'][45]);
        $this->assertSame([10, 10, 12, 12], $reshaped['profit_employee_share']);
    }

    public function test_moving_a_january_study_to_july_flags_its_sections_for_recalculation(): void
    {
        $company = $this->makeCompany();
        $user = $this->makeUser('manager', $company);
        $study = $this->makeStudy($company, ['products' => ['leasing'], 'duration_years' => 1]);
        $url = $this->studyUrl($company, $study->id, 'sales/leasing');
        $this->actingAs($user)->post($url, ['rows' => [$this->leasingRow()]]);
        $this->actingAs($user)->post($url.'/calculate');

        $this->actingAs($user)->put($this->studyUrl($company, $study->id), $this->studyForm(['name' => $study->name, 'start_date' => '2026-07', 'duration_years' => 1]));

        $this->assertSame('2027-12-31', DB::table('financial_studies')->where('id', $study->id)->value('study_end_date'));
        $this->assertTrue((bool) DB::table('study_section_statuses')->where('study_id', $study->id)->where('section', 'leasing')->value('needs_recalculation'));
    }

    // the migration (2026_11_16_000002): a study saved before from July gets its December end and its General
    // Assumptions fitted to its 18 months, and is flagged for recalculation; a January study is not touched
    public function test_the_migration_ends_the_studies_saved_before_in_december_and_leaves_january_studies_alone(): void
    {
        $company = $this->makeCompany();
        $july = $this->makeStudy($company, ['study_start_date' => '2026-07-01', 'duration_years' => 1, 'study_end_date' => '2027-06-30',
            'general_assumptions' => ['cbe_corridor' => array_fill(0, 12, 21)]]);
        $january = $this->makeStudy($company, ['duration_years' => 1, 'study_end_date' => '2026-12-31', 'general_assumptions' => ['cbe_corridor' => array_fill(0, 12, 21)]]);
        DB::table('study_section_statuses')->insert(['study_id' => $july->id, 'section' => 'leasing', 'is_saved' => true, 'is_calculated' => true, 'needs_recalculation' => false, 'created_at' => now(), 'updated_at' => now()]);
        $januaryBefore = (array) DB::table('financial_studies')->find($january->id);

        (require database_path('migrations/2026_11_16_000002_end_studies_in_december.php'))->up();

        $row = DB::table('financial_studies')->find($july->id);
        $this->assertSame('2027-12-31', $row->study_end_date);
        $this->assertSame(array_fill(0, 18, 21), json_decode($row->general_assumptions, true)['cbe_corridor']);
        $this->assertTrue((bool) DB::table('study_section_statuses')->where('study_id', $july->id)->where('section', 'leasing')->value('needs_recalculation'));
        $this->assertEquals($januaryBefore, (array) DB::table('financial_studies')->find($january->id), 'a January study is not touched');
    }

    // the migration keeps the staff of the months a study gains: a July 2026 study of 1 year (18 months) with 5 staff in
    // June 2027 has them July–December 2027 (year 2's 12 cells were saved as 0 and never read before); a July study of
    // 3 years (42 months) needs 2 yearly headcounts after year 2 (it had 1): the new one keeps the last, 8
    public function test_the_migration_keeps_the_staff_in_the_months_a_study_gains(): void
    {
        $company = $this->makeCompany();
        $one = $this->makeStudy($company, ['study_start_date' => '2026-07-01', 'duration_years' => 1, 'study_end_date' => '2027-06-30']);
        $three = $this->makeStudy($company, ['study_start_date' => '2026-07-01', 'duration_years' => 3, 'study_end_date' => '2029-06-30']);
        $row = fn ($study, $y2, $annual) => DB::table('manpower_projection_rows')->insertGetId(['study_id' => $study->id, 'company_id' => $company->id,
            'title_name' => 'Officer', 'department_name' => 'Ops', 'y1_count' => json_encode(array_fill(0, 12, 5)), 'y2_count' => json_encode($y2),
            'annual_count' => json_encode($annual), 'created_at' => now(), 'updated_at' => now()]);
        $oneRow = $row($one, array_fill(0, 12, 0), []);
        $threeRow = $row($three, array_fill(0, 12, 0), [8]);   // nobody in year 2 (entered), 8 in year 3

        (require database_path('migrations/2026_11_16_000002_end_studies_in_december.php'))->up();

        $this->assertSame(array_fill(0, 12, 5), json_decode(DB::table('manpower_projection_rows')->where('id', $oneRow)->value('y2_count'), true));
        $three = DB::table('manpower_projection_rows')->find($threeRow);
        $this->assertSame(array_fill(0, 12, 0), json_decode($three->y2_count, true), 'a year 2 the user entered stays');
        $this->assertSame([8, 8], json_decode($three->annual_count, true));
    }
}
