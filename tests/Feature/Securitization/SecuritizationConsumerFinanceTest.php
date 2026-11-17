<?php

namespace Tests\Feature\Securitization;

use App\Http\Controllers\ConsumerFinanceProjectionController;
use App\Services\FinancialResults\FinancialResultsAggregator;
use App\Services\LoanEngine;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\BuildsFinancialResults;
use Tests\Concerns\BuildsSecuritization;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  FinVero NBFS — Securitization of a Consumer Finance cohort
//  Location: tests/Feature/Securitization/SecuritizationConsumerFinanceTest.php
//
//  The sale must be built from the SAME loans the Consumer Finance page calculates:
//    • client loan: 24 % FLAT converted to a decreasing rate (not CBE + a spread), locked at origination
//    • bank loan: 80 % of the cohort at CBE 22 % + the "consumer" bank margin (3 %)
//  Two cohorts: January 2026 (1,000,000) and February 2026 (500,000), 24 months each.
//  The JANUARY cohort is sold on 1 April 2026: discount 10 %, collection fee 1 %, settlement fee 1 %, expense 5,000.
//  Every expected figure is calculated independently from the LoanEngine.
// ══════════════════════════════════════════════════════════════════
class SecuritizationConsumerFinanceTest extends TestCase
{
    use BuildsFinancialResults;
    use BuildsSecuritization;

    private function sold(array $o = []): array
    {
        $years       = 3;
        $totalMonths = 36;
        $months      = $this->months($totalMonths);
        $ga = [
            'cbe_corridor'      => array_fill(0, $totalMonths, 22),
            'cbe_changes'       => array_fill(0, $totalMonths, 0),
            'margin_consumer'   => array_fill(0, $totalMonths, $o['margin'] ?? 3),
            'credit_interest'   => array_fill(0, $totalMonths, 0),
            'reserve' => ['legal_reserve_rate' => 0],
        ];
        $products  = ['consumer_finance', 'securitization'];
        $companyId = DB::table('companies')->insertGetId(['name' => 'CF Sec Co ' . uniqid()]);
        $studyId   = DB::table('financial_studies')->insertGetId([
            'company_id'          => $companyId,
            'name'                => 'CF Sec Study',
            'study_start_date'    => '2026-01-01',
            'operation_start_date' => $o['operation_start'] ?? null,
            'duration_years'      => $years,
            'corporate_tax_rate'  => 0,
            'general_assumptions' => json_encode($ga),
            'products'            => json_encode($products),
            'expenses_data'       => json_encode([]),
            'fixed_assets_data'   => json_encode([]),
        ]);

        $portfolio    = array_fill(0, $totalMonths, 0);
        $portfolio[0] = 1000000;
        $portfolio[1] = 500000;
        DB::table('consumer_finance_projection_rows')->insert([
            'study_id'           => $studyId,
            'product_id'         => null,
            'product_name'       => 'Personal Loan',
            'flat_rate_monthly'  => json_encode(array_fill(0, $totalMonths, 24)),
            'tenor_months'       => 24,
            'grace_months'       => 0,
            'funded_by'          => 'by_bank',
            'row_order'          => 0,
            'portfolio_by_year'  => json_encode($portfolio),
            'admin_fee_monthly'  => json_encode(array_fill(0, $totalMonths, 0)),
            'ecl_rate_monthly'   => json_encode(array_fill(0, $totalMonths, 0)),
            'funding_equity_pct' => json_encode(array_fill(0, $totalMonths, 20)),
            'funding_loans_pct'  => json_encode(array_fill(0, $totalMonths, 80)),
            'funding_loans_rate' => json_encode(array_fill(0, $totalMonths, 25)),
            'funding_oda_pct'    => json_encode(array_fill(0, $totalMonths, 0)),
            'funding_oda_rate'   => json_encode(array_fill(0, $totalMonths, 5)),
            'created_at'         => now(),
            'updated_at'         => now(),
        ]);
        DB::table('study_opening_balances')->insert([
            'financial_study_id' => $studyId,
            'cash_bank'          => 0,
            'equity_data'        => json_encode(['paid_up_capital' => 0]),
            'fixed_assets'       => json_encode([]),
            'portfolio'          => json_encode([]),
            'liabilities_data'   => json_encode([]),
        ]);
        DB::table('securitization_configs')->insert([
            'study_id'                  => $studyId,
            'revenue_stream'            => 'consumer_finance',
            'disbursement_date'         => '2026-01',
            'securitization_date'       => '2026-04-01',
            'annual_discount_rate'      => 10,
            'collection_revenue_rate'   => 1,
            'mtl_early_settlement_rate' => 1,
            'securitization_expense'    => 5000,
            'row_order'                 => 0,
        ]);

        // Press "Calculate" on the Consumer Finance page: it also recalculates the securitization.
        (new ConsumerFinanceProjectionController())->calculate(Request::create('/'), $companyId, $studyId);

        $study = DB::table('financial_studies')->find($studyId);

        return [
            'm'       => FinancialResultsAggregator::build($studyId, $months, $study, $ga, $products),
            'result'  => DB::table('securitization_results')->where('study_id', $studyId)->first(),
            'results' => DB::table('securitization_results')->where('study_id', $studyId)->get()->all(),
            'studyId' => $studyId,
        ];
    }

