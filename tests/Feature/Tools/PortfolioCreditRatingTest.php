<?php

namespace Tests\Feature\Tools;

use App\Models\CreditRatingSession;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\BuildsCompany;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  FinVero NBFS — The Portfolio Credit Rating tool
//  Location: tests/Feature/Tools/PortfolioCreditRatingTest.php
//
//  Two models, the rating of every stream and of the whole portfolio:
//   • IFRS 9 staging: ECL % = (Σ stage balance × stage rate) / portfolio.
//     Bands: < 1 % AAA · < 2 % AA · < 4 % A · < 6 % BBB · < 10 % BB · < 15 % B · < 25 % CCC · otherwise D
//   • NPL scorecard: six indicators scored 1-5 and weighted (NPL ratio 30, days past due 20, collateral 15,
//     client concentration 15, vintage 10, sector 10). Score < 1.8 AAA · < 2.4 AA · < 2.9 A · < 3.3 BBB ·
//     < 3.7 BB · < 4.1 B · < 4.5 CCC · otherwise D. The ECL shown is the middle of the band.
//   • The portfolio rating uses the balance-weighted ECL of all the streams.
// ══════════════════════════════════════════════════════════════════
class PortfolioCreditRatingTest extends TestCase
{
    use BuildsCompany;

    private function stage(float $s1, float $r1, float $s2 = 0, float $r2 = 0, float $s3 = 0, float $r3 = 0): array
    {
        return [
            'total_portfolio' => $s1 + $s2 + $s3,
            'stage1_balance' => $s1, 'stage1_ecl_rate' => $r1,
            'stage2_balance' => $s2, 'stage2_ecl_rate' => $r2,
            'stage3_balance' => $s3, 'stage3_ecl_rate' => $r3,
        ];
    }

    private function npl(array $scores): array
    {
        return array_merge(['total_portfolio' => 1000000], $scores);
    }

    private function allScores(float $v): array
    {
        return array_fill_keys(['npl_ratio', 'days_past_due', 'collateral_coverage', 'client_concentration', 'portfolio_vintage', 'sector_concentration'], $v);
    }

    private function calculateWith(string $model, array $streams, ?string $role = 'analyst')
    {
        $company = $this->makeCompany(['product_types' => ['leasing', 'direct_factoring']]);
        $user    = $this->makeUser($role, $company);

        return [$company, $user, $this->actingAs($user)->postJson(route('company.credit-rating.calculate', ['company' => $company->id]), ['model_type' => $model, 'streams' => $streams])];
    }

    private function one(string $model, array $inputs): array
    {
        [, , $response] = $this->calculateWith($model, [['stream_key' => 'leasing', 'inputs' => $inputs]]);

        return $response->assertOk()->json('streams.0') + ['overall' => $response->json('overall_rating')];
    }

    // ── IFRS 9 ────────────────────────────────────────────────────────────────

    public function test_the_ifrs9_ecl_is_the_balance_weighted_rate_of_the_three_stages(): void
    {
        // 800,000 at 1 % + 150,000 at 10 % + 50,000 at 50 % = 48,000 on 1,000,000 → 4.8 %
        $r = $this->one('ifrs9', $this->stage(800000, 1, 150000, 10, 50000, 50));

        $this->assertEqualsWithDelta(4.8, $r['weighted_ecl'], 0.0001);
        $this->assertSame('BBB', $r['rating']);
        $this->assertEquals(4, $r['suggested_ecl_min']);
        $this->assertEquals(6, $r['suggested_ecl_max']);
        $this->assertEqualsWithDelta(1000000, $r['portfolio_balance'], 0.001);
    }

