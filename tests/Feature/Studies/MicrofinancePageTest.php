<?php

namespace Tests\Feature\Studies;

use App\Http\Controllers\MicrofinanceProjectionController;
use App\Services\LoanEngine;
use Illuminate\Support\Facades\DB;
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
//   • The client pays a FLAT rate converted to the equivalent decreasing rate, fixed at origination
//   • The bank loan follows CBE + the microfinance margin and DOES follow corridor changes
//   • The ODA loan is CBE + the ODA margin of the General Assumptions
//   • Admin fee once at disbursement; setup fee at disbursement and again after the setup-fee duration
//   • ECL reserve = ECL rate × outstanding portfolio; the provision is the monthly change
//   • The results table numbers its months 0, 1, 2 … (0 = January 2026)
// ══════════════════════════════════════════════════════════════════
class MicrofinancePageTest extends TestCase
{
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

    private function client(float $principal = 1000000, float $flat = 24, int $tenor = 24, int $grace = 0): array
    {
        return LoanEngine::generate([
            'principal' => $principal, 'annual_rate' => MicrofinanceProjectionController::flatToDecreasing($flat, max(1, $tenor - $grace)),
            'term_months' => $tenor, 'grace_months' => $grace, 'disbursement_date' => '2026-01-01',
            'schedule_type' => 'normal', 'payment_timing' => 'end', 'installment_interval' => 'monthly',
            'step_pct' => 0, 'step_interval' => 'annual', 'corridor_changes' => [],
        ])['schedule'];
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

    public function test_the_setup_fee_is_charged_at_disbursement_and_again_after_the_setup_fee_duration(): void
    {
        [, , $study] = $this->calculated();

        $this->assertEqualsWithDelta(10000, (float) $this->res($study->id, 0)->setup_fee_income, 0.01);   // 1 % of 1,000,000

        $opening = 0.0;
        foreach ($this->payments($this->client()) as $row) {
            if ($this->idx($row) === 12) {
                $opening = (float) $row['opening_balance'];
            }
        }
        $this->assertGreaterThan(0, $opening);
        $this->assertEqualsWithDelta($opening * 0.01, (float) $this->res($study->id, 12)->setup_fee_income, 0.05);   // 1 % of what is still owed
        $this->assertEqualsWithDelta(0, (float) $this->res($study->id, 6)->setup_fee_income, 0.01);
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

    public function test_a_loan_with_a_grace_period_follows_the_same_schedule_as_the_loan_engine(): void
    {
        [, , $study] = $this->calculated([$this->mfRow(['grace_months' => 6])], [], [], 3);

        foreach ($this->payments($this->client(1000000, 24, 24, 6)) as $row) {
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

    public function test_branch_staff_cost_is_headcount_times_net_salary_times_taxes_and_insurance(): void
    {
        [, , $study] = $this->calculated([], [
            'manpower' => [['title' => 'Branch Manager', 'net_salary' => 10000, 'initial_count' => 2, 'hiring' => $this->at([3 => 1])]],
        ], ['salary_tax_rate' => 10, 'social_insurance_rate' => 11]);

        $this->assertEqualsWithDelta(2 * 10000 * 1.21, (float) $this->res($study->id, 0)->manpower_cost, 0.01);
        $this->assertEqualsWithDelta(2 * 10000 * 1.21, (float) $this->res($study->id, 2)->manpower_cost, 0.01);
        $this->assertEqualsWithDelta(3 * 10000 * 1.21, (float) $this->res($study->id, 3)->manpower_cost, 0.01);   // the hire joins in April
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
