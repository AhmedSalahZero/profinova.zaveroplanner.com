<?php

namespace Tests\Feature\Analysis;

use App\Http\Controllers\SalesAnalysisController;
use App\Jobs\ProcessSalesUpload;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\BuildsCompany;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  FinVero NBFS — Sales Analysis: dashboard, reports, field mapping, upload, notes
//  Location: tests/Feature/Analysis/SalesAnalysisTest.php
//
//  Data used everywhere (company A), loan amount per row:
//    10 Jan 2025  Leasing  B1  Cars   C1  1,000  12 months
//    20 Jan 2025  Leasing  B2  Cars   C2  2,000  24 months
//     5 Feb 2025  Ijara    B1  Homes  C1  3,000  36 months
//    15 Mar 2025  Leasing  B2  Homes  C3  4,000  12 months
//  Months: Jan 3,000 · Feb 3,000 · Mar 4,000 · total 10,000. Another company has its own rows that must never show.
// ══════════════════════════════════════════════════════════════════
class SalesAnalysisTest extends TestCase
{
    use BuildsCompany;

    private function withData(): array
    {
        $company = $this->makeCompany();
        $user    = $this->makeUser('manager', $company);
        $this->rowsFor($company->id, $user->id);

        return [$company, $user];
    }

    private function uploadFor(int $companyId, int $userId): int
    {
        return DB::table('sales_uploads')->insertGetId([
            'company_id' => $companyId, 'file_path' => 'x.xlsx', 'period_from' => '2025-01-01',
            'period_to' => '2025-03-31', 'date_format' => 'YYYY-MM-DD', 'status' => 'completed', 'uploaded_by' => $userId,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function addRow(int $companyId, int $uploadId, string $date, string $stream, string $branch, string $cat, string $cust, float $amount, int $months): void
    {
        DB::table('sales_data')->insert([
            'company_id' => $companyId, 'upload_id' => $uploadId, 'loan_disbursement_date' => $date, 'nbfs_revenue_stream' => $stream,
            'branch' => $branch, 'product_category' => $cat, 'customer_name' => $cust, 'loan_amount' => $amount, 'loan_duration' => $months,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function rowsFor(int $companyId, int $userId): int
    {
        $uploadId = $this->uploadFor($companyId, $userId);
        foreach ([
            ['2025-01-10', 'Leasing', 'B1', 'Cars', 'C1', 1000, 12],
            ['2025-01-20', 'Leasing', 'B2', 'Cars', 'C2', 2000, 24],
            ['2025-02-05', 'Ijara', 'B1', 'Homes', 'C1', 3000, 36],
            ['2025-03-15', 'Leasing', 'B2', 'Homes', 'C3', 4000, 12],
        ] as [$d, $stream, $branch, $cat, $cust, $amt, $months]) {
            $this->addRow($companyId, $uploadId, $d, $stream, $branch, $cat, $cust, $amt, $months);
        }

        return $uploadId;
    }

    private function url(string $name, $company, array $extra = []): string
    {
        return route("company.sales.{$name}", ['company' => $company->id] + $extra);
    }

    private function report($company, $user, array $body)
    {
        return $this->actingAs($user)->postJson($this->url('store-report', $company), array_merge(['date_from' => '2025-01-01', 'date_to' => '2025-03-31'], $body));
    }

    // ── Reports ───────────────────────────────────────────────────────────────

    public function test_single_dimension_adds_up_the_loan_amount_per_value_and_ranks_the_biggest_first(): void
    {
        [$company, $user] = $this->withData();

        $r = $this->report($company, $user, ['report_type' => 'single_dimension', 'dimension1' => 'nbfs_revenue_stream', 'metric' => 'loan_amount'])->assertOk();

        $this->assertSame(['Leasing', 'Ijara'], array_column($r->json('rows'), 'label'));
        $this->assertEqualsWithDelta(7000, $r->json('rows.0.value'), 0.001);
        $this->assertSame(3, (int) $r->json('rows.0.transactions'));
        $this->assertEqualsWithDelta(3000, $r->json('rows.1.value'), 0.001);
    }

    public function test_durations_are_averaged_not_added_up(): void
    {
        [$company, $user] = $this->withData();

        $r = $this->report($company, $user, ['report_type' => 'single_dimension', 'dimension1' => 'nbfs_revenue_stream', 'metric' => 'loan_duration'])->assertOk();

        $rows = array_column($r->json('rows'), 'value', 'label');
        $this->assertEqualsWithDelta(16, $rows['Leasing'], 0.001, '(12 + 24 + 12) / 3');
        $this->assertEqualsWithDelta(36, $rows['Ijara'], 0.001);
    }

    public function test_the_report_only_covers_the_dates_asked_for(): void
    {
        [$company, $user] = $this->withData();

        $r = $this->report($company, $user, ['report_type' => 'single_dimension', 'dimension1' => 'nbfs_revenue_stream', 'metric' => 'loan_amount', 'date_from' => '2025-02-01', 'date_to' => '2025-02-28'])->assertOk();

        $this->assertSame(['Ijara'], array_column($r->json('rows'), 'label'));
    }

    public function test_top_n_limits_the_rows(): void
    {
        [$company, $user] = $this->withData();

        $r = $this->report($company, $user, ['report_type' => 'single_dimension', 'dimension1' => 'customer_name', 'metric' => 'loan_amount', 'top_n' => 2])->assertOk();

        $this->assertCount(2, $r->json('rows'));
        $this->assertEqualsWithDelta(4000, $r->json('rows.0.value'), 0.001, 'C1 and C3 are tied at 4,000; C2 (2,000) is cut off');
        $this->assertNotContains('C2', array_column($r->json('rows'), 'label'));
    }

    public function test_the_matrix_crosses_two_dimensions(): void
    {
        [$company, $user] = $this->withData();

        $r = $this->report($company, $user, ['report_type' => 'matrix', 'dimension1' => 'nbfs_revenue_stream', 'dimension2' => 'product_category', 'metric' => 'loan_amount'])->assertOk();

        $this->assertSame(['Cars', 'Homes'], $r->json('columns'));
        $byLabel = array_column($r->json('rows'), null, 'label');
        $this->assertEqualsWithDelta(3000, $byLabel['Leasing']['Cars'], 0.001);
        $this->assertEqualsWithDelta(4000, $byLabel['Leasing']['Homes'], 0.001);
        $this->assertEqualsWithDelta(0, $byLabel['Ijara']['Cars'], 0.001, 'no such combination → 0');
        $this->assertEqualsWithDelta(3000, $byLabel['Ijara']['Homes'], 0.001);
    }

    public function test_the_ranking_places_each_branch_per_product(): void
    {
        [$company, $user] = $this->withData();

        $r = $this->report($company, $user, ['report_type' => 'ranking', 'dimension1' => 'product_category', 'metric' => 'loan_amount'])->assertOk();

        $this->assertSame(['B1', 'B2'], $r->json('branches'));
        $this->assertSame(2, (int) $r->json('num_ranks'));
        $rows = array_column($r->json('rows'), null, 'branch');
        // B2 sells more than B1 in both Cars (2,000 v 1,000) and Homes (4,000 v 3,000) → B2 is first twice, B1 second twice
        $this->assertSame(2, (int) $rows['B2']['ranks'][1]['count']);
        $this->assertEqualsWithDelta(6000, $rows['B2']['ranks'][1]['total'], 0.001);
        $this->assertSame(2, (int) $rows['B1']['ranks'][2]['count']);
        $this->assertSame(0, (int) $rows['B1']['ranks'][1]['count']);
    }

    public function test_the_trend_groups_by_month_quarter_or_year(): void
    {
        [$company, $user] = $this->withData();
        $base = ['report_type' => 'trend', 'metric' => 'loan_amount'];

        $monthly = $this->report($company, $user, $base + ['period' => 'monthly'])->assertOk()->json('rows');
        $this->assertSame(['2025-Jan', '2025-Feb', '2025-Mar'], array_column($monthly, 'period'));
        $this->assertEqualsWithDelta(3000, $monthly[0]['value'], 0.001);
        $this->assertEqualsWithDelta(3000, $monthly[1]['value'], 0.001);
        $this->assertEqualsWithDelta(4000, $monthly[2]['value'], 0.001);

        $quarterly = $this->report($company, $user, $base + ['period' => 'quarterly'])->json('rows');
        $this->assertSame('2025-Q1', $quarterly[0]['period']);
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
            'report_type' => 'period_comparison', 'dimension1' => 'nbfs_revenue_stream', 'metric' => 'loan_amount',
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

        $r = $this->report($company, $user, ['report_type' => 'two_factors_trend', 'dimension1' => 'nbfs_revenue_stream', 'dimension2' => 'product_category', 'metric' => 'loan_amount', 'period' => 'monthly'])->assertOk();

        $this->assertSame(['2025-Jan', '2025-Feb', '2025-Mar'], $r->json('periods'));
        $leasing = array_column($r->json('rows'), null, 'label')['Leasing'];
        $this->assertEqualsWithDelta(3000, $leasing['cells']['2025-Jan']['value'], 0.001);
        $this->assertEqualsWithDelta(4000, $leasing['cells']['2025-Mar']['value'], 0.001);
        $this->assertEqualsWithDelta(7000, $leasing['total'], 0.001);
        $this->assertEqualsWithDelta(0, $leasing['cells']['2025-Mar']['gr'], 0.001, 'February is 0, so there is no growth percentage');
    }

    public function test_the_customer_nature_report_sorts_customers_by_how_long_they_have_been_buying(): void
    {
        [$company, $user] = $this->withData();
        $uploadId = DB::table('sales_uploads')->where('company_id', $company->id)->value('id');
        $this->addRow($company->id, $uploadId, '2024-06-01', 'Leasing', 'B1', 'Cars', 'C1', 500, 12);   // C1 bought last year too → repeating
        $this->addRow($company->id, $uploadId, '2024-07-01', 'Leasing', 'B1', 'Cars', 'C4', 800, 12);   // C4 bought last year only → stopped

        $r = $this->report($company, $user, ['report_type' => 'customer_nature', 'metric' => 'loan_amount'])->assertOk();

        $cats = $r->json('categories');
        $this->assertSame(2025, (int) $r->json('year'));
        $this->assertEqualsWithDelta(10000, $r->json('grand_total'), 0.001);
        $this->assertSame(2, (int) $cats['new']['count'], 'C2 and C3');
        $this->assertSame(1, (int) $cats['repeating']['count']);
        $this->assertSame('C1', $cats['repeating']['customers'][0]['name']);
        $this->assertEqualsWithDelta(4000, $cats['repeating']['total_sales'], 0.001);
        $this->assertSame(1, (int) $cats['stop']['count']);
        $this->assertSame('C4', $cats['stop']['customers'][0]['name']);
        $this->assertEqualsWithDelta(0, $cats['stop']['total_sales'], 0.001, 'C4 bought nothing in the period asked for');
    }

    public function test_an_unknown_report_type_is_answered_with_an_error_message(): void
    {
        [$company, $user] = $this->withData();

        $this->report($company, $user, ['report_type' => 'nonsense'])->assertOk()->assertJson(['error' => 'Unknown report type']);
    }

    public function test_a_report_field_that_is_not_a_known_column_is_refused(): void
    {
        [$company, $user] = $this->withData();

        $this->report($company, $user, ['report_type' => 'single_dimension', 'dimension1' => 'branch`; DROP TABLE users; --'])->assertStatus(422)->assertJsonValidationErrors('dimension1');
        $this->report($company, $user, ['report_type' => 'matrix', 'dimension1' => 'branch', 'dimension2' => 'password'])->assertStatus(422)->assertJsonValidationErrors('dimension2');
        $this->report($company, $user, ['report_type' => 'single_dimension', 'dimension1' => 'branch', 'metric' => 'password'])->assertStatus(422)->assertJsonValidationErrors('metric');
        $this->report($company, $user, ['report_type' => 'single_dimension', 'dimension1' => 'branch', 'metric' => 'customer_name'])->assertStatus(422)->assertJsonValidationErrors('metric');
        $this->assertSame(1, DB::table('users')->where('id', $user->id)->count());
    }

    public function test_the_report_needs_dates_and_a_valid_period(): void
    {
        [$company, $user] = $this->withData();

        $this->actingAs($user)->postJson($this->url('store-report', $company), ['report_type' => 'trend'])->assertStatus(422)->assertJsonValidationErrors(['date_from', 'date_to']);
        $this->report($company, $user, ['report_type' => 'trend', 'period' => 'weekly'])->assertStatus(422)->assertJsonValidationErrors('period');
    }

    public function test_a_report_never_shows_the_rows_of_another_company(): void
    {
        [$company, $user] = $this->withData();
        $other = $this->makeCompany();
        $this->rowsFor($other->id, $this->makeUser('manager', $other)->id);

        $r = $this->report($company, $user, ['report_type' => 'single_dimension', 'dimension1' => 'nbfs_revenue_stream', 'metric' => 'loan_amount'])->assertOk();

        $this->assertEqualsWithDelta(7000, $r->json('rows.0.value'), 0.001, 'only this company: not 14,000');
    }

    public function test_a_report_can_be_downloaded_as_excel(): void
    {
        [$company, $user] = $this->withData();

        $response = $this->actingAs($user)->get($this->url('export-report', $company, [
            'report_type' => 'single_dimension', 'dimension1' => 'nbfs_revenue_stream', 'metric' => 'loan_amount', 'date_from' => '2025-01-01', 'date_to' => '2025-03-31',
        ]));

        $response->assertOk();
        $this->assertStringContainsString('spreadsheet', (string) $response->headers->get('content-type'));
    }

    public function test_the_excel_download_refuses_an_unknown_field_too(): void
    {
        [$company, $user] = $this->withData();

        $this->actingAs($user)->getJson($this->url('export-report', $company, [
            'report_type' => 'single_dimension', 'dimension1' => 'x`; --', 'metric' => 'loan_amount', 'date_from' => '2025-01-01', 'date_to' => '2025-03-31',
        ]))->assertStatus(422);
    }

    // ── Dashboard ─────────────────────────────────────────────────────────────

    private function dash($company, $user)
    {
        return $this->actingAs($user)->getJson($this->url('data', $company, ['date_from' => '2025-01-01', 'date_to' => '2025-03-31']))->assertOk();
    }

    public function test_the_dashboard_totals_cover_the_chosen_period(): void
    {
        [$company, $user] = $this->withData();

        $k = $this->dash($company, $user)->json('kpis');

        $this->assertSame(4, (int) $k['total_loans']);
        $this->assertEqualsWithDelta(2500, $k['avg_loan_size'], 0.001);
        $this->assertSame(3, (int) $k['active_customers']);
        $this->assertSame(3, (int) $k['total_customers']);
    }

    public function test_the_dashboard_month_cards_follow_the_calendar_month_of_the_end_date(): void
    {
        [$company, $user] = $this->withData();

        $k = $this->dash($company, $user)->json('kpis');

        $this->assertSame('Mar 2025', $k['current_month_label']);
        $this->assertEqualsWithDelta(4000, $k['current_month'], 0.001);
        $this->assertEqualsWithDelta(33.3, $k['current_month_gr'], 0.05, '(4,000 − 3,000) / 3,000');
        $this->assertEqualsWithDelta(10000, $k['last_3_months'], 0.001);
        $this->assertEqualsWithDelta(10000, $k['ytd'], 0.001);
    }

    public function test_there_is_no_growth_when_the_earlier_period_has_nothing(): void
    {
        [$company, $user] = $this->withData();
        DB::table('sales_data')->where('company_id', $company->id)->where('loan_disbursement_date', '<', '2025-03-01')->delete();

        $k = $this->dash($company, $user)->json('kpis');

        $this->assertGreaterThan(0, $k['current_month']);
        $this->assertNull($k['current_month_gr'], 'nothing in February to compare with');
        $this->assertNull($k['last_3_months_gr']);
    }

    public function test_the_average_per_month_divides_by_whole_calendar_months(): void
    {
        [$company, $user] = $this->withData();

        $k = $this->dash($company, $user)->json('kpis');

        $this->assertEqualsWithDelta(10000 / 3, $k['avg_monthly'], 0.01, 'January to March = 3 months');
    }

    public function test_the_dashboard_finds_the_best_month(): void
    {
        [$company, $user] = $this->withData();

        $k = $this->dash($company, $user)->json('kpis');

        $this->assertSame('2025-Mar', $k['best_month_label']);
        $this->assertEqualsWithDelta(4000, $k['best_month_value'], 0.001);
        $this->assertEqualsWithDelta(3000, $k['worst_month_value'], 0.001);
    }

    public function test_the_monthly_trend_lists_the_months_in_order(): void
    {
        [$company, $user] = $this->withData();

        $trend = $this->dash($company, $user)->json('monthly_trend');

        $this->assertSame(['2025-Jan', '2025-Feb', '2025-Mar'], array_column($trend, 'period'));
        $this->assertEqualsWithDelta(3000, $trend[0]['value'], 0.001);
        $this->assertEqualsWithDelta(4000, $trend[2]['value'], 0.001);
    }

    public function test_the_breakdown_gives_the_share_and_the_running_share_of_each_value(): void
    {
        [$company, $user] = $this->withData();

        $breakdowns = array_column($this->dash($company, $user)->json('breakdowns'), null, 'field');
        $rows       = $breakdowns['nbfs_revenue_stream']['rows'];

        $this->assertSame(['Leasing', 'Ijara'], array_column($rows, 'label'));
        $this->assertEqualsWithDelta(7000, $rows[0]['value'], 0.001);
        $this->assertEqualsWithDelta(70.0, $rows[0]['pct'], 0.05);
        $this->assertEqualsWithDelta(100.0, $rows[1]['accum'], 0.05);
    }

    public function test_the_top_performers_name_the_biggest_value_of_each_field(): void
    {
        [$company, $user] = $this->withData();

        $top = array_column($this->dash($company, $user)->json('top_achievers'), null, 'field');

        $this->assertSame('Leasing', $top['nbfs_revenue_stream']['top_label']);
        $this->assertEqualsWithDelta(7000, $top['nbfs_revenue_stream']['top_value'], 0.001);
        $this->assertSame(2, (int) $top['nbfs_revenue_stream']['total_items']);
        $this->assertSame('B2', $top['branch']['top_label'], 'B2: 6,000 v B1: 4,000');
    }

    public function test_the_dashboard_customer_nature_counts_the_customers_by_kind(): void
    {
        [$company, $user] = $this->withData();

        $nature = $this->dash($company, $user)->json('customer_nature');

        $this->assertSame(2025, (int) $nature['year']);
        $this->assertEqualsWithDelta(10000, $nature['grand_total'], 0.001);
        $this->assertSame(3, (int) $nature['categories']['new']['count'], 'nobody bought before 2025');
        $this->assertSame(0, (int) $nature['categories']['stop']['count']);
    }

    public function test_the_insights_flag_the_growth_and_the_concentration(): void
    {
        [$company, $user] = $this->withData();

        $titles = array_column($this->dash($company, $user)->json('insights'), 'title');

        $this->assertContains('Strong Disbursement Growth', $titles, 'March is 33 % above February');
        $this->assertContains('High Concentration Risk — NBFS Revenue Stream', $titles, 'Leasing is 70 % of the loans');
        $this->assertContains('Strong New Customer Acquisition', $titles, 'every customer is new this year');
    }

    public function test_the_dashboard_never_counts_another_companys_sales(): void
    {
        [$company, $user] = $this->withData();
        $other = $this->makeCompany();
        $this->rowsFor($other->id, $this->makeUser('manager', $other)->id);

        $k = $this->dash($company, $user)->json('kpis');

        $this->assertSame(4, (int) $k['total_loans']);
        $this->assertSame(3, (int) $k['total_customers']);
    }

    public function test_the_takeaway_ranks_the_values_and_describes_the_chosen_one(): void
    {
        [$company, $user] = $this->withData();

        $r = $this->actingAs($user)->getJson($this->url('takeaway', $company, ['field' => 'nbfs_revenue_stream', 'date_from' => '2025-01-01', 'date_to' => '2025-03-31', 'selected_value' => 'Leasing']))->assertOk();

        $this->assertSame(['Leasing', 'Ijara'], array_column($r->json('ranking'), 'label'));
        $stats = array_column($r->json('stats'), 'value', 'label');
        $this->assertSame('7,000', $stats['Total Loan Amount']);
        $this->assertSame('70%', $stats['% of Total Portfolio']);
        $this->assertEquals(3, $stats['Loan Count']);
        $this->assertEquals(3, $stats['Unique Customers']);
        $this->assertSame('Leasing', $r->json('selected_value'));
    }

    public function test_the_takeaway_without_a_choice_describes_the_top_value(): void
    {
        [$company, $user] = $this->withData();

        $r = $this->actingAs($user)->getJson($this->url('takeaway', $company, ['field' => 'nbfs_revenue_stream', 'date_from' => '2025-01-01', 'date_to' => '2025-03-31']))->assertOk();

        $this->assertSame('Leasing', $r->json('selected_value'));
    }

    public function test_the_takeaway_refuses_a_field_that_is_not_a_known_column(): void
    {
        [$company, $user] = $this->withData();

        $this->actingAs($user)->getJson($this->url('takeaway', $company, ['field' => 'x` FROM users; --', 'date_from' => '2025-01-01', 'date_to' => '2025-03-31']))->assertStatus(422);
    }

    public function test_the_dashboard_page_asks_for_the_field_mapping_when_there_is_no_data_and_opens_with_the_last_data_year(): void
    {
        $empty = $this->makeCompany();
        $this->actingAs($this->makeUser('manager', $empty))->get($this->url('index', $empty))->assertRedirect($this->url('field-mappings', $empty));

        [$company, $user] = $this->withData();
        $props = $this->props($this->actingAs($user)->get($this->url('index', $company))->assertOk());

        $this->assertSame('2025-01-01', $props['defaultDateFrom']);
        $this->assertSame('2025-03-15', $props['defaultDateTo'], 'the last day that has data');
        $this->assertArrayHasKey('branch', $props['dimensionFields']);
        $this->assertArrayNotHasKey('loan_amount', $props['dimensionFields']);
    }

    // ── Field mapping, template ───────────────────────────────────────────────

    public function test_the_field_mapping_page_lists_all_the_fields_all_on_at_first(): void
    {
        $company = $this->makeCompany();

        $props = $this->props($this->actingAs($this->makeUser('manager', $company))->get($this->url('field-mappings', $company))->assertOk());

        $this->assertCount(count(SalesAnalysisController::FIELDS), $props['fields']);
        $this->assertSame([], array_filter(array_column($props['fields'], 'is_active'), fn ($v) => ! $v));
    }

    public function test_switching_a_field_off_is_remembered_and_leaves_the_reports_without_it(): void
    {
        [$company, $user] = $this->withData();

        $this->actingAs($user)->post($this->url('save-field-mappings', $company), ['fields' => [
            ['key' => 'customer_name', 'active' => false], ['key' => 'branch', 'active' => true], ['key' => 'loan_amount', 'active' => true],
        ]])->assertRedirect();

        $fields = array_column($this->props($this->actingAs($user)->get($this->url('field-mappings', $company)))['fields'], 'is_active', 'key');
        $this->assertFalse($fields['customer_name']);
        $this->assertTrue($fields['branch']);

        $reports = $this->props($this->actingAs($user)->get($this->url('reports', $company))->assertOk());
        $this->assertArrayNotHasKey('customer_name', $reports['dimensionFields']);
        $this->assertArrayHasKey('branch', $reports['dimensionFields']);
        $this->assertArrayHasKey('loan_amount', $reports['metricFields']);
        $this->assertTrue($reports['hasData']);
        $this->assertCount(7, $reports['reportTypes']);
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
        return UploadedFile::fake()->create('sales.xlsx', 20, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    }

    public function test_an_upload_is_stored_and_handed_to_the_background_job(): void
    {
        Storage::fake('local');
        Queue::fake();
        $company = $this->makeCompany();
        $user    = $this->makeUser('analyst', $company);

        $this->actingAs($user)->post($this->url('upload', $company), ['file' => $this->excel(), 'period_from' => '2025-01-01', 'period_to' => '2025-03-31', 'date_format' => 'YYYY-MM-DD'])->assertRedirect();

        $upload = DB::table('sales_uploads')->where('company_id', $company->id)->first();
        $this->assertNotNull($upload);
        $this->assertSame('processing', $upload->status);
        $this->assertSame($user->id, (int) $upload->uploaded_by);
        Queue::assertPushed(ProcessSalesUpload::class);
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
        $this->actingAs($user)->postJson($url, $ok + ['file' => UploadedFile::fake()->create('s.pdf', 10, 'application/pdf')])->assertStatus(422)->assertJsonValidationErrors('file');
        $this->actingAs($user)->postJson($url, ['file' => $this->excel(), 'period_from' => '2025-03-31', 'period_to' => '2025-01-01', 'date_format' => 'YYYY-MM-DD'])->assertStatus(422)->assertJsonValidationErrors('period_to');
        $this->actingAs($user)->postJson($url, ['file' => $this->excel(), 'period_from' => '2025-01-01', 'period_to' => '2025-03-31', 'date_format' => 'D.M.Y'])->assertStatus(422)->assertJsonValidationErrors('date_format');

        $this->assertSame(0, DB::table('sales_uploads')->where('company_id', $company->id)->count());
        Queue::assertNothingPushed();
    }

    public function test_deleting_an_upload_removes_its_rows_and_only_in_its_own_company(): void
    {
        [$company, $user] = $this->withData();
        $uploadId = DB::table('sales_uploads')->where('company_id', $company->id)->value('id');

        $stranger = $this->makeUser('manager', $this->makeCompany());
        $this->actingAs($stranger)->deleteJson(route('company.sales.destroy-upload', ['company' => $stranger->company_id, 'upload' => $uploadId]))->assertNotFound();
        $this->assertSame(4, DB::table('sales_data')->where('company_id', $company->id)->count());

        $this->actingAs($user)->deleteJson(route('company.sales.destroy-upload', ['company' => $company->id, 'upload' => $uploadId]))->assertOk();
        $this->assertSame(0, DB::table('sales_data')->where('company_id', $company->id)->count());
        $this->assertSame(0, DB::table('sales_uploads')->where('id', $uploadId)->count());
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
        $this->actingAs($colleague)->putJson(route('company.sales.update-note', ['company' => $company->id, 'noteId' => $id]), ['note' => 'hacked'])->assertOk();
        $this->assertSame('Q1 looks good', DB::table('sales_dashboard_notes')->where('id', $id)->value('note'), 'only the author edits');
        $this->actingAs($colleague)->deleteJson(route('company.sales.destroy-note', ['company' => $company->id, 'noteId' => $id]))->assertOk();
        $this->assertSame(1, DB::table('sales_dashboard_notes')->where('id', $id)->count(), 'only the author deletes');

        $this->actingAs($user)->putJson(route('company.sales.update-note', ['company' => $company->id, 'noteId' => $id]), ['note' => 'Q1 was great'])->assertOk();
        $this->assertSame('Q1 was great', DB::table('sales_dashboard_notes')->where('id', $id)->value('note'));
        $this->actingAs($user)->deleteJson(route('company.sales.destroy-note', ['company' => $company->id, 'noteId' => $id]))->assertOk();
        $this->assertSame(0, DB::table('sales_dashboard_notes')->where('id', $id)->count());
    }

    public function test_saving_a_second_note_for_the_same_period_replaces_the_first(): void
    {
        [$company, $user] = $this->withData();
        $period = ['date_from' => '2025-01-01', 'date_to' => '2025-03-31'];

        $this->actingAs($user)->postJson($this->url('store-note', $company), $period + ['note' => 'first'])->assertOk();
        $this->actingAs($user)->postJson($this->url('store-note', $company), $period + ['note' => 'second'])->assertOk();

        $notes = $this->actingAs($user)->getJson($this->url('get-notes', $company, $period))->json('notes');
        $this->assertCount(1, $notes);
        $this->assertSame('second', $notes[0]['note']);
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
        $this->report($company, $viewer, ['report_type' => 'trend', 'metric' => 'loan_amount'])->assertOk();
        $this->actingAs($viewer)->post($this->url('save-field-mappings', $company), ['fields' => [['key' => 'customer_name', 'active' => false]]])->assertForbidden();
        $this->actingAs($viewer)->post($this->url('upload', $company), [])->assertForbidden();
    }

    public function test_another_company_cannot_see_these_pages(): void
    {
        [$company] = $this->withData();
        $stranger = $this->makeUser('manager', $this->makeCompany());

        $this->actingAs($stranger)->get($this->url('index', $company))->assertForbidden();
        $this->actingAs($stranger)->getJson($this->url('data', $company, ['date_from' => '2025-01-01', 'date_to' => '2025-03-31']))->assertForbidden();
        $this->report($company, $stranger, ['report_type' => 'trend'])->assertForbidden();
    }
}
