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
//  FinVero NBFS — Sukuk in the statements (round 3, the review of the Sukuk page with the user's decisions)
//  Location: tests/Feature/FinancialResults/SukukRoundThreeTest.php
//
//  Example: Sukuk BOUGHT, face 1,000,000 in January 2026, 12 % a year, 12 months, paid quarterly; Sukuk ISSUED, face
//  1,000,000 in January 2026, 12 % fixed, 12 months, bullet. Every figure below is worked out by hand.
//
//  Before round 3 the statements took the face value as the cash paid and the asset, received the distribution in cash
//  every month, and ignored the custody fee, the discount or premium, and the funding the page asked for; the issued
//  sukuk was a liability of its face value from the first month, so one issued at 98 % put the balance sheet out.
// ══════════════════════════════════════════════════════════════════
class SukukRoundThreeTest extends TestCase
{
    use ActsOnStudies;
    use BuildsCompany;
    use BuildsFinancialResults;
    use BuildsStreamPages;

    private function amounts(float $v, int $month = 0): array
    {
        $out = array_fill(0, 24, 0);
        $out[$month] = $v;

        return $out;
    }

    /** Presses Calculate on the tabs given and builds the statements. @return array{0: array, 1: int} */
    private function statements(array $bought = [], array $issued = [], array $study = []): array
    {
        [, $user, $row, $url] = $this->streamSetup('sukuk', 'sales/sukuk', array_merge(['duration_years' => 2, 'study_end_date' => '2027-12-31', 'corporate_tax_rate' => 0], $study));
        if ($bought !== []) {
            $this->actingAs($user)->post($url, ['rows' => [array_merge([
                'issuer_name' => 'Gov', 'sukuk_structure' => 'ijara', 'distribution_rate' => 12, 'tenor_months' => 12,
                'distribution_frequency' => 'quarterly', 'purchase_price_pct' => 100, 'monthly_amounts' => $this->amounts(1000000),
                'ecl_rate_monthly' => array_fill(0, 24, 0), 'custody_fee_monthly' => array_fill(0, 24, 0),
                'funding_equity_pct' => array_fill(0, 24, 100), 'funding_bank_pct' => array_fill(0, 24, 0), 'funding_oda_pct' => array_fill(0, 24, 0),
                'funding_bank_rate' => array_fill(0, 24, 18), 'funding_oda_rate' => array_fill(0, 24, 8),
            ], $bought)]])->assertRedirect()->assertSessionHasNoErrors();
            $this->actingAs($user)->post($url . '/calculate')->assertRedirect();
        }
        if ($issued !== []) {
            $this->actingAs($user)->post($url . '/save-issuance', ['rows' => [array_merge([
                'tranche_name' => 'Issue', 'sukuk_structure' => 'ijara', 'rate_type' => 'fixed', 'distribution_rate' => 12,
                'repayment_type' => 'bullet', 'tenor_months' => 12, 'distribution_frequency' => 'quarterly',
                'issue_price_pct' => 100, 'issuance_cost' => 0, 'monthly_amounts' => $this->amounts(1000000),
            ], $issued)]])->assertRedirect()->assertSessionHasNoErrors();
            $this->actingAs($user)->post($url . '/calculate-issuance')->assertRedirect();
        }

        $ga = ['credit_interest' => array_fill(0, 24, 0), 'reserve' => ['legal_reserve_rate' => 0]];
        DB::table('financial_studies')->where('id', $row->id)->update(['products' => json_encode(['sukuk']), 'general_assumptions' => json_encode($ga)]);
        DB::table('study_opening_balances')->insert([
            'financial_study_id' => $row->id, 'cash_bank' => 5000000,
            'equity_data' => json_encode(['paid_up_capital' => 5000000]), 'fixed_assets' => json_encode([]),
            'portfolio' => json_encode([]), 'liabilities_data' => json_encode([]),
        ]);

        return [FinancialResultsAggregator::build($row->id, $this->months(24), DB::table('financial_studies')->find($row->id), $ga, ['sukuk']), $row->id];
    }