    public function test_the_stage_detail_shows_the_amount_and_the_share_of_the_portfolio(): void
    {
        $r = $this->one('ifrs9', $this->stage(800000, 1, 150000, 10, 50000, 50));

        $this->assertEqualsWithDelta(15000, $r['detail']['stage2']['ecl_amt'], 0.001);
        $this->assertEqualsWithDelta(80.0, $r['detail']['stage1']['pct_of_portfolio'], 0.001);
        $this->assertEqualsWithDelta(5.0, $r['detail']['stage3']['pct_of_portfolio'], 0.001);
    }

    #[DataProvider('eclBands')]
    public function test_every_ecl_band_gives_its_rating(float $ecl, string $rating): void
    {
        $this->assertSame($rating, $this->one('ifrs9', $this->stage(1000000, $ecl))['rating'], "ECL {$ecl} %");
    }

    public static function eclBands(): array
    {
        return [
            'zero'            => [0.0, 'AAA'],
            'just below 1'    => [0.99, 'AAA'],
            'just above 1'    => [1.01, 'AA'],
            'just below 2'    => [1.99, 'AA'],
            'just above 2'    => [2.01, 'A'],
            'just below 4'    => [3.99, 'A'],
            'just above 4'    => [4.01, 'BBB'],
            'just below 6'    => [5.99, 'BBB'],
            'just above 6'    => [6.01, 'BB'],
            'just below 10'   => [9.99, 'BB'],
            'just above 10'   => [10.01, 'B'],
            'just below 15'   => [14.99, 'B'],
            'just above 15'   => [15.01, 'CCC'],
            'just below 25'   => [24.99, 'CCC'],
            'just above 25'   => [25.01, 'D'],
            'everything lost' => [100.0, 'D'],
        ];
    }

    public function test_an_empty_portfolio_has_no_ecl_and_the_best_rating(): void
    {
        $r = $this->one('ifrs9', ['total_portfolio' => 0]);

        $this->assertEqualsWithDelta(0.0, $r['weighted_ecl'], 0.0001);
        $this->assertSame('AAA', $r['rating']);
    }

    public function test_the_portfolio_rating_uses_the_balance_weighted_ecl_of_all_streams(): void
    {
        // Leasing 4.8 % on 1,000,000 and Direct Factoring 0.5 % on 500,000 → (4.8 M + 0.25 M) / 1.5 M = 3.3667 %
        [, , $response] = $this->calculateWith('ifrs9', [
            ['stream_key' => 'leasing', 'inputs' => $this->stage(800000, 1, 150000, 10, 50000, 50)],
            ['stream_key' => 'direct_factoring', 'inputs' => $this->stage(500000, 0.5)],
        ]);

        $response->assertOk();
        $this->assertEqualsWithDelta(3.3667, $response->json('overall_ecl'), 0.001);
        $this->assertSame('A', $response->json('overall_rating'));
        $this->assertEqualsWithDelta(1500000, $response->json('total_portfolio'), 0.001);
        $this->assertSame('BBB', $response->json('streams.0.rating'));
        $this->assertSame('AAA', $response->json('streams.1.rating'));
        $this->assertSame('Direct Factoring', $response->json('streams.1.stream_label'));
    }

    // ── NPL scorecard ─────────────────────────────────────────────────────────

    public function test_the_weights_of_the_npl_indicators_add_up_to_one(): void
    {
        // every indicator scored 3 → the contributions add up to exactly 3.0 only when the weights add up to 100 %
        $r = $this->one('npl', $this->npl($this->allScores(3)));

        $this->assertEqualsWithDelta(3.0, array_sum(array_column($r['detail'], 'contribution')), 0.0001);
        $this->assertEqualsWithDelta(0.30, $r['detail']['npl_ratio']['weight'], 0.0001);
        $this->assertSame('BBB', $r['rating']);
    }

