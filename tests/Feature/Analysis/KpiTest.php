<?php

namespace Tests\Feature\Analysis;

use App\Http\Controllers\KpiController;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\BuildsCompany;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  FinVero NBFS — KPI module: dashboard, entry, library (global / custom / hidden), auto-sync
//  Location: tests/Feature/Analysis/KpiTest.php
//
//  Traffic light (higher is better): at or above 5 % under target = on track · 5–15 % under = watch · worse = at risk
//  (lower is better: the same bands above the target).
// ══════════════════════════════════════════════════════════════════
class KpiTest extends TestCase
{
    use BuildsCompany;

    private function def(string $name, ?int $companyId = null, array $extra = []): int
    {
        return DB::table('kpi_definitions')->insertGetId(array_merge([
            'company_id' => $companyId, 'name' => $name, 'category' => 'financial', 'unit' => 'percentage', 'source' => 'manual',
            'fs_mapping' => null, 'higher_is_better' => true, 'description' => null, 'is_active' => true, 'sort_order' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ], $extra));
    }

    private function track(int $companyId, int $defId, string $label, ?float $actual, ?float $target, string $type = 'monthly'): void
    {
        DB::table('kpi_trackings')->insert([
            'company_id' => $companyId, 'kpi_definition_id' => $defId, 'period_type' => $type, 'period_label' => $label,
            'target' => $target, 'actual' => $actual, 'status' => 'no_data', 'auto_synced' => false, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function url(string $name, $company, array $extra = []): string
    {
        return route("company.kpis.{$name}", ['company' => $company->id] + $extra);
    }

    private function cards($company, $user, array $query = []): array
    {
        $props = $this->props($this->actingAs($user)->get($this->url('index', $company, $query))->assertOk());

        return array_column($props['cards'], null, 'name');
    }

    // ── Dashboard: traffic lights ─────────────────────────────────────────────

    public function test_a_kpi_close_to_its_target_is_on_track_a_bit_under_is_watch_and_far_under_is_at_risk(): void
    {
        $company = $this->makeCompany();
        $user    = $this->makeUser('manager', $company);
        $a = $this->def('KPI A'); $b = $this->def('KPI B'); $c = $this->def('KPI C'); $d = $this->def('KPI D');
        $this->track($company->id, $a, '2025-03', 9.7, 10);    // −3 %
        $this->track($company->id, $b, '2025-03', 9.0, 10);    // −10 %
        $this->track($company->id, $c, '2025-03', 8.0, 10);    // −20 %
        // KPI D has nothing entered for the month

        $cards = $this->cards($company, $user, ['period_type' => 'monthly', 'period_label' => '2025-03']);

        $this->assertSame('on_track', $cards['KPI A']['status']);
        $this->assertSame('watch', $cards['KPI B']['status']);
        $this->assertSame('at_risk', $cards['KPI C']['status']);
        $this->assertSame('no_data', $cards['KPI D']['status']);
        $this->assertEqualsWithDelta(-2, $cards['KPI C']['variance'], 0.0001);
        $this->assertEqualsWithDelta(-20, $cards['KPI C']['variance_pct'], 0.0001);
        $this->assertEqualsWithDelta(8, $cards['KPI C']['actual'], 0.0001);
        $this->assertEqualsWithDelta(10, $cards['KPI C']['target'], 0.0001);
    }

    public function test_when_lower_is_better_the_bands_are_above_the_target(): void
    {
        $company = $this->makeCompany();
        $user    = $this->makeUser('manager', $company);
        foreach ([['Cost A', 52], ['Cost B', 55], ['Cost C', 60]] as [$name, $actual]) {
            $id = $this->def($name, null, ['higher_is_better' => false]);
            $this->track($company->id, $id, '2025-03', $actual, 50);
        }

        $cards = $this->cards($company, $user, ['period_type' => 'monthly', 'period_label' => '2025-03']);

        $this->assertSame('on_track', $cards['Cost A']['status'], '+4 %');
        $this->assertSame('watch', $cards['Cost B']['status'], '+10 %');
        $this->assertSame('at_risk', $cards['Cost C']['status'], '+20 %');
    }

    public function test_a_kpi_with_only_an_actual_or_only_a_target_has_no_status(): void
    {
        $company = $this->makeCompany();
        $user    = $this->makeUser('manager', $company);
        $this->track($company->id, $this->def('Only actual'), '2025-03', 5, null);
        $this->track($company->id, $this->def('Only target'), '2025-03', null, 5);

        $cards = $this->cards($company, $user, ['period_type' => 'monthly', 'period_label' => '2025-03']);

        $this->assertSame('no_data', $cards['Only actual']['status']);
        $this->assertSame('no_data', $cards['Only target']['status']);
        $this->assertNull($cards['Only actual']['variance']);
    }

    public function test_the_trend_of_a_kpi_covers_the_last_six_periods(): void
    {
        $company = $this->makeCompany();
        $user    = $this->makeUser('manager', $company);
        $id      = $this->def('Trend KPI');
        $this->track($company->id, $id, '2024-12', 7, 8);
        $this->track($company->id, $id, '2025-03', 9, 10);

        $props = $this->props($this->actingAs($user)->get($this->url('index', $company, ['period_type' => 'monthly', 'period_label' => '2025-03']))->assertOk());

        $this->assertSame(['2024-10', '2024-11', '2024-12', '2025-01', '2025-02', '2025-03'], $props['trendPeriods']);
        $trend = array_column(array_column($props['cards'], null, 'name')['Trend KPI']['trend'], null, 'period');
        $this->assertEqualsWithDelta(7, $trend['2024-12']['actual'], 0.0001);
        $this->assertNull($trend['2025-01']['actual']);
        $this->assertEqualsWithDelta(9, $trend['2025-03']['actual'], 0.0001);
    }

    public function test_the_quarterly_and_yearly_trends_cross_the_year_boundary(): void
    {
        $company = $this->makeCompany();
        $user    = $this->makeUser('manager', $company);

        $q = $this->props($this->actingAs($user)->get($this->url('index', $company, ['period_type' => 'quarterly', 'period_label' => '2025-Q1']))->assertOk());
        $this->assertSame(['2023-Q4', '2024-Q1', '2024-Q2', '2024-Q3', '2024-Q4', '2025-Q1'], $q['trendPeriods']);

        $y = $this->props($this->actingAs($user)->get($this->url('index', $company, ['period_type' => 'annual', 'period_label' => '2025']))->assertOk());
        $this->assertSame(['2020', '2021', '2022', '2023', '2024', '2025'], $y['trendPeriods']);
    }

    public function test_a_senseless_period_in_the_address_falls_back_to_the_current_month_instead_of_failing(): void
    {
        $company = $this->makeCompany();
        $user    = $this->makeUser('manager', $company);

        $badLabel = $this->props($this->actingAs($user)->get($this->url('index', $company, ['period_type' => 'monthly', 'period_label' => 'garbage']))->assertOk());
        $this->assertSame(now()->format('Y-m'), $badLabel['periodLabel']);

        $badType = $this->props($this->actingAs($user)->get($this->url('index', $company, ['period_type' => 'weekly', 'period_label' => '2025-03']))->assertOk());
        $this->assertSame('monthly', $badType['periodType']);
        $this->assertSame(now()->format('Y-m'), $badType['periodLabel']);

        $this->actingAs($user)->get($this->url('entry', $company, ['period_type' => 'quarterly', 'period_label' => '2025-13']))->assertOk();
    }

    public function test_the_dashboard_shows_the_global_kpis_and_the_companys_own_but_never_another_companys(): void
    {
        $company = $this->makeCompany();
        $user    = $this->makeUser('manager', $company);
        $other   = $this->makeCompany();
        $this->def('Global KPI');
        $this->def('Our KPI', $company->id);
        $this->def('Their KPI', $other->id);

        $names = array_keys($this->cards($company, $user));

        $this->assertContains('Global KPI', $names);
        $this->assertContains('Our KPI', $names);
        $this->assertNotContains('Their KPI', $names);
    }

    public function test_the_dashboard_never_shows_the_figures_of_another_company(): void
    {
        $company = $this->makeCompany();
        $user    = $this->makeUser('manager', $company);
        $other   = $this->makeCompany();
        $id      = $this->def('Shared global');
        $this->track($other->id, $id, '2025-03', 1, 1);

        $this->assertSame('no_data', $this->cards($company, $user, ['period_type' => 'monthly', 'period_label' => '2025-03'])['Shared global']['status']);
    }

    // ── Entry ─────────────────────────────────────────────────────────────────

    private function save($company, $user, array $entries, string $type = 'monthly', string $label = '2025-03')
    {
        return $this->actingAs($user)->post($this->url('save-entry', $company), ['period_type' => $type, 'period_label' => $label, 'entries' => $entries]);
    }

    public function test_entering_the_actual_and_the_target_is_saved_and_shows_on_the_dashboard(): void
    {
        $company = $this->makeCompany();
        $user    = $this->makeUser('analyst', $company);
        $id      = $this->def('Entered KPI');

        $this->save($company, $user, [['kpi_definition_id' => $id, 'actual' => '9', 'target' => '10', 'notes' => 'slightly low']])
            ->assertRedirect($this->url('index', $company, ['period_type' => 'monthly', 'period_label' => '2025-03']));

        $row = DB::table('kpi_trackings')->where('company_id', $company->id)->where('kpi_definition_id', $id)->first();
        $this->assertEqualsWithDelta(9, (float) $row->actual, 0.0001);
        $this->assertEqualsWithDelta(10, (float) $row->target, 0.0001);
        $this->assertSame('slightly low', $row->notes);
        $this->assertSame($user->id, (int) $row->entered_by);
        $this->assertSame(0, (int) $row->auto_synced);
        $this->assertSame('watch', $this->cards($company, $user, ['period_type' => 'monthly', 'period_label' => '2025-03'])['Entered KPI']['status']);
    }

    public function test_saving_again_for_the_same_period_updates_the_figures_and_a_blank_clears_them(): void
    {
        $company = $this->makeCompany();
        $user    = $this->makeUser('analyst', $company);
        $id      = $this->def('Twice KPI');

        $this->save($company, $user, [['kpi_definition_id' => $id, 'actual' => '9', 'target' => '10']]);
        $this->save($company, $user, [['kpi_definition_id' => $id, 'actual' => '12', 'target' => '']]);

        $rows = DB::table('kpi_trackings')->where('company_id', $company->id)->where('kpi_definition_id', $id)->get();
        $this->assertCount(1, $rows);
        $this->assertEqualsWithDelta(12, (float) $rows[0]->actual, 0.0001);
        $this->assertNull($rows[0]->target);
    }

    public function test_entries_of_different_periods_are_kept_apart(): void
    {
        $company = $this->makeCompany();
        $user    = $this->makeUser('analyst', $company);
        $id      = $this->def('Periods KPI');

        $this->save($company, $user, [['kpi_definition_id' => $id, 'actual' => '1', 'target' => '2']], 'monthly', '2025-03');
        $this->save($company, $user, [['kpi_definition_id' => $id, 'actual' => '5', 'target' => '6']], 'quarterly', '2025-Q1');

        $this->assertSame(2, DB::table('kpi_trackings')->where('kpi_definition_id', $id)->count());
    }

    public function test_a_kpi_the_company_cannot_see_is_ignored_when_saving(): void
    {
        $company = $this->makeCompany();
        $user    = $this->makeUser('analyst', $company);
        $other   = $this->makeCompany();
        $theirs  = $this->def('Their private KPI', $other->id);

        $this->save($company, $user, [['kpi_definition_id' => $theirs, 'actual' => '1', 'target' => '2'], ['kpi_definition_id' => 999999, 'actual' => '1']])->assertRedirect();

        $this->assertSame(0, DB::table('kpi_trackings')->where('company_id', $company->id)->count());
    }

    public function test_a_bad_entry_is_refused(): void
    {
        $company = $this->makeCompany();
        $user    = $this->makeUser('analyst', $company);
        $id      = $this->def('Strict KPI');

        $this->actingAs($user)->postJson($this->url('save-entry', $company), ['period_label' => '2025-03', 'entries' => []])->assertStatus(422)->assertJsonValidationErrors('period_type');
        $this->actingAs($user)->postJson($this->url('save-entry', $company), ['period_type' => 'weekly', 'period_label' => '2025-03', 'entries' => [['kpi_definition_id' => $id]]])->assertStatus(422)->assertJsonValidationErrors('period_type');
        $this->actingAs($user)->postJson($this->url('save-entry', $company), ['period_type' => 'monthly', 'period_label' => '2025-Q1', 'entries' => [['kpi_definition_id' => $id, 'actual' => 1]]])->assertStatus(422)->assertJsonValidationErrors('period_label');
        $this->actingAs($user)->postJson($this->url('save-entry', $company), ['period_type' => 'monthly', 'period_label' => '2025-03', 'entries' => [['kpi_definition_id' => $id, 'actual' => 'abc']]])->assertStatus(422);
        $this->actingAs($user)->postJson($this->url('save-entry', $company), ['period_type' => 'monthly', 'period_label' => '2025-03', 'entries' => [['actual' => 1]]])->assertStatus(422);
        $this->assertSame(0, DB::table('kpi_trackings')->count());
    }

    public function test_the_entry_page_lists_the_active_kpis_with_what_was_entered(): void
    {
        $company = $this->makeCompany();
        $user    = $this->makeUser('analyst', $company);
        $id      = $this->def('Entry page KPI');
        $this->def('Switched off KPI', $company->id, ['is_active' => false]);
        $this->track($company->id, $id, '2025-03', 4, 5);

        $props = $this->props($this->actingAs($user)->get($this->url('entry', $company, ['period_type' => 'monthly', 'period_label' => '2025-03']))->assertOk());
        $rows  = array_column($props['rows'], null, 'name');

        $this->assertEqualsWithDelta(4, $rows['Entry page KPI']['actual'], 0.0001);
        $this->assertEqualsWithDelta(5, $rows['Entry page KPI']['target'], 0.0001);
        $this->assertFalse($rows['Entry page KPI']['auto_synced']);
        $this->assertArrayNotHasKey('Switched off KPI', $rows);
    }

    // ── Library: hide / show, custom KPIs ─────────────────────────────────────

    public function test_hiding_a_global_kpi_hides_it_for_this_company_only(): void
    {
        $company = $this->makeCompany();
        $user    = $this->makeUser('analyst', $company);
        $other   = $this->makeCompany();
        $otherUser = $this->makeUser('analyst', $other);
        $id      = $this->def('Global NIM');

        $this->actingAs($user)->patch($this->url('toggle-active', $company, ['definition' => $id]))->assertRedirect();

        $this->assertArrayNotHasKey('Global NIM', $this->cards($company, $user));
        $this->assertArrayHasKey('Global NIM', $this->cards($other, $otherUser), 'the other company still has it');
        $this->assertSame(1, (int) DB::table('kpi_definitions')->where('id', $id)->value('is_active'), 'the shared definition is never changed');

        $this->actingAs($user)->patch($this->url('toggle-active', $company, ['definition' => $id]))->assertRedirect();
        $this->assertArrayHasKey('Global NIM', $this->cards($company, $user), 'toggled back on');
    }

    public function test_the_library_shows_hidden_kpis_as_switched_off_so_they_can_be_turned_back_on(): void
    {
        $company = $this->makeCompany();
        $user    = $this->makeUser('analyst', $company);
        $id      = $this->def('Hidden global');
        $this->actingAs($user)->patch($this->url('toggle-active', $company, ['definition' => $id]));

        $props = $this->props($this->actingAs($user)->get($this->url('library', $company))->assertOk());
        $defs  = array_column($props['definitions'], null, 'name');

        $this->assertFalse((bool) $defs['Hidden global']['is_active']);
    }

    public function test_a_custom_kpi_belongs_to_the_company_that_created_it(): void
    {
        $company = $this->makeCompany();
        $user    = $this->makeUser('analyst', $company);
        $other   = $this->makeCompany();
        $otherUser = $this->makeUser('analyst', $other);

        $this->actingAs($user)->post($this->url('store-custom', $company), [
            'name' => 'Branch visits', 'category' => 'non_financial', 'unit' => 'number', 'higher_is_better' => true, 'description' => 'per month',
        ])->assertRedirect($this->url('library', $company));

        $row = DB::table('kpi_definitions')->where('name', 'Branch visits')->first();
        $this->assertSame($company->id, (int) $row->company_id, 'owned by the company — not a shared KPI');
        $this->assertSame('manual', $row->source);
        $this->assertArrayHasKey('Branch visits', $this->cards($company, $user));
        $this->assertArrayNotHasKey('Branch visits', $this->cards($other, $otherUser));
    }

    public function test_a_custom_kpi_needs_a_name_a_category_and_a_unit_from_the_lists(): void
    {
        $company = $this->makeCompany();
        $user    = $this->makeUser('analyst', $company);

        $this->actingAs($user)->postJson($this->url('store-custom', $company), [])->assertStatus(422)->assertJsonValidationErrors(['name', 'category', 'unit', 'higher_is_better']);
        $this->actingAs($user)->postJson($this->url('store-custom', $company), ['name' => 'x', 'category' => 'other', 'unit' => 'miles', 'higher_is_better' => true])
            ->assertStatus(422)->assertJsonValidationErrors(['category', 'unit']);
    }

    public function test_a_company_edits_and_switches_off_its_own_custom_kpi_but_not_another_companys_or_a_global_one(): void
    {
        $company = $this->makeCompany();
        $user    = $this->makeUser('analyst', $company);
        $other   = $this->makeCompany();
        $mine    = $this->def('Mine', $company->id);
        $theirs  = $this->def('Theirs', $other->id);
        $global  = $this->def('Global one');
        $body    = ['name' => 'Renamed', 'category' => 'financial', 'unit' => 'ratio', 'higher_is_better' => false];

        $this->actingAs($user)->put($this->url('update-custom', $company, ['definition' => $mine]), $body)->assertRedirect();
        $this->assertSame('Renamed', DB::table('kpi_definitions')->where('id', $mine)->value('name'));
        $this->assertSame('ratio', DB::table('kpi_definitions')->where('id', $mine)->value('unit'));

        $this->actingAs($user)->put($this->url('update-custom', $company, ['definition' => $theirs]), $body)->assertForbidden();
        $this->actingAs($user)->put($this->url('update-custom', $company, ['definition' => $global]), $body)->assertForbidden();
        $this->assertSame('Theirs', DB::table('kpi_definitions')->where('id', $theirs)->value('name'));
        $this->assertSame('Global one', DB::table('kpi_definitions')->where('id', $global)->value('name'));

        $this->actingAs($user)->patch($this->url('toggle-active', $company, ['definition' => $mine]))->assertRedirect();
        $this->assertSame(0, (int) DB::table('kpi_definitions')->where('id', $mine)->value('is_active'));
        $this->actingAs($user)->patch($this->url('toggle-active', $company, ['definition' => $theirs]))->assertForbidden();
    }

    public function test_deleting_a_custom_kpi_removes_its_figures_and_needs_a_manager(): void
    {
        $company = $this->makeCompany();
        $analyst = $this->makeUser('analyst', $company);
        $manager = $this->makeUser('manager', $company);
        $other   = $this->makeCompany();
        $mine    = $this->def('To delete', $company->id);
        $theirs  = $this->def('Not ours', $other->id);
        $global  = $this->def('Global keep');
        $this->track($company->id, $mine, '2025-03', 1, 2);

        $this->actingAs($analyst)->delete($this->url('delete-custom', $company, ['definition' => $mine]))->assertForbidden();
        $this->assertSame(1, DB::table('kpi_definitions')->where('id', $mine)->count());

        $this->actingAs($manager)->delete($this->url('delete-custom', $company, ['definition' => $theirs]))->assertForbidden();
        $this->actingAs($manager)->delete($this->url('delete-custom', $company, ['definition' => $global]))->assertForbidden();
        $this->assertSame(1, DB::table('kpi_definitions')->where('id', $theirs)->count());
        $this->assertSame(1, DB::table('kpi_definitions')->where('id', $global)->count());

        $this->actingAs($manager)->delete($this->url('delete-custom', $company, ['definition' => $mine]))->assertRedirect();
        $this->assertSame(0, DB::table('kpi_definitions')->where('id', $mine)->count());
        $this->assertSame(0, DB::table('kpi_trackings')->where('kpi_definition_id', $mine)->count());
    }

    // ── Auto-sync from the financial statements ───────────────────────────────

    public function test_a_statement_feeds_the_kpis_that_are_mapped_to_its_figures(): void
    {
        $company = $this->makeCompany();
        $manual  = $this->def('Manual one');
        $auto    = $this->def('Gross margin', null, ['source' => 'auto_fs', 'fs_mapping' => 'gross_margin_pct']);
        $ownAuto = $this->def('Own net margin', $company->id, ['source' => 'auto_fs', 'fs_mapping' => 'net_margin_pct']);
        $other   = $this->makeCompany();
        $theirs  = $this->def('Their margin', $other->id, ['source' => 'auto_fs', 'fs_mapping' => 'gross_margin_pct']);

        KpiController::syncFromStatement($company->id, 'monthly', '2025-03', ['gross_margin_pct' => 60.5, 'net_margin_pct' => 35.0, 'unmapped_total' => 5]);

        $rows = DB::table('kpi_trackings')->where('company_id', $company->id)->get()->keyBy('kpi_definition_id');
        $this->assertEqualsWithDelta(60.5, (float) $rows[$auto]->actual, 0.0001);
        $this->assertSame(1, (int) $rows[$auto]->auto_synced);
        $this->assertEqualsWithDelta(35.0, (float) $rows[$ownAuto]->actual, 0.0001);
        $this->assertArrayNotHasKey($manual, $rows->all(), 'a manual KPI is not touched');
        $this->assertArrayNotHasKey($theirs, $rows->all(), "another company's own KPI is not touched");
    }

    public function test_a_statement_does_not_feed_a_kpi_the_company_has_hidden_or_a_figure_that_is_missing(): void
    {
        $company = $this->makeCompany();
        $user    = $this->makeUser('analyst', $company);
        $hidden  = $this->def('Hidden auto', null, ['source' => 'auto_fs', 'fs_mapping' => 'roe']);
        $nulled  = $this->def('Null auto', null, ['source' => 'auto_fs', 'fs_mapping' => 'roa']);
        $absent  = $this->def('Absent auto', null, ['source' => 'auto_fs', 'fs_mapping' => 'does_not_exist']);
        $this->actingAs($user)->patch($this->url('toggle-active', $company, ['definition' => $hidden]));

        KpiController::syncFromStatement($company->id, 'monthly', '2025-03', ['roe' => 12.0, 'roa' => null]);

        $this->assertSame(0, DB::table('kpi_trackings')->where('company_id', $company->id)->count());
    }

    public function test_a_second_sync_updates_the_actual_and_keeps_the_target_typed_in(): void
    {
        $company = $this->makeCompany();
        $auto    = $this->def('Equity ratio', null, ['source' => 'auto_fs', 'fs_mapping' => 'equity_ratio']);
        $this->track($company->id, $auto, '2025-03', null, 40);

        KpiController::syncFromStatement($company->id, 'monthly', '2025-03', ['equity_ratio' => 42.0]);
        KpiController::syncFromStatement($company->id, 'monthly', '2025-03', ['equity_ratio' => 45.0]);

        $rows = DB::table('kpi_trackings')->where('company_id', $company->id)->get();
        $this->assertCount(1, $rows);
        $this->assertEqualsWithDelta(45.0, (float) $rows[0]->actual, 0.0001);
        $this->assertEqualsWithDelta(40.0, (float) $rows[0]->target, 0.0001);
        $this->assertSame(1, (int) $rows[0]->auto_synced);
    }

    // ── Who may do what ───────────────────────────────────────────────────────

    public function test_a_viewer_may_look_at_the_kpis_but_not_change_anything(): void
    {
        $company = $this->makeCompany();
        $viewer  = $this->makeUser('viewer', $company);
        $id      = $this->def('Viewer KPI', $company->id);

        $this->actingAs($viewer)->get($this->url('index', $company))->assertOk();
        $this->actingAs($viewer)->get($this->url('entry', $company))->assertOk();
        $this->actingAs($viewer)->get($this->url('library', $company))->assertOk();
        $this->save($company, $viewer, [['kpi_definition_id' => $id, 'actual' => '1']])->assertForbidden();
        $this->actingAs($viewer)->patch($this->url('toggle-active', $company, ['definition' => $id]))->assertForbidden();
        $this->actingAs($viewer)->post($this->url('store-custom', $company), ['name' => 'x', 'category' => 'financial', 'unit' => 'number', 'higher_is_better' => true])->assertForbidden();
        $this->assertSame(0, DB::table('kpi_trackings')->count());
    }

    public function test_another_company_cannot_see_or_change_these_pages(): void
    {
        $company  = $this->makeCompany();
        $stranger = $this->makeUser('manager', $this->makeCompany());
        $id       = $this->def('Private KPI', $company->id);

        $this->actingAs($stranger)->get($this->url('index', $company))->assertForbidden();
        $this->actingAs($stranger)->get($this->url('library', $company))->assertForbidden();
        $this->save($company, $stranger, [['kpi_definition_id' => $id, 'actual' => '1']])->assertForbidden();
        $this->actingAs($stranger)->delete($this->url('delete-custom', $company, ['definition' => $id]))->assertForbidden();
        $this->assertSame(1, DB::table('kpi_definitions')->where('id', $id)->count());
    }
}
