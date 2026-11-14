<?php

namespace Tests\Feature\Access;

use App\Models\Company;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ActsOnStudies;
use Tests\Concerns\BuildsCompany;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  FinVero NBFS — Who may do what
//  Location: tests/Feature/Access/AccessRulesTest.php
//
//  The rules your own screens promise (Users page and the User model):
//    · Company Admin : everything in his company + manage its users
//    · Manager       : full access to all modules, cannot manage users
//    · Analyst       : view and enter data, cannot delete or change settings
//    · Viewer        : read-only
//    · Super Admin   : everything, every company; ONLY he manages companies
//    · Nobody sees another company's data. A deactivated user cannot sign in.
//  Every request below goes through the real routes and controllers.
//
//  The server enforces these rules itself: hiding a button on the screen is not enough,
//  because anyone can type an address or send a request by hand.
// ══════════════════════════════════════════════════════════════════
class AccessRulesTest extends TestCase
{
    use ActsOnStudies;
    use BuildsCompany;

    // ── What already works ────────────────────────────────────────────────────

    public function test_guests_are_sent_to_the_login_screen_from_every_area(): void
    {
        $company = $this->makeCompany();
        $study   = $this->makeStudy($company);

        foreach (['/dashboard', '/companies', '/users', '/loan-engine', '/product-mix', '/discount-calculator',
                  $this->studyUrl($company), $this->studyUrl($company, $study->id, 'results'),
                  $this->studyUrl($company, $study->id, 'general-assumptions')] as $url) {
            $this->get($url)->assertRedirect(route('login'));
        }
    }

    public function test_guests_cannot_change_anything(): void
    {
        $company = $this->makeCompany();
        $study   = $this->makeStudy($company);

        $this->post($this->studyUrl($company), $this->studyForm())->assertRedirect(route('login'));
        $this->delete($this->studyUrl($company, $study->id))->assertRedirect(route('login'));
        $this->assertSame(1, $this->studyCount($company));
    }

    public function test_every_role_can_open_the_studies_of_its_own_company(): void
    {
        $company = $this->makeCompany();
        $this->makeStudy($company);

        foreach ($this->usersOfEveryRole($company) as $role => $user) {
            $response = $this->actingAs($user)->get($this->studyUrl($company));
            $response->assertOk();
            $this->assertSame('FinancialStudies/Index', $this->pageName($response), $role);
        }
    }

    public function test_the_super_admin_can_open_every_company(): void
    {
        $company = $this->makeCompany();
        $study   = $this->makeStudy($company);
        $admin   = $this->makeSuperAdmin();

        $this->actingAs($admin)->get('/companies')->assertOk();
        $this->actingAs($admin)->get("/companies/{$company->id}")->assertOk();
        $this->actingAs($admin)->get($this->studyUrl($company))->assertOk();
        $this->actingAs($admin)->get($this->studyUrl($company, $study->id, 'results'))->assertOk();
    }

    public function test_every_role_that_may_write_can_create_a_study(): void
    {
        foreach (['company_admin', 'manager', 'analyst'] as $role) {
            $company = $this->makeCompany();
            $user    = $this->makeUser($role, $company);

            $this->actingAs($user)->post($this->studyUrl($company), $this->studyForm(['name' => "Study by {$role}"]))->assertRedirect();

            $this->assertSame(1, $this->studyCount($company), $role);
        }
    }

    public function test_managers_and_company_admins_can_delete_a_study(): void
    {
        foreach (['company_admin', 'manager'] as $role) {
            $company = $this->makeCompany();
            $study   = $this->makeStudy($company);

            $this->actingAs($this->makeUser($role, $company))->delete($this->studyUrl($company, $study->id))->assertRedirect();

            $this->assertSame(0, $this->studyCount($company), $role);
        }
    }

    // ── Company boundaries ────────────────────────────────────────────────────

    public function test_a_user_cannot_open_another_companys_studies_or_results(): void
    {
        $mine  = $this->makeCompany();
        $other = $this->makeCompany();
        $study = $this->makeStudy($other, ['name' => 'Secret study']);

        foreach ($this->usersOfEveryRole($mine) as $role => $user) {
            foreach ([$this->studyUrl($other), $this->studyUrl($other, $study->id, 'results'),
                      $this->studyUrl($other, $study->id, 'general-assumptions'), "/companies/{$other->id}"] as $url) {
                $this->actingAs($user)->get($url)->assertForbidden("{$role} opened {$url}");
            }
        }
    }

