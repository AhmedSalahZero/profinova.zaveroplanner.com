<?php

namespace Tests\Feature\Analysis;

use App\Jobs\ProcessRevenuesUpload;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\BuildsCompany;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  FinVero NBFS — Revenues Analysis: dashboard, reports, field mapping, upload, notes
//  Location: tests/Feature/Analysis/RevenuesAnalysisTest.php
//
//  Data used everywhere (company A), revenue of a row = interest + admin fees + corridor change + other:
//    10 Jan 2025  Leasing  Cars   C1   interest 1,000  admin 100  corridor   0  other  50   → 1,150
//    20 Jan 2025  Leasing  Cars   C2   interest 2,000  admin 200  corridor -50  other   0   → 2,150
//     5 Feb 2025  Ijara    Homes  C1   interest 3,000  admin   0  corridor   0  other 100   → 3,100
//    15 Mar 2025  Leasing  Homes  C3   interest 4,000  admin 400  corridor 100  other   0   → 4,500
//  Months: Jan 3,300 · Feb 3,100 · Mar 4,500 · total 10,900. Another company has its own rows that must never show.
// ══════════════════════════════════════════════════════════════════
class RevenuesAnalysisTest extends TestCase
{
    use BuildsCompany;

    private function withData(): array
    {
        $company = $this->makeCompany();
        $user    = $this->makeUser('manager', $company);
        $this->rowsFor($company->id, $user->id);

        return [$company, $user];
    }

