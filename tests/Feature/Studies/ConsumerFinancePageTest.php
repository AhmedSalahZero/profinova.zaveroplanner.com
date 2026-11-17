<?php

namespace Tests\Feature\Studies;

use App\Http\Controllers\ConsumerFinanceProjectionController;
use App\Services\LoanEngine;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ActsOnStudies;
use Tests\Concerns\BuildsCompany;
use Tests\Concerns\BuildsStreamPages;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  FinVero NBFS — The Consumer Finance page (Save, Calculate, report)
//  Location: tests/Feature/Studies/ConsumerFinancePageTest.php
//
//  Example used everywhere: 1,000,000 disbursed in January 2026, flat rate 24 % a year,
//  24 months, CBE 22 % + bank margin 3 % = 25 % for the bank, bank funds 80 %, admin fee 1 %, ECL 1 %.
//
//  Business rules proven here:
//   • The client pays a FLAT rate, converted to the equivalent decreasing rate and fixed at origination
//     (a later CBE change does NOT touch the client loan)
//   • The bank loan follows CBE + the consumer bank margin and DOES follow corridor changes
//   • Admin fee is charged once at disbursement on the amount lent
//   • ECL reserve = ECL rate × the outstanding portfolio (stock); the provision is the monthly change
//   • The monthly results table uses a 0-based month number (0 = January 2026)
// ══════════════════════════════════════════════════════════════════
class ConsumerFinancePageTest extends TestCase
{
    use ActsOnStudies;
    use BuildsCompany;
    use BuildsStreamPages;

    private function setupCf(array $studyOverride = []): array
    {
        return $this->streamSetup('consumer_finance', 'sales/consumer-finance', $studyOverride);
    }

    private function filled(float|int $value, int $count = 24): array
    {
        return array_fill(0, $count, $value);
    }

    /** Amounts for the months given ([0 => 1,000,000]) padded with zeros to 24 months. */
    private function amounts(array $byMonth, int $count = 24): array
    {
        $out = array_fill(0, $count, 0);
        foreach ($byMonth as $i => $v) {
            $out[$i] = $v;
        }

        return $out;
    }

    private function cfRow(array $override = []): array
    {
        return array_merge([
            'product_name'       => 'Personal Loan',
            'flat_rate_monthly'  => $this->filled(24),
            'tenor_months'       => 24,
            'grace_months'       => 0,
            'portfolio_by_year'  => $this->amounts([0 => 1000000]),
            'admin_fee_monthly'  => $this->filled(1),
            'ecl_rate_monthly'   => $this->filled(1),
            'funding_equity_pct' => $this->filled(20),
            'funding_loans_pct'  => $this->filled(80),
            'funding_loans_rate' => $this->filled(25),
            'funding_oda_pct'    => $this->filled(0),
            'funding_oda_rate'   => $this->filled(5),
        ], $override);
    }

    private function calculated(array $rowOverride = [], array $studyOverride = []): array
    {
        [$company, $user, $study, $url] = $this->setupCf($studyOverride);
        $this->actingAs($user)->post($url, ['rows' => [$this->cfRow($rowOverride)]])->assertRedirect();
        $this->actingAs($user)->post($url . '/calculate')->assertRedirect();

        return [$company, $user, $study, $url];
    }

    /** One stored result row. This table numbers its months 0, 1, 2 … (0 = January 2026). */
    private function res(int $studyId, int $monthIndex): object
    {
        $row = DB::table('consumer_finance_projection_results')->where('study_id', $studyId)->where('month', $monthIndex)->first();
        $this->assertNotNull($row, "no result row for month {$monthIndex}");

        return $row;
    }

    private function total(string $column, int $studyId): float
    {
        return (float) DB::table('consumer_finance_projection_results')->where('study_id', $studyId)->sum($column);
    }

    /** The month number (0 = Jan 2026) of a schedule row date. */
    private function idx(string $date): int
    {
        return (((int) substr($date, 0, 4)) - 2026) * 12 + ((int) substr($date, 5, 2)) - 1;
    }

    /** The client loan: the flat rate converted to a decreasing rate, no corridor effect. */
    private function client(float $principal = 1000000, float $flat = 24, int $tenor = 24, int $grace = 0, string $disbursement = '2026-01-01'): array
    {
        return LoanEngine::generate([
            'principal' => $principal, 'annual_rate' => ConsumerFinanceProjectionController::flatToDecreasing($flat, max(1, $tenor - $grace)),
            'term_months' => $tenor, 'grace_months' => $grace, 'disbursement_date' => $disbursement,
            'schedule_type' => 'normal', 'payment_timing' => 'end', 'installment_interval' => 'monthly',
            'step_pct' => 0, 'step_interval' => 'annual', 'corridor_changes' => [],
        ])['schedule'];
    }

