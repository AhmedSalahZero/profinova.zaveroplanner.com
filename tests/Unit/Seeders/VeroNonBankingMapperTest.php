<?php

namespace Tests\Unit\Seeders;

use App\Http\Controllers\MicrofinanceProjectionController;
use Database\Seeders\Support\VeroNonBanking\VeroFixture;
use Database\Seeders\Support\VeroNonBanking\VeroToFinVeroMapper;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

// ══════════════════════════════════════════════════════════════════
//  FinVero NBFS — translating Vero Analysis studies into FinVero screens
//  Location: tests/Unit/Seeders/VeroNonBankingMapperTest.php
//
//  Rule: every number a user typed into Vero (study 140 "Maak Outlook",
//  study 85 "Misr Finance 5 Yrs 2026_2030") reaches the FinVero screen
//  body unchanged; what FinVero cannot hold is listed as an approximation.
// ══════════════════════════════════════════════════════════════════
class VeroNonBankingMapperTest extends TestCase
{
    private function mapper(int $veroStudyId, array $ids = []): VeroToFinVeroMapper
    {
        $fixture = VeroFixture::study($veroStudyId);
        $masters = VeroFixture::masters()['companies'][(string) $fixture['studies']['company_id']];

        return new VeroToFinVeroMapper($fixture, $masters, $ids);
    }

    /** FinVero title ids for every Vero position of the study's company, as the seeder creates them (1000 + Vero id). */
    private function titleIds(int $veroStudyId): array
    {
        $fixture = VeroFixture::study($veroStudyId);
        $positions = VeroFixture::masters()['companies'][(string) $fixture['studies']['company_id']]['positions'] ?? [];

        return ['titles' => array_combine(array_map(fn ($p) => (int) $p['id'], $positions), array_map(fn ($p) => 1000 + (int) $p['id'], $positions))];
    }

    private function expected(int $veroStudyId, string $key): float
    {
        return (float) VeroFixture::study($veroStudyId)['expected'][$key];
    }

    /** @param list<array<string,mixed>> $rows */
    private function total(array $rows, string $key): float
    {
        return array_sum(array_map(fn (array $r) => is_array($r[$key]) ? array_sum($r[$key]) : (float) $r[$key], $rows));
    }

    // ── New-study form ───────────────────────────────────────────────

    public function test_study_85_is_a_five_year_study_with_five_streams_and_valuation_weights_that_sum_to_100(): void
    {
        $form = $this->mapper(85)->studyForm();

        $this->assertSame('Misr Finance 5 Yrs 2026_2030', $form['name']);
        $this->assertSame('2026-01', $form['start_date']);
        $this->assertSame(5, $form['duration_years']);
        $this->assertSame('multiyear', $form['study_type']);
        $this->assertSame([20.0, 20.0, 10.0], [$form['corporate_tax_rate'], $form['salary_tax_rate'], $form['social_insurance_rate']]);
        $this->assertSame(['leasing', 'direct_factoring', 'reverse_factoring', 'ijara_mortgage', 'portfolio_mortgage'], $form['revenue_streams']);
        $this->assertEqualsWithDelta(100.0, $form['revenues_multiplier_weight'] + $form['ebitda_multiplier_weight'] + $form['equity_multiplier_weight'], 0.001);
        $this->assertSame(3.0, $form['equity_multiplier']);
        $this->assertSame(2.0, $form['perpetual_growth_rate_pct']);
    }

    public function test_study_140_is_a_one_year_microfinance_study_with_no_taxes_and_no_valuation_fields(): void
    {
        $form = $this->mapper(140)->studyForm();

        $this->assertSame('Maak Outlook', $form['name']);
        $this->assertSame(['micro_finance'], $form['revenue_streams']);
        $this->assertSame([1, 'annual'], [$form['duration_years'], $form['study_type']]);
        $this->assertSame([0.0, 0.0, 0.0], [$form['corporate_tax_rate'], $form['salary_tax_rate'], $form['social_insurance_rate']]);
        $this->assertArrayNotHasKey('equity_multiplier_weight', $form);
    }

    // ── General assumptions ──────────────────────────────────────────

