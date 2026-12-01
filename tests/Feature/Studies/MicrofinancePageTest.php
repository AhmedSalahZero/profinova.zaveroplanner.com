<?php

namespace Tests\Feature\Studies;

use App\Services\LoanEngine;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\BuildsMicrofinanceLoans;
use Tests\Concerns\ActsOnStudies;
use Tests\Concerns\BuildsCompany;
use Tests\Concerns\BuildsStreamPages;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  FinVero NBFS — The Microfinance page, existing branches (Save, Calculate)
//  Location: tests/Feature/Studies/MicrofinancePageTest.php
//
//  Example used everywhere: 1 loan officer handles 40 cases in January 2026, the product gets 100 % of them,
//  average loan 25,000 → 1,000,000 disbursed. Flat rate 24 % a year, 24 months, CBE 22 % + bank margin 3 % = 25 %,
//  bank funds 80 % (800,000), admin fee 1 %, setup fee 1 %, ECL 1 %.
//
//  Business rules proven here:
//   • Disbursement = loan officers × cases × product mix % × average loan amount
//   • The client pays a FLAT rate that includes the setup fee (Vero's rule, phase 4): the first "setup fee duration"
//     installments (12 by default) at the decreasing equivalent of (flat − fee), the rest at the full flat on the balance
//     left, interest = balance × rate ÷ 12; fixed at origination (no corridor). 1,000,000 at 24 % flat, fee 1 %:
//     60,833.33 × 12 (the 23 % flat installment, 1,460,000 ÷ 24), balance 595,588.27, then 61,297.27 × 12
//   • The bank loan follows CBE + the microfinance margin and DOES follow corridor changes
//   • The ODA loan is CBE + the ODA margin of the General Assumptions
//   • Admin fee and setup fee once, at disbursement; a microfinance loan has no grace period (phase 4)
//   • ECL reserve = ECL rate × outstanding portfolio; the provision is the monthly change
//   • The results table numbers its months 0, 1, 2 … (0 = January 2026)
// ══════════════════════════════════════════════════════════════════
class MicrofinancePageTest extends TestCase
{
    use BuildsMicrofinanceLoans;
    use ActsOnStudies;
    use BuildsCompany;
    use BuildsStreamPages;

    private int $months = 24;

    private function filled(float|int $value, ?int $count = null): array
    {
        return array_fill(0, $count ?? $this->months, $value);
    }

    /** A list with the values given for some months, zeros elsewhere. */
    private function at(array $byMonth, ?int $count = null): array
    {
        $out = array_fill(0, $count ?? $this->months, 0);
        foreach ($byMonth as $i => $v) {
            $out[$i] = $v;
        }

        return $out;
    }

    private function officer(array $override = []): array
    {
        return array_merge([
            'title'         => 'Loan Officer',
            'net_salary'    => 0,
            'initial_count' => 1,
            'hiring'        => $this->filled(0),
            'cases'         => $this->at([0 => 40]),     // 40 loans in January only
        ], $override);
    }

    private function mfRow(array $override = []): array
    {
        return array_merge([
            'product_name'        => 'Micro Loan',
            'tenor_months'        => 24,
            'grace_months'        => 0,
            'funded_by'           => 'by_bank',
            'flat_rate_monthly'   => $this->filled(24),
            'product_mix_monthly' => $this->filled(100),
            'avg_amount_monthly'  => $this->filled(25000),
            'portfolio_by_year'   => [],
        ], $override);
    }

    private function body(array $rows = [], array $extra = []): array
    {
        return array_merge([
            'existing_branches_count' => 1,
            'admin_fee_monthly'       => $this->filled(1),
            'ecl_rate_monthly'        => $this->filled(1),
            'manpower'                => [],
            'loan_officers'           => [$this->officer()],
            'rows'                    => $rows ?: [$this->mfRow()],
            'branch_expenses'         => [],
        ], $extra);
    }

    /** Saves and calculates. @return array{0:\App\Models\Company,1:\App\Models\User,2:\App\Models\FinancialStudy,3:string} */
    private function calculated(array $rows = [], array $extra = [], array $ga = [], int $years = 2, ?callable $beforeCalculate = null): array
    {
        $this->months = $years * 12;
        [$company, $user, $study, $url] = $this->streamSetup('micro_finance', 'sales/microfinance', [
            'duration_years'      => $years,
            'study_end_date'      => (2025 + $years) . '-12-31',
            'general_assumptions' => array_merge([
                'cbe_corridor'          => $this->filled(22),
                'cbe_changes'           => $this->filled(0),
                'margin_micro_finance'  => $this->filled(3),
                'odas_margin'           => $this->filled(2.75),
            ], $ga),
        ]);

        $this->actingAs($user)->post($url . '/save', $this->body($rows, $extra))->assertRedirect();
        if ($beforeCalculate) {
            $beforeCalculate($study);
        }
        $this->actingAs($user)->post($url . '/calculate')->assertRedirect();

        return [$company, $user, $study, $url];
    }