    /** The bank loan: its share at CBE + margin, following the corridor changes given. */
    private function bank(float $principal = 800000, ?array $changes = null, int $tenor = 24, int $grace = 0, string $disbursement = '2026-01-01'): array
    {
        $changes ??= [['date' => '2026-01-01', 'corridor_rate' => 0.22, 'margin' => 0.03]];
        $first   = $changes[0];

        return LoanEngine::generate([
            'principal' => $principal, 'annual_rate' => $first['corridor_rate'] + $first['margin'],
            'term_months' => $tenor, 'grace_months' => $grace, 'disbursement_date' => $disbursement,
            'schedule_type' => 'normal', 'payment_timing' => 'end', 'installment_interval' => 'monthly',
            'step_pct' => 0, 'step_interval' => 'annual', 'corridor_changes' => $changes,
        ])['schedule'];
    }

    // ── The page and Save ────────────────────────────────────────────────────

    public function test_the_page_opens_with_what_it_needs(): void
    {
        [, $user, , $url] = $this->setupCf();

        $response = $this->actingAs($user)->get($url)->assertOk();
        $props    = $this->props($response);

        $this->assertSame('FinancialStudies/Sales/ConsumerFinanceProjection', $this->pageName($response));
        foreach (['company', 'study', 'sectionStatuses', 'cfProducts', 'savedRows', 'savedResults', 'gaMarginConsumer', 'gaOdaRate', 'gaCbeRates', 'totalMonths'] as $key) {
            $this->assertArrayHasKey($key, $props);
        }
        $this->assertSame(24, $props['totalMonths']);
        $this->assertEquals(22, $props['gaCbeRates'][0]);          // shown as a percentage
        $this->assertEquals(3, $props['gaMarginConsumer'][0]);
    }

    public function test_the_page_offers_only_the_active_products_of_this_company(): void
    {
        [$company, $user, , $url] = $this->setupCf();
        $other = $this->makeCompany();
        DB::table('consumer_finance_products')->insert([
            ['company_id' => $company->id, 'name' => 'Personal Loan', 'is_active' => true,  'sort_order' => 1, 'created_at' => now(), 'updated_at' => now()],
            ['company_id' => $company->id, 'name' => 'Old Product',   'is_active' => false, 'sort_order' => 2, 'created_at' => now(), 'updated_at' => now()],
            ['company_id' => $other->id,   'name' => 'Not Mine',      'is_active' => true,  'sort_order' => 1, 'created_at' => now(), 'updated_at' => now()],
        ]);

        $names = array_column($this->props($this->actingAs($user)->get($url))['cfProducts'], 'name');

        $this->assertSame(['Personal Loan'], $names);
    }

    public function test_saving_stores_the_row_with_its_rates_and_funding(): void
    {
        [, $user, $study, $url] = $this->setupCf();

        $this->actingAs($user)->post($url, ['rows' => [$this->cfRow(['tenor_months' => 36, 'grace_months' => 3])]])->assertRedirect();

        $row = DB::table('consumer_finance_projection_rows')->where('study_id', $study->id)->first();
        $this->assertSame('Personal Loan', $row->product_name);
        $this->assertSame(36, (int) $row->tenor_months);
        // Rule changed (phase 4): a consumer finance loan is a normal loan and has no grace period; a grace sent anyway
        // is stored as 0 (the page no longer has the field). It used to be stored as sent (3).
        $this->assertSame(0, (int) $row->grace_months);
        $this->assertSame('by_bank', $row->funded_by);                                  // the default funding source
        $this->assertEquals(24, json_decode($row->flat_rate_monthly, true)[0]);
        $this->assertEquals(1000000, json_decode($row->portfolio_by_year, true)[0]);
        $this->assertEquals(80, json_decode($row->funding_loans_pct, true)[0]);
    }

    public function test_saving_again_replaces_the_old_rows(): void
    {
        [, $user, $study, $url] = $this->setupCf();
        $this->actingAs($user)->post($url, ['rows' => [$this->cfRow(), $this->cfRow(['product_name' => 'Car Loan'])]]);
        $this->assertSame(2, DB::table('consumer_finance_projection_rows')->where('study_id', $study->id)->count());

        $this->actingAs($user)->post($url, ['rows' => [$this->cfRow(['product_name' => 'Only One'])]]);

        $this->assertSame(['Only One'], DB::table('consumer_finance_projection_rows')->where('study_id', $study->id)->pluck('product_name')->all());
    }

    public function test_calculating_without_saved_rows_asks_to_save_first(): void
    {
        [, $user, $study, $url] = $this->setupCf();

        $this->actingAs($user)->post($url . '/calculate')->assertSessionHasErrors('rows');

        $this->assertSame(0, DB::table('consumer_finance_projection_results')->where('study_id', $study->id)->count());
    }

    // ── Calculate: the client loan ───────────────────────────────────────────

    public function test_calculating_stores_one_result_row_per_study_month(): void
    {
        [, , $study] = $this->calculated();

        $months = DB::table('consumer_finance_projection_results')->where('study_id', $study->id)->orderBy('month')->pluck('month')->map(fn ($v) => (int) $v)->all();

        $this->assertSame(range(0, 23), $months);
        $this->assertSame('2026-01-01', substr($this->res($study->id, 0)->date, 0, 10));
        $this->assertSame('2027-12-01', substr($this->res($study->id, 23)->date, 0, 10));
    }

