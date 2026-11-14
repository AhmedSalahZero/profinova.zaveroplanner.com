<?php

namespace Tests\Feature\Security;

use App\Models\User;
use PHPUnit\Framework\Attributes\Group;
use Tests\Concerns\BuildsCompany;
use Tests\Feature\Security\Support\AttacksFinVero;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  FinVero NBFS — SECURITY ATTACK: who may manage users and companies
//  Location: tests/Feature/Security/CompanyAdministrationSecurityTest.php
//
//  The most valuable thing an attacker wants is more power: become an
//  administrator, join another company, or reach the super admin screens.
// ══════════════════════════════════════════════════════════════════
#[Group('security')]
class CompanyAdministrationSecurityTest extends TestCase
{
    use AttacksFinVero;
    use BuildsCompany;

    private function newUser(int $companyId, string $role = 'viewer', array $extra = []): array
    {
        return array_merge([
            'name' => 'New Person', 'email' => 'new'.uniqid().'@example.test',
            'password' => 'Str0ng-Passw0rd!', 'password_confirmation' => 'Str0ng-Passw0rd!',
            'company_id' => $companyId, 'role' => $role,
        ], $extra);
    }

    /* ── platform-owner screens ───────────────────────────────────── */

    public function test_only_the_super_admin_opens_the_companies_screens(): void
    {
        $company = $this->makeCompany();
        $admin = $this->makeUser('company_admin', $company);

        foreach ([['GET', '/companies'], ['GET', '/companies/create'], ['POST', '/companies'],
                  ['GET', "/companies/{$company->id}/edit"], ['PUT', "/companies/{$company->id}"], ['DELETE', "/companies/{$company->id}"]] as [$verb, $address]) {
            $this->assertSame(403, $this->fire($admin, $verb, $address)->getStatusCode(), "{$verb} {$address} must be super-admin only");
        }

        $this->assertNotNull($company->fresh(), 'The company was deleted by a company admin.');
    }

    public function test_the_super_admin_does_open_them(): void
    {
        $this->fire($this->makeSuperAdmin(), 'GET', '/companies')->assertOk();
    }

    /* ── user management ──────────────────────────────────────────── */

    public function test_only_company_admins_and_the_super_admin_manage_users(): void
    {
        $company = $this->makeCompany();
        $other = $this->makeUser('viewer', $company);

        foreach (['manager', 'analyst', 'viewer'] as $role) {
            $user = $this->makeUser($role, $company);
            foreach ([['GET', '/users'], ['GET', '/users/create'], ['POST', '/users', $this->newUser($company->id)],
                      ['GET', "/users/{$other->id}/edit"], ['PUT', "/users/{$other->id}", []],
                      ['DELETE', "/users/{$other->id}"], ['PATCH', "/users/{$other->id}/toggle-active"]] as $call) {
                $status = $this->fire($user, $call[0], $call[1], $call[2] ?? [])->getStatusCode();
                $this->assertContains($status, [403], "{$role}: {$call[0]} {$call[1]} -> HTTP {$status}");
            }
        }

        $this->assertTrue($other->fresh()->is_active);
        $this->assertDatabaseHas('users', ['id' => $other->id]);
    }

    public function test_a_company_admin_can_not_create_a_user_in_another_company(): void
    {
        $a = $this->makeCompany();
        $b = $this->makeCompany();
        $admin = $this->makeUser('company_admin', $a);
        $before = User::where('company_id', $b->id)->count();

        $this->fire($admin, 'POST', '/users', $this->newUser($b->id))->assertForbidden();

        $this->assertSame($before, User::where('company_id', $b->id)->count());
    }

    public function test_a_company_admin_can_not_edit_move_delete_or_deactivate_a_user_of_another_company(): void
    {
        $a = $this->makeCompany();
        $b = $this->makeCompany();
        $admin = $this->makeUser('company_admin', $a);
        $victim = $this->makeUser('analyst', $b);

        $this->fire($admin, 'GET', "/users/{$victim->id}/edit")->assertForbidden();
        $this->fire($admin, 'PUT', "/users/{$victim->id}", $this->newUser($a->id) + ['id' => $victim->id])->assertForbidden();
        $this->fire($admin, 'PATCH', "/users/{$victim->id}/toggle-active")->assertForbidden();
        $this->fire($admin, 'DELETE', "/users/{$victim->id}")->assertForbidden();

        $fresh = $victim->fresh();
        $this->assertNotNull($fresh);
        $this->assertSame($b->id, $fresh->company_id);
        $this->assertTrue($fresh->is_active);
        $this->assertSame('analyst', $fresh->role);
    }