    public function test_study_85_general_assumptions_carry_the_corridor_by_year_and_the_vero_margins(): void
    {
        $ga = $this->mapper(85)->generalAssumptions();

        foreach (['cbe_corridor', 'cbe_changes', 'margin_leasing', 'odas_margin', 'credit_interest', 'cash_fixed', 'cash_disbursement', 'cash_costs'] as $key) {
            $this->assertCount(60, $ga[$key], "{$key} must have one value per study month, or the page resets it");
        }
        foreach (['profit_employee_share', 'profit_bod_share', 'profit_first_dividend', 'profit_dividend_payout', 'profit_dividend_type'] as $key) {
            $this->assertCount(5, $ga[$key], "{$key} must have one value per study year");
        }

        $this->assertSame([22.0, 20.0, 18.0, 18.0, 18.0], [$ga['cbe_corridor'][0], $ga['cbe_corridor'][12], $ga['cbe_corridor'][24], $ga['cbe_corridor'][36], $ga['cbe_corridor'][59]]);
        $this->assertSame(array_fill(0, 60, 0.0), $ga['cbe_changes']);
        foreach (['margin_leasing', 'margin_direct_factoring', 'margin_reverse_factoring', 'margin_ijara_mortgage', 'margin_portfolio_mortgage'] as $key) {
            $this->assertSame(array_fill(0, 60, 1.5), $ga[$key], $key);
        }
        $this->assertSame(array_fill(0, 60, 0.0), $ga['odas_margin'], 'Vero has no ODA margin for this study');
        $this->assertSame(array_fill(0, 60, 15.0), $ga['credit_interest']);
        $this->assertSame(array_fill(0, 60, 0.0), $ga['cash_fixed'], 'the page default of 1,000,000 must not leak in');
        $this->assertSame(['legal_reserve_rate' => 5.0, 'max_legal_reserve' => 50.0, 'fra_reserve_rate' => 0.0, 'max_fra_reserve' => 0.0], $ga['reserve']);
        $this->assertSame(array_fill(0, 5, 10.0), $ga['profit_employee_share']);
        $this->assertSame(array_fill(0, 5, 20.0), $ga['profit_dividend_payout']);
        $this->assertSame(array_fill(0, 5, 'cash'), $ga['profit_dividend_type']);
        $this->assertTrue($ga['general_assumptions_complete']);
    }

    public function test_study_140_general_assumptions_are_all_zero_rates(): void
    {
        $ga = $this->mapper(140)->generalAssumptions();

        foreach (['cbe_corridor', 'margin_micro', 'odas_margin', 'credit_interest', 'cash_fixed'] as $key) {
            $this->assertSame(array_fill(0, 12, 0.0), $ga[$key], $key);
        }
        $this->assertCount(1, $ga['profit_employee_share']);
    }

    public function test_a_legacy_flat_margin_list_applies_to_every_stream(): void
    {
        $fixture = VeroFixture::study(85);
        $fixture['general_and_reserve_assumptions']['bank_lending_margin_rates'] = array_fill(0, 60, '1.25');
        $ga = (new VeroToFinVeroMapper($fixture, VeroFixture::masters()['companies']['31']))->generalAssumptions();

        $this->assertSame(1.25, $ga['margin_leasing'][0]);
        $this->assertSame(1.25, $ga['margin_portfolio_mortgage'][59]);
    }

    // round 3: a rate saved for fewer months than the study keeps its last value, as Vero reads a month with nothing
    // saved (HArr::valueAtOrBefore); it was 0. Study 140 (12 months) with the corridor saved for 9 (20 % from April):
    // months 9–11 are 20 %, not 0. An amount is not carried: nothing is lent in a month with nothing saved.
    public function test_a_rate_saved_for_fewer_months_than_the_study_keeps_its_last_value(): void
    {
        $fixture = VeroFixture::study(140);
        $fixture['general_and_reserve_assumptions']['cbe_lending_corridor_rates'] = array_merge(array_fill(0, 3, '22'), array_fill(0, 6, '20'));
        $fixture['general_and_reserve_assumptions']['cbe_base_lending_corridor_rates'] = null;
        $mapper = new VeroToFinVeroMapper($fixture, VeroFixture::masters()['companies'][(string) $fixture['studies']['company_id']]);

        $ga = $mapper->generalAssumptions();
        $this->assertSame([22.0, 20.0, 20.0, 20.0], [$ga['cbe_corridor'][0], $ga['cbe_corridor'][8], $ga['cbe_corridor'][9], $ga['cbe_corridor'][11]]);
        $this->assertSame([0.0, 0.0], array_slice($mapper->monthly([5 => 1000]), 10, 2), 'an amount after the last saved month stays 0');
    }