    public function test_a_user_cannot_change_or_delete_another_companys_study(): void
    {
        $mine  = $this->makeCompany();
        $other = $this->makeCompany();
        $study = $this->makeStudy($other);
        $user  = $this->makeUser('company_admin', $mine);

        $this->actingAs($user)->delete($this->studyUrl($other, $study->id))->assertForbidden();
        $this->actingAs($user)->post($this->studyUrl($other, $study->id, 'sales/leasing'), ['rows' => [$this->leasingRow()]])->assertForbidden();
        $this->actingAs($user)->post($this->studyUrl($other), $this->studyForm())->assertForbidden();

        $this->assertTrue(DB::table('financial_studies')->where('id', $study->id)->exists());
        $this->assertSame(0, DB::table('leasing_projection_rows')->where('study_id', $study->id)->count());
        $this->assertSame(1, $this->studyCount($other));
    }

    public function test_the_members_of_a_company_can_open_their_own_company_page(): void
    {
        $company = $this->makeCompany();

        foreach ($this->usersOfEveryRole($company) as $role => $user) {
            $this->actingAs($user)->get("/companies/{$company->id}")->assertOk();
        }
    }

    // ── Company management is the super admin's ──────────────────────────────

    public function test_only_the_super_admin_manages_companies(): void
    {
        $company = $this->makeCompany();

        foreach ($this->usersOfEveryRole($company) as $role => $user) {
            $this->actingAs($user)->get('/companies')->assertForbidden();
            $this->actingAs($user)->get('/companies/create')->assertForbidden();
            $this->actingAs($user)->get("/companies/{$company->id}/edit")->assertForbidden();
            $this->actingAs($user)->post('/companies', ['name' => "Company by {$role}"])->assertForbidden();
            $this->actingAs($user)->put("/companies/{$company->id}", ['name' => 'Renamed'])->assertForbidden();
            $this->actingAs($user)->delete("/companies/{$company->id}")->assertForbidden();
        }

        $this->assertSame(1, Company::count());
        $this->assertNotSame('Renamed', $company->refresh()->name);
    }

    // ── What each role may do inside its company ─────────────────────────────

    public function test_a_viewer_can_read_but_not_create_change_or_delete(): void
    {
        $company = $this->makeCompany();
        $study   = $this->makeStudy($company);
        $viewer  = $this->makeUser('viewer', $company);

        foreach (['', "/{$study->id}/results", "/{$study->id}/general-assumptions", "/{$study->id}/sales/leasing", "/{$study->id}/results/export"] as $page) {
            $this->actingAs($viewer)->get($this->studyUrl($company) . $page)->assertOk();
        }

        $this->actingAs($viewer)->post($this->studyUrl($company), $this->studyForm())->assertForbidden();
        $this->actingAs($viewer)->put($this->studyUrl($company, $study->id), $this->studyForm())->assertForbidden();
        $this->actingAs($viewer)->delete($this->studyUrl($company, $study->id))->assertForbidden();
        $this->actingAs($viewer)->post($this->studyUrl($company, $study->id, 'sales/leasing'), ['rows' => [$this->leasingRow()]])->assertForbidden();
        $this->actingAs($viewer)->post($this->studyUrl($company, $study->id, 'sales/leasing/calculate'))->assertForbidden();
        $this->actingAs($viewer)->post($this->studyUrl($company, $study->id, 'general-assumptions'), ['assumptions' => ['x' => 1]])->assertForbidden();
        $this->actingAs($viewer)->postJson($this->studyUrl($company, $study->id, 'results/actuals'), ['actuals' => [['month' => '2026-02', 'key' => 'a', 'value' => 1]]])->assertForbidden();
        $this->actingAs($viewer)->post($this->studyUrl($company, $study->id, 'set-active'))->assertForbidden();
        $this->actingAs($viewer)->post($this->studyUrl($company, $study->id, 'copy'), ['name' => 'Copy'])->assertForbidden();

        $this->assertSame(1, $this->studyCount($company));
        $this->assertSame(0, DB::table('leasing_projection_rows')->where('study_id', $study->id)->count());
        $this->assertSame(0, DB::table('study_actual_results')->where('study_id', $study->id)->count());
    }