    public function test_the_january_disbursement_admin_fee_and_provision_are_calculated(): void
    {
        [, , $study] = $this->calculated();
        $january = $this->res($study->id, 0);

        $this->assertEqualsWithDelta(1000000, (float) $january->new_disbursements, 0.01);
        $this->assertEqualsWithDelta(10000, (float) $january->admin_fee_income, 0.01);          // 1 % once, on the amount lent
        $this->assertEqualsWithDelta(1000000, (float) $january->outstanding_portfolio, 0.01);
        $this->assertEqualsWithDelta(10000, (float) $january->ecl_provision, 0.01);             // 1 % of the portfolio
        $this->assertSame(1, (int) $january->active_contracts);
        $this->assertEqualsWithDelta(0, (float) $january->interest_income, 0.001);               // paying at the end: nothing is collected yet
    }

    public function test_the_admin_fee_is_charged_once_only(): void
    {
        [, , $study] = $this->calculated();

        $this->assertEqualsWithDelta(10000, $this->total('admin_fee_income', $study->id), 0.01);
    }

    public function test_the_client_interest_and_principal_follow_an_independent_decreasing_rate_schedule(): void
    {
        [, , $study] = $this->calculated();

        foreach ($this->client() as $row) {
            if ($row['row_type'] !== 'payment' || $this->idx($row['date']) > 23) {
                continue;
            }
            $result = $this->res($study->id, $this->idx($row['date']));
            $this->assertEqualsWithDelta($row['interest'], (float) $result->interest_income, 0.02, $row['date'] . ' interest');
            $this->assertEqualsWithDelta($row['principal'], (float) $result->principal_collected, 0.02, $row['date'] . ' principal');
        }
    }

    public function test_the_outstanding_portfolio_is_the_balance_of_the_client_loan(): void
    {
        [, , $study] = $this->calculated();

        foreach ($this->client() as $row) {
            if ($row['row_type'] === 'payment' && $this->idx($row['date']) <= 23) {
                $this->assertEqualsWithDelta($row['closing_balance'], (float) $this->res($study->id, $this->idx($row['date']))->outstanding_portfolio, 0.05, $row['date']);
            }
        }
    }

    public function test_the_total_client_interest_is_about_the_flat_interest(): void
    {
        // 24 % flat on 1,000,000 for two years = 480,000. The decreasing-rate loan is built to give the same money
        // (actual days make it a little different, so a 3 % band is allowed). A 3-year study sees the whole loan.
        [, , $study] = $this->calculated([], ['duration_years' => 3, 'study_end_date' => '2028-12-31']);

        $this->assertEqualsWithDelta(480000, $this->total('interest_income', $study->id), 480000 * 0.03);
    }

    public function test_the_loan_is_fully_repaid_at_the_end_of_its_term(): void
    {
        [, , $study] = $this->calculated(['flat_rate_monthly' => $this->filled(24, 36), 'portfolio_by_year' => $this->amounts([0 => 1000000], 36)], ['duration_years' => 3, 'study_end_date' => '2028-12-31']);

        $this->assertEqualsWithDelta(1000000, $this->total('principal_collected', $study->id), 0.5);
        $this->assertEqualsWithDelta(0, (float) $this->res($study->id, 24)->outstanding_portfolio, 0.05);       // January 2028 = the 24th and last installment
        $this->assertEqualsWithDelta(0, (float) $this->res($study->id, 35)->outstanding_portfolio, 0.05);
    }

    public function test_a_higher_flat_rate_means_more_client_interest(): void
    {
        [, , $low]  = $this->calculated(['flat_rate_monthly' => $this->filled(18)]);
        [, , $high] = $this->calculated(['flat_rate_monthly' => $this->filled(30)]);

        $this->assertGreaterThan($this->total('interest_income', $low->id), $this->total('interest_income', $high->id));
    }

    public function test_each_disbursement_month_uses_the_flat_rate_of_its_own_month(): void
    {
        $flat = $this->filled(24);
        $flat[2] = 30;                                                           // loans disbursed in March carry 30 % flat
        [, , $study] = $this->calculated(['flat_rate_monthly' => $flat, 'portfolio_by_year' => $this->amounts([0 => 1000000, 2 => 500000])]);

        $january = $this->client(1000000, 24, 24, 0, '2026-01-01');
        $march   = $this->client(500000, 30, 24, 0, '2026-03-01');
        for ($i = 0; $i < 24; $i++) {
            $interest = 0.0;
            foreach (array_merge($january, $march) as $row) {
                if ($row['row_type'] === 'payment' && $this->idx($row['date']) === $i) {
                    $interest += $row['interest'];
                }
            }
            $this->assertEqualsWithDelta($interest, (float) $this->res($study->id, $i)->interest_income, 0.03, "month {$i}");
        }
        $this->assertEqualsWithDelta(1500000, $this->total('new_disbursements', $study->id), 0.01);
        $this->assertEqualsWithDelta(15000, $this->total('admin_fee_income', $study->id), 0.01);
        $this->assertSame(1, (int) $this->res($study->id, 2)->active_contracts);
    }

