<?php

namespace Tests\Feature\Securitization;

use Tests\Concerns\BuildsFinancialResults;
use Tests\Concerns\BuildsSecuritization;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  FinVero NBFS — when a Leasing cohort is sold, compared with its bank loan
//  Location: tests/Feature/Securitization/SecuritizationSaleTimingTest.php
//
//  The bank balance settled at the sale is the bank loan's balance at the start of the sale month, as Vero
//  (Study::calculateSecuritizationLoans: the beginning balance of the sale month, 0 when the loan has ended):
//    • sold in the month it is lent: the whole bank loan (the January cohort: 80 % of 1,000,000 = 800,000);
//    • sold after the bank loan ended: nothing.
//  The user's decision, 2026-12-02 (fixed as Vero calculates them). Settlement fee 1 %.
// ══════════════════════════════════════════════════════════════════
class SecuritizationSaleTimingTest extends TestCase
{
    use BuildsFinancialResults;
    use BuildsSecuritization;

    private function soldIn(string $sale, array $o = []): array
    {
        return $this->securitized($o + ['securitize' => [[
            'disbursement_date' => '2026-01', 'securitization_date' => $sale,
            'annual_discount_rate' => 10, 'collection_revenue_rate' => 1, 'mtl_early_settlement_rate' => 1,
        ]]]);
    }

    public function test_a_cohort_sold_in_the_month_it_is_lent_settles_the_whole_bank_loan(): void
    {
        $x = $this->soldIn('2026-01-01');

        $this->assertMoney(800000, (float) $x['results'][0]->bank_facility_balance_at_sec);
        $this->assertMoney(8000, (float) $x['results'][0]->settlement_expense);
        // the cohort is still lent in January (as Vero); it is the basis of the expenses at a % of the disbursements
        $this->assertMoney(1000000, $this->at($x['m'], '2026-01', 'leasing_new_disbursements'));
        $this->assertMoney(1000000, $this->at($x['m'], '2026-01', 'new_disbursements'));
        $this->assertBalanced($x['m']);
    }

    public function test_a_cohort_sold_the_month_after_it_is_lent_still_balances(): void
    {
        $x = $this->soldIn('2026-02-01');

        $this->assertMoney(1000000, $this->at($x['m'], '2026-01', 'leasing_new_disbursements'));
        $this->assertBalanced($x['m']);
    }

    // a two-month loan lent in January is repaid in March; sold in April, there is no bank loan left to settle
    public function test_a_cohort_sold_after_its_bank_loan_ended_settles_nothing(): void
    {
        $x = $this->soldIn('2026-04-01', ['tenor' => 2, 'disbursements' => [0 => 1000000]]);

        $this->assertMoney(0, (float) $x['results'][0]->bank_facility_balance_at_sec);
        $this->assertMoney(0, (float) $x['results'][0]->settlement_expense);
        $this->assertBalanced($x['m']);
    }

    // the same two-month loan sold in March, before its last installment: the bank still lends its February balance
    public function test_a_cohort_sold_before_its_bank_loan_ends_settles_what_is_left(): void
    {
        $x = $this->soldIn('2026-03-01', ['tenor' => 2, 'disbursements' => [0 => 1000000]]);

        $this->assertGreaterThan(0, (float) $x['results'][0]->bank_facility_balance_at_sec);
        $this->assertBalanced($x['m']);
    }

    // a loan paid at the beginning of each month has an installment in the month it is lent; sold that month it still balances
    public function test_a_loan_paid_at_the_beginning_sold_in_the_month_it_is_lent_balances(): void
    {
        $x = $this->soldIn('2026-01-01', ['loan_nature' => 'fixed_at_beginning']);

        $this->assertMoney(800000, (float) $x['results'][0]->bank_facility_balance_at_sec);
        $this->assertBalanced($x['m']);
    }

    // the Leasing page lends the bank's share with the client loan's payment timing; the sale rebuilt the bank loan paid at
    // the end, so after a sale the bank loan of the cohort left went negative in the last month (20,414.80 off)
    public function test_a_loan_paid_at_the_beginning_sold_later_balances_to_the_last_month(): void
    {
        foreach (['2026-02-01', '2026-04-01'] as $sale) {
            $this->assertBalanced($this->soldIn($sale, ['loan_nature' => 'fixed_at_beginning'])['m'], "sold {$sale}");
        }
    }
}
