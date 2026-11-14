<?php

namespace Tests\Concerns;

use App\Models\Company;
use App\Models\FinancialStudy;
use App\Models\User;
use Illuminate\Testing\TestResponse;

// ══════════════════════════════════════════════════════════════════
//  FinVero NBFS — shared test helpers (Concern)
//  Location: tests/Concerns/BuildsCompany.php
//
//  Use inside any test class:   use BuildsCompany;
//  Gives ready-made companies, users (any role) and an empty study,
//  so each test starts from a clean, known situation.
// ══════════════════════════════════════════════════════════════════
trait BuildsCompany
{
    private int $sequence = 0;

    /** A company with a unique name. Pass any column to override. */
    protected function makeCompany(array $attributes = []): Company
    {
        $this->sequence++;

        return Company::create(array_merge([
            'name'      => 'Test Company ' . $this->sequence . '-' . uniqid(),
            'currency'  => 'EGP',
            'is_active' => true,
        ], $attributes));
    }

    /**
     * A verified, active user. $role: company_admin | manager | analyst | viewer.
     * With no company given, a new company is created for the user.
     */
    protected function makeUser(string $role = 'analyst', ?Company $company = null, array $attributes = []): User
    {
        $this->sequence++;
        $company ??= $this->makeCompany();

        $user = new User(array_merge([
            'name'       => ucfirst($role) . ' User ' . $this->sequence,
            'email'      => $role . $this->sequence . '-' . uniqid() . '@example.test',
            'password'   => 'password',
            'company_id' => $company->id,
            'role'       => $role,
            'is_active'  => true,
        ], $attributes));
        $user->forceFill(['email_verified_at' => now()])->save();

        return $user->refresh();
    }

    /** The platform owner: sees every company, no company of his own. */
    protected function makeSuperAdmin(array $attributes = []): User
    {
        $this->sequence++;

        $user = new User(array_merge([
            'name'           => 'Super Admin ' . $this->sequence,
            'email'          => 'super' . $this->sequence . '-' . uniqid() . '@example.test',
            'password'       => 'password',
            'is_super_admin' => true,
            'is_active'      => true,
        ], $attributes));
        $user->forceFill(['email_verified_at' => now()])->save();

        return $user->refresh();
    }

    /** An empty one-year study starting 2026-01-01 (no streams, no results yet). */
    protected function makeStudy(Company $company, array $attributes = []): FinancialStudy
    {
        $this->sequence++;

        return FinancialStudy::forceCreate(array_merge([
            'company_id'          => $company->id,
            'name'                => 'Test Study ' . $this->sequence,
            'study_currency'      => 'EGP',
            'study_start_date'    => '2026-01-01',
            'duration_years'      => 1,
            'study_end_date'      => '2026-12-31',
            'corporate_tax_rate'  => 22.5,
            'general_assumptions' => [],
        ], $attributes))->refresh();
    }

    /** The props of an Inertia page as plain arrays. @return array<string,mixed> */
    protected function props(TestResponse $response): array
    {
        $page = $response->viewData('page');

        return json_decode(is_string($page) ? $page : json_encode($page), true)['props'];
    }
}
