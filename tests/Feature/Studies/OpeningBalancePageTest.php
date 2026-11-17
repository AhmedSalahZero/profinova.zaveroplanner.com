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
//  FinVero NBFS — The Opening Balance page (open, Save)
//  Location: tests/Feature/Studies/OpeningBalancePageTest.php
//
//  Example: on the first day the company has cash 500,000, a performing portfolio of 1,000,000 with an ECL reserve of
//  20,000, a bank loan of 700,000 and a paid-up capital of 780,000 (assets 1,480,000 = liabilities + equity 1,480,000).
//
//  Business rules proven here:
//   • The page opens empty and, after saving, shows what was saved (old "Jan 2026" months become "2026-01")
//   • Saving is an upsert: one opening balance per study, the second save replaces the first
//   • The saved figures are copied to the study so the Results engine can read them
//   • The company's fixed-asset names are offered on the page
//   • Wrong values are refused; another company cannot touch the study
//   • An opening balance with equal sides keeps the projected balance sheet balanced
// ══════════════════════════════════════════════════════════════════
class OpeningBalancePageTest extends TestCase
{
    use ActsOnStudies;
    use BuildsCompany;
    use BuildsFinancialResults;
    use BuildsStreamPages;

    private function payload(array $o = []): array
    {
        return array_merge([
            'as_of_date' => '2025-12-31',
            'notes'      => 'Audited figures',
            'cash_bank'  => 500000,
            'portfolio'  => [
                'performing'     => ['amount' => 1000000, 'ecl_amount' => 20000, 'ecl_rate' => 2, 'principal_schedule' => [], 'interest_schedule' => []],
                'non_performing' => ['amount' => 0, 'ecl_amount' => 0, 'ecl_rate' => 0, 'principal_schedule' => [], 'interest_schedule' => []],
            ],
            'liabilities' => ['oda_amount' => 0, 'portfolio_loans_amount' => 700000, 'portfolio_loans_principal_schedule' => [], 'portfolio_loans_interest_schedule' => []],
            'equity'      => ['paid_up_capital' => 780000, 'legal_reserve' => 0, 'retained_earnings' => 0],
            'totals'      => ['total_assets' => 1480000, 'total_liabilities' => 700000, 'total_equity' => 780000, 'total_net_fa' => 0],
            'is_balanced' => true,
        ], $o);
    }

    private function setup2(): array
    {
        return $this->streamSetup('leasing', 'opening-balance');
    }

    public function test_the_page_opens_empty_for_a_new_study(): void
    {
        [, $user, $study, $url] = $this->setup2();

        $response = $this->actingAs($user)->get($url)->assertOk();
        $props    = $this->props($response);

        $this->assertSame('FinancialStudies/OpeningBalanceStep', $this->pageName($response));
        $this->assertNull($props['savedData']);
        $this->assertCount(24, $props['studyMonths']);
        $this->assertSame('2026-01', $props['studyMonths'][0]);
        $this->assertSame('2027-12', $props['studyMonths'][23]);
    }

    public function test_the_company_fixed_asset_names_are_offered(): void
    {
        [$company, $user, , $url] = $this->setup2();
        DB::table('fixed_asset_settings')->insert([
            ['company_id' => $company->id, 'asset_name' => 'Computers', 'created_at' => now(), 'updated_at' => now()],
            ['company_id' => $company->id, 'asset_name' => 'Furniture', 'created_at' => now(), 'updated_at' => now()],
        ]);

        $props = $this->props($this->actingAs($user)->get($url)->assertOk());

        $this->assertEqualsCanonicalizing(['Computers', 'Furniture'], $props['fixedAssetOptions']);
    }

    public function test_saving_stores_the_opening_balance_and_answers_with_the_results_page(): void
    {
        [$company, $user, $study, $url] = $this->setup2();

        $response = $this->actingAs($user)->postJson($url, $this->payload())->assertOk()->assertJson(['success' => true]);

        $this->assertStringContainsString('/results', $response->json('redirect'));
        $row = DB::table('study_opening_balances')->where('financial_study_id', $study->id)->first();
        $this->assertNotNull($row);
        $this->assertEqualsWithDelta(500000, (float) $row->cash_bank, 0.001);
        $this->assertEqualsWithDelta(1480000, (float) $row->total_assets, 0.001);
        $this->assertEqualsWithDelta(780000, (float) $row->total_equity, 0.001);
        $this->assertSame('2025-12-31', substr($row->as_of_date, 0, 10));
        $this->assertSame(1000000, (int) json_decode($row->portfolio, true)['performing']['amount']);
    }

    public function test_the_saved_figures_are_copied_to_the_study_for_the_results_engine(): void
    {
        [, $user, $study, $url] = $this->setup2();

        $this->actingAs($user)->postJson($url, $this->payload())->assertOk();

        $copy = json_decode(DB::table('financial_studies')->where('id', $study->id)->value('opening_balance'), true);
        $this->assertEqualsWithDelta(500000, $copy['cash_bank'], 0.001);
        $this->assertSame(780000, (int) $copy['equity']['paid_up_capital']);
        $this->assertSame(700000, (int) $copy['liabilities']['portfolio_loans_amount']);
        $this->assertTrue($copy['is_balanced']);
    }

