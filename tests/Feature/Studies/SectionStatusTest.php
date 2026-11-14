<?php

namespace Tests\Feature\Studies;

use App\Services\StudySectionStatus;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ActsOnStudies;
use Tests\Concerns\BuildsCompany;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  FinVero NBFS — The status dots of the study menu
//  Location: tests/Feature/Studies/SectionStatusTest.php
//
//    ⚫ not started            nothing saved
//    🔵 saved, not calculated   inputs saved, no calculation yet
//    🟢 calculated and current  results match the saved inputs
//    🟡 stale                   results exist but the inputs/assumptions changed since
//  The menu colours come from three flags per section: is_saved, is_calculated, needs_recalculation.
// ══════════════════════════════════════════════════════════════════
class SectionStatusTest extends TestCase
{
    use ActsOnStudies;
    use BuildsCompany;

    /** The dot a section gets from its flags — the same rule the menu uses. */
    private function dot(array $s): string
    {
        if ($s['is_calculated'] && ! $s['needs_recalculation']) {
            return 'green';
        }
        if ($s['needs_recalculation']) {
            return 'yellow';
        }

        return $s['is_saved'] ? 'blue' : 'grey';
    }

    private function newStudy(): array
    {
        $company = $this->makeCompany();
        $user    = $this->makeUser('manager', $company);
        $study   = $this->makeStudy($company, ['products' => ['leasing'], 'duration_years' => 2, 'study_end_date' => '2027-12-31']);

        return [$company, $user, $study];
    }

    // ── The service ───────────────────────────────────────────────────────────

    public function test_a_new_study_has_every_section_not_started(): void
    {
        [, , $study] = $this->newStudy();

        $statuses = StudySectionStatus::forStudy($study->id);

        $this->assertSame(StudySectionStatus::ALL_SECTIONS, array_keys($statuses));
        foreach ($statuses as $section => $status) {
            $this->assertSame('grey', $this->dot($status), $section);
        }
    }

    public function test_saving_a_section_makes_it_saved_not_calculated(): void
    {
        [, , $study] = $this->newStudy();

        StudySectionStatus::markSaved($study->id, 'manpower');

        $this->assertSame('blue', $this->dot(StudySectionStatus::forStudy($study->id)['manpower']));
    }

    public function test_calculating_a_section_makes_it_calculated_and_current(): void
    {
        [, , $study] = $this->newStudy();

        StudySectionStatus::markSaved($study->id, 'leasing');
        StudySectionStatus::markCalculated($study->id, 'leasing');

        $this->assertSame('green', $this->dot(StudySectionStatus::forStudy($study->id)['leasing']));
    }

    public function test_changing_the_general_assumptions_makes_the_dependent_sections_stale_and_only_those(): void
    {
        [, , $study] = $this->newStudy();
        foreach (['leasing', 'expenses', 'manpower', 'opening_balance'] as $section) {
            StudySectionStatus::markSaved($study->id, $section);
            StudySectionStatus::markCalculated($study->id, $section);
        }

        StudySectionStatus::invalidateDependentsOfGA($study->id);

        $statuses = StudySectionStatus::forStudy($study->id);
        $this->assertSame('yellow', $this->dot($statuses['leasing']));
        $this->assertSame('yellow', $this->dot($statuses['expenses']));                // expenses as % of revenue depend on assumptions
        $this->assertSame('green', $this->dot($statuses['manpower']));                 // manpower and opening balance do not
        $this->assertSame('green', $this->dot($statuses['opening_balance']));
        $this->assertSame('blue', $this->dot($statuses['general_assumptions']));
    }

    public function test_a_section_that_was_never_started_does_not_turn_stale(): void
    {
        [, , $study] = $this->newStudy();

        StudySectionStatus::invalidateDependentsOfGA($study->id);

        $this->assertSame('grey', $this->dot(StudySectionStatus::forStudy($study->id)['leasing']));
    }

    public function test_calculating_again_clears_the_stale_flag(): void
    {
        [, , $study] = $this->newStudy();
        StudySectionStatus::markSaved($study->id, 'leasing');
        StudySectionStatus::markCalculated($study->id, 'leasing');
        StudySectionStatus::invalidateDependentsOfGA($study->id);

        StudySectionStatus::markCalculated($study->id, 'leasing');

        $this->assertSame('green', $this->dot(StudySectionStatus::forStudy($study->id)['leasing']));
    }

    // ── Through the real pages ────────────────────────────────────────────────

