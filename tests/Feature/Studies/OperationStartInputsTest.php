<?php

namespace Tests\Feature\Studies;

use App\Services\FinancialResults\ManpowerHeadcount;
use App\Support\OperationStart;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\ActsOnStudies;
use Tests\Concerns\BuildsCompany;
use Tests\Concerns\BuildsStreamPages;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  FinVero NBFS — nothing is lent and nobody is hired before the operation start (round 2)
//  Location: tests/Feature/Studies/OperationStartInputsTest.php
//
//  The user's decision: as Vero, whose input pages show the operation months only. A study of 2026-2027 operating from
//  September 2026 (study month 8): the pages lock January–August, a save with an amount there is refused, and an amount
//  stored there before the operation start was moved later is ignored by the calculation. Before it the staff at the
//  start stay (no hire, no leaver). Expenses, fixed assets and equity injections stay open from the study start, as in
//  Vero (DepreciationTest covers an asset bought before the operation start).
// ══════════════════════════════════════════════════════════════════
class OperationStartInputsTest extends TestCase
{
    use ActsOnStudies;
    use BuildsCompany;
    use BuildsStreamPages;

    private const SEPTEMBER = 8;

    /** @return list<float> 24 months with the given amounts */
    private function amounts(array $at): array
    {
        $out = array_fill(0, 24, 0);
        foreach ($at as $month => $amount) {
            $out[$month] = $amount;
        }

        return $out;
    }

    private function operatingFromSeptember(object $study): void
    {
        DB::table('financial_studies')->where('id', $study->id)->update(['operation_start_date' => '2026-09-01']);
    }

    // ── The month index ────────────────────────────────────────────────

    public function test_the_operation_start_month_index(): void
    {
        $study = (object) ['study_start_date' => '2026-01-01', 'duration_years' => 2, 'operation_start_date' => '2026-09-01'];
        $this->assertSame(8, OperationStart::index($study));                                       // January → September
        $this->assertSame(0, OperationStart::index((object) ['study_start_date' => '2026-01-01', 'duration_years' => 2, 'operation_start_date' => null]));
        $this->assertSame(0, OperationStart::index((object) ['study_start_date' => '2026-01-01', 'duration_years' => 2, 'operation_start_date' => '2028-01-01']), 'outside the study = the study start');
        $this->assertSame([0, 0, 5, 7], OperationStart::ignoreBefore([4, 6, 5, 7], 2));
        $this->assertSame('Sep 2026', OperationStart::label($study, 8));
    }

    public function test_the_message_names_the_row_and_the_month(): void
    {
        $study = (object) ['study_start_date' => '2026-01-01', 'duration_years' => 2, 'operation_start_date' => '2026-09-01'];
        try {
            OperationStart::rejectBefore($study, [['monthly_amounts' => $this->amounts([8 => 5])], ['monthly_amounts' => $this->amounts([2 => 1000000])]], 'monthly_amounts', 'disbursement');
            $this->fail('an amount in March is refused');
        } catch (ValidationException $e) {
            $this->assertSame(['rows.1.monthly_amounts' => ['Row 2: the operation starts in Sep 2026; the disbursement of Mar 2026 must be 0.']], $e->errors());
        }
    }

    // ── The loan pages refuse an amount before the operation start ──────

    public static function loanPages(): array
    {
        return [
            'leasing'           => ['leasing', 'sales/leasing', 'monthly_amounts'],
            'ijara'             => ['ijara_mortgage', 'sales/ijara-mortgage', 'monthly_amounts'],
            'reverse factoring' => ['reverse_factoring', 'sales/reverse-factoring', 'portfolio_by_year'],
            'direct factoring'  => ['direct_factoring', 'sales/direct-factoring', 'face_value_monthly'],
            'consumer finance'  => ['consumer_finance', 'sales/consumer-finance', 'portfolio_by_year'],
            'sukuk purchase'    => ['sukuk', 'sales/sukuk', 'monthly_amounts'],
        ];
    }

