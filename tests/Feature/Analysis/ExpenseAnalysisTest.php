<?php

namespace Tests\Feature\Analysis;

use App\Jobs\ProcessExpenseUpload;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\BuildsCompany;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  FinVero NBFS — Expense Analysis: dashboard, insights, reports, breakeven, upload, notes
//  Location: tests/Feature/Analysis/ExpenseAnalysisTest.php
//
//  Expenses (company A):                                   Revenue (company A):
//    10 Jan  Admin      Office  Rent      1,000               Jan 4,000
//    20 Jan  Admin      Office  Supplies    200               Feb 5,000
//     5 Feb  Admin      Office  Rent      1,000               Mar 6,000   → 15,000
//    15 Feb  Marketing  Ads     Ads         500
//    10 Mar  Admin      Office  Rent      1,000
//    12 Mar  Marketing  Ads     Ads       1,500
//  Months: Jan 1,200 · Feb 1,500 · Mar 2,500 → 5,200. Admin 3,200 (61.5 %) · Marketing 2,000 (38.5 %).
// ══════════════════════════════════════════════════════════════════
class ExpenseAnalysisTest extends TestCase
{
    use BuildsCompany;

    private function withData(): array
    {
        $company = $this->makeCompany();
        $user    = $this->makeUser('manager', $company);
        $this->dataFor($company->id, $user->id);

        return [$company, $user];
    }

