<?php

namespace Tests\Feature\Studies;

use App\Services\LoanEngine;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ActsOnStudies;
use Tests\Concerns\BuildsCompany;
use Tests\Concerns\BuildsStreamPages;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  FinVero NBFS — The Direct Factoring page (Save, Calculate, report)
//  Location: tests/Feature/Studies/DirectFactoringPageTest.php
//
//  Example used everywhere: invoices of 1,000,000 face value bought in January 2026, 90 days,
//  CBE 22 % + client spread 2 % = 24 %, bank funds 80 % of what is paid out.
//
//  Business rules proven here (from the project reference):
//   • Net disbursement = face value ÷ (1 + client rate × tenor days ÷ 360)
//   • The discount fee is a DEFERRED REVENUE LIABILITY that counts down to zero at maturity
//   • The portfolio is carried at FACE value (not at what was paid out)
//   • Bridge funding: bank interest accrues monthly and is paid with the principal at maturity
//   • Overdraft funding: bank interest is paid every month, nothing accrues
// ══════════════════════════════════════════════════════════════════
class DirectFactoringPageTest extends TestCase
{
    use ActsOnStudies;
    use BuildsCompany;
    use BuildsStreamPages;

    private const FACE = 1000000;

    private function setupDf(array $studyOverride = []): array
    {
        return $this->streamSetup('direct_factoring', 'sales/direct-factoring', $studyOverride);
    }

    private function dfRow(array $override = []): array
    {
        return array_merge([
            'investing_category' => 'Client A',
            'funding_mode'       => 'bridge',
            'invoice_tenor_days' => 90,
            'spread_rate'        => 2,
            'face_value_monthly' => [self::FACE],
        ], $override);
    }

    /** Saves one row and presses Calculate. */
    private function calculated(array $rowOverride = [], array $studyOverride = []): array
    {
        [$company, $user, $study, $url] = $this->setupDf($studyOverride);
        $this->actingAs($user)->post($url, ['rows' => [$this->dfRow($rowOverride)]])->assertRedirect();
        $this->actingAs($user)->post($url . '/calculate')->assertRedirect();

        return [$company, $user, $study, $url];
    }

    private function net(): float
    {
        return self::FACE / (1 + 0.24 * 90 / 360);          // 943,396.23
    }

    private function fee(): float
    {
        return self::FACE - $this->net();                    // 56,603.77
    }

    private function res(int $studyId, string $month): object
    {
        return $this->resultRow('direct_factoring_projection_results', $studyId, $month);
    }

    // ── The page and Save ────────────────────────────────────────────────────

    public function test_the_page_opens_with_what_it_needs(): void
    {
        [, $user, , $url] = $this->setupDf();

        $response = $this->actingAs($user)->get($url)->assertOk();
        $props    = $this->props($response);

        $this->assertSame('FinancialStudies/Sales/DirectFactoringProjection', $this->pageName($response));
        foreach (['company', 'study', 'sectionStatuses', 'savedRows', 'savedResults', 'cbeCorridor', 'cbeChanges', 'gaMarginDF'] as $key) {
            $this->assertArrayHasKey($key, $props);
        }
        $this->assertCount(24, $props['cbeCorridor']);
    }

    public function test_saving_stores_the_row_with_a_value_for_every_month_and_the_default_rates(): void
    {
        [, $user, $study, $url] = $this->setupDf();

        $this->actingAs($user)->post($url, ['rows' => [$this->dfRow(['invoice_tenor_days' => 120, 'spread_rate' => 3.5])]])->assertRedirect();

        $row = DB::table('direct_factoring_projection_rows')->where('study_id', $study->id)->first();
        $this->assertSame('Client A', $row->investing_category);
        $this->assertSame('bridge', $row->funding_mode);
        $this->assertSame(120, (int) $row->invoice_tenor_days);
        $this->assertEquals(3.5, $row->spread_rate);
        $faces = json_decode($row->face_value_monthly, true);
        $this->assertCount(24, $faces);                                  // 2 years × 12 months
        $this->assertEquals(self::FACE, $faces[0]);
        $this->assertEquals(0, $faces[1]);
        $this->assertEquals(1, json_decode($row->admin_fee_monthly, true)[0]);     // admin fee 1 %
        $this->assertEquals(1, json_decode($row->ecl_rate_monthly, true)[0]);      // ECL 1 %
        $this->assertEquals(20, json_decode($row->funding_equity_pct, true)[0]);   // 20 % equity
        $this->assertEquals(80, json_decode($row->funding_loans_pct, true)[0]);    // 80 % bank
    }

