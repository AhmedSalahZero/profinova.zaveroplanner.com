<?php

namespace Tests\Feature\Tools;

use App\Models\CustomerCreditSession;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\BuildsCompany;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  FinVero NBFS — The Customer Credit Rating tool
//  Location: tests/Feature/Tools/CustomerCreditRatingTest.php
//
//  A scorecard of criteria (5 universal + 5 for the product), each scored 1-5 and weighted.
//   • Score % = Σ(score × weight) / (Σ weight × 5) × 100  (so the weights do not have to add up to 100)
//   • 85+ AAA · 75+ AA · 65+ A · 55+ BBB · 45+ BB · 35+ B · below 35 D, each with its recommendation
//   • The KPI policy check runs next to the score: a KPI with a typed value that breaks its threshold is a red flag;
//     a KPI with no value typed is simply not checked. The KPI checks do not change the score.
// ══════════════════════════════════════════════════════════════════
class CustomerCreditRatingTest extends TestCase
{
    use BuildsCompany;

    /** n criteria with the same weight and the given scores. */
    private function criteria(array $scores, float $weight = 10, string $layer = 'universal'): array
    {
        $out = [];
        foreach ($scores as $i => $score) {
            $out[] = ['key' => "criterion_{$i}", 'layer' => $layer, 'weight' => $weight, 'score' => $score];
        }

        return $out;
    }

    /** 20 criteria of weight 5 whose scores add up to $total (20 … 100): the score % then equals $total. */
    private function summing(int $total): array
    {
        $scores = array_fill(0, 20, 1);
        $left   = $total - 20;
        foreach ($scores as $i => $_) {
            $add = min(4, $left);
            $scores[$i] += $add;
            $left -= $add;
        }

        return $this->criteria($scores, 5);
    }

    private function kpi(string $key, string $op, float $threshold, $actual): array
    {
        return ['kpi_key' => $key, 'threshold_operator' => $op, 'threshold_value' => $threshold, 'actual_value' => $actual];
    }

    private function company(array $o = [])
    {
        return $this->makeCompany(array_merge(['product_types' => ['leasing', 'sukuk']], $o));
    }

    private function calc($company, $user, array $criteria, array $kpis = [])
    {
        return $this->actingAs($user)->postJson(route('company.customer-credit.calculate', ['company' => $company->id]), [
            'product_type' => 'leasing', 'criteria' => $criteria, 'kpi_checks' => $kpis,
        ]);
    }

    private function scoreOf(array $criteria, array $kpis = []): array
    {
        $company = $this->company();

        return $this->calc($company, $this->makeUser('analyst', $company), $criteria, $kpis)->assertOk()->json();
    }

    // ── The score ─────────────────────────────────────────────────────────────

    public function test_the_best_and_the_worst_scorecard(): void
    {
        $best  = $this->scoreOf($this->criteria(array_fill(0, 10, 5)));
        $worst = $this->scoreOf($this->criteria(array_fill(0, 10, 1)));

        $this->assertEqualsWithDelta(100, $best['overall_score'], 0.001);
        $this->assertSame('AAA', $best['overall_grade']);
        $this->assertSame('Approve — Standard terms', $best['recommendation']);
        $this->assertEqualsWithDelta(20, $worst['overall_score'], 0.001);
        $this->assertSame('D', $worst['overall_grade']);
        $this->assertSame('Reject — Unacceptable risk', $worst['recommendation']);
    }

    public function test_the_score_is_the_weighted_average_as_a_percent_of_the_best_possible(): void
    {
        // weights 20 and 30, scores 5 and 1 → (100 + 30) / (50 × 5) = 52 %
        $r = $this->scoreOf([
            ['key' => 'a', 'layer' => 'universal', 'weight' => 20, 'score' => 5],
            ['key' => 'b', 'layer' => 'product',   'weight' => 30, 'score' => 1],
        ]);

        $this->assertEqualsWithDelta(52.0, $r['overall_score'], 0.001);
        $this->assertSame('BB', $r['overall_grade']);
    }

    public function test_the_weights_need_not_add_up_to_one_hundred(): void
    {
        $small = $this->scoreOf($this->criteria([4, 4, 4], 1));
        $large = $this->scoreOf($this->criteria([4, 4, 4], 50));

        $this->assertEqualsWithDelta(80.0, $small['overall_score'], 0.001);
        $this->assertEqualsWithDelta(80.0, $large['overall_score'], 0.001);
    }

