<?php

namespace Tests\Feature\Tools;

use App\Services\LoanEngine;
use Tests\Concerns\BuildsCompany;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  FinVero NBFS — The standalone tools: Loan Engine, Discount Calculator, Best Product Mix
//  Location: tests/Feature/Tools/StandaloneToolsTest.php
//  Every figure is checked against an independent calculation. Rates are typed as percent
//  on the screens (23 = 23 %).
// ══════════════════════════════════════════════════════════════════
class StandaloneToolsTest extends TestCase
{
    use BuildsCompany;

    private function loan(array $override = []): array
    {
        return array_merge([
            'principal' => 1000000, 'annual_rate' => 23, 'term_months' => 24, 'installment_interval' => 'monthly',
            'schedule_type' => 'normal', 'payment_timing' => 'end', 'disbursement_date' => '2026-01-01',
        ], $override);
    }

    private function mix(array $products, array $override = []): array
    {
        return array_merge([
            'target' => 1000000, 'strategy' => 'score', 'discount_rate' => 0,
            'liquidity_bands' => [['max_tenor' => 12, 'multiplier' => 1], ['max_tenor' => 999, 'multiplier' => 0.8]],
            'products' => $products,
        ], $override);
    }

    private function leasing(string $interval): array
    {
        return ['key' => 'leasing', 'enabled' => true, 'installment_interval' => $interval, 'yield_pct' => 23, 'avg_tenor_months' => 24,
                'ecl_pct' => 1, 'funding_cost_pct' => 20, 'funding_ratio_pct' => 80];
    }

    private function yieldOf(string $interval): float
    {
        $response = $this->actingAs($this->makeUser('analyst'))->postJson('/product-mix/calculate', $this->mix([$this->leasing($interval)]))->assertOk();

        return (float) $response->json('rows.0.effective_yield_pct');
    }

    // ── Loan Engine tool ──────────────────────────────────────────────────────

    public function test_the_tools_need_a_signed_in_user(): void
    {
        foreach (['/loan-engine', '/discount-calculator', '/product-mix'] as $url) {
            $this->get($url)->assertRedirect(route('login'));
        }
        $this->postJson('/loan-engine/calculate', $this->loan())->assertUnauthorized();
    }

    public function test_the_tool_pages_open(): void
    {
        $user = $this->makeUser('viewer');

        foreach (['/loan-engine', '/discount-calculator', '/product-mix'] as $url) {
            $this->actingAs($user)->get($url)->assertOk();
        }
    }

    public function test_the_loan_engine_tool_returns_the_schedule_of_the_loan(): void
    {
        $result = $this->actingAs($this->makeUser('analyst'))->postJson('/loan-engine/calculate', $this->loan())->assertOk()->assertJson(['success' => true]);

        $independent = LoanEngine::generate(array_merge($this->loan(), ['annual_rate' => 0.23]));

        $this->assertCount(25, $result->json('data.schedule'));                         // disbursement + 24 payments
        $this->assertEqualsWithDelta($independent['summary']['total_interest'], $result->json('data.summary.total_interest'), 0.01);
        $this->assertEqualsWithDelta(0.23, $result->json('data.params.annual_rate'), 1e-9);              // typed as 23 %, used as 0.23
        $this->assertEqualsWithDelta(0.0, end($independent['schedule'])['closing_balance'], 0.001);
    }

    public function test_the_loan_engine_tool_handles_a_quarterly_loan(): void
    {
        $result = $this->actingAs($this->makeUser('analyst'))->postJson('/loan-engine/calculate', $this->loan(['term_months' => 12, 'installment_interval' => 'quarterly']))->assertOk();

        $payments = array_filter($result->json('data.schedule'), fn ($r) => $r['row_type'] === 'payment');
        $this->assertCount(4, $payments);
    }

