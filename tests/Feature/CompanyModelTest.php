<?php

namespace Tests\Feature;

use App\Models\Company;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\BuildsCompany;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  FinVero NBFS — Company and Study records
//  Location: tests/Feature/CompanyModelTest.php
//  Product types and enabled features are stored as lists, companies
//  can have subsidiaries, deleted companies are kept (soft delete),
//  and studies belong to one company.
// ══════════════════════════════════════════════════════════════════
class CompanyModelTest extends TestCase
{
    use BuildsCompany;

    public function test_product_types_are_saved_and_read_back_as_a_list(): void
    {
        $company = $this->makeCompany(['product_types' => ['leasing', 'sukuk', 'micro_finance']]);

        $this->assertSame(['leasing', 'sukuk', 'micro_finance'], $company->refresh()->product_types);
    }

    public function test_enabled_features_are_empty_for_legacy_companies(): void
    {
        $this->assertNull($this->makeCompany()->refresh()->enabled_features);
    }

    public function test_enabled_features_are_saved_as_a_list(): void
    {
        $company = $this->makeCompany(['enabled_features' => ['financial_studies', 'sales_analysis']]);

        $this->assertSame(['financial_studies', 'sales_analysis'], $company->refresh()->enabled_features);
    }

    public function test_a_company_can_have_subsidiaries(): void
    {
        $parent = $this->makeCompany();
        $child  = $this->makeCompany(['parent_id' => $parent->id]);

        $this->assertTrue($child->parent->is($parent));
        $this->assertSame([$child->id], $parent->subsidiaries->pluck('id')->all());
    }

    public function test_a_deleted_company_is_kept_and_can_be_found_again(): void
    {
        $company = $this->makeCompany();
        $company->delete();

        $this->assertNull(Company::find($company->id));
        $this->assertNotNull(Company::withTrashed()->find($company->id));
    }

    public function test_company_users_are_linked(): void
    {
        $company = $this->makeCompany();
        $user    = $this->makeUser('manager', $company);

        $this->assertTrue($user->company->is($company));
        $this->assertSame([$user->id], $company->users->pluck('id')->all());
    }

    public function test_a_study_belongs_to_its_company_and_is_not_dashboard_by_default(): void
    {
        $company = $this->makeCompany();
        $study   = $this->makeStudy($company);

        $this->assertTrue($study->company->is($company));
        $this->assertFalse($study->is_dashboard_study);
        $this->assertSame('annual', $study->getAttribute('study_type'));
    }

    public function test_deleting_a_study_really_removes_it(): void
    {
        $study = $this->makeStudy($this->makeCompany());
        $id    = $study->id;
        $study->delete();

        $this->assertDatabaseMissing('financial_studies', ['id' => $id]);
    }

    public function test_deleting_a_study_removes_its_section_statuses(): void
    {
        $study = $this->makeStudy($this->makeCompany());
        DB::table('study_section_statuses')->insert([
            'study_id' => $study->id, 'section' => 'leasing', 'is_saved' => true,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $study->delete();

        $this->assertDatabaseMissing('study_section_statuses', ['study_id' => $study->id]);
    }
}
