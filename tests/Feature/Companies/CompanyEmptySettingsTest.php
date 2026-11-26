<?php

namespace Tests\Feature\Companies;

use App\Models\Company;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\BuildsCompany;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  FinVero NBFS — Company settings left empty on the company form
//  Location: tests/Feature/Companies/CompanyEmptySettingsTest.php
//
//  · Fiscal Year Start ("— Select Month —"), Currency ("— Select —") and Country (a text field) may be sent empty,
//    and their validation allows it, but the columns are NOT NULL: saving failed with "cannot be null" (strict mode).
//  · Empty takes the column's own default: January, EGP, Egypt. A chosen value is saved as chosen.
// ══════════════════════════════════════════════════════════════════
class CompanyEmptySettingsTest extends TestCase
{
    use BuildsCompany;

    private const EMPTY = ['fiscal_year_start' => null, 'currency' => '', 'country' => ''];

    private function create(array $settings): TestResponse
    {
        return $this->actingAs($this->makeSuperAdmin())
            ->post(route('companies.store'), ['name' => 'Settings Co', 'is_active' => true] + $settings);
    }

    /** The values as MySQL stores them (fiscal_year_start is an enum of '01' … '12'). */
    private function stored(int $companyId): array
    {
        return (array) DB::table('companies')->where('id', $companyId)->first(['fiscal_year_start', 'currency', 'country']);
    }

    public function test_a_company_created_with_the_settings_left_empty_takes_the_column_defaults(): void
    {
        $this->create(self::EMPTY)->assertSessionHasNoErrors()->assertRedirect(route('companies.index'));

        $company = Company::where('name', 'Settings Co')->sole();
        $this->assertSame(['fiscal_year_start' => '01', 'currency' => 'EGP', 'country' => 'Egypt'], $this->stored($company->id));
    }

    public function test_a_company_created_with_chosen_settings_keeps_them(): void
    {
        $this->create(['fiscal_year_start' => 7, 'currency' => 'USD', 'country' => 'Jordan'])
            ->assertSessionHasNoErrors()->assertRedirect(route('companies.index'));

        $company = Company::where('name', 'Settings Co')->sole();
        $this->assertSame(['fiscal_year_start' => '07', 'currency' => 'USD', 'country' => 'Jordan'], $this->stored($company->id));
    }

    public function test_a_company_updated_with_the_settings_left_empty_takes_the_column_defaults(): void
    {
        $company = $this->makeCompany(['fiscal_year_start' => 7, 'currency' => 'USD', 'country' => 'Jordan']);

        $this->actingAs($this->makeSuperAdmin())
            ->put(route('companies.update', $company), ['name' => $company->name, 'is_active' => true] + self::EMPTY)
            ->assertSessionHasNoErrors()->assertRedirect(route('companies.index'));

        $this->assertSame(['fiscal_year_start' => '01', 'currency' => 'EGP', 'country' => 'Egypt'], $this->stored($company->id));
    }

    public function test_a_company_updated_with_chosen_settings_keeps_them(): void
    {
        $company = $this->makeCompany();

        $this->actingAs($this->makeSuperAdmin())
            ->put(route('companies.update', $company), ['name' => $company->name, 'is_active' => true, 'fiscal_year_start' => 12, 'currency' => 'SAR', 'country' => 'Saudi Arabia'])
            ->assertSessionHasNoErrors()->assertRedirect(route('companies.index'));

        $this->assertSame(['fiscal_year_start' => '12', 'currency' => 'SAR', 'country' => 'Saudi Arabia'], $this->stored($company->id));
    }
}