    private function res(int $studyId, int $monthIndex): object
    {
        $row = DB::table('microfinance_projection_results')->where('study_id', $studyId)->where('source', 'existing')->where('month_index', $monthIndex)->first();
        $this->assertNotNull($row, "no result row for month {$monthIndex}");

        return $row;
    }

    private function total(string $column, int $studyId): float
    {
        return (float) DB::table('microfinance_projection_results')->where('study_id', $studyId)->where('source', 'existing')->sum($column);
    }

    /** Month number (0 = Jan 2026) of a schedule row. */
    private function idx(array $row): int
    {
        $date = $row['period_end'] ?? $row['date'];

        return (((int) substr($date, 0, 4)) - 2026) * 12 + ((int) substr($date, 5, 2)) - 1;
    }

    private function payments(array $schedule): array
    {
        return array_values(array_filter($schedule, fn ($r) => ($r['row_type'] ?? '') !== 'disbursement'));
    }

    /** The client loan with Vero's rule (BuildsMicrofinanceLoans): setup fee 1 % for 12 months by default, as the page. */
    private function client(float $principal = 1000000, float $flat = 24, int $tenor = 24, float $fee = 1, int $feeMonths = 12): array
    {
        return $this->microfinanceClient($principal, $flat, $tenor, '2026-01-01', $fee, $feeMonths);
    }

    private function bank(float $principal = 800000, ?array $changes = null, int $tenor = 24, int $grace = 0): array
    {
        $changes ??= [['date' => '2026-01-01', 'corridor_rate' => 0.22, 'margin' => 0.03]];

        return LoanEngine::generate([
            'principal' => $principal, 'annual_rate' => $changes[0]['corridor_rate'] + $changes[0]['margin'],
            'term_months' => $tenor, 'grace_months' => $grace, 'disbursement_date' => '2026-01-01',
            'schedule_type' => 'normal', 'payment_timing' => 'end', 'installment_interval' => 'monthly',
            'step_pct' => 0, 'step_interval' => 'annual', 'corridor_changes' => $changes,
        ])['schedule'];
    }

    private function oda(float $principal = 800000, float $rate = 0.2475): array
    {
        return LoanEngine::generate([
            'principal' => $principal, 'annual_rate' => $rate, 'term_months' => 24, 'grace_months' => 0, 'disbursement_date' => '2026-01-01',
            'schedule_type' => 'normal', 'payment_timing' => 'end', 'installment_interval' => 'monthly',
            'step_pct' => 0, 'step_interval' => 'annual', 'corridor_changes' => [],
        ])['schedule'];
    }

    // ── Save ─────────────────────────────────────────────────────────────────

    public function test_saving_stores_the_row_and_the_loan_officers(): void
    {
        [, , $study] = $this->calculated();

        $row = DB::table('microfinance_projection_rows')->where('study_id', $study->id)->first();
        $this->assertSame('Micro Loan', $row->product_name);
        $this->assertSame(24, (int) $row->tenor_months);
        $this->assertSame('by_bank', $row->funded_by);
        $this->assertSame('all_branches', $row->scope_type);

        $config = DB::table('microfinance_projection_configs')->where('study_id', $study->id)->first();
        $this->assertSame(40, json_decode($config->loan_officers_hiring, true)[0]['cases'][0]);
    }

    public function test_saving_again_replaces_the_old_rows(): void
    {
        [, $user, $study, $url] = $this->calculated();

        $this->actingAs($user)->post($url . '/save', $this->body([$this->mfRow(['product_name' => 'Second'])]))->assertRedirect();

        $this->assertSame(1, DB::table('microfinance_projection_rows')->where('study_id', $study->id)->count());
        $this->assertSame('Second', DB::table('microfinance_projection_rows')->where('study_id', $study->id)->value('product_name'));
    }

    // ── Disbursement ─────────────────────────────────────────────────────────

    public function test_calculating_stores_one_result_row_per_study_month(): void
    {
        [, , $study] = $this->calculated();

        $this->assertSame(24, DB::table('microfinance_projection_results')->where('study_id', $study->id)->where('source', 'existing')->count());
        $this->assertSame([0, 23], [
            (int) DB::table('microfinance_projection_results')->where('study_id', $study->id)->min('month_index'),
            (int) DB::table('microfinance_projection_results')->where('study_id', $study->id)->max('month_index'),
        ]);
    }

    public function test_the_disbursement_is_officers_times_cases_times_mix_times_the_average_loan(): void
    {
        [, , $study] = $this->calculated();

        $this->assertEqualsWithDelta(1000000, (float) $this->res($study->id, 0)->new_disbursements, 0.01);   // 1 × 40 × 100 % × 25,000
        $this->assertSame(40, (int) $this->res($study->id, 0)->new_contracts);
        $this->assertEqualsWithDelta(0, (float) $this->res($study->id, 1)->new_disbursements, 0.01);
    }