    private function rowsFor(int $companyId, int $userId): int
    {
        $uploadId = DB::table('revenues_uploads')->insertGetId([
            'company_id' => $companyId, 'file_path' => 'x.xlsx', 'original_filename' => 'x.xlsx', 'period_from' => '2025-01-01',
            'period_to' => '2025-03-31', 'date_format' => 'YYYY-MM-DD', 'status' => 'done', 'uploaded_by' => $userId,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $rows = [
            ['2025-01-10', 'Leasing', 'Cars', 'C1', 1000, 100, 0, 50],
            ['2025-01-20', 'Leasing', 'Cars', 'C2', 2000, 200, -50, 0],
            ['2025-02-05', 'Ijara', 'Homes', 'C1', 3000, 0, 0, 100],
            ['2025-03-15', 'Leasing', 'Homes', 'C3', 4000, 400, 100, 0],
        ];
        foreach ($rows as [$d, $stream, $cat, $cust, $i, $a, $c, $o]) {
            DB::table('revenues_data')->insert([
                'company_id' => $companyId, 'upload_id' => $uploadId, 'date' => $d, 'revenue_stream' => $stream, 'product_category' => $cat,
                'customer_name' => $cust, 'interest_revenues_amount' => $i, 'admin_fees_revenues_amount' => $a,
                'corridor_change_amount' => $c, 'other_revenues_amount' => $o, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        return $uploadId;
    }

    private function url(string $name, $company, array $extra = []): string
    {
        return route("company.revenues.{$name}", ['company' => $company->id] + $extra);
    }

    private function report($company, $user, array $body)
    {
        return $this->actingAs($user)->postJson($this->url('run-report', $company), array_merge(['date_from' => '2025-01-01', 'date_to' => '2025-03-31'], $body));
    }

    // ── Reports ───────────────────────────────────────────────────────────────

    public function test_single_dimension_adds_up_the_chosen_amount_per_value_and_ranks_the_biggest_first(): void
    {
        [$company, $user] = $this->withData();

        $r = $this->report($company, $user, ['report_type' => 'single_dimension', 'dimension1' => 'revenue_stream', 'metric' => 'interest_revenues_amount'])->assertOk();

        $this->assertSame(['Leasing', 'Ijara'], array_column($r->json('rows'), 'label'));
        $this->assertEqualsWithDelta(7000, $r->json('rows.0.value'), 0.001);
        $this->assertSame(3, (int) $r->json('rows.0.transactions'));
        $this->assertEqualsWithDelta(3000, $r->json('rows.1.value'), 0.001);
    }

    public function test_the_report_only_covers_the_dates_asked_for(): void
    {
        [$company, $user] = $this->withData();

        $r = $this->report($company, $user, ['report_type' => 'single_dimension', 'dimension1' => 'revenue_stream', 'metric' => 'interest_revenues_amount', 'date_from' => '2025-02-01', 'date_to' => '2025-02-28'])->assertOk();

        $this->assertSame(['Ijara'], array_column($r->json('rows'), 'label'));
    }

    public function test_top_n_limits_the_rows(): void
    {
        [$company, $user] = $this->withData();

        $r = $this->report($company, $user, ['report_type' => 'single_dimension', 'dimension1' => 'customer_name', 'metric' => 'interest_revenues_amount', 'top_n' => 2])->assertOk();

        $this->assertCount(2, $r->json('rows'));
        $this->assertEqualsWithDelta(4000, $r->json('rows.0.value'), 0.001, 'C1 and C3 are tied at 4,000');
        $this->assertNotContains('C2', array_column($r->json('rows'), 'label'), 'C2 (2,000) is cut off');
    }

    public function test_the_matrix_crosses_two_dimensions(): void
    {
        [$company, $user] = $this->withData();

        $r = $this->report($company, $user, ['report_type' => 'matrix', 'dimension1' => 'revenue_stream', 'dimension2' => 'product_category', 'metric' => 'interest_revenues_amount'])->assertOk();

        $this->assertSame(['Cars', 'Homes'], $r->json('columns'));
        $byLabel = array_column($r->json('rows'), null, 'label');
        $this->assertEqualsWithDelta(3000, $byLabel['Leasing']['Cars'], 0.001);
        $this->assertEqualsWithDelta(4000, $byLabel['Leasing']['Homes'], 0.001);
        $this->assertEqualsWithDelta(0, $byLabel['Ijara']['Cars'], 0.001, 'no such combination → 0');
        $this->assertEqualsWithDelta(3000, $byLabel['Ijara']['Homes'], 0.001);
    }

    public function test_the_trend_groups_by_month_quarter_or_year(): void
    {
        [$company, $user] = $this->withData();
        $base = ['report_type' => 'trend', 'metric' => 'interest_revenues_amount'];

        $monthly = $this->report($company, $user, $base + ['period' => 'monthly'])->assertOk()->json('rows');
        $this->assertSame(['2025-Jan', '2025-Feb', '2025-Mar'], array_column($monthly, 'period'));
        $this->assertEqualsWithDelta(3000, $monthly[0]['value'], 0.001);
        $this->assertEqualsWithDelta(3000, $monthly[1]['value'], 0.001);
        $this->assertEqualsWithDelta(4000, $monthly[2]['value'], 0.001);

        $quarterly = $this->report($company, $user, $base + ['period' => 'quarterly'])->json('rows');
        $this->assertSame('2025-Q1', $quarterly[0]['period']);
        $this->assertCount(1, $quarterly);
        $this->assertEqualsWithDelta(10000, $quarterly[0]['value'], 0.001);

        $semi = $this->report($company, $user, $base + ['period' => 'semi_annually'])->json('rows');
        $this->assertSame('2025-H1', $semi[0]['period']);

        $yearly = $this->report($company, $user, $base + ['period' => 'annually'])->json('rows');
        $this->assertCount(1, $yearly);
        $this->assertEqualsWithDelta(10000, $yearly[0]['value'], 0.001);
    }

    public function test_the_period_comparison_shows_the_change_between_two_date_ranges(): void
    {
        [$company, $user] = $this->withData();

        $r = $this->report($company, $user, [
            'report_type' => 'period_comparison', 'dimension1' => 'revenue_stream', 'metric' => 'interest_revenues_amount',
            'date_from' => '2025-01-01', 'date_to' => '2025-01-31', 'compare_from' => '2025-02-01', 'compare_to' => '2025-03-31',
        ])->assertOk();

        $rows = array_column($r->json('rows'), null, 'label');
        $this->assertEqualsWithDelta(3000, $rows['Leasing']['period1'], 0.001);
        $this->assertEqualsWithDelta(4000, $rows['Leasing']['period2'], 0.001);
        $this->assertEqualsWithDelta(33.33, $rows['Leasing']['change'], 0.01);
        $this->assertEqualsWithDelta(0, $rows['Ijara']['period1'], 0.001);
        $this->assertNull($rows['Ijara']['change'], 'no change % when the first period had nothing');
    }

    public function test_the_two_factors_trend_has_the_parent_total_and_its_children_per_period(): void
    {
        [$company, $user] = $this->withData();

        $r = $this->report($company, $user, ['report_type' => 'two_factors_trend', 'dimension1' => 'revenue_stream', 'dimension2' => 'product_category', 'metric' => 'interest_revenues_amount', 'period' => 'monthly'])->assertOk();

        $this->assertSame(['2025-Jan', '2025-Feb', '2025-Mar'], $r->json('periods'));
        $leasing = array_column($r->json('rows'), null, 'label')['Leasing'];
        $this->assertEqualsWithDelta(3000, $leasing['cells']['2025-Jan']['value'], 0.001);
        $this->assertEqualsWithDelta(4000, $leasing['cells']['2025-Mar']['value'], 0.001);
        $this->assertEqualsWithDelta(7000, $leasing['total'], 0.001);
        $this->assertEqualsWithDelta(0, $leasing['cells']['2025-Mar']['gr'], 0.001, 'February is 0, so there is no growth percentage');
    }

    public function test_an_unknown_report_type_is_answered_with_an_error_message(): void
    {
        [$company, $user] = $this->withData();

        $this->report($company, $user, ['report_type' => 'nonsense'])->assertOk()->assertJson(['error' => 'Unknown report type']);
    }

    public function test_a_report_field_that_is_not_a_known_column_is_refused(): void
    {
        [$company, $user] = $this->withData();

        $this->report($company, $user, ['report_type' => 'single_dimension', 'dimension1' => 'revenue_stream`; DROP TABLE users; --'])->assertStatus(422)->assertJsonValidationErrors('dimension1');
        $this->report($company, $user, ['report_type' => 'single_dimension', 'dimension1' => 'revenue_stream', 'metric' => 'password'])->assertStatus(422)->assertJsonValidationErrors('metric');
        $this->assertSame(1, DB::table('users')->where('id', $user->id)->count());
    }

    public function test_the_report_needs_dates_and_a_valid_period(): void
    {
        [$company, $user] = $this->withData();

        $this->actingAs($user)->postJson($this->url('run-report', $company), ['report_type' => 'trend'])->assertStatus(422)->assertJsonValidationErrors(['date_from', 'date_to']);
        $this->report($company, $user, ['report_type' => 'trend', 'period' => 'weekly'])->assertStatus(422)->assertJsonValidationErrors('period');
    }

    public function test_a_report_never_shows_the_rows_of_another_company(): void
    {
        [$company, $user] = $this->withData();
        $other = $this->makeCompany();
        $this->rowsFor($other->id, $this->makeUser('manager', $other)->id);

        $r = $this->report($company, $user, ['report_type' => 'single_dimension', 'dimension1' => 'revenue_stream', 'metric' => 'interest_revenues_amount'])->assertOk();

        $this->assertEqualsWithDelta(7000, $r->json('rows.0.value'), 0.001, 'only this company: not 14,000');
    }

    public function test_a_report_can_be_downloaded_as_excel(): void
    {
        [$company, $user] = $this->withData();

        $response = $this->actingAs($user)->get($this->url('export-report', $company, [
            'report_type' => 'single_dimension', 'dimension1' => 'revenue_stream', 'metric' => 'interest_revenues_amount', 'date_from' => '2025-01-01', 'date_to' => '2025-03-31',
        ]));

        $response->assertOk();
        $this->assertStringContainsString('spreadsheet', (string) $response->headers->get('content-type'));
    }

    // ── Dashboard ─────────────────────────────────────────────────────────────

    private function dash($company, $user)
    {
        return $this->actingAs($user)->getJson($this->url('dashboard-data', $company, ['date_from' => '2025-01-01', 'date_to' => '2025-03-31']))->assertOk();
    }

    public function test_the_dashboard_totals_split_the_revenue_into_its_four_types(): void
    {
        [$company, $user] = $this->withData();

        $k = $this->dash($company, $user)->json('kpis');

        $this->assertEqualsWithDelta(10000, $k['total_interest'], 0.001);
        $this->assertEqualsWithDelta(700, $k['total_admin_fees'], 0.001);
        $this->assertEqualsWithDelta(50, $k['total_corridor'], 0.001);
        $this->assertEqualsWithDelta(150, $k['total_other'], 0.001);
        $this->assertEqualsWithDelta(10900, $k['total_revenues'], 0.001);
        $this->assertSame(4, (int) $k['total_records']);
    }

    public function test_the_dashboard_month_cards_follow_the_last_month_that_has_data(): void
    {
        [$company, $user] = $this->withData();

        $k = $this->dash($company, $user)->json('kpis');

        $this->assertSame('Mar 2025', $k['current_month_label']);
        $this->assertEqualsWithDelta(4500, $k['current_month'], 0.001);
        $this->assertEqualsWithDelta(45.2, $k['current_month_gr'], 0.05, '(4,500 − 3,100) / 3,100');
        $this->assertEqualsWithDelta(10900, $k['last_3_months'], 0.001);
        $this->assertEqualsWithDelta(10900, $k['ytd'], 0.001);
    }

    public function test_there_is_no_growth_when_the_earlier_period_has_nothing(): void
    {
        [$company, $user] = $this->withData();
        DB::table('revenues_data')->where('company_id', $company->id)->where('date', '<', '2025-03-01')->delete();

        $k = $this->dash($company, $user)->json('kpis');

        $this->assertGreaterThan(0, $k['current_month']);
        $this->assertNull($k['current_month_gr'], 'nothing in February to compare with');
        $this->assertNull($k['last_3_months_gr']);
    }

    public function test_the_average_per_month_divides_by_whole_calendar_months(): void
    {
        [$company, $user] = $this->withData();

        $k = $this->dash($company, $user)->json('kpis');

        $this->assertEqualsWithDelta(10900 / 3, $k['avg_monthly'], 0.01, 'January to March = 3 months, not 3.97');
    }

    public function test_the_dashboard_finds_the_best_and_the_worst_month_and_counts_customers_and_streams(): void
    {
        [$company, $user] = $this->withData();

        $k = $this->dash($company, $user)->json('kpis');

        $this->assertSame('2025-Mar', $k['best_month_label']);
        $this->assertEqualsWithDelta(4500, $k['best_month_value'], 0.001);
        $this->assertSame('2025-Feb', $k['worst_month_label']);
        $this->assertEqualsWithDelta(3100, $k['worst_month_value'], 0.001);
        $this->assertSame(3, (int) $k['active_customers']);
        $this->assertSame(2, (int) $k['active_streams']);
    }

    public function test_the_monthly_trend_shows_each_revenue_type_and_the_total(): void
    {
        [$company, $user] = $this->withData();

        $trend = $this->dash($company, $user)->json('monthly_trend');

        $this->assertSame(['2025-Jan', '2025-Feb', '2025-Mar'], array_column($trend, 'period'));
        $this->assertEqualsWithDelta(3300, $trend[0]['total'], 0.001);
        $this->assertEqualsWithDelta(3000, $trend[0]['interest'], 0.001);
        $this->assertEqualsWithDelta(300, $trend[0]['admin_fees'], 0.001);
        $this->assertEqualsWithDelta(-50, $trend[0]['corridor'], 0.001);
        $this->assertEqualsWithDelta(50, $trend[0]['other'], 0.001);
    }

    public function test_the_breakdown_gives_the_share_and_the_running_share_of_each_value(): void
    {
        [$company, $user] = $this->withData();

        $breakdowns = array_column($this->dash($company, $user)->json('breakdowns'), null, 'field');
        $rows       = $breakdowns['revenue_stream']['rows'];

        $this->assertSame(['Leasing', 'Ijara'], array_column($rows, 'label'));
        $this->assertEqualsWithDelta(7800, $rows[0]['value'], 0.001);
        $this->assertEqualsWithDelta(71.6, $rows[0]['pct'], 0.05);
        $this->assertEqualsWithDelta(100.0, $rows[1]['accum'], 0.05);
        $this->assertArrayNotHasKey('customer_name', $breakdowns, 'too granular for a breakdown card');
    }

    public function test_the_top_performers_name_the_biggest_value_of_each_field(): void
    {
        [$company, $user] = $this->withData();

        $top = array_column($this->dash($company, $user)->json('top_achievers'), null, 'field');

        $this->assertSame('Leasing', $top['revenue_stream']['top_label']);
        $this->assertEqualsWithDelta(7800, $top['revenue_stream']['top_value'], 0.001);
        $this->assertSame(2, (int) $top['revenue_stream']['total_items']);
        $this->assertSame('C3', $top['customer_name']['top_label'], 'C3: 4,500');
    }

    public function test_the_insights_flag_the_growth_and_the_concentration(): void
    {
        [$company, $user] = $this->withData();

        $titles = array_column($this->dash($company, $user)->json('insights'), 'title');

        $this->assertContains('Strong Revenue Growth', $titles, 'March is 45 % above February');
        $this->assertContains('High Concentration — Revenue Stream', $titles, 'Leasing is 71.6 % of the revenue');
    }

    public function test_the_dashboard_never_counts_another_companys_revenue(): void
    {
        [$company, $user] = $this->withData();
        $other = $this->makeCompany();
        $this->rowsFor($other->id, $this->makeUser('manager', $other)->id);

        $this->assertEqualsWithDelta(10900, $this->dash($company, $user)->json('kpis.total_revenues'), 0.001);
    }

    public function test_the_takeaway_ranks_the_values_and_describes_the_chosen_one(): void
    {
        [$company, $user] = $this->withData();

        $r = $this->actingAs($user)->getJson($this->url('takeaway', $company, ['field' => 'revenue_stream', 'date_from' => '2025-01-01', 'date_to' => '2025-03-31', 'selected_value' => 'Leasing']))->assertOk();

        $this->assertSame(['Leasing', 'Ijara'], array_column($r->json('ranking'), 'label'));
        $stats = array_column($r->json('stats'), 'value', 'label');
        $this->assertSame('7,800', $stats['Total Revenues']);
        $this->assertSame('71.6%', $stats['% of Total']);
        $this->assertSame('7,000', $stats['Interest Amount']);
        $this->assertSame('Leasing', $r->json('selected_value'));
    }

    public function test_the_takeaway_without_a_choice_describes_the_top_value(): void
    {
        [$company, $user] = $this->withData();

        $r = $this->actingAs($user)->getJson($this->url('takeaway', $company, ['field' => 'revenue_stream', 'date_from' => '2025-01-01', 'date_to' => '2025-03-31']))->assertOk();

        $this->assertSame('Leasing', $r->json('selected_value'));
    }

    public function test_the_takeaway_refuses_a_field_that_is_not_a_known_dimension(): void
    {
        [$company, $user] = $this->withData();

        $this->actingAs($user)->getJson($this->url('takeaway', $company, ['field' => 'x` FROM users; --', 'date_from' => '2025-01-01', 'date_to' => '2025-03-31']))->assertStatus(422);
        $this->actingAs($user)->getJson($this->url('takeaway', $company, ['field' => 'interest_revenues_amount', 'date_from' => '2025-01-01', 'date_to' => '2025-03-31']))->assertStatus(422);
    }

    public function test_the_dashboard_page_asks_for_the_field_mapping_when_there_is_no_data_and_opens_with_the_last_data_period(): void
    {
        $empty = $this->makeCompany();
        $this->actingAs($this->makeUser('manager', $empty))->get($this->url('index', $empty))->assertRedirect($this->url('field-mappings', $empty));

        [$company, $user] = $this->withData();
        $props = $this->props($this->actingAs($user)->get($this->url('index', $company))->assertOk());

        $this->assertSame('2025-03-31', $props['defaultDateTo']);
        $this->assertSame('2025-01-01', $props['defaultDateFrom']);
        $this->assertArrayHasKey('revenue_stream', $props['dimensionFields']);
        $this->assertArrayNotHasKey('interest_revenues_amount', $props['dimensionFields']);
    }

    // ── Field mapping, template ───────────────────────────────────────────────

    public function test_the_field_mapping_page_lists_the_13_fields_all_on_at_first(): void
    {
        $company = $this->makeCompany();

        $props = $this->props($this->actingAs($this->makeUser('manager', $company))->get($this->url('field-mappings', $company))->assertOk());

        $this->assertCount(13, $props['fields']);
        $this->assertSame([], array_filter(array_column($props['fields'], 'is_active'), fn ($v) => ! $v));
    }

    public function test_switching_a_field_off_is_remembered_and_leaves_the_reports_and_template_without_it(): void
    {
        [$company, $user] = $this->withData();

        $this->actingAs($user)->post($this->url('save-field-mappings', $company), ['fields' => [
            ['key' => 'customer_name', 'active' => false], ['key' => 'revenue_stream', 'active' => true],
        ]])->assertRedirect();

        $fields = array_column($this->props($this->actingAs($user)->get($this->url('field-mappings', $company)))['fields'], 'is_active', 'key');
        $this->assertFalse($fields['customer_name']);
        $this->assertTrue($fields['revenue_stream']);

        // Once any field is saved, only the active saved fields are used
        $reports = $this->props($this->actingAs($user)->get($this->url('reports', $company))->assertOk());
        $this->assertArrayNotHasKey('customer_name', $reports['dimensionFields']);
        $this->assertArrayHasKey('revenue_stream', $reports['dimensionFields']);
        $this->assertTrue($reports['hasData']);
    }

    public function test_the_template_can_be_downloaded(): void
    {
        $company = $this->makeCompany();

        $response = $this->actingAs($this->makeUser('analyst', $company))->get($this->url('template', $company));

        $response->assertOk();
        $this->assertStringContainsString('spreadsheet', (string) $response->headers->get('content-type'));
    }

    // ── Upload ────────────────────────────────────────────────────────────────

    private function excel(): UploadedFile
    {
        return UploadedFile::fake()->create('revenues.xlsx', 20, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    }

    public function test_an_upload_is_stored_and_handed_to_the_background_job(): void
    {
        Storage::fake('local');
        Queue::fake();
        $company = $this->makeCompany();
        $user    = $this->makeUser('analyst', $company);

        $this->actingAs($user)->post($this->url('upload', $company), ['file' => $this->excel(), 'period_from' => '2025-01-01', 'period_to' => '2025-03-31', 'date_format' => 'YYYY-MM-DD'])->assertRedirect();

        $upload = DB::table('revenues_uploads')->where('company_id', $company->id)->first();
        $this->assertNotNull($upload);
        $this->assertSame('processing', $upload->status);
        $this->assertSame('revenues.xlsx', $upload->original_filename);
        Queue::assertPushed(ProcessRevenuesUpload::class);
    }

    public function test_a_wrong_upload_is_refused(): void
    {
        Storage::fake('local');
        Queue::fake();
        $company = $this->makeCompany();
        $user    = $this->makeUser('analyst', $company);
        $url     = $this->url('upload', $company);
        $ok      = ['period_from' => '2025-01-01', 'period_to' => '2025-03-31', 'date_format' => 'YYYY-MM-DD'];

        $this->actingAs($user)->postJson($url, $ok)->assertStatus(422)->assertJsonValidationErrors('file');
        $this->actingAs($user)->postJson($url, $ok + ['file' => UploadedFile::fake()->create('r.pdf', 10, 'application/pdf')])->assertStatus(422)->assertJsonValidationErrors('file');
        $this->actingAs($user)->postJson($url, ['file' => $this->excel(), 'period_from' => '2025-03-31', 'period_to' => '2025-01-01', 'date_format' => 'YYYY-MM-DD'])->assertStatus(422)->assertJsonValidationErrors('period_to');
        $this->actingAs($user)->postJson($url, ['file' => $this->excel(), 'period_from' => '2025-01-01', 'period_to' => '2025-03-31', 'date_format' => 'D.M.Y'])->assertStatus(422)->assertJsonValidationErrors('date_format');

        $this->assertSame(0, DB::table('revenues_uploads')->where('company_id', $company->id)->count());
        Queue::assertNothingPushed();
    }

    public function test_deleting_an_upload_removes_its_rows_and_only_in_its_own_company(): void
    {
        [$company, $user] = $this->withData();
        $uploadId = DB::table('revenues_uploads')->where('company_id', $company->id)->value('id');

        $stranger = $this->makeUser('manager', $this->makeCompany());
        $this->actingAs($stranger)->deleteJson(route('company.revenues.destroy-upload', ['company' => $stranger->company_id, 'upload' => $uploadId]))->assertNotFound();
        $this->assertSame(4, DB::table('revenues_data')->where('company_id', $company->id)->count());

        $this->actingAs($user)->deleteJson(route('company.revenues.destroy-upload', ['company' => $company->id, 'upload' => $uploadId]))->assertOk();
        $this->assertSame(0, DB::table('revenues_data')->where('company_id', $company->id)->count());
        $this->assertSame(0, DB::table('revenues_uploads')->where('id', $uploadId)->count());
    }

    // ── Notes ─────────────────────────────────────────────────────────────────

    public function test_a_note_is_saved_for_the_period_read_edited_and_deleted_by_its_author_only(): void
    {
        [$company, $user] = $this->withData();
        $period = ['date_from' => '2025-01-01', 'date_to' => '2025-03-31'];

        $this->actingAs($user)->postJson($this->url('store-note', $company), $period + ['note' => 'Q1 looks good'])->assertOk();
        $notes = $this->actingAs($user)->getJson($this->url('get-notes', $company, $period))->assertOk()->json('notes');
        $this->assertCount(1, $notes);
        $this->assertSame('Q1 looks good', $notes[0]['note']);
        $id = $notes[0]['id'];

        $colleague = $this->makeUser('manager', $company);
        $this->actingAs($colleague)->putJson(route('company.revenues.update-note', ['company' => $company->id, 'note' => $id]), ['note' => 'hacked'])->assertOk();
        $this->assertSame('Q1 looks good', DB::table('revenues_dashboard_notes')->where('id', $id)->value('note'), 'only the author edits');
        $this->actingAs($colleague)->deleteJson(route('company.revenues.destroy-note', ['company' => $company->id, 'note' => $id]))->assertOk();
        $this->assertSame(1, DB::table('revenues_dashboard_notes')->where('id', $id)->count(), 'only the author deletes');

        $this->actingAs($user)->putJson(route('company.revenues.update-note', ['company' => $company->id, 'note' => $id]), ['note' => 'Q1 was great'])->assertOk();
        $this->assertSame('Q1 was great', DB::table('revenues_dashboard_notes')->where('id', $id)->value('note'));
        $this->actingAs($user)->deleteJson(route('company.revenues.destroy-note', ['company' => $company->id, 'note' => $id]))->assertOk();
        $this->assertSame(0, DB::table('revenues_dashboard_notes')->where('id', $id)->count());
    }

    public function test_a_note_needs_text_and_dates(): void
    {
        [$company, $user] = $this->withData();

        $this->actingAs($user)->postJson($this->url('store-note', $company), ['date_from' => '2025-01-01', 'date_to' => '2025-03-31'])->assertStatus(422)->assertJsonValidationErrors('note');
    }

    // ── Who may do what ───────────────────────────────────────────────────────

    public function test_a_viewer_may_read_and_run_reports_but_not_upload_or_change_the_mapping(): void
    {
        [$company] = $this->withData();
        $viewer = $this->makeUser('viewer', $company);

        $this->actingAs($viewer)->get($this->url('index', $company))->assertOk();
        $this->report($company, $viewer, ['report_type' => 'trend', 'metric' => 'interest_revenues_amount'])->assertOk();
        $this->actingAs($viewer)->post($this->url('save-field-mappings', $company), ['fields' => [['key' => 'customer_name', 'active' => false]]])->assertForbidden();
        $this->actingAs($viewer)->post($this->url('upload', $company), [])->assertForbidden();
    }

    public function test_another_company_cannot_see_these_pages(): void
    {
        [$company] = $this->withData();
        $stranger = $this->makeUser('manager', $this->makeCompany());

        $this->actingAs($stranger)->get($this->url('index', $company))->assertForbidden();
        $this->actingAs($stranger)->getJson($this->url('dashboard-data', $company, ['date_from' => '2025-01-01', 'date_to' => '2025-03-31']))->assertForbidden();
        $this->report($company, $stranger, ['report_type' => 'trend'])->assertForbidden();
    }
}