    // round 3: a study ends in December of its last year, so study 85 (5 years) moved to July 2026 has 66 months over 6
    // calendar years: the manpower page gets a yearly headcount for each 12-month block after year 2 (4: months 24–65,
    // the last one 6 months; it got 3, so the last 6 months had nobody) and the profit distribution one value per
    // calendar year (6; it got 5)
    public function test_a_study_from_july_gets_every_staff_block_and_a_profit_input_per_calendar_year(): void
    {
        $fixture = VeroFixture::study(85);
        $fixture['studies']['study_start_date'] = '2026-07-01';
        $mapper = new VeroToFinVeroMapper($fixture, VeroFixture::masters()['companies'][(string) $fixture['studies']['company_id']]);

        $this->assertSame(66, $mapper->months());
        foreach ($mapper->manpowerRows() as $row) {
            $this->assertCount(4, $row['annual_count']);
            $this->assertCount(12, $row['y2_count']);
        }
        $ga = $mapper->generalAssumptions();
        $this->assertCount(6, $ga['profit_employee_share']);
        $this->assertCount(6, $ga['profit_dividend_type']);
    }

    // ── Revenue streams ──────────────────────────────────────────────

    public function test_every_stream_of_study_85_carries_exactly_the_vero_amounts(): void
    {
        $m = $this->mapper(85);

        $this->assertCount(12, $m->leasingRows());
        $this->assertEqualsWithDelta($this->expected(85, 'leasing_disbursements'), $this->total($m->leasingRows(), 'portfolio_by_year'), 0.01);
        $this->assertEqualsWithDelta($this->expected(85, 'direct_factoring_face_value'), $this->total($m->directFactoringRows(), 'face_value_monthly'), 0.01);
        $this->assertEqualsWithDelta($this->expected(85, 'reverse_factoring_disbursements'), $this->total($m->reverseFactoringRows(), 'portfolio_by_year'), 0.01);
        $this->assertEqualsWithDelta($this->expected(85, 'ijara_disbursements'), $this->total($m->ijaraRows(), 'portfolio_by_year'), 0.01);
        $this->assertEqualsWithDelta($this->expected(85, 'portfolio_mortgage_face_value'), $this->total($m->portfolioMortgageRows(), 'total_face_value'), 0.01);
    }

    public function test_direct_factoring_uses_the_invoice_face_value_not_veros_net_advance(): void
    {
        $rows = $this->mapper(85)->directFactoringRows();

        $this->assertSame(4_500_000_000.0, $this->total($rows, 'face_value_monthly'));
        $this->assertNotEqualsWithDelta($this->expected(85, 'direct_factoring_net_advances_vero'), $this->total($rows, 'face_value_monthly'), 1.0);
        $this->assertSame([30, 45, 60, 90, 120, 150, 180, 210, 270], array_column($rows, 'invoice_tenor_days'));
        $this->assertSame([2.0, 2.25, 2.5, 2.75, 3.0, 3.25, 3.5, 3.75, 4.0], array_column($rows, 'spread_rate'));
    }

    public function test_reverse_factoring_payment_structures_use_finvero_codes(): void
    {
        $rows = $this->mapper(85)->reverseFactoringRows();

        $this->assertSame(['m_interest_m_installment', 'm_interest_q_installment', 'q_interest_q_installment'], array_column($rows, 'payment_structure'));
        $this->assertSame([12, 12, 12], array_column($rows, 'tenor_months'));
        $this->assertSame([2.5, 2.75, 3.0], array_column($rows, 'spread_rate'));
    }

    public function test_an_unknown_reverse_factoring_structure_is_refused_instead_of_guessed(): void
    {
        $fixture = VeroFixture::study(85);
        $fixture['reverse_factoring_breakdowns'][0]['category'] = 'yearly-interest-and-principle';

        $this->expectException(InvalidArgumentException::class);
        (new VeroToFinVeroMapper($fixture, VeroFixture::masters()['companies']['31']))->reverseFactoringRows();
    }

    public function test_each_portfolio_mortgage_purchase_becomes_one_row_with_the_vero_margin(): void
    {
        $rows = $this->mapper(85)->portfolioMortgageRows();

        $this->assertSame([3, 9, 15, 21, 27, 33, 39, 45, 51, 57], array_column($rows, 'purchase_month'));
        $this->assertSame([250e6, 250e6, 360e6, 360e6, 490e6, 490e6, 650e6, 650e6, 800e6, 800e6], array_column($rows, 'total_face_value'));
        $this->assertSame(array_fill(0, 10, 60), array_column($rows, 'tenor_months'));
        $this->assertSame(array_fill(0, 10, 4.0), array_column($rows, 'spread_rate'));
    }

