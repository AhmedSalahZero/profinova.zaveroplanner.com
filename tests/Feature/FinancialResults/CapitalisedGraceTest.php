<?php

namespace Tests\Feature\FinancialResults;

use App\Services\LoanEngine;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\ActsOnStudies;
use Tests\Concerns\BuildsCompany;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  FinVero NBFS — Leasing loans with a CAPITALISED grace period
//  Location: tests/Feature/FinancialResults/CapitalisedGraceTest.php
//
//  During a capitalised grace (grace_cap, step_up_grace, step_down_grace) nobody pays: the unpaid
//  interest is added to the loan.
//    CLIENT loan : the interest is EARNED (income) but nothing is RECEIVED (no cash); the portfolio grows.
//    BANK loan   : the interest is EXPENSED but nothing is PAID; the bank loan grows by the same amount.
//    After the grace the installments repay the larger balances, so the bank loan ends at exactly zero and
//    the principal repaid to the bank is the amount lent PLUS the interest capitalised.
//  Example: 1,000,000 Leasing, CBE 22 % + spread 2 %, 24 months, 6 months grace, 80 % bank funded at 24 %.
//  Every figure goes through the real Leasing page and Financial Results.
// ══════════════════════════════════════════════════════════════════
class CapitalisedGraceTest extends TestCase
{
    use ActsOnStudies;
    use BuildsCompany;

    public static function capitalisingLoans(): array
    {
        $sets = [];
        foreach (['grace_cap', 'step_up_grace', 'step_down_grace'] as $type) {
            foreach (['monthly', 'quarterly', 'semi_annual'] as $interval) {
                $sets["{$type}/{$interval}"] = [$type, $interval];
            }
        }

        return $sets;
    }

    /** Calculates the Leasing page and returns the monthly Financial Results. */
    private function results(string $type, string $interval): array
    {
        $company = $this->makeCompany();
        $user    = $this->makeUser('manager', $company);
        $study   = $this->makeStudy($company, ['products' => ['leasing'], 'duration_years' => 3, 'study_end_date' => '2028-12-31']);
        $url     = $this->studyUrl($company, $study->id, 'sales/leasing');
        $step    = in_array($type, ['step_up_grace', 'step_down_grace'], true) ? ['step_pct' => 5, 'installment_interval_step' => 'annual'] : [];

        $this->actingAs($user)->post($url, ['rows' => [$this->leasingRow(array_merge([
            'loan_type' => $type, 'grace_months' => $type === 'normal' ? 0 : 6, 'installment_interval' => $interval, 'tenor_months' => 24,
        ], $step))]]);
        $this->actingAs($user)->post($url . '/calculate');

        return $this->props($this->actingAs($user)->get($this->studyUrl($company, $study->id, 'results')))['monthly'];
    }

    /** The client loan (principal 1,000,000) or the bank loan (800,000), calculated independently. */
    private function loan(string $type, string $interval, float $principal): array
    {
        return LoanEngine::generate([
            'principal' => $principal, 'annual_rate' => 0.24, 'term_months' => 24, 'disbursement_date' => '2026-01-01', 'payment_timing' => 'end',
            'installment_interval' => $interval, 'schedule_type' => $type, 'grace_months' => $type === 'normal' ? 0 : 6,
            'step_pct' => in_array($type, ['step_up_grace', 'step_down_grace'], true) ? 0.05 : 0, 'step_interval' => 'annual',
            'corridor_changes' => [['date' => '2026-01-01', 'corridor_rate' => 0.22, 'margin' => 0.02]],
        ])['schedule'];
    }

    private function monthOf(array $row): string
    {
        return substr($row['date'], 0, 7);
    }

    #[DataProvider('capitalisingLoans')]
    public function test_the_balance_sheet_balances_every_month(string $type, string $interval): void
    {
        foreach ($this->results($type, $interval) as $month => $figures) {
            $this->assertEqualsWithDelta(0.0, $figures['bs_check'], 0.05, "{$type}/{$interval} {$month}");
        }
    }

    public function test_the_client_interest_is_earned_but_not_received_during_the_grace(): void
    {
        $m      = $this->results('grace_cap', 'monthly');
        $client = $this->loan('grace_cap', 'monthly', 1000000);

        foreach ($client as $row) {
            if ($row['row_type'] !== 'payment' || $this->monthOf($row) > '2028-12') {
                continue;
            }
            $month = $this->monthOf($row);
            $this->assertEqualsWithDelta($row['monthly_interest'], $m[$month]['leasing_accrued_revenue'], 0.02, "income {$month}");   // always earned
            $this->assertEqualsWithDelta($row['installment'] > 0 ? $row['monthly_interest'] : 0.0, $m[$month]['interest_income'], 0.02, "cash {$month}");   // received only once installments start
        }
        $this->assertEquals(0, $m['2026-07']['interest_income']);                       // last grace month: nothing received
        $this->assertGreaterThan(0, $m['2026-08']['interest_income']);                  // first installment month: interest is paid
    }

