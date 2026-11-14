<?php

namespace Tests\Feature\Access;

use App\Models\User;
use Tests\Concerns\ActsOnStudies;
use Tests\Concerns\BuildsCompany;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  FinVero NBFS — Users page rules
//  Location: tests/Feature/Access/UserManagementTest.php
//
//  · Super admin manages every user of every company.
//  · A Company Admin manages only the users of his own company.
//  · Manager, Analyst and Viewer cannot manage users at all.
//  · A company can have at most 3 Company Admins.
//  · A Company Admin may have a user limit; nobody can delete or deactivate himself.
// ══════════════════════════════════════════════════════════════════
class UserManagementTest extends TestCase
{
    use ActsOnStudies;
    use BuildsCompany;

    private function newUser(int $companyId, array $override = []): array
    {
        $n = uniqid();

        return array_merge([
            'name' => "New User {$n}", 'email' => "new{$n}@example.test", 'password' => 'secret-pass-1',
            'password_confirmation' => 'secret-pass-1', 'company_id' => $companyId, 'role' => 'analyst', 'is_active' => true,
        ], $override);
    }

    public function test_only_company_admins_and_the_super_admin_open_the_users_pages(): void
    {
        $company = $this->makeCompany();

        $this->actingAs($this->makeUser('company_admin', $company))->get('/users')->assertOk();
        $this->actingAs($this->makeSuperAdmin())->get('/users')->assertOk();

        foreach (['manager', 'analyst', 'viewer'] as $role) {
            $user = $this->makeUser($role, $company);
            $this->actingAs($user)->get('/users')->assertForbidden();
            $this->actingAs($user)->get('/users/create')->assertForbidden();
            $this->actingAs($user)->post('/users', $this->newUser($company->id))->assertForbidden();
        }
    }

    public function test_a_company_admin_sees_only_the_users_of_his_own_company(): void
    {
        $mine  = $this->makeCompany();
        $other = $this->makeCompany();
        $admin = $this->makeUser('company_admin', $mine);
        $mate  = $this->makeUser('viewer', $mine);
        $this->makeUser('viewer', $other);

        $users = $this->props($this->actingAs($admin)->get('/users'))['users'];

        $this->assertEqualsCanonicalizing([$admin->id, $mate->id], array_column($users, 'id'));
    }

    public function test_the_super_admin_sees_the_users_of_every_company_but_no_super_admins(): void
    {
        $super = $this->makeSuperAdmin();
        $a     = $this->makeUser('viewer', $this->makeCompany());
        $b     = $this->makeUser('analyst', $this->makeCompany());

        $ids = array_column($this->props($this->actingAs($super)->get('/users'))['users'], 'id');

        $this->assertContains($a->id, $ids);
        $this->assertContains($b->id, $ids);
        $this->assertNotContains($super->id, $ids);
    }

    public function test_a_company_admin_creates_users_in_his_own_company(): void
    {
        $company = $this->makeCompany();
        $admin   = $this->makeUser('company_admin', $company);
        $data    = $this->newUser($company->id, ['role' => 'viewer']);

        $this->actingAs($admin)->post('/users', $data)->assertRedirect(route('users.index'));

        $created = User::where('email', $data['email'])->first();
        $this->assertSame('viewer', $created->role);
        $this->assertSame($company->id, $created->company_id);
        $this->assertTrue((bool) $created->is_active);
        $this->assertNotSame('secret-pass-1', $created->password);                     // stored hashed
    }

    public function test_a_company_admin_cannot_create_a_user_in_another_company(): void
    {
        $other = $this->makeCompany();
        $admin = $this->makeUser('company_admin', $this->makeCompany());
        $data  = $this->newUser($other->id);

        $this->actingAs($admin)->post('/users', $data)->assertForbidden();

        $this->assertNull(User::where('email', $data['email'])->first());
    }

    public function test_the_super_admin_can_create_a_user_in_any_company(): void
    {
        $company = $this->makeCompany();
        $data    = $this->newUser($company->id, ['role' => 'manager']);

        $this->actingAs($this->makeSuperAdmin())->post('/users', $data)->assertRedirect(route('users.index'));

        $this->assertSame($company->id, User::where('email', $data['email'])->value('company_id'));
    }