    public function test_funding_split_admin_fee_and_ecl_follow_vero_per_stream(): void
    {
        $m = $this->mapper(85);
        $expected = [
            'leasingRows' => [0.0, 100.0],
            'directFactoringRows' => [25.0, 75.0],
            'reverseFactoringRows' => [20.0, 80.0],
            'ijaraRows' => [20.0, 80.0],
            'portfolioMortgageRows' => [20.0, 80.0],
        ];
        foreach ($expected as $method => [$equity, $loans]) {
            foreach ($m->{$method}() as $row) {
                $this->assertSame(array_fill(0, 60, $equity), $row['funding_equity_pct'], $method);
                $this->assertSame(array_fill(0, 60, $loans), $row['funding_loans_pct'], $method);
                $this->assertSame(array_fill(0, 60, 1.0), $row['admin_fee_monthly'], $method);
                $this->assertSame(array_fill(0, 60, 1.0), $row['ecl_rate_monthly'], $method);
            }
        }
    }

    public function test_study_140_microfinance_lends_2250_loans_of_55000_a_month_from_september(): void
    {
        $body = $this->mapper(140)->microfinanceSave();

        $this->assertCount(1, $body['rows'], 'the 17 Vero product rows without any mix are left out');
        $row = $body['rows'][0];
        $this->assertSame([12, 0, 'by_odas'], [$row['tenor_months'], $row['grace_months'], $row['funded_by']]);
        $this->assertSame(array_merge(array_fill(0, 8, 0.0), array_fill(0, 4, 100.0)), $row['product_mix_monthly']);
        $this->assertSame(array_merge(array_fill(0, 8, 0.0), array_fill(0, 4, 55000.0)), $row['avg_amount_monthly']);
        $this->assertSame(26.0, $row['flat_rate_monthly'][8]);
        $this->assertSame([1.0, 12.0], [$row['setup_fee_rate_monthly'][8], $row['setup_fee_duration_monthly'][8]]);
        $this->assertSame(1, $body['existing_branches_count']);

        $this->assertCount(1, $body['loan_officers']);
        $officers = $body['loan_officers'][0];
        $this->assertSame(450, $officers['initial_count']);

        $disbursed = 0.0;
        for ($i = 0; $i < 12; $i++) {
            $loans = round($officers['initial_count'] * $officers['cases'][$i] * $row['product_mix_monthly'][$i] / 100);
            $disbursed += $loans * $row['avg_amount_monthly'][$i];
        }
        $this->assertSame($this->expected(140, 'microfinance_disbursements'), $disbursed);
    }

    /**
     * Study 140 with a batch of 3 new branches starting in September 2026 and operating from October, whose officer
     * template hires 2 officers per branch in their first month and 1 in the second, working 4 then 6 cases (Vero repeats
     * the last value), and a new-branches product taking 100 % of their cases.
     */
    private function mapperWithNewBranches(int $branches): VeroToFinVeroMapper
    {
        $fixture = VeroFixture::study(140);
        $fixture['new_branch_microfinance_opening_projections'] = [['id' => 1, 'start_date' => 8, 'operation_date' => 9, 'counts' => $branches]];
        $fixture['microfinance_loan_officers_cases_projects'][] = [
            'id' => 9001, 'type' => 'new-branches', 'existing_count' => null, 'existing_cases' => null,
            'hiring' => ['2', '1', '0', '0', '0', '0', '0', '0', '0', '0', '0', '0'], 'new_cases' => ['4', '6'],
        ];
        $product = $fixture['microfinance_product_sales_projects'][2];   // 12 months, 55,000, flat 26 %, by ODAs
        $product['type'] = 'new-branches';
        $product['product_mixes'] = $product['monthly_product_mixes'] = ['9' => '100.0', '10' => '100.0', '11' => '100.0'];
        $fixture['microfinance_product_sales_projects'][] = $product;
        $masters = VeroFixture::masters()['companies'][(string) $fixture['studies']['company_id']];

        return new VeroToFinVeroMapper($fixture, $masters);
    }