    public function test_hired_officers_add_to_the_cases_of_the_later_months(): void
    {
        [, , $study] = $this->calculated([], ['loan_officers' => [$this->officer([
            'hiring' => $this->at([2 => 1]),                          // one more officer in March
            'cases'  => $this->at([0 => 40, 2 => 40]),
        ])]]);

        $this->assertEqualsWithDelta(1000000, (float) $this->res($study->id, 0)->new_disbursements, 0.01);
        $this->assertEqualsWithDelta(2000000, (float) $this->res($study->id, 2)->new_disbursements, 0.01);   // 2 officers × 40 × 25,000
    }

    public function test_the_product_mix_shares_the_cases_between_products(): void
    {
        [, , $study] = $this->calculated([
            $this->mfRow(['product_name' => 'A', 'product_mix_monthly' => $this->filled(60)]),
            $this->mfRow(['product_name' => 'B', 'product_mix_monthly' => $this->filled(40)]),
        ]);

        $this->assertEqualsWithDelta(1000000, (float) $this->res($study->id, 0)->new_disbursements, 0.01);   // 24 × 25,000 + 16 × 25,000
        $this->assertSame(40, (int) $this->res($study->id, 0)->new_contracts);
    }

    public function test_a_share_of_the_cases_is_not_rounded_to_whole_loans(): void
    {
        // Round 2 (the user's decision, as Vero): 1 officer × 3 cases × 50 % = 1.5 loans × 25,000 = 37,500 lent. It was
        // rounded to 2 loans: 50,000.
        [, , $study] = $this->calculated([$this->mfRow(['product_mix_monthly' => $this->filled(50)])],
            ['loan_officers' => [$this->officer(['cases' => $this->at([0 => 3])])]]);

        $this->assertEqualsWithDelta(37500, (float) $this->res($study->id, 0)->new_disbursements, 0.01);
        $this->assertEqualsWithDelta(1.5, (float) json_decode($this->res($study->id, 0)->new_contracts_by_product, true)['Micro Loan'], 0.0001,
            'the contracts of the product keep the fraction (cost per contract)');
    }

    public function test_no_loan_officers_means_no_disbursement(): void
    {
        [, , $study] = $this->calculated([], ['loan_officers' => []]);

        $this->assertEqualsWithDelta(0, $this->total('new_disbursements', $study->id), 0.01);
        $this->assertEqualsWithDelta(0, $this->total('interest_income', $study->id), 0.01);
    }

    public function test_a_zero_average_loan_means_no_disbursement(): void
    {
        [, , $study] = $this->calculated([$this->mfRow(['avg_amount_monthly' => $this->filled(0)])]);

        $this->assertEqualsWithDelta(0, $this->total('new_disbursements', $study->id), 0.01);
    }

    // ── Client loan, fees and provision ──────────────────────────────────────

    public function test_the_admin_fee_is_charged_once_on_the_amount_lent(): void
    {
        [, , $study] = $this->calculated();

        $this->assertEqualsWithDelta(10000, (float) $this->res($study->id, 0)->admin_fee_income, 0.01);
        $this->assertEqualsWithDelta(10000, $this->total('admin_fee_income', $study->id), 0.01);
    }

    // Rule changed (fix H2, decided with the client, as in Vero): the setup fee is revenue of the disbursement month
    // only. It used to be charged again after the setup fee duration (12 months), on the balance still owed then
    // (1 % × 639,884.90 still owed = 6,398.85 in January 2027 for this loan).
    // Example: 1 % of the 1,000,000 disbursed in January 2026 = 10,000, and nothing in any other month.
    public function test_the_setup_fee_is_charged_once_at_disbursement(): void
    {
        [, , $study] = $this->calculated();

        $this->assertEqualsWithDelta(10000, (float) $this->res($study->id, 0)->setup_fee_income, 0.01);   // 1 % of 1,000,000
        $this->assertEqualsWithDelta(0, (float) $this->res($study->id, 12)->setup_fee_income, 0.01);      // no second charge
        $this->assertEqualsWithDelta(10000, $this->total('setup_fee_income', $study->id), 0.01);
    }

    // Fix H3 (as Vero): with 2 installments paid in advance, both are collected at disbursement (one "Early" row) and
    // every later installment moves 2 months earlier, so they stay one a month — the 3rd, due in April, is collected in
    // February. The loan report used to keep the later installments on their original dates, and Calculate moved them
    // one month only, which left February empty (no portfolio, unbalanced balance sheet).
    public function test_the_installments_after_two_paid_in_advance_are_collected_one_a_month_from_the_next_month(): void
    {
        [, $user, $study, $url] = $this->calculated([$this->mfRow(['early_payment_installments_count' => 2])]);

        $loan = $this->actingAs($user)->getJson($url . '/report')->assertOk()->json('loans.0');
        $rows = array_values(array_filter($loan['client_schedule'], fn ($r) => ($r['row_type'] ?? '') !== 'disbursement'));
        $natural = $this->payments($this->client());

        $this->assertTrue($rows[0]['is_early_bundle']);
        $this->assertEqualsWithDelta($natural[0]['principal'] + $natural[1]['principal'], (float) $this->res($study->id, 0)->principal_collected, 0.05);
        $this->assertSame('2026-02-01', substr($rows[1]['date'], 0, 10));
        $this->assertEqualsWithDelta($natural[2]['principal'], (float) $rows[1]['principal'], 0.01);
        $this->assertEqualsWithDelta($natural[2]['principal'], (float) $this->res($study->id, 1)->principal_collected, 0.05);
        $this->assertEqualsWithDelta($natural[2]['closing_balance'], (float) $this->res($study->id, 1)->outstanding_portfolio, 0.05);
    }

