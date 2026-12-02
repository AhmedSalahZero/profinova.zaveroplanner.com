<?php

namespace Tests\Feature\Studies;

use Illuminate\Support\Facades\DB;
use Tests\Concerns\ActsOnStudies;
use Tests\Concerns\BuildsCompany;
use Tests\Concerns\BuildsStreamPages;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  FinVero NBFS — Microfinance funding page and its loan report: nobody is hired before the operation start
//  Location: tests/Feature/Studies/MicrofinanceFundingOperationStartTest.php
//
//  The operation starts in February 2026. A hire stored in January (before the start) is ignored by the Microfinance
//  calculation, so February lends 1 officer × 20 cases × 25,000 = 500,000. The funding page and its loan report counted
//  him too, and showed 2 × 20 × 25,000 = 1,000,000 (the user's decision, 2026-12-02: as the calculation).
// ══════════════════════════════════════════════════════════════════
class MicrofinanceFundingOperationStartTest extends TestCase
{
    use ActsOnStudies;
    use BuildsCompany;
    use BuildsStreamPages;

    private function study(): array
    {
        [$company, $user, $study, $url] = $this->streamSetup('micro_finance', 'sales/microfinance/funding', ['operation_start_date' => '2026-02-01']);
        $hiring = array_fill(0, 24, 0);
        $hiring[0] = 1;   // January, before the operation start
        $cases = array_fill(0, 24, 0);
        $cases[1] = 20;   // February
        DB::table('microfinance_projection_configs')->insert([
            'study_id' => $study->id, 'planning_mode' => 'all_branches', 'existing_branches_count' => 1,
            'admin_fee_monthly' => json_encode(array_fill(0, 24, 0)), 'ecl_rate_monthly' => json_encode(array_fill(0, 24, 0)),
            'manpower_hiring' => json_encode([]),
            'loan_officers_hiring' => json_encode([['title' => 'Loan Officer', 'net_salary' => 0, 'initial_count' => 1, 'hiring' => $hiring, 'cases' => $cases]]),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('microfinance_projection_rows')->insert([
            'study_id' => $study->id, 'scope_type' => 'all_branches', 'row_order' => 0, 'product_name' => 'Micro Loan',
            'tenor_months' => 12, 'grace_months' => 0, 'early_payment_installments_count' => 0, 'funded_by' => 'by_bank',
            'flat_rate_monthly' => json_encode(array_fill(0, 24, 24)), 'portfolio_by_year' => json_encode([]),
            'product_mix_monthly' => json_encode(array_fill(0, 24, 100)), 'avg_amount_monthly' => json_encode(array_fill(0, 24, 25000)),
            'setup_fee_rate_monthly' => json_encode(array_fill(0, 24, 0)), 'setup_fee_duration_monthly' => json_encode(array_fill(0, 24, 12)),
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return [$user, $url];
    }

    public function test_the_funding_page_does_not_count_a_hire_stored_before_the_operation_start(): void
    {
        [$user, $url] = $this->study();

        $props = $this->props($this->actingAs($user)->get($url)->assertOk());

        $this->assertEqualsWithDelta(500000, $props['mtlDisbursements'][1], 0.01);
        $this->assertEqualsWithDelta(0, $props['mtlDisbursements'][0], 0.01);
    }

    public function test_the_loan_report_does_not_count_a_hire_stored_before_the_operation_start(): void
    {
        [$user, $url] = $this->study();

        $loans = $this->actingAs($user)->getJson($url . '/report')->assertOk()->json('loans');

        $this->assertSame(['Feb 2026'], array_column($loans, 'disb_month_label'));
        $this->assertEqualsWithDelta(500000, $loans[0]['client_principal'], 0.01);
    }
}
