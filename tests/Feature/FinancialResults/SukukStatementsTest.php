<?php

namespace Tests\Feature\FinancialResults;

use App\Services\FinancialResults\FinancialResultsAggregator;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ActsOnStudies;
use Tests\Concerns\BuildsCompany;
use Tests\Concerns\BuildsFinancialResults;
use Tests\Concerns\BuildsStreamPages;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  FinVero NBFS — Sukuk (bought and issued) in the financial statements
//  Location: tests/Feature/FinancialResults/SukukStatementsTest.php
//
//  Example: Sukuk BOUGHT for 1,000,000 in Jan 2026 (12 %, 12 months, quarterly) and Sukuk ISSUED for 2,000,000
//  in Jan 2026 (10 %, 12 months, quarterly, bullet). These tests press "Calculate" on both tabs, then read the
//  REAL Financial Results engine.
//
//  Business rules proven here:
//   • The distribution income of the Sukuk bought is revenue of the income statement
//   • The Sukuk issued is a LIABILITY (face value) plus the unpaid distribution
//   • Proceeds, distributions and the repayment of the issued Sukuk are financing cash flows
// ══════════════════════════════════════════════════════════════════
class SukukStatementsTest extends TestCase
{
    use ActsOnStudies;
    use BuildsCompany;
    use BuildsFinancialResults;
    use BuildsStreamPages;

    private function run12(bool $bought = true, bool $issued = true): array
    {
        [$company, $user, $study, $url] = $this->streamSetup('sukuk', 'sales/sukuk', ['duration_years' => 2, 'study_end_date' => '2027-12-31', 'corporate_tax_rate' => 0]);
        $amounts = fn (float $v) => array_merge([$v], array_fill(0, 23, 0));

        if ($bought) {
            $this->actingAs($user)->post($url, ['rows' => [[
                'issuer_name' => 'Gov', 'sukuk_structure' => 'ijara', 'distribution_rate' => 12, 'tenor_months' => 12,
                'distribution_frequency' => 'quarterly', 'purchase_price_pct' => 100, 'monthly_amounts' => $amounts(1000000),
                'ecl_rate_monthly' => array_fill(0, 24, 0), 'custody_fee_monthly' => array_fill(0, 24, 0),
                'funding_bank_pct' => array_fill(0, 24, 0), 'funding_oda_pct' => array_fill(0, 24, 0),
            ]]])->assertRedirect();
            $this->actingAs($user)->post($url . '/calculate')->assertRedirect();
        }
        if ($issued) {
            $this->actingAs($user)->post($url . '/save-issuance', ['rows' => [[
                'tranche_name' => 'Issue', 'sukuk_structure' => 'ijara', 'rate_type' => 'fixed', 'distribution_rate' => 10,
                'repayment_type' => 'bullet', 'tenor_months' => 12, 'distribution_frequency' => 'quarterly',
                'issue_price_pct' => 100, 'issuance_cost' => 0, 'monthly_amounts' => $amounts(2000000),
            ]]])->assertRedirect();
            $this->actingAs($user)->post($url . '/calculate-issuance')->assertRedirect();
        }

        $ga = ['credit_interest' => array_fill(0, 24, 0), 'reserve' => ['legal_reserve_rate' => 0]];
        DB::table('financial_studies')->where('id', $study->id)->update(['products' => json_encode(['sukuk']), 'general_assumptions' => json_encode($ga)]);
        DB::table('study_opening_balances')->insert([
            'financial_study_id' => $study->id, 'cash_bank' => 5000000,
            'equity_data' => json_encode(['paid_up_capital' => 5000000]), 'fixed_assets' => json_encode([]),
            'portfolio' => json_encode([]), 'liabilities_data' => json_encode([]),
        ]);

        $row = DB::table('financial_studies')->find($study->id);

        return FinancialResultsAggregator::build($study->id, $this->months(24), $row, $ga, ['sukuk']);
    }