    public function test_new_branch_officers_are_a_position_per_hiring_month_with_the_batch_branches(): void
    {
        // round 2 (Vero study 109: 361 million of new-branch loans were not seeded). Hand-computed: 2 × 3 branches = 6
        // officers hired in October working 4, 6, 6 cases (24, 36, 36); 1 × 3 = 3 hired in November working 4, 6 (12, 18).
        $body = $this->mapperWithNewBranches(3)->microfinanceNewBranches();

        $this->assertSame([['start_date' => '2026-09', 'operation_date' => '2026-10', 'count' => 3]], $body['branch_openings']);
        $this->assertSame(['Loan Officer (new branches, hired 2026-10)', 'Loan Officer (new branches, hired 2026-11)'], array_column($body['new_loan_officers_hiring'], 'position'));
        $this->assertSame(array_merge(array_fill(0, 9, 0), [6, 0, 0]), $body['new_loan_officers_hiring'][0]['hiring_by_month']);
        $this->assertSame(array_merge(array_fill(0, 10, 0), [3, 0]), $body['new_loan_officers_hiring'][1]['hiring_by_month']);
        $this->assertSame(array_merge(array_fill(0, 9, 0.0), [4.0, 6.0, 6.0]), $body['new_loan_officers_cases'][0]['cases_by_month']);
        $this->assertSame(array_merge(array_fill(0, 10, 0.0), [4.0, 6.0]), $body['new_loan_officers_cases'][1]['cases_by_month']);

        $this->assertCount(1, $body['product_mix_config'], 'only the new-branches product');
        $this->assertSame(55000.0, $body['product_mix_config'][0]['avg_amount_monthly'][9]);
        $this->assertSame(100.0, $body['product_mix_config'][0]['product_mix_monthly'][9]);
        // the existing branches keep their own officers and product only
        $existing = $this->mapperWithNewBranches(3)->microfinanceSave();
        $this->assertCount(1, $existing['rows']);
        $this->assertSame(['Loan Officer'], array_column($existing['loan_officers'], 'title'));
    }

    public function test_a_batch_of_no_branches_saves_no_new_branches(): void
    {
        // 16 production studies have a batch of 0 branches (140 among them): the page stays unsaved, as before
        $this->assertNull($this->mapperWithNewBranches(0)->microfinanceNewBranches());
        $this->assertNull($this->mapper(140)->microfinanceNewBranches());
    }

    public function test_a_new_branches_position_is_hired_per_branch_from_each_batch_start(): void
    {
        // Vero's Study::newBranchesHiringCounts: Mth-1 of the template is the batch's start month (September), × 3
        // branches. Template 1, 2 → 3 hired in September and 6 in October, on top of 1 existing.
        $count = $this->mapperWithNewBranches(3)->headcount(['type' => 'new-branches', 'existing_count' => 1, 'hiring_counts' => ['1', '2']]);

        $this->assertSame(array_merge(array_fill(0, 8, 1), [4, 10, 10, 10]), $count);
        $this->assertSame(array_merge(array_fill(0, 1, 1), array_fill(1, 11, 3)), $this->mapperWithNewBranches(3)->headcount(['type' => 'general', 'existing_count' => 1, 'hiring_counts' => ['0', '2']]), 'a general position: calendar months');
    }

    public function test_study_140_microfinance_is_funded_entirely_by_odas(): void
    {
        $funding = $this->mapper(140)->microfinanceFunding()['funding'];

        $this->assertSame(array_fill(0, 12, 0.0), $funding['oda_equity_pct']);
        $this->assertSame(array_fill(0, 12, 100.0), $funding['oda_oda_pct']);
        $this->assertSame(array_fill(0, 12, 0.0), $funding['oda_rate'], 'corridor 0 + ODA margin 0');
    }

    public function test_finvero_converts_the_26_percent_flat_rate_like_vero_shows_it(): void
    {
        // Vero stores decrease_rates 44.97594453851023 for flat 26% over 12 months (display value).
        $vero = (float) VeroFixture::study(140)['microfinance_product_sales_projects'][2]['decrease_rates']['8'];

        $this->assertEqualsWithDelta($vero, MicrofinanceProjectionController::flatToDecreasing(26, 12) * 100, 1e-6);
    }

    // ── Manpower, expenses, fixed assets ─────────────────────────────

    public function test_study_85_headcount_month_by_month_matches_vero(): void
    {
        $rows = $this->mapper(85)->manpowerRows();
        $this->assertCount(22, $rows);

        $byMonth = [];
        for ($i = 0; $i < 60; $i++) {
            $byMonth[] = array_sum(array_map(fn (array $r) => $i < 12 ? $r['y1_count'][$i] : ($i < 24 ? $r['y2_count'][$i - 12] : $r['annual_count'][intdiv($i, 12) - 2]), $rows));
        }
        $this->assertSame(array_map('intval', VeroFixture::study(85)['expected']['headcount_by_month']), $byMonth);
        $this->assertSame([42, 46, 47, 55, 56], [$byMonth[0], $byMonth[2], $byMonth[3], $byMonth[5], $byMonth[59]]);
        $this->assertSame(array_fill(0, 22, 20.0), array_column($rows, 'salary_taxes_pct'));
        $this->assertSame(array_fill(0, 22, 10.0), array_column($rows, 'social_insurance_pct'));
    }