    // Fix M1: the new loans of the month are saved by product too, for "cost per contract" expenses applied to a product
    public function test_the_new_contracts_are_saved_by_product(): void
    {
        [, , $study] = $this->calculated();

        $this->assertSame(40, (int) $this->res($study->id, 0)->new_contracts);
        $this->assertSame(['Micro Loan' => 40], json_decode($this->res($study->id, 0)->new_contracts_by_product, true));
        $this->assertSame([], json_decode($this->res($study->id, 1)->new_contracts_by_product, true));
    }

    public function test_the_client_interest_and_principal_follow_an_independent_decreasing_rate_schedule(): void
    {
        [, , $study] = $this->calculated();

        foreach ($this->payments($this->client()) as $row) {
            $mi = $this->idx($row);
            if ($mi < 24) {
                $res = $this->res($study->id, $mi);
                $this->assertEqualsWithDelta($row['interest'], (float) $res->interest_income, 0.05, "interest month {$mi}");
                $this->assertEqualsWithDelta($row['principal'], (float) $res->principal_collected, 0.05, "principal month {$mi}");
            }
        }
    }

    // Phase 4 (Vero's rule): the example with its numbers. 12 installments of 60,833.33 = 1,000,000 × (1 + 23 % × 2) ÷ 24
    // (the flat rate less the 1 % setup fee), February's interest 32,785.66; after the 12th the balance is 595,588.27
    // and the last 12 installments are 61,297.27 at the 24 % flat equivalent. The setup fee, 10,000, is income of January.
    public function test_the_first_twelve_installments_are_at_the_flat_rate_less_the_setup_fee_and_the_rest_at_the_full_flat(): void
    {
        [, $user, $study, $url] = $this->calculated();

        $this->assertEqualsWithDelta(32785.66, (float) $this->res($study->id, 1)->interest_income, 0.01);
        $this->assertEqualsWithDelta(10000, (float) $this->res($study->id, 0)->setup_fee_income, 0.01);
        $this->assertEqualsWithDelta(595588.27, (float) $this->res($study->id, 12)->outstanding_portfolio, 0.01);

        $payments = $this->payments($this->actingAs($user)->getJson($url . '/report')->assertOk()->json('loans.0.client_schedule'));
        $this->assertEqualsWithDelta(60833.33, $payments[0]['installment'], 0.01);
        $this->assertEqualsWithDelta(60833.33, $payments[11]['installment'], 0.01);
        $this->assertEqualsWithDelta(61297.27, $payments[12]['installment'], 0.01);
        $this->assertEqualsWithDelta(0, $payments[23]['closing_balance'], 0.01);
    }

    public function test_the_outstanding_portfolio_is_the_balance_of_the_client_loan(): void
    {
        [, , $study] = $this->calculated();

        $this->assertEqualsWithDelta(1000000, (float) $this->res($study->id, 0)->outstanding_portfolio, 0.01);
        foreach ($this->payments($this->client()) as $row) {
            $mi = $this->idx($row);
            if ($mi >= 1 && $mi < 24) {
                $this->assertEqualsWithDelta($row['closing_balance'], (float) $this->res($study->id, $mi)->outstanding_portfolio, 0.05, "month {$mi}");
            }
        }
    }

    public function test_the_loan_is_fully_repaid_when_the_study_is_long_enough(): void
    {
        [, , $study] = $this->calculated([], [], [], 3);

        $this->assertEqualsWithDelta(1000000, $this->total('principal_collected', $study->id), 0.5);
        $this->assertEqualsWithDelta(0, (float) $this->res($study->id, 30)->outstanding_portfolio, 0.05);
    }

    public function test_the_general_assumptions_cbe_change_does_not_touch_the_client_loan(): void
    {
        [, , $baseline] = $this->calculated();
        [, , $changed]  = $this->calculated([], [], ['cbe_changes' => $this->at(array_fill_keys(range(6, 23), 2))]);

        foreach ([3, 9, 15] as $mi) {
            $this->assertEqualsWithDelta((float) $this->res($baseline->id, $mi)->interest_income, (float) $this->res($changed->id, $mi)->interest_income, 0.01, "month {$mi}");
        }
    }