    public function test_the_leasing_page_walks_a_section_through_not_started_saved_and_calculated(): void
    {
        [$company, $user, $study] = $this->newStudy();
        $leasing = fn () => $this->dot(StudySectionStatus::forStudy($study->id)['leasing']);
        $url     = $this->studyUrl($company, $study->id, 'sales/leasing');

        $this->assertSame('grey', $leasing());
        $this->actingAs($user)->post($url, ['rows' => [$this->leasingRow()]]);
        $this->assertSame('blue', $leasing());
        $this->actingAs($user)->post($url . '/calculate');
        $this->assertSame('green', $leasing());
    }

    public function test_saving_the_general_assumptions_turns_a_calculated_leasing_page_stale(): void
    {
        [$company, $user, $study] = $this->newStudy();
        $url = $this->studyUrl($company, $study->id, 'sales/leasing');
        $this->actingAs($user)->post($url, ['rows' => [$this->leasingRow()]]);
        $this->actingAs($user)->post($url . '/calculate');

        $this->actingAs($user)->post($this->studyUrl($company, $study->id, 'general-assumptions'), [
            'assumptions' => ['cbe_corridor' => array_fill(0, 24, 25)],
        ]);

        $this->assertSame('yellow', $this->dot(StudySectionStatus::forStudy($study->id)['leasing']));
        $this->actingAs($user)->post($url . '/calculate');
        $this->assertSame('green', $this->dot(StudySectionStatus::forStudy($study->id)['leasing']));
    }

    public function test_the_section_status_address_lists_every_section(): void
    {
        [$company, $user, $study] = $this->newStudy();
        StudySectionStatus::markSaved($study->id, 'leasing');

        $json = $this->actingAs($user)->getJson($this->studyUrl($company, $study->id, 'section-status'))->assertOk()->json('statuses');

        $this->assertSame(StudySectionStatus::ALL_SECTIONS, array_keys($json));
        $this->assertTrue($json['leasing']['is_saved']);
        $this->assertFalse($json['manpower']['is_saved']);
    }

    public function test_the_results_page_receives_the_section_statuses(): void
    {
        [$company, $user, $study] = $this->newStudy();
        StudySectionStatus::markSaved($study->id, 'leasing');

        $props = $this->props($this->actingAs($user)->get($this->studyUrl($company, $study->id, 'results')));

        $this->assertTrue($props['sectionStatuses']['leasing']['is_saved']);
    }

    // ── Saving after a calculation ────────────────────────────────────────────

    public function test_changing_and_saving_a_calculated_page_turns_it_stale_not_green(): void
    {
        [$company, $user, $study] = $this->newStudy();
        $url = $this->studyUrl($company, $study->id, 'sales/leasing');
        $this->actingAs($user)->post($url, ['rows' => [$this->leasingRow()]]);
        $this->actingAs($user)->post($url . '/calculate');
        $this->assertSame('green', $this->dot(StudySectionStatus::forStudy($study->id)['leasing']));

        // the user lengthens the loan to 36 months and presses Save — but does NOT press Calculate
        $this->actingAs($user)->post($url, ['rows' => [$this->leasingRow(['tenor_months' => 36])]]);

        $this->assertSame('yellow', $this->dot(StudySectionStatus::forStudy($study->id)['leasing']));
        $this->assertSame(24, DB::table('leasing_projection_results')->where('study_id', $study->id)->count());    // the results are still the old ones
    }

    public function test_calculating_after_that_save_makes_it_green_again(): void
    {
        [$company, $user, $study] = $this->newStudy();
        $url = $this->studyUrl($company, $study->id, 'sales/leasing');
        $this->actingAs($user)->post($url, ['rows' => [$this->leasingRow()]]);
        $this->actingAs($user)->post($url . '/calculate');
        $this->actingAs($user)->post($url, ['rows' => [$this->leasingRow(['tenor_months' => 36])]]);

        $this->actingAs($user)->post($url . '/calculate');

        $this->assertSame('green', $this->dot(StudySectionStatus::forStudy($study->id)['leasing']));
    }

    public function test_saving_a_section_that_was_never_calculated_stays_blue(): void
    {
        [, , $study] = $this->newStudy();

        StudySectionStatus::markSaved($study->id, 'manpower');
        StudySectionStatus::markSaved($study->id, 'manpower');

        $this->assertSame('blue', $this->dot(StudySectionStatus::forStudy($study->id)['manpower']));
    }
}
