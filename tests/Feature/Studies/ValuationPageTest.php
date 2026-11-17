<?php

namespace Tests\Feature\Studies;

use Illuminate\Support\Facades\DB;
use Tests\Concerns\ActsOnStudies;
use Tests\Concerns\BuildsCompany;
use Tests\Concerns\BuildsStreamPages;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  FinVero NBFS — The Valuation page
//  Location: tests/Feature/Studies/ValuationPageTest.php
//
//  Example: a 3-year study (2026-2028). The company buys Sukuk of 1,000,000 in January 2026 (12 %, 36 months), so every
//  year earns about 120,000, and it pays 2 managers (net 10,000, taxes 10 %, social insurance 20 %).
//  Cost of equity 15 %, perpetual growth 3 %, revenue multiple 2 (weight 20), EBITDA multiple 4 (weight 10),
//  P/BV multiple 1.5 (weight 30) → the DCF weight is what is left: 40.
//
//  Business rules proven here:
//   • Valuation exists only for studies of 3 years or more (shorter studies go back to the results)
//   • Free cash flow = net profit + depreciation − capex; each year is discounted at the cost of equity
//   • Terminal value = last free cash flow × (1 + g) / (cost of equity − g), discounted from the last year
//   • Revenue / EBITDA / book-value methods = last year's figure × the multiple
//   • The DCF weight is 100 minus the other weights; the blended value is the weighted average
//   • The sensitivity table's middle cell is the DCF itself and every other cell re-discounts each year exactly
// ══════════════════════════════════════════════════════════════════
class ValuationPageTest extends TestCase
{
    use ActsOnStudies;
    use BuildsCompany;
    use BuildsStreamPages;

    private function ga(array $o = []): array
    {
        return array_merge([
            'credit_interest'            => array_fill(0, 36, 0),
            'reserve'                    => ['legal_reserve_rate' => 0],
            'cost_of_equity_pct'         => 15,
            'perpetual_growth_rate_pct'  => 3,
            'revenues_multiplier'        => 2,
            'revenues_multiplier_weight' => 20,
            'ebitda_multiplier'          => 4,
            'ebitda_multiplier_weight'   => 10,
            'equity_multiplier'          => 1.5,
            'equity_multiplier_weight'   => 30,
        ], $o);
    }

    /** @return array{0:\App\Models\User,1:\App\Models\FinancialStudy,2:string} */
    private function threeYearStudy(array $ga = [], int $years = 3): array
    {
        [$company, $user, $study, $url] = $this->streamSetup('sukuk', 'sales/sukuk', [
            'duration_years'      => $years,
            'study_end_date'      => (2025 + $years) . '-12-31',
            'corporate_tax_rate'  => 0,
            'general_assumptions' => $this->ga($ga),
        ]);
        $months = $years * 12;

        $this->actingAs($user)->post($url, ['rows' => [[
            'issuer_name' => 'Gov', 'sukuk_structure' => 'ijara', 'distribution_rate' => 12, 'tenor_months' => 36,
            'distribution_frequency' => 'quarterly', 'purchase_price_pct' => 100,
            'monthly_amounts' => array_merge([1000000], array_fill(0, $months - 1, 0)),
            'ecl_rate_monthly' => array_fill(0, $months, 0), 'custody_fee_monthly' => array_fill(0, $months, 0),
            'funding_bank_pct' => array_fill(0, $months, 0), 'funding_oda_pct' => array_fill(0, $months, 0),
        ]]])->assertRedirect();
        $this->actingAs($user)->post($url . '/calculate')->assertRedirect();

        $mpUrl = $this->studyUrl($company, $study->id, 'manpower');
        $this->actingAs($user)->postJson($mpUrl, ['rows' => [[
            'title_name' => 'Manager', 'department_name' => 'Operations', 'net_salary' => 10000,
            'salary_taxes_pct' => 10, 'social_insurance_pct' => 20, 'annual_increase_pct' => 0,
            'y1_count' => array_fill(0, 12, 2), 'y2_count' => array_fill(0, 12, 2), 'annual_count' => array_fill(0, max(1, $years - 2), 2),
        ]]])->assertOk();
        $this->actingAs($user)->postJson($mpUrl . '/calculate')->assertOk();

        DB::table('study_opening_balances')->insert([
            'financial_study_id' => $study->id, 'cash_bank' => 5000000,
            'equity_data' => json_encode(['paid_up_capital' => 5000000]), 'fixed_assets' => json_encode([]),
            'portfolio' => json_encode([]), 'liabilities_data' => json_encode([]),
        ]);
        DB::table('financial_studies')->where('id', $study->id)->update(['products' => json_encode(['sukuk'])]);

        return [$user, $study, $this->studyUrl($company, $study->id, 'valuation')];
    }

