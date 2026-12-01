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
//  FinVero NBFS — Portfolio Mortgage in the statements when the CBE corridor changes
//  Location: tests/Feature/FinancialResults/PortfolioMortgageStatementsTest.php
//
//  Example: 12 monthly cheques worth 1,200,000 bought in January 2026, discounted at CBE 22 % + spread 2 %;
//  the corridor falls by 2 % from April 2026, while 9 cheques are still open.
//
//  Rule (fix D1, compared with Vero): the cheques were bought at a discount fixed on the purchase day, so a later
//  corridor change does not revalue them. The income statement earns the discount over the cheques' life
//  (discount_fee_recognised) whatever the corridor does; only the bank loan follows the new rate.
//  It used to book the change in the cheques' present value as a gain (rate fall) or a loss (rate rise) in the
//  month of the change, in place of that month's discount income or bank interest, with nothing on the balance
//  sheet for the gain: the balance sheet stopped balancing (study 85).
// ══════════════════════════════════════════════════════════════════
class PortfolioMortgageStatementsTest extends TestCase
{
    use ActsOnStudies;
    use BuildsCompany;
    use BuildsFinancialResults;
    use BuildsStreamPages;

    private const MONTHS = 24;

    private function ga(float $changeFromApril): array
    {
        return [
            'cbe_corridor' => array_fill(0, self::MONTHS, 22),
            'cbe_changes' => array_merge([0, 0, 0], array_fill(0, self::MONTHS - 3, $changeFromApril)),
            'margin_portfolio_mortgage' => array_fill(0, self::MONTHS, 2),
            'credit_interest' => array_fill(0, self::MONTHS, 0), 'reserve' => ['legal_reserve_rate' => 0],
        ];
    }

    /** @return array{0:int,1:array} the study id and the monthly statements */
    private function statements(float $changeFromApril): array
    {
        [, $user, $study, $url] = $this->streamSetup('portfolio_mortgage', 'sales/portfolio-mortgage', ['general_assumptions' => $this->ga($changeFromApril)]);
        DB::table('study_opening_balances')->insert([
            'financial_study_id' => $study->id, 'cash_bank' => 1000000,
            'equity_data' => json_encode(['paid_up_capital' => 1000000]), 'fixed_assets' => json_encode([]),
            'portfolio' => json_encode([]), 'liabilities_data' => json_encode([]),
        ]);
        $this->actingAs($user)->post($url, ['rows' => [[
            'portfolio_name' => 'Portfolio 1', 'total_face_value' => 1200000, 'tenor_months' => 12, 'spread_rate' => 2, 'purchase_month' => 0,
        ]]])->assertRedirect();
        $this->actingAs($user)->post($url . '/calculate')->assertRedirect();

        return [$study->id, $this->build($study->id, $changeFromApril)];
    }

    private function build(int $studyId, float $changeFromApril): array
    {
        return FinancialResultsAggregator::build($studyId, $this->months(self::MONTHS), DB::table('financial_studies')->find($studyId), $this->ga($changeFromApril), ['portfolio_mortgage']);
    }

    private function column(int $studyId, string $column): array
    {
        return DB::table('portfolio_mortgage_projection_results')->where('study_id', $studyId)->orderBy('month')->pluck($column)->map(fn ($v) => (float) $v)->all();
    }

    public function test_a_corridor_change_does_not_revalue_the_cheques_already_bought(): void
    {
        [$fall] = $this->statements(-2);
        [$rise] = $this->statements(2);
        [$none] = $this->statements(0);

        foreach ([$fall, $rise] as $studyId) {
            $this->assertSame(0.0, array_sum($this->column($studyId, 'accrued_revenue')));
            $this->assertSame(0.0, array_sum($this->column($studyId, 'accrued_expense')));
            $this->assertSame(0.0, array_sum($this->column($studyId, 'bs_accrued_expense')));
            // the discount income is the one fixed on the purchase day, month by month
            $this->assertEqualsWithDelta($this->column($none, 'discount_fee_recognised'), $this->column($studyId, 'discount_fee_recognised'), 0.001);
        }
    }

    public function test_the_income_statement_earns_the_discount_and_the_balance_sheet_balances_when_the_corridor_falls(): void
    {
        [$studyId, $m] = $this->statements(-2);
        $discount = $this->column($studyId, 'discount_fee_recognised');
        $bankInterest = $this->column($studyId, 'bank_interest_expense');

        foreach ($this->months(self::MONTHS) as $i => $month) {
            $this->assertMoney($discount[$i], $this->at($m, $month, 'portfolio_mortgage_accrued_revenue'), "{$month} discount income");
            $this->assertMoney($bankInterest[$i], $this->at($m, $month, 'portfolio_mortgage_bank_funding_cost'), "{$month} bank interest");
        }
        $this->assertBalanced($m);
    }

    public function test_the_balance_sheet_balances_when_the_corridor_rises(): void
    {
        [, $m] = $this->statements(2);

        $this->assertBalanced($m);
    }

    public function test_a_gain_saved_by_a_calculation_made_before_the_fix_does_not_reach_the_statements(): void
    {
        [$studyId] = $this->statements(-2);
        $april = DB::table('portfolio_mortgage_projection_results')->where('study_id', $studyId)->where('month', '2026-04-01');
        $discount = (float) $april->value('discount_fee_recognised');
        // what the old Calculate saved in the month of the change: a 50,000 gain (and a liability for a loss)
        $april->update(['accrued_revenue' => 50000, 'accrued_expense' => 0, 'bs_accrued_expense' => 0]);
        DB::table('portfolio_mortgage_projection_results')->where('study_id', $studyId)->where('month', '2026-05-01')->update(['accrued_expense' => 30000, 'bs_accrued_expense' => 30000]);

        $m = $this->build($studyId, -2);

        $this->assertMoney($discount, $this->at($m, '2026-04', 'portfolio_mortgage_accrued_revenue'));
        $this->assertMoney(0, $this->at($m, '2026-05', 'bs_accrued_expense'));
        $this->assertBalanced($m);
    }