    public function test_a_criterion_with_a_heavier_weight_moves_the_score_more(): void
    {
        $heavyGood = $this->scoreOf([['key' => 'a', 'layer' => 'u', 'weight' => 80, 'score' => 5], ['key' => 'b', 'layer' => 'u', 'weight' => 20, 'score' => 1]]);
        $heavyBad  = $this->scoreOf([['key' => 'a', 'layer' => 'u', 'weight' => 20, 'score' => 5], ['key' => 'b', 'layer' => 'u', 'weight' => 80, 'score' => 1]]);

        $this->assertGreaterThan($heavyBad['overall_score'], $heavyGood['overall_score']);
        $this->assertEqualsWithDelta(84.0, $heavyGood['overall_score'], 0.001);
        $this->assertEqualsWithDelta(36.0, $heavyBad['overall_score'], 0.001);
    }

    public function test_all_weights_at_zero_give_a_zero_score(): void
    {
        $r = $this->scoreOf($this->criteria([5, 5], 0));

        $this->assertEqualsWithDelta(0, $r['overall_score'], 0.001);
        $this->assertSame('D', $r['overall_grade']);
    }

    #[DataProvider('gradeBoundaries')]
    public function test_every_grade_boundary(int $total, string $grade, string $recommendation): void
    {
        $r = $this->scoreOf($this->summing($total));

        $this->assertEqualsWithDelta($total, $r['overall_score'], 0.001);
        $this->assertSame($grade, $r['overall_grade'], "score {$total}");
        $this->assertSame($recommendation, $r['recommendation']);
    }

    public static function gradeBoundaries(): array
    {
        return [
            '100'  => [100, 'AAA', 'Approve — Standard terms'],
            '85'   => [85, 'AAA', 'Approve — Standard terms'],
            '84'   => [84, 'AA', 'Approve — Minor conditions'],
            '75'   => [75, 'AA', 'Approve — Minor conditions'],
            '74'   => [74, 'A', 'Approve — With conditions'],
            '65'   => [65, 'A', 'Approve — With conditions'],
            '64'   => [64, 'BBB', 'Conditional — Enhanced monitoring'],
            '55'   => [55, 'BBB', 'Conditional — Enhanced monitoring'],
            '54'   => [54, 'BB', 'Conditional — Strong collateral required'],
            '45'   => [45, 'BB', 'Conditional — Strong collateral required'],
            '44'   => [44, 'B', 'Reject — High risk'],
            '35'   => [35, 'B', 'Reject — High risk'],
            '34'   => [34, 'D', 'Reject — Unacceptable risk'],
            '20'   => [20, 'D', 'Reject — Unacceptable risk'],
        ];
    }

    public function test_a_score_with_a_decimal_is_rounded_the_same_way_in_calculate_and_save(): void
    {
        $company  = $this->company();
        $user     = $this->makeUser('manager', $company);
        $criteria = $this->criteria([3.6, 3.6]);          // counts as 4 and 4 → 80 %

        $calculated = $this->calc($company, $user, $criteria)->assertOk()->json('overall_score');
        $saved = $this->actingAs($user)->postJson(route('company.customer-credit.save', ['company' => $company->id]), [
            'session_name' => 'Rounding', 'product_type' => 'leasing', 'criteria' => $criteria, 'kpi_checks' => [],
        ])->assertOk();

        $this->assertEqualsWithDelta(80.0, $calculated, 0.001);
        $this->assertEqualsWithDelta($calculated, $saved->json('session.overall_score'), 0.001);
    }

    // ── KPI policy checks ─────────────────────────────────────────────────────

    public function test_a_kpi_that_breaks_its_threshold_is_a_red_flag(): void
    {
        $r = $this->scoreOf($this->criteria([5, 5]), [
            $this->kpi('current_ratio', 'gte', 1.5, 1.2),      // below the minimum → red flag
            $this->kpi('debt_to_equity', 'lte', 3.0, 2.0),     // under the maximum → fine
            $this->kpi('dscr', 'gte', 1.25, 1.25),             // exactly on the threshold → fine
            $this->kpi('loan_to_income', 'lte', 40, 55),       // above the maximum → red flag
        ]);

        $this->assertSame(2, $r['red_flags_count']);
        $this->assertSame([false, true, true, false], array_column($r['kpi_results'], 'passed'));
    }

    public function test_a_kpi_without_a_typed_value_is_not_checked_and_is_not_a_red_flag(): void
    {
        $r = $this->scoreOf($this->criteria([5, 5]), [$this->kpi('current_ratio', 'gte', 1.5, null), $this->kpi('dscr', 'gte', 1.25, '')]);

        $this->assertSame(0, $r['red_flags_count']);
        $this->assertSame([null, null], array_column($r['kpi_results'], 'passed'));
        $this->assertSame([null, null], array_column($r['kpi_results'], 'actual_value'));
    }

    public function test_the_kpi_checks_do_not_change_the_score(): void
    {
        $without = $this->scoreOf($this->criteria([4, 4]));
        $with    = $this->scoreOf($this->criteria([4, 4]), [$this->kpi('dscr', 'gte', 1.25, 0.1)]);

        $this->assertEqualsWithDelta($without['overall_score'], $with['overall_score'], 0.0001);
        $this->assertSame($without['overall_grade'], $with['overall_grade']);
    }

