<?php

namespace Tests\Feature\Studies;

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
//  Business rules proven here (Vero's rules since phase 4):
//   • Discount = face value × client rate × tenor days ÷ 360, on the FACE value: 1,000,000 × 24 % × 90 ÷ 360 = 60,000;
//     net disbursement = face value − discount = 940,000. The admin fee is 1 % of the face value = 10,000.
//     (It used to be a true discount, 1,000,000 ÷ (1 + 24 % × 90 ÷ 360) = 943,396.23, and the fee 1 % of that.)
//   • The discount fee is a DEFERRED REVENUE LIABILITY earned 30 days a month from the purchase month: 20,000 a month
//     in January, February and March; a 45-day invoice earns 30/45 then 15/45
//   • The portfolio is carried at FACE value (not at what was paid out) and collected ceil(tenor ÷ 30) months after the
//     purchase month: bought in January for 90 days → collected in April (it used to be collected in March)
//   • Bridge funding: bank interest on the whole principal is paid every month, the principal in the collection month
//   • ODA funding: the debt share is drawn on the ODA (the Financial Results' ODA statement charges the interest),
//     no bank loan (tests/Feature/FinancialResults/OdaFundedRowsTest.php)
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
        return self::FACE - $this->fee();                    // 940,000
    }

    private function fee(): float
    {
        return self::FACE * 0.24 * 90 / 360;                 // 60,000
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

    public function test_the_net_disbursement_is_the_face_value_less_the_discount_on_the_face_value(): void
    {
        [, , $study] = $this->calculated();

        $january = $this->res($study->id, '2026-01');

        $this->assertEqualsWithDelta(self::FACE, (float) $january->new_face_value, 0.01);
        $this->assertEqualsWithDelta(940000, (float) $january->new_disbursements, 0.01);         // 1,000,000 − 1,000,000 × 24 % × 90 ÷ 360
    }

    public function test_the_admin_fee_is_charged_once_on_the_face_value(): void
    {
        [, , $study] = $this->calculated();

        $this->assertEqualsWithDelta(10000, (float) $this->res($study->id, '2026-01')->admin_fee_income, 0.01);   // 1 % × 1,000,000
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

    // Phase 4 (Vero's 30-day slices): the last month of a tenor that is not a whole number of 30 days earns only its days.
    // 45 days: discount 1,000,000 × 24 % × 45 ÷ 360 = 30,000 → January 30/45 = 20,000, February 15/45 = 10,000.
    // (It used to be two equal halves of a true discount: 14,563.11 each.)
    public function test_a_45_day_invoice_earns_30_days_then_15_days_of_its_discount(): void
    {
        [, , $study] = $this->calculated(['invoice_tenor_days' => 45]);

        $this->assertEqualsWithDelta(970000, (float) $this->res($study->id, '2026-01')->new_disbursements, 0.01);
        $this->assertEqualsWithDelta(20000, (float) $this->res($study->id, '2026-01')->discount_fee_recognised, 0.01);
        $this->assertEqualsWithDelta(10000, (float) $this->res($study->id, '2026-02')->discount_fee_recognised, 0.01);
        $this->assertEquals(0, $this->res($study->id, '2026-03')->discount_fee_recognised);
        $this->assertEqualsWithDelta(self::FACE, (float) $this->res($study->id, '2026-03')->face_value_collected, 0.01);   // January + ceil(45 ÷ 30) = March
    }

    // The example of the plan: 21,000,000 face value for 270 days at 22 % + 4 % = 26 %, bought in January 2026.
    // Discount 21,000,000 × 26 % × 270 ÷ 360 = 4,095,000 (455,000 a month for 9 months), paid out 16,905,000,
    // admin fee 210,000, collected in October (31 January + 270 days = 28 October).
    public function test_the_plan_example_270_days_at_26_percent(): void
    {
        [, , $study] = $this->calculated(['invoice_tenor_days' => 270, 'spread_rate' => 4, 'face_value_monthly' => [21000000]]);

        $january = $this->res($study->id, '2026-01');
        $this->assertEqualsWithDelta(16905000, (float) $january->new_disbursements, 0.01);
        $this->assertEqualsWithDelta(210000, (float) $january->admin_fee_income, 0.01);
        foreach (['2026-01', '2026-05', '2026-09'] as $month) {
            $this->assertEqualsWithDelta(455000, (float) $this->res($study->id, $month)->discount_fee_recognised, 0.01, $month);
        }
        $this->assertEquals(0, $this->res($study->id, '2026-10')->discount_fee_recognised);
        $this->assertEquals(0, $this->res($study->id, '2026-09')->face_value_collected);
        $this->assertEqualsWithDelta(21000000, (float) $this->res($study->id, '2026-10')->face_value_collected, 0.01);
        $total = DB::table('direct_factoring_projection_results')->where('study_id', $study->id)->sum('discount_fee_recognised');
        $this->assertEqualsWithDelta(4095000, (float) $total, 0.05);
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
            $this->assertEqualsWithDelta(self::FACE, (float) $this->res($study->id, $month)->outstanding_portfolio, 0.01, $month);   // face value, not 940,000
        }
        $this->assertEquals(0, $this->res($study->id, '2026-04')->outstanding_portfolio);
        // bought at the end of January for 90 days: the client pays the face value in April (January + ceil(90 ÷ 30))
        $this->assertEqualsWithDelta(self::FACE, (float) $this->res($study->id, '2026-04')->face_value_collected, 0.01);
        $this->assertEquals(0, $this->res($study->id, '2026-03')->face_value_collected);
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

        $this->assertEqualsWithDelta(932500, (float) $this->res($study->id, '2026-01')->new_disbursements, 0.01);   // 1,000,000 − 1,000,000 × 27 % × 90 ÷ 360
    }

    public function test_a_rate_change_while_the_invoice_is_open_goes_straight_to_profit_in_that_month(): void
    {
        $changes = array_merge([0], array_fill(0, 23, 2));                       // CBE +2 % from February
        [, , $study] = $this->calculated([], ['general_assumptions' => ['cbe_changes' => $changes]]);

        $february = $this->res($study->id, '2026-02');

        $this->assertEqualsWithDelta(0.02 * 60 / 360 * self::FACE, (float) $february->corridor_adjustment, 0.01);   // 2 % × 60 remaining days ÷ 360 × face value
        $this->assertEquals(0, $this->res($study->id, '2026-01')->corridor_adjustment);
        $this->assertEquals(0, $this->res($study->id, '2026-03')->corridor_adjustment);
        $this->assertEqualsWithDelta(940000, (float) $this->res($study->id, '2026-01')->new_disbursements, 0.01);   // what was paid out is locked at the rate of the day
    }

    // ── Calculate: the bank funding ──────────────────────────────────────────

    // Rule changed (fix C1, compared with Vero): nothing of the bridge loan is repaid before the invoice is collected,
    // so the interest runs on the whole principal every month. It used to run on a balance falling by a third a month
    // (the LoanEngine "variable" schedule), although the principal was only repaid at maturity.
    // Phase 4 (Vero's rules): the principal is 940,000 × 80 % = 752,000 and it is repaid in April, the collection month.
    public function test_bridge_funding_charges_bank_interest_on_the_whole_principal_and_repays_it_in_the_collection_month(): void
    {
        [, , $study] = $this->calculated();
        $bank = round($this->net() * 0.8, 2);
        $this->assertEqualsWithDelta(752000, $bank, 0.001);

        $january  = (float) $this->res($study->id, '2026-01')->bank_interest_expense;
        $february = (float) $this->res($study->id, '2026-02')->bank_interest_expense;
        $march    = (float) $this->res($study->id, '2026-03')->bank_interest_expense;
        $this->assertEqualsWithDelta($bank * 0.24 * $this->daysIn(0) / 360, $january, 0.05);    // whole principal, January's days
        $this->assertEqualsWithDelta($bank * 0.24 * $this->daysIn(1) / 360, $february, 0.05);   // still the whole principal in February
        $this->assertEqualsWithDelta($bank * 0.24 * $this->daysIn(2) / 360, $march, 0.05);
        $this->assertEqualsWithDelta(15541.33, $january, 0.01);                                 // 752,000 × 24 % × 31 ÷ 360
        $this->assertEqualsWithDelta($bank * 0.24 * ($this->daysIn(0) + $this->daysIn(1) + $this->daysIn(2)) / 360, $january + $february + $march, 0.1);
        $this->assertEquals(0, $this->res($study->id, '2026-04')->bank_interest_expense, 'repaid at the start of the collection month');
        $this->assertEqualsWithDelta($bank, (float) $this->res($study->id, '2026-04')->bank_principal_repaid, 0.01);
        $this->assertEquals(0, $this->res($study->id, '2026-03')->bank_principal_repaid);
    }

    // Rule changed (phase 4, Vero's rule): the bridge interest is paid every month, so no unpaid interest builds up.
    // It used to accrue (15,541.33 in January, 29,578.66 in February) and be paid with the principal at maturity.
    public function test_bridge_funding_pays_its_interest_every_month_so_nothing_is_left_unpaid(): void
    {
        [, , $study] = $this->calculated();

        foreach (['2026-01', '2026-02', '2026-03', '2026-04'] as $month) {
            $this->assertEqualsWithDelta(0, (float) $this->res($study->id, $month)->bs_accrued_expense, 0.01, $month);
        }
    }

    // Rule changed (phase 4, Vero's rule): the cash goes to the bank every month (the interest) and in the collection
    // month (the principal). It used to be one payment of principal + all the interest in the last month of the invoice.
    public function test_the_cash_paid_to_the_bank_is_the_interest_every_month_and_the_principal_in_the_collection_month(): void
    {
        [, , $study] = $this->calculated();
        $bank = round($this->net() * 0.8, 2);

        // the "deferred_revenue" column of the results table holds the bank cash payment
        foreach (['2026-01', '2026-02', '2026-03'] as $month) {
            $row = $this->res($study->id, $month);
            $this->assertEqualsWithDelta((float) $row->bank_interest_expense, (float) $row->deferred_revenue, 0.01, $month);
        }
        $this->assertEqualsWithDelta($bank, (float) $this->res($study->id, '2026-04')->deferred_revenue, 0.01);       // 752,000
        $this->assertEquals(0, $this->res($study->id, '2026-05')->deferred_revenue);
    }

    // Rule changed (fix A2, compared with Vero): 'overdraft' is the name the table was created with for the page's
    // "ODA Facility" option (the page now sends 'oda'). The debt share, 940,000 × 80 % = 752,000 (phase 4: discount on
    // the face value), is drawn on the ODA in January and the ODA statement of the Financial Results charges its
    // interest, so the row has no bank loan. It used to be a bank loan whose interest was paid every month and whose
    // principal was never repaid.
    public function test_a_row_saved_with_the_old_overdraft_name_draws_on_the_oda_and_has_no_bank_loan(): void
    {
        [, , $study] = $this->calculated(['funding_mode' => 'overdraft']);

        $this->assertEqualsWithDelta($this->net() * 0.8, (float) $this->res($study->id, '2026-01')->new_disbursements_oda, 0.01);
        $this->assertEquals(0, $this->res($study->id, '2026-01')->new_disbursements_bank);
        foreach (['2026-01', '2026-02', '2026-03', '2026-04'] as $month) {
            $row = $this->res($study->id, $month);
            $this->assertEquals(0, $row->bank_interest_expense, $month);
            $this->assertEquals(0, $row->deferred_revenue, $month);                // no cash paid to a bank
            $this->assertEquals(0, $row->bs_accrued_expense, $month);
            $this->assertEquals(0, $row->bank_principal_repaid, $month);
        }
    }

    public function test_a_bridge_row_records_the_bank_share_of_the_disbursement(): void
    {
        [, , $study] = $this->calculated();

        $this->assertEqualsWithDelta($this->net() * 0.8, (float) $this->res($study->id, '2026-01')->new_disbursements_bank, 0.01);   // 752,000
        $this->assertEquals(0, $this->res($study->id, '2026-01')->new_disbursements_oda);
        $this->assertEquals(0, $this->res($study->id, '2026-02')->new_disbursements_bank);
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

        // the discount earned month by month, as Calculate books it: 20,000 in January, February and March
        $this->assertSame(['Jan 2026', 'Feb 2026', 'Mar 2026'], array_column($loan['client_schedule'], 'month_label'));
        $this->assertEquals([20000, 20000, 20000], array_column($loan['client_schedule'], 'recognised'));
        $this->assertEquals([40000, 20000, 0], array_column($loan['client_schedule'], 'deferred_balance'));

        // the bank bridge: interest paid January–March, the 752,000 repaid in April
        $payments = array_values(array_filter($loan['bank_schedule'], fn ($r) => $r['row_type'] === 'payment'));
        $this->assertCount(4, $payments);
        $this->assertEqualsWithDelta(15541.33, $payments[0]['installment'], 0.01);                       // 752,000 × 24 % × 31 ÷ 360
        $this->assertEquals(0, $payments[0]['principal']);
        $this->assertSame('2026-04-30', $payments[3]['date']);
        $this->assertEquals([752000, 752000, 0], [$payments[3]['installment'], $payments[3]['principal'], $payments[3]['interest']]);
        $this->assertEquals(0, $payments[3]['closing_balance']);
    }

    public function test_an_overdraft_report_has_no_bank_schedule(): void
    {
        [, $user, , $url] = $this->calculated(['funding_mode' => 'overdraft']);

        $loan = $this->actingAs($user)->getJson($url . '/report')->assertOk()->json('loans.0');

        $this->assertSame('overdraft', $loan['funding_mode']);
        $this->assertEmpty($loan['bank_schedule']);
        $this->assertEquals(0, $loan['bank_principal']);          // drawn on the ODA, nothing lent by a bank
    }

    public function test_the_oda_panel_shows_the_oda_margin_of_the_general_assumptions(): void
    {
        // the ODA statement charges CBE + this margin; the panel used to show CBE + 5 % whatever was entered
        [, $user, , $url] = $this->setupDf(['general_assumptions' => ['odas_margin' => array_fill(0, 24, 2.5)]]);
        $this->assertEquals(2.5, $this->props($this->actingAs($user)->get($url)->assertOk())['gaOdaRate'][0]);

        [, $user, , $url] = $this->setupDf();
        $this->assertEquals(2.75, $this->props($this->actingAs($user)->get($url)->assertOk())['gaOdaRate'][0]);   // the engine's default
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

    /** Every month of the results page: no revenue, no ECL, no portfolio, and the balance sheet balances. */
    private function assertNothingLeftOnTheStatements($user, $study): void
    {
        $monthly = $this->props($this->actingAs($user)->get($this->studyUrl($study->company_id, $study->id, 'results'))->assertOk())['monthly'];
        foreach ($monthly as $month => $row) {
            $this->assertEqualsWithDelta(0, $row['total_revenue'], 0.001, "revenue of {$month}");
            $this->assertEqualsWithDelta(0, $row['ecl_provision'], 0.001, "ECL of {$month}");
            $this->assertEqualsWithDelta(0, $row['bs_portfolio'], 0.001, "portfolio of {$month}");
            $this->assertEqualsWithDelta(0, $row['bs_check'], 0.05, "balance sheet of {$month}");
        }
    }

    // no row buys invoices any more: the last calculation goes too, as on the Consumer Finance page. It stayed, so the
    // statements kept its discount income, ECL and portfolio.
    public function test_saving_no_rows_or_calculating_without_rows_removes_the_last_calculation(): void
    {
        [, $user, $study, $url] = $this->calculated();
        $this->assertSame(24, DB::table('direct_factoring_projection_results')->where('study_id', $study->id)->count());
        // saving rows keeps the last calculation until Calculate is pressed
        $this->actingAs($user)->post($url, ['rows' => [$this->dfRow()]])->assertRedirect();
        $this->assertSame(24, DB::table('direct_factoring_projection_results')->where('study_id', $study->id)->count());

        $this->actingAs($user)->post($url, ['rows' => []])->assertRedirect();

        $this->assertSame(0, DB::table('direct_factoring_projection_results')->where('study_id', $study->id)->count());
        $this->assertNothingLeftOnTheStatements($user, $study);

        [, $user, $other, $otherUrl] = $this->calculated();
        DB::table('direct_factoring_projection_rows')->where('study_id', $other->id)->delete();

        $this->actingAs($user)->post($otherUrl . '/calculate')->assertSessionHasErrors('rows');

        $this->assertSame(0, DB::table('direct_factoring_projection_results')->where('study_id', $other->id)->count());
        $this->assertNothingLeftOnTheStatements($user, $other);
    }
}