    public function test_user_creation_is_validated(): void
    {
        $company = $this->makeCompany();
        $admin   = $this->makeUser('company_admin', $company);
        $taken   = $this->makeUser('viewer', $company);

        $this->actingAs($admin)->post('/users', $this->newUser($company->id, ['email' => $taken->email]))->assertSessionHasErrors('email');
        $this->actingAs($admin)->post('/users', $this->newUser($company->id, ['password_confirmation' => 'different']))->assertSessionHasErrors('password');
        $this->actingAs($admin)->post('/users', $this->newUser($company->id, ['role' => 'super_admin']))->assertSessionHasErrors('role');
        $this->actingAs($admin)->post('/users', $this->newUser($company->id, ['password' => 'short', 'password_confirmation' => 'short']))->assertSessionHasErrors('password');
    }

    public function test_a_company_can_have_at_most_three_company_admins(): void
    {
        $company = $this->makeCompany();
        $admin   = $this->makeUser('company_admin', $company);
        $this->makeUser('company_admin', $company);
        $this->makeUser('company_admin', $company);                                    // 3 admins now
        $data = $this->newUser($company->id, ['role' => 'company_admin']);

        $this->actingAs($admin)->post('/users', $data)->assertStatus(422);

        $this->assertNull(User::where('email', $data['email'])->first());
    }

    public function test_the_user_limit_of_a_company_admin_is_enforced(): void
    {
        $company = $this->makeCompany();
        $admin   = $this->makeUser('company_admin', $company, ['max_users' => 2]);
        $this->makeUser('viewer', $company);                                           // admin + 1 = 2 users: limit reached
        $data = $this->newUser($company->id);

        $this->actingAs($admin)->post('/users', $data)->assertStatus(422);

        $this->assertNull(User::where('email', $data['email'])->first());
    }

    public function test_a_company_admin_cannot_edit_or_delete_users_of_another_company(): void
    {
        $admin  = $this->makeUser('company_admin', $this->makeCompany());
        $victim = $this->makeUser('viewer', $this->makeCompany());

        $this->actingAs($admin)->get("/users/{$victim->id}/edit")->assertForbidden();
        $this->actingAs($admin)->put("/users/{$victim->id}", $this->newUser($victim->company_id, ['email' => $victim->email]))->assertForbidden();
        $this->actingAs($admin)->delete("/users/{$victim->id}")->assertForbidden();
        $this->actingAs($admin)->patch("/users/{$victim->id}/toggle-active")->assertForbidden();

        $this->assertNotNull(User::find($victim->id));
        $this->assertTrue((bool) $victim->refresh()->is_active);
    }

    public function test_a_company_admin_can_deactivate_and_reactivate_a_user_of_his_company(): void
    {
        $company = $this->makeCompany();
        $admin   = $this->makeUser('company_admin', $company);
        $user    = $this->makeUser('analyst', $company);

        $this->actingAs($admin)->patch("/users/{$user->id}/toggle-active");
        $this->assertFalse((bool) $user->refresh()->is_active);

        $this->actingAs($admin)->patch("/users/{$user->id}/toggle-active");
        $this->assertTrue((bool) $user->refresh()->is_active);
    }

    public function test_nobody_can_delete_or_deactivate_himself(): void
    {
        $admin = $this->makeUser('company_admin');

        $this->actingAs($admin)->delete("/users/{$admin->id}")->assertForbidden();
        $this->actingAs($admin)->patch("/users/{$admin->id}/toggle-active")->assertForbidden();

        $this->assertNotNull(User::find($admin->id));
        $this->assertTrue((bool) $admin->refresh()->is_active);
    }

    public function test_a_company_admin_can_delete_a_user_of_his_company(): void
    {
        $company = $this->makeCompany();
        $user    = $this->makeUser('viewer', $company);

        $this->actingAs($this->makeUser('company_admin', $company))->delete("/users/{$user->id}")->assertRedirect(route('users.index'));

        $this->assertNull(User::find($user->id));
    }

    public function test_changing_a_role_works_and_a_blank_password_keeps_the_old_one(): void
    {
        $company = $this->makeCompany();
        $admin   = $this->makeUser('company_admin', $company);
        $user    = $this->makeUser('viewer', $company);
        $oldHash = $user->password;

        $this->actingAs($admin)->put("/users/{$user->id}", [
            'name' => $user->name, 'email' => $user->email, 'company_id' => $company->id, 'role' => 'manager', 'password' => '',
        ])->assertRedirect(route('users.index'));

        $user->refresh();
        $this->assertSame('manager', $user->role);
        $this->assertSame($oldHash, $user->password);
    }
}
