<?php

namespace Tests\Feature\Securitization;

use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\BuildsFinancialResults;
use Tests\Concerns\BuildsSecuritization;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  FinVero NBFS — Selling a cohort whose loan has a capitalised grace period
//  Location: tests/Feature/Securitization/SecuritizationCapitalisedGraceTest.php
//
//  The January cohort (1,000,000, 6 months capitalised grace, 24 months) is sold at different dates:
//  during the grace, right after it, and in the first month after the disbursement. In every case the
//  balance sheet must balance and the February cohort must be untouched.
// ══════════════════════════════════════════════════════════════════
class SecuritizationCapitalisedGraceTest extends TestCase
{
    use BuildsFinancialResults;
    use BuildsSecuritization;

    public static function sales(): array
    {
        $sets = [];
        foreach (['monthly', 'quarterly', 'semi_annual'] as $interval) {
            foreach (['2026-02-01', '2026-04-01', '2026-07-01', '2026-10-01'] as $date) {
                $sets["{$interval} sold " . substr($date, 0, 7)] = [$interval, $date];
            }
        }

        return $sets;
    }

    private function loanOptions(string $interval, string $type = 'grace_cap', int $grace = 6): array
    {
        return ['years' => 3, 'interval' => $interval, 'loan_type' => $type, 'grace' => $grace, 'tenor' => 24, 'ecl_pct' => 0];
    }

    private function sale(string $date): array
    {
        return ['disbursement_date' => '2026-01', 'securitization_date' => $date, 'annual_discount_rate' => 10,
                'collection_revenue_rate' => 1, 'mtl_early_settlement_rate' => 1, 'securitization_expense' => 5000];
    }

    #[DataProvider('sales')]
    public function test_the_balance_sheet_balances_whenever_the_cohort_is_sold(string $interval, string $date): void
    {
        $r = $this->securitized($this->loanOptions($interval) + ['securitize' => [$this->sale($date)]]);

        $this->assertBalanced($r['m'], "{$interval} {$date}");
    }

    #[DataProvider('sales')]
    public function test_the_bank_loan_of_the_cohort_that_stays_is_untouched(string $interval, string $date): void
    {
        $with    = $this->securitized($this->loanOptions($interval) + ['securitize' => [$this->sale($date)]])['m'];
        $febOnly = $this->securitized($this->loanOptions($interval) + ['disbursements' => [1 => 500000]])['m'];

        foreach ($this->series($with, 'bs_portfolio_loans') as $month => $loans) {
            if ($month >= substr($date, 0, 7)) {
                $this->assertMoney($this->at($febOnly, $month, 'bs_portfolio_loans'), $loans, "{$interval} {$date} {$month}", 0.1);
            }
        }
    }

    public function test_the_gain_is_measured_against_what_the_seller_carries_on_its_books(): void
    {
        $r      = $this->securitized($this->loanOptions('monthly') + ['securitize' => [$this->sale('2026-04-01')]]);
        $result = $r['results'][0];
        $data   = json_decode($result->cohort_monthly_data, true);

        // the client balance on the books the day before the sale (end of March): the portfolio that leaves
        $this->assertMoney($data['2026-03']['outstanding'], $result->schedule_amounts - $result->interest_in_schedule, '', 0.05);
        $this->assertGreaterThan(1000000, $data['2026-03']['outstanding']);                // two months of interest are already capitalised
    }

    public function test_a_cohort_sold_in_the_first_month_after_its_disbursement_settles_the_whole_bank_loan(): void
    {
        foreach (['normal' => 0, 'grace_cap' => 6] as $type => $grace) {
            $r = $this->securitized($this->loanOptions('monthly', $type, $grace) + ['securitize' => [$this->sale('2026-02-01')]]);

            $this->assertMoney(-800000, $this->at($r['m'], '2026-02', 'cf_securitization_mtl_principal'), $type, 0.05);   // the 800,000 the bank lent
            $this->assertBalanced($r['m'], $type);
        }
    }
}
