<?php

namespace Tests\Feature\Analysis;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\Concerns\BuildsCompany;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  FinVero NBFS — Financial Statements: create / edit / copy / delete / compare / upload / export
//  Location: tests/Feature/Analysis/FinancialStatementsTest.php
//
//  The standard figures used below (all in the same period):
//    Income  : revenue 1,000 · cost of service 400 → gross profit 600 · marketing 100 · G&A 150 → EBITDA 350
//              depreciation 50 → EBIT 300 · finance cost (100) → EBT 200 · tax 50 → net profit 150
//    Balance : performing 900 + non-performing 100 − ECL 50 = net portfolio 950 · fixed assets 200 − 50 = 150 · cash 100
//              → total assets 1,200 · funding loans 600 + creditors 100 = liabilities 700
//              · paid-up 400 + retained 100 = equity 500 → total L+E 1,200
// ══════════════════════════════════════════════════════════════════
class FinancialStatementsTest extends TestCase
{
    use BuildsCompany;

    private function url(string $name, $company, array $extra = []): string
    {
        return route("company.financial-statements.{$name}", ['company' => $company->id] + $extra);
    }

    private function line(string $label, float $amount): array
    {
        return ['line_items' => [['label' => $label, 'amount' => $amount]]];
    }

    private function figures(array $override = []): array
    {
        return array_merge([
            'sales_revenue'            => $this->line('Sales', 1000),
            'cogs'                     => $this->line('Cost of service', 400),
            'marketing_expenses'       => $this->line('Marketing', 100),
            'ga_expenses'              => $this->line('G&A', 150),
            'depreciation'             => $this->line('Depreciation', 50),
            'finance_income_expense'   => $this->line('Finance cost', -100),
            'taxes'                    => $this->line('Tax', 50),
            'gross_fixed_assets'       => $this->line('Fixed assets', 200),
            'accumulated_depreciation' => $this->line('Accumulated depreciation', 50),
            'portfolio_performing'     => $this->line('Performing', 900),
            'portfolio_non_performing' => $this->line('Non-performing', 100),
            'ecl_reserve'              => $this->line('ECL', 50),
            'cash_banks'               => $this->line('Cash', 100),
            'funding_loans'            => $this->line('Bank funding', 600),
            'other_creditors'          => $this->line('Creditors', 100),
            'paid_up_capital'          => $this->line('Capital', 400),
            'retained_earnings'        => $this->line('Retained', 100),
            'cfo'                      => $this->line('Operations', 100),
            'cfi'                      => $this->line('Investing', -50),
            'cff'                      => $this->line('Financing', 20),
        ], $override);
    }

    private function body(string $from = '2025-03-01', string $to = '2025-03-31', array $override = [], string $status = 'final'): array
    {
        return ['period_from' => $from, 'period_to' => $to, 'status' => $status, 'notes' => 'test', 'sections' => $this->figures($override)];
    }

    /** Creates a statement through the real form and returns its id. */
    private function create($company, $user, string $from = '2025-03-01', string $to = '2025-03-31', array $override = []): int
    {
        $this->actingAs($user)->post($this->url('store', $company), $this->body($from, $to, $override))->assertRedirect($this->url('index', $company));

        return (int) DB::table('financial_statements')->where('company_id', $company->id)->whereDate('period_from', $from)->whereDate('period_to', $to)->value('id');
    }

    private function ratio(int $statementId, string $key): ?float
    {
        $v = DB::table('fs_ratios')->where('financial_statement_id', $statementId)->where('ratio_key', $key)->value('ratio_value');

        return $v === null ? null : (float) $v;
    }

    private function amountOf(int $statementId, string $sectionKey): float
    {
        return (float) DB::table('fs_line_items')
            ->join('fs_sections', 'fs_line_items.fs_section_id', '=', 'fs_sections.id')
            ->where('fs_sections.financial_statement_id', $statementId)->where('fs_sections.section_key', $sectionKey)->sum('fs_line_items.amount');
    }

    // ── Creating ──────────────────────────────────────────────────────────────

    public function test_saving_a_statement_creates_all_42_sections_and_the_line_items(): void
    {
        $company = $this->makeCompany();
        $user    = $this->makeUser('analyst', $company);
        $id      = $this->create($company, $user);

        $row = DB::table('financial_statements')->where('id', $id)->first();
        $this->assertSame('final', $row->status);
        $this->assertSame('EGP', $row->currency);
        $this->assertSame($user->id, (int) $row->created_by);
        $this->assertSame(12 + 26 + 4, DB::table('fs_sections')->where('financial_statement_id', $id)->count());
        $this->assertSame(1000.0, $this->amountOf($id, 'sales_revenue'));
        $this->assertSame(1, (int) DB::table('fs_sections')->where('financial_statement_id', $id)->where('section_key', 'gross_profit')->value('is_computed'), 'computed rows are flagged');
        $this->assertSame(0, DB::table('fs_line_items')->join('fs_sections', 'fs_line_items.fs_section_id', '=', 'fs_sections.id')
            ->where('fs_sections.financial_statement_id', $id)->where('fs_sections.is_computed', 1)->count(), 'computed rows carry no typed line items');
    }

    public function test_the_ratios_are_calculated_from_the_figures(): void
    {
        $company = $this->makeCompany();
        $id      = $this->create($company, $this->makeUser('analyst', $company));

        $expected = [
            'gross_margin_pct' => 60.0, 'ebitda_margin_pct' => 35.0, 'net_margin_pct' => 15.0, 'roa' => 12.5, 'roe' => 30.0,
            'portfolio_yield' => 100.0, 'nim' => 60.0, 'funding_cost_ratio' => 10.0, 'ecl_coverage' => 5.0, 'portfolio_to_equity' => 2.0, 'funding_ratio' => 60.0,
            'cost_income_ratio' => 30.0, 'opex_ratio' => 25.0, 'dep_revenue_ratio' => 5.0,
            'cash_to_st_liab' => 1.0, 'liquid_assets_ratio' => 8.33,
            'debt_to_equity' => 1.4, 'equity_ratio' => 41.67, 'interest_coverage' => 3.0, 'capital_adequacy' => 50.0,
        ];
        foreach ($expected as $key => $value) {
            $this->assertEqualsWithDelta($value, $this->ratio($id, $key), 0.0001, $key);
        }
        $this->assertSame(count($expected), DB::table('fs_ratios')->where('financial_statement_id', $id)->count());
    }