    // Rule changed (phase 4): a microfinance loan is a normal loan, and a normal loan has no grace period. The page no
    // longer has the field; a grace saved before (6 months here) is not used, so the loan follows the schedule above
    // from February 2026. It used to start after the grace with a balloon last installment.
    public function test_a_grace_saved_before_is_not_used_the_loan_follows_its_normal_schedule(): void
    {
        [, , $study] = $this->calculated([$this->mfRow()], [], [], 3,
            fn ($study) => DB::table('microfinance_projection_rows')->where('study_id', $study->id)->update(['grace_months' => 6]));

        foreach ($this->payments($this->client()) as $row) {
            $mi = $this->idx($row);
            if ($mi < 36) {
                $res = $this->res($study->id, $mi);
                $this->assertEqualsWithDelta($row['interest'], (float) $res->interest_income, 0.05, "interest month {$mi}");
                $this->assertEqualsWithDelta($row['principal'], (float) $res->principal_collected, 0.05, "principal month {$mi}");
            }
        }
    }

    public function test_the_reserve_is_the_ecl_rate_times_the_outstanding_portfolio_every_month(): void
    {
        [, , $study] = $this->calculated();

        $running = 0.0;
        for ($mi = 0; $mi < 24; $mi++) {
            $res      = $this->res($study->id, $mi);
            $running += (float) $res->ecl_provision;
            $this->assertEqualsWithDelta((float) $res->outstanding_portfolio * 0.01, $running, 0.05, "month {$mi}");
        }
        $this->assertEqualsWithDelta(10000, (float) $this->res($study->id, 0)->ecl_provision, 0.01);
    }

    // ── Bank funding ─────────────────────────────────────────────────────────

    public function test_the_bank_interest_is_the_interest_of_the_bank_loan_at_cbe_plus_the_margin(): void
    {
        [, , $study] = $this->calculated();

        foreach ($this->payments($this->bank()) as $row) {
            $mi = $this->idx($row);
            if ($mi < 24) {
                $this->assertEqualsWithDelta($row['interest'], (float) $this->res($study->id, $mi)->bank_funding_cost, 0.05, "month {$mi}");
            }
        }
        $this->assertEqualsWithDelta(0, (float) $this->res($study->id, 0)->bank_funding_cost, 0.01);
    }

    public function test_the_microfinance_margin_in_the_general_assumptions_changes_the_bank_interest(): void
    {
        [, , $study] = $this->calculated([], [], ['margin_micro_finance' => $this->filled(5)]);

        $bank = $this->bank(800000, [['date' => '2026-01-01', 'corridor_rate' => 0.22, 'margin' => 0.05]]);
        foreach ($this->payments($bank) as $row) {
            if ($this->idx($row) === 3) {
                $this->assertEqualsWithDelta($row['interest'], (float) $this->res($study->id, 3)->bank_funding_cost, 0.05);
            }
        }
    }

    // Fix H1: the General Assumptions page saves this margin as margin_micro. The engine used to read
    // margin_micro_finance, which the page never writes, so the bank loan was priced at the 3 % default.
    // Example: 800,000 at CBE 22 % + 5 % = 27 % (margin_micro_finance stays at 3 % here and is not used).
    public function test_the_margin_saved_by_the_general_assumptions_page_prices_the_bank_loan(): void
    {
        [, $user, $study, $url] = $this->calculated([], [], ['margin_micro' => $this->filled(5)]);

        $bank = $this->bank(800000, [['date' => '2026-01-01', 'corridor_rate' => 0.22, 'margin' => 0.05]]);
        foreach ($this->payments($bank) as $row) {
            $mi = $this->idx($row);
            if ($mi < 24) {
                $this->assertEqualsWithDelta($row['interest'], (float) $this->res($study->id, $mi)->bank_funding_cost, 0.05, "month {$mi}");
            }
        }
        $this->assertEquals(5, $this->props($this->actingAs($user)->get($url)->assertOk())['gaMarginMf'][0]);
    }

    public function test_a_corridor_change_moves_the_bank_loan_but_not_the_client_loan(): void
    {
        [, , $study] = $this->calculated([], [], ['cbe_changes' => $this->at(array_fill_keys(range(6, 23), 1))]);   // +1 % from July

        $bank = $this->bank(800000, [
            ['date' => '2026-01-01', 'corridor_rate' => 0.22, 'margin' => 0.03],
            ['date' => '2026-07-01', 'corridor_rate' => 0.23, 'margin' => 0.03],
        ]);
        foreach ($this->payments($bank) as $row) {
            $mi = $this->idx($row);
            if ($mi < 24) {
                $this->assertEqualsWithDelta($row['interest'], (float) $this->res($study->id, $mi)->bank_funding_cost, 0.05, "month {$mi}");
            }
        }
    }

    public function test_the_bank_share_follows_the_funding_percentage(): void
    {
        [, , $study] = $this->calculated([], [], [], 2, function ($study) {
            DB::table('microfinance_funding_configs')->insert([
                'study_id' => $study->id, 'oda_equity_pct' => json_encode($this->filled(20)), 'oda_oda_pct' => json_encode($this->filled(80)),
                'oda_rate' => json_encode($this->filled(24.75)), 'mtl_equity_pct' => json_encode($this->filled(50)),
                'mtl_loans_pct' => json_encode($this->filled(50)), 'mtl_loans_rate' => json_encode($this->filled(25)),
                'created_at' => now(), 'updated_at' => now(),
            ]);
        });

        foreach ($this->payments($this->bank(500000)) as $row) {
            $mi = $this->idx($row);
            if ($mi < 24) {
                $this->assertEqualsWithDelta($row['interest'], (float) $this->res($study->id, $mi)->bank_funding_cost, 0.05, "month {$mi}");
            }
        }
        $this->assertEqualsWithDelta(500000, (float) $this->res($study->id, 0)->new_disbursements_bank, 0.01);
    }