    public function test_the_general_assumptions_cbe_change_does_not_touch_the_client_loan(): void
    {
        $changes = $this->filled(0);
        for ($i = 6; $i < 24; $i++) {
            $changes[$i] = 5;                                                    // CBE +5 % from July 2026
        }
        [, , $study] = $this->calculated([], ['general_assumptions' => ['cbe_changes' => $changes]]);

        foreach ($this->client() as $row) {
            if ($row['row_type'] === 'payment' && $this->idx($row['date']) <= 23) {
                $this->assertEqualsWithDelta($row['interest'], (float) $this->res($study->id, $this->idx($row['date']))->interest_income, 0.02, $row['date']);
            }
        }
    }

    // Rule changed (phase 4): a normal loan has no grace period. A grace saved on the row before (6 months, written
    // directly as an old row would be) is not used: the loan is repaid from February 2026 over its 24 months, the flat
    // rate converted over all 24. It used to start after the grace, with the rate converted over 18 months.
    public function test_a_grace_saved_before_is_not_used_the_loan_follows_its_normal_schedule(): void
    {
        [, $user, $study, $url] = $this->setupCf(['duration_years' => 3, 'study_end_date' => '2028-12-31']);
        $this->actingAs($user)->post($url, ['rows' => [$this->cfRow()]])->assertRedirect();
        DB::table('consumer_finance_projection_rows')->where('study_id', $study->id)->update(['grace_months' => 6]);
        $this->actingAs($user)->post($url . '/calculate')->assertRedirect();

        foreach ($this->client(1000000, 24, 24, 0) as $row) {
            if ($row['row_type'] === 'payment' && $this->idx($row['date']) <= 35) {
                $result = $this->res($study->id, $this->idx($row['date']));
                $this->assertEqualsWithDelta($row['principal'], (float) $result->principal_collected, 0.02, $row['date'] . ' principal');
                $this->assertEqualsWithDelta($row['interest'], (float) $result->interest_income, 0.02, $row['date'] . ' interest');
            }
        }
        $this->assertEqualsWithDelta(1000000, $this->total('principal_collected', $study->id), 0.5);
    }

    // ── Calculate: credit loss ───────────────────────────────────────────────

    public function test_the_reserve_is_the_ecl_rate_times_the_outstanding_portfolio_every_month(): void
    {
        [, , $study] = $this->calculated();

        $provisions = 0.0;
        for ($i = 0; $i < 24; $i++) {
            $result      = $this->res($study->id, $i);
            $provisions += (float) $result->ecl_provision;                       // the sum of the monthly changes is the reserve
            $this->assertEqualsWithDelta(0.01 * (float) $result->outstanding_portfolio, $provisions, 0.15, "month {$i}");
        }
    }

    public function test_the_ecl_rate_comes_from_the_saved_row(): void
    {
        [, , $study] = $this->calculated(['ecl_rate_monthly' => $this->filled(3)]);

        $this->assertEqualsWithDelta(30000, (float) $this->res($study->id, 0)->ecl_provision, 0.01);
    }

    // ── Calculate: the bank and ODA loans ────────────────────────────────────

    public function test_the_bank_interest_is_the_interest_of_the_bank_loan_at_cbe_plus_the_margin(): void
    {
        [, , $study] = $this->calculated();
        $bank = $this->bank();

        foreach ($bank as $row) {
            if ($row['row_type'] === 'payment' && $this->idx($row['date']) <= 23) {
                $this->assertEqualsWithDelta($row['interest'], (float) $this->res($study->id, $this->idx($row['date']))->bank_funding_cost, 0.02, $row['date']);
            }
        }
        $this->assertEqualsWithDelta(800000 * 0.25 * 31 / 360, (float) $this->res($study->id, 1)->bank_funding_cost, 0.02);   // 17,222.22 - the 31 days of January
    }

    public function test_there_is_no_bank_interest_in_the_disbursement_month(): void
    {
        [, , $study] = $this->calculated();

        $this->assertEqualsWithDelta(0, (float) $this->res($study->id, 0)->bank_funding_cost, 0.001);
    }

    public function test_the_consumer_margin_in_the_general_assumptions_changes_the_bank_interest(): void
    {
        [, , $study] = $this->calculated([], ['general_assumptions' => ['margin_consumer' => $this->filled(5)]]);

        $this->assertEqualsWithDelta(800000 * 0.27 * 31 / 360, (float) $this->res($study->id, 1)->bank_funding_cost, 0.02);     // CBE 22 % + 5 %
    }