    public function test_the_npl_score_is_the_weighted_average_of_the_six_indicators(): void
    {
        // 2×.30 + 3×.20 + 2×.15 + 4×.15 + 3×.10 + 3×.10 = 2.7 → A
        $r = $this->one('npl', $this->npl([
            'npl_ratio' => 2, 'days_past_due' => 3, 'collateral_coverage' => 2,
            'client_concentration' => 4, 'portfolio_vintage' => 3, 'sector_concentration' => 3,
        ]));

        $this->assertSame('A', $r['rating']);
        $this->assertEquals(2, $r['suggested_ecl_min']);
        $this->assertEquals(4, $r['suggested_ecl_max']);
        $this->assertEqualsWithDelta(3.0, $r['weighted_ecl'], 0.0001, 'the middle of the 2-4 % band');
    }

    #[DataProvider('nplBands')]
    public function test_every_npl_score_band_gives_its_rating(float $score, string $rating, float $mid): void
    {
        $r = $this->one('npl', $this->npl($this->allScores($score)));

        $this->assertSame($rating, $r['rating'], "score {$score}");
        $this->assertEqualsWithDelta($mid, $r['weighted_ecl'], 0.0001);
    }

    public static function nplBands(): array
    {
        return [
            'best'        => [1.0, 'AAA', 0.5],
            'two'         => [2.0, 'AA', 1.5],
            'three'       => [3.0, 'BBB', 5.0],
            'half way 3.5'=> [3.5, 'BB', 8.0],
            'four'        => [4.0, 'B', 12.5],
            'four point six'=> [4.6, 'D', 62.5],
            'worst'       => [5.0, 'D', 62.5],
        ];
    }

    public function test_scores_outside_one_to_five_are_held_inside_the_range(): void
    {
        $this->assertSame('AAA', $this->one('npl', $this->npl($this->allScores(0)))['rating'], 'below 1 counts as 1');
        $this->assertSame('D', $this->one('npl', $this->npl($this->allScores(9)))['rating'], 'above 5 counts as 5');
    }

    public function test_an_indicator_left_out_counts_as_the_best_score(): void
    {
        $r = $this->one('npl', ['total_portfolio' => 1000000]);

        $this->assertSame('AAA', $r['rating']);
    }

    // ── Wrong requests ────────────────────────────────────────────────────────

    public function test_a_wrong_model_or_missing_streams_are_refused(): void
    {
        [, , $r1] = $this->calculateWith('magic', [['stream_key' => 'leasing', 'inputs' => []]]);
        $r1->assertStatus(422)->assertJsonValidationErrors('model_type');

        [, , $r2] = $this->calculateWith('ifrs9', []);
        $r2->assertStatus(422)->assertJsonValidationErrors('streams');

        [, , $r3] = $this->calculateWith('ifrs9', [['inputs' => $this->stage(100, 1)]]);
        $r3->assertStatus(422);
    }

    // ── Saving, history, deleting, exporting ──────────────────────────────────

    private function saved(): array
    {
        $company = $this->makeCompany(['product_types' => ['leasing']]);
        $user    = $this->makeUser('manager', $company);
        $response = $this->actingAs($user)->postJson(route('company.credit-rating.save', ['company' => $company->id]), [
            'session_name' => 'Q1 review', 'model_type' => 'ifrs9',
            'streams' => [['stream_key' => 'leasing', 'inputs' => $this->stage(800000, 1, 150000, 10, 50000, 50)]],
        ])->assertOk();

        return [$company, $user, $response];
    }

    public function test_saving_keeps_the_session_with_the_result_of_every_stream(): void
    {
        [$company, , $response] = $this->saved();

        $session = CreditRatingSession::where('company_id', $company->id)->firstOrFail();
        $this->assertSame('Q1 review', $session->session_name);
        $this->assertSame('BBB', $session->overall_rating);
        $this->assertEqualsWithDelta(4.8, $session->overall_ecl, 0.0001);
        $this->assertEqualsWithDelta(1000000, $session->total_portfolio, 0.001);
        $this->assertCount(1, $session->streamResults);
        $this->assertSame('Leasing', $session->streamResults->first()->stream_label);
        $this->assertSame('BBB', $response->json('session.overall_rating'));
    }