    public function test_the_principal_repaid_to_the_bank_is_the_principal_of_the_bank_loan_schedule(): void
    {
        [, , $study] = $this->calculated();

        $this->assertEqualsWithDelta(800000, (float) $this->res($study->id, 0)->new_disbursements_bank, 0.01);
        foreach ($this->payments($this->bank()) as $row) {
            $mi = $this->idx($row);
            if ($mi < 24) {
                $this->assertEqualsWithDelta($row['principal'], (float) $this->res($study->id, $mi)->bank_principal_repaid, 0.05, "month {$mi}");
            }
        }
    }

    public function test_the_bank_principal_repaid_is_not_the_client_principal_times_the_funding_share(): void
    {
        [, , $study] = $this->calculated();

        $res = $this->res($study->id, 3);
        $this->assertGreaterThan(0.5, abs((float) $res->bank_principal_repaid - (float) $res->principal_collected * 0.8));
    }

    // ── ODA funding ──────────────────────────────────────────────────────────

    public function test_an_oda_funded_product_borrows_from_the_oda_and_not_from_the_bank(): void
    {
        [, , $study] = $this->calculated([$this->mfRow(['funded_by' => 'by_odas'])]);

        $this->assertEqualsWithDelta(800000, (float) $this->res($study->id, 0)->new_disbursements_oda, 0.01);
        $this->assertEqualsWithDelta(0, $this->total('bank_funding_cost', $study->id), 0.01);
        $this->assertEqualsWithDelta(0, $this->total('new_disbursements_bank', $study->id), 0.01);
        $this->assertEqualsWithDelta(0, $this->total('bank_principal_repaid', $study->id), 0.01);
    }

    public function test_the_oda_loan_is_cbe_plus_the_oda_margin(): void
    {
        [, , $study] = $this->calculated([$this->mfRow(['funded_by' => 'by_odas'])]);

        foreach ($this->payments($this->oda()) as $row) {
            $mi = $this->idx($row);
            if ($mi < 24) {
                $this->assertEqualsWithDelta($row['interest'], (float) $this->res($study->id, $mi)->oda_funding_cost, 0.05, "month {$mi}");   // 22 % + 2.75 %
            }
        }
    }

    // ── Staff and branch expenses ────────────────────────────────────────────

    public function test_branch_staff_cost_is_headcount_times_net_salary_grossed_up_for_taxes_and_insurance(): void
    {
        [, , $study] = $this->calculated([], [
            'manpower' => [['title' => 'Branch Manager', 'net_salary' => 10000, 'initial_count' => 2, 'hiring' => $this->at([3 => 1])]],
        ], ['salary_tax_rate' => 10, 'social_insurance_rate' => 11]);

        // The same gross-up as the Manpower page: net ÷ (1 − 10 % − 11 %). 2 × 10,000 ÷ 0.79 = 25,316.46
        // (the old rule, net × 1.21 = 24,200, left each manager 9,559.70 after the deductions instead of 10,000).
        $this->assertEqualsWithDelta(25316.46, (float) $this->res($study->id, 0)->manpower_cost, 0.01);
        $this->assertEqualsWithDelta(25316.46, (float) $this->res($study->id, 2)->manpower_cost, 0.01);
        $this->assertEqualsWithDelta(37974.68, (float) $this->res($study->id, 3)->manpower_cost, 0.01);   // the hire joins in April: 3 × 10,000 ÷ 0.79
    }

    public function test_a_branch_expense_is_charged_between_its_start_and_end_dates(): void
    {
        [, , $study] = $this->calculated([], ['branch_expenses' => [[
            'expense_category' => 'Rent', 'expense_name' => 'Office', 'start_date' => '2026-01-01', 'end_date' => '2026-06-30',
            'monthly_amount' => 5000, 'payment_terms' => 'Cash',
        ]]]);

        $rows = DB::table('microfinance_branch_expense_results')->where('study_id', $study->id)->orderBy('month_index')->get();
        $this->assertCount(6, $rows);
        foreach ($rows as $row) {
            $this->assertEqualsWithDelta(5000, (float) $row->pl_amount, 0.01);
            $this->assertEqualsWithDelta(5000, (float) $row->cf_amount, 0.01);     // paid in cash the same month
        }
        $this->assertSame([0, 5], [(int) $rows->first()->month_index, (int) $rows->last()->month_index]);
    }