    public function test_a_corridor_change_moves_the_bank_loan_but_not_the_client_loan(): void
    {
        $changes = $this->filled(0);
        for ($i = 6; $i < 24; $i++) {
            $changes[$i] = 5;
        }
        [, , $base]    = $this->calculated();
        [, , $changed] = $this->calculated([], ['general_assumptions' => ['cbe_changes' => $changes]]);
        $bank = $this->bank(800000, [
            ['date' => '2026-01-01', 'corridor_rate' => 0.22, 'margin' => 0.03],
            ['date' => '2026-07-01', 'corridor_rate' => 0.27, 'margin' => 0.03],
        ]);

        foreach ($bank as $row) {
            if ($row['row_type'] === 'payment' && $this->idx($row['date']) <= 23) {
                $this->assertEqualsWithDelta($row['interest'], (float) $this->res($changed->id, $this->idx($row['date']))->bank_funding_cost, 0.02, $row['date']);
            }
        }
        $this->assertGreaterThan($this->total('bank_funding_cost', $base->id), $this->total('bank_funding_cost', $changed->id));
        $this->assertEqualsWithDelta($this->total('interest_income', $base->id), $this->total('interest_income', $changed->id), 0.05);
    }

    public function test_the_bank_share_follows_the_funding_percentage(): void
    {
        [, , $study] = $this->calculated(['funding_loans_pct' => $this->filled(50), 'funding_equity_pct' => $this->filled(50)]);

        $this->assertEqualsWithDelta(500000 * 0.25 * 31 / 360, (float) $this->res($study->id, 1)->bank_funding_cost, 0.02);
    }

    public function test_with_no_bank_share_there_is_no_bank_interest(): void
    {
        [, , $study] = $this->calculated(['funding_loans_pct' => $this->filled(0), 'funding_equity_pct' => $this->filled(100)]);

        $this->assertEqualsWithDelta(0, $this->total('bank_funding_cost', $study->id), 0.001);
    }

    // Rule changed (fix A2, compared with Vero): the product's "Funded by" decides who lends its debt share — By ODAs →
    // the ODA, By MTLs → the bank, never both (the page sends the same share, 100 − equity %, in both columns). This test
    // used to fund one product 60 % from the bank AND 20 % from the ODA, which the page cannot enter.
    // Example: 1,000,000 By ODAs, 20 % equity → 800,000 ODA at 5 %; interest for January's 31 days, booked with the
    // February payment = 800,000 × 5 % × 31 ÷ 360 = 3,444.44; no bank loan.
    public function test_a_product_funded_by_odas_is_funded_by_an_oda_loan_at_its_own_fixed_rate_and_not_by_the_bank(): void
    {
        [, , $study] = $this->calculated([
            'funded_by' => 'by_odas',
            'funding_loans_pct' => $this->filled(80), 'funding_oda_pct' => $this->filled(80), 'funding_equity_pct' => $this->filled(20),
            'funding_oda_rate'  => $this->filled(5),
        ]);

        $this->assertEqualsWithDelta(800000, (float) $this->res($study->id, 0)->new_disbursements_oda, 0.01);
        $this->assertEqualsWithDelta(800000 * 0.05 * 31 / 360, (float) $this->res($study->id, 1)->oda_funding_cost, 0.02);       // 3,444.44
        $this->assertEqualsWithDelta(0, (float) $this->res($study->id, 0)->new_disbursements_bank, 0.001);
        $this->assertEqualsWithDelta(0, $this->total('bank_funding_cost', $study->id), 0.001);                                     // no bank loan
    }

    public function test_the_oda_rate_is_not_moved_by_corridor_changes(): void
    {
        $changes = $this->filled(0);
        for ($i = 6; $i < 24; $i++) {
            $changes[$i] = 5;
        }
        // funded By ODAs: only those products draw on the ODA (fix A2); it used to be a product funded By MTLs with 20 % ODA
        $row = ['funded_by' => 'by_odas', 'funding_loans_pct' => $this->filled(80), 'funding_oda_pct' => $this->filled(80), 'funding_equity_pct' => $this->filled(20)];
        [, , $base]    = $this->calculated($row);
        [, , $changed] = $this->calculated($row, ['general_assumptions' => ['cbe_changes' => $changes]]);

        $this->assertGreaterThan(0, $this->total('oda_funding_cost', $base->id));
        $this->assertEqualsWithDelta($this->total('oda_funding_cost', $base->id), $this->total('oda_funding_cost', $changed->id), 0.05);
    }

    public function test_equity_has_no_explicit_cost(): void
    {
        [, , $study] = $this->calculated();

        $this->assertEqualsWithDelta(0, $this->total('equity_funding_cost', $study->id), 0.001);
    }

    public function test_two_disbursement_months_each_follow_their_own_loans(): void
    {
        [, , $study] = $this->calculated(['portfolio_by_year' => $this->amounts([0 => 1000000, 2 => 500000])]);
        $january = $this->bank(800000, null, 24, 0, '2026-01-01');
        $march   = $this->bank(400000, [['date' => '2026-03-01', 'corridor_rate' => 0.22, 'margin' => 0.03]], 24, 0, '2026-03-01');

        for ($i = 0; $i < 24; $i++) {
            $interest = 0.0;
            foreach (array_merge($january, $march) as $row) {
                if ($row['row_type'] === 'payment' && $this->idx($row['date']) === $i) {
                    $interest += $row['interest'];
                }
            }
            $this->assertEqualsWithDelta($interest, (float) $this->res($study->id, $i)->bank_funding_cost, 0.03, "month {$i}");
        }
        $this->assertSame(1, (int) $this->res($study->id, 2)->active_contracts);
    }

