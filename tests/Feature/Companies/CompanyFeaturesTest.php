<?php

namespace Tests\Feature\Companies;

use App\Models\Company;
use Tests\Concerns\ActsOnStudies;
use Tests\Concerns\BuildsCompany;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  FinVero NBFS — Company feature gating (which modules a company sees)
//  Location: tests/Feature/Companies/CompanyFeaturesTest.php
//
//  · The super admin chooses, per company, which of the 12 modules are on.
//  · A company that was created before the setting existed (nothing saved) sees everything.
//  · The super admin always sees everything. Settings is always on.
//  · The side menu reads the list the server shares with every page (enabledFeatures).
// ══════════════════════════════════════════════════════════════════
class CompanyFeaturesTest extends TestCase
{
    use ActsOnStudies;
    use BuildsCompany;

    private const ALL = [
        'sales_analysis', 'revenues_analysis', 'expenses_analysis', 'financial_statements', 'financial_studies', 'projects_tasks',
        'statistica', 'loan_calculator', 'discount_calculator', 'product_mix', 'credit_rating', 'customer_credit',
    ];

    private function shared($user, string $url = '/dashboard'): array
    {
        return $this->props($this->actingAs($user)->get($url));
    }

    public function test_a_company_with_a_chosen_list_shares_exactly_that_list(): void
    {
        $company = $this->makeCompany(['enabled_features' => ['financial_studies', 'sales_analysis']]);

        $props = $this->shared($this->makeUser('analyst', $company));

        $this->assertSame(['financial_studies', 'sales_analysis'], $props['enabledFeatures']);
    }

    public function test_a_company_created_before_the_setting_existed_sees_everything(): void
    {
        $company = $this->makeCompany();                                               // enabled_features stays empty

        $this->assertNull($this->shared($this->makeUser('viewer', $company))['enabledFeatures']);
    }

    public function test_the_super_admin_always_sees_everything(): void
    {
        $this->assertNull($this->shared($this->makeSuperAdmin())['enabledFeatures']);
    }

    public function test_a_user_without_a_company_sees_everything(): void
    {
        $user = $this->makeUser('viewer');
        $user->forceFill(['company_id' => null])->save();

        $this->assertNull($this->shared($user->refresh())['enabledFeatures']);
    }

    public function test_a_company_that_switched_everything_off_shares_an_empty_list(): void
    {
        $company = $this->makeCompany(['enabled_features' => []]);

        $this->assertSame([], $this->shared($this->makeUser('viewer', $company))['enabledFeatures']);
    }

    public function test_the_create_and_edit_forms_offer_the_twelve_modules_in_three_groups(): void
    {
        $admin   = $this->makeSuperAdmin();
        $company = $this->makeCompany();

        foreach (['/companies/create', "/companies/{$company->id}/edit"] as $url) {
            $options = $this->shared($admin, $url)['featureOptions'];

            $this->assertEqualsCanonicalizing(self::ALL, array_column($options, 'value'), $url);
            $this->assertEqualsCanonicalizing(['Analysis', 'Planning', 'Tools'], array_values(array_unique(array_column($options, 'group'))), $url);
            $this->assertNotContains('settings', array_column($options, 'value'));      // Settings is always on
        }
    }

    public function test_a_new_company_gets_every_module_when_none_is_chosen(): void
    {
        $this->actingAs($this->makeSuperAdmin())->post('/companies', ['name' => 'All Modules Co'])->assertRedirect(route('companies.index'));

        $this->assertEqualsCanonicalizing(self::ALL, Company::where('name', 'All Modules Co')->first()->enabled_features);
    }

    public function test_a_new_company_keeps_the_modules_the_super_admin_ticks(): void
    {
        $this->actingAs($this->makeSuperAdmin())->post('/companies', [
            'name' => 'Two Modules Co', 'enabled_features' => ['product_mix', 'loan_calculator'],
        ])->assertRedirect(route('companies.index'));

        $this->assertSame(['product_mix', 'loan_calculator'], Company::where('name', 'Two Modules Co')->first()->enabled_features);
    }

    public function test_the_modules_of_an_existing_company_can_be_changed(): void
    {
        $company = $this->makeCompany(['name' => 'Change Me', 'enabled_features' => self::ALL]);

        $this->actingAs($this->makeSuperAdmin())->put("/companies/{$company->id}", [
            'name' => 'Change Me', 'enabled_features' => ['financial_studies'],
        ])->assertRedirect(route('companies.index'));

        $this->assertSame(['financial_studies'], $company->refresh()->enabled_features);
    }

    public function test_a_change_shows_in_the_menu_of_that_companys_users_straight_away(): void
    {
        $company = $this->makeCompany(['enabled_features' => self::ALL]);
        $user    = $this->makeUser('manager', $company);

        $this->actingAs($this->makeSuperAdmin())->put("/companies/{$company->id}", ['name' => $company->name, 'enabled_features' => ['product_mix']]);

        $this->assertSame(['product_mix'], $this->shared($user)['enabledFeatures']);
    }