    #[DataProvider('loanPages')]
    public function test_a_loan_page_refuses_an_amount_before_the_operation_start(string $product, string $page, string $field): void
    {
        [, $user, $study, $url] = $this->streamSetup($product, $page, ['operation_start_date' => '2026-09-01']);
        $tables = ['leasing' => 'leasing_projection_rows', 'ijara_mortgage' => 'ijara_projection_rows', 'reverse_factoring' => 'reverse_factoring_projection_rows',
            'direct_factoring' => 'direct_factoring_projection_rows', 'consumer_finance' => 'consumer_finance_projection_rows', 'sukuk' => 'sukuk_projection_rows'];

        $this->actingAs($user)->post($url, ['rows' => [[$field => $this->amounts([2 => 1000000])]]])
            ->assertSessionHasErrors("rows.0.{$field}");
        $this->assertSame(0, DB::table($tables[$product])->where('study_id', $study->id)->count(), 'nothing is saved');
    }

    public function test_an_amount_from_the_operation_start_is_saved(): void
    {
        [, $user, $study, $url] = $this->streamSetup('leasing', 'sales/leasing', ['operation_start_date' => '2026-09-01']);

        $this->actingAs($user)->post($url, ['rows' => [$this->leasingRow(['monthly_amounts' => $this->amounts([self::SEPTEMBER => 1000000])])]])
            ->assertSessionHasNoErrors();
        $this->assertEquals(1000000, json_decode(DB::table('leasing_projection_rows')->where('study_id', $study->id)->value('portfolio_by_year'), true)[self::SEPTEMBER]);
    }

    public function test_a_disbursement_stored_before_the_operation_start_lends_nothing(): void
    {
        // saved when the study operated from January: 1,000,000 in March and 2,000,000 in September; the operation start
        // is then moved to September → only September's 2,000,000 is lent
        [, $user, $study, $url] = $this->streamSetup('leasing', 'sales/leasing');
        $this->actingAs($user)->post($url, ['rows' => [$this->leasingRow(['monthly_amounts' => $this->amounts([2 => 1000000, self::SEPTEMBER => 2000000])])]])
            ->assertSessionHasNoErrors();
        $this->operatingFromSeptember($study);

        $this->actingAs($user)->post($url.'/calculate')->assertRedirect();

        $this->assertEqualsWithDelta(0, (float) $this->resultRow('leasing_projection_results', $study->id, '2026-03')->new_disbursements, 0.01);
        $this->assertEqualsWithDelta(2000000, (float) $this->resultRow('leasing_projection_results', $study->id, '2026-09')->new_disbursements, 0.01);
        $this->assertEqualsWithDelta(2000000, (float) DB::table('leasing_projection_results')->where('study_id', $study->id)->sum('new_disbursements'), 0.01);
    }

    public function test_a_portfolio_cannot_be_bought_before_the_operation_start(): void
    {
        [, $user, $study, $url] = $this->streamSetup('portfolio_mortgage', 'sales/portfolio-mortgage', ['operation_start_date' => '2026-09-01']);
        $row = ['portfolio_name' => 'Portfolio 1', 'total_face_value' => 1200000, 'tenor_months' => 12, 'spread_rate' => 2];

        $this->actingAs($user)->post($url, ['rows' => [$row + ['purchase_month' => 3]]])->assertSessionHasErrors('rows.0.purchase_month');
        $this->actingAs($user)->post($url, ['rows' => [$row + ['purchase_month' => self::SEPTEMBER]]])->assertSessionHasNoErrors();
        $this->assertSame(self::SEPTEMBER, (int) DB::table('portfolio_mortgage_projection_rows')->where('study_id', $study->id)->value('purchase_month'));
    }

