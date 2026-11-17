<?php

namespace Tests\Feature\Studies;

use App\Services\StudySectionStatus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\ActsOnStudies;
use Tests\Concerns\BuildsCompany;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  FinVero NBFS — Creating, listing, copying and deleting studies
//  Location: tests/Feature/Studies/StudyLifecycleTest.php
//  Every request goes through the real "New study" form handling.
// ══════════════════════════════════════════════════════════════════
class StudyLifecycleTest extends TestCase
{
    use ActsOnStudies;
    use BuildsCompany;

    private function manager(?int $companyId = null): array
    {
        $company = $companyId ? \App\Models\Company::find($companyId) : $this->makeCompany();

        return [$company, $this->makeUser('manager', $company)];
    }

    // ── Create ────────────────────────────────────────────────────────────────

    public function test_creating_a_study_stores_what_the_form_posted(): void
    {
        [$company, $user] = $this->manager();

        $this->actingAs($user)->post($this->studyUrl($company), $this->studyForm([
            'name' => 'Plan 2026', 'revenue_streams' => ['leasing', 'securitization'], 'intro_paragraph' => 'Hello',
        ]))->assertRedirect($this->studyUrl($company));

        $study = DB::table('financial_studies')->where('company_id', $company->id)->first();
        $this->assertSame('Plan 2026', $study->name);
        $this->assertSame('EGP', $study->study_currency);
        $this->assertSame('2026-01-01', $study->study_start_date);
        $this->assertSame('2027-12-31', $study->study_end_date);                      // 2 years from January 2026
        $this->assertSame(2, (int) $study->duration_years);
        $this->assertEquals(22.5, $study->corporate_tax_rate);
        $this->assertSame(['leasing', 'securitization'], json_decode($study->products, true));
        $this->assertSame($user->id, (int) $study->created_by);

        $assumptions = json_decode($study->general_assumptions, true);
        $this->assertEquals(10, $assumptions['salary_tax_rate']);
        $this->assertEquals(11, $assumptions['social_insurance_rate']);
        $this->assertSame('Hello', $assumptions['intro_paragraph']);
    }

    public function test_save_and_next_goes_straight_to_the_general_assumptions(): void
    {
        [$company, $user] = $this->manager();

        $response = $this->actingAs($user)->post($this->studyUrl($company), $this->studyForm(['submit_button' => 'next']));

        $study = DB::table('financial_studies')->where('company_id', $company->id)->first();
        $response->assertRedirect($this->studyUrl($company, $study->id, 'general-assumptions'));
    }

    public function test_the_end_date_follows_the_duration(): void
    {
        [$company, $user] = $this->manager();

        foreach ([1 => '2026-12-31', 2 => '2027-12-31'] as $years => $end) {
            $this->actingAs($user)->post($this->studyUrl($company), $this->studyForm(['name' => "{$years} years", 'duration_years' => $years]));
            $this->assertSame($end, DB::table('financial_studies')->where('name', "{$years} years")->value('study_end_date'));
        }
    }

    public function test_a_study_cannot_be_created_without_the_required_fields(): void
    {
        [$company, $user] = $this->manager();

        $this->actingAs($user)->post($this->studyUrl($company), ['name' => ''])->assertSessionHasErrors([
            'name', 'study_currency', 'start_date', 'duration_years', 'corporate_tax_rate', 'salary_tax_rate', 'social_insurance_rate', 'revenue_streams',
        ]);
        $this->assertSame(0, $this->studyCount($company));
    }

    public function test_the_form_values_are_checked(): void
    {
        [$company, $user] = $this->manager();

        $this->actingAs($user)->post($this->studyUrl($company), $this->studyForm(['study_currency' => 'XYZ']))->assertSessionHasErrors('study_currency');
        $this->actingAs($user)->post($this->studyUrl($company), $this->studyForm(['duration_years' => 21]))->assertSessionHasErrors('duration_years');
        $this->actingAs($user)->post($this->studyUrl($company), $this->studyForm(['duration_years' => 0]))->assertSessionHasErrors('duration_years');
        $this->actingAs($user)->post($this->studyUrl($company), $this->studyForm(['corporate_tax_rate' => 101]))->assertSessionHasErrors('corporate_tax_rate');
        $this->actingAs($user)->post($this->studyUrl($company), $this->studyForm(['revenue_streams' => []]))->assertSessionHasErrors('revenue_streams');
        $this->actingAs($user)->post($this->studyUrl($company), $this->studyForm(['revenue_streams' => ['bitcoin']]))->assertSessionHasErrors('revenue_streams.0');
        $this->assertSame(0, $this->studyCount($company));
    }

