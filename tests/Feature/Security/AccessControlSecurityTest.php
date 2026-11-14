<?php

namespace Tests\Feature\Security;

use App\Models\UserTask;
use PHPUnit\Framework\Attributes\Group;
use Tests\Concerns\BuildsCompany;
use Tests\Feature\Security\Support\AttacksFinVero;
use Tests\Feature\Security\Support\Finding;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  FinVero NBFS — SECURITY ATTACK: roles, modules and personal data
//  Location: tests/Feature/Security/AccessControlSecurityTest.php
//
//  Inside ONE company: what may a viewer, an analyst, a manager do?
//  Is a module the super admin switched off really closed? Can one user
//  touch another user's personal tasks?
// ══════════════════════════════════════════════════════════════════
#[Group('security')]
class AccessControlSecurityTest extends TestCase
{
    use AttacksFinVero;
    use BuildsCompany;

    /** Buttons that only calculate and show a result; the code lets a viewer press them. */
    private const READ_ONLY_ACTIONS = [
        'company.sales.store-report', 'company.revenues.run-report', 'company.expenses.reports.run',
        'company.expenses.breakeven.calculate', 'company.credit-rating.calculate', 'company.customer-credit.calculate',
    ];

    /* ── roles ────────────────────────────────────────────────────── */

    public function test_a_viewer_can_not_save_change_or_delete_anything_in_their_own_company(): void
    {
        $company = $this->makeCompany();
        $viewer = $this->makeUser('viewer', $company);
        $study = $this->makeStudy($company);

        $slipped = [];

        foreach ($this->companyRoutes() as $route) {
            $name = (string) $route->getName();
            if (in_array($name, self::READ_ONLY_ACTIONS, true)) {
                continue;
            }
            foreach ($this->verbsOf($route) as $verb) {
                if (! $this->isWriteVerb($verb)) {
                    continue;
                }
                $status = $this->fire($viewer, $verb, $this->addressFor($route, $company->id, $study->id))->getStatusCode();
                if (! in_array($status, [403, 404], true)) {
                    $slipped[] = "{$verb} /{$route->uri()}  [{$name}]  -> HTTP {$status}";
                }
            }
        }

        $this->assertSame([], $slipped, Finding::message(
            'SEC-ROLE-VIEWER', 'HIGH', 'A read-only Viewer got past the role check on a write action', $slipped,
            'A Viewer is meant to look, not to change figures that go to management or the board.',
            'The role.permissions middleware must wrap the route.'
        ));
    }

    public function test_an_analyst_can_enter_data_but_can_not_delete_or_change_settings(): void
    {
        $company = $this->makeCompany();
        $analyst = $this->makeUser('analyst', $company);
        $study = $this->makeStudy($company);

        $slipped = [];

        foreach ($this->companyRoutes() as $route) {
            $name = (string) $route->getName();
            foreach ($this->verbsOf($route) as $verb) {
                if (! $this->isWriteVerb($verb)) {
                    continue;
                }
                $mustBeBlocked = $verb === 'DELETE' || str_starts_with($name, 'company.settings.');
                if (! $mustBeBlocked || in_array($name, self::READ_ONLY_ACTIONS, true)) {
                    continue;
                }
                $status = $this->fire($analyst, $verb, $this->addressFor($route, $company->id, $study->id))->getStatusCode();
                if (! in_array($status, [403, 404], true)) {
                    $slipped[] = "{$verb} /{$route->uri()}  [{$name}]  -> HTTP {$status}";
                }
            }
        }

        $this->assertSame([], $slipped, Finding::message(
            'SEC-ROLE-ANALYST', 'HIGH', 'An Analyst could delete data or change company settings', $slipped,
            'Deleting and settings are reserved for Manager and above.', 'The role.permissions middleware must wrap the route.'
        ));
    }

    public function test_a_viewer_is_still_allowed_to_read_so_the_role_test_is_not_vacuous(): void
    {
        $company = $this->makeCompany();
        $viewer = $this->makeUser('viewer', $company);

        $this->fire($viewer, 'GET', '/companies/'.$company->id.'/financial-studies')->assertOk();
    }

    public function test_a_viewer_can_not_delete_a_study_and_the_study_survives(): void
    {
        $company = $this->makeCompany();
        $viewer = $this->makeUser('viewer', $company);
        $study = $this->makeStudy($company);

        $this->fire($viewer, 'DELETE', "/companies/{$company->id}/financial-studies/{$study->id}")->assertForbidden();

        $this->assertDatabaseHas('financial_studies', ['id' => $study->id]);
    }

    public function test_a_manager_may_delete_a_study_in_their_company(): void
    {
        $company = $this->makeCompany();
        $manager = $this->makeUser('manager', $company);
        $study = $this->makeStudy($company);

        $status = $this->fire($manager, 'DELETE', "/companies/{$company->id}/financial-studies/{$study->id}")->getStatusCode();

        $this->assertNotContains($status, [403, 404], 'A manager must be allowed to delete (HTTP '.$status.').');
        $this->assertDatabaseMissing('financial_studies', ['id' => $study->id]);
    }

