<?php

namespace Tests\Feature\Securitization;

use Tests\Concerns\BuildsFinancialResults;
use Tests\Concerns\BuildsSecuritization;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  FinVero NBFS — Securitization: the figures of one sale
//  Location: tests/Feature/Securitization/SecuritizationFiguresTest.php
//
//  Sale used in these tests (unless a test says otherwise):
//    Leasing, monthly installments, paid at the end, 24 months, client rate 23 % (CBE 20 % + 3 %),
//    80 % funded by a bank loan at 22 %. Two cohorts: January 2026 (1,000,000) and February 2026 (500,000).
//    The JANUARY cohort is sold on 1 April 2026: discount rate 10 %, collection fee 1 %,
//    early-settlement fee 1 %, fixed securitization expense 5,000.
//
//  Every expected figure below is calculated independently from the LoanEngine.
// ══════════════════════════════════════════════════════════════════
class SecuritizationFiguresTest extends TestCase
{
    use BuildsFinancialResults;
    use BuildsSecuritization;

    private function sale(array $override = []): array
    {
        return array_merge([
            'disbursement_date' => '2026-01', 'securitization_date' => '2026-04-01', 'annual_discount_rate' => 10,
            'collection_revenue_rate' => 1, 'mtl_early_settlement_rate' => 1, 'securitization_expense' => 5000,
        ], $override);
    }

    private function run1(array $option = []): array
    {
        return $this->securitized(array_merge(['securitize' => [$this->sale()]], $option));
    }

    // ── The entry ─────────────────────────────────────────────────────────────

    public function test_one_entry_gives_one_result_for_the_securitized_cohort_only(): void
    {
        $r = $this->run1()['results'];

        $this->assertCount(1, $r);
        $this->assertSame('leasing', $r[0]->revenue_stream);
        $this->assertSame('2026-01', $r[0]->disbursement_date);
        $this->assertMoney(1000000, $r[0]->disbursement_amount);                              // not the February 500,000
    }

    public function test_schedule_amounts_are_the_installments_from_the_securitization_date(): void
    {
        $r        = $this->run1()['results'][0];
        $expected = $this->expectedSale($this->clientLoan(1000000, '2026-01-01'), '2026-04-01', 10, 1);

        $this->assertMoney($expected['amounts'], $r->schedule_amounts, '', 0.05);              // 22 installments, April 2026 → January 2028
    }

    public function test_interest_in_the_schedule_is_the_cash_interest_of_those_installments(): void
    {
        $r        = $this->run1()['results'][0];
        $expected = $this->expectedSale($this->clientLoan(1000000, '2026-01-01'), '2026-04-01', 10, 1);

        $this->assertGreaterThan(0, $r->interest_in_schedule);                                 // reading the wrong field gave 0
        $this->assertMoney($expected['interest'], $r->interest_in_schedule, '', 0.05);
    }

    public function test_principal_amounts_are_the_schedule_amounts_less_the_interest_in_them(): void
    {
        $r        = $this->run1()['results'][0];
        $schedule = $this->clientLoan(1000000, '2026-01-01');

        $principalAmounts = $r->schedule_amounts - $r->interest_in_schedule;
        $this->assertMoney($this->balanceBefore($schedule, '2026-04'), $principalAmounts, '', 0.05);   // = the loan still outstanding at the end of March
    }

    public function test_the_npv_discounts_each_monthly_installment_by_one_more_month(): void
    {
        $r        = $this->run1()['results'][0];
        $expected = $this->expectedSale($this->clientLoan(1000000, '2026-01-01'), '2026-04-01', 10, 1);

        $this->assertMoney($expected['npv'], $r->net_present_value, '', 0.05);
        $this->assertMoney(1051430.79, $r->net_present_value, '', 0.05);
    }

    public function test_the_gain_is_npv_minus_principal_amounts_minus_the_interest_accrued_but_not_paid(): void
    {
        $r = $this->run1()['results'][0];

        // monthly loans pay all their interest every month, so nothing is accrued at the end of March
        $this->assertMoney($r->net_present_value - ($r->schedule_amounts - $r->interest_in_schedule), $r->profit_or_loss, '', 0.05);
        $this->assertMoney(119332.02, $r->profit_or_loss, '', 0.05);
    }

    // Round 2 (Vero's method; the user's rule for conventions): the sale month's installment is sold (in the NPV) and the
    // company collects it for the buyer, so it earns the fee on it too. This test said the fee started the month after
    // the sale (April: 0). Example: the 1,000,000 loan pays 52,505.36 a month → 1 % = 525.05 in April as in May.
    public function test_collection_fee_starts_in_the_sale_month(): void
    {
        $r        = $this->run1();
        $expected = $this->expectedSale($this->clientLoan(1000000, '2026-01-01'), '2026-04-01', 10, 1);

        $this->assertMoney(525.05, $this->at($r['m'], '2026-04', 'collection_revenue'));       // the sale month: 1 % of April's installment (it was 0)
        $this->assertMoney(525.05, $this->at($r['m'], '2026-05', 'collection_revenue'));       // 1 % of the May installment
        foreach ($expected['collection'] as $month => $fee) {
            if (in_array($month, $r['months'], true)) {                                       // the last installment (Jan 2028) falls after the study
                $this->assertMoney($fee, $this->at($r['m'], $month, 'collection_revenue'), $month);
            }
        }
        $this->assertMoney(array_sum($expected['collection']), $r['results'][0]->collection_revenue_total, '', 0.05);
    }