    // bought at 98 %: 980,000 paid; the asset is the amortised cost, 980,000 + 20,000 × (months held ÷ 12), the face
    // value at maturity; the 20,000 discount is income over the tenor: January 10,333.33 (1,000,000 × 12 % × 31 ÷ 360)
    // + 1,666.67 = 12,000.00. It used to pay and show 1,000,000 and never earn the discount.
    public function test_a_sukuk_bought_below_face_is_paid_its_price_and_held_at_amortised_cost(): void
    {
        [$m] = $this->statements(['purchase_price_pct' => 98]);

        $this->assertMoney(-980000, $this->at($m, '2026-01', 'cf_sukuk_purchase'));
        $this->assertMoney(981666.67, $this->at($m, '2026-01', 'bs_portfolio_sukuk'));
        $this->assertMoney(998333.33, $this->at($m, '2026-11', 'bs_portfolio_sukuk'));
        $this->assertMoney(0, $this->at($m, '2026-12', 'bs_portfolio_sukuk'), 'repaid at maturity');
        $this->assertMoney(1000000, $this->at($m, '2026-12', 'cf_sukuk_matured'), 'the face value comes back');
        $this->assertMoney(12000.00, $this->at($m, '2026-01', 'sukuk_accrued_revenue'));
        $this->assertBalanced($m, 'bought at 98 %');
    }

    // the distribution is income every month and cash on the payment dates (quarterly): nothing received in January
    // and February, 30,000 in March (1,000,000 × 12 % × 90 ÷ 360); in between it is a receivable: 10,333.33 at the end of
    // January, 19,666.67 at the end of February, 0 at the end of March. It used to be received in cash every month.
    public function test_the_distribution_is_cash_on_its_payment_dates_and_a_receivable_in_between(): void
    {
        [$m] = $this->statements(['purchase_price_pct' => 100]);

        $this->assertMoney(0, $this->at($m, '2026-01', 'cf_collection_sukuk'));
        $this->assertMoney(30000, $this->at($m, '2026-03', 'cf_collection_sukuk'), '', 0.02);
        $this->assertMoney(10333.33, $this->at($m, '2026-01', 'bs_accrued_revenue'));
        $this->assertMoney(19666.67, $this->at($m, '2026-02', 'bs_accrued_revenue'));
        $this->assertMoney(0, $this->at($m, '2026-03', 'bs_accrued_revenue'), '', 0.02);
        $this->assertBalanced($m, 'quarterly distributions');
    }

    // the custody fee (0.12 % a year of the face held) is a cost of the month, paid then: 100 a month, the maturity month
    // included (it was not booked)
    public function test_the_custody_fee_is_a_cost_paid_every_month(): void
    {
        [$m] = $this->statements(['custody_fee_monthly' => array_fill(0, 24, 0.12)]);

        $this->assertMoney(100, $this->at($m, '2026-01', 'sukuk_custody_fee'));
        $this->assertMoney(-100, $this->at($m, '2026-01', 'cf_sukuk_custody_fee_paid'));
        $this->assertMoney(100, $this->at($m, '2026-12', 'sukuk_custody_fee'));
        $this->assertMoney(0, $this->at($m, '2027-01', 'sukuk_custody_fee'));
        $this->assertBalanced($m, 'custody fee');
    }

    // the user's decision: the funding works in the statements. 60 % from the bank at 18 %, 10 % from the ODA, 30 % the
    // company's cash: the bank lends 600,000 with the purchase, charges 600,000 × 18 % ÷ 12 = 9,000 a month for the 12
    // months and is repaid with the face value in December; the ODA lends 100,000, drawn on the study's ODA.
    public function test_the_bank_and_oda_shares_of_the_price_fund_the_purchase(): void
    {
        [$m] = $this->statements(['funding_equity_pct' => array_fill(0, 24, 30), 'funding_bank_pct' => array_fill(0, 24, 60), 'funding_oda_pct' => array_fill(0, 24, 10)]);

        $this->assertMoney(600000, $this->at($m, '2026-01', 'cf_bank_received_sukuk'));
        $this->assertMoney(9000, $this->at($m, '2026-01', 'sukuk_bank_funding_cost'));
        $this->assertMoney(9000, $this->at($m, '2026-12', 'sukuk_bank_funding_cost'));
        $this->assertMoney(0, $this->at($m, '2027-01', 'sukuk_bank_funding_cost'));
        $this->assertMoney(600000, $this->at($m, '2026-11', 'bs_portfolio_loans'));
        $this->assertMoney(0, $this->at($m, '2026-12', 'bs_portfolio_loans'), 'repaid at maturity');
        $this->assertMoney(100000, $this->at($m, '2026-01', 'cf_oda_received_sukuk'));
        $this->assertBalanced($m, 'funded purchase');
    }