    public function test_saving_again_replaces_the_old_rows(): void
    {
        [, $user, $study, $url] = $this->setupDf();
        $this->actingAs($user)->post($url, ['rows' => [$this->dfRow(), $this->dfRow(['investing_category' => 'Client B'])]]);
        $this->assertSame(2, DB::table('direct_factoring_projection_rows')->where('study_id', $study->id)->count());

        $this->actingAs($user)->post($url, ['rows' => [$this->dfRow(['investing_category' => 'Client C'])]]);

        $this->assertSame(['Client C'], DB::table('direct_factoring_projection_rows')->where('study_id', $study->id)->pluck('investing_category')->all());
    }

    public function test_calculating_without_saved_rows_asks_to_save_first(): void
    {
        [, $user, $study, $url] = $this->setupDf();

        $this->actingAs($user)->post($url . '/calculate')->assertSessionHasErrors('rows');

        $this->assertSame(0, DB::table('direct_factoring_projection_results')->where('study_id', $study->id)->count());
    }

    // ── Calculate: the discount and the portfolio ────────────────────────────

    public function test_calculating_stores_one_result_row_per_study_month(): void
    {
        [, , $study] = $this->calculated();

        $months = DB::table('direct_factoring_projection_results')->where('study_id', $study->id)->orderBy('month')->pluck('month')->map(fn ($m) => substr($m, 0, 7))->all();
        $this->assertCount(24, $months);
        $this->assertSame('2026-01', $months[0]);
        $this->assertSame('2027-12', $months[23]);
    }

    public function test_the_net_disbursement_is_the_face_value_discounted_at_the_client_rate(): void
    {
        [, , $study] = $this->calculated();

        $january = $this->res($study->id, '2026-01');

        $this->assertEqualsWithDelta(self::FACE, (float) $january->new_face_value, 0.01);
        $this->assertEqualsWithDelta(943396.23, (float) $january->new_disbursements, 0.01);      // 1,000,000 ÷ (1 + 24 % × 90 ÷ 360)
    }

    public function test_the_admin_fee_is_charged_once_on_what_is_paid_out(): void
    {
        [, , $study] = $this->calculated();

        $this->assertEqualsWithDelta($this->net() * 0.01, (float) $this->res($study->id, '2026-01')->admin_fee_income, 0.01);
        $this->assertEquals(0, $this->res($study->id, '2026-02')->admin_fee_income);
        $this->assertEquals(0, $this->res($study->id, '2026-03')->admin_fee_income);
    }

    public function test_the_discount_fee_is_earned_in_three_equal_slices_over_the_ninety_days(): void
    {
        [, , $study] = $this->calculated();

        foreach (['2026-01', '2026-02', '2026-03'] as $month) {
            $this->assertEqualsWithDelta($this->fee() / 3, (float) $this->res($study->id, $month)->discount_fee_recognised, 0.01, $month);
        }
        $this->assertEquals(0, $this->res($study->id, '2026-04')->discount_fee_recognised);
        $total = DB::table('direct_factoring_projection_results')->where('study_id', $study->id)->sum('discount_fee_recognised');
        $this->assertEqualsWithDelta($this->fee(), (float) $total, 0.05);                       // the whole fee is earned, no more, no less
    }

    public function test_the_discount_fee_is_a_deferred_revenue_liability_that_counts_down_to_zero(): void
    {
        [, , $study] = $this->calculated();

        // bs_accrued_revenue of Direct Factoring holds the DEFERRED REVENUE liability (not an accrued-revenue asset)
        $this->assertEqualsWithDelta($this->fee() * 2 / 3, (float) $this->res($study->id, '2026-01')->bs_accrued_revenue, 0.01);
        $this->assertEqualsWithDelta($this->fee() / 3, (float) $this->res($study->id, '2026-02')->bs_accrued_revenue, 0.01);
        $this->assertEqualsWithDelta(0, (float) $this->res($study->id, '2026-03')->bs_accrued_revenue, 0.01);
        $this->assertEqualsWithDelta(0, (float) $this->res($study->id, '2026-04')->bs_accrued_revenue, 0.01);
    }

