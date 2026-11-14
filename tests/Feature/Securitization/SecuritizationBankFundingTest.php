<?php

namespace Tests\Feature\Securitization;

use Tests\Concerns\BuildsFinancialResults;
use Tests\Concerns\BuildsSecuritization;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  FinVero NBFS — Securitization and the bank funding of the cohorts that stay
//  Location: tests/Feature/Securitization/SecuritizationBankFundingTest.php
//
//  Selling the January cohort must not change anything about the February cohort,
//  including the bank loan behind it and the interest paid on that loan.
//  The bank interest of Leasing now comes from the same bank loan schedule that the
//  Loan Report and the sale use (CBE + the bank lending margin), so the interest matches.
// ══════════════════════════════════════════════════════════════════
class SecuritizationBankFundingTest extends TestCase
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

    /** What the bank loan schedules owe in a given month (sum over the cohorts' independent bank loans). */
    private function bankOwed(array $loans, string $month): float
    {
        $owed = 0.0;
        foreach ($loans as $schedule) {
            $closing = null;
            foreach ($schedule as $row) {
                if (substr($row['date'], 0, 7) === $month) {
                    $closing = $row['closing_balance'];
                }
            }
            $owed += $closing ?? 0.0;
        }

        return $owed;
    }

    public function test_before_the_sale_the_bank_loan_is_what_the_bank_loan_schedules_owe(): void
    {
        $m     = $this->securitized(['ecl_pct' => 0, 'securitize' => [$this->sale()]])['m'];
        $loans = [$this->bankLoan(1000000, '2026-01-01'), $this->bankLoan(500000, '2026-02-01')];

        foreach (['2026-01', '2026-02', '2026-03'] as $month) {
            $this->assertMoney($this->bankOwed($loans, $month), $this->at($m, $month, 'bs_portfolio_loans'), $month, 0.05);
        }
    }

    public function test_the_bank_loan_of_the_cohort_that_stays_is_not_changed_by_the_sale(): void
    {
        $with    = $this->securitized(['ecl_pct' => 0, 'securitize' => [$this->sale()]])['m'];
        $febOnly = $this->securitized(['ecl_pct' => 0, 'disbursements' => [1 => 500000]])['m'];

        foreach ($this->series($with, 'bs_portfolio_loans') as $month => $loans) {
            if ($month >= '2026-04') {
                $this->assertMoney($this->at($febOnly, $month, 'bs_portfolio_loans'), $loans, $month, 0.05);
            }
        }
    }

    public function test_after_the_sale_the_bank_loan_is_exactly_what_the_remaining_bank_loan_owes(): void
    {
        $with = $this->securitized(['ecl_pct' => 0, 'securitize' => [$this->sale()]])['m'];
        $feb  = [$this->bankLoan(500000, '2026-02-01')];

        foreach (['2026-04', '2026-05', '2026-08', '2027-01', '2027-12'] as $month) {
            $this->assertMoney($this->bankOwed($feb, $month), $this->at($with, $month, 'bs_portfolio_loans'), $month, 0.05);
        }
    }

    public function test_the_cash_paid_to_the_bank_after_the_sale_is_that_of_the_remaining_cohort_only(): void
    {
        $with    = $this->securitized(['ecl_pct' => 0, 'securitize' => [$this->sale()]])['m'];
        $febOnly = $this->securitized(['ecl_pct' => 0, 'disbursements' => [1 => 500000]])['m'];

        foreach ($this->series($with, 'bank_funding_repayment') as $month => $principal) {
            if ($month >= '2026-05') {
                $this->assertMoney($this->at($febOnly, $month, 'bank_funding_repayment'), $principal, $month, 0.05);
            }
        }
    }

    public function test_the_bank_interest_of_the_cohort_that_stays_is_not_changed_by_the_sale(): void
    {
        $with    = $this->securitized(['ecl_pct' => 0, 'securitize' => [$this->sale()]])['m'];
        $febOnly = $this->securitized(['ecl_pct' => 0, 'disbursements' => [1 => 500000]])['m'];

        foreach ($this->series($with, 'bank_funding_cost') as $month => $cost) {
            if ($month >= '2026-04') {
                $this->assertMoney($this->at($febOnly, $month, 'bank_funding_cost'), $cost, $month, 0.02);
            }
        }
    }

    public function test_when_the_client_spread_equals_the_bank_margin_the_bank_loan_of_the_cohort_that_stays_is_not_changed(): void
    {
        $same    = ['ecl_pct' => 0, 'cbe' => 22, 'spread' => 2, 'bank_margin' => 2];
        $with    = $this->securitized($same + ['securitize' => [$this->sale()]])['m'];
        $febOnly = $this->securitized($same + ['disbursements' => [1 => 500000]])['m'];

        foreach ($this->series($with, 'bs_portfolio_loans') as $month => $loans) {
            if ($month >= '2026-04') {
                $this->assertMoney($this->at($febOnly, $month, 'bs_portfolio_loans'), $loans, $month, 0.1);
            }
        }
    }
}
