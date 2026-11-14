<?php

namespace Tests\Feature\Studies;

use Illuminate\Support\Facades\DB;
use Tests\Concerns\ActsOnStudies;
use Tests\Concerns\BuildsCompany;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  FinVero NBFS — The Financial Results pages
//  Location: tests/Feature/Studies/FinancialResultsPageTest.php
//
//  Financial Results is a READER: it shows what the projection pages calculated
//  and never recalculates a loan. These tests calculate Leasing through the real
//  page, then read it back through the Financial Results screens, Enter Actuals,
//  Variance and the Excel export.
// ══════════════════════════════════════════════════════════════════
class FinancialResultsPageTest extends TestCase
{
    use ActsOnStudies;
    use BuildsCompany;

    /** A two-year Leasing study that has been saved AND calculated. */
    private function calculatedStudy(): array
    {
        $company = $this->makeCompany();
        $user    = $this->makeUser('manager', $company);
        $study   = $this->makeStudy($company, ['products' => ['leasing'], 'duration_years' => 2, 'study_end_date' => '2027-12-31']);
        $url     = $this->studyUrl($company, $study->id, 'sales/leasing');
        $this->actingAs($user)->post($url, ['rows' => [$this->leasingRow()]]);
        $this->actingAs($user)->post($url . '/calculate');

        return [$company, $user, $study, $url];
    }

    private function results($user, $company, $study): array
    {
        return $this->props($this->actingAs($user)->get($this->studyUrl($company, $study->id, 'results')));
    }

    public function test_the_results_page_opens_with_a_column_for_every_study_month(): void
    {
        [$company, $user, $study] = $this->calculatedStudy();

        $response = $this->actingAs($user)->get($this->studyUrl($company, $study->id, 'results'))->assertOk();
        $props    = $this->props($response);

        $this->assertSame('FinancialStudies/FinancialResults', $this->pageName($response));
        $this->assertCount(24, $props['studyMonths']);
        $this->assertSame('2026-01', $props['studyMonths'][0]);
        $this->assertSame('2027-12', $props['studyMonths'][23]);
        $this->assertSame($props['studyMonths'], array_keys($props['monthly']));
    }

    public function test_the_leasing_interest_reaches_the_income_statement(): void
    {
        [$company, $user, $study] = $this->calculatedStudy();

        $monthly = $this->results($user, $company, $study)['monthly'];

        $this->assertEqualsWithDelta(20666.67, $monthly['2026-02']['leasing_interest_income'], 0.01);
        $this->assertEqualsWithDelta(20666.67, $monthly['2026-02']['interest_income'], 0.01);
        $this->assertEqualsWithDelta(16533.33, $monthly['2026-02']['bank_funding_cost'], 0.01);        // the bank loan interest of the Leasing page
        $this->assertEquals(10000, $monthly['2026-01']['admin_fee_income']);                                   // 1 % admin fee on the January disbursement
    }

    public function test_the_balance_sheet_balances_in_every_month_of_the_page(): void
    {
        [$company, $user, $study] = $this->calculatedStudy();

        foreach ($this->results($user, $company, $study)['monthly'] as $month => $figures) {
            $this->assertEqualsWithDelta(0.0, $figures['bs_check'], 0.05, $month);
        }
    }

    public function test_the_page_reads_the_saved_results_and_does_not_recalculate(): void
    {
        [$company, $user, $study, $url] = $this->calculatedStudy();
        $before = $this->results($user, $company, $study)['monthly']['2026-02']['leasing_interest_income'];

        // changing and SAVING the loan (without pressing Calculate) must not change Financial Results
        $this->actingAs($user)->post($url, ['rows' => [$this->leasingRow(['spread_rate' => 6, 'tenor_months' => 48])]]);

        $this->assertEqualsWithDelta($before, $this->results($user, $company, $study)['monthly']['2026-02']['leasing_interest_income'], 0.001);
    }

    public function test_the_page_shows_exactly_what_is_stored_in_the_results_table(): void
    {
        [$company, $user, $study] = $this->calculatedStudy();
        DB::table('leasing_projection_results')->where('study_id', $study->id)->where('month', '2026-02-01')->update(['interest_income' => 12345.67]);

        $this->assertEqualsWithDelta(12345.67, $this->results($user, $company, $study)['monthly']['2026-02']['leasing_interest_income'], 0.001);
    }

    public function test_a_study_with_nothing_calculated_still_opens(): void
    {
        $company = $this->makeCompany();
        $user    = $this->makeUser('viewer', $company);
        $study   = $this->makeStudy($company, ['products' => ['leasing']]);

        $props = $this->results($user, $company, $study);

        $this->assertCount(12, $props['studyMonths']);
        $this->assertEquals(0, $props['monthly']['2026-01']['total_revenue']);
    }