    public function test_the_loan_engine_tool_prices_a_rate_change_and_offers_veros_grace_step_types(): void
    {
        // Round 3 (the user's request: the calculator as Vero's loan services): grace + step-up without capitalisation,
        // a step every quarter and a corridor change in month 8 go through the page as LoanEngine computes them (the
        // engine matches Vero's CalculateFixedLoanAtEndService for every type, VeroLoansParityTest). The page refused
        // the type and the quarterly step (422).
        $params = $this->loan(['schedule_type' => 'step_up_grace_no_cap', 'grace_months' => 3, 'step_pct' => 10, 'step_interval' => 'quarterly',
            'corridor_changes' => [['date' => '2026-01-01', 'corridor_rate' => 20, 'margin' => 3], ['date' => '2026-08-01', 'corridor_rate' => 22, 'margin' => 3]]]);
        $result = $this->actingAs($this->makeUser('analyst'))->postJson('/loan-engine/calculate', $params)->assertOk()->assertJson(['success' => true]);

        $independent = LoanEngine::generate(array_merge($params, ['annual_rate' => 0.23, 'step_pct' => 0.10, 'corridor_changes' => [
            ['date' => '2026-01-01', 'corridor_rate' => 0.20, 'margin' => 0.03], ['date' => '2026-08-01', 'corridor_rate' => 0.22, 'margin' => 0.03]]]));
        $this->assertEquals(array_column($independent['schedule'], 'installment'), array_column($result->json('data.schedule'), 'installment'));
        $payments = array_values(array_filter($result->json('data.schedule'), fn ($r) => $r['row_type'] === 'payment'));
        $this->assertEqualsWithDelta($payments[0]['interest'], $payments[0]['installment'], 0.01, 'the grace interest is paid');
        $this->assertGreaterThan($payments[3]['installment'], $payments[6]['installment'], 'the installment steps up');
        $this->assertSame(0.0, (float) end($payments)['closing_balance']);
    }

    public function test_the_loan_engine_tool_rejects_impossible_inputs(): void
    {
        $user = $this->makeUser('analyst');

        $this->actingAs($user)->postJson('/loan-engine/calculate', ['principal' => -5])->assertStatus(422);
        $this->actingAs($user)->postJson('/loan-engine/calculate', $this->loan(['schedule_type' => 'magic']))->assertStatus(422);
        $this->actingAs($user)->postJson('/loan-engine/calculate', $this->loan(['term_months' => 0]))->assertStatus(422);
    }

    public function test_the_loan_engine_schedule_can_be_downloaded_as_excel(): void
    {
        $response = $this->actingAs($this->makeUser('analyst'))->post('/loan-engine/export', $this->loan(['term_months' => 12]))->assertOk();

        $this->assertStringContainsString('spreadsheetml', $response->headers->get('content-type'));
    }

    // ── Discount Calculator ───────────────────────────────────────────────────

    private function discount(array $override = []): \Illuminate\Testing\TestResponse
    {
        return $this->actingAs($this->makeUser('analyst'))->postJson('/discount-calculator/calculate', array_merge([
            'face_value' => 1000000, 'tenor_days' => 90, 'cbe_rate' => 22, 'spread_rate' => 2,
            'disbursement_date' => '2026-01-15', 'funding_mode' => 'self',
        ], $override));
    }

    public function test_the_net_disbursement_is_the_face_value_discounted_at_the_client_rate(): void
    {
        $invoice = $this->discount()->assertOk()->json('invoice');

        $expected = 1000000 / (1 + 0.24 * 90 / 360);                                    // CBE 22 % + spread 2 %, 90 days on a 360 basis
        $this->assertEqualsWithDelta($expected, $invoice['net_disbursement'], 0.01);
        $this->assertEqualsWithDelta(1000000 - $expected, $invoice['discount_fee'], 0.01);
        $this->assertEqualsWithDelta(943396.23, $invoice['net_disbursement'], 0.01);
        $this->assertEquals(24.0, $invoice['client_rate_pct']);
        $this->assertSame(3, $invoice['term_months']);
        $this->assertSame('01 Apr 2026', $invoice['maturity_date']);
    }

    public function test_the_discount_fee_is_recognised_in_equal_monthly_slices_until_it_is_all_earned(): void
    {
        $response = $this->discount()->assertOk();
        $schedule = $response->json('deferred_schedule');
        $fee      = $response->json('invoice.discount_fee');

        $this->assertCount(3, $schedule);
        $this->assertEqualsWithDelta($fee, array_sum(array_column($schedule, 'recognised')), 0.05);
        $this->assertEqualsWithDelta(18867.92, $schedule[0]['recognised'], 0.01);
        $this->assertEqualsWithDelta(0.0, end($schedule)['deferred_balance'], 0.05);                   // nothing left deferred at maturity
        $this->assertGreaterThan($schedule[1]['deferred_balance'], $schedule[0]['deferred_balance']);
    }

    public function test_with_self_funding_there_is_no_bank_interest(): void
    {
        $funding = $this->discount()->json('funding');

        $this->assertSame('self', $funding['mode']);
        $this->assertEquals(0, $funding['total_bank_interest']);
        $this->assertEqualsWithDelta(56603.77, $funding['net_income'], 0.01);                          // the whole discount fee
    }

