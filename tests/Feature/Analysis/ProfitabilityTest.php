<?php

namespace Tests\Feature\Analysis;

use Illuminate\Support\Facades\DB;
use Tests\Concerns\BuildsCompany;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  FinVero NBFS — Profitability: P&L mapping, manual inputs, dashboard, trend, insights, notes
//  Location: tests/Feature/Analysis/ProfitabilityTest.php
//
//  Revenue (company A): Jan 4,000 · Feb 5,000 · Mar 6,000 → 15,000
//  Expenses:  Admin (Rent 1,000 Jan/Feb/Mar + Supplies 200 Jan) = 3,200   → mapped to OpEx
//             Marketing (Ads 500 Feb + 1,500 Mar)                = 2,000   → mapped to COGS
//  P&L for Q1: Gross profit 13,000 · EBITDA 9,800 · EBIT 9,800 · EBT 9,800 · Net 9,800.
// ══════════════════════════════════════════════════════════════════
class ProfitabilityTest extends TestCase
{
    use BuildsCompany;

    private function withData(bool $mapped = true): array
    {
        $company = $this->makeCompany();
        $user    = $this->makeUser('manager', $company);
        $this->dataFor($company->id, $user->id, $mapped);

        return [$company, $user];
    }

    private function dataFor(int $companyId, int $userId, bool $mapped = true): void
    {
        $upload = DB::table('expense_uploads')->insertGetId([
            'company_id' => $companyId, 'uploaded_by' => $userId, 'file_path' => 'x.xlsx', 'period_from' => '2025-01-01', 'period_to' => '2025-03-31',
            'date_format' => 'YYYY-MM-DD', 'row_count' => 6, 'status' => 'completed', 'created_at' => now(), 'updated_at' => now(),
        ]);
        foreach ([
            ['2025-01-10', 'Admin', 'Rent', 1000], ['2025-01-20', 'Admin', 'Supplies', 200], ['2025-02-05', 'Admin', 'Rent', 1000],
            ['2025-02-15', 'Marketing', 'Ads', 500], ['2025-03-10', 'Admin', 'Rent', 1000], ['2025-03-12', 'Marketing', 'Ads', 1500],
        ] as [$d, $c, $i, $a]) {
            $this->addExpense($companyId, $upload, $d, $c, $i, $a);
        }

        $revUpload = DB::table('revenues_uploads')->insertGetId([
            'company_id' => $companyId, 'file_path' => 'r.xlsx', 'original_filename' => 'r.xlsx', 'period_from' => '2025-01-01', 'period_to' => '2025-03-31',
            'date_format' => 'YYYY-MM-DD', 'status' => 'done', 'uploaded_by' => $userId, 'created_at' => now(), 'updated_at' => now(),
        ]);
        foreach ([['2025-01-15', 4000], ['2025-02-15', 5000], ['2025-03-15', 6000]] as [$d, $amount]) {
            DB::table('revenues_data')->insert([
                'company_id' => $companyId, 'upload_id' => $revUpload, 'date' => $d, 'revenue_stream' => 'Leasing',
                'interest_revenues_amount' => $amount, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        if ($mapped) {
            $this->mapCategory($companyId, 'Admin', 'opex');
            $this->mapCategory($companyId, 'Marketing', 'cogs');
        }
    }

    private function addExpense(int $companyId, int $uploadId, string $date, string $cat, string $item, float $amount): void
    {
        DB::table('expense_data')->insert([
            'company_id' => $companyId, 'upload_id' => $uploadId, 'date' => $date, 'expense_category' => $cat, 'expense_sub_category' => $cat,
            'expense_name' => $item, 'expense_amount' => $amount, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function mapCategory(int $companyId, string $category, string $line): void
    {
        DB::table('profitability_pl_mappings')->updateOrInsert(
            ['company_id' => $companyId, 'expense_category' => $category],
            ['pl_line' => $line, 'created_at' => now(), 'updated_at' => now()]
        );
    }

    private function url(string $name, $company, array $extra = []): string
    {
        return route("company.profitability.{$name}", ['company' => $company->id] + $extra);
    }

    private function data($company, $user, array $override = [])
    {
        return $this->actingAs($user)->getJson($this->url('data', $company, array_merge(['date_from' => '2025-01-01', 'date_to' => '2025-03-31', 'period_type' => 'month'], $override)))->assertOk();
    }

    private function waterfall($response): array
    {
        return array_column($response->json('waterfall'), null, 'label');
    }

    // ── Dashboard: the P&L waterfall ──────────────────────────────────────────

    public function test_the_waterfall_walks_from_revenue_down_to_net_profit(): void
    {
        [$company, $user] = $this->withData();

        $w = $this->waterfall($this->data($company, $user));

        $this->assertEqualsWithDelta(15000, $w['Revenue']['value'], 0.001);
        $this->assertEqualsWithDelta(2000, $w['COGS']['value'], 0.001);
        $this->assertEqualsWithDelta(13000, $w['Gross Profit']['value'], 0.001);
        $this->assertEqualsWithDelta(86.67, $w['Gross Profit']['margin'], 0.01);
        $this->assertEqualsWithDelta(3200, $w['OpEx']['value'], 0.001);
        $this->assertEqualsWithDelta(9800, $w['EBITDA']['value'], 0.001);
        $this->assertEqualsWithDelta(65.33, $w['EBITDA']['margin'], 0.01);
        $this->assertEqualsWithDelta(9800, $w['EBIT']['value'], 0.001);
        $this->assertEqualsWithDelta(9800, $w['EBT']['value'], 0.001);
        $this->assertEqualsWithDelta(9800, $w['Net Profit']['value'], 0.001);
    }

    public function test_the_kpi_cards_repeat_the_same_figures(): void
    {
        [$company, $user] = $this->withData();

        $k = $this->data($company, $user)->json('kpis');

        $this->assertEqualsWithDelta(15000, $k['revenue']['amount'], 0.001);
        $this->assertEqualsWithDelta(13000, $k['gross_profit']['amount'], 0.001);
        $this->assertEqualsWithDelta(9800, $k['ebitda']['amount'], 0.001);
        $this->assertEqualsWithDelta(9800, $k['net_profit']['amount'], 0.001);
        $this->assertEqualsWithDelta(65.33, $k['net_profit']['margin'], 0.01);
        $this->assertEqualsWithDelta(0, $k['unmapped'], 0.001);
    }

    public function test_the_dashboard_only_covers_the_dates_asked_for(): void
    {
        [$company, $user] = $this->withData();

        $w = $this->waterfall($this->data($company, $user, ['date_from' => '2025-03-01', 'date_to' => '2025-03-31']));

        $this->assertEqualsWithDelta(6000, $w['Revenue']['value'], 0.001);
        $this->assertEqualsWithDelta(1500, $w['COGS']['value'], 0.001);
        $this->assertEqualsWithDelta(1000, $w['OpEx']['value'], 0.001);
        $this->assertEqualsWithDelta(3500, $w['Net Profit']['value'], 0.001);
    }

    public function test_the_amounts_mapped_to_each_line_land_on_that_line(): void
    {
        [$company, $user] = $this->withData();
        $this->mapCategory($company->id, 'Admin', 'da');          // Admin 3,200 is now depreciation
        $this->mapCategory($company->id, 'Marketing', 'interest');   // Marketing 2,000 is now interest

        $w = $this->waterfall($this->data($company, $user));

        $this->assertEqualsWithDelta(0, $w['COGS']['value'], 0.001);
        $this->assertEqualsWithDelta(15000, $w['EBITDA']['value'], 0.001, 'no COGS, no OpEx');
        $this->assertEqualsWithDelta(3200, $w['D&A']['value'], 0.001);
        $this->assertEqualsWithDelta(11800, $w['EBIT']['value'], 0.001);
        $this->assertEqualsWithDelta(2000, $w['Interest']['value'], 0.001);
        $this->assertEqualsWithDelta(9800, $w['EBT']['value'], 0.001);
        $this->assertEqualsWithDelta(9800, $w['Net Profit']['value'], 0.001);
    }

    public function test_a_category_that_is_not_mapped_is_left_out_of_the_pl_and_reported_as_unmapped(): void
    {
        [$company, $user] = $this->withData(false);
        $this->mapCategory($company->id, 'Admin', 'opex');   // Marketing (2,000) stays unmapped

        $r = $this->data($company, $user);

        $this->assertEqualsWithDelta(2000, $r->json('kpis.unmapped'), 0.001);
        $this->assertEqualsWithDelta(11800, $this->waterfall($r)['EBITDA']['value'], 0.001, '15,000 − 3,200: the unmapped 2,000 is not deducted');
    }

    public function test_the_trend_follows_the_same_rule_for_unmapped_categories_as_the_totals(): void
    {
        [$company, $user] = $this->withData(false);
        $this->mapCategory($company->id, 'Admin', 'opex');   // Marketing unmapped

        $net = $this->data($company, $user)->json('trend.metrics.net_profit');

        $this->assertEqualsWithDelta(11800, array_sum(array_column($net, 'value')), 0.001, 'the months add up to the dashboard total');
    }

    public function test_the_dashboard_never_counts_another_companys_figures(): void
    {
        [$company, $user] = $this->withData();
        $other = $this->makeCompany();
        $this->dataFor($other->id, $this->makeUser('manager', $other)->id);

        $w = $this->waterfall($this->data($company, $user));

        $this->assertEqualsWithDelta(15000, $w['Revenue']['value'], 0.001);
        $this->assertEqualsWithDelta(9800, $w['Net Profit']['value'], 0.001);
    }

    public function test_the_dashboard_needs_dates_and_a_valid_period_type(): void
    {
        [$company, $user] = $this->withData();

        $this->actingAs($user)->getJson($this->url('data', $company, ['period_type' => 'month']))->assertStatus(422)->assertJsonValidationErrors(['date_from', 'date_to']);
        $this->actingAs($user)->getJson($this->url('data', $company, ['date_from' => '2025-01-01', 'date_to' => '2025-03-31', 'period_type' => 'week']))->assertStatus(422)->assertJsonValidationErrors('period_type');
    }

    // ── Trend ─────────────────────────────────────────────────────────────────

    public function test_the_trend_gives_each_profit_level_per_month_with_its_margin_and_growth(): void
    {
        [$company, $user] = $this->withData();

        $t = $this->data($company, $user)->json('trend');

        $this->assertSame(['2025-Jan', '2025-Feb', '2025-Mar'], $t['periods']);
        $ebitda = $t['metrics']['ebitda'];
        $this->assertEqualsWithDelta(2800, $ebitda['2025-Jan']['value'], 0.001, '4,000 − 1,200');
        $this->assertEqualsWithDelta(3500, $ebitda['2025-Feb']['value'], 0.001, '5,000 − 500 − 1,000');
        $this->assertEqualsWithDelta(3500, $ebitda['2025-Mar']['value'], 0.001);
        $this->assertEqualsWithDelta(70.0, $ebitda['2025-Jan']['margin'], 0.05);
        $this->assertNull($ebitda['2025-Jan']['gr']);
        $this->assertEqualsWithDelta(25.0, $ebitda['2025-Feb']['gr'], 0.05, '(3,500 − 2,800) / 2,800');
        $this->assertEqualsWithDelta(4000, $t['metrics']['gross_profit']['2025-Jan']['value'], 0.001);
        $this->assertEqualsWithDelta(4500, $t['metrics']['gross_profit']['2025-Mar']['value'], 0.001);
    }

    public function test_the_trend_can_group_by_quarter_half_or_year(): void
    {
        [$company, $user] = $this->withData();

        $quarter = $this->data($company, $user, ['period_type' => 'quarter'])->json('trend');
        $this->assertSame(['2025-Q1'], $quarter['periods']);
        $this->assertEqualsWithDelta(9800, $quarter['metrics']['ebitda']['2025-Q1']['value'], 0.001);

        $this->assertSame(['2025-H1'], $this->data($company, $user, ['period_type' => 'semi'])->json('trend.periods'));
        $this->assertEquals(['2025'], $this->data($company, $user, ['period_type' => 'year'])->json('trend.periods'));
    }

    // ── Manual inputs (D&A, interest, tax typed in by the user) ───────────────

    private function saveManual($company, $user, array $body)
    {
        return $this->actingAs($user)->postJson($this->url('manual-input', $company), $body);
    }

    public function test_manual_amounts_can_be_saved_and_a_second_save_for_the_same_period_replaces_the_first(): void
    {
        [$company, $user] = $this->withData();

        $this->saveManual($company, $user, ['period_type' => 'month', 'period_label' => '2025-Feb', 'da_amount' => 300, 'interest_amount' => 200, 'tax_amount' => 100, 'notes' => 'first'])
            ->assertOk()->assertJson(['success' => true]);
        $this->saveManual($company, $user, ['period_type' => 'month', 'period_label' => '2025-Feb', 'da_amount' => 350])->assertOk();

        $rows = DB::table('profitability_manual_inputs')->where('company_id', $company->id)->get();
        $this->assertCount(1, $rows);
        $this->assertEqualsWithDelta(350, (float) $rows[0]->da_amount, 0.001);
        $this->assertEqualsWithDelta(0, (float) $rows[0]->interest_amount, 0.001, 'amounts left empty are saved as 0');
        $this->assertSame($user->id, (int) $rows[0]->created_by);
    }

    public function test_manual_amounts_reach_the_dashboard_totals(): void
    {
        [$company, $user] = $this->withData();
        $this->saveManual($company, $user, ['period_type' => 'month', 'period_label' => '2025-Feb', 'da_amount' => 300, 'interest_amount' => 200, 'tax_amount' => 100])->assertOk();

        $w = $this->waterfall($this->data($company, $user));

        $this->assertEqualsWithDelta(300, $w['D&A']['value'], 0.001);
        $this->assertEqualsWithDelta(9500, $w['EBIT']['value'], 0.001);
        $this->assertEqualsWithDelta(200, $w['Interest']['value'], 0.001);
        $this->assertEqualsWithDelta(9300, $w['EBT']['value'], 0.001);
        $this->assertEqualsWithDelta(100, $w['Tax']['value'], 0.001);
        $this->assertEqualsWithDelta(9200, $w['Net Profit']['value'], 0.001);
    }

    public function test_manual_amounts_of_a_month_outside_the_chosen_dates_are_not_counted(): void
    {
        [$company, $user] = $this->withData();
        $this->saveManual($company, $user, ['period_type' => 'month', 'period_label' => '2025-Feb', 'da_amount' => 300])->assertOk();

        $march = $this->waterfall($this->data($company, $user, ['date_from' => '2025-03-01', 'date_to' => '2025-03-31']));
        $this->assertEqualsWithDelta(0, $march['D&A']['value'], 0.001);

        $feb = $this->waterfall($this->data($company, $user, ['date_from' => '2025-02-01', 'date_to' => '2025-02-28']));
        $this->assertEqualsWithDelta(300, $feb['D&A']['value'], 0.001);
    }

    public function test_manual_amounts_are_also_in_the_monthly_trend(): void
    {
        [$company, $user] = $this->withData();
        $this->saveManual($company, $user, ['period_type' => 'month', 'period_label' => '2025-Feb', 'da_amount' => 300, 'interest_amount' => 200, 'tax_amount' => 100])->assertOk();

        $net = $this->data($company, $user)->json('trend.metrics.net_profit');

        $this->assertEqualsWithDelta(2800, $net['2025-Jan']['value'], 0.001);
        $this->assertEqualsWithDelta(2900, $net['2025-Feb']['value'], 0.001, '3,500 − 300 − 200 − 100');
        $this->assertEqualsWithDelta(9200, array_sum(array_column($net, 'value')), 0.001, 'the months add up to the waterfall: 9,800 − 600');
    }

    public function test_quarterly_manual_amounts_count_when_the_dashboard_is_viewed_by_quarter(): void
    {
        [$company, $user] = $this->withData();
        $this->saveManual($company, $user, ['period_type' => 'quarter', 'period_label' => '2025-Q1', 'da_amount' => 900])->assertOk();

        $byQuarter = $this->waterfall($this->data($company, $user, ['period_type' => 'quarter']));
        $this->assertEqualsWithDelta(900, $byQuarter['D&A']['value'], 0.001);
        $this->assertEqualsWithDelta(8900, $byQuarter['Net Profit']['value'], 0.001);

        $byMonth = $this->waterfall($this->data($company, $user, ['period_type' => 'month']));
        $this->assertEqualsWithDelta(0, $byMonth['D&A']['value'], 0.001, 'a quarterly figure is not added to the monthly view');
    }

    public function test_the_manual_input_list_shows_every_period_with_what_was_typed(): void
    {
        [$company, $user] = $this->withData();
        $this->saveManual($company, $user, ['period_type' => 'month', 'period_label' => '2025-Feb', 'da_amount' => 300, 'notes' => 'depreciation run'])->assertOk();

        $list = array_column($this->data($company, $user)->json('manual_list'), null, 'period_label');

        $this->assertSame(['2025-Jan', '2025-Feb', '2025-Mar'], array_keys($list));
        $this->assertEqualsWithDelta(300, $list['2025-Feb']['da_amount'], 0.001);
        $this->assertSame('depreciation run', $list['2025-Feb']['notes']);
        $this->assertEqualsWithDelta(0, $list['2025-Jan']['da_amount'], 0.001);
    }

    public function test_a_manual_input_needs_a_period_and_cannot_be_negative(): void
    {
        [$company, $user] = $this->withData();

        $this->saveManual($company, $user, ['da_amount' => 5])->assertStatus(422)->assertJsonValidationErrors(['period_type', 'period_label']);
        $this->saveManual($company, $user, ['period_type' => 'week', 'period_label' => 'x'])->assertStatus(422)->assertJsonValidationErrors('period_type');
        $this->saveManual($company, $user, ['period_type' => 'month', 'period_label' => '2025-Feb', 'tax_amount' => -1])->assertStatus(422)->assertJsonValidationErrors('tax_amount');
        $this->assertSame(0, DB::table('profitability_manual_inputs')->count());
    }

    public function test_manual_amounts_of_another_company_are_never_used(): void
    {
        [$company, $user] = $this->withData();
        $other     = $this->makeCompany();
        $otherUser = $this->makeUser('manager', $other);
        $this->dataFor($other->id, $otherUser->id);
        $this->saveManual($other, $otherUser, ['period_type' => 'month', 'period_label' => '2025-Feb', 'da_amount' => 5000])->assertOk();

        $this->assertEqualsWithDelta(0, $this->waterfall($this->data($company, $user))['D&A']['value'], 0.001);
    }

    // ── P&L mapping ───────────────────────────────────────────────────────────

    public function test_the_mapping_page_lists_the_expense_categories_and_what_they_are_mapped_to(): void
    {
        [$company, $user] = $this->withData();

        $props = $this->props($this->actingAs($user)->get($this->url('mapping', $company))->assertOk());

        $this->assertSame(['Admin', 'Marketing'], $props['categories']);
        $this->assertSame('opex', $props['mappings']['Admin']);
        $this->assertSame('cogs', $props['mappings']['Marketing']);
        $this->assertSame(['cogs', 'opex', 'da', 'interest', 'tax', 'other'], array_keys($props['plLines']));
    }

    public function test_saving_the_mapping_changes_the_pl_and_a_second_save_updates_instead_of_duplicating(): void
    {
        [$company, $user] = $this->withData(false);

        $this->actingAs($user)->postJson($this->url('save-mappings', $company), ['mappings' => ['Admin' => 'opex', 'Marketing' => 'cogs']])->assertOk()->assertJson(['success' => true]);
        $this->actingAs($user)->postJson($this->url('save-mappings', $company), ['mappings' => ['Marketing' => 'other']])->assertOk();

        $this->assertSame(2, DB::table('profitability_pl_mappings')->where('company_id', $company->id)->count());
        $this->assertSame('other', DB::table('profitability_pl_mappings')->where('company_id', $company->id)->where('expense_category', 'Marketing')->value('pl_line'));
        $this->assertEqualsWithDelta(0, $this->waterfall($this->data($company, $user))['COGS']['value'], 0.001);
    }

    public function test_the_mapping_refuses_an_unknown_pl_line(): void
    {
        [$company, $user] = $this->withData(false);

        $this->actingAs($user)->postJson($this->url('save-mappings', $company), ['mappings' => ['Admin' => 'profit']])->assertStatus(422);
        $this->actingAs($user)->postJson($this->url('save-mappings', $company), [])->assertStatus(422)->assertJsonValidationErrors('mappings');
        $this->assertSame(0, DB::table('profitability_pl_mappings')->where('company_id', $company->id)->count());
    }

    // ── Dashboard page ────────────────────────────────────────────────────────

    public function test_the_page_sends_the_user_to_upload_data_first_when_there_is_none(): void
    {
        $empty = $this->makeCompany();

        $this->actingAs($this->makeUser('manager', $empty))->get($this->url('index', $empty))->assertRedirect(route('company.revenues.index', ['company' => $empty->id]));
    }

    public function test_the_page_opens_on_the_last_expense_year_and_says_whether_the_mapping_is_done(): void
    {
        [$company, $user] = $this->withData(false);

        $props = $this->props($this->actingAs($user)->get($this->url('index', $company))->assertOk());
        $this->assertSame('2025-01-01', $props['defaultFrom']);
        $this->assertSame('2025-03-12', $props['defaultTo']);
        $this->assertFalse($props['hasMappings']);

        $this->mapCategory($company->id, 'Admin', 'opex');
        $this->assertTrue($this->props($this->actingAs($user)->get($this->url('index', $company)))['hasMappings']);
    }

    // ── Insights ──────────────────────────────────────────────────────────────

    private function insights($company, $user): array
    {
        return array_column(
            $this->actingAs($user)->getJson($this->url('insights', $company, ['date_from' => '2025-01-01', 'date_to' => '2025-03-31']))->assertOk()->json('insights'),
            'title'
        );
    }

    public function test_the_insights_praise_strong_margins_and_flag_a_falling_margin(): void
    {
        [$company, $user] = $this->withData();

        $titles = $this->insights($company, $user);

        $this->assertContains('Strong Gross Margin', $titles, '86.7 %');
        $this->assertContains('Strong Profitability', $titles, '65.3 % net margin');
        $this->assertContains('Margin Compression', $titles, 'March margin 58.3 % v February 70 %');
        $this->assertNotContains('No COGS Mapped', $titles);
    }

    public function test_the_insights_say_so_when_nothing_is_mapped_to_cogs(): void
    {
        [$company, $user] = $this->withData(false);

        $this->assertContains('No COGS Mapped', $this->insights($company, $user));
    }

    public function test_the_insights_flag_a_net_loss(): void
    {
        [$company, $user] = $this->withData();
        $upload = DB::table('expense_uploads')->where('company_id', $company->id)->value('id');
        $this->addExpense($company->id, $upload, '2025-03-20', 'Legal', 'Settlement', 20000);
        $this->mapCategory($company->id, 'Legal', 'opex');

        $this->assertContains('Net Loss', $this->insights($company, $user));
    }

    public function test_the_insights_ask_for_revenue_when_there_is_none(): void
    {
        $company = $this->makeCompany();
        $user    = $this->makeUser('manager', $company);
        $upload  = DB::table('expense_uploads')->insertGetId([
            'company_id' => $company->id, 'uploaded_by' => $user->id, 'file_path' => 'x.xlsx', 'period_from' => '2025-01-01', 'period_to' => '2025-03-31',
            'date_format' => 'YYYY-MM-DD', 'row_count' => 1, 'status' => 'completed', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->addExpense($company->id, $upload, '2025-01-10', 'Admin', 'Rent', 1000);

        $this->assertSame(['No Revenue Data'], $this->insights($company, $user));
    }

    public function test_the_insights_count_manual_amounts(): void
    {
        [$company, $user] = $this->withData();
        // 9,800 of EBITDA less 12,000 of manual interest turns the quarter into a loss
        $this->saveManual($company, $user, ['period_type' => 'month', 'period_label' => '2025-Feb', 'interest_amount' => 12000])->assertOk();

        $this->assertContains('Net Loss', $this->insights($company, $user));
    }

    // ── Notes ─────────────────────────────────────────────────────────────────

    public function test_a_note_is_saved_for_the_period_read_edited_and_deleted_by_its_author_only(): void
    {
        [$company, $user] = $this->withData();
        $period = ['date_from' => '2025-01-01', 'date_to' => '2025-03-31'];

        $this->actingAs($user)->postJson($this->url('store-note', $company), $period + ['note' => 'Margins fell in March'])->assertOk();
        $notes = $this->actingAs($user)->getJson($this->url('get-notes', $company, $period))->assertOk()->json('notes');
        $this->assertCount(1, $notes);
        $this->assertSame('Margins fell in March', $notes[0]['note']);
        $id = $notes[0]['id'];

        $colleague = $this->makeUser('manager', $company);
        $this->actingAs($colleague)->putJson(route('company.profitability.update-note', ['company' => $company->id, 'noteId' => $id]), ['note' => 'hacked'])->assertOk();
        $this->assertSame('Margins fell in March', DB::table('profitability_dashboard_notes')->where('id', $id)->value('note'), 'only the author edits');
        $this->actingAs($colleague)->deleteJson(route('company.profitability.destroy-note', ['company' => $company->id, 'noteId' => $id]))->assertOk();
        $this->assertSame(1, DB::table('profitability_dashboard_notes')->where('id', $id)->count(), 'only the author deletes');

        $this->actingAs($user)->putJson(route('company.profitability.update-note', ['company' => $company->id, 'noteId' => $id]), ['note' => 'Ads campaign cost'])->assertOk();
        $this->assertSame('Ads campaign cost', DB::table('profitability_dashboard_notes')->where('id', $id)->value('note'));
        $this->actingAs($user)->deleteJson(route('company.profitability.destroy-note', ['company' => $company->id, 'noteId' => $id]))->assertOk();
        $this->assertSame(0, DB::table('profitability_dashboard_notes')->where('id', $id)->count());
    }

    public function test_a_note_needs_text_and_dates(): void
    {
        [$company, $user] = $this->withData();

        $this->actingAs($user)->postJson($this->url('store-note', $company), ['date_from' => '2025-01-01', 'date_to' => '2025-03-31'])->assertStatus(422)->assertJsonValidationErrors('note');
    }

    // ── Who may do what ───────────────────────────────────────────────────────

    public function test_a_viewer_may_read_but_not_change_the_mapping_or_the_manual_amounts(): void
    {
        [$company] = $this->withData();
        $viewer = $this->makeUser('viewer', $company);

        $this->actingAs($viewer)->get($this->url('index', $company))->assertOk();
        $this->data($company, $viewer);
        $this->actingAs($viewer)->postJson($this->url('save-mappings', $company), ['mappings' => ['Admin' => 'cogs']])->assertForbidden();
        $this->saveManual($company, $viewer, ['period_type' => 'month', 'period_label' => '2025-Feb', 'da_amount' => 1])->assertForbidden();
        $this->assertSame('opex', DB::table('profitability_pl_mappings')->where('company_id', $company->id)->where('expense_category', 'Admin')->value('pl_line'));
    }

    public function test_an_analyst_may_save_the_mapping_and_manual_amounts(): void
    {
        [$company] = $this->withData();
        $analyst = $this->makeUser('analyst', $company);

        $this->actingAs($analyst)->postJson($this->url('save-mappings', $company), ['mappings' => ['Admin' => 'cogs']])->assertOk();
        $this->saveManual($company, $analyst, ['period_type' => 'month', 'period_label' => '2025-Feb', 'da_amount' => 1])->assertOk();
    }

    public function test_another_company_cannot_see_or_change_these_pages(): void
    {
        [$company] = $this->withData();
        $stranger = $this->makeUser('manager', $this->makeCompany());

        $this->actingAs($stranger)->get($this->url('index', $company))->assertForbidden();
        $this->actingAs($stranger)->getJson($this->url('data', $company, ['date_from' => '2025-01-01', 'date_to' => '2025-03-31', 'period_type' => 'month']))->assertForbidden();
        $this->saveManual($company, $stranger, ['period_type' => 'month', 'period_label' => '2025-Feb', 'da_amount' => 1])->assertForbidden();
    }
}