    private function page(): array
    {
        [$user, , $url] = $this->threeYearStudy();

        return $this->props($this->actingAs($user)->get($url)->assertOk());
    }

    public function test_a_study_shorter_than_three_years_goes_back_to_the_results(): void
    {
        [$user, , $url] = $this->threeYearStudy([], 2);

        $this->actingAs($user)->get($url)->assertRedirect();
    }

    public function test_the_page_opens_with_one_bucket_per_year_and_the_assumptions_of_the_study(): void
    {
        [$user, , $url] = $this->threeYearStudy();
        $response = $this->actingAs($user)->get($url)->assertOk();
        $props    = $this->props($response);

        $this->assertSame('FinancialStudies/Valuation', $this->pageName($response));
        $this->assertSame(['2026', '2027', '2028'], array_map('strval', $props['years']));
        $this->assertEqualsWithDelta(15, $props['assumptions']['cost_of_equity_pct'], 0.0001);
        $this->assertEqualsWithDelta(3, $props['assumptions']['perpetual_growth_rate_pct'], 0.0001);
        $this->assertEqualsWithDelta(2, $props['assumptions']['rev_multiplier'], 0.0001);
    }

    public function test_the_yearly_figures_come_from_the_statements(): void
    {
        $props = $this->page();

        // Sukuk income of 2028 (a leap year: 366 days) = 1,000,000 × 12 % × 366 / 360
        $this->assertEqualsWithDelta(122000, $props['yearBuckets']['2028']['total_revenue'], 0.5);
        // Manpower: 2 × 10,000 ÷ (1 − 10 % − 20 %) × 12 months = 342,857.14 a year (the gross-up of phase 4; it used to be
        // 2 × 10,000 × (1 + 10 % + 20 %) × 12 = 312,000)
        $this->assertEqualsWithDelta(-342857.14 + 1000000 * 0.12 * 365 / 360, $props['yearBuckets']['2026']['net_profit'], 1.0);
    }

    public function test_the_free_cash_flow_is_net_profit_plus_depreciation_less_capex_and_is_discounted_each_year(): void
    {
        $dcf = $this->page()['dcfData'];

        foreach ($dcf['rows'] as $i => $row) {
            $this->assertEqualsWithDelta($row['np'] + $row['dep'] - $row['capex'], $row['fcf'], 1.0, "year {$row['year']}");
            $this->assertEqualsWithDelta(1 / pow(1.15, $i + 1), $row['df'], 0.0001, "discount factor of year {$row['year']}");
            $this->assertEqualsWithDelta($dcf['fcfs'][$i] / pow(1.15, $i + 1), $row['pv'], 1.0);
        }
    }

    // The amortisation of an opening right-of-use asset is a non-cash charge in the net profit since fix R1, so the
    // free cash flow adds it back like the depreciation (it used to lower the free cash flow by the whole charge).
    // Example: 360,000 amortised in 2026 (30,000 a month): 2026's net profit is 360,000 lower, its cash flow is not.
    public function test_the_free_cash_flow_adds_back_the_amortisation_of_the_opening_right_of_use_assets(): void
    {
        [$user, $study, $url] = $this->threeYearStudy();
        $without = $this->props($this->actingAs($user)->get($url)->assertOk())['dcfData']['rows'][0];

        $schedule = array_map(fn (int $m) => ['month' => sprintf('2026-%02d', $m), 'amount' => 30000], range(1, 12));
        DB::table('study_opening_balances')->where('financial_study_id', $study->id)->update([
            'rou_assets' => json_encode([['label' => 'Branch leases', 'amount' => 360000, 'settlement_schedule' => $schedule]]),
            'equity_data' => json_encode(['paid_up_capital' => 5360000]),
        ]);
        $with = $this->props($this->actingAs($user)->get($url)->assertOk())['dcfData']['rows'][0];

        $this->assertEqualsWithDelta($without['np'] - 360000, $with['np'], 1.0);
        $this->assertEqualsWithDelta($without['dep'] + 360000, $with['dep'], 1.0);
        $this->assertEqualsWithDelta($without['fcf'], $with['fcf'], 1.0);
    }

