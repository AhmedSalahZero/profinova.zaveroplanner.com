<?php

namespace Tests\Feature\Studies;

use Illuminate\Support\Facades\DB;
use Tests\Concerns\ActsOnStudies;
use Tests\Concerns\BuildsCompany;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  FinVero NBFS — The fixed assets address of a study
//  Location: tests/Feature/Studies/FixedAssetsAddressTest.php
//
//  The single fixed assets page is gone; the address stays because "Save & Next" on Expenses and the
//  Study Report both go to it. It leads to the first fixed assets page.
// ══════════════════════════════════════════════════════════════════
class FixedAssetsAddressTest extends TestCase
{
    use ActsOnStudies;
    use BuildsCompany;

    public function test_save_and_next_on_expenses_ends_on_the_general_fixed_assets_page(): void
    {
        [$company, $user, $study] = $this->studyOf();

        $next = $this->actingAs($user)
            ->postJson("/companies/{$company->id}/financial-studies/{$study}/expenses", ['expenses_data' => [], 'submit_button' => 'next'])
            ->assertOk()
            ->json('redirect');

        $this->get($next)->assertRedirect("/companies/{$company->id}/financial-studies/{$study}/fixed-assets/general");
        $this->followingRedirects()->get($next)->assertOk()
            ->assertInertia(fn ($page) => $page->component('FinancialStudies/FixedAssetsGeneral', true));
    }

    public function test_a_study_of_another_company_is_not_found(): void
    {
        [, , $study] = $this->studyOf();
        [$other, $user] = $this->studyOf();

        $this->actingAs($user)->get("/companies/{$other->id}/financial-studies/{$study}/fixed-assets")->assertNotFound();
    }

    private function studyOf(): array
    {
        $company = $this->makeCompany();
        $user    = $this->makeUser('company_admin', $company);
        $study   = DB::table('financial_studies')->insertGetId([
            'company_id' => $company->id, 'created_by' => $user->id, 'name' => 'S', 'study_type' => 'existing_company',
            'study_start_date' => '2026-01-01', 'study_end_date' => '2026-12-31', 'duration_years' => 1,
            'products' => json_encode(['leasing']), 'created_at' => now(), 'updated_at' => now(),
        ]);

        return [$company, $user, $study];
    }
}