    private function addExpense(int $companyId, int $uploadId, string $date, string $cat, string $sub, string $item, float $amount): void
    {
        DB::table('expense_data')->insert([
            'company_id' => $companyId, 'upload_id' => $uploadId, 'date' => $date, 'expense_category' => $cat,
            'expense_sub_category' => $sub, 'expense_name' => $item, 'expense_amount' => $amount, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function dataFor(int $companyId, int $userId): int
    {
        $uploadId = DB::table('expense_uploads')->insertGetId([
            'company_id' => $companyId, 'uploaded_by' => $userId, 'file_path' => 'x.xlsx', 'period_from' => '2025-01-01', 'period_to' => '2025-03-31',
            'date_format' => 'YYYY-MM-DD', 'row_count' => 6, 'status' => 'completed', 'created_at' => now(), 'updated_at' => now(),
        ]);
        foreach ([
            ['2025-01-10', 'Admin', 'Office', 'Rent', 1000], ['2025-01-20', 'Admin', 'Office', 'Supplies', 200],
            ['2025-02-05', 'Admin', 'Office', 'Rent', 1000], ['2025-02-15', 'Marketing', 'Ads', 'Ads', 500],
            ['2025-03-10', 'Admin', 'Office', 'Rent', 1000], ['2025-03-12', 'Marketing', 'Ads', 'Ads', 1500],
        ] as [$d, $c, $s, $i, $a]) {
            $this->addExpense($companyId, $uploadId, $d, $c, $s, $i, $a);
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

        return $uploadId;
    }

    private function url(string $name, $company, array $extra = []): string
    {
        return route("company.expenses.{$name}", ['company' => $company->id] + $extra);
    }

    private function report($company, $user, array $body)
    {
        return $this->actingAs($user)->postJson($this->url('reports.run', $company), array_merge(['date_from' => '2025-01-01', 'date_to' => '2025-03-31'], $body));
    }

    // ── Dashboard ─────────────────────────────────────────────────────────────

    private function dash($company, $user)
    {
        return $this->actingAs($user)->getJson($this->url('dashboard-data', $company, ['date_from' => '2025-01-01', 'date_to' => '2025-03-31']))->assertOk();
    }

    public function test_the_dashboard_totals_compare_the_expenses_with_the_revenue(): void
    {
        [$company, $user] = $this->withData();

        $k = $this->dash($company, $user)->json('kpis');

        $this->assertEqualsWithDelta(5200, $k['total_expense'], 0.001);
        $this->assertEqualsWithDelta(15000, $k['total_revenue'], 0.001);
        $this->assertEqualsWithDelta(34.7, $k['expense_to_rev'], 0.05, '5,200 / 15,000');
        $this->assertSame(2, (int) $k['category_count']);
        $this->assertSame(3, (int) $k['item_count']);
        $this->assertEqualsWithDelta(5200 / 3, $k['avg_monthly'], 0.01);
    }

    public function test_the_dashboard_without_any_revenue_shows_a_zero_ratio_not_an_error(): void
    {
        $company = $this->makeCompany();
        $user    = $this->makeUser('manager', $company);
        $upload  = DB::table('expense_uploads')->insertGetId([
            'company_id' => $company->id, 'uploaded_by' => $user->id, 'file_path' => 'x.xlsx', 'period_from' => '2025-01-01', 'period_to' => '2025-03-31',
            'date_format' => 'YYYY-MM-DD', 'row_count' => 1, 'status' => 'completed', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->addExpense($company->id, $upload, '2025-01-10', 'Admin', 'Office', 'Rent', 1000);

        $k = $this->dash($company, $user)->json('kpis');

        $this->assertEqualsWithDelta(1000, $k['total_expense'], 0.001);
        $this->assertEqualsWithDelta(0, $k['expense_to_rev'], 0.001);
    }

    public function test_the_category_breakdown_gives_the_share_of_each_category(): void
    {
        [$company, $user] = $this->withData();

        $rows = $this->dash($company, $user)->json('category_breakdown');

        $this->assertSame(['Admin', 'Marketing'], array_column($rows, 'category'));
        $this->assertEqualsWithDelta(3200, $rows[0]['total'], 0.001);
        $this->assertEqualsWithDelta(61.5, $rows[0]['pct'], 0.05);
        $this->assertEqualsWithDelta(38.5, $rows[1]['pct'], 0.05);
    }

    public function test_the_monthly_trend_shows_growth_and_the_share_of_the_revenue(): void
    {
        [$company, $user] = $this->withData();

        $trend = $this->dash($company, $user)->json('monthly_trend');

        $this->assertSame(['2025-01', '2025-02', '2025-03'], array_column($trend, 'period'));
        $this->assertNull($trend[0]['growth_rate'], 'no month before January');
        $this->assertEqualsWithDelta(25.0, $trend[1]['growth_rate'], 0.05, '(1,500 − 1,200) / 1,200');
        $this->assertEqualsWithDelta(66.7, $trend[2]['growth_rate'], 0.05);
        $this->assertEqualsWithDelta(30.0, $trend[0]['revenue_pct'], 0.05, '1,200 / 4,000');
        $this->assertEqualsWithDelta(41.7, $trend[2]['revenue_pct'], 0.05, '2,500 / 6,000');
    }

    public function test_the_top_items_and_the_statistics_per_category(): void
    {
        [$company, $user] = $this->withData();
        $json = $this->dash($company, $user);

        $top = $json->json('top_items');
        $this->assertSame('Rent', $top[0]['item']);
        $this->assertEqualsWithDelta(3000, $top[0]['total'], 0.001);
        $this->assertEqualsWithDelta(57.7, $top[0]['pct'], 0.05);

        $stats = array_column($json->json('stats_per_category'), null, 'category');
        $this->assertEqualsWithDelta(200, $stats['Admin']['min'], 0.001);
        $this->assertEqualsWithDelta(800, $stats['Admin']['avg'], 0.001, '3,200 over 4 entries');
        $this->assertEqualsWithDelta(1000, $stats['Admin']['max'], 0.001);
        $this->assertEqualsWithDelta(3200, $stats['Admin']['total'], 0.001);
    }

    public function test_the_dashboard_never_counts_another_companys_expenses(): void
    {
        [$company, $user] = $this->withData();
        $other = $this->makeCompany();
        $this->dataFor($other->id, $this->makeUser('manager', $other)->id);

        $k = $this->dash($company, $user)->json('kpis');

        $this->assertEqualsWithDelta(5200, $k['total_expense'], 0.001);
        $this->assertEqualsWithDelta(15000, $k['total_revenue'], 0.001);
    }

    public function test_the_dashboard_page_goes_to_the_upload_page_when_there_is_no_data_and_opens_on_the_last_year(): void
    {
        $empty = $this->makeCompany();
        $this->actingAs($this->makeUser('manager', $empty))->get($this->url('dashboard', $empty))->assertRedirect($this->url('index', $empty));

        [$company, $user] = $this->withData();
        $props = $this->props($this->actingAs($user)->get($this->url('dashboard', $company))->assertOk());

        $this->assertSame('2025-01-01', $props['defaultFrom']);
        $this->assertSame('2025-03-12', $props['defaultTo']);
        $this->assertSame('2025-01-10', $props['minDate']);
    }

    // ── Insights ──────────────────────────────────────────────────────────────

    public function test_the_insights_flag_the_spike_the_ratio_the_concentration_and_the_fastest_growing_category(): void
    {
        [$company, $user] = $this->withData();

        $titles = array_column(
            $this->actingAs($user)->getJson($this->url('insights', $company, ['date_from' => '2025-01-01', 'date_to' => '2025-03-31']))->assertOk()->json('insights'),
            'title'
        );

        $this->assertContains('Sharp Expense Spike', $titles, 'March is 67 % above February');
        $this->assertContains('High Expense Volatility', $titles, 'lowest month is 52 % under the highest');
        $this->assertContains('Healthy Expense Ratio', $titles, '35 % of the revenue');
        $this->assertContains('Expense Concentration Risk', $titles, 'Admin is 61.5 %');
        $this->assertContains('Fastest Growing Expense', $titles, 'Marketing went 500 → 1,500');
        $this->assertContains('Above-Average Recent Spending', $titles);
        $this->assertNotContains('Operating Losses Detected', $titles, 'no month spends more than it earns');
    }

    public function test_the_insights_flag_a_month_that_spends_more_than_it_earns(): void
    {
        [$company, $user] = $this->withData();
        $upload = DB::table('expense_uploads')->where('company_id', $company->id)->value('id');
        $this->addExpense($company->id, $upload, '2025-01-25', 'Admin', 'Office', 'Rent', 4000);   // January: 5,200 against revenue 4,000

        $insights = $this->actingAs($user)->getJson($this->url('insights', $company, ['date_from' => '2025-01-01', 'date_to' => '2025-03-31']))->json('insights');

        $loss = array_column($insights, null, 'title')['Operating Losses Detected'] ?? null;
        $this->assertNotNull($loss);
        $this->assertStringContainsString('2025-Jan', $loss['body']);
    }

    public function test_the_insights_count_revenue_rows_that_have_an_empty_amount_column(): void
    {
        $company = $this->makeCompany();
        $user    = $this->makeUser('manager', $company);
        $upload  = DB::table('expense_uploads')->insertGetId([
            'company_id' => $company->id, 'uploaded_by' => $user->id, 'file_path' => 'x.xlsx', 'period_from' => '2025-01-01', 'period_to' => '2025-03-31',
            'date_format' => 'YYYY-MM-DD', 'row_count' => 1, 'status' => 'completed', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->addExpense($company->id, $upload, '2025-01-10', 'Admin', 'Office', 'Rent', 6200);
        $revUpload = DB::table('revenues_uploads')->insertGetId([
            'company_id' => $company->id, 'file_path' => 'r.xlsx', 'original_filename' => 'r.xlsx', 'period_from' => '2025-01-01', 'period_to' => '2025-03-31',
            'date_format' => 'YYYY-MM-DD', 'status' => 'done', 'uploaded_by' => $user->id, 'created_at' => now(), 'updated_at' => now(),
        ]);
        // the only revenue row has an interest amount and the other three columns empty — it must still count as 8,000 of revenue
        DB::table('revenues_data')->insert([
            'company_id' => $company->id, 'upload_id' => $revUpload, 'date' => '2025-01-15', 'interest_revenues_amount' => 8000,
            'admin_fees_revenues_amount' => null, 'corridor_change_amount' => null, 'other_revenues_amount' => null, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $titles = array_column($this->actingAs($user)->getJson($this->url('insights', $company, ['date_from' => '2025-01-01', 'date_to' => '2025-03-31']))->json('insights'), 'title');

        $this->assertContains('High Expense-to-Revenue Ratio', $titles, '6,200 / 8,000 = 77.5 %');
    }

    // ── Reports ───────────────────────────────────────────────────────────────

    public function test_the_category_report_gives_the_share_of_expenses_and_of_revenue(): void
    {
        [$company, $user] = $this->withData();

        $r = $this->report($company, $user, ['report_type' => 'category_breakdown'])->assertOk();

        $this->assertEqualsWithDelta(5200, $r->json('total_expense'), 0.001);
        $this->assertEqualsWithDelta(15000, $r->json('total_revenue'), 0.001);
        $this->assertSame('Admin', $r->json('result.0.category'));
        $this->assertEqualsWithDelta(61.54, $r->json('result.0.pct_of_expense'), 0.01);
        $this->assertEqualsWithDelta(21.33, $r->json('result.0.pct_of_revenue'), 0.01);
    }

    public function test_the_subcategory_report_lists_each_subcategory_under_its_category(): void
    {
        [$company, $user] = $this->withData();

        $r = $this->report($company, $user, ['report_type' => 'subcategory_breakdown'])->assertOk();

        $this->assertSame([['Admin', 'Office'], ['Marketing', 'Ads']], array_map(fn ($x) => [$x['category'], $x['sub_category']], $r->json('result')));
        $this->assertEqualsWithDelta(3200, $r->json('result.0.total'), 0.001);
    }

    public function test_the_item_report_can_be_limited_to_one_category(): void
    {
        [$company, $user] = $this->withData();

        $all = $this->report($company, $user, ['report_type' => 'item_breakdown'])->assertOk()->json('result');
        $this->assertCount(3, $all);

        $admin = $this->report($company, $user, ['report_type' => 'item_breakdown', 'category' => 'Admin'])->assertOk()->json('result');
        $this->assertSame(['Rent', 'Supplies'], array_column($admin, 'item'));
        $this->assertEqualsWithDelta(3000, $admin[0]['total'], 0.001);
    }

    public function test_the_trend_report_lists_the_periods_with_the_categories_and_their_items(): void
    {
        [$company, $user] = $this->withData();

        $r = $this->report($company, $user, ['report_type' => 'trend', 'period' => 'monthly'])->assertOk();

        $this->assertSame(['2025-Jan', '2025-Feb', '2025-Mar'], $r->json('result.months'));
        $admin = array_column($r->json('result.rows'), null, 'category')['Admin'];
        $this->assertEqualsWithDelta(3200, $admin['total'], 0.001);
        $this->assertEqualsWithDelta(1200, $admin['months']['2025-Jan'], 0.001);
        $this->assertEqualsWithDelta(1000, $admin['months']['2025-Feb'], 0.001);
        $this->assertSame(['Rent', 'Supplies'], array_column($admin['items'], 'item'));

        $quarterly = $this->report($company, $user, ['report_type' => 'trend', 'period' => 'quarterly'])->json('result.months');
        $this->assertSame(['2025-Q1'], $quarterly);
    }

    public function test_the_min_avg_max_report_gives_the_spread_of_each_item_over_the_months(): void
    {
        [$company, $user] = $this->withData();

        $r = $this->report($company, $user, ['report_type' => 'min_avg_max'])->assertOk();

        $items = array_column($r->json('result'), null, 'item');
        $this->assertSame(3, (int) $items['Rent']['months_count']);
        $this->assertEqualsWithDelta(1000, $items['Rent']['min'], 0.001);
        $this->assertEqualsWithDelta(1000, $items['Rent']['avg'], 0.001);
        $this->assertEqualsWithDelta(1000, $items['Rent']['max'], 0.001);
        $this->assertEqualsWithDelta(0, $items['Rent']['std_dev'], 0.001);
        $this->assertEqualsWithDelta(500, $items['Ads']['min'], 0.001);
        $this->assertEqualsWithDelta(1000, $items['Ads']['avg'], 0.001);
        $this->assertEqualsWithDelta(1500, $items['Ads']['max'], 0.001);
        $this->assertEqualsWithDelta(707.11, $items['Ads']['std_dev'], 0.01);
        $this->assertSame(0, (int) $items['Ads']['outlier_count']);
    }

    public function test_the_min_avg_max_report_points_at_an_unusual_month(): void
    {
        [$company, $user] = $this->withData();
        $upload = DB::table('expense_uploads')->where('company_id', $company->id)->value('id');
        foreach (['2025-01-05', '2025-02-05', '2025-03-05'] as $d) {
            $this->addExpense($company->id, $upload, $d, 'Ops', 'Fuel', 'Fuel', 100);
        }
        foreach (['2025-04-05', '2025-05-05', '2025-06-05'] as $d) {
            $this->addExpense($company->id, $upload, $d, 'Ops', 'Fuel', 'Fuel', 100);
        }
        $this->addExpense($company->id, $upload, '2025-07-05', 'Ops', 'Fuel', 'Fuel', 1000);   // far above the usual 100

        $r = $this->report($company, $user, ['report_type' => 'min_avg_max', 'category' => 'Ops', 'date_to' => '2025-12-31'])->assertOk();

        $fuel = $r->json('result.0');
        $this->assertSame(1, (int) $fuel['outlier_count']);
        $this->assertSame('2025-07', $fuel['outlier_months'][0]['month']);
        $this->assertEqualsWithDelta(1000, $fuel['outlier_months'][0]['value'], 0.001);
    }

    public function test_the_period_comparison_shows_the_change_between_two_date_ranges(): void
    {
        [$company, $user] = $this->withData();

        $r = $this->report($company, $user, [
            'report_type' => 'period_comparison', 'compare_by' => 'category',
            'date_from' => '2025-01-01', 'date_to' => '2025-01-31', 'compare_from' => '2025-02-01', 'compare_to' => '2025-03-31',
        ])->assertOk();

        $rows = array_column($r->json('result.rows'), null, 'label');
        $this->assertEqualsWithDelta(1200, $rows['Admin']['period1'], 0.001);
        $this->assertEqualsWithDelta(2000, $rows['Admin']['period2'], 0.001);
        $this->assertEqualsWithDelta(66.67, $rows['Admin']['change'], 0.01);
        $this->assertEqualsWithDelta(0, $rows['Marketing']['period1'], 0.001);
        $this->assertNull($rows['Marketing']['change']);
    }

    public function test_the_period_comparison_can_compare_items_too(): void
    {
        [$company, $user] = $this->withData();

        $r = $this->report($company, $user, [
            'report_type' => 'period_comparison', 'compare_by' => 'item',
            'date_from' => '2025-01-01', 'date_to' => '2025-01-31', 'compare_from' => '2025-02-01', 'compare_to' => '2025-03-31',
        ])->assertOk();

        $rows = array_column($r->json('result.rows'), null, 'label');
        $this->assertEqualsWithDelta(1000, $rows['Rent']['period1'], 0.001);
        $this->assertEqualsWithDelta(2000, $rows['Rent']['period2'], 0.001);
    }

    public function test_a_report_needs_a_known_type_valid_dates_and_a_valid_period(): void
    {
        [$company, $user] = $this->withData();

        $this->report($company, $user, ['report_type' => 'nonsense'])->assertStatus(422)->assertJsonValidationErrors('report_type');
        $this->actingAs($user)->postJson($this->url('reports.run', $company), ['report_type' => 'trend'])->assertStatus(422)->assertJsonValidationErrors(['date_from', 'date_to']);
        $this->report($company, $user, ['report_type' => 'trend', 'period' => 'weekly'])->assertStatus(422)->assertJsonValidationErrors('period');
    }

    public function test_a_report_never_shows_the_rows_of_another_company(): void
    {
        [$company, $user] = $this->withData();
        $other = $this->makeCompany();
        $this->dataFor($other->id, $this->makeUser('manager', $other)->id);

        $r = $this->report($company, $user, ['report_type' => 'category_breakdown'])->assertOk();

        $this->assertEqualsWithDelta(3200, $r->json('result.0.total'), 0.001, 'only this company: not 6,400');
    }

    public function test_the_reports_page_lists_the_categories_to_pick_from(): void
    {
        $empty = $this->makeCompany();
        $this->actingAs($this->makeUser('manager', $empty))->get($this->url('reports', $empty))->assertRedirect($this->url('index', $empty));

        [$company, $user] = $this->withData();
        $props = $this->props($this->actingAs($user)->get($this->url('reports', $company))->assertOk());

        $this->assertSame(['Admin', 'Marketing'], $props['categories']);
    }

    public function test_a_report_can_be_downloaded_as_excel(): void
    {
        [$company, $user] = $this->withData();

        $response = $this->actingAs($user)->get($this->url('export-report', $company, ['report_type' => 'category_breakdown', 'date_from' => '2025-01-01', 'date_to' => '2025-03-31']));

        $response->assertOk();
        $this->assertStringContainsString('spreadsheet', (string) $response->headers->get('content-type'));
    }

    public function test_the_period_comparison_download_needs_the_second_period(): void
    {
        [$company, $user] = $this->withData();

        $this->actingAs($user)->getJson($this->url('export-report', $company, ['report_type' => 'period_comparison', 'date_from' => '2025-01-01', 'date_to' => '2025-01-31']))
            ->assertStatus(422)->assertJsonValidationErrors(['compare_from', 'compare_to']);

        $ok = $this->actingAs($user)->get($this->url('export-report', $company, [
            'report_type' => 'period_comparison', 'date_from' => '2025-01-01', 'date_to' => '2025-01-31', 'compare_from' => '2025-02-01', 'compare_to' => '2025-03-31',
        ]));
        $ok->assertOk();
    }

    // ── Breakeven ─────────────────────────────────────────────────────────────

    private function breakeven($company, $user)
    {
        return $this->actingAs($user)->postJson($this->url('breakeven.calculate', $company), ['date_from' => '2025-01-01', 'date_to' => '2025-03-31']);
    }

    public function test_the_breakeven_treats_a_cost_that_moves_with_revenue_as_variable_and_the_rest_as_fixed(): void
    {
        [$company, $user] = $this->withData();
        $upload = DB::table('expense_uploads')->where('company_id', $company->id)->value('id');
        // Commission is always 10 % of the month's revenue (400 / 500 / 600) → moves perfectly with revenue
        foreach ([['2025-01-28', 400], ['2025-02-28', 500], ['2025-03-28', 600]] as [$d, $a]) {
            $this->addExpense($company->id, $upload, $d, 'Sales', 'Commission', 'Commission', $a);
        }

        $r = $this->breakeven($company, $user)->assertOk();

        $items = array_column($r->json('items'), null, 'item');
        $this->assertSame('variable', $items['Commission']['nature']);
        $this->assertEqualsWithDelta(1.0, $items['Commission']['correlation'], 0.001);
        $this->assertSame('fixed', $items['Rent']['nature'], 'the same 1,000 every month does not follow revenue');
        $this->assertNull($items['Rent']['correlation']);
        $this->assertSame('fixed', $items['Ads']['nature'], 'only two months of data — too few to call it variable');

        $this->assertEqualsWithDelta(5200, $r->json('fixed_total'), 0.001);
        $this->assertEqualsWithDelta(1500, $r->json('variable_total'), 0.001);
        $this->assertEqualsWithDelta(6700, $r->json('total_expense'), 0.001);
        $this->assertEqualsWithDelta(15000, $r->json('total_revenue'), 0.001);
        $this->assertEqualsWithDelta(90.0, $r->json('cm_ratio'), 0.01, '(15,000 − 1,500) / 15,000');
        $this->assertEqualsWithDelta(5777.78, $r->json('breakeven_revenue'), 0.01, '5,200 / 0.90');
        $this->assertEqualsWithDelta(38.5, $r->json('breakeven_pct'), 0.05);
        $this->assertEqualsWithDelta(9222.22, $r->json('safety_margin'), 0.01);
        $this->assertEqualsWithDelta(61.5, $r->json('safety_margin_pct'), 0.05);
    }

    public function test_the_breakeven_without_revenue_gives_no_breakeven_point(): void
    {
        $company = $this->makeCompany();
        $user    = $this->makeUser('manager', $company);
        $upload  = DB::table('expense_uploads')->insertGetId([
            'company_id' => $company->id, 'uploaded_by' => $user->id, 'file_path' => 'x.xlsx', 'period_from' => '2025-01-01', 'period_to' => '2025-03-31',
            'date_format' => 'YYYY-MM-DD', 'row_count' => 1, 'status' => 'completed', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->addExpense($company->id, $upload, '2025-01-10', 'Admin', 'Office', 'Rent', 1000);

        $r = $this->breakeven($company, $user)->assertOk();

        $this->assertNull($r->json('breakeven_revenue'));
        $this->assertNull($r->json('cm_ratio'));
        $this->assertNull($r->json('safety_margin'));
        $this->assertEqualsWithDelta(1000, $r->json('fixed_total'), 0.001);
    }

    public function test_the_breakeven_page_says_whether_there_is_revenue_data(): void
    {
        [$company, $user] = $this->withData();

        $props = $this->props($this->actingAs($user)->get($this->url('breakeven', $company))->assertOk());

        $this->assertTrue($props['hasRevenues']);
        $this->assertSame('2025-03-12', $props['defaultTo']);
    }

    // ── Upload ────────────────────────────────────────────────────────────────

    private function file(string $name = 'expenses.xlsx'): UploadedFile
    {
        return UploadedFile::fake()->create($name, 20, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    }

    public function test_an_upload_is_kept_private_and_handed_to_the_background_job(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        Queue::fake();
        $company = $this->makeCompany();
        $user    = $this->makeUser('analyst', $company);

        $this->actingAs($user)->post($this->url('upload', $company), ['file' => $this->file(), 'period_from' => '2025-01-01', 'period_to' => '2025-03-31', 'date_format' => 'YYYY-MM-DD'])
            ->assertRedirect($this->url('index', $company));

        $upload = DB::table('expense_uploads')->where('company_id', $company->id)->first();
        $this->assertNotNull($upload);
        $this->assertSame('processing', $upload->status);
        $this->assertSame($user->id, (int) $upload->uploaded_by);
        Storage::disk('local')->assertExists($upload->file_path);
        Storage::disk('public')->assertMissing($upload->file_path);   // company finances must never sit in the publicly reachable folder
        Queue::assertPushed(ProcessExpenseUpload::class);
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
        $this->actingAs($user)->postJson($url, $ok + ['file' => UploadedFile::fake()->create('e.pdf', 10, 'application/pdf')])->assertStatus(422)->assertJsonValidationErrors('file');
        $this->actingAs($user)->postJson($url, ['file' => $this->file(), 'period_from' => '2025-03-31', 'period_to' => '2025-01-01', 'date_format' => 'YYYY-MM-DD'])->assertStatus(422)->assertJsonValidationErrors('period_to');
        $this->actingAs($user)->postJson($url, ['file' => $this->file(), 'period_from' => '2025-01-01', 'period_to' => '2025-03-31', 'date_format' => 'D.M.Y'])->assertStatus(422)->assertJsonValidationErrors('date_format');

        $this->assertSame(0, DB::table('expense_uploads')->where('company_id', $company->id)->count());
        Queue::assertNothingPushed();
    }

    public function test_the_upload_page_lists_the_uploads_of_this_company_only(): void
    {
        [$company, $user] = $this->withData();
        $other = $this->makeCompany();
        $this->dataFor($other->id, $this->makeUser('manager', $other)->id);

        $props = $this->props($this->actingAs($user)->get($this->url('index', $company))->assertOk());

        $this->assertCount(1, $props['uploads']);
        $this->assertSame('completed', $props['uploads'][0]['status']);
    }

    public function test_deleting_an_upload_removes_its_rows_and_only_in_its_own_company(): void
    {
        [$company, $user] = $this->withData();
        $uploadId = DB::table('expense_uploads')->where('company_id', $company->id)->value('id');

        $stranger = $this->makeUser('manager', $this->makeCompany());
        $this->actingAs($stranger)->deleteJson(route('company.expenses.destroy-upload', ['company' => $stranger->company_id, 'uploadId' => $uploadId]))->assertNotFound();
        $this->assertSame(6, DB::table('expense_data')->where('company_id', $company->id)->count());

        $this->actingAs($user)->deleteJson(route('company.expenses.destroy-upload', ['company' => $company->id, 'uploadId' => $uploadId]))->assertOk();
        $this->assertSame(0, DB::table('expense_data')->where('company_id', $company->id)->count());
        $this->assertSame(0, DB::table('expense_uploads')->where('id', $uploadId)->count());
    }

    public function test_the_template_can_be_downloaded(): void
    {
        $company = $this->makeCompany();

        $response = $this->actingAs($this->makeUser('analyst', $company))->get($this->url('template', $company));

        $response->assertOk();
        $this->assertStringContainsString('spreadsheet', (string) $response->headers->get('content-type'));
    }

    // ── Notes ─────────────────────────────────────────────────────────────────

    public function test_a_note_is_saved_for_the_period_read_edited_and_deleted_by_its_author_only(): void
    {
        [$company, $user] = $this->withData();
        $period = ['date_from' => '2025-01-01', 'date_to' => '2025-03-31'];

        $this->actingAs($user)->postJson($this->url('store-note', $company), $period + ['note' => 'Marketing spike in March'])->assertOk();
        $notes = $this->actingAs($user)->getJson($this->url('get-notes', $company, $period))->assertOk()->json('notes');
        $this->assertCount(1, $notes);
        $this->assertSame('Marketing spike in March', $notes[0]['note']);
        $id = $notes[0]['id'];

        $colleague = $this->makeUser('manager', $company);
        $this->actingAs($colleague)->putJson(route('company.expenses.update-note', ['company' => $company->id, 'noteId' => $id]), ['note' => 'hacked'])->assertOk();
        $this->assertSame('Marketing spike in March', DB::table('expense_dashboard_notes')->where('id', $id)->value('note'), 'only the author edits');
        $this->actingAs($colleague)->deleteJson(route('company.expenses.destroy-note', ['company' => $company->id, 'noteId' => $id]))->assertOk();
        $this->assertSame(1, DB::table('expense_dashboard_notes')->where('id', $id)->count(), 'only the author deletes');

        $this->actingAs($user)->putJson(route('company.expenses.update-note', ['company' => $company->id, 'noteId' => $id]), ['note' => 'Campaign launch'])->assertOk();
        $this->assertSame('Campaign launch', DB::table('expense_dashboard_notes')->where('id', $id)->value('note'));
        $this->actingAs($user)->deleteJson(route('company.expenses.destroy-note', ['company' => $company->id, 'noteId' => $id]))->assertOk();
        $this->assertSame(0, DB::table('expense_dashboard_notes')->where('id', $id)->count());
    }

    public function test_a_note_needs_text_and_dates(): void
    {
        [$company, $user] = $this->withData();

        $this->actingAs($user)->postJson($this->url('store-note', $company), ['date_from' => '2025-01-01', 'date_to' => '2025-03-31'])->assertStatus(422)->assertJsonValidationErrors('note');
    }

    // ── Who may do what ───────────────────────────────────────────────────────

    public function test_a_viewer_may_read_run_reports_and_the_breakeven_but_not_upload_or_write_notes(): void
    {
        [$company] = $this->withData();
        $viewer = $this->makeUser('viewer', $company);

        $this->actingAs($viewer)->get($this->url('dashboard', $company))->assertOk();
        $this->report($company, $viewer, ['report_type' => 'category_breakdown'])->assertOk();
        $this->breakeven($company, $viewer)->assertOk();
        $this->actingAs($viewer)->post($this->url('upload', $company), [])->assertForbidden();
        $this->actingAs($viewer)->postJson($this->url('store-note', $company), ['date_from' => '2025-01-01', 'date_to' => '2025-03-31', 'note' => 'x'])->assertForbidden();
    }

    public function test_another_company_cannot_see_these_pages(): void
    {
        [$company] = $this->withData();
        $stranger = $this->makeUser('manager', $this->makeCompany());

        $this->actingAs($stranger)->get($this->url('dashboard', $company))->assertForbidden();
        $this->actingAs($stranger)->getJson($this->url('dashboard-data', $company, ['date_from' => '2025-01-01', 'date_to' => '2025-03-31']))->assertForbidden();
        $this->report($company, $stranger, ['report_type' => 'category_breakdown'])->assertForbidden();
        $this->breakeven($company, $stranger)->assertForbidden();
    }
}
