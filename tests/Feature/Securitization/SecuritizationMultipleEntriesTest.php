<?php

namespace Tests\Feature\Securitization;

use Tests\Concerns\BuildsFinancialResults;
use Tests\Concerns\BuildsSecuritization;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  FinVero NBFS — Several sales on the same stream
//  Location: tests/Feature/Securitization/SecuritizationMultipleEntriesTest.php
//
//  The user can sell different cohorts of the same stream in different months.
//  Entry 1: January cohort, sold 1 April 2026 (discount 10 %, collection fee 1 %, expense 5,000).
//  Entry 2: February cohort, sold 1 June 2026 (discount 12 %, collection fee 0.5 %, expense 2,000).
//  Credit-loss provisions are switched off here; they are covered in SecuritizationCreditLossTest.
// ══════════════════════════════════════════════════════════════════
class SecuritizationMultipleEntriesTest extends TestCase
{
    use BuildsFinancialResults;
    use BuildsSecuritization;

    private function entries(): array
    {
        return [
            ['disbursement_date' => '2026-01', 'securitization_date' => '2026-04-01', 'annual_discount_rate' => 10,
             'collection_revenue_rate' => 1, 'mtl_early_settlement_rate' => 1, 'securitization_expense' => 5000],
            ['disbursement_date' => '2026-02', 'securitization_date' => '2026-06-01', 'annual_discount_rate' => 12,
             'collection_revenue_rate' => 0.5, 'mtl_early_settlement_rate' => 1, 'securitization_expense' => 2000],
        ];
    }

    private function twoSales(array $override = []): array
    {
        return $this->securitized(array_merge(['ecl_pct' => 0, 'securitize' => $this->entries()], $override));
    }

    public function test_each_entry_gets_its_own_result(): void
    {
        $r = $this->twoSales()['results'];

        $this->assertCount(2, $r);
        $this->assertSame(['2026-01', '2026-02'], [$r[0]->disbursement_date, $r[1]->disbursement_date]);
        $this->assertMoney(1000000, $r[0]->disbursement_amount);
        $this->assertMoney(500000, $r[1]->disbursement_amount);
    }

    public function test_each_entry_is_calculated_with_its_own_discount_rate(): void
    {
        $r = $this->twoSales()['results'];

        $first  = $this->expectedSale($this->clientLoan(1000000, '2026-01-01'), '2026-04-01', 10, 1);
        $second = $this->expectedSale($this->clientLoan(500000, '2026-02-01'), '2026-06-01', 12, 0.5);

        $this->assertMoney($first['npv'], $r[0]->net_present_value, '', 0.05);
        $this->assertMoney($second['npv'], $r[1]->net_present_value, '', 0.05);
        $this->assertMoney($first['npv'] - $first['principal'], $r[0]->profit_or_loss, '', 0.05);
        $this->assertMoney($second['npv'] - $second['principal'], $r[1]->profit_or_loss, '', 0.05);
    }

    public function test_each_sale_shows_in_its_own_month(): void
    {
        $r = $this->twoSales();
        $m = $r['m'];

        $this->assertMoney($r['results'][0]->net_present_value, $this->at($m, '2026-04', 'cf_securitization_npv'), '', 0.05);
        $this->assertMoney($r['results'][1]->net_present_value, $this->at($m, '2026-06', 'cf_securitization_npv'), '', 0.05);
        $this->assertMoney(0, $this->at($m, '2026-05', 'cf_securitization_npv'));
        $this->assertMoney(-5000, $this->at($m, '2026-04', 'cf_securitization_expense'));
        $this->assertMoney(-2000, $this->at($m, '2026-06', 'cf_securitization_expense'));
        $this->assertMoney($r['results'][0]->profit_or_loss, $this->at($m, '2026-04', 'securitization_profit_loss'), '', 0.05);
        $this->assertMoney($r['results'][1]->profit_or_loss, $this->at($m, '2026-06', 'securitization_profit_loss'), '', 0.05);
    }

    public function test_after_the_first_sale_only_the_second_cohort_remains(): void
    {
        $with    = $this->twoSales()['m'];
        $febOnly = $this->securitized(['ecl_pct' => 0, 'disbursements' => [1 => 500000]])['m'];

        foreach (['outstanding_portfolio', 'interest_income', 'principal_collected'] as $key) {
            foreach (['2026-04', '2026-05'] as $month) {
                $this->assertMoney($this->at($febOnly, $month, $key), $this->at($with, $month, $key), "{$key} in {$month}", 0.02);
            }
        }
    }

    public function test_when_everything_is_sold_no_portfolio_and_no_interest_remain(): void
    {
        $m = $this->twoSales()['m'];

        foreach (['2026-06', '2026-07', '2026-12', '2027-12'] as $month) {
            $this->assertMoney(0, $this->at($m, $month, 'outstanding_portfolio'), $month);
            $this->assertMoney(0, $this->at($m, $month, 'bs_portfolio'), $month);
            $this->assertMoney(0, $this->at($m, $month, 'interest_income'), $month);
            $this->assertMoney(0, $this->at($m, $month, 'principal_collected'), $month);
        }
    }

    public function test_collection_fees_of_both_sales_add_up(): void
    {
        $m      = $this->twoSales()['m'];
        $first  = $this->expectedSale($this->clientLoan(1000000, '2026-01-01'), '2026-04-01', 10, 1);
        $second = $this->expectedSale($this->clientLoan(500000, '2026-02-01'), '2026-06-01', 12, 0.5);

        foreach (['2026-05', '2026-06', '2026-07', '2026-12'] as $month) {
            $expected = ($first['collection'][$month] ?? 0) + ($second['collection'][$month] ?? 0);
            $this->assertMoney($expected, $this->at($m, $month, 'collection_revenue'), $month, 0.02);
        }
    }

    public function test_the_balance_sheet_balances_every_month_without_credit_loss_provisions(): void
    {
        $this->assertBalanced($this->twoSales()['m']);
    }
}