    public function test_the_portfolio_is_carried_at_face_value_until_the_invoices_are_paid(): void
    {
        [, , $study] = $this->calculated();

        foreach (['2026-01', '2026-02', '2026-03'] as $month) {
            $this->assertEqualsWithDelta(self::FACE, (float) $this->res($study->id, $month)->outstanding_portfolio, 0.01, $month);   // face value, not 943,396
        }
        $this->assertEquals(0, $this->res($study->id, '2026-04')->outstanding_portfolio);
        $this->assertEqualsWithDelta(self::FACE, (float) $this->res($study->id, '2026-03')->face_value_collected, 0.01);              // the client pays the face value at maturity
        $this->assertEquals(0, $this->res($study->id, '2026-02')->face_value_collected);
    }

    public function test_the_credit_loss_reserve_is_one_percent_of_the_face_value_and_is_released_at_the_end(): void
    {
        [, , $study] = $this->calculated();

        $this->assertEqualsWithDelta(10000, (float) $this->res($study->id, '2026-01')->ecl_provision, 0.01);     // 1 % of the face value
        $this->assertEquals(0, $this->res($study->id, '2026-02')->ecl_provision);
        $this->assertEquals(0, $this->res($study->id, '2026-03')->ecl_provision);
        $this->assertEqualsWithDelta(-10000, (float) $this->res($study->id, '2026-04')->ecl_provision, 0.01);    // the reserve is released
    }

    public function test_active_contracts_are_counted_while_the_invoice_is_open(): void
    {
        [, , $study] = $this->calculated();

        $this->assertSame(1, (int) $this->res($study->id, '2026-01')->active_contracts);
        $this->assertSame(1, (int) $this->res($study->id, '2026-03')->active_contracts);
        $this->assertSame(0, (int) $this->res($study->id, '2026-04')->active_contracts);
    }

    public function test_a_longer_tenor_means_a_bigger_discount(): void
    {
        [, , $short] = $this->calculated(['invoice_tenor_days' => 60]);
        [, , $long]  = $this->calculated(['invoice_tenor_days' => 120]);

        $this->assertGreaterThan(
            self::FACE - (float) $this->res($short->id, '2026-01')->new_disbursements,
            self::FACE - (float) $this->res($long->id, '2026-01')->new_disbursements
        );
    }

    public function test_the_general_assumptions_change_the_client_rate(): void
    {
        [, , $study] = $this->calculated([], ['general_assumptions' => ['cbe_corridor' => array_fill(0, 24, 25)]]);   // CBE 25 %

        $this->assertEqualsWithDelta(self::FACE / (1 + 0.27 * 90 / 360), (float) $this->res($study->id, '2026-01')->new_disbursements, 0.01);
    }

    public function test_a_rate_change_while_the_invoice_is_open_goes_straight_to_profit_in_that_month(): void
    {
        $changes = array_merge([0], array_fill(0, 23, 2));                       // CBE +2 % from February
        [, , $study] = $this->calculated([], ['general_assumptions' => ['cbe_changes' => $changes]]);

        $february = $this->res($study->id, '2026-02');

        $this->assertEqualsWithDelta(0.02 * 60 / 360 * self::FACE, (float) $february->corridor_adjustment, 0.01);   // 2 % × 60 remaining days ÷ 360 × face value
        $this->assertEquals(0, $this->res($study->id, '2026-01')->corridor_adjustment);
        $this->assertEquals(0, $this->res($study->id, '2026-03')->corridor_adjustment);
        $this->assertEqualsWithDelta(943396.23, (float) $this->res($study->id, '2026-01')->new_disbursements, 0.01);   // what was paid out is locked at the rate of the day
    }

    // ── Calculate: the bank funding ──────────────────────────────────────────

    public function test_bridge_funding_accrues_bank_interest_and_pays_everything_at_maturity(): void
    {
        [, , $study] = $this->calculated();
        $bank = round($this->net() * 0.8, 2);

        $schedule = LoanEngine::generate([
            'principal' => $bank, 'annual_rate' => 0.24, 'term_months' => 3, 'disbursement_date' => '2026-01-01',
            'payment_timing' => 'end', 'installment_interval' => 'monthly', 'schedule_type' => 'variable',
        ]);
        $interest = [0, 1, 2];
        $expected = array_sum(array_map(fn ($i) => $this->res($study->id, ['2026-01', '2026-02', '2026-03'][$i])->bank_interest_expense, $interest));

        $this->assertEqualsWithDelta($schedule['summary']['total_interest'], (float) $expected, 0.1);   // same total as the bank loan schedule

        $january  = (float) $this->res($study->id, '2026-01')->bank_interest_expense;
        $february = (float) $this->res($study->id, '2026-02')->bank_interest_expense;
        $this->assertEqualsWithDelta($bank * 0.24 * $this->daysIn(0) / 360, $january, 0.05);             // full balance, actual days of January
        $this->assertEqualsWithDelta($bank * (2 / 3) * 0.24 * $this->daysIn(1) / 360, $february, 0.05);   // two thirds of it left in February
        $this->assertEqualsWithDelta($bank, (float) $this->res($study->id, '2026-03')->bank_principal_repaid, 0.01);
        $this->assertEquals(0, $this->res($study->id, '2026-02')->bank_principal_repaid);
    }

