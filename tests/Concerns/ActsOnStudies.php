<?php

namespace Tests\Concerns;

use App\Models\Company;
use App\Models\User;
use Illuminate\Support\Facades\DB;

// ══════════════════════════════════════════════════════════════════
//  FinVero NBFS — helpers for the screen / HTTP tests
//  Location: tests/Concerns/ActsOnStudies.php
//  Use together with BuildsCompany. Every request goes through the
//  real routes, middleware and controllers, exactly as in the browser.
// ══════════════════════════════════════════════════════════════════
trait ActsOnStudies
{
    /** The fields the "New study" form posts. */
    protected function studyForm(array $override = []): array
    {
        return array_merge([
            'name'                  => 'Test Study',
            'study_currency'        => 'EGP',
            'start_date'            => '2026-01',
            'duration_years'        => 2,
            'corporate_tax_rate'    => 22.5,
            'salary_tax_rate'       => 10,
            'social_insurance_rate' => 11,
            'revenue_streams'       => ['leasing'],
            'submit_button'         => 'save',
        ], $override);
    }

    /** Address of a company-scoped page, e.g. studyUrl($company, $study, 'sales/leasing'). */
    protected function studyUrl(Company|int $company, int $study = 0, string $page = ''): string
    {
        $companyId = $company instanceof Company ? $company->id : $company;
        $url       = "/companies/{$companyId}/financial-studies";

        return $study ? "{$url}/{$study}" . ($page !== '' ? "/{$page}" : '') : $url;
    }

    /** One Leasing row as the Leasing page posts it (1,000,000 disbursed in the first month). */
    protected function leasingRow(array $override = []): array
    {
        return array_merge([
            'investing_category'   => 'Real Estate',
            'loan_nature'          => 'fixed_at_end',
            'loan_type'            => 'normal',
            'installment_interval' => 'monthly',
            'tenor_months'         => 24,
            'grace_months'         => 0,
            'spread_rate'          => 2,
            'monthly_amounts'      => [1000000],
        ], $override);
    }

    protected function studyCount(Company|int $company): int
    {
        return DB::table('financial_studies')->where('company_id', $company instanceof Company ? $company->id : $company)->count();
    }

    /** The Inertia page name of a response, e.g. "FinancialStudies/Index". */
    protected function pageName($response): string
    {
        $page = $response->viewData('page');

        return json_decode(is_string($page) ? $page : json_encode($page), true)['component'];
    }

    /** Roles and the users that carry them, all in the same company. @return array<string,User> */
    protected function usersOfEveryRole(Company $company): array
    {
        return [
            'company_admin' => $this->makeUser('company_admin', $company),
            'manager'       => $this->makeUser('manager', $company),
            'analyst'       => $this->makeUser('analyst', $company),
            'viewer'        => $this->makeUser('viewer', $company),
        ];
    }
}
