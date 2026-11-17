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
//  FinVero NBFS — rows funded by the ODA facility instead of a bank loan
//  Location: tests/Feature/FinancialResults/OdaFundedRowsTest.php
//
//  Direct Factoring: each client row is funded by a bank bridge loan ("Bridge") or by the ODA ("ODA Facility").
//  Consumer Finance: each product is funded by bank MTLs ("By MTLs") or by ODAs ("By ODAs").
//  The pages send the debt share (100 − equity %) of the row; the row's choice decides who lends it:
//   • a bank-funded row borrows from the bank (bank interest, repaid on the bank loan's schedule);
//   • an ODA-funded row draws its debt share on the ODA in the disbursement month and borrows nothing from the
//     bank (the ODA statement charges the interest and settles the ODA from surplus cash).
//  It used to be different (found comparing with Vero, fix A2): an ODA factoring row was booked as a bank loan
//  that cost nothing and was never repaid, and a Consumer Finance row borrowed its debt share from the bank AND drew
//  it on the ODA (160 % of every loan).
//
//  Examples: invoices of 1,000,000 face value bought in January 2026, 90 days, CBE 22 % + spread 2 % = 24 %
//  → 943,396.23 paid out, 80 % debt = 754,716.98. Consumer Finance: 1,000,000 lent in January 2026, 80 % debt
//  = 800,000. The company starts with 1,000,000 cash and capital, so no extra ODA is needed.
// ══════════════════════════════════════════════════════════════════
class OdaFundedRowsTest extends TestCase
{
    use ActsOnStudies;
    use BuildsCompany;
    use BuildsFinancialResults;
    use BuildsStreamPages;

    private const MONTHS = 24;

    // phase 4 (Vero's rule): the discount is on the face value, so 1,000,000 − 1,000,000 × 24 % × 90 ÷ 360 = 940,000 is
    // paid out and 80 % of it is borrowed: 752,000 (it used to be 1,000,000 ÷ (1 + 24 % × 90 ÷ 360) × 80 % = 754,716.98)
    private const DF_DEBT = 752000.0;

    private const CF_DEBT = 800000.0;           // 1,000,000 × 80 %

    private function filled(float|int $value): array
    {
        return array_fill(0, self::MONTHS, $value);
    }

    private function january(float $amount): array
    {
        $out = $this->filled(0);
        $out[0] = $amount;

        return $out;
    }

    private function ga(): array
    {
        return [
            'cbe_corridor' => $this->filled(22), 'cbe_changes' => $this->filled(0),
            'margin_direct_factoring' => $this->filled(2), 'margin_consumer' => $this->filled(3),
            'odas_margin' => $this->filled(2.75), 'credit_interest' => $this->filled(0), 'reserve' => ['legal_reserve_rate' => 0],
        ];
    }

    /** Saves the rows on the stream page, presses Calculate and builds the statements. */
    private function statements(string $product, string $page, array $rows): array
    {
        [, $user, $study, $url] = $this->streamSetup($product, $page, ['general_assumptions' => $this->ga()]);
        DB::table('study_opening_balances')->insert([
            'financial_study_id' => $study->id, 'cash_bank' => 1000000,
            'equity_data' => json_encode(['paid_up_capital' => 1000000]), 'fixed_assets' => json_encode([]),
            'portfolio' => json_encode([]), 'liabilities_data' => json_encode([]),
        ]);
        $this->actingAs($user)->post($url, ['rows' => $rows])->assertRedirect();
        $this->actingAs($user)->post($url . '/calculate')->assertRedirect();

        $row = DB::table('financial_studies')->find($study->id);

        return [$study->id, FinancialResultsAggregator::build($study->id, $this->months(self::MONTHS), $row, $this->ga(), [$product])];
    }

    /** A factoring row as the page sends it: the ODA option zeroes the bank columns and fills the ODA ones. */
    private function factoringRow(string $client, string $mode): array
    {
        $isOda = $mode === 'oda';

        return [
            'investing_category' => $client, 'funding_mode' => $mode, 'invoice_tenor_days' => 90, 'spread_rate' => 2,
            'face_value_monthly' => $this->january(1000000),
            'admin_fee_monthly' => $this->filled(0), 'ecl_rate_monthly' => $this->filled(0),
            'funding_equity_pct' => $this->filled(20),
            'funding_loans_pct' => $this->filled($isOda ? 0 : 80), 'funding_loans_rate' => $this->filled($isOda ? 0 : 24),
            'funding_oda_pct' => $this->filled($isOda ? 80 : 0), 'funding_oda_rate' => $this->filled($isOda ? 2.75 : 0),
        ];
    }