    public function test_the_calculation_works_when_no_kpi_is_active(): void
    {
        $company = $this->company();

        $this->calc($company, $this->makeUser('analyst', $company), $this->criteria([3, 3]), [])->assertOk()->assertJson(['red_flags_count' => 0]);
    }

    // ── Wrong requests ────────────────────────────────────────────────────────

    public function test_wrong_values_are_refused(): void
    {
        $company = $this->company();
        $user    = $this->makeUser('analyst', $company);

        $this->calc($company, $user, $this->criteria([6]))->assertStatus(422);
        $this->calc($company, $user, $this->criteria([0]))->assertStatus(422);
        $this->calc($company, $user, $this->criteria([3], 101))->assertStatus(422);
        $this->calc($company, $user, $this->criteria([3], -1))->assertStatus(422);
        $this->calc($company, $user, $this->criteria([3]), [$this->kpi('dscr', 'eq', 1, 1)])->assertStatus(422);
        $this->calc($company, $user, [])->assertStatus(422);
    }

    // ── The page, saving, history, deleting, exporting ────────────────────────

    public function test_the_page_opens_with_the_default_weights_the_default_kpis_and_the_grade_scale(): void
    {
        $company = $this->company();
        $user    = $this->makeUser('viewer', $company);

        $response = $this->actingAs($user)->get(route('company.customer-credit.index', ['company' => $company->id]))->assertOk();
        $props    = $this->props($response);

        $this->assertSame('Tools/CustomerCreditRating', $this->componentOf($response));
        $this->assertSame(['leasing', 'sukuk'], $props['productTypes']);
        $this->assertCount(5, $props['universalCriteria']);
        $this->assertCount(10, $props['weightsByProduct']['leasing'], '5 universal + 5 product criteria');
        $this->assertEqualsWithDelta(10.0, $props['weightsByProduct']['leasing']['repayment_history'], 0.0001, '100 % shared by 10 criteria');
        $this->assertCount(8, $props['kpiDefaults'], 'the 8 standard KPIs are created on first use');
        $this->assertCount(7, $props['gradeScale']);
        $this->assertSame(8, DB::table('customer_credit_kpi_settings')->where('company_id', $company->id)->count());
    }