    public function test_the_terminal_value_is_the_gordon_growth_of_the_last_year_discounted_to_today(): void
    {
        $dcf = $this->page()['dcfData'];

        $lastFcf  = end($dcf['fcfs']);
        $terminal = $lastFcf * 1.03 / (0.15 - 0.03);
        $this->assertEqualsWithDelta($terminal, $dcf['terminal_value'], 1.0);
        $this->assertEqualsWithDelta($terminal / pow(1.15, 3), $dcf['terminal_pv'], 1.0);
        $this->assertEqualsWithDelta($dcf['pre_terminal_pv'] + $dcf['terminal_pv'], $dcf['total_dcf'], 2.0);
    }

    public function test_the_multiple_methods_use_the_last_year_figures(): void
    {
        $props   = $this->page();
        $last    = $props['yearBuckets']['2028'];
        $methods = array_column($props['methods'], null, 'key');

        $this->assertEqualsWithDelta($last['total_revenue'] * 2, $methods['rev']['value'], 1.0);
        $this->assertEqualsWithDelta($last['ebitda'] * 4, $methods['ebitda']['value'], 1.0);
        $this->assertEqualsWithDelta($last['last_equity'] * 1.5, $methods['pbv']['value'], 1.0);
        $this->assertEqualsWithDelta(244000, $methods['rev']['value'], 5.0, '122,000 × 2');
    }

    public function test_the_ebitda_multiple_is_applied_to_the_ebitda_after_the_ecl(): void
    {
        // Phase 8 moved the ECL below EBITDA on the income statement; the valuation stays on the EBITDA after the ECL (the
        // user's decision: moving a line does not change the value of the company). Example: an ECL of 10,000 a month in
        // 2028 → 120,000. EBITDA of 2028 on the statements = Sukuk income 122,000 (366 days) − manpower 342,857.14
        // = −220,857.14; after the ECL −340,857.14; × the multiple 4 = −1,363,428.56.
        [$user, $study, $url] = $this->threeYearStudy();
        foreach (range(1, 12) as $month) {
            DB::table('leasing_projection_results')->insert(['study_id' => $study->id, 'month' => sprintf('2028-%02d-01', $month), 'ecl_provision' => 10000]);
        }
        DB::table('financial_studies')->where('id', $study->id)->update(['products' => json_encode(['sukuk', 'leasing'])]);

        $props   = $this->props($this->actingAs($user)->get($url)->assertOk());
        $last    = $props['yearBuckets']['2028'];
        $methods = array_column($props['methods'], null, 'key');

        $this->assertEqualsWithDelta(120000, $last['ecl_provision'], 0.01);
        $this->assertEqualsWithDelta(-220857.14, $last['ebitda'], 1.0, 'the ECL is not in the EBITDA of the statements');
        $this->assertEqualsWithDelta(-340857.14, $last['ebitda_after_ecl'], 1.0);
        // the EBITDA before phase 8: EBIT + depreciation + amortisation (EBIT did not move with the presentation)
        $this->assertEqualsWithDelta($last['ebit'] + $last['total_depreciation'] + $last['ob_rou_amortisation'], $last['ebitda_after_ecl'], 0.01);
        $this->assertEqualsWithDelta(-1363428.56, $methods['ebitda']['value'], 5.0);
    }

    public function test_the_dcf_weight_is_what_the_other_weights_leave(): void
    {
        $props = $this->page();

        $this->assertEqualsWithDelta(40, $props['assumptions']['dcf_weight'], 0.0001);
        $this->assertEqualsWithDelta(100.0, array_sum(array_column($props['methods'], 'weight')), 0.0001);
    }

    public function test_the_blended_value_is_the_weighted_average_of_the_four_methods(): void
    {
        $props = $this->page();

        $expected = 0.0;
        foreach ($props['methods'] as $m) {
            $expected += $m['value'] * $m['weight'] / 100;
        }
        $this->assertEqualsWithDelta($expected, $props['blendedValue'], 2.0);
    }