    public function test_a_ratio_with_nothing_to_divide_by_is_left_empty_not_a_division_error(): void
    {
        $company = $this->makeCompany();
        $id      = $this->create($company, $this->makeUser('analyst', $company), '2025-03-01', '2025-03-31', [
            'sales_revenue' => $this->line('Sales', 0), 'paid_up_capital' => $this->line('Capital', 0), 'retained_earnings' => $this->line('Retained', 0),
        ]);

        $this->assertNull($this->ratio($id, 'gross_margin_pct'));
        $this->assertNull($this->ratio($id, 'roe'));
        $this->assertNull($this->ratio($id, 'debt_to_equity'));
    }

    public function test_the_view_page_shows_the_computed_rows_the_common_size_and_the_balance_check(): void
    {
        $company = $this->makeCompany();
        $user    = $this->makeUser('viewer', $company);
        $id      = $this->create($company, $this->makeUser('analyst', $company));

        $props = $this->props($this->actingAs($user)->get($this->url('show', $company, ['statement' => $id]))->assertOk());
        $income = array_column($props['sections']['income'], null, 'section_key');
        $bs     = array_column($props['sections']['balance_sheet'], null, 'section_key');

        $this->assertEqualsWithDelta(600, $income['gross_profit']['total'], 0.0001);
        $this->assertEqualsWithDelta(350, $income['ebitda']['total'], 0.0001);
        $this->assertEqualsWithDelta(300, $income['ebit']['total'], 0.0001);
        $this->assertEqualsWithDelta(200, $income['ebt']['total'], 0.0001);
        $this->assertEqualsWithDelta(150, $income['net_profit']['total'], 0.0001);
        $this->assertEqualsWithDelta(15.0, $income['net_profit']['common_size'], 0.0001, 'of revenue');
        $this->assertEqualsWithDelta(1200, $bs['total_assets']['total'], 0.0001);
        $this->assertEqualsWithDelta(950, $bs['net_portfolio']['total'], 0.0001);
        $this->assertEqualsWithDelta(1200, $bs['total_liabilities_equity']['total'], 0.0001);
        $this->assertEqualsWithDelta(79.17, $bs['net_portfolio']['common_size'], 0.0001, 'of total assets');
        $this->assertTrue($props['bsBalance']['balanced']);
        $this->assertEqualsWithDelta(60.0, array_column($props['ratios']['profitability'], null, 'key')['gross_margin_pct']['value'], 0.0001);
    }

    public function test_the_balance_check_says_so_when_the_sheet_does_not_balance(): void
    {
        $company = $this->makeCompany();
        $user    = $this->makeUser('analyst', $company);
        $id      = $this->create($company, $user, '2025-03-01', '2025-03-31', ['cash_banks' => $this->line('Cash', 150)]);

        $props = $this->props($this->actingAs($user)->get($this->url('show', $company, ['statement' => $id]))->assertOk());

        $this->assertFalse($props['bsBalance']['balanced']);
        $this->assertEqualsWithDelta(50, $props['bsBalance']['difference'], 0.0001);
    }

    public function test_a_statement_with_several_lines_in_one_section_adds_them_up(): void
    {
        $company = $this->makeCompany();
        $id      = $this->create($company, $this->makeUser('analyst', $company), '2025-03-01', '2025-03-31', [
            'sales_revenue' => ['line_items' => [['label' => 'Leasing', 'amount' => 700], ['label' => 'Factoring', 'amount' => 300], ['label' => '', 'amount' => 999]]],
        ]);

        $this->assertSame(1000.0, $this->amountOf($id, 'sales_revenue'), 'a blank label is not saved');
        $this->assertEqualsWithDelta(60.0, $this->ratio($id, 'gross_margin_pct'), 0.0001);
    }

    // ── Validation ────────────────────────────────────────────────────────────

    public function test_a_statement_needs_valid_dates_a_status_and_sections(): void
    {
        $company = $this->makeCompany();
        $user    = $this->makeUser('analyst', $company);

        $this->actingAs($user)->postJson($this->url('store', $company), [])->assertStatus(422)->assertJsonValidationErrors(['period_from', 'period_to', 'status', 'sections']);
        $this->actingAs($user)->postJson($this->url('store', $company), $this->body('2025-03-31', '2025-03-01'))->assertStatus(422)->assertJsonValidationErrors('period_to');
        $this->actingAs($user)->postJson($this->url('store', $company), ['status' => 'archived'] + $this->body())->assertStatus(422)->assertJsonValidationErrors('status');
        $this->assertSame(0, DB::table('financial_statements')->count());
    }

    public function test_a_second_statement_for_exactly_the_same_period_is_refused_politely(): void
    {
        $company = $this->makeCompany();
        $user    = $this->makeUser('analyst', $company);
        $this->create($company, $user);

        $this->actingAs($user)->postJson($this->url('store', $company), $this->body())->assertStatus(422)->assertJsonValidationErrors('period_from');
        $this->assertSame(1, DB::table('financial_statements')->where('company_id', $company->id)->count());
    }

    public function test_two_companies_may_each_have_a_statement_for_the_same_period(): void
    {
        $a = $this->makeCompany();
        $b = $this->makeCompany();
        $this->create($a, $this->makeUser('analyst', $a));
        $this->create($b, $this->makeUser('analyst', $b));

        $this->assertSame(2, DB::table('financial_statements')->count());
    }

    // ── Editing ───────────────────────────────────────────────────────────────