    public function test_a_securitization_before_the_operation_start_is_refused(): void
    {
        [, $user, , $url] = $this->streamSetup('leasing', 'sales/securitization', ['operation_start_date' => '2026-09-01']);

        $this->actingAs($user)->post($url, ['rows' => [['revenue_stream' => 'leasing', 'disbursement_date' => '2026-09', 'securitization_date' => '2026-05-01']]])
            ->assertSessionHasErrors('rows.0.securitization_date');
    }

    // ── Microfinance ──────────────────────────────────────────────────

    private function mfBody(array $officer): array
    {
        return [
            'existing_branches_count' => 1,
            'admin_fee_monthly'       => array_fill(0, 24, 1),
            'ecl_rate_monthly'        => array_fill(0, 24, 1),
            'manpower'                => [],
            'loan_officers'           => [array_merge(['title' => 'Loan Officer', 'net_salary' => 0, 'initial_count' => 1, 'hiring' => array_fill(0, 24, 0)], $officer)],
            'rows'                    => [[
                'product_name' => 'Micro Loan', 'tenor_months' => 24, 'grace_months' => 0, 'funded_by' => 'by_bank',
                'flat_rate_monthly' => array_fill(0, 24, 24), 'product_mix_monthly' => array_fill(0, 24, 100),
                'avg_amount_monthly' => array_fill(0, 24, 25000), 'portfolio_by_year' => [],
            ]],
            'branch_expenses'         => [],
        ];
    }

    public function test_microfinance_refuses_cases_or_hires_before_the_operation_start(): void
    {
        [, $user, , $url] = $this->streamSetup('micro_finance', 'sales/microfinance', ['operation_start_date' => '2026-09-01']);

        $this->actingAs($user)->post($url.'/save', $this->mfBody(['cases' => $this->amounts([1 => 40])]))->assertSessionHasErrors('loan_officers.0.cases');
        $this->actingAs($user)->post($url.'/save', $this->mfBody(['cases' => $this->amounts([9 => 40]), 'hiring' => $this->amounts([3 => 1])]))
            ->assertSessionHasErrors('loan_officers.0.hiring');
        $this->actingAs($user)->post($url.'/save', $this->mfBody(['cases' => $this->amounts([self::SEPTEMBER => 40])]))->assertSessionHasNoErrors();
    }

    public function test_microfinance_cases_stored_before_the_operation_start_lend_nothing(): void
    {
        // 1 officer × 40 cases × 25,000 = 1,000,000 a month; saved for February and September, then the operation start
        // is moved to September → only September lends
        [, $user, $study, $url] = $this->streamSetup('micro_finance', 'sales/microfinance', [
            'general_assumptions' => ['cbe_corridor' => array_fill(0, 24, 22), 'cbe_changes' => array_fill(0, 24, 0), 'margin_micro_finance' => array_fill(0, 24, 3), 'odas_margin' => array_fill(0, 24, 2.75)],
        ]);
        $this->actingAs($user)->post($url.'/save', $this->mfBody(['cases' => $this->amounts([1 => 40, self::SEPTEMBER => 40])]))->assertSessionHasNoErrors();
        $this->operatingFromSeptember($study);

        $this->actingAs($user)->post($url.'/calculate')->assertRedirect();

        $disbursed = DB::table('microfinance_projection_results')->where('study_id', $study->id)->where('source', 'existing')->pluck('new_disbursements', 'month_index');
        $this->assertEqualsWithDelta(0, (float) ($disbursed[1] ?? 0), 0.01);
        $this->assertEqualsWithDelta(1000000, (float) $disbursed[self::SEPTEMBER], 0.01);
    }

    // ── Manpower ──────────────────────────────────────────────────────

    private function manpowerRow(array $o = []): array
    {
        return array_merge([
            'manpower_title_id' => null, 'manpower_dept_id' => null, 'title_name' => 'Manager', 'department_name' => 'Operations',
            'net_salary' => 10000, 'salary_taxes_pct' => 10, 'social_insurance_pct' => 20, 'annual_increase_pct' => 0,
            'y1_count' => array_fill(0, 12, 5), 'y2_count' => array_fill(0, 12, 5), 'annual_count' => [],
        ], $o);
    }