    public function test_the_settlement_fee_is_on_the_bank_balance_just_before_the_sale_not_a_sum_of_balances(): void
    {
        $r         = $this->run1()['results'][0];
        $bankAtSec = $this->balanceBefore($this->bankLoan(1000000, '2026-01-01'), '2026-04');

        $this->assertMoney(745185.66, $bankAtSec, '', 0.05);
        $this->assertMoney($bankAtSec * 0.01, $r->settlement_expense, '', 0.05);               // 1 %
        $this->assertMoney($bankAtSec, $r->bank_facility_balance_at_sec, '', 0.05);            // monthly loan: no accrued bank interest
    }

    public function test_the_fixed_securitization_expense_is_kept(): void
    {
        $this->assertMoney(5000, $this->run1()['results'][0]->securitization_expense);
    }

    // ── What shows in the statements ──────────────────────────────────────────

    public function test_cash_flow_of_the_sale_month(): void
    {
        $m = $this->run1(['ecl_pct' => 0])['m'];

        $this->assertMoney(1051430.79, $this->at($m, '2026-04', 'cf_securitization_npv'), '', 0.05);          // proceeds in
        $this->assertMoney(-745185.66, $this->at($m, '2026-04', 'cf_securitization_mtl_principal'), '', 0.05); // bank loan repaid early
        $this->assertMoney(-7451.86, $this->at($m, '2026-04', 'cf_securitization_settlement'), '', 0.05);       // early settlement fee
        $this->assertMoney(-5000, $this->at($m, '2026-04', 'cf_securitization_expense'));                       // issuance cost
    }

    public function test_the_sale_cash_items_appear_in_the_sale_month_only(): void
    {
        $m = $this->run1(['ecl_pct' => 0])['m'];

        foreach (['cf_securitization_npv', 'cf_securitization_mtl_principal', 'cf_securitization_settlement', 'cf_securitization_expense', 'securitization_profit_loss'] as $key) {
            foreach ($this->series($m, $key) as $month => $value) {
                if ($month !== '2026-04') {
                    $this->assertMoney(0, $value, "{$key} in {$month}");
                }
            }
        }
    }

    public function test_income_statement_of_the_sale_month(): void
    {
        $m = $this->run1(['ecl_pct' => 0])['m'];

        $this->assertMoney(119332.02, $this->at($m, '2026-04', 'securitization_profit_loss'), '', 0.05);
        $this->assertMoney(5000, $this->at($m, '2026-04', 'securitization_expense'));
        $this->assertMoney(7451.86, $this->at($m, '2026-04', 'settlement_expense'), '', 0.05);
    }

    public function test_the_study_is_unchanged_before_the_sale_month(): void
    {
        $with    = $this->run1(['ecl_pct' => 0])['m'];
        $without = $this->securitized(['ecl_pct' => 0])['m'];

        foreach (['2026-01', '2026-02', '2026-03'] as $month) {
            foreach ($without[$month] as $key => $value) {
                if (is_numeric($value)) {
                    $this->assertMoney((float) $value, (float) ($with[$month][$key] ?? 0), "{$key} in {$month}", 0.005);
                }
            }
        }
    }

    public function test_the_sold_cohort_leaves_the_books_and_the_other_cohort_is_untouched(): void
    {
        $with    = $this->run1()['m'];
        $febOnly = $this->securitized(['disbursements' => [1 => 500000]])['m'];               // the study as if January never happened

        foreach (['outstanding_portfolio', 'leasing_outstanding_portfolio', 'interest_income', 'leasing_interest_income',
                  'accrued_revenue', 'principal_collected', 'new_disbursements', 'bs_portfolio', 'bs_accrued_revenue', 'bs_accrued_expense'] as $key) {
            foreach ($this->series($with, $key) as $month => $value) {
                if ($month >= '2026-04') {
                    $this->assertMoney($this->at($febOnly, $month, $key), $value, "{$key} in {$month}", 0.02);
                }
            }
        }
    }

    public function test_a_study_with_the_securitization_product_but_no_entries_is_unchanged(): void
    {
        $with    = $this->securitized(['with_product' => true])['m'];
        $without = $this->securitized()['m'];

        foreach ($this->series($without, 'net_profit') as $month => $profit) {
            $this->assertMoney($profit, $this->at($with, $month, 'net_profit'), $month, 0.005);
            $this->assertMoney($this->at($without, $month, 'bs_portfolio'), $this->at($with, $month, 'bs_portfolio'), $month, 0.005);
        }
    }

    // ── The balance sheet ─────────────────────────────────────────────────────

    public function test_the_balance_sheet_balances_every_month_without_credit_loss_provisions(): void
    {
        $this->assertBalanced($this->run1(['ecl_pct' => 0])['m']);
    }

    public function test_the_balance_sheet_balances_with_provisions_in_a_one_year_study(): void
    {
        $this->assertBalanced($this->run1(['years' => 1])['m']);
    }

    public function test_the_balance_sheet_balances_every_month_with_provisions_over_two_years(): void
    {
        $this->assertBalanced($this->run1()['m']);
    }
}