    // ── What the bank lent: saved by Calculate, as Direct Factoring and Consumer Finance ──────────────────────────
    //
    // The cash flow received the bank loan as what was paid for the cheques × the bank share of the rows as they are now,
    // while the balance sheet carries the loan balance the last Calculate saved. A bank share changed and saved without
    // Calculate put the balance sheet out by the difference (study 155: 80 % → 60 %, out by 607,370,306).

    private function portfolioRow(array $o = []): array
    {
        return array_merge(['portfolio_name' => 'Portfolio 1', 'total_face_value' => 1200000, 'tenor_months' => 12, 'spread_rate' => 2, 'purchase_month' => 0], $o);
    }

    /** @return array{0:\App\Models\User,1:\App\Models\FinancialStudy,2:string} the portfolio saved and calculated through the page */
    private function calculatedPortfolio(): array
    {
        [, $user, $study, $url] = $this->streamSetup('portfolio_mortgage', 'sales/portfolio-mortgage', ['general_assumptions' => $this->ga(0)]);
        DB::table('study_opening_balances')->insert([
            'financial_study_id' => $study->id, 'cash_bank' => 1000000,
            'equity_data' => json_encode(['paid_up_capital' => 1000000]), 'fixed_assets' => json_encode([]),
            'portfolio' => json_encode([]), 'liabilities_data' => json_encode([]),
        ]);
        $this->actingAs($user)->post($url, ['rows' => [$this->portfolioRow()]])->assertRedirect();
        $this->actingAs($user)->post($url . '/calculate')->assertRedirect();

        return [$user, $study, $url];
    }

    private function resultsPage($user, $study): array
    {
        return $this->props($this->actingAs($user)->get($this->studyUrl($study->company_id, $study->id, 'results'))->assertOk())['monthly'];
    }

    private function january(int $studyId): object
    {
        return DB::table('portfolio_mortgage_projection_results')->where('study_id', $studyId)->where('month', '2026-01-01')->first();
    }

    // 12 cheques of 100,000 discounted at 24 % ÷ 12 = 2 % a month: 1,057,534.12 paid, the bank lends 80 % = 846,027.29,
    // the loan's opening balance, in the purchase month only
    public function test_calculate_saves_what_the_bank_lent_in_the_purchase_month(): void
    {
        [, $study] = $this->calculatedPortfolio();

        $paid = 0.0;
        for ($due = 1; $due <= 12; $due++) {
            $paid += 100000 / pow(1.02, $due);
        }
        $january = $this->january($study->id);
        $this->assertEqualsWithDelta(round($paid * 0.8, 2), (float) $january->new_disbursements_bank, 0.001);
        $this->assertEqualsWithDelta((float) $january->bank_loan_closing, (float) $january->new_disbursements_bank, 0.001, 'the loan balance of the purchase month');
        $this->assertEqualsWithDelta(0, (float) DB::table('portfolio_mortgage_projection_results')->where('study_id', $study->id)->where('month', '>', '2026-01-01')->sum('new_disbursements_bank'), 0.001);
    }

    public function test_a_bank_share_changed_and_saved_without_calculate_keeps_the_balance_sheet_balanced(): void
    {
        [$user, $study, $url] = $this->calculatedPortfolio();
        $lent = (float) $this->january($study->id)->new_disbursements_bank;

        $this->actingAs($user)->post($url, ['rows' => [$this->portfolioRow(['funding_loans_pct' => array_fill(0, 24, 60)])]])->assertRedirect();

        $monthly = $this->resultsPage($user, $study);
        $this->assertEqualsWithDelta($lent, $monthly['2026-01']['portfolio_mortgage_bank_loan_received'], 0.001, 'the loan the last Calculate made');
        foreach ($monthly as $month => $row) {
            $this->assertEqualsWithDelta(0, $row['bs_check'], 0.05, "balance sheet of {$month}");
        }
    }

    // calculated before the column (NULL): the old rule until Calculate is pressed again, what was paid × the bank share
    // of the rows as they are now (80 % → 60 %)
    public function test_a_calculation_saved_before_keeps_the_old_rule_until_calculate(): void
    {
        [$user, $study, $url] = $this->calculatedPortfolio();
        DB::table('portfolio_mortgage_projection_results')->where('study_id', $study->id)->update(['new_disbursements_bank' => null]);
        $paid = (float) $this->january($study->id)->new_disbursements;
        $this->actingAs($user)->post($url, ['rows' => [$this->portfolioRow(['funding_loans_pct' => array_fill(0, 24, 60)])]])->assertRedirect();

        $this->assertEqualsWithDelta(round($paid * 0.6, 2), $this->resultsPage($user, $study)['2026-01']['portfolio_mortgage_bank_loan_received'], 0.001);

        $this->actingAs($user)->post($url . '/calculate')->assertRedirect();
        $this->assertEqualsWithDelta((float) $this->january($study->id)->bank_loan_closing, (float) $this->january($study->id)->new_disbursements_bank, 0.001, 'Calculate saves it');
    }
}