    public function test_editing_replaces_the_figures_and_recalculates_the_ratios(): void
    {
        $company = $this->makeCompany();
        $user    = $this->makeUser('analyst', $company);
        $id      = $this->create($company, $user);

        $this->actingAs($user)->put($this->url('update', $company, ['statement' => $id]), $this->body('2025-03-01', '2025-03-31', ['cogs' => $this->line('Cost of service', 500)], 'draft'))
            ->assertRedirect($this->url('index', $company));

        $this->assertSame(500.0, $this->amountOf($id, 'cogs'));
        $this->assertSame('draft', DB::table('financial_statements')->where('id', $id)->value('status'));
        $this->assertEqualsWithDelta(50.0, $this->ratio($id, 'gross_margin_pct'), 0.0001);
        $this->assertSame(42, DB::table('fs_sections')->where('financial_statement_id', $id)->count(), 'no duplicate sections after an edit');
        $this->assertSame(20, DB::table('fs_ratios')->where('financial_statement_id', $id)->count());
    }

    public function test_editing_keeps_the_settlement_schedules_of_lines_that_still_exist(): void
    {
        $company = $this->makeCompany();
        $user    = $this->makeUser('analyst', $company);
        $id      = $this->create($company, $user);
        $lineId  = DB::table('fs_line_items')->join('fs_sections', 'fs_line_items.fs_section_id', '=', 'fs_sections.id')
            ->where('fs_sections.financial_statement_id', $id)->where('fs_sections.section_key', 'other_creditors')->value('fs_line_items.id');
        DB::table('fs_settlement_schedules')->insert([
            ['fs_line_item_id' => $lineId, 'month' => '2025-04', 'amount' => 60, 'notes' => 'first', 'created_at' => now(), 'updated_at' => now()],
            ['fs_line_item_id' => $lineId, 'month' => '2025-05', 'amount' => 40, 'notes' => null, 'created_at' => now(), 'updated_at' => now()],
        ]);

        $this->actingAs($user)->put($this->url('update', $company, ['statement' => $id]), $this->body())->assertRedirect();

        $newLineId = DB::table('fs_line_items')->join('fs_sections', 'fs_line_items.fs_section_id', '=', 'fs_sections.id')
            ->where('fs_sections.financial_statement_id', $id)->where('fs_sections.section_key', 'other_creditors')->value('fs_line_items.id');
        $rows = DB::table('fs_settlement_schedules')->where('fs_line_item_id', $newLineId)->orderBy('month')->get();
        $this->assertCount(2, $rows);
        $this->assertSame('2025-04', $rows[0]->month);
        $this->assertEqualsWithDelta(60, (float) $rows[0]->amount, 0.0001);
        $this->assertSame('first', $rows[0]->notes);
        $this->assertSame(2, DB::table('fs_settlement_schedules')->count(), 'nothing duplicated or left behind');
    }

    public function test_editing_to_a_period_that_another_statement_already_has_is_refused_but_keeping_its_own_is_fine(): void
    {
        $company = $this->makeCompany();
        $user    = $this->makeUser('analyst', $company);
        $march   = $this->create($company, $user, '2025-03-01', '2025-03-31');
        $this->create($company, $user, '2025-04-01', '2025-04-30');

        $this->actingAs($user)->putJson($this->url('update', $company, ['statement' => $march]), $this->body('2025-04-01', '2025-04-30'))->assertStatus(422)->assertJsonValidationErrors('period_from');
        $this->actingAs($user)->put($this->url('update', $company, ['statement' => $march]), $this->body('2025-03-01', '2025-03-31'))->assertRedirect();
    }

    public function test_the_edit_page_opens_with_the_saved_figures(): void
    {
        $company = $this->makeCompany();
        $user    = $this->makeUser('analyst', $company);
        $id      = $this->create($company, $user);

        $this->actingAs($user)->get($this->url('edit', $company, ['statement' => $id]))->assertOk();
        $this->actingAs($user)->get($this->url('create', $company))->assertOk();
    }

    // ── Copying ───────────────────────────────────────────────────────────────

    public function test_copying_with_amounts_makes_a_draft_for_the_new_period(): void
    {
        $company = $this->makeCompany();
        $user    = $this->makeUser('analyst', $company);
        $id      = $this->create($company, $user);

        $this->actingAs($user)->post($this->url('copy', $company, ['statement' => $id]), ['period_from' => '2025-04-01', 'period_to' => '2025-04-30', 'copy_amounts' => true])
            ->assertRedirect($this->url('index', $company));

        $new = (int) DB::table('financial_statements')->where('company_id', $company->id)->whereDate('period_from', '2025-04-01')->value('id');
        $this->assertSame('draft', DB::table('financial_statements')->where('id', $new)->value('status'), 'a copy is always a draft');
        $this->assertSame(1000.0, $this->amountOf($new, 'sales_revenue'));
        $this->assertSame(42, DB::table('fs_sections')->where('financial_statement_id', $new)->count());
        $this->assertEqualsWithDelta(60.0, $this->ratio($new, 'gross_margin_pct'), 0.0001);
        $this->assertSame('final', DB::table('financial_statements')->where('id', $id)->value('status'), 'the original is untouched');
    }

    public function test_copying_without_amounts_keeps_the_structure_and_zeroes_the_figures(): void
    {
        $company = $this->makeCompany();
        $user    = $this->makeUser('analyst', $company);
        $id      = $this->create($company, $user);

        $this->actingAs($user)->post($this->url('copy', $company, ['statement' => $id]), ['period_from' => '2025-04-01', 'period_to' => '2025-04-30', 'copy_amounts' => false])->assertRedirect();

        $new = (int) DB::table('financial_statements')->where('company_id', $company->id)->whereDate('period_from', '2025-04-01')->value('id');
        $this->assertSame(0.0, $this->amountOf($new, 'sales_revenue'));
        $this->assertSame(1, DB::table('fs_line_items')->join('fs_sections', 'fs_line_items.fs_section_id', '=', 'fs_sections.id')
            ->where('fs_sections.financial_statement_id', $new)->where('fs_sections.section_key', 'sales_revenue')->count(), 'the line is still there to be filled in');
        $this->assertNull($this->ratio($new, 'gross_margin_pct'));
    }