    private function cfClient(float $principal, string $disbursement): array
    {
        return LoanEngine::generate([
            'principal' => $principal, 'annual_rate' => ConsumerFinanceProjectionController::flatToDecreasing(24, 24), 'term_months' => 24,
            'grace_months' => 0, 'disbursement_date' => $disbursement, 'schedule_type' => 'normal', 'payment_timing' => 'end',
            'installment_interval' => 'monthly', 'step_pct' => 0, 'step_interval' => 'annual', 'corridor_changes' => [],
        ])['schedule'];
    }

    private function cfBank(float $principal, string $disbursement, float $margin = 0.03): array
    {
        return LoanEngine::generate([
            'principal' => $principal, 'annual_rate' => 0.22 + $margin, 'term_months' => 24, 'grace_months' => 0, 'disbursement_date' => $disbursement,
            'schedule_type' => 'normal', 'payment_timing' => 'end', 'installment_interval' => 'monthly', 'step_pct' => 0, 'step_interval' => 'annual',
            'corridor_changes' => [['date' => $disbursement, 'corridor_rate' => 0.22, 'margin' => $margin]],
        ])['schedule'];
    }

    public function test_one_entry_gives_one_result_for_the_january_cohort_only(): void
    {
        $r = $this->sold()['results'];

        $this->assertCount(1, $r);
        $this->assertSame('consumer_finance', $r[0]->revenue_stream);
        $this->assertSame('2026-01', $r[0]->disbursement_date);
        $this->assertMoney(1000000, $r[0]->disbursement_amount);                       // not the February 500,000
    }

    public function test_schedule_amounts_are_the_installments_of_the_decreasing_rate_loan_from_the_sale_date(): void
    {
        $r        = $this->sold()['result'];
        $expected = $this->expectedSale($this->cfClient(1000000, '2026-01-01'), '2026-04-01', 10, 1);

        $this->assertMoney($expected['amounts'], $r->schedule_amounts, '', 0.05);
        $this->assertGreaterThan(0, $r->interest_in_schedule);
        $this->assertMoney($expected['interest'], $r->interest_in_schedule, '', 0.05);
    }

    public function test_the_client_loan_uses_the_flat_rate_conversion_not_cbe_plus_a_spread(): void
    {
        $r = $this->sold()['result'];

        $wrong = LoanEngine::generate([
            'principal' => 1000000, 'annual_rate' => 0.25, 'term_months' => 24, 'disbursement_date' => '2026-01-01',
            'schedule_type' => 'normal', 'payment_timing' => 'end', 'installment_interval' => 'monthly',
        ])['schedule'];
        $wrongAmounts = $this->expectedSale($wrong, '2026-04-01', 10, 1)['amounts'];

        $this->assertGreaterThan(1000, abs($wrongAmounts - $r->schedule_amounts));
    }

    public function test_the_npv_discounts_each_monthly_installment_by_one_more_month(): void
    {
        $r        = $this->sold()['result'];
        $expected = $this->expectedSale($this->cfClient(1000000, '2026-01-01'), '2026-04-01', 10, 1);

        $this->assertMoney($expected['npv'], $r->net_present_value, '', 0.05);
    }

    public function test_the_gain_is_npv_minus_the_loan_still_outstanding_at_the_sale(): void
    {
        $r        = $this->sold()['result'];
        $schedule = $this->cfClient(1000000, '2026-01-01');

        // monthly loan: nothing is accrued but unpaid at the end of March
        $this->assertMoney($r->net_present_value - $this->balanceBefore($schedule, '2026-04'), $r->profit_or_loss, '', 0.05);
        $this->assertMoney($r->net_present_value - ($r->schedule_amounts - $r->interest_in_schedule), $r->profit_or_loss, '', 0.05);
    }

    public function test_the_bank_balance_at_the_sale_is_that_of_the_bank_loan_at_cbe_plus_the_consumer_margin(): void
    {
        $r        = $this->sold()['result'];
        $expected = $this->balanceBefore($this->cfBank(800000, '2026-01-01'), '2026-04');

        $this->assertMoney($expected, $r->bank_facility_balance_at_sec, '', 0.05);
        $this->assertMoney(round($expected * 0.01, 2), $r->settlement_expense, '', 0.05);       // 1 % early settlement fee on that balance
    }

