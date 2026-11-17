<?php

namespace Tests\Feature\Studies;

use App\Services\FinancialResults\FinancialResultsAggregator;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ActsOnStudies;
use Tests\Concerns\BuildsCompany;
use Tests\Concerns\BuildsFinancialResults;
use Tests\Concerns\BuildsStreamPages;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  FinVero NBFS — The Manpower page (open, Save, Calculate) and its place in the statements
//  Location: tests/Feature/Studies/ManpowerPageTest.php
//
//  Example: 2 managers at a net salary of 10,000 each; salary taxes 10 % and social insurance 20 % deducted from
//  the gross; an annual increase of 10 % from the second year. 2-year study starting January 2026.
//
//  Business rules proven here:
//   • Net cost of a month = headcount × net salary; gross = net ÷ (1 − salary taxes − social insurance), and the
//     taxes and the social insurance are percentages of the gross (the same rule as Vero, decided in phase 4):
//     2 × 10,000 = 20,000 net → gross 20,000 ÷ 0.7 = 28,571.43, taxes 2,857.14, social insurance 5,714.29.
//     (The old rule added the rates to the net: 26,000 gross, leaving the employee 9,100 after deductions.)
//   • The salary rises by the annual increase at the start of each new year
//   • Headcount may change during the year (hiring); a month with nobody costs nothing
//   • Costs are split by department and the section status follows Save / Calculate
//   • The cost reaches the income statement and the balance sheet still balances
// ══════════════════════════════════════════════════════════════════
class ManpowerPageTest extends TestCase
{
    use ActsOnStudies;
    use BuildsCompany;
    use BuildsFinancialResults;
    use BuildsStreamPages;

    private function row(array $o = []): array
    {
        return array_merge([
            'manpower_title_id'    => null,
            'manpower_dept_id'     => null,
            'title_name'           => 'Manager',
            'department_name'      => 'Operations',
            'net_salary'           => 10000,
            'salary_taxes_pct'     => 10,
            'social_insurance_pct' => 20,
            'annual_increase_pct'  => 10,
            'y1_count'             => array_fill(0, 12, 2),
            'y2_count'             => array_fill(0, 12, 2),
            'annual_count'         => [],
        ], $o);
    }

    private function setup2(): array
    {
        return $this->streamSetup('leasing', 'manpower', ['general_assumptions' => ['salary_tax_rate' => 7, 'social_insurance_rate' => 18]]);
    }

    private function calculated(?array $rows = null): array
    {
        [$company, $user, $study, $url] = $this->setup2();
        $this->actingAs($user)->postJson($url, ['rows' => $rows ?? [$this->row()]])->assertOk();
        $this->actingAs($user)->postJson($url . '/calculate')->assertOk();

        return [$company, $user, $study, $url];
    }

    private function res(int $studyId, string $ym): object
    {
        return $this->resultRow('manpower_projection_results', $studyId, $ym);
    }