    public function test_the_results_of_a_study_cannot_be_read_through_another_companys_address(): void
    {
        [, $user, $study] = $this->calculatedStudy();
        $otherCompany = $this->makeCompany();

        $this->actingAs($user)->get($this->studyUrl($otherCompany, $study->id, 'results'))->assertForbidden();
    }

    // ── Actuals and variance ──────────────────────────────────────────────────

    public function test_actual_figures_can_be_entered_and_come_back_on_the_results_page(): void
    {
        [$company, $user, $study] = $this->calculatedStudy();
        $url = $this->studyUrl($company, $study->id, 'results/actuals');

        $this->actingAs($user)->postJson($url, ['actuals' => [
            ['month' => '2026-02', 'key' => 'interest_income', 'value' => 20000, 'notes' => 'Booked by finance'],
        ]])->assertOk()->assertJson(['success' => true]);

        $row = DB::table('study_actual_results')->where('study_id', $study->id)->first();
        $this->assertSame('2026-02', $row->month);
        $this->assertSame('interest_income', $row->line_key);
        $this->assertEquals(20000, $row->actual_value);
        $this->assertSame($user->id, (int) $row->entered_by);
        $this->assertNotEmpty($this->results($user, $company, $study)['actuals']);
    }

    public function test_entering_the_same_actual_again_updates_it_instead_of_adding_a_second_one(): void
    {
        [$company, $user, $study] = $this->calculatedStudy();
        $url = $this->studyUrl($company, $study->id, 'results/actuals');

        $this->actingAs($user)->postJson($url, ['actuals' => [['month' => '2026-02', 'key' => 'interest_income', 'value' => 20000]]]);
        $this->actingAs($user)->postJson($url, ['actuals' => [['month' => '2026-02', 'key' => 'interest_income', 'value' => 21000]]]);

        $this->assertSame(1, DB::table('study_actual_results')->where('study_id', $study->id)->count());
        $this->assertEquals(21000, DB::table('study_actual_results')->where('study_id', $study->id)->value('actual_value'));
    }

    public function test_actuals_are_validated(): void
    {
        [$company, $user, $study] = $this->calculatedStudy();
        $url = $this->studyUrl($company, $study->id, 'results/actuals');

        $this->actingAs($user)->postJson($url, [])->assertStatus(422);
        $this->actingAs($user)->postJson($url, ['actuals' => [['month' => '2026-2', 'key' => 'x', 'value' => 1]]])->assertStatus(422);       // month must be YYYY-MM
        $this->actingAs($user)->postJson($url, ['actuals' => [['month' => '2026-02', 'key' => 'x', 'value' => 'abc']]])->assertStatus(422);
        $this->assertSame(0, DB::table('study_actual_results')->where('study_id', $study->id)->count());
    }

    public function test_a_variance_note_is_saved_and_updated_per_month_and_line(): void
    {
        [$company, $user, $study] = $this->calculatedStudy();
        $url  = $this->studyUrl($company, $study->id, 'results/variance-notes');
        $note = ['month' => '2026-02', 'line_key' => 'interest_income', 'variance_comment' => 'Late disbursement', 'action_to_take' => 'Follow up', 'priority' => 'high'];

        $this->actingAs($user)->postJson($url, $note)->assertOk()->assertJson(['success' => true]);
        $this->actingAs($user)->postJson($url, array_merge($note, ['priority' => 'low']));

        $this->assertSame(1, DB::table('study_variance_notes')->where('study_id', $study->id)->count());
        $saved = DB::table('study_variance_notes')->where('study_id', $study->id)->first();
        $this->assertSame('low', $saved->priority);
        $this->assertSame('Late disbursement', $saved->variance_comment);
    }

    public function test_a_variance_note_needs_a_valid_priority(): void
    {
        [$company, $user, $study] = $this->calculatedStudy();

        $this->actingAs($user)->postJson($this->studyUrl($company, $study->id, 'results/variance-notes'), [
            'month' => '2026-02', 'line_key' => 'interest_income', 'priority' => 'urgent',
        ])->assertStatus(422)->assertJsonValidationErrors('priority');
    }

    public function test_the_actuals_and_variance_pages_open(): void
    {
        [$company, $user, $study] = $this->calculatedStudy();

        $this->actingAs($user)->get($this->studyUrl($company, $study->id, 'actuals'))->assertOk();
        $this->actingAs($user)->get($this->studyUrl($company, $study->id, 'variance'))->assertOk();
    }

    // ── Export ────────────────────────────────────────────────────────────────

    public function test_the_results_can_be_downloaded_as_an_excel_file(): void
    {
        [$company, $user, $study] = $this->calculatedStudy();

        $response = $this->actingAs($user)->get($this->studyUrl($company, $study->id, 'results/export'))->assertOk();

        $this->assertStringContainsString('spreadsheetml', $response->headers->get('content-type'));
        $this->assertStringContainsString('_Results.xlsx', $response->headers->get('content-disposition'));
        $this->assertStringStartsWith('PK', $response->getContent());                  // an .xlsx file is a zip archive
    }
}