    public function test_study_85_expenses_keep_their_type_rate_and_base(): void
    {
        $rows = $this->mapper(85)->expensesData();
        $byType = array_count_values(array_column($rows, 'tab_type'));
        ksort($byType);

        $this->assertSame(['fixed_recurring' => 13, 'one_time' => 1, 'per_employee' => 2, 'percentage' => 5], $byType);
        $this->assertCount(21, array_unique(array_column($rows, '_label')));

        $pct = array_values(array_filter($rows, fn ($r) => $r['tab_type'] === 'percentage'));
        $this->assertSame(
            [['pct_revenue', 0.2, []], ['pct_revenue', 0.1, []], ['pct_portfolio', 0.02, []], ['pct_disbursement', 0.3, ['ijara_mortgage']], ['cost_per_contract', 1000.0, []]],
            array_map(fn ($r) => [$r['pct_basis'], $r['rate'], $r['applied_streams']], $pct)
        );

        $oneTime = array_values(array_filter($rows, fn ($r) => $r['tab_type'] === 'one_time'))[0];
        $this->assertSame([2_400_000.0, 12, '2026-01'], [$oneTime['amount'], $oneTime['amortization_months'], $oneTime['start_date']]);

        $increases = array_unique(array_column(array_filter($rows, fn ($r) => $r['tab_type'] === 'fixed_recurring'), 'annual_increase_pct'));
        sort($increases);
        $this->assertSame([0.0, 10.0, 15.0], $increases);
        $this->assertSame(['2026-01', '2030-12'], [$rows[0]['start_date'], $rows[0]['end_date']]);
    }

    public function test_an_expense_keeps_its_vero_payment_terms_vat_and_withholding(): void
    {
        // round 2 (3.3): FinVero pays and taxes an expense as Vero, so they are seeded instead of "cash, no tax". Vero
        // pays a "customize" share round(days / 30) months after the invoice and FinVero floor(days / 30): Vero's 45 days
        // (2 months) are seeded as 60 days, and 360 days stay 360.
        $fixture = VeroFixture::study(85);
        $first = array_key_first(array_filter($fixture['expenses'], fn ($e) => $e['relation_name'] === 'fixed_monthly_repeating_amount' && (float) $e['amount'] > 0));
        $terms = [['quarterly', null], ['semi-annually', null], ['annually', null], ['customize', ['45' => 40, '360' => 60]]];
        $expected = ['quarterly', 'semi_annual', 'annual', 'custom'];
        foreach ($terms as $i => [$term, $custom]) {
            $fixture['expenses'][$first] = array_merge($fixture['expenses'][$first], [
                'payment_terms' => $term, 'custom_collection_policy' => $custom, 'vat_rate' => '14', 'is_deductible' => 1, 'withhold_tax_rate' => '1',
            ]);
            $mapper = new VeroToFinVeroMapper($fixture, VeroFixture::masters()['companies']['31']);
            $changed = array_values(array_filter($mapper->expensesData(), fn (array $r) => (float) $r['vat_rate'] > 0));
            $this->assertCount(1, $changed, 'the other expenses stay cash with no tax');
            $row = $changed[0];

            $this->assertSame($expected[$i], $row['payment_policy']['preset'], $term);
            $this->assertSame([14.0, true, 1.0], [$row['vat_rate'], $row['is_deductible'], $row['withhold_tax_rate']]);
            $this->assertNotContains('IM-EXP-TERMS', array_column($mapper->approximations(), 'code'));
        }
        $this->assertSame([['pct' => 40.0, 'days' => 60], ['pct' => 60.0, 'days' => 360]], $row['payment_policy']['tranches']);
        $this->assertContains('IM-EXP-DAYS', array_column($mapper->approximations(), 'code'), 'the 45 days are noted');
    }

    public function test_veros_semi_annual_interval_and_step_are_read(): void
    {
        // round 3 (loan parity): Vero names them "semi annually" (with a space); the mapper only knew "semi-annually", so a
        // semi-annual loan was seeded monthly and a semi-annual step yearly
        $fixture = VeroFixture::study(85);
        $fixture['leasing_revenue_stream_breakdowns'][0] = array_merge($fixture['leasing_revenue_stream_breakdowns'][0],
            ['installment_interval' => 'semi annually', 'loan_type' => 'step-up', 'step_up' => 10, 'step_interval' => 'semi annually']);
        $row = (new VeroToFinVeroMapper($fixture, VeroFixture::masters()['companies']['31']))->leasingRows()[0];

        $this->assertSame(['semi_annual', 'step_up', 'semi_annual', 10.0], [$row['installment_interval'], $row['loan_type'], $row['installment_interval_step'], $row['step_pct']]);
    }

