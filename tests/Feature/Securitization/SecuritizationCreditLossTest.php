<?php

namespace Tests\Feature\Securitization;

use Tests\Concerns\BuildsFinancialResults;
use Tests\Concerns\BuildsSecuritization;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  FinVero NBFS — Securitization and the credit-loss reserve (ECL)
//  Location: tests/Feature/Securitization/SecuritizationCreditLossTest.php
//
//  When a cohort is sold, ITS part of the credit-loss reserve must be released
//  (once, in the sale month) and the reserve of the cohorts that stay must be
//  exactly the ECL rate × what they still owe.
//  Here: ECL 2 % on every cohort, January cohort sold on 1 April 2026.
// ══════════════════════════════════════════════════════════════════
class SecuritizationCreditLossTest extends TestCase
{
    use BuildsFinancialResults;
    use BuildsSecuritization;

    private function sale(): array
    {
        return [
            'disbursement_date' => '2026-01', 'securitization_date' => '2026-04-01', 'annual_discount_rate' => 10,
            'collection_revenue_rate' => 1, 'mtl_early_settlement_rate' => 1, 'securitization_expense' => 5000,
        ];
    }

    public function test_the_reserve_is_released_once_in_the_sale_month_only(): void
    {
        $m = $this->securitized(['securitize' => [$this->sale()]])['m'];

        $this->assertGreaterThan(0, $this->at($m, '2026-04', 'ecl_release_securitization'));
        foreach ($this->series($m, 'ecl_release_securitization') as $month => $release) {
            if ($month !== '2026-04') {
                $this->assertMoney(0, $release, $month);
            }
        }
    }

    public function test_with_no_credit_loss_rate_nothing_is_released(): void
    {
        $m = $this->securitized(['ecl_pct' => 0, 'securitize' => [$this->sale()]])['m'];

        foreach ($this->series($m, 'ecl_release_securitization') as $month => $release) {
            $this->assertMoney(0, $release, $month);
        }
        foreach ($this->series($m, 'bs_ecl_reserve') as $month => $reserve) {
            $this->assertMoney(0, $reserve, $month);
        }
    }

    public function test_before_the_sale_the_reserve_is_the_ecl_rate_times_the_portfolio(): void
    {
        $m = $this->securitized(['securitize' => [$this->sale()]])['m'];

        foreach (['2026-01', '2026-02', '2026-03'] as $month) {
            $this->assertMoney(0.02 * $this->at($m, $month, 'outstanding_portfolio'), $this->at($m, $month, 'bs_ecl_reserve'), $month, 0.05);
        }
    }

    public function test_the_released_amount_is_the_reserve_of_the_sold_cohort(): void
    {
        $r          = $this->securitized(['securitize' => [$this->sale()]]);
        $janAtApril = 0.0;
        foreach ($this->clientLoan(1000000, '2026-01-01') as $row) {
            if (substr($row['date'], 0, 7) === '2026-04') {
                $janAtApril = $row['closing_balance'];
            }
        }

        $this->assertMoney(0.02 * $janAtApril, $this->at($r['m'], '2026-04', 'ecl_release_securitization'), '', 0.05);   // 2 % of what the sold cohort owed in April
    }

    public function test_after_the_sale_the_reserve_is_the_ecl_rate_times_what_the_remaining_cohorts_owe(): void
    {
        $m = $this->securitized(['securitize' => [$this->sale()]])['m'];

        foreach ($this->series($m, 'bs_ecl_reserve') as $month => $reserve) {
            if ($month >= '2026-04') {
                $this->assertMoney(0.02 * $this->at($m, $month, 'outstanding_portfolio'), $reserve, $month, 0.05);
            }
        }
    }

    public function test_two_sales_on_the_same_stream_release_each_cohorts_own_reserve(): void
    {
        $second = ['disbursement_date' => '2026-02', 'securitization_date' => '2026-06-01', 'annual_discount_rate' => 12,
                   'collection_revenue_rate' => 0.5, 'mtl_early_settlement_rate' => 1, 'securitization_expense' => 2000];
        $r = $this->securitized(['securitize' => [$this->sale(), $second]]);
        $m = $r['m'];

        $febAtJune = 0.0;
        foreach ($this->clientLoan(500000, '2026-02-01') as $row) {
            if (substr($row['date'], 0, 7) === '2026-06') {
                $febAtJune = $row['closing_balance'];
            }
        }

        $this->assertMoney(0.02 * $febAtJune, $this->at($m, '2026-06', 'ecl_release_securitization'), '', 0.05);   // only the February cohort's own reserve
        $this->assertMoney(0, $this->at($m, '2026-06', 'bs_ecl_reserve'), '', 0.05);                                // everything is sold
        $this->assertBalanced($m);
    }

    public function test_the_same_two_sales_in_the_opposite_order_give_the_same_reserve(): void
    {
        $first  = $this->sale();
        $second = ['disbursement_date' => '2026-02', 'securitization_date' => '2026-06-01', 'annual_discount_rate' => 12,
                   'collection_revenue_rate' => 0.5, 'mtl_early_settlement_rate' => 1, 'securitization_expense' => 2000];

        $a = $this->securitized(['securitize' => [$first, $second]])['m'];
        $b = $this->securitized(['securitize' => [$second, $first]])['m'];

        foreach ($this->series($a, 'bs_ecl_reserve') as $month => $reserve) {
            $this->assertMoney($reserve, $this->at($b, $month, 'bs_ecl_reserve'), $month, 0.05);
        }
    }
}