    public function test_copying_into_a_period_that_exists_or_with_bad_dates_is_refused(): void
    {
        $company = $this->makeCompany();
        $user    = $this->makeUser('analyst', $company);
        $id      = $this->create($company, $user);

        $this->actingAs($user)->postJson($this->url('copy', $company, ['statement' => $id]), ['period_from' => '2025-03-01', 'period_to' => '2025-03-31'])->assertStatus(422)->assertJsonValidationErrors('period_from');
        $this->actingAs($user)->postJson($this->url('copy', $company, ['statement' => $id]), ['period_from' => '2025-05-31', 'period_to' => '2025-05-01'])->assertStatus(422)->assertJsonValidationErrors('period_to');
        $this->assertSame(1, DB::table('financial_statements')->count());
    }

    // ── Deleting ──────────────────────────────────────────────────────────────

    public function test_deleting_a_statement_removes_everything_that_belongs_to_it(): void
    {
        $company = $this->makeCompany();
        $manager = $this->makeUser('manager', $company);
        $id      = $this->create($company, $manager);
        $keep    = $this->create($company, $manager, '2025-04-01', '2025-04-30');

        $this->actingAs($manager)->delete($this->url('destroy', $company, ['statement' => $id]))->assertRedirect();

        $this->assertSame(0, DB::table('financial_statements')->where('id', $id)->count());
        $this->assertSame(0, DB::table('fs_sections')->where('financial_statement_id', $id)->count());
        $this->assertSame(0, DB::table('fs_ratios')->where('financial_statement_id', $id)->count());
        $this->assertSame(42, DB::table('fs_sections')->where('financial_statement_id', $keep)->count(), 'the other statement is intact');
    }

    // ── Index and compare ─────────────────────────────────────────────────────

    public function test_the_list_shows_only_this_companys_statements_newest_period_first(): void
    {
        $company = $this->makeCompany();
        $user    = $this->makeUser('analyst', $company);
        $other   = $this->makeCompany();
        $this->create($company, $user, '2025-03-01', '2025-03-31');
        $this->create($company, $user, '2025-04-01', '2025-04-30');
        $this->create($other, $this->makeUser('analyst', $other), '2025-05-01', '2025-05-31');

        $props = $this->props($this->actingAs($user)->get($this->url('index', $company))->assertOk());

        $this->assertCount(2, $props['statements']);
        $this->assertStringStartsWith('2025-04-30', (string) $props['statements'][0]['period_to']);
    }

    public function test_compare_with_no_statements_goes_back_to_the_list_instead_of_looping(): void
    {
        $company = $this->makeCompany();
        $user    = $this->makeUser('analyst', $company);

        $this->actingAs($user)->get($this->url('compare', $company))->assertRedirect($this->url('index', $company));
    }

    public function test_compare_opens_when_there_are_statements(): void
    {
        $company = $this->makeCompany();
        $user    = $this->makeUser('analyst', $company);
        $this->create($company, $user, '2025-03-01', '2025-03-31');
        $this->create($company, $user, '2025-04-01', '2025-04-30');

        $this->actingAs($user)->get($this->url('compare', $company))->assertOk();
        $this->actingAs($user)->get($this->url('compare', $company, ['mode' => 'yoy', 'year_a' => 2025, 'year_b' => 2024]))->assertOk();
    }

    private function compareYears($company, $user, int $yearA, int $yearB): array
    {
        return $this->props($this->actingAs($user)->get($this->url('compare', $company, ['mode' => 'yoy', 'year_a' => $yearA, 'year_b' => $yearB]))->assertOk());
    }

    /** @param array<string, string> $periods from => to */
    private function createAll($company, $user, array $periods): void
    {
        foreach ($periods as $from => $to) {
            $this->create($company, $user, $from, $to);
        }
    }

    private function months(int $year, int $last): array
    {
        return collect(range(1, $last))->mapWithKeys(fn ($m) => [sprintf('%d-%02d-01', $year, $m) => date('Y-m-t', strtotime("{$year}-{$m}-01"))])->all();
    }

    public function test_year_against_year_compares_only_the_months_both_years_have(): void
    {
        $company = $this->makeCompany();
        $user    = $this->makeUser('analyst', $company);
        foreach ($this->months(2024, 4) as $from => $to) {
            $this->create($company, $user, $from, $to, ['cash_banks' => $this->line('Cash', (int) substr($from, 5, 2) * 10)]);
        }
        $this->create($company, $user, '2025-01-01', '2025-01-31', ['sales_revenue' => $this->line('Sales', 1050)]);
        $this->create($company, $user, '2025-02-01', '2025-02-28', ['sales_revenue' => $this->line('Sales', 1050)]);

        $ytd = $this->compareYears($company, $user, 2025, 2024)['yoyYtd'];

        $this->assertSame('some', $ytd['months']);
        $this->assertEqualsWithDelta(2100, $ytd['a']['totals']['sales_revenue'], 0.001);
        $this->assertEqualsWithDelta(2000, $ytd['b']['totals']['sales_revenue'], 0.001, 'January and February, not the four months');
        $this->assertEqualsWithDelta(1200, $ytd['b']['totals']['gross_profit'], 0.001, 'computed rows follow');
        $this->assertEqualsWithDelta(2000, $ytd['b']['line_items']['sales_revenue']['Sales'], 0.001, 'the lines follow the total');
        $this->assertEqualsWithDelta(20, $ytd['b']['totals']['cash_banks'], 0.001, 'a balance is the one of the last shared month');
    }

    public function test_the_columns_of_year_against_year_keep_their_own_year_to_date_for_the_custom_mode(): void
    {
        $company = $this->makeCompany();
        $user    = $this->makeUser('analyst', $company);
        $this->createAll($company, $user, $this->months(2024, 12) + $this->months(2025, 2));

        $props = $this->compareYears($company, $user, 2024, 2025);

        $this->assertEqualsWithDelta(12000, collect($props['columnsA'])->firstWhere('col_type', 'ytd')['totals']['sales_revenue'], 0.001);
        $this->assertEqualsWithDelta(2000, $props['yoyYtd']['a']['totals']['sales_revenue'], 0.001);
    }

    public function test_year_against_year_compares_a_single_shared_month(): void
    {
        $company = $this->makeCompany();
        $user    = $this->makeUser('analyst', $company);
        $this->createAll($company, $user, $this->months(2024, 2));
        $this->create($company, $user, '2025-01-01', '2025-01-31', ['sales_revenue' => $this->line('Sales', 1050)]);

        $ytd = $this->compareYears($company, $user, 2025, 2024)['yoyYtd'];

        $this->assertEqualsWithDelta(1050, $ytd['a']['totals']['sales_revenue'], 0.001);
        $this->assertEqualsWithDelta(1000, $ytd['b']['totals']['sales_revenue'], 0.001);
    }