    public function test_a_study_longer_than_two_years_needs_the_valuation_assumptions(): void
    {
        [$company, $user] = $this->manager();

        $this->actingAs($user)->post($this->studyUrl($company), $this->studyForm(['duration_years' => 3]))->assertSessionHasErrors([
            'revenues_multiplier', 'ebitda_multiplier', 'equity_multiplier', 'cost_of_equity_pct', 'perpetual_growth_rate_pct',
        ]);
        $this->assertSame(0, $this->studyCount($company));
    }

    public function test_the_three_valuation_weights_must_add_up_to_100_percent(): void
    {
        [$company, $user] = $this->manager();
        $valuation = ['duration_years' => 3, 'revenues_multiplier' => 2, 'ebitda_multiplier' => 6, 'equity_multiplier' => 1.2,
                      'cost_of_equity_pct' => 25, 'perpetual_growth_rate_pct' => 4];

        $this->actingAs($user)->post($this->studyUrl($company), $this->studyForm($valuation + [
            'revenues_multiplier_weight' => 30, 'ebitda_multiplier_weight' => 30, 'equity_multiplier_weight' => 30,         // 90 %
        ]))->assertSessionHasErrors('revenues_multiplier_weight');
        $this->assertSame(0, $this->studyCount($company));

        $this->actingAs($user)->post($this->studyUrl($company), $this->studyForm($valuation + [
            'revenues_multiplier_weight' => 30, 'ebitda_multiplier_weight' => 40, 'equity_multiplier_weight' => 30,         // 100 %
        ]))->assertSessionHasNoErrors();
        $this->assertSame(1, $this->studyCount($company));

        $study = DB::table('financial_studies')->where('company_id', $company->id)->first();
        $this->assertEquals(25, $study->required_investment_return_pct);
        $this->assertEquals(4, $study->perpetual_growth_rate_pct);
    }

    public function test_micro_finance_by_branch_needs_at_least_one_branch(): void
    {
        [$company, $user] = $this->manager();

        $this->actingAs($user)->post($this->studyUrl($company), $this->studyForm(['revenue_streams' => ['micro_finance'], 'micro_mode' => 'by_branch']))
            ->assertSessionHasErrors('micro_branches');
        $this->assertSame(0, $this->studyCount($company));
    }

    // ── List, edit ────────────────────────────────────────────────────────────

    public function test_the_list_shows_only_the_studies_of_that_company(): void
    {
        [$company, $user] = $this->manager();
        $other = $this->makeCompany();
        $mine  = $this->makeStudy($company, ['name' => 'Mine']);
        $this->makeStudy($other, ['name' => 'Theirs']);

        $studies = $this->props($this->actingAs($user)->get($this->studyUrl($company)))['studies'];

        $this->assertSame([$mine->id], array_column($studies, 'id'));
        $this->assertSame('Mine', $studies[0]['name']);
    }

    public function test_the_list_tells_whether_a_study_has_results(): void
    {
        [$company, $user] = $this->manager();
        $with    = $this->makeStudy($company, ['name' => 'With results']);
        $without = $this->makeStudy($company, ['name' => 'Without results']);
        DB::table('leasing_projection_results')->insert(['study_id' => $with->id, 'month' => '2026-01-01']);

        $studies = collect($this->props($this->actingAs($user)->get($this->studyUrl($company)))['studies'])->keyBy('id');

        $this->assertTrue($studies[$with->id]['has_results']);
        $this->assertFalse($studies[$without->id]['has_results']);
    }

    public function test_the_edit_page_opens_and_an_update_changes_the_study(): void
    {
        [$company, $user] = $this->manager();
        $study = $this->makeStudy($company, ['name' => 'Old name']);

        $this->actingAs($user)->get($this->studyUrl($company, $study->id, 'edit'))->assertOk();

        $this->actingAs($user)->put($this->studyUrl($company, $study->id), $this->studyForm([
            'name' => 'New name', 'corporate_tax_rate' => 30, 'duration_years' => 1,
        ]));

        $row = DB::table('financial_studies')->find($study->id);
        $this->assertSame('New name', $row->name);
        $this->assertEquals(30, $row->corporate_tax_rate);
        $this->assertSame('2026-12-31', $row->study_end_date);
    }