    public function test_saving_twice_keeps_one_opening_balance_with_the_latest_figures(): void
    {
        [, $user, $study, $url] = $this->setup2();
        $this->actingAs($user)->postJson($url, $this->payload())->assertOk();

        $this->actingAs($user)->postJson($url, $this->payload(['cash_bank' => 600000]))->assertOk();

        $rows = DB::table('study_opening_balances')->where('financial_study_id', $study->id)->get();
        $this->assertCount(1, $rows);
        $this->assertEqualsWithDelta(600000, (float) $rows->first()->cash_bank, 0.001);
    }

    public function test_the_page_shows_what_was_saved(): void
    {
        [, $user, , $url] = $this->setup2();
        $this->actingAs($user)->postJson($url, $this->payload())->assertOk();

        $saved = $this->props($this->actingAs($user)->get($url)->assertOk())['savedData'];

        $this->assertEqualsWithDelta(500000, $saved['cash_bank'], 0.001);
        $this->assertSame('2025-12-31', $saved['as_of_date']);
        $this->assertSame('Audited figures', $saved['notes']);
        $this->assertEquals(20000, $saved['portfolio']['performing']['ecl_amount']);
        $this->assertEquals(700000, $saved['liabilities']['portfolio_loans_amount']);
        $this->assertTrue($saved['is_balanced']);
    }

    public function test_old_style_month_names_in_the_schedules_are_shown_as_year_month(): void
    {
        [, $user, , $url] = $this->setup2();
        $portfolio = $this->payload()['portfolio'];
        $portfolio['performing']['principal_schedule'] = [['month' => 'Jan 2026', 'amount' => 100000], ['month' => '2026-02', 'amount' => 100000]];
        $this->actingAs($user)->postJson($url, $this->payload(['portfolio' => $portfolio]))->assertOk();

        $schedule = $this->props($this->actingAs($user)->get($url)->assertOk())['savedData']['portfolio']['performing']['principal_schedule'];

        $this->assertSame('2026-01', $schedule[0]['month']);
        $this->assertSame('2026-02', $schedule[1]['month'], 'a month already in the right form is left alone');
    }

    public function test_saving_an_empty_form_is_allowed_and_stores_zeros(): void
    {
        [, $user, $study, $url] = $this->setup2();

        $this->actingAs($user)->postJson($url, [])->assertOk();

        $row = DB::table('study_opening_balances')->where('financial_study_id', $study->id)->first();
        $this->assertEqualsWithDelta(0, (float) $row->cash_bank, 0.001);
    }

    public function test_wrong_values_are_refused(): void
    {
        [, $user, $study, $url] = $this->setup2();

        $this->actingAs($user)->postJson($url, $this->payload(['cash_bank' => -5]))->assertStatus(422)->assertJsonValidationErrors('cash_bank');
        $this->actingAs($user)->postJson($url, $this->payload(['as_of_date' => 'not a date']))->assertStatus(422)->assertJsonValidationErrors('as_of_date');
        $this->actingAs($user)->postJson($url, $this->payload(['portfolio' => 'text']))->assertStatus(422)->assertJsonValidationErrors('portfolio');

        $this->assertSame(0, DB::table('study_opening_balances')->where('financial_study_id', $study->id)->count());
    }

    public function test_a_study_of_another_company_cannot_be_opened_or_changed(): void
    {
        [, , $study] = $this->setup2();
        $stranger = $this->makeUser('manager', $this->makeCompany());
        $foreignUrl = $this->studyUrl($stranger->company_id, $study->id, 'opening-balance');

        $this->assertContains($this->actingAs($stranger)->get($foreignUrl)->getStatusCode(), [403, 404]);
        $this->actingAs($stranger)->postJson($foreignUrl, $this->payload());
        $this->assertSame(0, DB::table('study_opening_balances')->where('financial_study_id', $study->id)->count());
    }

    public function test_a_viewer_cannot_save(): void
    {
        [$company, , $study, $url] = $this->setup2();

        $this->actingAs($this->makeUser('viewer', $company))->postJson($url, $this->payload());

        $this->assertSame(0, DB::table('study_opening_balances')->where('financial_study_id', $study->id)->count());
    }

    public function test_an_opening_balance_with_equal_sides_keeps_the_projected_balance_sheet_balanced(): void
    {
        [, $user, $study, $url] = $this->setup2();
        $this->actingAs($user)->postJson($url, $this->payload([
            'portfolio'   => ['performing' => ['amount' => 0, 'ecl_amount' => 0, 'ecl_rate' => 0, 'principal_schedule' => [], 'interest_schedule' => []], 'non_performing' => ['amount' => 0, 'ecl_amount' => 0, 'ecl_rate' => 0, 'principal_schedule' => [], 'interest_schedule' => []]],
            'liabilities' => [],
            'equity'      => ['paid_up_capital' => 500000],
        ]))->assertOk();
        $ga = ['credit_interest' => array_fill(0, 24, 0), 'reserve' => ['legal_reserve_rate' => 0]];
        DB::table('financial_studies')->where('id', $study->id)->update(['corporate_tax_rate' => 0, 'general_assumptions' => json_encode($ga), 'products' => json_encode([])]);

        $m = FinancialResultsAggregator::build($study->id, $this->months(24), DB::table('financial_studies')->find($study->id), $ga, []);

        $this->assertMoney(500000, $this->at($m, '2026-01', 'bs_cash'), 'the opening cash is on the balance sheet');
        $this->assertBalanced($m, 'opening balance only');
    }
}