    /* ── modules ──────────────────────────────────────────────────── */

    public function test_a_module_switched_off_for_a_company_is_closed_on_the_server(): void
    {
        $company = $this->makeCompany(['enabled_features' => ['financial_studies']]);   // everything else off
        $admin = $this->makeUser('company_admin', $company);

        $closed = [
            '/companies/'.$company->id.'/sales',
            '/companies/'.$company->id.'/revenues',
            '/companies/'.$company->id.'/expenses',
            '/companies/'.$company->id.'/profitability',
            '/companies/'.$company->id.'/financial-statements/upload',
            '/companies/'.$company->id.'/kpis',
            '/companies/'.$company->id.'/projects',
            '/companies/'.$company->id.'/statistica',
            '/loan-engine', '/discount-calculator', '/product-mix',
            '/companies/'.$company->id.'/tools/credit-rating',
            '/companies/'.$company->id.'/tools/customer-credit',
        ];

        $open = [];
        foreach ($closed as $address) {
            $status = $this->fire($admin, 'GET', $address)->getStatusCode();
            if ($status !== 403) {
                $open[] = "{$address} -> HTTP {$status}";
            }
        }

        $this->assertSame([], $open, Finding::message(
            'SEC-MODULE-OFF', 'MEDIUM', 'A module the super admin switched off still opens by address', $open,
            'The side menu hides the module but the server serves it: a company can use what it did not buy.',
            'Add the route-name prefix to EnsureModuleEnabled::MODULE_OF_ROUTE.'
        ));

        $this->fire($admin, 'GET', '/companies/'.$company->id.'/financial-studies')->assertOk();   // the one that is on
    }

    public function test_a_company_with_no_feature_list_has_every_module(): void
    {
        $company = $this->makeCompany(['enabled_features' => null]);
        $admin = $this->makeUser('company_admin', $company);

        $this->assertNotSame(403, $this->fire($admin, 'GET', '/loan-engine')->getStatusCode());
    }

    public function test_the_company_page_can_not_be_used_to_switch_features_on(): void
    {
        $company = $this->makeCompany(['enabled_features' => ['financial_studies']]);
        $admin = $this->makeUser('company_admin', $company);

        $this->fire($admin, 'PUT', '/companies/'.$company->id, ['name' => 'x', 'enabled_features' => ['sales_analysis']])->assertForbidden();

        $this->assertSame(['financial_studies'], $company->fresh()->enabled_features);
    }

    /* ── personal tasks ───────────────────────────────────────────── */

    public function test_one_user_can_not_read_change_or_delete_another_users_task(): void
    {
        $company = $this->makeCompany();
        $owner = $this->makeUser('analyst', $company);
        $intruder = $this->makeUser('analyst', $company);
        $task = UserTask::create(['user_id' => $owner->id, 'title' => 'Private plan', 'priority' => 'high', 'status' => 'not_started']);

        $this->fire($intruder, 'PUT', "/tasks/{$task->id}", ['title' => 'Hacked', 'priority' => 'low', 'status' => 'completed'])->assertForbidden();
        $this->fire($intruder, 'PATCH', "/tasks/{$task->id}/status", ['status' => 'completed'])->assertForbidden();
        $this->fire($intruder, 'DELETE', "/tasks/{$task->id}")->assertForbidden();

        $fresh = $task->fresh();
        $this->assertNotNull($fresh, 'The task was deleted by someone else.');
        $this->assertSame('Private plan', $fresh->title);
        $this->assertSame('not_started', $fresh->status);
    }

    public function test_the_task_list_never_contains_other_peoples_tasks(): void
    {
        $company = $this->makeCompany();
        $owner = $this->makeUser('analyst', $company);
        $other = $this->makeUser('analyst', $company);
        UserTask::create(['user_id' => $owner->id, 'title' => 'SECRET-TASK-TITLE', 'priority' => 'high', 'status' => 'not_started']);

        $body = $this->fire($other, 'GET', '/tasks')->getContent();

        $this->assertStringNotContainsString('SECRET-TASK-TITLE', (string) $body);
    }

    public function test_the_task_form_lists_only_my_own_company_and_refuses_a_foreign_one(): void
    {
        $mine = $this->makeCompany(['name' => 'My Own Finance Co']);
        $theirs = $this->makeCompany(['name' => 'RIVAL-CUSTOMER-NAME']);
        $user = $this->makeUser('analyst', $mine);

        $body = (string) $this->fire($user, 'GET', '/tasks')->getContent();
        $this->assertStringNotContainsString('RIVAL-CUSTOMER-NAME', $body, Finding::message(
            'SEC-TASK-COMPANIES', 'MEDIUM', 'The Tasks page lists the names of every customer company', ['GET /tasks -> companies'],
            'A customer could see who else uses the platform.', 'List only the user\'s own company.'));

        $this->fire($user, 'POST', '/tasks', ['title' => 't', 'priority' => 'low', 'status' => 'not_started', 'company_id' => $theirs->id])->assertStatus(422);
    }
}