    public function test_nobody_is_hired_or_leaves_before_the_operation_start(): void
    {
        [, $user, $study, $url] = $this->streamSetup('leasing', 'manpower', ['operation_start_date' => '2026-09-01']);
        $hiredInMarch = array_fill(0, 12, 5);
        $hiredInMarch[2] = 6;
        $hiredInOctober = array_fill(0, 12, 5);
        $hiredInOctober[9] = 6;

        $this->actingAs($user)->postJson($url, ['rows' => [$this->manpowerRow(['y1_count' => $hiredInMarch])]])
            ->assertStatus(422)->assertJsonPath('message', 'Manager: the operation starts in Sep 2026, so nobody is hired or leaves before it; the headcount of Mar 2026 must be 5, as in the first month.');
        $this->actingAs($user)->postJson($url, ['rows' => [$this->manpowerRow(['existing_count' => 3])]])
            ->assertStatus(422)->assertJsonPath('message', 'Manager: the operation starts in Sep 2026, so nobody is hired before it; the staff employed at the start must be the whole first month (5).');
        $this->actingAs($user)->postJson($url, ['rows' => [$this->manpowerRow(['y1_count' => $hiredInOctober, 'existing_count' => 5])]])->assertOk();
        $this->assertSame(1, DB::table('manpower_projection_rows')->where('study_id', $study->id)->count());
    }

    public function test_a_headcount_stored_before_the_operation_start_keeps_the_first_month(): void
    {
        // saved when the study operated from January: 5 managers, 7 from March; the operation start is then moved to
        // September → March to August are paid for 5 (5 × 10,000 ÷ 0.7 = 71,428.57), September for the 7 stored there
        [, $user, $study, $url] = $this->streamSetup('leasing', 'manpower');
        $counts = array_fill(0, 12, 7);
        $counts[0] = $counts[1] = 5;
        $this->actingAs($user)->postJson($url, ['rows' => [$this->manpowerRow(['y1_count' => $counts])]])->assertOk();
        $this->operatingFromSeptember($study);

        $this->actingAs($user)->postJson($url.'/calculate')->assertOk();

        $this->assertEqualsWithDelta(71428.57, (float) $this->resultRow('manpower_projection_results', $study->id, '2026-03')->gross_salary_cost, 0.01);
        $this->assertEqualsWithDelta(100000, (float) $this->resultRow('manpower_projection_results', $study->id, '2026-09')->gross_salary_cost, 0.01, '7 × 14,285.71');
        // the per-employee expenses and assets read the same headcount: 5 before September, and its 2 hires in September
        $headcount = ManpowerHeadcount::forStudy($study->id, 24, self::SEPTEMBER);
        $this->assertSame(5, $headcount->headcount(2));
        $this->assertSame(7, $headcount->headcount(self::SEPTEMBER));
        $hires = $headcount->hires(24, true);
        $this->assertSame(0, array_sum(array_slice($hires, 0, self::SEPTEMBER)), 'no hire before the operation start; the 5 are employed at the start');
        $this->assertSame(2, $hires[self::SEPTEMBER]);
    }

    public function test_a_study_without_an_operation_start_is_unchanged(): void
    {
        $counts = array_fill(0, 12, 7);
        $counts[0] = 5;
        $this->assertSame(7, ManpowerHeadcount::countAt($counts, [], [], 2), 'March as entered');
        $this->assertSame(5, ManpowerHeadcount::countAt($counts, [], [], 2, self::SEPTEMBER), 'March before a September start = January');
        $this->assertSame(7, ManpowerHeadcount::countAt($counts, [], [], self::SEPTEMBER, self::SEPTEMBER));
    }
}