    public function test_calculating_twice_does_not_double_the_results(): void
    {
        [, $user, $study, $url] = $this->calculated();
        $first = $this->total('interest_income', $study->id);

        $this->actingAs($user)->post($url . '/calculate')->assertRedirect();

        $this->assertSame(24, DB::table('consumer_finance_projection_results')->where('study_id', $study->id)->count());
        $this->assertEqualsWithDelta($first, $this->total('interest_income', $study->id), 0.001);
    }

    public function test_the_section_walks_through_saved_calculated_and_stale(): void
    {
        [, $user, $study, $url] = $this->setupCf();

        $this->actingAs($user)->post($url, ['rows' => [$this->cfRow()]]);
        $this->assertSame(['is_saved' => true, 'is_calculated' => false, 'needs_recalculation' => false], $this->sectionFlags($study->id, 'consumer_finance'));

        $this->actingAs($user)->post($url . '/calculate');
        $this->assertSame(['is_saved' => true, 'is_calculated' => true, 'needs_recalculation' => false], $this->sectionFlags($study->id, 'consumer_finance'));
    }

    // ── The loan report ──────────────────────────────────────────────────────

    public function test_the_loan_report_shows_the_client_loan_and_the_bank_loan_side_by_side(): void
    {
        [, $user, , $url] = $this->calculated();

        $loan = $this->actingAs($user)->getJson($url . '/report')->assertOk()->json('loans.0');

        $this->assertSame('Personal Loan', $loan['product_name']);
        $this->assertEquals(24, $loan['flat_rate_pct']);
        $this->assertEqualsWithDelta(ConsumerFinanceProjectionController::flatToDecreasing(24, 24) * 100, $loan['dec_rate_pct'], 0.001);
        $this->assertEquals(1000000, $loan['client_principal']);
        $this->assertEquals(800000, $loan['bank_principal']);
        $this->assertEqualsWithDelta(25, $loan['bank_rate_pct'], 0.001);
        $this->assertNotEmpty($loan['client_schedule']);
        $this->assertNotEmpty($loan['bank_schedule']);
    }

    public function test_the_report_totals_agree_with_the_independent_schedules(): void
    {
        [, $user, , $url] = $this->calculated();
        $loan = $this->actingAs($user)->getJson($url . '/report')->assertOk()->json('loans.0');

        $clientInterest = 0.0;
        foreach ($this->client() as $row) {
            $clientInterest += $row['row_type'] === 'payment' ? $row['interest'] : 0;
        }
        $bankInterest = 0.0;
        foreach ($this->bank() as $row) {
            $bankInterest += $row['row_type'] === 'payment' ? $row['interest'] : 0;
        }

        $this->assertEqualsWithDelta($clientInterest, $loan['client_summary']['total_interest'], 0.05);
        $this->assertEqualsWithDelta($bankInterest, $loan['bank_summary']['total_interest'], 0.05);
    }

    public function test_the_report_is_empty_before_anything_is_saved(): void
    {
        [, $user, , $url] = $this->setupCf();

        $this->assertSame([], $this->actingAs($user)->getJson($url . '/report')->assertOk()->json('loans'));
    }

    public function test_the_loan_report_can_be_downloaded_as_excel(): void
    {
        [, $user, , $url] = $this->calculated();

        $response = $this->actingAs($user)->get($url . '/report/export')->assertOk();

        $this->assertStringContainsString('spreadsheetml', $response->headers->get('content-type'));
        $this->assertStringContainsString('.xlsx', $response->headers->get('content-disposition'));
    }

    public function test_the_excel_report_with_nothing_to_export_is_not_found(): void
    {
        [, $user, , $url] = $this->setupCf();

        $this->actingAs($user)->get($url . '/report/export')->assertNotFound();
    }

    public function test_a_user_of_another_company_cannot_use_this_study(): void
    {
        [, , $study, $url] = $this->calculated();
        $stranger = $this->makeUser('manager');

        $this->assertContains($this->actingAs($stranger)->get($url)->getStatusCode(), [403, 404]);
        $this->assertContains($this->actingAs($stranger)->post($url, ['rows' => [$this->cfRow(['product_name' => 'Hacked'])]])->getStatusCode(), [403, 404]);
        $this->assertSame(['Personal Loan'], DB::table('consumer_finance_projection_rows')->where('study_id', $study->id)->pluck('product_name')->all());
    }

    // ── Corridor changes for a loan disbursed after January ─────────────