    public function test_the_weights_a_company_saved_replace_the_defaults(): void
    {
        $company = $this->company();
        DB::table('customer_credit_settings')->insert([
            'company_id' => $company->id, 'product_type' => 'leasing', 'criterion_key' => 'repayment_history', 'layer' => 'universal', 'weight' => 25,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $props = $this->props($this->actingAs($this->makeUser('analyst', $company))->get(route('company.customer-credit.index', ['company' => $company->id]))->assertOk());

        $this->assertEqualsWithDelta(25.0, $props['weightsByProduct']['leasing']['repayment_history'], 0.0001);
        $this->assertEqualsWithDelta(10.0, $props['weightsByProduct']['leasing']['legal_status'], 0.0001);
        $this->assertEqualsWithDelta(10.0, $props['weightsByProduct']['sukuk']['repayment_history'], 0.0001, 'other products keep their defaults');
    }

    private function savedSession(): array
    {
        $company = $this->company();
        $user    = $this->makeUser('manager', $company);
        $criteria = array_map(fn ($c) => $c + ['notes' => 'checked'], $this->criteria([5, 4, 3, 4, 5, 4, 3, 4, 5, 4]));
        $response = $this->actingAs($user)->postJson(route('company.customer-credit.save', ['company' => $company->id]), [
            'session_name' => 'Acme Ltd', 'product_type' => 'leasing', 'criteria' => $criteria,
            'kpi_checks' => [$this->kpi('current_ratio', 'gte', 1.5, 1.2), $this->kpi('dscr', 'gte', 1.25, null)],
        ])->assertOk();

        return [$company, $user, $response];
    }

    public function test_saving_keeps_the_session_its_scores_and_its_kpi_results(): void
    {
        [$company, , $response] = $this->savedSession();

        $session = CustomerCreditSession::where('company_id', $company->id)->firstOrFail();
        $this->assertSame('Acme Ltd', $session->session_name);
        $this->assertEqualsWithDelta(82.0, (float) $session->overall_score, 0.001);      // Σ scores 41 × 2
        $this->assertSame('AA', $session->overall_grade);
        $this->assertSame(1, (int) $session->red_flags_count);
        $this->assertCount(10, $session->criterionScores);
        $this->assertSame('checked', $session->criterionScores->first()->notes);
        $this->assertCount(2, $session->kpiChecks);
        $this->assertFalse((bool) $session->kpiChecks->first()->passed);
        $this->assertTrue($response->json('success'));
    }

    public function test_a_saved_session_can_be_reloaded_and_is_listed_on_the_page(): void
    {
        [$company, $user] = $this->savedSession();
        $session = CustomerCreditSession::where('company_id', $company->id)->first();

        $loaded = $this->actingAs($user)->getJson(route('company.customer-credit.load', ['company' => $company->id, 'sessionId' => $session->id]))->assertOk()->json();
        $this->assertSame('Acme Ltd', $loaded['session_name']);
        $this->assertCount(10, $loaded['criteria_scores']);
        $this->assertNull($loaded['kpi_checks'][1]['actual_value']);

        $props = $this->props($this->actingAs($user)->get(route('company.customer-credit.index', ['company' => $company->id]))->assertOk());
        $this->assertSame(['Acme Ltd'], array_column($props['sessions'], 'session_name'));
    }

    public function test_saving_needs_a_name_and_a_layer_for_every_criterion(): void
    {
        $company = $this->company();
        $user    = $this->makeUser('manager', $company);
        $url     = route('company.customer-credit.save', ['company' => $company->id]);

        $this->actingAs($user)->postJson($url, ['product_type' => 'leasing', 'criteria' => $this->criteria([3]), 'kpi_checks' => []])->assertStatus(422)->assertJsonValidationErrors('session_name');
        $this->actingAs($user)->postJson($url, ['session_name' => 'x', 'product_type' => 'leasing', 'criteria' => [['key' => 'a', 'weight' => 10, 'score' => 3]], 'kpi_checks' => []])->assertStatus(422);
        $this->assertSame(0, CustomerCreditSession::where('company_id', $company->id)->count());
    }

    public function test_the_sessions_of_another_company_cannot_be_read_or_deleted(): void
    {
        [$company, , ] = $this->savedSession();
        $session  = CustomerCreditSession::where('company_id', $company->id)->first();
        $otherCo  = $this->company();
        $stranger = $this->makeUser('manager', $otherCo);

        $this->actingAs($stranger)->getJson(route('company.customer-credit.load', ['company' => $otherCo->id, 'sessionId' => $session->id]))->assertNotFound();
        $this->actingAs($stranger)->deleteJson(route('company.customer-credit.destroy', ['company' => $otherCo->id, 'sessionId' => $session->id]))->assertNotFound();
        $this->actingAs($stranger)->getJson(route('company.customer-credit.load', ['company' => $company->id, 'sessionId' => $session->id]))->assertForbidden();
        $this->assertNotNull(CustomerCreditSession::find($session->id));
    }

    public function test_deleting_a_session_removes_its_scores_and_kpi_results(): void
    {
        [$company, $user] = $this->savedSession();
        $session = CustomerCreditSession::where('company_id', $company->id)->first();

        $this->actingAs($user)->deleteJson(route('company.customer-credit.destroy', ['company' => $company->id, 'sessionId' => $session->id]))->assertOk()->assertJson(['success' => true]);

        $this->assertNull(CustomerCreditSession::find($session->id));
        $this->assertSame(0, DB::table('customer_credit_criterion_scores')->where('session_id', $session->id)->count());
        $this->assertSame(0, DB::table('customer_credit_kpi_checks')->where('session_id', $session->id)->count());
    }

    public function test_the_session_can_be_downloaded_as_excel(): void
    {
        [$company, $user] = $this->savedSession();
        $session = CustomerCreditSession::where('company_id', $company->id)->first();

        $response = $this->actingAs($user)->get(route('company.customer-credit.export', ['company' => $company->id, 'sessionId' => $session->id]));

        $response->assertOk();
        $this->assertStringContainsString('spreadsheet', (string) $response->headers->get('content-type'));
    }

    public function test_a_viewer_may_run_the_calculation_but_not_save_or_delete(): void
    {
        [$company, $manager] = $this->savedSession();
        $session = CustomerCreditSession::where('company_id', $company->id)->first();
        $viewer  = $this->makeUser('viewer', $company);

        $this->calc($company, $viewer, $this->criteria([4, 4]))->assertOk();
        $this->actingAs($viewer)->postJson(route('company.customer-credit.save', ['company' => $company->id]), [
            'session_name' => 'x', 'product_type' => 'leasing', 'criteria' => $this->criteria([4]), 'kpi_checks' => [],
        ])->assertForbidden();
        $this->actingAs($viewer)->deleteJson(route('company.customer-credit.destroy', ['company' => $company->id, 'sessionId' => $session->id]))->assertForbidden();
        $this->assertSame(1, CustomerCreditSession::where('company_id', $company->id)->count());
    }

    /** The Inertia page name of a response, e.g. "Tools/CustomerCreditRating". */
    private function componentOf($response): string
    {
        $page = $response->viewData('page');

        return json_decode(is_string($page) ? $page : json_encode($page), true)['component'];
    }
}