    // ── The study shown on the company dashboard ──────────────────────────────

    public function test_only_one_study_per_company_is_the_dashboard_study(): void
    {
        [$company, $user] = $this->manager();
        $first  = $this->makeStudy($company);
        $second = $this->makeStudy($company);

        $this->actingAs($user)->post($this->studyUrl($company, $first->id, 'set-active'));
        $this->assertTrue((bool) DB::table('financial_studies')->find($first->id)->is_dashboard_study);

        $this->actingAs($user)->post($this->studyUrl($company, $second->id, 'set-active'));
        $this->assertFalse((bool) DB::table('financial_studies')->find($first->id)->is_dashboard_study);
        $this->assertTrue((bool) DB::table('financial_studies')->find($second->id)->is_dashboard_study);
    }

    public function test_choosing_the_dashboard_study_of_one_company_does_not_touch_another_company(): void
    {
        [$companyA, $userA] = $this->manager();
        $companyB = $this->makeCompany();
        $studyB   = $this->makeStudy($companyB, ['is_dashboard_study' => true]);
        $studyA   = $this->makeStudy($companyA);

        $this->actingAs($userA)->post($this->studyUrl($companyA, $studyA->id, 'set-active'));

        $this->assertTrue((bool) DB::table('financial_studies')->find($studyB->id)->is_dashboard_study);
    }

    // ── Copy and delete ───────────────────────────────────────────────────────

    public function test_copying_a_study_copies_the_inputs_but_not_the_results(): void
    {
        [$company, $user] = $this->manager();
        $study = $this->makeStudy($company, ['name' => 'Original']);
        $this->actingAs($user)->post($this->studyUrl($company, $study->id, 'sales/leasing'), ['rows' => [$this->leasingRow(['tenor_months' => 36])]]);
        $this->actingAs($user)->post($this->studyUrl($company, $study->id, 'sales/leasing/calculate'));
        $this->assertGreaterThan(0, DB::table('leasing_projection_results')->where('study_id', $study->id)->count());

        $this->actingAs($user)->post($this->studyUrl($company, $study->id, 'copy'), ['name' => 'Copy of original']);

        $copy = DB::table('financial_studies')->where('name', 'Copy of original')->first();
        $this->assertNotNull($copy);
        $this->assertNotSame($study->id, (int) $copy->id);
        $this->assertSame(1, DB::table('leasing_projection_rows')->where('study_id', $copy->id)->count());
        $this->assertSame(36, (int) DB::table('leasing_projection_rows')->where('study_id', $copy->id)->value('tenor_months'));
        $this->assertSame(0, DB::table('leasing_projection_results')->where('study_id', $copy->id)->count());

        $status = StudySectionStatus::forStudy((int) $copy->id)['leasing'];
        $this->assertTrue($status['is_saved']);                                       // the inputs are there…
        $this->assertFalse($status['is_calculated']);                                 // …but must be calculated again
    }

    public function test_deleting_a_study_removes_it_and_everything_that_belongs_to_it(): void
    {
        [$company, $user] = $this->manager();
        $study = $this->makeStudy($company);
        $this->actingAs($user)->post($this->studyUrl($company, $study->id, 'sales/leasing'), ['rows' => [$this->leasingRow()]]);
        $this->actingAs($user)->post($this->studyUrl($company, $study->id, 'sales/leasing/calculate'));

        $this->actingAs($user)->delete($this->studyUrl($company, $study->id))->assertRedirect();

        $this->assertSame(0, $this->studyCount($company));
        foreach (['leasing_projection_rows', 'leasing_projection_results', 'study_section_statuses'] as $table) {
            $this->assertSame(0, DB::table($table)->where('study_id', $study->id)->count(), $table);
        }
    }

    // ── Fix O / O2: every table a study writes ───────────────────────────────

    /** @return array<string, string> every table that holds a study's data → the column that points to the study */
    private function studyTables(): array
    {
        $tables = [];
        foreach (Schema::getTables(DB::getDatabaseName()) as $table) {
            foreach (Schema::getColumns($table['name']) as $column) {
                if (in_array($column['name'], ['study_id', 'financial_study_id'], true) && $table['name'] !== 'financial_studies') {
                    $tables[$table['name']] = $column['name'];
                }
            }
        }

        return $tables;
    }