    public function test_company_names_are_required_and_parents_must_exist(): void
    {
        $admin = $this->makeSuperAdmin();

        $this->actingAs($admin)->post('/companies', ['name' => ''])->assertSessionHasErrors('name');
        $this->actingAs($admin)->post('/companies', ['name' => 'Orphan', 'parent_id' => 99999])->assertSessionHasErrors('parent_id');
    }

    public function test_a_company_with_users_cannot_be_deleted(): void
    {
        $company = $this->makeCompany();
        $this->makeUser('viewer', $company);

        $this->actingAs($this->makeSuperAdmin())->delete("/companies/{$company->id}")->assertSessionHas('error');

        $this->assertNotNull(Company::find($company->id));
    }

    public function test_an_empty_company_can_be_deleted_by_the_super_admin(): void
    {
        $company = $this->makeCompany();

        $this->actingAs($this->makeSuperAdmin())->delete("/companies/{$company->id}")->assertRedirect(route('companies.index'));

        $this->assertNull(Company::find($company->id));
    }

    // ── The server refuses a module that is switched off ─────────────────────

    /** One page of every module and the module key that opens it. */
    public static function modulePages(): array
    {
        return [
            'sales_analysis'       => ['sales_analysis',       '/companies/{c}/sales'],
            'revenues_analysis'    => ['revenues_analysis',    '/companies/{c}/revenues'],
            'expenses_analysis'    => ['expenses_analysis',    '/companies/{c}/expenses'],
            'profitability'        => ['expenses_analysis',    '/companies/{c}/profitability'],
            'financial_statements' => ['financial_statements', '/companies/{c}/financial-statements'],
            'kpis'                 => ['financial_statements', '/companies/{c}/kpis'],
            'financial_studies'    => ['financial_studies',    '/companies/{c}/financial-studies'],
            'projects_tasks'       => ['projects_tasks',       '/companies/{c}/projects'],
            'statistica'           => ['statistica',           '/companies/{c}/statistica'],
            'loan_calculator'      => ['loan_calculator',      '/loan-engine'],
            'discount_calculator'  => ['discount_calculator',  '/discount-calculator'],
            'product_mix'          => ['product_mix',          '/product-mix'],
            'credit_rating'        => ['credit_rating',        '/companies/{c}/tools/credit-rating'],
            'customer_credit'      => ['customer_credit',      '/companies/{c}/tools/customer-credit'],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('modulePages')]
    public function test_a_module_switched_off_is_closed_even_when_the_address_is_typed(string $module, string $url): void
    {
        $others  = array_values(array_diff(self::ALL, [$module]));
        $company = $this->makeCompany(['enabled_features' => $others]);                   // everything EXCEPT this module
        $user    = $this->makeUser('manager', $company);

        $this->actingAs($user)->get(str_replace('{c}', (string) $company->id, $url))->assertForbidden();
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('modulePages')]
    public function test_a_module_switched_on_opens(string $module, string $url): void
    {
        $company = $this->makeCompany(['enabled_features' => [$module]]);                 // ONLY this module
        $user    = $this->makeUser('manager', $company);

        $this->assertNotSame(403, $this->actingAs($user)->get(str_replace('{c}', (string) $company->id, $url))->getStatusCode());
    }

    public function test_a_module_switched_off_also_refuses_the_buttons_of_that_module(): void
    {
        $company = $this->makeCompany(['enabled_features' => ['product_mix']]);          // Financial Studies is OFF
        $user    = $this->makeUser('manager', $company);

        $this->actingAs($user)->post($this->studyUrl($company), $this->studyForm())->assertForbidden();
        $this->actingAs($user)->postJson('/loan-engine/calculate', ['principal' => 1000])->assertForbidden();

        $this->assertSame(0, $this->studyCount($company));
    }

    public function test_the_other_modules_of_that_company_keep_working(): void
    {
        $company = $this->makeCompany(['enabled_features' => ['product_mix']]);
        $user    = $this->makeUser('analyst', $company);

        $this->actingAs($user)->get('/product-mix')->assertOk();
        $this->actingAs($user)->get("/companies/{$company->id}/settings")->assertOk();         // Settings is always on
    }

    public function test_a_company_with_no_saved_list_reaches_every_module(): void
    {
        $company = $this->makeCompany();                                                      // legacy company: nothing saved
        $user    = $this->makeUser('manager', $company);

        $this->actingAs($user)->get($this->studyUrl($company))->assertOk();
        $this->actingAs($user)->get('/loan-engine')->assertOk();
    }

    public function test_the_super_admin_reaches_every_module_of_every_company(): void
    {
        $company = $this->makeCompany(['enabled_features' => []]);                            // everything switched off

        $this->actingAs($this->makeSuperAdmin())->get($this->studyUrl($company))->assertOk();
        $this->actingAs($this->makeSuperAdmin())->get('/product-mix')->assertOk();
    }

    public function test_a_company_with_everything_switched_off_still_has_its_dashboard_and_settings(): void
    {
        $company = $this->makeCompany(['enabled_features' => []]);
        $user    = $this->makeUser('company_admin', $company);

        $this->actingAs($user)->get('/dashboard')->assertOk();
        $this->actingAs($user)->get("/companies/{$company->id}/settings")->assertOk();
        $this->actingAs($user)->get($this->studyUrl($company))->assertForbidden();
    }
}