    /** A branch expense of 1,000 a month over the whole study (or the months given), with the payment policy given. */
    private function branchExpense(string $preset, array $tranches = [['pct' => 100, 'days' => 0]], string $end = '2027-12-31'): array
    {
        return [
            'expense_category' => 'Rent', 'expense_name' => 'Office', 'start_date' => '2026-01-01', 'end_date' => $end,
            'monthly_amount' => 1000, 'payment_terms' => json_encode(['preset' => $preset, 'tranches' => $tranches]),
        ];
    }

    /** The results page of the study: [monthly figures, expense lines]. */
    private function resultsPage($user, $study): array
    {
        $props = $this->props($this->actingAs($user)->get($this->studyUrl($study->company_id, $study->id, 'results'))->assertOk());

        return [$props['monthly'], $props['expenseLines']];
    }

    // 1,000 a month paid quarterly in advance: 3,000 paid in January, April, July… so the prepaid balance is 2,000 at
    // the end of January, 1,000 in February and 0 in March. The month's change (+2,000, −1,000, −1,000) was shown as the
    // balance, so the balance sheet was out by 0, −2,000, −1,000 every quarter. The cash does not change.
    public function test_a_branch_expense_paid_quarterly_in_advance_is_a_prepaid_balance_every_month(): void
    {
        [, $user, $study] = $this->calculated([], ['branch_expenses' => [$this->branchExpense('quarterly')]]);
        [$monthly, $lines] = $this->resultsPage($user, $study);

        $this->assertSame('bs_deb_mf_expense_0', collect($lines)->firstWhere('key', 'mf_expense_0')['bs_deb_key']);
        foreach (array_keys($monthly) as $i => $month) {
            $prepaid = [2000, 1000, 0][$i % 3];
            $this->assertEqualsWithDelta($prepaid, $monthly[$month]['bs_deb_mf_expense_0'], 0.01, "prepaid of {$month}");
            $this->assertEqualsWithDelta($prepaid, $monthly[$month]['bs_other_debtors'], 0.01, "other debtors of {$month}");
            $this->assertEqualsWithDelta(0, $monthly[$month]['bs_other_creditors'], 0.01, "other creditors of {$month}");
            $this->assertEqualsWithDelta($i % 3 === 0 ? -3000 : 0, $monthly[$month]['cf_mf_expense_0'] ?? 0, 0.01, "paid in {$month}");   // cash out is negative
            $this->assertEqualsWithDelta(0, $monthly[$month]['bs_check'], 0.05, "balance sheet of {$month}");
        }
    }

    // 1,000 a month paid 60 days later: each month's 1,000 is paid two months after it (the last ones in December 2027,
    // the study's last month), so the payable is 1,000 in January and 2,000 after. The month's change was shown as the
    // balance: 1,000 in January and February, then nothing, so the balance sheet was out by 1,000, then 2,000.
    public function test_a_branch_expense_paid_60_days_later_is_a_payable_balance_every_month(): void
    {
        [, $user, $study] = $this->calculated([], ['branch_expenses' => [$this->branchExpense('custom', [['pct' => 100, 'days' => 60], ['pct' => 0, 'days' => 0], ['pct' => 0, 'days' => 0]])]]);
        [$monthly, $lines] = $this->resultsPage($user, $study);

        $this->assertSame('bs_cred_mf_expense_0', collect($lines)->firstWhere('key', 'mf_expense_0')['bs_cred_key']);
        foreach (array_keys($monthly) as $i => $month) {
            $payable = $i === 0 ? 1000 : ($i === 23 ? 0 : 2000);
            $paid    = $i < 2 ? 0 : ($i === 23 ? 3000 : 1000);
            $this->assertEqualsWithDelta($payable, $monthly[$month]['bs_cred_mf_expense_0'], 0.01, "payable of {$month}");
            $this->assertEqualsWithDelta($payable, $monthly[$month]['bs_other_creditors'], 0.01, "other creditors of {$month}");
            $this->assertEqualsWithDelta(0, $monthly[$month]['bs_other_debtors'], 0.01, "other debtors of {$month}");
            $this->assertEqualsWithDelta(-$paid, $monthly[$month]['cf_mf_expense_0'] ?? 0, 0.01, "paid in {$month}");
            $this->assertEqualsWithDelta(0, $monthly[$month]['bs_check'], 0.05, "balance sheet of {$month}");
        }
    }

    // The calculation writes no row for a month with nothing in it: 1,000 of January paid 90 days later is still owed in
    // February and March (no row), and paid in April. Those months showed no payable.
    public function test_a_payable_stays_through_the_months_with_nothing_written(): void
    {
        [, $user, $study] = $this->calculated([], ['branch_expenses' => [$this->branchExpense('custom', [['pct' => 100, 'days' => 90]], '2026-01-31')]]);
        $this->assertSame([0, 3], DB::table('microfinance_branch_expense_results')->where('study_id', $study->id)->orderBy('month_index')->pluck('month_index')->all());
        [$monthly] = $this->resultsPage($user, $study);

        foreach (['2026-01' => 1000, '2026-02' => 1000, '2026-03' => 1000, '2026-04' => 0, '2026-05' => 0] as $month => $payable) {
            $this->assertEqualsWithDelta($payable, $monthly[$month]['bs_other_creditors'], 0.01, "other creditors of {$month}");
            $this->assertEqualsWithDelta($payable, $monthly[$month]['bs_cred_mf_expense_0'], 0.01, "payable of {$month}");
        }
        $this->assertEqualsWithDelta(-1000, $monthly['2026-04']['cf_mf_expense_0'], 0.01);
        foreach ($monthly as $month => $row) {
            $this->assertEqualsWithDelta(0, $row['bs_check'], 0.05, "balance sheet of {$month}");
        }
    }