    /** One row of $table for the study, with the smallest value its required columns accept. */
    private function insertRowFor(string $table, string $studyColumn, int $studyId, int $companyId): void
    {
        $row = [$studyColumn => $studyId];
        foreach (Schema::getColumns($table) as $column) {
            if ($column['nullable'] || $column['default'] !== null || $column['auto_increment'] || array_key_exists($column['name'], $row)) {
                continue;
            }
            $row[$column['name']] = match (true) {
                $column['name'] === 'company_id'                                => $companyId,
                str_contains($column['type_name'], 'int')                       => 1,
                in_array($column['type_name'], ['date', 'datetime', 'timestamp'], true) => '2026-01-01',
                $column['type_name'] === 'json'                                 => '[]',
                default                                                         => 'x',
            };
        }
        Schema::disableForeignKeyConstraints();     // other references (branch, securitization config) need no real row here
        DB::table($table)->insert($row);
        Schema::enableForeignKeyConstraints();
    }

    public function test_deleting_a_study_leaves_nothing_behind_in_any_of_its_tables(): void
    {
        [$company, $user] = $this->manager();
        $study = $this->makeStudy($company);
        $tables = $this->studyTables();
        $this->assertArrayHasKey('microfinance_branch_expense_results', $tables);     // the one with no foreign key to cascade from
        foreach ($tables as $table => $column) {
            $this->insertRowFor($table, $column, $study->id, $company->id);
        }

        $this->actingAs($user)->delete($this->studyUrl($company, $study->id))->assertRedirect();

        foreach ($tables as $table => $column) {
            $this->assertSame(0, DB::table($table)->where($column, $study->id)->count(), "{$table} still holds the deleted study");
        }
    }

    public function test_copying_a_study_copies_the_inputs_of_every_section_and_no_result(): void
    {
        [$company, $user] = $this->manager();
        $study = $this->makeStudy($company, ['name' => 'Original']);
        DB::table('financial_studies')->where('id', $study->id)->update([
            'extra_equity_injections'  => json_encode(['2026-03' => 250000]),
            'per_employee_assets_data' => json_encode([['name' => 'Laptop', 'cost' => 30000]]),
        ]);
        $inputs = [
            'leasing_projection_rows', 'ijara_projection_rows', 'direct_factoring_projection_rows', 'reverse_factoring_projection_rows',
            'portfolio_mortgage_projection_rows', 'consumer_finance_projection_rows', 'sukuk_projection_rows', 'sukuk_issuance_projection_rows',
            'microfinance_projection_rows', 'microfinance_projection_configs', 'microfinance_funding_configs', 'microfinance_new_branch_configs',
            'microfinance_branch_expenses', 'microfinance_branch_planning_statuses', 'securitization_configs', 'manpower_projection_rows',
            'study_opening_balances',
        ];
        $tables = $this->studyTables();
        foreach ($tables as $table => $column) {
            $this->insertRowFor($table, $column, $study->id, $company->id);
        }

        $this->actingAs($user)->post($this->studyUrl($company, $study->id, 'copy'), ['name' => 'Copy of original'])->assertRedirect();

        $copy = DB::table('financial_studies')->where('name', 'Copy of original')->first();
        $this->assertSame(['2026-03' => 250000], json_decode($copy->extra_equity_injections, true));
        $this->assertEquals([['name' => 'Laptop', 'cost' => 30000]], json_decode($copy->per_employee_assets_data, true));   // MySQL reorders JSON keys
        foreach ($tables as $table => $column) {
            if (in_array($table, $inputs, true)) {
                $this->assertSame(1, DB::table($table)->where($column, $copy->id)->count(), "{$table} was not copied");
            } elseif ($table !== 'study_section_statuses') {
                $this->assertSame(0, DB::table($table)->where($column, $copy->id)->count(), "{$table} is a result or an actual: not copied");
            }
        }
        $this->assertFalse((bool) DB::table('microfinance_branch_planning_statuses')->where('study_id', $copy->id)->value('is_calculated'));
        $this->assertSame(1, DB::table('leasing_projection_rows')->where('study_id', $study->id)->count());   // the original keeps its rows
    }
}