    public function test_the_consumer_margin_in_the_general_assumptions_is_the_one_used(): void
    {
        $r        = $this->sold(['margin' => 5])['result'];
        $expected = $this->balanceBefore($this->cfBank(800000, '2026-01-01', 0.05), '2026-04');

        $this->assertMoney($expected, $r->bank_facility_balance_at_sec, '', 0.05);
    }

    public function test_the_sale_cash_reaches_the_cash_flow_in_the_sale_month_only(): void
    {
        $x = $this->sold();
        $m = $x['m'];

        $this->assertMoney($x['result']->net_present_value, $this->at($m, '2026-04', 'cf_securitization_npv'), '', 0.05);
        $this->assertMoney(0, $this->at($m, '2026-03', 'cf_securitization_npv'));
        $this->assertMoney(0, $this->at($m, '2026-05', 'cf_securitization_npv'));
    }

    private function interestByMonth(array $schedule): array
    {
        $out = [];
        foreach ($schedule as $row) {
            if ($row['row_type'] === 'payment') {
                $month       = substr($row['date'], 0, 7);
                $out[$month] = ($out[$month] ?? 0.0) + $row['interest'];
            }
        }

        return $out;
    }

    public function test_after_the_sale_only_the_february_cohort_earns_interest(): void
    {
        $m        = $this->sold()['m'];
        $january  = $this->interestByMonth($this->cfClient(1000000, '2026-01-01'));
        $february = $this->interestByMonth($this->cfClient(500000, '2026-02-01'));

        foreach ($this->months(36) as $month) {
            $expected = ($month < '2026-04' ? ($january[$month] ?? 0.0) : 0.0) + ($february[$month] ?? 0.0);   // from April the January cohort belongs to the SPV
            $this->assertMoney($expected, $this->at($m, $month, 'interest_income'), $month, 0.05);
        }
    }

    public function test_after_the_sale_the_bank_loan_is_what_the_february_bank_loan_owes(): void
    {
        $m        = $this->sold()['m'];
        $january  = $this->cfBank(800000, '2026-01-01');
        $february = $this->cfBank(400000, '2026-02-01');

        foreach ($february as $row) {
            $month = substr($row['date'], 0, 7);
            if ($month < '2026-04' || $month > '2028-12') {
                continue;
            }
            $this->assertMoney($row['closing_balance'], $this->at($m, $month, 'bs_portfolio_loans'), $month, 0.05);   // the January bank loan was settled with the sale
        }
        $this->assertMoney($this->balanceBefore($january, '2026-04') + $this->balanceBefore($february, '2026-04'), $this->at($m, '2026-03', 'bs_portfolio_loans'), '', 0.05);
    }

    public function test_the_balance_sheet_balances_every_month(): void
    {
        $this->assertBalanced($this->sold()['m']);
    }

    // round 3: nothing is lent before the operation start (the calculation ignores the 1,000,000 stored in January when
    // the operation starts in February), so selling January's loans sells nothing; the rebuild used to lend them again
    // and book a sale of 1,000,000 that the portfolio never had
    public function test_a_sale_of_a_month_before_the_operation_start_sells_nothing(): void
    {
        $sold = $this->sold(['operation_start' => '2026-02-01']);

        $this->assertMoney(0, $sold['result']->disbursement_amount);
        $this->assertMoney(0, $sold['result']->securitization_expense, 'no expense on a sale of nothing (it was 5,000)');
        $this->assertMoney(0, $this->at($sold['m'], '2026-04', 'securitization_expense'));
        $this->assertMoney(0, $this->at($sold['m'], '2026-01', 'bs_portfolio_loans'));
        $this->assertBalanced($sold['m']);
    }

    // round 3: when no consumer finance product lends any more, a sale of its loans sells nothing (it kept the NPV and
    // the gain of loans that are no longer there)
    public function test_removing_every_consumer_finance_product_empties_its_sale(): void
    {
        $sold = $this->sold();
        $companyId = (int) DB::table('financial_studies')->where('id', $sold['studyId'])->value('company_id');

        (new ConsumerFinanceProjectionController())->save(Request::create('/', 'POST', ['rows' => []]), $companyId, $sold['studyId']);

        $this->assertMoney(0, DB::table('securitization_results')->where('study_id', $sold['studyId'])->value('disbursement_amount'));
        $this->assertMoney(0, DB::table('securitization_results')->where('study_id', $sold['studyId'])->value('securitization_expense'));
    }
}