    public function test_the_distribution_income_of_the_sukuk_bought_is_revenue(): void
    {
        $m = $this->run12(true, false);

        $this->assertMoney(1000000 * 0.12 * 31 / 360, $this->at($m, '2026-01', 'interest_income'), 'January revenue', 0.05);
        $this->assertMoney(1000000 * 0.12 * 28 / 360, $this->at($m, '2026-02', 'interest_income'), 'February revenue', 0.05);
        $this->assertMoney(0, $this->at($m, '2027-02', 'interest_income'), 'nothing after maturity', 0.05);
    }

    public function test_the_sukuk_bought_is_an_asset_on_the_balance_sheet_while_it_is_held(): void
    {
        $m = $this->run12(true, false);

        $this->assertMoney(1000000, $this->at($m, '2026-06', 'bs_portfolio'), 'portfolio in June');
        $this->assertMoney(0, $this->at($m, '2027-02', 'bs_portfolio'), 'portfolio after maturity');
    }

    public function test_the_sukuk_issued_is_a_liability_of_its_face_value(): void
    {
        $m = $this->run12(false, true);

        $this->assertMoney(2000000, $this->at($m, '2026-06', 'bs_sukuk_liability'), 'liability in June');
        $this->assertMoney(0, $this->at($m, '2026-12', 'bs_sukuk_liability'), 'repaid in December');
    }

    public function test_the_unpaid_distribution_of_the_sukuk_issued_is_a_liability(): void
    {
        $m = $this->run12(false, true);

        $this->assertMoney(2000000 * 0.10 * 31 / 360, $this->at($m, '2026-01', 'bs_accrued_sukuk_dist'), 'unpaid after January', 0.05);
        $this->assertMoney(0, $this->at($m, '2026-03', 'bs_accrued_sukuk_dist'), 'paid in March', 0.05);
    }

    public function test_the_sukuk_issued_cash_flows_are_financing_lines(): void
    {
        $m = $this->run12(false, true);

        $this->assertMoney(2000000, $this->at($m, '2026-01', 'cf_sukuk_proceeds_received'), 'proceeds');
        $this->assertMoney(2000000 * 0.10 * (31 + 28 + 31) / 360, $this->at($m, '2026-03', 'cf_sukuk_distribution_paid'), 'first distribution', 0.05);
        $this->assertMoney(2000000, $this->at($m, '2026-12', 'cf_sukuk_principal_repaid'), 'repayment');
    }

    public function test_the_distribution_cost_of_the_sukuk_issued_reduces_profit(): void
    {
        $m = $this->run12(false, true);

        $cost = 2000000 * 0.10 * 31 / 360;
        $this->assertMoney($cost, $this->at($m, '2026-01', 'sukuk_issuance_net_financing_cost'), 'cost in January', 0.05);
        $this->assertLessThan(0.0, $this->at($m, '2026-01', 'net_profit'), 'a cost with no revenue is a loss');
    }

    // Rule changed (round 3, the user's decision): buying a sukuk and its repayment at maturity are investing cash flows,
    // not operating disbursements and collections. Bought at 100 %: −1,000,000 in January, +1,000,000 in December. The
    // test used to read the operating line cf_disbursement_sukuk (−1,000,000), now 0.
    public function test_buying_sukuk_is_a_cash_outflow_and_maturity_brings_the_face_value_back(): void
    {
        $m = $this->run12(true, false);

        $this->assertMoney(-1000000, $this->at($m, '2026-01', 'cf_sukuk_purchase'), 'cash paid for the Sukuk (investing)');
        $this->assertMoney(0, $this->at($m, '2026-01', 'cf_disbursement_sukuk'), 'not an operating disbursement');
        $this->assertMoney(1000000, $this->at($m, '2026-12', 'sukuk_principal_collected'), 'face value returned at maturity');
        $this->assertMoney(1000000, $this->at($m, '2026-12', 'cf_sukuk_matured'), 'returned as an investing inflow');
        $this->assertBalanced($m, 'Sukuk bought only');
    }

    public function test_the_balance_sheet_balances_with_both_tabs_running(): void
    {
        $m = $this->run12(true, true);

        $this->assertBalanced($m, 'Sukuk bought and issued');
    }
}