    public function test_a_loan_disbursed_later_follows_the_corridor_change_on_its_own_date(): void
    {
        // CBE rises by 5 % from July 2026 (month 6). A loan disbursed in March must pay the old rate until June and the new rate from July.
        $changes = $this->filled(0);
        for ($i = 6; $i < 24; $i++) {
            $changes[$i] = 5;
        }
        [, , $study] = $this->calculated(['portfolio_by_year' => $this->amounts([2 => 500000])], ['general_assumptions' => ['cbe_changes' => $changes]]);
        $bank = $this->bank(400000, [
            ['date' => '2026-03-01', 'corridor_rate' => 0.22, 'margin' => 0.03],
            ['date' => '2026-07-01', 'corridor_rate' => 0.27, 'margin' => 0.03],
        ], 24, 0, '2026-03-01');

        foreach ($bank as $row) {
            if ($row['row_type'] === 'payment' && $this->idx($row['date']) <= 23) {
                $this->assertEqualsWithDelta($row['interest'], (float) $this->res($study->id, $this->idx($row['date']))->bank_funding_cost, 0.02, $row['date']);
            }
        }
    }

    public function test_a_loan_disbursed_after_a_cbe_change_starts_at_the_new_rate(): void
    {
        // CBE is already 27 % when the loan is disbursed in September 2026 (month 8): the bank rate is 27 % + 3 % = 30 % from day one.
        $changes = $this->filled(0);
        for ($i = 6; $i < 24; $i++) {
            $changes[$i] = 5;
        }
        [, , $study] = $this->calculated(['portfolio_by_year' => $this->amounts([8 => 1000000])], ['general_assumptions' => ['cbe_changes' => $changes]]);

        $this->assertEqualsWithDelta(800000 * 0.30 * 30 / 360, (float) $this->res($study->id, 9)->bank_funding_cost, 0.02);   // the 30 days of September
    }

    // ── The principal repaid to the bank ─────────────────────────────────

    public function test_the_principal_repaid_to_the_bank_is_the_principal_of_the_bank_loan_schedule(): void
    {
        [, , $study] = $this->calculated();

        foreach ($this->bank() as $row) {
            if ($row['row_type'] === 'payment' && $this->idx($row['date']) <= 23) {
                $this->assertEqualsWithDelta($row['principal'], (float) $this->res($study->id, $this->idx($row['date']))->bank_principal_repaid, 0.02, $row['date']);
            }
        }
    }

    public function test_the_bank_principal_repaid_is_not_the_client_principal_times_the_funding_share(): void
    {
        // the client (about 43 % decreasing) and the bank (25 %) have different principal slices
        [, , $study] = $this->calculated();
        $february = $this->res($study->id, 1);

        $this->assertGreaterThan(100, abs(0.8 * (float) $february->principal_collected - (float) $february->bank_principal_repaid));
    }

    public function test_with_no_bank_share_nothing_is_repaid_to_the_bank(): void
    {
        [, , $study] = $this->calculated(['funding_loans_pct' => $this->filled(0), 'funding_equity_pct' => $this->filled(100)]);

        $this->assertEqualsWithDelta(0, $this->total('bank_principal_repaid', $study->id), 0.001);
    }

    // ── Round 3 (review of consumer finance) ─────────────────────────────

    /** The interest of a schedule booked inside the 24-month study (its payment rows up to December 2027). */
    private function interestOf(array $schedule): float
    {
        return array_sum(array_map(fn ($r) => ($r['row_type'] ?? '') === 'disbursement' || $this->idx($r['date']) > 23 ? 0 : (float) $r['interest'], $schedule));
    }

    // a month with nothing saved takes the last saved month before it (App\Support\MonthlySeries, as Vero's
    // HArr::valueAtOrBefore and the pages' restoreSeries); it took a fixed 30 % flat. 1,000,000 in April 2026 with 24 %
    // saved for January only: 24 % flat = 40.885 % decreasing, interest to December 2027 (the study's end) 468,049.32
    // (at 30 %: 584,183.15)
    public function test_a_month_with_no_flat_rate_saved_takes_the_rate_of_the_month_before(): void
    {
        [, , $study] = $this->calculated(['flat_rate_monthly' => [0 => 24], 'portfolio_by_year' => $this->amounts([3 => 1000000])]);

        $this->assertEqualsWithDelta(468049.32, $this->interestOf($this->client(1000000, 24, 24, 0, '2026-04-01')), 0.05);
        $this->assertEqualsWithDelta(468049.32, $this->total('interest_income', $study->id), 0.5);
    }

    // the same rule for the bank's share, the admin fee and the ECL rate (they took 80 %, 1 % and 1 %): saved for
    // January only (60 %, 1.5 %, 2 %), a loan of 1,000,000 in March is 600,000 from the bank, pays 15,000 of fees, and the
    // reserve stays 2 % of the portfolio every month
    public function test_the_funding_share_the_fee_and_the_ecl_rate_take_the_month_before_when_nothing_is_saved(): void
    {
        [, , $study] = $this->calculated([
            'portfolio_by_year' => $this->amounts([2 => 1000000]), 'funding_loans_pct' => [0 => 60],
            'admin_fee_monthly' => [0 => 1.5], 'ecl_rate_monthly' => [0 => 2],
        ]);

        $march = $this->res($study->id, 2);
        $this->assertEqualsWithDelta(600000, (float) $march->new_disbursements_bank, 0.01);        // it was 800,000
        $this->assertEqualsWithDelta(15000, (float) $march->admin_fee_income, 0.01);               // it was 10,000
        $reserve = 0.0;
        foreach (range(0, 8) as $m) {
            $reserve += (float) $this->res($study->id, $m)->ecl_provision;
            $this->assertEqualsWithDelta(0.02 * (float) $this->res($study->id, $m)->outstanding_portfolio, $reserve, 0.05, "month {$m}");
        }
    }