    public function test_a_viewer_can_still_run_the_analysis_reports_that_save_nothing(): void
    {
        $company = $this->makeCompany();
        $viewer  = $this->makeUser('viewer', $company);

        // these buttons only calculate and show: they must not answer "forbidden" (an empty company may answer 422 or 200)
        foreach (["/companies/{$company->id}/expenses/reports/run", "/companies/{$company->id}/expenses/breakeven/calculate",
                  "/companies/{$company->id}/revenues/reports", "/companies/{$company->id}/sales/reports"] as $url) {
            $this->assertNotSame(403, $this->actingAs($viewer)->postJson($url, [])->getStatusCode(), $url);
        }
    }

    public function test_an_analyst_enters_and_calculates_data_but_cannot_delete_or_change_settings(): void
    {
        $company = $this->makeCompany();
        $study   = $this->makeStudy($company, ['products' => ['leasing']]);
        $analyst = $this->makeUser('analyst', $company);
        $url     = $this->studyUrl($company, $study->id, 'sales/leasing');

        $this->actingAs($analyst)->post($url, ['rows' => [$this->leasingRow()]])->assertRedirect();
        $this->actingAs($analyst)->post($url . '/calculate')->assertRedirect();
        $this->actingAs($analyst)->post($this->studyUrl($company, $study->id, 'general-assumptions'), ['assumptions' => ['margin_leasing' => [2]]])->assertRedirect();
        $this->assertGreaterThan(0, DB::table('leasing_projection_results')->where('study_id', $study->id)->count());

        $this->actingAs($analyst)->delete($this->studyUrl($company, $study->id))->assertForbidden();
        $this->actingAs($analyst)->post("/companies/{$company->id}/settings/leasing-products", ['name' => 'X'])->assertForbidden();
        $this->actingAs($analyst)->post("/companies/{$company->id}/settings/seed-defaults")->assertForbidden();
        $this->assertSame(1, $this->studyCount($company));
    }

    public function test_a_manager_and_a_company_admin_may_change_the_company_settings(): void
    {
        $company = $this->makeCompany();

        foreach (['manager', 'company_admin'] as $role) {
            $status = $this->actingAs($this->makeUser($role, $company))->post("/companies/{$company->id}/settings/leasing-products", [])->getStatusCode();

            $this->assertNotSame(403, $status, $role);                                   // reaches the form checks (validation), not the role check
        }
    }

    // ── Deactivated users and companies ──────────────────────────────────────

    public function test_a_deactivated_user_cannot_sign_in(): void
    {
        $user = $this->makeUser('analyst', null, ['is_active' => false]);

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_a_user_of_a_deactivated_company_cannot_sign_in(): void
    {
        $company = $this->makeCompany(['is_active' => false]);
        $user    = $this->makeUser('viewer', $company);

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_a_user_deactivated_while_signed_in_is_signed_out_on_the_next_page(): void
    {
        $company = $this->makeCompany();
        $user    = $this->makeUser('manager', $company);
        $this->actingAs($user)->get($this->studyUrl($company))->assertOk();

        $user->forceFill(['is_active' => false])->save();

        $this->actingAs($user->refresh())->get($this->studyUrl($company))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_a_company_deactivated_while_its_users_are_signed_in_signs_them_out(): void
    {
        $company = $this->makeCompany();
        $user    = $this->makeUser('viewer', $company);
        $company->forceFill(['is_active' => false])->save();

        $this->actingAs($user->refresh())->get($this->studyUrl($company))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_active_users_of_active_companies_still_sign_in_normally(): void
    {
        $user = $this->makeUser('analyst');

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($user);
    }

    public function test_the_super_admin_is_not_blocked_by_company_rules(): void
    {
        $company = $this->makeCompany(['is_active' => false]);
        $study   = $this->makeStudy($company);
        $admin   = $this->makeSuperAdmin();

        $this->actingAs($admin)->get($this->studyUrl($company, $study->id, 'results'))->assertOk();
        $this->actingAs($admin)->delete($this->studyUrl($company, $study->id))->assertRedirect();

        $this->assertSame(0, $this->studyCount($company));
    }
}