    public function test_bridge_funding_builds_an_unpaid_interest_balance_that_clears_at_maturity(): void
    {
        [, , $study] = $this->calculated();

        $january  = (float) $this->res($study->id, '2026-01')->bank_interest_expense;
        $february = (float) $this->res($study->id, '2026-02')->bank_interest_expense;

        $this->assertEqualsWithDelta($january, (float) $this->res($study->id, '2026-01')->bs_accrued_expense, 0.01);
        $this->assertEqualsWithDelta($january + $february, (float) $this->res($study->id, '2026-02')->bs_accrued_expense, 0.01);
        $this->assertEqualsWithDelta(0, (float) $this->res($study->id, '2026-03')->bs_accrued_expense, 0.01);        // paid with the principal
    }

    public function test_the_cash_paid_to_the_bank_at_maturity_is_the_principal_plus_all_the_interest(): void
    {
        [, , $study] = $this->calculated();
        $bank     = round($this->net() * 0.8, 2);
        $interest = 0.0;
        foreach (['2026-01', '2026-02', '2026-03'] as $month) {
            $interest += (float) $this->res($study->id, $month)->bank_interest_expense;
        }

        // the "deferred_revenue" column of the results table holds the bank cash payment
        $this->assertEqualsWithDelta($bank + $interest, (float) $this->res($study->id, '2026-03')->deferred_revenue, 0.05);
        $this->assertEquals(0, $this->res($study->id, '2026-01')->deferred_revenue);
    }

    public function test_overdraft_funding_pays_the_bank_interest_every_month_and_accrues_nothing(): void
    {
        [, , $study] = $this->calculated(['funding_mode' => 'overdraft']);
        $bank = $this->net() * 0.8;

        foreach (['2026-01' => 0, '2026-02' => 1, '2026-03' => 2] as $month => $index) {
            $row = $this->res($study->id, $month);
            $this->assertEqualsWithDelta($bank * 0.24 * $this->daysIn($index) / 360, (float) $row->bank_interest_expense, 0.05, $month);   // the whole balance every month
            $this->assertEqualsWithDelta($row->bank_interest_expense, (float) $row->deferred_revenue, 0.01, $month);                          // paid in cash the same month
            $this->assertEquals(0, $row->bs_accrued_expense, $month);                                                                         // nothing builds up
            $this->assertEquals(0, $row->bank_principal_repaid, $month);                                                                      // overdraft principal is not scheduled
        }
    }

    public function test_with_no_bank_share_there_is_no_bank_interest(): void
    {
        [, , $study] = $this->calculated(['funding_loans_pct' => array_fill(0, 24, 0)]);

        foreach (['2026-01', '2026-02', '2026-03'] as $month) {
            $this->assertEquals(0, $this->res($study->id, $month)->bank_interest_expense, $month);
        }
    }

    // ── Several invoices, status dots, safety ────────────────────────────────

    public function test_two_batches_in_different_months_are_each_earned_over_their_own_ninety_days(): void
    {
        [, , $study] = $this->calculated(['face_value_monthly' => [self::FACE, self::FACE]]);

        $this->assertEqualsWithDelta(2 * self::FACE, (float) $this->res($study->id, '2026-02')->outstanding_portfolio, 0.01);   // both open in February
        $this->assertEqualsWithDelta(self::FACE, (float) $this->res($study->id, '2026-04')->outstanding_portfolio, 0.01);       // only the second one in April
        $this->assertEqualsWithDelta($this->fee() / 3 * 2, (float) $this->res($study->id, '2026-02')->discount_fee_recognised, 0.02);
        $this->assertEqualsWithDelta(0, (float) $this->res($study->id, '2026-05')->bs_accrued_revenue, 0.01);
    }