    public function test_bank_funding_costs_interest_and_lowers_the_net_income(): void
    {
        $self = $this->discount()->json('funding.net_income');

        foreach (['bridge', 'overdraft'] as $mode) {
            $funding = $this->discount(['funding_mode' => $mode, 'loans_pct' => 80, 'bank_margin' => 2])->assertOk()->json('funding');

            $this->assertGreaterThan(0, $funding['total_bank_interest'], $mode);
            $this->assertEqualsWithDelta($self - $funding['total_bank_interest'], $funding['net_income'], 0.05, $mode);
            $this->assertEqualsWithDelta(0.8 * 943396.23, $funding['bank_principal'], 0.05, $mode);       // 80 % of the cash paid to the client
        }
    }

    public function test_the_discount_calculator_checks_its_inputs(): void
    {
        $this->discount(['tenor_days' => 0])->assertStatus(422);
        $this->discount(['funding_mode' => 'magic'])->assertStatus(422);
        $this->discount(['face_value' => 0])->assertStatus(422);
        $this->discount(['loans_pct' => 150])->assertStatus(422);
    }

    // ── Best Product Mix ──────────────────────────────────────────────────────

    public function test_the_effective_yield_of_a_monthly_loan_is_its_total_interest_over_principal_and_years(): void
    {
        $interest = LoanEngine::generate($this->loan(['annual_rate' => 0.23]))['summary']['total_interest'];

        $this->assertEqualsWithDelta($interest / 1000000 / 2 * 100, $this->yieldOf('monthly'), 0.001);   // 13.0064 %
    }

    public function test_a_quarterly_or_semi_annual_loan_has_the_effective_yield_of_its_own_interest(): void
    {
        foreach (['quarterly' => 13.946, 'semi_annual' => 15.346] as $interval => $expected) {
            $interest = LoanEngine::generate($this->loan(['annual_rate' => 0.23, 'installment_interval' => $interval]))['summary']['total_interest'];

            $this->assertEqualsWithDelta($interest / 1000000 / 2 * 100, $this->yieldOf($interval), 0.001, $interval);
            $this->assertEqualsWithDelta($expected, $this->yieldOf($interval), 0.001, $interval);
        }
    }

    public function test_a_less_frequent_payer_never_scores_below_a_monthly_payer_with_the_same_terms(): void
    {
        $monthly = $this->yieldOf('monthly');

        $this->assertGreaterThanOrEqual($monthly, $this->yieldOf('quarterly'));
        $this->assertGreaterThanOrEqual($this->yieldOf('quarterly'), $this->yieldOf('semi_annual'));      // the less often it pays, the more interest it earns
    }

    public function test_the_score_is_the_net_spread_times_the_liquidity_multiplier(): void
    {
        $row = $this->actingAs($this->makeUser('analyst'))->postJson('/product-mix/calculate', $this->mix([$this->leasing('monthly')]))->assertOk()->json('rows.0');

        $this->assertEqualsWithDelta($row['effective_yield_pct'] - 1 - 20 * 0.8, $row['net_spread'], 0.001);   // yield − ECL − funding cost × funding ratio
        $this->assertEquals(0.8, $row['liquidity_multiplier']);                                              // 24 months falls in the 12–999 band
        $this->assertEqualsWithDelta($row['net_spread'] * 0.8, $row['final_score'], 0.001);
    }

    public function test_a_short_product_gets_the_better_liquidity_multiplier(): void
    {
        $short = array_merge($this->leasing('monthly'), ['avg_tenor_months' => 6]);

        $row = $this->actingAs($this->makeUser('analyst'))->postJson('/product-mix/calculate', $this->mix([$short]))->assertOk()->json('rows.0');

        $this->assertEquals(1.0, $row['liquidity_multiplier']);
    }

    public function test_the_mix_needs_at_least_one_product_and_floors_that_can_be_met(): void
    {
        $user = $this->makeUser('analyst');
        $off  = array_merge($this->leasing('monthly'), ['enabled' => false]);

        $this->actingAs($user)->postJson('/product-mix/calculate', $this->mix([$off]))->assertStatus(422);

        $a = array_merge($this->leasing('monthly'), ['min_pct' => 70]);
        $b = array_merge($this->leasing('monthly'), ['key' => 'consumer_finance', 'min_pct' => 50]);
        $this->actingAs($user)->postJson('/product-mix/calculate', $this->mix([$a, $b]))->assertStatus(422);     // floors add up to 120 %
    }

    public function test_the_whole_target_is_shared_between_the_enabled_products(): void
    {
        $a = $this->leasing('monthly');
        $b = array_merge($this->leasing('monthly'), ['key' => 'consumer_finance', 'avg_tenor_months' => 12]);

        $rows = $this->actingAs($this->makeUser('analyst'))->postJson('/product-mix/calculate', $this->mix([$a, $b]))->assertOk()->json('rows');

        $this->assertCount(2, $rows);
        $this->assertEqualsWithDelta(1000000, array_sum(array_column($rows, 'new_disbursement')), 1);
    }
}
