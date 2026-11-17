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
//  FinVero NBFS — Reverse Factoring in the statements
//  Location: tests/Feature/FinancialResults/ReverseFactoringStatementsTest.php
//
//  Example: 1,000,000 lent in January 2026 for 12 months at CBE 22 % + 2 %, "monthly interest, quarterly
//  installment" (principal 250,000 a quarter, interest every month), the bank lends 80 % = 800,000 on the same
//  structure at CBE 22 % + 2 %. The company starts with 1,000,000 cash and capital.
//
//  Rules: the interest is collected every month (fix G) and the bank is repaid on its own loan schedule,
//  200,000 a quarter (fix RF2 — it used to be the client's principal × the bank share).
// ══════════════════════════════════════════════════════════════════
class ReverseFactoringStatementsTest extends TestCase
{
    use ActsOnStudies;
    use BuildsCompany;
    use BuildsFinancialResults;
    use BuildsStreamPages;

    private const MONTHS = 24;

    private function ga(): array
    {
        return ['cbe_corridor' => array_fill(0, self::MONTHS, 22), 'cbe_changes' => array_fill(0, self::MONTHS, 0),
            'margin_reverse_factoring' => array_fill(0, self::MONTHS, 2), 'credit_interest' => array_fill(0, self::MONTHS, 0), 'reserve' => ['legal_reserve_rate' => 0]];
    }

    private function calculated(): int
    {
        [, $user, $study, $url] = $this->streamSetup('reverse_factoring', 'sales/reverse-factoring', ['general_assumptions' => $this->ga()]);
        DB::table('study_opening_balances')->insert([
            'financial_study_id' => $study->id, 'cash_bank' => 1000000,
            'equity_data' => json_encode(['paid_up_capital' => 1000000]), 'fixed_assets' => json_encode([]),
            'portfolio' => json_encode([]), 'liabilities_data' => json_encode([]),
        ]);
        $this->actingAs($user)->post($url, ['rows' => [[
            'client_name' => 'Anchor A', 'tenor_months' => 12, 'spread_rate' => 2,
            'payment_structure' => 'm_interest_q_installment', 'portfolio_by_year' => [1000000],
        ]]])->assertRedirect();
        $this->actingAs($user)->post($url . '/calculate')->assertRedirect();

        return $study->id;
    }

    private function statements(int $studyId): array
    {
        return FinancialResultsAggregator::build($studyId, $this->months(self::MONTHS), DB::table('financial_studies')->find($studyId), $this->ga(), ['reverse_factoring']);
    }

    public function test_the_interest_is_collected_monthly_and_the_bank_is_repaid_on_its_schedule(): void
    {
        $m = $this->statements($this->calculated());

        $this->assertMoney(1000000 * 0.24 * 31 / 360, $this->at($m, '2026-02', 'cf_collection_reverse_factoring'));   // February: January's interest only
        $this->assertMoney(800000, $this->at($m, '2026-01', 'bs_portfolio_loans'));
        $this->assertMoney(600000, $this->at($m, '2026-04', 'bs_portfolio_loans'));                                    // 200,000 repaid in April
        $this->assertMoney(0, $this->at($m, '2027-01', 'bs_portfolio_loans'));
        $this->assertBalanced($m);
    }

    public function test_results_calculated_before_the_bank_principal_column_keep_the_old_rule(): void
    {
        $studyId = $this->calculated();
        DB::table('reverse_factoring_projection_results')->where('study_id', $studyId)->update(['bank_principal_repaid' => null]);
        DB::table('reverse_factoring_projection_results')->where('study_id', $studyId)->where('month', '2026-04-01')->update(['principal_collected' => 100000]);

        $m = $this->statements($studyId);

        // the old rule: the client's principal × the bank share = 100,000 × 80 %
        $this->assertMoney(800000 - 80000, $this->at($m, '2026-04', 'bs_portfolio_loans'));
    }
}
