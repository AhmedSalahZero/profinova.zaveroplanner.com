<?php

namespace Tests\Feature\Studies;

use Illuminate\Support\Facades\DB;
use Tests\Concerns\ActsOnStudies;
use Tests\Concerns\BuildsCompany;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  FinVero NBFS — the operation start of a study (phase 6, as Vero)
//  Location: tests/Feature/Studies/StudyOperationStartTest.php
//
//  The study form takes the month the business starts operating, inside the study (empty = the study start). The
//  engine holds no minimum cash before it and depreciates an asset bought before it from it (CashFlowTest,
//  DepreciationTest). The column existed but nothing saved or read it.
// ══════════════════════════════════════════════════════════════════
class StudyOperationStartTest extends TestCase
{
    use ActsOnStudies;
    use BuildsCompany;

    private function operationStart(int $studyId): ?string
    {
        $value = DB::table('financial_studies')->where('id', $studyId)->value('operation_start_date');

        return $value === null ? null : substr((string) $value, 0, 10);
    }

    public function test_a_new_study_saves_its_operation_start(): void
    {
        $company = $this->makeCompany();
        $user = $this->makeUser('manager', $company);

        $this->actingAs($user)->post($this->studyUrl($company), $this->studyForm(['operation_start_date' => '2026-09']))->assertRedirect();

        $studyId = (int) DB::table('financial_studies')->where('company_id', $company->id)->value('id');
        $this->assertSame('2026-09-01', $this->operationStart($studyId));
    }

    public function test_editing_the_study_changes_or_clears_the_operation_start(): void
    {
        $company = $this->makeCompany();
        $user = $this->makeUser('manager', $company);
        $study = $this->makeStudy($company, ['duration_years' => 2]);

        $this->actingAs($user)->put($this->studyUrl($company, $study->id), $this->studyForm(['operation_start_date' => '2027-03']))->assertRedirect();
        $this->assertSame('2027-03-01', $this->operationStart($study->id));

        // empty, or the study start itself, means the business operates from the start
        $this->actingAs($user)->put($this->studyUrl($company, $study->id), $this->studyForm(['operation_start_date' => '']))->assertRedirect();
        $this->assertNull($this->operationStart($study->id));
        $this->actingAs($user)->put($this->studyUrl($company, $study->id), $this->studyForm(['operation_start_date' => '2026-01']))->assertRedirect();
        $this->assertNull($this->operationStart($study->id));
    }

    public function test_an_operation_start_outside_the_study_is_refused(): void
    {
        $company = $this->makeCompany();
        $user = $this->makeUser('manager', $company);
        $study = $this->makeStudy($company, ['duration_years' => 2]);
        $this->actingAs($user)->put($this->studyUrl($company, $study->id), $this->studyForm(['operation_start_date' => '2026-06']))->assertRedirect();

        // the study runs from January 2026 to December 2027
        foreach (['2025-12', '2028-01', 'June', '2026-13'] as $wrong) {
            $this->actingAs($user)->put($this->studyUrl($company, $study->id), $this->studyForm(['operation_start_date' => $wrong]))
                ->assertSessionHasErrors('operation_start_date');
        }
        $this->assertSame('2026-06-01', $this->operationStart($study->id), 'a refused edit keeps the saved month');
    }

    public function test_the_edit_page_shows_the_saved_operation_start(): void
    {
        $company = $this->makeCompany();
        $user = $this->makeUser('manager', $company);
        $study = $this->makeStudy($company, ['duration_years' => 2]);
        DB::table('financial_studies')->where('id', $study->id)->update(['operation_start_date' => '2026-09-01']);

        $response = $this->actingAs($user)->get($this->studyUrl($company, $study->id, 'edit'))->assertOk();

        $this->assertSame('2026-09-01', substr((string) $response->viewData('page')['props']['study']['operation_start_date'], 0, 10));
    }
}