    // the ECL reserve (1 %) is held while the sukuk is: 10,000 to November, nothing from the maturity in December
    public function test_the_ecl_reserve_goes_with_the_maturity(): void
    {
        [$m] = $this->statements(['ecl_rate_monthly' => array_fill(0, 24, 1)]);

        $this->assertMoney(10000, $this->at($m, '2026-11', 'bs_ecl_reserve'));
        $this->assertMoney(0, $this->at($m, '2026-12', 'bs_ecl_reserve'));
        $this->assertBalanced($m, 'ECL');
    }

    // results calculated before round 3 (no carrying value, no loan) keep the old rule until Calculate: the face value
    // paid and held, no funding; they still balance
    public function test_results_calculated_before_keep_the_old_rule_until_calculated_again(): void
    {
        [, $studyId] = $this->statements(['purchase_price_pct' => 100, 'funding_bank_pct' => array_fill(0, 24, 60)]);
        DB::table('sukuk_projection_results')->where('study_id', $studyId)
            ->update(['cash_paid' => null, 'carrying_value' => null, 'bank_loan_drawn' => null, 'bank_principal_repaid' => null, 'oda_drawn' => null]);
        $study = DB::table('financial_studies')->find($studyId);
        $ga = json_decode($study->general_assumptions, true);
        $m = FinancialResultsAggregator::build($studyId, $this->months(24), $study, $ga, ['sukuk']);

        $this->assertMoney(-1000000, $this->at($m, '2026-01', 'cf_sukuk_purchase'));
        $this->assertMoney(1000000, $this->at($m, '2026-06', 'bs_portfolio_sukuk'));
        $this->assertMoney(0, $this->at($m, '2026-01', 'cf_bank_received_sukuk'), 'no loan behind the old bank cost');
        $this->assertMoney(0, $this->at($m, '2026-01', 'sukuk_bank_funding_cost'));
        $this->assertBalanced($m, 'old results');
    }

    // issued at 98 %: 980,000 received; the liability is the amortised cost, 980,000 + 20,000 × (months ÷ 12): 981,666.67
    // at the end of January, 990,000 at the end of June, 0 once repaid in December. It was 1,000,000 from January, so the
    // balance sheet was out by 18,333.33 in January (20,000 not received, less 1,666.67 amortised).
    public function test_a_sukuk_issued_below_face_is_a_liability_at_amortised_cost(): void
    {
        [$m] = $this->statements([], ['issue_price_pct' => 98]);

        $this->assertMoney(980000, $this->at($m, '2026-01', 'cf_sukuk_proceeds_received'));
        $this->assertMoney(981666.67, $this->at($m, '2026-01', 'bs_sukuk_liability'));
        $this->assertMoney(990000, $this->at($m, '2026-06', 'bs_sukuk_liability'));
        $this->assertMoney(0, $this->at($m, '2026-12', 'bs_sukuk_liability'));
        $this->assertBalanced($m, 'issued at 98 %');
    }

    // a premium works the other way: issued at 102 %, 1,020,000 received and a liability of 1,018,333.33 after January
    public function test_a_sukuk_issued_above_face_is_a_liability_at_amortised_cost(): void
    {
        [$m] = $this->statements([], ['issue_price_pct' => 102]);

        $this->assertMoney(1018333.33, $this->at($m, '2026-01', 'bs_sukuk_liability'));
        $this->assertBalanced($m, 'issued at 102 %');
    }

    public function test_everything_together_balances(): void
    {
        [$m] = $this->statements(
            ['purchase_price_pct' => 101, 'ecl_rate_monthly' => array_fill(0, 24, 1), 'custody_fee_monthly' => array_fill(0, 24, 0.12),
                'funding_equity_pct' => array_fill(0, 24, 30), 'funding_bank_pct' => array_fill(0, 24, 60), 'funding_oda_pct' => array_fill(0, 24, 10),
                'distribution_frequency' => 'semi_annual', 'monthly_amounts' => array_replace($this->amounts(1000000), [5 => 400000])],
            ['issue_price_pct' => 97, 'repayment_type' => 'amortising', 'issuance_cost' => 5000],
        );

        $this->assertBalanced($m, 'bought and issued');
    }
}