    public function test_saving_needs_a_name(): void
    {
        $company = $this->makeCompany(['product_types' => ['leasing']]);

        $this->actingAs($this->makeUser('manager', $company))
            ->postJson(route('company.credit-rating.save', ['company' => $company->id]), ['model_type' => 'ifrs9', 'streams' => [['stream_key' => 'leasing', 'inputs' => $this->stage(1, 1)]]])
            ->assertStatus(422)->assertJsonValidationErrors('session_name');
    }

    public function test_the_page_lists_the_active_streams_and_the_saved_sessions_of_the_company_only(): void
    {
        [$company, $user] = $this->saved();
        $other = $this->makeCompany(['product_types' => ['leasing']]);
        (new CreditRatingSession())->forceFill(['company_id' => $other->id, 'session_name' => 'Not ours', 'model_type' => 'npl', 'overall_rating' => 'A', 'overall_ecl' => 3, 'total_portfolio' => 1, 'created_by' => $user->id])->save();

        $props = $this->props($this->actingAs($user)->get(route('company.credit-rating.index', ['company' => $company->id]))->assertOk());

        $this->assertSame([['key' => 'leasing', 'label' => 'Leasing']], $props['activeStreams']);
        $this->assertSame(['Q1 review'], array_column($props['sessions'], 'session_name'));
    }

    public function test_a_session_can_be_deleted_by_a_manager_but_only_in_its_own_company(): void
    {
        [$company, $user] = $this->saved();
        $session = CreditRatingSession::where('company_id', $company->id)->first();

        $stranger = $this->makeUser('manager', $this->makeCompany());
        $this->actingAs($stranger)->deleteJson(route('company.credit-rating.destroy', ['company' => $stranger->company_id, 'session' => $session->id]))->assertForbidden();
        $this->assertNotNull(CreditRatingSession::find($session->id), 'another company must not delete it');

        $this->actingAs($user)->deleteJson(route('company.credit-rating.destroy', ['company' => $company->id, 'session' => $session->id]))->assertOk();
        $this->assertNull(CreditRatingSession::find($session->id));
        $this->assertSame(0, DB::table('credit_rating_stream_results')->where('session_id', $session->id)->count(), 'its stream results go with it');
    }

    public function test_the_session_can_be_downloaded_as_excel(): void
    {
        [$company, $user] = $this->saved();
        $session = CreditRatingSession::where('company_id', $company->id)->first();

        $response = $this->actingAs($user)->get(route('company.credit-rating.export', ['company' => $company->id, 'session' => $session->id]));

        $response->assertOk();
        $this->assertStringContainsString('spreadsheet', (string) $response->headers->get('content-type'));
    }

    public function test_a_viewer_may_run_the_calculation_but_not_save_or_delete(): void
    {
        $company = $this->makeCompany(['product_types' => ['leasing']]);
        $viewer  = $this->makeUser('viewer', $company);
        $body    = ['model_type' => 'ifrs9', 'streams' => [['stream_key' => 'leasing', 'inputs' => $this->stage(1000, 1)]]];

        $this->actingAs($viewer)->postJson(route('company.credit-rating.calculate', ['company' => $company->id]), $body)->assertOk();
        $this->actingAs($viewer)->postJson(route('company.credit-rating.save', ['company' => $company->id]), $body + ['session_name' => 'x'])->assertForbidden();
        $this->assertSame(0, CreditRatingSession::where('company_id', $company->id)->count());
    }

    public function test_another_company_cannot_use_the_tool_of_this_one(): void
    {
        $company  = $this->makeCompany(['product_types' => ['leasing']]);
        $stranger = $this->makeUser('manager', $this->makeCompany());

        $this->actingAs($stranger)->get(route('company.credit-rating.index', ['company' => $company->id]))->assertForbidden();
    }
}