    public function test_weights_above_one_hundred_leave_no_weight_for_the_dcf(): void
    {
        [$user, , $url] = $this->threeYearStudy(['revenues_multiplier_weight' => 60, 'ebitda_multiplier_weight' => 30, 'equity_multiplier_weight' => 30]);

        $props = $this->props($this->actingAs($user)->get($url)->assertOk());

        $this->assertEqualsWithDelta(0, $props['assumptions']['dcf_weight'], 0.0001, 'never negative');
    }

    public function test_the_middle_cell_of_the_sensitivity_table_is_the_dcf_value(): void
    {
        $props = $this->page();
        $s     = $props['sensitivity'];

        $this->assertEqualsWithDelta($props['dcfData']['total_dcf'], $s['rows'][2]['cols'][2], 2.0);
        $this->assertEqualsWithDelta(15.0, $s['rows'][2]['rate'], 0.0001);
        $this->assertCount(5, $s['rows']);
        $this->assertCount(5, $s['rows'][0]['cols']);
    }

    public function test_every_sensitivity_cell_re_discounts_each_year_exactly(): void
    {
        $dcf = $this->page();
        $fcfs = $dcf['dcfData']['fcfs'];
        $last = end($fcfs);

        // discount rate 16 % (row 3), growth 3.5 % (column 3)
        $rate = 0.16;
        $g    = 0.035;
        $pv   = 0.0;
        foreach ($fcfs as $i => $f) {
            $pv += $f / pow(1 + $rate, $i + 1);
        }
        $expected = $pv + ($last * (1 + $g) / ($rate - $g)) / pow(1 + $rate, 3);

        $this->assertEqualsWithDelta($expected, $dcf['sensitivity']['rows'][3]['cols'][3], 2.0);
    }

    public function test_a_higher_discount_rate_gives_a_lower_value_when_cash_flows_are_positive(): void
    {
        // the same shape with a bigger Sukuk so that profit is positive
        [$company, $user, $study, $url] = $this->streamSetup('sukuk', 'sales/sukuk', [
            'duration_years' => 3, 'study_end_date' => '2028-12-31', 'corporate_tax_rate' => 0, 'general_assumptions' => $this->ga(),
        ]);
        $this->actingAs($user)->post($url, ['rows' => [[
            'issuer_name' => 'Gov', 'sukuk_structure' => 'ijara', 'distribution_rate' => 12, 'tenor_months' => 36,
            'distribution_frequency' => 'quarterly', 'purchase_price_pct' => 100,
            'monthly_amounts' => array_merge([1000000], array_fill(0, 35, 0)),
            'ecl_rate_monthly' => array_fill(0, 36, 0), 'custody_fee_monthly' => array_fill(0, 36, 0),
            'funding_bank_pct' => array_fill(0, 36, 0), 'funding_oda_pct' => array_fill(0, 36, 0),
        ]]]);
        $this->actingAs($user)->post($url . '/calculate');
        DB::table('study_opening_balances')->insert([
            'financial_study_id' => $study->id, 'cash_bank' => 5000000,
            'equity_data' => json_encode(['paid_up_capital' => 5000000]), 'fixed_assets' => json_encode([]),
            'portfolio' => json_encode([]), 'liabilities_data' => json_encode([]),
        ]);
        DB::table('financial_studies')->where('id', $study->id)->update(['products' => json_encode(['sukuk'])]);

        $props = $this->props($this->actingAs($user)->get($this->studyUrl($company, $study->id, 'valuation'))->assertOk());

        $this->assertGreaterThan(0, end($props['dcfData']['fcfs']), 'income with no costs is positive');
        $col = $props['sensitivity']['rows'];
        $this->assertGreaterThan($col[4]['cols'][2], $col[0]['cols'][2], '13 % must be worth more than 17 %');
    }

    public function test_another_company_cannot_open_the_valuation(): void
    {
        [, $study] = $this->threeYearStudy();
        $stranger  = $this->makeUser('manager', $this->makeCompany());

        $status = $this->actingAs($stranger)->get($this->studyUrl($stranger->company_id, $study->id, 'valuation'))->getStatusCode();

        $this->assertContains($status, [403, 404]);
    }
}