    public function test_the_page_opens_with_the_departments_titles_and_default_rates_of_the_study(): void
    {
        [$company, $user, , $url] = $this->setup2();
        $deptId = DB::table('manpower_departments')->insertGetId(['company_id' => $company->id, 'department_name' => 'Operations', 'cost_center' => 'opex', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('manpower_titles')->insert([
            ['company_id' => $company->id, 'manpower_department_id' => $deptId, 'title_name' => 'Manager', 'cost_center' => 'opex', 'is_branch_title' => false, 'created_at' => now(), 'updated_at' => now()],
            ['company_id' => $company->id, 'manpower_department_id' => null, 'title_name' => 'Loan Officer', 'cost_center' => 'opex', 'is_branch_title' => true, 'created_at' => now(), 'updated_at' => now()],
        ]);

        $response = $this->actingAs($user)->get($url)->assertOk();
        $props    = $this->props($response);

        $this->assertSame('FinancialStudies/ManpowerProjection', $this->pageName($response));
        $this->assertEqualsWithDelta(7, $props['defaultTaxRate'], 0.0001);
        $this->assertEqualsWithDelta(18, $props['defaultSocInsRate'], 0.0001);
        $this->assertCount(1, $props['departmentData']);
        $titles = array_column($props['departmentData'][0]['titles'], 'title_name');
        $this->assertSame(['Manager'], $titles, 'branch titles are not HQ manpower');
    }

    public function test_saving_stores_the_rows_and_marks_the_section_saved(): void
    {
        [, $user, $study, $url] = $this->setup2();

        $this->actingAs($user)->postJson($url, ['rows' => [$this->row()]])->assertOk()->assertJson(['success' => true]);

        $row = DB::table('manpower_projection_rows')->where('study_id', $study->id)->first();
        $this->assertSame('Manager', $row->title_name);
        $this->assertEqualsWithDelta(10000, (float) $row->net_salary, 0.001);
        $this->assertEqualsWithDelta(20, (float) $row->social_insurance_pct, 0.001);
        $this->assertSame(['is_saved' => true, 'is_calculated' => false, 'needs_recalculation' => false], $this->sectionFlags($study->id, 'manpower'));
    }

    // Phase 6: the staff already employed at the start (Vero's existing staff) — no per-employee asset for them.
    // Empty stays empty (the company's own rule applies); it can be 0 up to the first month's headcount (2 here).
    public function test_the_staff_employed_at_the_start_are_saved_and_shown(): void
    {
        [, $user, $study, $url] = $this->setup2();

        $this->actingAs($user)->postJson($url, ['rows' => [$this->row(['existing_count' => 1]), $this->row(['title_name' => 'Clerk', 'existing_count' => ''])]])->assertOk();

        $this->assertSame([1, null], DB::table('manpower_projection_rows')->where('study_id', $study->id)->orderBy('row_order')
            ->pluck('existing_count')->map(fn ($v) => $v === null ? null : (int) $v)->all());
        foreach ([3, -1, 1.5] as $wrong) {
            $this->actingAs($user)->postJson($url, ['rows' => [$this->row(['existing_count' => $wrong])]])->assertStatus(422)->assertJson(['success' => false]);
        }
        $this->assertSame(2, DB::table('manpower_projection_rows')->where('study_id', $study->id)->count(), 'a refused save keeps the rows');
    }

    public function test_saving_again_replaces_the_old_rows(): void
    {
        [, $user, $study, $url] = $this->setup2();
        $this->actingAs($user)->postJson($url, ['rows' => [$this->row(), $this->row(['title_name' => 'Clerk'])]]);

        $this->actingAs($user)->postJson($url, ['rows' => [$this->row(['title_name' => 'CEO'])]]);

        $this->assertSame(['CEO'], DB::table('manpower_projection_rows')->where('study_id', $study->id)->pluck('title_name')->all());
    }

    public function test_salary_rates_that_take_the_whole_gross_are_refused_and_nothing_is_saved(): void
    {
        [, $user, $study, $url] = $this->setup2();
        $this->actingAs($user)->postJson($url, ['rows' => [$this->row(['title_name' => 'Old'])]])->assertOk();

        // 60 % + 40 % = 100 %: net ÷ (1 − 1) has no gross. 99.99 % is still allowed.
        $this->actingAs($user)->postJson($url, ['rows' => [$this->row(['salary_taxes_pct' => 60, 'social_insurance_pct' => 40])]])
            ->assertStatus(422)->assertJson(['success' => false]);
        $this->actingAs($user)->postJson($url, ['rows' => [$this->row(['salary_taxes_pct' => -5])]])
            ->assertStatus(422)->assertJson(['success' => false]);

        $this->assertSame(['Old'], DB::table('manpower_projection_rows')->where('study_id', $study->id)->pluck('title_name')->all(), 'the saved rows stay');
        $this->actingAs($user)->postJson($url, ['rows' => [$this->row(['salary_taxes_pct' => 59.99, 'social_insurance_pct' => 40])]])->assertOk();
    }

    public function test_calculate_refuses_a_stored_row_whose_rates_take_the_whole_gross(): void
    {
        [, $user, $study, $url] = $this->setup2();
        $this->actingAs($user)->postJson($url, ['rows' => [$this->row()]])->assertOk();
        DB::table('manpower_projection_rows')->where('study_id', $study->id)->update(['salary_taxes_pct' => 70, 'social_insurance_pct' => 30]);

        $this->actingAs($user)->postJson($url . '/calculate')->assertStatus(422)->assertJson(['success' => false]);
        $this->assertSame(0, DB::table('manpower_projection_results')->where('study_id', $study->id)->count());
    }

    public function test_calculate_without_rows_is_refused(): void
    {
        [, $user, $study, $url] = $this->setup2();

        $this->actingAs($user)->postJson($url . '/calculate')->assertStatus(422)->assertJson(['success' => false]);

        $this->assertSame(0, DB::table('manpower_projection_results')->where('study_id', $study->id)->count());
    }

    public function test_calculate_makes_one_row_per_month_and_marks_the_section_calculated(): void
    {
        [, , $study] = $this->calculated();

        $this->assertSame(24, DB::table('manpower_projection_results')->where('study_id', $study->id)->count());
        $this->assertSame(['is_saved' => true, 'is_calculated' => true, 'needs_recalculation' => false], $this->sectionFlags($study->id, 'manpower'));
    }

    public function test_the_gross_cost_is_the_net_grossed_up_for_salary_taxes_and_social_insurance(): void
    {
        [, , $study] = $this->calculated();

        $r = $this->res($study->id, '2026-01');
        $this->assertEqualsWithDelta(20000, (float) $r->net_salary_cost, 0.01, '2 × 10,000');
        $this->assertEqualsWithDelta(28571.43, (float) $r->gross_salary_cost, 0.01, '20,000 ÷ (1 − 10 % − 20 %)');
        $this->assertEqualsWithDelta(2857.14, (float) $r->salary_taxes_expense, 0.01, '10 % of the gross');
        $this->assertEqualsWithDelta(5714.29, (float) $r->social_ins_expense, 0.01, '20 % of the gross');
        $this->assertEqualsWithDelta(
            (float) $r->net_salary_cost,
            (float) $r->gross_salary_cost - (float) $r->salary_taxes_expense - (float) $r->social_ins_expense,
            0.01,
            'the gross less the deductions is exactly what the employees receive'
        );
    }

    public function test_the_salary_rises_by_the_annual_increase_in_the_second_year(): void
    {
        [, , $study] = $this->calculated();

        $this->assertEqualsWithDelta(28571.43, (float) $this->res($study->id, '2026-12')->gross_salary_cost, 0.01, 'still year 1');
        $this->assertEqualsWithDelta(31428.57, (float) $this->res($study->id, '2027-01')->gross_salary_cost, 0.01, '22,000 net ÷ 0.7 = 28,571.43 × 1.10');
    }

    public function test_hiring_during_the_year_changes_the_cost_from_that_month(): void
    {
        $y1 = [1, 1, 1, 3, 3, 3, 3, 3, 3, 3, 3, 3];
        [, , $study] = $this->calculated([$this->row(['y1_count' => $y1])]);

        $this->assertEqualsWithDelta(10000, (float) $this->res($study->id, '2026-03')->net_salary_cost, 0.01);
        $this->assertEqualsWithDelta(30000, (float) $this->res($study->id, '2026-04')->net_salary_cost, 0.01);
    }

    public function test_a_month_without_staff_costs_nothing(): void
    {
        [, , $study] = $this->calculated([$this->row(['y1_count' => array_fill(0, 12, 0), 'y2_count' => array_fill(0, 12, 0)])]);

        $this->assertEqualsWithDelta(0, (float) $this->res($study->id, '2026-05')->gross_salary_cost, 0.001);
    }

    public function test_the_third_year_uses_the_yearly_headcount_and_the_increase_compounds(): void
    {
        [$company, $user, $study, $url] = $this->streamSetup('leasing', 'manpower', ['duration_years' => 3, 'study_end_date' => '2028-12-31']);
        $this->actingAs($user)->postJson($url, ['rows' => [$this->row(['annual_count' => [4]])]])->assertOk();
        $this->actingAs($user)->postJson($url . '/calculate')->assertOk();

        // Year 3: 4 people × 10,000 × 1.10² = 48,400 net
        $this->assertEqualsWithDelta(48400, (float) $this->res($study->id, '2028-06')->net_salary_cost, 0.01);
    }

    public function test_two_rows_are_added_up_and_split_by_department(): void
    {
        [, , $study] = $this->calculated([
            $this->row(),
            $this->row(['title_name' => 'Clerk', 'department_name' => 'Finance', 'net_salary' => 5000, 'y1_count' => array_fill(0, 12, 1), 'y2_count' => array_fill(0, 12, 1)]),
        ]);

        $r = $this->res($study->id, '2026-01');
        $this->assertEqualsWithDelta(25000, (float) $r->net_salary_cost, 0.01);
        $breakdown = json_decode($r->department_breakdown, true);
        $this->assertEqualsWithDelta(28571.43, $breakdown['Operations']['gross'], 0.01, '20,000 ÷ 0.7');
        $this->assertEqualsWithDelta(7142.86, $breakdown['Finance']['gross'], 0.01, '5,000 ÷ (1 − 10 % − 20 %)');
    }

    public function test_the_taxes_and_social_insurance_payable_follow_the_monthly_charge(): void
    {
        [, , $study] = $this->calculated();

        $r = $this->res($study->id, '2026-02');
        $this->assertEqualsWithDelta((float) $r->salary_taxes_expense, (float) $r->salary_taxes_payable, 0.01);
        $this->assertEqualsWithDelta((float) $r->social_ins_expense, (float) $r->social_ins_payable, 0.01);
    }

    public function test_the_page_shows_the_saved_rows_and_results(): void
    {
        [, $user, , $url] = $this->calculated();

        $props = $this->props($this->actingAs($user)->get($url)->assertOk());

        $this->assertCount(1, $props['savedRows']);
        $this->assertCount(24, $props['savedResults']);
        $this->assertEqualsWithDelta(28571.43, $props['savedResults'][0]['gross_salary_cost'], 0.01, '20,000 ÷ 0.7');
    }

    public function test_the_manpower_cost_reaches_the_income_statement_and_the_balance_sheet_balances(): void
    {
        [, , $study] = $this->calculated();
        $ga = ['credit_interest' => array_fill(0, 24, 0), 'reserve' => ['legal_reserve_rate' => 0]];
        DB::table('financial_studies')->where('id', $study->id)->update(['corporate_tax_rate' => 0, 'general_assumptions' => json_encode($ga), 'products' => json_encode([])]);
        DB::table('study_opening_balances')->insert([
            'financial_study_id' => $study->id, 'cash_bank' => 1000000,
            'equity_data' => json_encode(['paid_up_capital' => 1000000]), 'fixed_assets' => json_encode([]),
            'portfolio' => json_encode([]), 'liabilities_data' => json_encode([]),
        ]);

        $m = FinancialResultsAggregator::build($study->id, $this->months(24), DB::table('financial_studies')->find($study->id), $ga, []);

        $this->assertMoney(28571.43, $this->at($m, '2026-01', 'manpower_gross_cost'), 'gross cost in January: 20,000 ÷ 0.7');
        $this->assertMoney(-28571.43, $this->at($m, '2026-01', 'net_profit'), 'a cost with no revenue is a loss');
        $this->assertBalanced($m, 'manpower only');
    }

    public function test_a_viewer_cannot_save_and_another_company_cannot_touch_the_study(): void
    {
        [$company, , $study, $url] = $this->setup2();

        $this->actingAs($this->makeUser('viewer', $company))->postJson($url, ['rows' => [$this->row()]]);
        $this->assertSame(0, DB::table('manpower_projection_rows')->where('study_id', $study->id)->count());

        $this->actingAs($this->makeUser('manager', $this->makeCompany()))->postJson($url, ['rows' => [$this->row()]]);
        $this->assertSame(0, DB::table('manpower_projection_rows')->where('study_id', $study->id)->count());
    }
}