    public function test_year_against_year_compares_statements_of_different_lengths_that_cover_the_same_months(): void
    {
        $company  = $this->makeCompany();
        $user     = $this->makeUser('analyst', $company);
        $quarters = ['2024-01-01' => '2024-03-31', '2024-04-01' => '2024-06-30', '2024-07-01' => '2024-09-30', '2024-10-01' => '2024-12-31'];
        $this->createAll($company, $user, $quarters + $this->months(2025, 12) + ['2023-01-01' => '2023-12-31']);

        $ytd = $this->compareYears($company, $user, 2025, 2024)['yoyYtd'];
        $this->assertSame('all', $ytd['months']);
        $this->assertEqualsWithDelta(12000, $ytd['a']['totals']['sales_revenue'], 0.001);
        $this->assertEqualsWithDelta(4000, $ytd['b']['totals']['sales_revenue'], 0.001);

        $ytd = $this->compareYears($company, $user, 2025, 2023)['yoyYtd'];
        $this->assertSame('all', $ytd['months']);
        $this->assertEqualsWithDelta(1000, $ytd['b']['totals']['sales_revenue'], 0.001);
    }

    public function test_year_against_year_leaves_out_a_quarter_the_other_year_has_only_part_of(): void
    {
        $company = $this->makeCompany();
        $user    = $this->makeUser('analyst', $company);
        $this->createAll($company, $user, ['2024-01-01' => '2024-03-31', '2024-04-01' => '2024-06-30'] + $this->months(2025, 4));

        $ytd = $this->compareYears($company, $user, 2025, 2024)['yoyYtd'];

        $this->assertSame('some', $ytd['months']);
        $this->assertEqualsWithDelta(3000, $ytd['a']['totals']['sales_revenue'], 0.001, 'January to March: April has no quarter to compare with');
        $this->assertEqualsWithDelta(1000, $ytd['b']['totals']['sales_revenue'], 0.001, 'the first quarter');
    }

    public function test_year_against_year_never_counts_a_month_twice(): void
    {
        $company = $this->makeCompany();
        $user    = $this->makeUser('analyst', $company);
        $this->createAll($company, $user, ['2024-01-01' => '2024-12-31', '2025-01-01' => '2025-12-31']);
        $this->createAll($company, $user, $this->months(2025, 2));

        $ytd = $this->compareYears($company, $user, 2025, 2024)['yoyYtd'];
        $this->assertEqualsWithDelta(1000, $ytd['a']['totals']['sales_revenue'], 0.001, 'the annual statement, without its January and February again');
        $this->assertSame('all', $ytd['months']);

        $this->createAll($company, $user, $this->months(2023, 2));
        $ytd = $this->compareYears($company, $user, 2025, 2023)['yoyYtd'];
        $this->assertEqualsWithDelta(2000, $ytd['a']['totals']['sales_revenue'], 0.001, 'January and February, without the annual statement');
    }

    public function test_year_against_year_counts_statements_that_share_a_month_but_no_day(): void
    {
        $company = $this->makeCompany();
        $user    = $this->makeUser('analyst', $company);
        $this->createAll($company, $user, $this->months(2024, 2));
        $this->create($company, $user, '2025-01-01', '2025-01-15', ['sales_revenue' => $this->line('Sales', 500)]);
        $this->create($company, $user, '2025-01-16', '2025-02-28', ['sales_revenue' => $this->line('Sales', 1500)]);

        $ytd = $this->compareYears($company, $user, 2025, 2024)['yoyYtd'];

        $this->assertEqualsWithDelta(2000, $ytd['a']['totals']['sales_revenue'], 0.001);
        $this->assertEqualsWithDelta(2000, $ytd['b']['totals']['sales_revenue'], 0.001);
    }

    public function test_year_against_year_counts_every_period_of_a_4_4_5_calendar(): void
    {
        $company = $this->makeCompany();
        $user    = $this->makeUser('analyst', $company);
        foreach ([2024, 2025] as $year) {
            foreach (['01-01' => ['01-28', 900], '01-29' => ['02-25', 900], '02-26' => ['03-31', 1200]] as $from => [$to, $sales]) {
                $this->create($company, $user, "{$year}-{$from}", "{$year}-{$to}", ['sales_revenue' => $this->line('Sales', $sales)]);
            }
        }

        $ytd = $this->compareYears($company, $user, 2025, 2024)['yoyYtd'];

        $this->assertEqualsWithDelta(3000, $ytd['a']['totals']['sales_revenue'], 0.001);
        $this->assertEqualsWithDelta(3000, $ytd['b']['totals']['sales_revenue'], 0.001);
    }

    public function test_year_against_year_counts_no_day_twice_when_statements_overlap_in_part(): void
    {
        $company = $this->makeCompany();
        $user    = $this->makeUser('analyst', $company);
        $this->createAll($company, $user, $this->months(2024, 4));
        $this->create($company, $user, '2025-01-01', '2025-03-31', ['sales_revenue' => $this->line('Sales', 3000)]);
        $this->create($company, $user, '2025-03-01', '2025-04-30', ['sales_revenue' => $this->line('Sales', 2000)]);

        $ytd = $this->compareYears($company, $user, 2025, 2024)['yoyYtd'];

        $this->assertSame('some', $ytd['months']);
        $this->assertEqualsWithDelta(3000, $ytd['a']['totals']['sales_revenue'], 0.001, 'the first quarter: March is in both');
        $this->assertEqualsWithDelta(3000, $ytd['b']['totals']['sales_revenue'], 0.001, 'January to March');

        $this->createAll($company, $user, $this->months(2023, 1) + ['2023-02-01' => '2023-02-15']);
        $this->create($company, $user, '2023-02-01', '2023-02-28', ['sales_revenue' => $this->line('Sales', 1000)]);
        $ytd = $this->compareYears($company, $user, 2023, 2024)['yoyYtd'];
        $this->assertEqualsWithDelta(2000, $ytd['a']['totals']['sales_revenue'], 0.001, 'January and the whole of February, without its first half again');
    }