    /** A Consumer Finance product as the page sends it: the same debt share in the bank and the ODA columns. */
    private function consumerRow(string $product, string $fundedBy): array
    {
        return [
            'product_name' => $product, 'funded_by' => $fundedBy, 'flat_rate_monthly' => $this->filled(24),
            'tenor_months' => 24, 'grace_months' => 0, 'portfolio_by_year' => $this->january(1000000),
            'admin_fee_monthly' => $this->filled(0), 'ecl_rate_monthly' => $this->filled(0),
            'funding_equity_pct' => $this->filled(20), 'funding_loans_pct' => $this->filled(80),
            'funding_loans_rate' => $this->filled(25), 'funding_oda_pct' => $this->filled(80), 'funding_oda_rate' => $this->filled(24.75),
        ];
    }

    private function assertNoBankLoan(array $m, string $stream): void
    {
        foreach ($this->months(self::MONTHS) as $month) {
            $this->assertMoney(0, $this->at($m, $month, "cf_bank_received_{$stream}"), "{$month} bank loan received");
            $this->assertMoney(0, $this->at($m, $month, 'bs_portfolio_loans'), "{$month} bank loans on the balance sheet");
        }
    }

    private function dfResult(int $studyId, string $month): object
    {
        return $this->resultRow('direct_factoring_projection_results', $studyId, $month);
    }

    private function cfTotal(int $studyId, string $column): float
    {
        return (float) DB::table('consumer_finance_projection_results')->where('study_id', $studyId)->sum($column);
    }

    // ── Direct Factoring ─────────────────────────────────────────────────────

    public function test_an_oda_factoring_row_draws_its_debt_share_on_the_oda_and_borrows_nothing_from_the_bank(): void
    {
        [$studyId, $m] = $this->statements('direct_factoring', 'sales/direct-factoring', [$this->factoringRow('Client B', 'oda')]);

        $this->assertEqualsWithDelta(self::DF_DEBT, (float) $this->dfResult($studyId, '2026-01')->new_disbursements_oda, 0.01);
        $this->assertEquals(0, $this->dfResult($studyId, '2026-01')->new_disbursements_bank);
        $this->assertEquals(0, DB::table('direct_factoring_projection_results')->where('study_id', $studyId)->sum('bank_interest_expense'));

        $this->assertMoney(self::DF_DEBT, $this->at($m, '2026-01', 'cf_oda_received_direct_factoring'));
        $this->assertMoney(self::DF_DEBT, $this->at($m, '2026-01', 'oda_withdrawals'));
        // Rule changed (phase 5, as Vero): the cash above the minimum (none here) repays what the month drew on the ODA.
        // The company starts with 1,000,000: after paying the 940,000 and drawing the 752,000 it holds about 812,000,
        // so the 752,000 is repaid in January and the ODA charges no interest. It used to keep the drawdown and charge
        // its interest while the cash stayed in the bank.
        $this->assertMoney(self::DF_DEBT, $this->at($m, '2026-01', 'oda_settlements'));
        $this->assertMoney(0.0, $this->at($m, '2026-01', 'oda_end_balance'));
        $this->assertMoney(0.0, $this->at($m, '2026-01', 'oda_interest_expense'));
        $this->assertNoBankLoan($m, 'direct_factoring');
        $this->assertBalanced($m);
    }

    public function test_a_factoring_row_saved_with_the_old_overdraft_name_is_funded_by_the_oda_too(): void
    {
        // 'overdraft' is the name the table was created with ('bridge' | 'overdraft'); the page now sends 'oda'
        $row = array_diff_key($this->factoringRow('Client B', 'overdraft'), array_flip(['funding_loans_pct', 'funding_oda_pct']));
        [$studyId, $m] = $this->statements('direct_factoring', 'sales/direct-factoring', [$row]);

        $this->assertEqualsWithDelta(self::DF_DEBT, (float) $this->dfResult($studyId, '2026-01')->new_disbursements_oda, 0.01);
        $this->assertEquals(0, DB::table('direct_factoring_projection_results')->where('study_id', $studyId)->sum('bank_interest_expense'));
        $this->assertNoBankLoan($m, 'direct_factoring');
        $this->assertBalanced($m);
    }

    public function test_bridge_and_oda_factoring_rows_each_borrow_from_their_own_lender(): void
    {
        [$studyId, $m] = $this->statements('direct_factoring', 'sales/direct-factoring', [
            $this->factoringRow('Client A', 'bridge'), $this->factoringRow('Client B', 'oda'),
        ]);

        $this->assertEqualsWithDelta(self::DF_DEBT, (float) $this->dfResult($studyId, '2026-01')->new_disbursements_bank, 0.01);
        $this->assertEqualsWithDelta(self::DF_DEBT, (float) $this->dfResult($studyId, '2026-01')->new_disbursements_oda, 0.01);

        // the bank lends the bridge row's share only (it used to lend 80 % of both rows: 1,509,433.96)
        $this->assertMoney(self::DF_DEBT, $this->at($m, '2026-01', 'cf_bank_received_direct_factoring'));
        $this->assertMoney(self::DF_DEBT, $this->at($m, '2026-01', 'cf_oda_received_direct_factoring'));
        $this->assertMoney(self::DF_DEBT, $this->at($m, '2026-02', 'bs_portfolio_loans'));
        // the bridge loan is repaid in April, the month the invoices are collected (January + ceil(90 ÷ 30); phase 4 —
        // it used to be March), and nothing is left owing to the bank
        $this->assertMoney(self::DF_DEBT, $this->at($m, '2026-03', 'bs_portfolio_loans'));
        $this->assertMoney(0, $this->at($m, '2026-04', 'bs_portfolio_loans'));
        $this->assertMoney(0, $this->at($m, '2027-12', 'bs_portfolio_loans'));
        $this->assertBalanced($m);
    }