    public function test_a_company_admin_can_not_move_a_colleague_into_another_company(): void
    {
        $a = $this->makeCompany();
        $b = $this->makeCompany();
        $admin = $this->makeUser('company_admin', $a);
        $colleague = $this->makeUser('viewer', $a);

        $this->fire($admin, 'PUT', "/users/{$colleague->id}", $this->newUser($b->id, 'viewer', ['email' => $colleague->email]))->assertForbidden();

        $this->assertSame($a->id, $colleague->fresh()->company_id);
    }

    public function test_a_company_admin_can_not_make_anybody_a_super_admin(): void
    {
        $company = $this->makeCompany();
        $admin = $this->makeUser('company_admin', $company);
        $colleague = $this->makeUser('viewer', $company);

        $this->fire($admin, 'PUT', "/users/{$colleague->id}", $this->newUser($company->id, 'viewer', ['email' => $colleague->email, 'is_super_admin' => true]));
        $this->fire($admin, 'POST', '/users', $this->newUser($company->id, 'viewer', ['email' => 'wannabe@example.test', 'is_super_admin' => true]));

        $this->assertFalse((bool) $colleague->fresh()->is_super_admin);
        $created = User::where('email', 'wannabe@example.test')->first();
        $this->assertTrue($created === null || ! $created->is_super_admin, 'A user was created as super admin by a company admin.');
    }

    public function test_a_role_outside_the_four_known_roles_is_refused(): void
    {
        $company = $this->makeCompany();
        $admin = $this->makeUser('company_admin', $company);

        foreach (['super_admin', 'owner', 'root', ''] as $role) {
            $this->fire($admin, 'POST', '/users', $this->newUser($company->id, $role, ['email' => "r{$role}@example.test"]))->assertStatus(422);
        }
    }

    public function test_no_company_can_have_more_than_three_company_admins(): void
    {
        $company = $this->makeCompany();
        $admin = $this->makeUser('company_admin', $company);
        $this->makeUser('company_admin', $company);
        $this->makeUser('company_admin', $company);

        $this->fire($admin, 'POST', '/users', $this->newUser($company->id, 'company_admin'))->assertStatus(422);

        $this->assertSame(3, User::where('company_id', $company->id)->where('role', 'company_admin')->count());
    }

    public function test_a_company_admin_can_not_delete_or_deactivate_themselves(): void
    {
        $company = $this->makeCompany();
        $admin = $this->makeUser('company_admin', $company);

        $this->fire($admin, 'DELETE', "/users/{$admin->id}")->assertForbidden();
        $this->fire($admin, 'PATCH', "/users/{$admin->id}/toggle-active")->assertForbidden();

        $this->assertTrue($admin->fresh()->is_active);
    }

    public function test_a_company_admin_can_manage_their_own_people_so_the_checks_above_are_not_vacuous(): void
    {
        $company = $this->makeCompany();
        $admin = $this->makeUser('company_admin', $company);
        $colleague = $this->makeUser('viewer', $company);

        $this->fire($admin, 'GET', '/users')->assertOk();
        $this->assertContains($this->fire($admin, 'PATCH', "/users/{$colleague->id}/toggle-active")->getStatusCode(), [200, 302]);
        $this->assertFalse($colleague->fresh()->is_active);
    }

    /* ── own profile ──────────────────────────────────────────────── */

    public function test_the_profile_form_can_not_be_used_to_change_role_company_or_power(): void
    {
        $a = $this->makeCompany();
        $b = $this->makeCompany();
        $user = $this->makeUser('viewer', $a);

        $this->actingAs($user)->patch('/profile', [
            'name' => 'Renamed', 'email' => $user->email,
            'role' => 'company_admin', 'company_id' => $b->id, 'is_super_admin' => true, 'is_active' => false, 'max_users' => 999,
        ]);

        $fresh = $user->fresh();
        $this->assertSame('viewer', $fresh->role);
        $this->assertSame($a->id, $fresh->company_id);
        $this->assertFalse((bool) $fresh->is_super_admin);
        $this->assertTrue((bool) $fresh->is_active);
    }

    public function test_changing_the_email_in_the_profile_requires_verifying_it_again(): void
    {
        $user = $this->makeUser('viewer');

        $this->actingAs($user)->patch('/profile', ['name' => $user->name, 'email' => 'moved'.uniqid().'@example.test']);

        $this->assertNull($user->fresh()->email_verified_at);
    }

    public function test_the_account_can_only_be_deleted_with_the_current_password(): void
    {
        $user = $this->makeUser('viewer');

        $this->actingAs($user)->delete('/profile', ['password' => 'wrong-password']);

        $this->assertDatabaseHas('users', ['id' => $user->id]);
    }
}