    // GA's margins shown on the page follow the same rule and the ODA margin defaults to the 2.75 % the statements charge
    // (CashFlowBuilder), not 5 %. GA saved for 12 months of a 24-month study (the study was made longer): the bank margin
    // of March 2027 is the 5 % of December 2026 (it was the default 3 %), so the bank's first interest on 800,000 is
    // 800,000 × 27 % × 31 ÷ 360 = 18,600.00 (17,222.22 at 25 %)
    public function test_general_assumption_margins_missing_for_a_month_take_the_month_before(): void
    {
        [, $user, $study, $url] = $this->calculated(
            ['portfolio_by_year' => $this->amounts([14 => 1000000])],
            ['general_assumptions' => ['margin_consumer' => array_fill(0, 12, 5)]],
        );

        $props = $this->props($this->actingAs($user)->get($url));
        $this->assertCount(24, $props['gaMarginConsumer']);
        $this->assertEquals(5, $props['gaMarginConsumer'][23]);
        $this->assertEquals(array_fill(0, 24, 2.75), $props['gaOdaRate']);
        $this->assertEqualsWithDelta(18600.00, (float) $this->res($study->id, 15)->bank_funding_cost, 0.01);
    }

    // a loan of 0 months is never repaid (LoanEngine gives only the disbursement row), so the portfolio lost it the
    // month after with nothing collected: the save refuses it and keeps the rows saved before
    public function test_a_tenor_below_one_month_is_refused(): void
    {
        [, $user, $study, $url] = $this->setupCf();
        $this->actingAs($user)->post($url, ['rows' => [$this->cfRow()]])->assertRedirect();

        $this->actingAs($user)->post($url, ['rows' => [$this->cfRow(['tenor_months' => 0, 'product_name' => 'Bad'])]])
            ->assertSessionHasErrors('rows.0.tenor_months');

        $this->assertSame(['Personal Loan'], DB::table('consumer_finance_projection_rows')->where('study_id', $study->id)->pluck('product_name')->all());
    }

    // a row saved before the check with a tenor of 0 stops the calculation with the reason, and the results are not
    // replaced (the loan used to vanish from the portfolio)
    public function test_a_saved_row_of_zero_months_stops_the_calculation_with_the_reason(): void
    {
        [, $user, $study, $url] = $this->calculated();
        DB::table('consumer_finance_projection_rows')->where('study_id', $study->id)->update(['tenor_months' => 0]);

        $this->actingAs($user)->post($url . '/calculate')->assertSessionHasErrors(['rows' => 'Personal Loan: the tenor must be at least 1 month.']);

        $this->assertEqualsWithDelta(1000000, (float) $this->res($study->id, 0)->new_disbursements, 0.01, 'the last calculation stays');
    }

    // no product lends any more: the last calculation goes too, or the statements keep reading it (it stayed)
    public function test_saving_no_rows_or_calculating_without_rows_removes_the_last_calculation(): void
    {
        [, $user, $study, $url] = $this->calculated();
        $this->assertSame(24, DB::table('consumer_finance_projection_results')->where('study_id', $study->id)->count());

        $this->actingAs($user)->post($url, ['rows' => []])->assertRedirect();
        $this->assertSame(0, DB::table('consumer_finance_projection_results')->where('study_id', $study->id)->count());

        [, $user, $other, $otherUrl] = $this->calculated();
        DB::table('consumer_finance_projection_rows')->where('study_id', $other->id)->delete();
        $this->actingAs($user)->post($otherUrl . '/calculate')->assertSessionHasErrors('rows');
        $this->assertSame(0, DB::table('consumer_finance_projection_results')->where('study_id', $other->id)->count());
    }

    // a consumer finance loan has no grace period (phase 4): the page is not sent one and the Excel report shows none
    public function test_the_page_and_the_excel_report_show_no_grace_period(): void
    {
        [, $user, , $url] = $this->calculated();

        $saved = $this->props($this->actingAs($user)->get($url))['savedRows'][0];
        $this->assertArrayNotHasKey('grace_months', $saved);

        $file = tempnam(sys_get_temp_dir(), 'cf') . '.xlsx';
        file_put_contents($file, $this->actingAs($user)->get($url . '/report/export')->assertOk()->streamedContent());
        $header = \PhpOffice\PhpSpreadsheet\IOFactory::load($file)->getSheet(0)->getCell('A5')->getValue();
        @unlink($file);
        $this->assertSame('Tenor: 24m', $header);
    }
}