    // ── Consumer Finance ─────────────────────────────────────────────────────

    public function test_a_consumer_finance_product_funded_by_odas_draws_on_the_oda_and_borrows_nothing_from_the_bank(): void
    {
        [$studyId, $m] = $this->statements('consumer_finance', 'sales/consumer-finance', [$this->consumerRow('Personal Loan', 'by_odas')]);

        $this->assertMoney(self::CF_DEBT, $this->cfTotal($studyId, 'new_disbursements_oda'));
        $this->assertMoney(0, $this->cfTotal($studyId, 'new_disbursements_bank'));
        $this->assertMoney(0, $this->cfTotal($studyId, 'bank_funding_cost'));
        $this->assertMoney(0, $this->cfTotal($studyId, 'bank_principal_repaid'));

        $this->assertMoney(self::CF_DEBT, $this->at($m, '2026-01', 'cf_oda_received_consumer_finance'));
        $this->assertNoBankLoan($m, 'consumer_finance');
        $this->assertBalanced($m);
    }

    public function test_a_consumer_finance_product_funded_by_mtls_borrows_from_the_bank_and_draws_nothing_on_the_oda(): void
    {
        [$studyId, $m] = $this->statements('consumer_finance', 'sales/consumer-finance', [$this->consumerRow('Personal Loan', 'by_bank')]);

        $this->assertMoney(0, $this->cfTotal($studyId, 'new_disbursements_oda'));
        $this->assertMoney(self::CF_DEBT, $this->cfTotal($studyId, 'new_disbursements_bank'));
        // the bank loan: 800,000 at CBE 22 % + margin 3 % = 25 %, January's 31 days, booked with the February payment
        $this->assertMoney(800000 * 0.25 * 31 / 360, (float) DB::table('consumer_finance_projection_results')->where('study_id', $studyId)->where('month', 1)->value('bank_funding_cost'), '', 0.02);

        $this->assertMoney(self::CF_DEBT, $this->at($m, '2026-01', 'cf_bank_received_consumer_finance'));
        foreach ($this->months(self::MONTHS) as $month) {
            $this->assertMoney(0, $this->at($m, $month, 'cf_oda_received_consumer_finance'), $month);
        }
        $this->assertBalanced($m);
    }

    public function test_consumer_finance_products_funded_by_mtls_and_by_odas_each_borrow_from_their_own_lender(): void
    {
        [$studyId, $m] = $this->statements('consumer_finance', 'sales/consumer-finance', [
            $this->consumerRow('Personal Loan', 'by_bank'), $this->consumerRow('Durables', 'by_odas'),
        ]);

        // 2,000,000 lent: 800,000 from the bank, 800,000 from the ODA, 400,000 from the company (it used to be 1,600,000 + 1,600,000)
        $this->assertMoney(self::CF_DEBT, $this->at($m, '2026-01', 'cf_bank_received_consumer_finance'));
        $this->assertMoney(self::CF_DEBT, $this->at($m, '2026-01', 'cf_oda_received_consumer_finance'));
        $this->assertMoney(self::CF_DEBT, $this->at($m, '2026-01', 'bs_portfolio_loans'));
        $this->assertBalanced($m);
    }

    // ── Results calculated before this change ────────────────────────────────

    public function test_results_calculated_before_the_bank_column_keep_the_old_rule_until_calculate_is_pressed_again(): void
    {
        [$studyId] = $this->statements('consumer_finance', 'sales/consumer-finance', [$this->consumerRow('Personal Loan', 'by_bank')]);
        DB::table('consumer_finance_projection_results')->where('study_id', $studyId)->update(['new_disbursements_bank' => null]);
        DB::table('consumer_finance_projection_results')->where('study_id', $studyId)->where('month', 0)->update(['new_disbursements' => 500000]);

        $m = FinancialResultsAggregator::build($studyId, $this->months(self::MONTHS), DB::table('financial_studies')->find($studyId), $this->ga(), ['consumer_finance']);

        // the old rule: disbursements × the product's bank share = 500,000 × 80 %
        $this->assertMoney(400000, $this->at($m, '2026-01', 'cf_bank_received_consumer_finance'));
    }
}