    public function test_the_portfolio_grows_by_the_capitalised_interest_and_is_repaid_in_full(): void
    {
        $m      = $this->results('grace_cap', 'monthly');
        $client = $this->loan('grace_cap', 'monthly', 1000000);

        foreach ($client as $row) {
            $month = $this->monthOf($row);
            if ($month <= '2028-12') {
                $this->assertEqualsWithDelta($row['closing_balance'], $m[$month]['leasing_outstanding_portfolio'], 0.05, $month);
            }
        }
        $this->assertGreaterThan(1100000, $m['2026-07']['leasing_outstanding_portfolio']);     // 1,000,000 + 6 months of interest
        $this->assertEquals(0, $m['2028-12']['leasing_outstanding_portfolio']);
    }

    public function test_the_bank_is_not_paid_in_cash_during_the_grace_but_the_interest_is_an_expense(): void
    {
        $m    = $this->results('grace_cap', 'monthly');
        $bank = $this->loan('grace_cap', 'monthly', 800000);

        foreach ($bank as $row) {
            if ($row['row_type'] !== 'payment' || $this->monthOf($row) > '2028-12') {
                continue;
            }
            $month = $this->monthOf($row);
            $this->assertEqualsWithDelta($row['monthly_interest'], $m[$month]['leasing_bank_funding_cost'], 0.02, "expense {$month}");
            $this->assertEqualsWithDelta($row['installment'] > 0 ? $row['interest'] : 0.0, $m[$month]['bank_funding_cash'], 0.02, "cash {$month}");
        }
        $this->assertEquals(0, $m['2026-07']['bank_funding_cash']);
    }

    #[DataProvider('capitalisingLoans')]
    public function test_the_bank_loan_on_the_balance_sheet_is_the_balance_of_the_bank_loan_schedule(string $type, string $interval): void
    {
        $m = $this->results($type, $interval);

        foreach ($this->loan($type, $interval, 800000) as $row) {
            $month = $this->monthOf($row);
            if ($month <= '2028-12') {
                $this->assertEqualsWithDelta($row['closing_balance'], $m[$month]['bs_portfolio_loans'], 0.1, "{$type}/{$interval} {$month}");
            }
        }
    }

    #[DataProvider('capitalisingLoans')]
    public function test_the_bank_is_repaid_what_it_lent_plus_the_interest_that_was_capitalised(string $type, string $interval): void
    {
        $m           = $this->results($type, $interval);
        $capitalised = array_sum(array_column($m, 'bank_funding_capitalised'));
        $repaid      = array_sum(array_column($m, 'bank_funding_repayment'));

        $this->assertGreaterThan(50000, $capitalised);                                  // six months of interest on 800,000
        $this->assertEqualsWithDelta(800000 + $capitalised, $repaid, 0.2);
        $this->assertEqualsWithDelta(0.0, $m['2028-12']['bs_portfolio_loans'], 0.01);   // the bank loan ends at zero
    }

    public function test_the_unpaid_bank_interest_does_not_pile_up_on_a_quarterly_loan(): void
    {
        $m = $this->results('grace_cap', 'quarterly');

        // at the end of the grace the unpaid interest has moved into the bank loan: at most one quarter is accrued
        $this->assertLessThan(60000, $m['2026-08']['bs_accrued_expense']);
        $this->assertEquals(0, $m['2028-12']['bs_accrued_expense']);
        $this->assertEquals(0, $m['2028-12']['bs_accrued_revenue']);
    }

    public function test_a_grace_where_the_interest_is_paid_is_unchanged(): void
    {
        $m = $this->results('grace_no_cap', 'monthly');

        $this->assertGreaterThan(0, $m['2026-03']['interest_income']);                  // interest is received during the grace
        $this->assertGreaterThan(0, $m['2026-03']['bank_funding_cash']);                // and paid to the bank
        $this->assertEquals(0, array_sum(array_column($m, 'bank_funding_capitalised')));
        foreach ($m as $month => $figures) {
            $this->assertEqualsWithDelta(0.0, $figures['bs_check'], 0.05, $month);
        }
    }
}