    public function test_study_85_fixed_assets_are_bought_in_january_and_october(): void
    {
        $m = $this->mapper(85);
        $general = $m->fixedAssetsGeneral();

        $this->assertSame(['2026-01', '2026-10'], array_column($general, 'start_date'));
        $this->assertSame([2_000_000.0, 2_000_000.0], array_column($general, 'total'));
        $this->assertSame([8, 8], array_column($general, 'depreciation_duration'));

        // phase 6: the replacement cost is seeded (FinVero buys it again every interval, as Vero): 1 % every year
        $this->assertSame([1.0, 1.0], array_column($general, 'replacement_cost_pct'));
        $this->assertSame(['1y', '1y'], array_column($general, 'replacement_interval'));

        // phase 6: a per-employee asset goes to the titles of the Vero positions it is for (one unit per hire)
        $perEmployee = $this->mapper(85, $this->titleIds(85))->perEmployeeAssets();
        $this->assertSame(['Computers', 'Furniture'], array_column($perEmployee, 'asset_name'));
        $this->assertSame([25_000.0, 15_000.0], array_column($perEmployee, 'unit_amount'));
        $this->assertSame([5, 5], array_column($perEmployee, 'depreciation_duration'));
        // positions 31–60 in Vero; 31–38 are not among the company's positions any more (no one is hired on them)
        $this->assertSame(range(1039, 1060), $perEmployee[0]['applied_titles']);
        $this->assertSame([1.0, '1y'], [$perEmployee[0]['replacement_cost_pct'], $perEmployee[0]['replacement_interval']]);
        $this->assertTrue($m->generalAssumptions()['new_company']);
    }

    public function test_study_149_per_employee_asset_for_no_position_is_not_seeded(): void
    {
        // Vero buys a per-employee asset only for the hires of its positions: with none it buys nothing. In FinVero no
        // title selected means all titles, so the asset is left out (it used to be one unit at the study start).
        $m = $this->mapper(149, $this->titleIds(149));

        $this->assertSame([], $m->perEmployeeAssets());
        $this->assertContains('SL-PE-NOPOS', array_column($m->approximations(), 'code'));
        $this->assertFalse($m->generalAssumptions()['new_company']);
    }

    // ── Opening balance and equity ───────────────────────────────────

    public function test_study_140_opening_balance_sheet_balances_to_the_cent(): void
    {
        $ob = $this->mapper(140)->openingBalance();

        $this->assertTrue($ob['is_balanced']);
        $this->assertSame(['total_assets' => 954_639_070.0, 'total_liabilities' => 913_485_857.0, 'total_equity' => 41_153_213.0, 'total_net_fa' => 32_950_551.0], $ob['totals']);
        $this->assertSame(35_488_603.0, $ob['cash_bank']);
        $this->assertSame(786_698_636.0, $ob['portfolio']['performing']['amount']);
        $this->assertSame(758_238_624.0, $ob['liabilities']['oda_amount']);
        $this->assertSame([205_000_000.0, 25_031_996.0, -188_878_783.0], [$ob['equity']['paid_up_capital'], $ob['equity']['legal_reserve'], $ob['equity']['retained_earnings']]);
        $this->assertSame('2025-12-31', $ob['as_of_date']);
    }

    public function test_the_opening_credit_loss_reserve_is_deducted_from_the_portfolio_like_vero_does(): void
    {
        // Vero stores the opening ECL as a negative number and negates it before use (CashAndBankOpeningBalance:
        // expected_credit_loss * -1). Study 127: portfolio 4,173,102,157 less ECL 35,456,822.
        $this->assertSame('-35456822.00', VeroFixture::study(127)['cash_and_bank_opening_balances']['expected_credit_loss']);

        $ob = $this->mapper(127)->openingBalance();

        $this->assertSame(35_456_822.0, $ob['portfolio']['performing']['ecl_amount']);
        $this->assertTrue($ob['is_balanced']);
        $this->assertSame(['total_assets' => 4_691_788_058.0, 'total_liabilities' => 3_921_273_666.0, 'total_equity' => 770_514_392.0, 'total_net_fa' => 4_519_041.0], $ob['totals']);
    }

