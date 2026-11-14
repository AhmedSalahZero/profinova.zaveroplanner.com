<?php

namespace Tests\Unit;

use App\Models\User;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\BuildsCompany;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  FinVero NBFS — User roles and permissions
//  Location: tests/Unit/UserRolesTest.php
//  Who may manage users, write, delete, and see which company.
//  Roles: company_admin / manager / analyst / viewer (+ super admin).
// ══════════════════════════════════════════════════════════════════
class UserRolesTest extends TestCase
{
    use BuildsCompany;

    public static function rolePermissions(): array
    {
        //                         role              manageUsers write  delete
        return [
            'company admin' => ['company_admin', true,  true,  true],
            'manager'       => ['manager',       false, true,  true],
            'analyst'       => ['analyst',       false, true,  false],
            'viewer'        => ['viewer',        false, false, false],
        ];
    }

    #[DataProvider('rolePermissions')]
    public function test_each_role_gets_the_right_permissions(string $role, bool $manage, bool $write, bool $delete): void
    {
        $user = new User(['role' => $role]);

        $this->assertSame($manage, $user->canManageUsers());
        $this->assertSame($write, $user->canWrite());
        $this->assertSame($delete, $user->canDelete());
    }

    public function test_super_admin_can_do_everything(): void
    {
        $user = new User(['is_super_admin' => true]);

        $this->assertTrue($user->canManageUsers());
        $this->assertTrue($user->canWrite());
        $this->assertTrue($user->canDelete());
    }

    public function test_role_helpers_match_the_role(): void
    {
        $this->assertTrue((new User(['role' => 'company_admin']))->isCompanyAdmin());
        $this->assertTrue((new User(['role' => 'manager']))->isManager());
        $this->assertTrue((new User(['role' => 'analyst']))->isAnalyst());
        $this->assertTrue((new User(['role' => 'viewer']))->isViewer());
        $this->assertFalse((new User(['role' => 'viewer']))->isManager());
    }

    public function test_a_user_only_reaches_his_own_company(): void
    {
        $mine  = $this->makeCompany();
        $other = $this->makeCompany();
        $user  = $this->makeUser('analyst', $mine);

        $this->assertTrue($user->hasCompanyAccess($mine->id));
        $this->assertFalse($user->hasCompanyAccess($other->id));
    }

    public function test_an_inactive_user_has_no_company_access(): void
    {
        $company = $this->makeCompany();
        $user    = $this->makeUser('analyst', $company, ['is_active' => false]);

        $this->assertFalse($user->hasCompanyAccess($company->id));
    }

    public function test_super_admin_reaches_every_company(): void
    {
        $admin = $this->makeSuperAdmin();

        $this->assertTrue($admin->hasCompanyAccess($this->makeCompany()->id));
        $this->assertTrue($admin->hasCompanyAccess($this->makeCompany()->id));
    }

    public function test_user_limit_is_off_when_max_users_is_empty(): void
    {
        $company = $this->makeCompany();
        $admin   = $this->makeUser('company_admin', $company, ['max_users' => null]);
        $this->makeUser('analyst', $company);

        $this->assertFalse($admin->isAtUserLimit());
    }

    public function test_user_limit_is_reached_at_max_users(): void
    {
        $company = $this->makeCompany();
        $admin   = $this->makeUser('company_admin', $company, ['max_users' => 3]);
        $this->makeUser('analyst', $company);

        $this->assertSame(2, $admin->companyUserCount());
        $this->assertFalse($admin->isAtUserLimit());

        $this->makeUser('viewer', $company);

        $this->assertSame(3, $admin->companyUserCount());
        $this->assertTrue($admin->isAtUserLimit());
    }

    public function test_super_admins_do_not_count_toward_the_company_limit(): void
    {
        $company = $this->makeCompany();
        $admin   = $this->makeUser('company_admin', $company, ['max_users' => 2]);
        $this->makeSuperAdmin(['company_id' => $company->id]);

        $this->assertSame(1, $admin->companyUserCount());
        $this->assertFalse($admin->isAtUserLimit());
    }

    public function test_a_user_without_a_company_counts_zero(): void
    {
        $this->assertSame(0, $this->makeSuperAdmin()->companyUserCount());
    }
}