    public function test_a_statement_that_ends_on_the_first_of_the_next_month_covers_only_its_own_month(): void
    {
        $company = $this->makeCompany();
        $user    = $this->makeUser('analyst', $company);
        $this->createAll($company, $user, $this->months(2024, 3) + ['2025-01-01' => '2025-02-01', '2025-02-01' => '2025-03-01']);

        $ytd = $this->compareYears($company, $user, 2025, 2024)['yoyYtd'];

        $this->assertEqualsWithDelta(2000, $ytd['a']['totals']['sales_revenue'], 0.001);
        $this->assertEqualsWithDelta(2000, $ytd['b']['totals']['sales_revenue'], 0.001);
    }

    public function test_the_year_to_date_and_the_quarter_of_cumulative_statements_count_every_month_once(): void
    {
        $company = $this->makeCompany();
        $user    = $this->makeUser('analyst', $company);
        foreach (['01-31' => 1000, '02-28' => 2000, '03-31' => 3000] as $end => $sales) {
            $this->create($company, $user, '2025-01-01', "2025-{$end}", ['sales_revenue' => $this->line('Sales', $sales)]);
        }
        $this->create($company, $user, '2025-03-01', '2025-03-31', ['sales_revenue' => $this->line('Sales', 1000)]);

        $columns = collect($this->props($this->actingAs($user)->get($this->url('compare', $company, ['mode' => 'monthly', 'year_a' => 2025])))['columnsA']);

        $this->assertEqualsWithDelta(3000, $columns->firstWhere('col_type', 'quarter')['totals']['sales_revenue'], 0.001);
        $this->assertEqualsWithDelta(3000, $columns->firstWhere('col_type', 'ytd')['totals']['sales_revenue'], 0.001);
    }

    public function test_a_quarter_column_counts_only_the_statements_inside_the_quarter(): void
    {
        $company = $this->makeCompany();
        $user    = $this->makeUser('analyst', $company);
        $this->create($company, $user, '2025-01-01', '2025-12-31', ['sales_revenue' => $this->line('Sales', 12000)]);
        $this->createAll($company, $user, $this->months(2025, 3));

        $columns = collect($this->props($this->actingAs($user)->get($this->url('compare', $company, ['mode' => 'monthly', 'year_a' => 2025])))['columnsA']);

        $this->assertEqualsWithDelta(3000, $columns->firstWhere('label', 'Q1 2025')['totals']['sales_revenue'], 0.001);
        $this->assertEqualsWithDelta(12000, $columns->firstWhere('col_type', 'ytd')['totals']['sales_revenue'], 0.001, 'the annual statement, without its first months again');
    }

    public function test_a_column_says_the_last_month_it_covers(): void
    {
        $company = $this->makeCompany();
        $user    = $this->makeUser('analyst', $company);
        $this->createAll($company, $user, ['2025-01-01' => '2025-03-31', '2025-04-01' => '2025-04-30']);

        $columns = collect($this->props($this->actingAs($user)->get($this->url('compare', $company, ['mode' => 'monthly', 'year_a' => 2025])))['columnsA'])->where('col_type', 'month');

        $this->assertSame([3, 4], $columns->pluck('month_to')->all());
    }

    public function test_year_against_year_with_no_shared_month_has_no_year_to_date(): void
    {
        $company = $this->makeCompany();
        $user    = $this->makeUser('analyst', $company);
        $this->createAll($company, $user, ['2024-03-01' => '2024-03-31', '2024-04-01' => '2024-04-30'] + $this->months(2025, 2));

        $this->assertSame(['a' => null, 'b' => null, 'months' => 'none'], $this->compareYears($company, $user, 2025, 2024)['yoyYtd']);
    }

    public function test_year_against_year_does_not_match_a_month_with_a_statement_of_the_whole_year(): void
    {
        $company = $this->makeCompany();
        $user    = $this->makeUser('analyst', $company);
        $this->createAll($company, $user, ['2024-01-01' => '2024-12-31'] + $this->months(2025, 2));

        $this->assertSame('none', $this->compareYears($company, $user, 2025, 2024)['yoyYtd']['months']);
    }

    public function test_years_with_the_same_months_and_a_year_with_nothing_to_compare_keep_the_full_year_to_date(): void
    {
        $company = $this->makeCompany();
        $user    = $this->makeUser('analyst', $company);
        $this->createAll($company, $user, $this->months(2024, 2) + $this->months(2025, 2));

        $ytd = $this->compareYears($company, $user, 2025, 2024)['yoyYtd'];
        $this->assertSame('all', $ytd['months']);
        $this->assertEqualsWithDelta(2000, $ytd['b']['totals']['sales_revenue'], 0.001);

        $alone = $this->compareYears($company, $user, 2024, 2020);
        $this->assertNull($alone['yoyYtd']);
        $this->assertEqualsWithDelta(2000, collect($alone['columnsA'])->firstWhere('col_type', 'ytd')['totals']['sales_revenue'], 0.001);
    }

    // ── Feeding the KPIs ──────────────────────────────────────────────────────