    // a branch expense paid in cash leaves no balance and no sub-line, as before
    public function test_a_branch_expense_paid_in_cash_has_no_balance(): void
    {
        [, $user, $study] = $this->calculated([], ['branch_expenses' => [$this->branchExpense('cash')]]);
        [$monthly, $lines] = $this->resultsPage($user, $study);

        $line = collect($lines)->firstWhere('key', 'mf_expense_0');
        $this->assertNull($line['bs_deb_key']);
        $this->assertNull($line['bs_cred_key']);
        foreach ($monthly as $month => $row) {
            $this->assertEqualsWithDelta(-1000, $row['cf_mf_expense_0'], 0.01, "paid in {$month}");
            $this->assertEqualsWithDelta(0, $row['bs_other_debtors'] + $row['bs_other_creditors'], 0.01, $month);
            $this->assertArrayNotHasKey('bs_deb_mf_expense_0', $row, 'no balance lines are sent for it');
            $this->assertArrayNotHasKey('bs_cred_mf_expense_0', $row);
            $this->assertEqualsWithDelta(0, $row['bs_check'], 0.05, "balance sheet of {$month}");
        }
    }

    // Two expenses with the same name are one line of the statements. When the first has no balance (paid in cash) and the
    // second has one (quarterly in advance), the second's prepaid balance went to an empty key and the line had no
    // balance sub-line, so Other Debtors showed 2,000 with nothing under it. The line keeps the second's balance.
    public function test_two_branch_expenses_of_one_name_keep_the_balance_of_the_second_when_the_first_has_none(): void
    {
        [, $user, $study] = $this->calculated([], ['branch_expenses' => [$this->branchExpense('cash'), $this->branchExpense('quarterly')]]);
        [$monthly, $lines] = $this->resultsPage($user, $study);

        $office = array_values(array_filter($lines, fn ($l) => $l['label'] === 'Rent — Office'));
        $this->assertCount(1, $office, 'one line for the name');
        $this->assertNotNull($office[0]['bs_deb_key'], 'the line has its prepaid sub-line');
        foreach (array_keys($monthly) as $i => $month) {
            $prepaid = [2000, 1000, 0][$i % 3];
            $this->assertArrayNotHasKey('', $monthly[$month]);
            $this->assertEqualsWithDelta($prepaid, $monthly[$month][$office[0]['bs_deb_key']] ?? 0, 0.01, "prepaid of {$month}");
            $this->assertEqualsWithDelta($prepaid, $monthly[$month]['bs_other_debtors'], 0.01, "other debtors of {$month}");
            $this->assertEqualsWithDelta(2000, $monthly[$month][$office[0]['key']], 0.01, "both expenses in the line, {$month}");
            $this->assertEqualsWithDelta(0, $monthly[$month]['bs_check'], 0.05, "balance sheet of {$month}");
        }
    }

    // ── Repeating and status ─────────────────────────────────────────────────

    public function test_calculating_twice_does_not_double_the_results(): void
    {
        [, $user, $study, $url] = $this->calculated();

        $this->actingAs($user)->post($url . '/calculate')->assertRedirect();

        $this->assertSame(24, DB::table('microfinance_projection_results')->where('study_id', $study->id)->where('source', 'existing')->count());
        $this->assertEqualsWithDelta(1000000, $this->total('new_disbursements', $study->id), 0.01);
    }

    public function test_the_section_walks_through_saved_and_calculated(): void
    {
        $this->months = 24;
        [, $user, $study, $url] = $this->streamSetup('micro_finance', 'sales/microfinance', ['general_assumptions' => ['cbe_corridor' => $this->filled(22)]]);

        $this->actingAs($user)->post($url . '/save', $this->body())->assertRedirect();
        $this->assertSame(['is_saved' => true, 'is_calculated' => false, 'needs_recalculation' => false], $this->sectionFlags($study->id, 'micro_finance'));

        $this->actingAs($user)->post($url . '/calculate')->assertRedirect();
        $this->assertSame(['is_saved' => true, 'is_calculated' => true, 'needs_recalculation' => false], $this->sectionFlags($study->id, 'micro_finance'));
    }

    public function test_a_user_of_another_company_cannot_use_this_study(): void
    {
        [, , , $url] = $this->calculated();
        $stranger = $this->makeUser('manager', $this->makeCompany());

        $this->assertContains($this->actingAs($stranger)->post($url . '/calculate')->getStatusCode(), [403, 404]);
    }
}