    public function test_an_invoice_that_matures_after_the_study_ends_is_still_open_at_the_end(): void
    {
        [, , $study] = $this->calculated(['face_value_monthly' => array_merge(array_fill(0, 23, 0), [self::FACE])]);   // bought in December 2027

        $december = $this->res($study->id, '2027-12');

        $this->assertEqualsWithDelta(self::FACE, (float) $december->outstanding_portfolio, 0.01);
        $this->assertEqualsWithDelta(0, (float) $december->face_value_collected, 0.01);                                  // not collected inside the study
        $this->assertEqualsWithDelta($this->fee() * 2 / 3, (float) $december->bs_accrued_revenue, 0.01);               // two thirds of the fee still to earn
    }

    public function test_calculating_twice_does_not_double_the_results(): void
    {
        [, $user, $study, $url] = $this->calculated();

        $this->actingAs($user)->post($url . '/calculate');

        $this->assertSame(24, DB::table('direct_factoring_projection_results')->where('study_id', $study->id)->count());
        $this->assertEqualsWithDelta(self::FACE, (float) $this->res($study->id, '2026-01')->new_face_value, 0.01);
    }

    public function test_the_section_walks_through_saved_calculated_and_stale(): void
    {
        [, $user, $study, $url] = $this->setupDf();
        $this->assertSame(['is_saved' => false, 'is_calculated' => false, 'needs_recalculation' => false], $this->sectionFlags($study->id, 'direct_factoring'));

        $this->actingAs($user)->post($url, ['rows' => [$this->dfRow()]]);
        $this->assertSame(['is_saved' => true, 'is_calculated' => false, 'needs_recalculation' => false], $this->sectionFlags($study->id, 'direct_factoring'));

        $this->actingAs($user)->post($url . '/calculate');
        $this->assertSame(['is_saved' => true, 'is_calculated' => true, 'needs_recalculation' => false], $this->sectionFlags($study->id, 'direct_factoring'));

        $this->actingAs($user)->post($url, ['rows' => [$this->dfRow(['invoice_tenor_days' => 60])]]);
        $this->assertTrue($this->sectionFlags($study->id, 'direct_factoring')['needs_recalculation']);
    }

    public function test_the_loan_report_shows_the_client_discount_and_the_bank_bridge_loan(): void
    {
        [, $user, , $url] = $this->calculated();

        $loan = $this->actingAs($user)->getJson($url . '/report')->assertOk()->json('loans.0');

        $this->assertSame('Client A', $loan['client_name']);
        $this->assertSame('bridge', $loan['funding_mode']);
        $this->assertEquals(3, $loan['term_months']);
        $this->assertEquals(1000000.0, $loan['client_face_value']);
        $this->assertEqualsWithDelta($this->net(), $loan['client_net_disb'], 0.01);
        $this->assertEqualsWithDelta($this->fee(), $loan['client_discount_fee'], 0.01);
        $this->assertEqualsWithDelta(24.0, $loan['client_rate_pct'], 0.0001);
        $this->assertEqualsWithDelta(80.0, $loan['bank_loans_pct'], 0.0001);
        $this->assertEqualsWithDelta(round($this->net() * 0.8, 2), $loan['bank_principal'], 0.01);
        $this->assertEqualsWithDelta(24.0, $loan['bank_rate_pct'], 0.0001);                              // CBE 22 % + bank margin 2 %
        $this->assertNotEmpty($loan['bank_schedule']);
    }

    public function test_an_overdraft_report_has_no_bank_schedule(): void
    {
        [, $user, , $url] = $this->calculated(['funding_mode' => 'overdraft']);

        $loan = $this->actingAs($user)->getJson($url . '/report')->assertOk()->json('loans.0');

        $this->assertSame('overdraft', $loan['funding_mode']);
        $this->assertEmpty($loan['bank_schedule']);
    }

    public function test_the_report_can_be_downloaded_as_excel(): void
    {
        [, $user, , $url] = $this->calculated();

        $response = $this->actingAs($user)->get($url . '/report/export')->assertOk();

        $this->assertStringContainsString('spreadsheetml', $response->headers->get('content-type'));
        $this->assertStringContainsString('.xlsx', $response->headers->get('content-disposition'));
    }

    public function test_a_user_of_another_company_cannot_use_this_study(): void
    {
        [, , $study, $url] = $this->calculated();
        $stranger = $this->makeUser('manager');

        $this->assertContains($this->actingAs($stranger)->get($url)->getStatusCode(), [403, 404]);
        $this->assertContains($this->actingAs($stranger)->post($url, ['rows' => [$this->dfRow(['investing_category' => 'Hacked'])]])->getStatusCode(), [403, 404]);
        $this->assertSame(['Client A'], DB::table('direct_factoring_projection_rows')->where('study_id', $study->id)->pluck('investing_category')->all());
    }
}