    private function autoKpi(string $name, string $mapping): int
    {
        return DB::table('kpi_definitions')->insertGetId([
            'company_id' => null, 'name' => $name, 'category' => 'financial', 'unit' => 'percentage', 'source' => 'auto_fs', 'fs_mapping' => $mapping,
            'higher_is_better' => true, 'is_active' => true, 'sort_order' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_saving_a_monthly_statement_fills_the_mapped_kpi_for_that_month(): void
    {
        $company = $this->makeCompany();
        $kpi     = $this->autoKpi('Gross margin', 'gross_margin_pct');
        $this->create($company, $this->makeUser('analyst', $company), '2025-03-01', '2025-03-31');

        $row = DB::table('kpi_trackings')->where('company_id', $company->id)->where('kpi_definition_id', $kpi)->first();
        $this->assertSame('monthly', $row->period_type);
        $this->assertSame('2025-03', $row->period_label);
        $this->assertEqualsWithDelta(60.0, (float) $row->actual, 0.0001);
    }

    public function test_a_quarterly_and_a_yearly_statement_feed_the_matching_period(): void
    {
        $company = $this->makeCompany();
        $user    = $this->makeUser('analyst', $company);
        $kpi     = $this->autoKpi('Net margin', 'net_margin_pct');
        $this->create($company, $user, '2025-04-01', '2025-06-30');
        $this->create($company, $user, '2024-01-01', '2024-12-31');

        $rows = DB::table('kpi_trackings')->where('company_id', $company->id)->where('kpi_definition_id', $kpi)->get()->keyBy('period_label');
        $this->assertSame('quarterly', $rows['2025-Q2']->period_type);
        $this->assertSame('annual', $rows['2024']->period_type);
    }

    public function test_editing_a_statement_refreshes_the_kpi_without_creating_a_second_row(): void
    {
        $company = $this->makeCompany();
        $user    = $this->makeUser('analyst', $company);
        $kpi     = $this->autoKpi('Gross margin', 'gross_margin_pct');
        $id      = $this->create($company, $user);

        $this->actingAs($user)->put($this->url('update', $company, ['statement' => $id]), $this->body('2025-03-01', '2025-03-31', ['cogs' => $this->line('Cost', 500)]))->assertRedirect();

        $rows = DB::table('kpi_trackings')->where('company_id', $company->id)->where('kpi_definition_id', $kpi)->get();
        $this->assertCount(1, $rows);
        $this->assertEqualsWithDelta(50.0, (float) $rows[0]->actual, 0.0001);
    }

    // ── Excel: template, upload, export ───────────────────────────────────────

    private function xlsxFor(int $statementId, array $skipSheets = [], array $overrideAmounts = [], ?string $dropLabel = null): UploadedFile
    {
        $sections = DB::table('fs_sections')->where('financial_statement_id', $statementId)->where('is_computed', 0)->orderBy('statement_type')->orderBy('sort_order')->get();
        $names    = ['income' => 'Income Statement', 'balance_sheet' => 'Balance Sheet', 'cashflow' => 'Cash Flow'];
        $book     = new Spreadsheet();
        $book->removeSheetByIndex(0);

        foreach ($names as $type => $name) {
            if (in_array($name, $skipSheets, true)) {
                continue;
            }
            $sheet = $book->createSheet();
            $sheet->setTitle($name);
            $sheet->setCellValue('A1', 'Description');
            $sheet->setCellValue('B1', 'Amount');
            $r = 2;
            foreach ($sections->where('statement_type', $type) as $sec) {
                foreach (DB::table('fs_line_items')->where('fs_section_id', $sec->id)->get() as $li) {
                    if ($li->label === $dropLabel) {
                        continue;
                    }
                    $sheet->setCellValue('A' . $r, $li->label);
                    $sheet->setCellValue('B' . $r, $overrideAmounts[$li->label] ?? (float) $li->amount);
                    $r++;
                }
            }
        }

        $path = sys_get_temp_dir() . '/fs_' . uniqid() . '.xlsx';
        (new Xlsx($book))->save($path);

        return new UploadedFile($path, 'statement.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
    }

    private function upload($company, $user, array $data)
    {
        return $this->actingAs($user)->post($this->url('process-upload', $company), $data + ['period_from' => '2025-05-01', 'period_to' => '2025-05-31', 'status' => 'draft']);
    }

    public function test_the_upload_and_template_pages_open(): void
    {
        $company = $this->makeCompany();
        $user    = $this->makeUser('analyst', $company);
        $this->create($company, $user);

        $props = $this->props($this->actingAs($user)->get($this->url('upload', $company))->assertOk());
        $this->assertTrue($props['hasData']);
        $this->assertCount(1, $props['statements']);
    }

    public function test_the_template_is_a_spreadsheet_built_from_the_chosen_statement(): void
    {
        $company = $this->makeCompany();
        $user    = $this->makeUser('analyst', $company);
        $id      = $this->create($company, $user);

        $response = $this->actingAs($user)->get($this->url('download-template', $company, ['statement_id' => $id]));

        $response->assertOk();
        $this->assertStringContainsString('spreadsheetml', (string) $response->headers->get('Content-Type'));
    }

    public function test_a_filled_in_spreadsheet_creates_a_new_statement_with_its_ratios(): void
    {
        $company = $this->makeCompany();
        $user    = $this->makeUser('analyst', $company);
        $id      = $this->create($company, $user);

        $this->upload($company, $user, ['statement_id' => $id, 'file' => $this->xlsxFor($id, [], ['Sales' => 2000.0])])->assertRedirect($this->url('index', $company))->assertSessionHasNoErrors();

        $new = (int) DB::table('financial_statements')->where('company_id', $company->id)->whereDate('period_from', '2025-05-01')->value('id');
        $this->assertGreaterThan(0, $new);
        $this->assertSame('draft', DB::table('financial_statements')->where('id', $new)->value('status'));
        $this->assertSame(2000.0, $this->amountOf($new, 'sales_revenue'));
        $this->assertSame(400.0, $this->amountOf($new, 'cogs'));
        $this->assertSame(42, DB::table('fs_sections')->where('financial_statement_id', $new)->count());
        $this->assertEqualsWithDelta(80.0, $this->ratio($new, 'gross_margin_pct'), 0.0001, '(2,000 − 400) / 2,000');
    }

    public function test_a_spreadsheet_missing_a_sheet_is_refused_with_the_name_of_the_sheet(): void
    {
        $company = $this->makeCompany();
        $user    = $this->makeUser('analyst', $company);
        $id      = $this->create($company, $user);

        $this->upload($company, $user, ['statement_id' => $id, 'file' => $this->xlsxFor($id, ['Cash Flow'])])->assertSessionHasErrors('file');

        $this->assertStringContainsString('Cash Flow', session('errors')->first('file'));
        $this->assertSame(1, DB::table('financial_statements')->count());
    }

    public function test_a_spreadsheet_with_a_missing_line_is_refused_and_names_the_line(): void
    {
        $company = $this->makeCompany();
        $user    = $this->makeUser('analyst', $company);
        $id      = $this->create($company, $user);

        $this->upload($company, $user, ['statement_id' => $id, 'file' => $this->xlsxFor($id, [], [], 'Marketing')])->assertSessionHasErrors('file');

        $this->assertStringContainsString('Marketing', session('errors')->first('file'));
        $this->assertSame(1, DB::table('financial_statements')->count());
    }

    public function test_the_upload_cannot_use_another_companys_statement_as_the_template(): void
    {
        $company = $this->makeCompany();
        $user    = $this->makeUser('analyst', $company);
        $other   = $this->makeCompany();
        $theirs  = $this->create($other, $this->makeUser('analyst', $other));

        $this->actingAs($user)->postJson($this->url('process-upload', $company), [
            'statement_id' => $theirs, 'period_from' => '2025-05-01', 'period_to' => '2025-05-31', 'status' => 'draft', 'file' => $this->xlsxFor($theirs),
        ])->assertStatus(422)->assertJsonValidationErrors('statement_id');

        $this->actingAs($user)->getJson($this->url('download-template', $company, ['statement_id' => $theirs]))->assertStatus(422)->assertJsonValidationErrors('statement_id');
        $this->assertSame(0, DB::table('financial_statements')->where('company_id', $company->id)->count());
    }

    public function test_an_upload_into_a_period_that_exists_is_refused(): void
    {
        $company = $this->makeCompany();
        $user    = $this->makeUser('analyst', $company);
        $id      = $this->create($company, $user, '2025-05-01', '2025-05-31');

        $this->upload($company, $user, ['statement_id' => $id, 'file' => $this->xlsxFor($id)])->assertSessionHasErrors('period_from');
        $this->assertSame(1, DB::table('financial_statements')->count());
    }

    public function test_the_export_is_a_spreadsheet(): void
    {
        $company = $this->makeCompany();
        $user    = $this->makeUser('viewer', $company);
        $id      = $this->create($company, $this->makeUser('analyst', $company));

        $response = $this->actingAs($user)->get($this->url('export', $company, ['statement' => $id]));

        $response->assertOk();
        $this->assertStringContainsString('spreadsheetml', (string) $response->headers->get('Content-Type'));
    }

    // ── Isolation and permissions ─────────────────────────────────────────────

    public function test_a_statement_id_of_another_company_is_never_served_through_my_company(): void
    {
        $company = $this->makeCompany();
        $user    = $this->makeUser('manager', $company);
        $other   = $this->makeCompany();
        $theirs  = $this->create($other, $this->makeUser('manager', $other));
        $args    = ['statement' => $theirs];

        $this->actingAs($user)->get($this->url('show', $company, $args))->assertNotFound();
        $this->actingAs($user)->get($this->url('edit', $company, $args))->assertNotFound();
        $this->actingAs($user)->get($this->url('export', $company, $args))->assertNotFound();
        $this->actingAs($user)->put($this->url('update', $company, $args), $this->body('2025-09-01', '2025-09-30'))->assertNotFound();
        $this->actingAs($user)->post($this->url('copy', $company, $args), ['period_from' => '2025-09-01', 'period_to' => '2025-09-30'])->assertNotFound();
        $this->actingAs($user)->delete($this->url('destroy', $company, $args))->assertNotFound();

        $this->assertSame(1, DB::table('financial_statements')->where('id', $theirs)->count());
        $this->assertSame(1000.0, $this->amountOf($theirs, 'sales_revenue'));
        $this->assertSame(0, DB::table('financial_statements')->where('company_id', $company->id)->count());
    }

    public function test_another_company_cannot_open_these_pages_at_all(): void
    {
        $company  = $this->makeCompany();
        $id       = $this->create($company, $this->makeUser('manager', $company));
        $stranger = $this->makeUser('manager', $this->makeCompany());

        $this->actingAs($stranger)->get($this->url('index', $company))->assertForbidden();
        $this->actingAs($stranger)->get($this->url('show', $company, ['statement' => $id]))->assertForbidden();
        $this->actingAs($stranger)->post($this->url('store', $company), $this->body('2025-09-01', '2025-09-30'))->assertForbidden();
        $this->actingAs($stranger)->delete($this->url('destroy', $company, ['statement' => $id]))->assertForbidden();
        $this->assertSame(1, DB::table('financial_statements')->where('id', $id)->count());
    }

    public function test_a_viewer_may_read_but_not_change_statements(): void
    {
        $company = $this->makeCompany();
        $viewer  = $this->makeUser('viewer', $company);
        $id      = $this->create($company, $this->makeUser('analyst', $company));

        $this->actingAs($viewer)->get($this->url('index', $company))->assertOk();
        $this->actingAs($viewer)->get($this->url('show', $company, ['statement' => $id]))->assertOk();
        $this->actingAs($viewer)->get($this->url('compare', $company))->assertOk();
        $this->actingAs($viewer)->post($this->url('store', $company), $this->body('2025-09-01', '2025-09-30'))->assertForbidden();
        $this->actingAs($viewer)->put($this->url('update', $company, ['statement' => $id]), $this->body())->assertForbidden();
        $this->actingAs($viewer)->post($this->url('copy', $company, ['statement' => $id]), ['period_from' => '2025-09-01', 'period_to' => '2025-09-30'])->assertForbidden();
        $this->actingAs($viewer)->delete($this->url('destroy', $company, ['statement' => $id]))->assertForbidden();
        $this->assertSame(1, DB::table('financial_statements')->count());
    }

    public function test_an_analyst_writes_statements_but_only_a_manager_may_delete_them(): void
    {
        $company = $this->makeCompany();
        $analyst = $this->makeUser('analyst', $company);
        $manager = $this->makeUser('manager', $company);
        $id      = $this->create($company, $analyst);

        $this->actingAs($analyst)->delete($this->url('destroy', $company, ['statement' => $id]))->assertForbidden();
        $this->assertSame(1, DB::table('financial_statements')->where('id', $id)->count());

        $this->actingAs($manager)->delete($this->url('destroy', $company, ['statement' => $id]))->assertRedirect();
        $this->assertSame(0, DB::table('financial_statements')->where('id', $id)->count());
    }
}