    public function test_study_149_opening_leases_and_right_of_use_asset_keep_their_vero_schedules(): void
    {
        $ob = $this->mapper(149)->openingBalance();

        $this->assertTrue($ob['is_balanced']);
        $this->assertSame(['total_assets' => 659_815_028.0, 'total_liabilities' => 590_051_472.0, 'total_equity' => 69_763_556.0, 'total_net_fa' => 31_071_676.0], $ob['totals']);

        $loans = array_column($ob['lt_bank_loans'], null, 'label');
        $this->assertSame([55_041_795.0, 10_154_697.0], [$loans['Operating Lease']['amount'], $loans['Financial Lease']['amount']]);
        // Vero keeps 24 months for this one-year study; only the study's 12 months are seeded.
        $this->assertCount(12, $loans['Operating Lease']['installment_schedule']);
        $this->assertSame(['month' => '2027-01', 'amount' => 432_710.0], $loans['Operating Lease']['installment_schedule'][0]);
        $this->assertSame(['month' => '2027-01', 'amount' => 1_166_694.0], $loans['Operating Lease']['interest_schedule'][0]);
        $this->assertSame(['month' => '2027-12', 'amount' => 427_727.0], $loans['Financial Lease']['installment_schedule'][11]);

        $this->assertCount(1, $ob['rou_assets']);
        $this->assertSame(53_916_491.0, $ob['rou_assets'][0]['amount']);
        $this->assertCount(12, $ob['rou_assets'][0]['settlement_schedule']);
        $this->assertEqualsWithDelta(1_104_695 * 11 + 1_104_694, array_sum(array_column($ob['rou_assets'][0]['settlement_schedule'], 'amount')), 0.001);
    }

    public function test_study_85_has_no_opening_balance_and_two_manual_equity_injections(): void
    {
        $m = $this->mapper(85);

        $this->assertNull($m->openingBalance());
        $this->assertSame(['2026-01' => 250_000_000.0, '2026-07' => 250_000_000.0], $m->extraEquity());
    }

    // ── Helpers and approximations ───────────────────────────────────

    public function test_monthly_series_accept_vero_lists_index_maps_scalars_and_null(): void
    {
        $m = $this->mapper(140);

        $this->assertSame(array_merge([1.0, 2.0], array_fill(0, 10, 0.0)), $m->monthly(['1', 2]));
        $this->assertSame(array_merge(array_fill(0, 8, 0.0), [5.0, 0.0, 0.0, 7.0]), $m->monthly(['8' => '5', '11' => 7, '12' => 9]));
        $this->assertSame(array_fill(0, 12, 3.5), $m->monthly('3.5'));
        $this->assertSame(array_fill(0, 12, 0.0), $m->monthly(null));
        $this->assertSame(['2026-01', '2026-12'], [$m->ym(0), $m->ym(11)]);
    }

    public function test_what_finvero_cannot_hold_is_listed_with_its_effect(): void
    {
        $codes85 = array_column($this->mapper(85, $this->titleIds(85))->approximations(), 'code');
        foreach (['SL-DF-TENOR', 'SL-CAT', 'SL-VAL'] as $code) {
            $this->assertContains($code, $codes85);
        }
        // Phase 5: Vero posts the reserves and distributions. Phase 6: FinVero's % of revenue base, replacement cost and
        // per-employee assets follow Vero, and 85's per-contract expense is on streams FinVero counts as Vero (one per
        // row and month).
        foreach (['IM-RESERVE', 'IM-PCT-REV', 'IM-FA-REPL', 'IM-FA-PE', 'IM-CONTRACT'] as $code) {
            $this->assertNotContains($code, $codes85);
        }
        $codes140 = array_column($this->mapper(140)->approximations(), 'code');
        // Phase 6: the study takes Vero's operation start (September 2026 for 140)
        $this->assertNotContains('IM-OPSTART', $codes140);
        $this->assertSame('2026-09', $this->mapper(140)->studyForm()['operation_start_date']);
        $this->assertArrayNotHasKey('operation_start_date', $this->mapper(85)->studyForm(), 'operates from the study start');
        $this->assertNotContains('IM-RESERVE', $codes140);
        // Phase 4: FinVero follows Vero's salary gross-up and microfinance flat rate, so these are not approximations any more.
        $this->assertNotContains('IM-SAL', $codes85);
        $this->assertNotContains('IM-MF-FLAT', $codes140);
        foreach (array_merge($this->mapper(85)->approximations(), $this->mapper(140)->approximations()) as $a) {
            $this->assertNotSame('', $a['message']);
            $this->assertNotSame('', $a['effect']);
        }
    }
}
