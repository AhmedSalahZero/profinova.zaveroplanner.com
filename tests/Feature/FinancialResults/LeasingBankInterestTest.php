<?php

namespace Tests\Feature\FinancialResults;

use App\Services\FinancialResults\FinancialResultsAggregator;
use App\Services\LoanEngine;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\BuildsFinancialResults;
use Tests\Concerns\BuildsSecuritization;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  FinVero NBFS — Leasing: the bank interest in the Income Statement
//  Location: tests/Feature/FinancialResults/LeasingBankInterestTest.php
//
//  The "Bank MTL Funding Cost" of Leasing must be the interest of the BANK LOAN
//  SCHEDULE shown on the Leasing page: the bank's share of the disbursement at
//  CBE + the bank lending margin ("Leasing MTLs Banks Lending Margin %").
//
//  Example from the Leasing page: 1,000,000 disbursed in Jan 2026, 60 months,
//  CBE 22 %, client spread 2 %, bank margin 2 %, 20 % equity → bank loan 800,000 at 24 %.
//  These tests press "Calculate" through the REAL Leasing calculation.
// ══════════════════════════════════════════════════════════════════
class LeasingBankInterestTest extends TestCase
{
    use BuildsFinancialResults;
    use BuildsSecuritization;

    private function screenExample(array $override = []): array
    {
        return $this->securitized(array_merge([
            'years' => 2, 'tenor' => 60, 'cbe' => 22, 'spread' => 2, 'bank_margin' => 2,
            'disbursements' => [0 => 1000000], 'ecl_pct' => 0,
        ], $override));
    }

    /** The bank loan schedule, calculated independently. */
    private function bankSchedule(float $margin = 0.02, string $interval = 'monthly', int $tenor = 60): array
    {
        return LoanEngine::generate([
            'principal' => 800000, 'annual_rate' => 0.22 + $margin, 'term_months' => $tenor, 'disbursement_date' => '2026-01-01',
            'payment_timing' => 'end', 'installment_interval' => $interval, 'schedule_type' => 'normal',
            'corridor_changes' => [['date' => '2026-01-01', 'corridor_rate' => 0.22, 'margin' => $margin]],
        ])['schedule'];
    }

    public function test_client_interest_matches_the_leasing_page(): void
    {
        $m = $this->screenExample()['m'];

        foreach (['2026-02' => 20667, '2026-03' => 18512, '2026-04' => 20280, '2026-05' => 19452, '2026-06' => 19904, '2026-07' => 19081, '2026-08' => 19513] as $month => $interest) {
            $this->assertMoney($interest, $this->at($m, $month, 'interest_income'), $month, 0.6);
        }
    }

    public function test_bank_interest_in_the_income_statement_matches_the_bank_loan_on_the_leasing_page(): void
    {
        $m = $this->screenExample()['m'];

        // the "Interest" column of the BANK LOAN panel on the Leasing page
        foreach (['2026-02' => 16533, '2026-03' => 14810, '2026-04' => 16224, '2026-05' => 15562, '2026-06' => 15923, '2026-07' => 15265, '2026-08' => 15610] as $month => $interest) {
            $this->assertMoney($interest, $this->at($m, $month, 'bank_funding_cost'), $month, 0.6);
            $this->assertMoney($interest, $this->at($m, $month, 'leasing_bank_funding_cost'), $month, 0.6);
        }
    }

    public function test_bank_interest_equals_the_independent_bank_loan_schedule_every_month(): void
    {
        $m = $this->screenExample()['m'];

        foreach ($this->bankSchedule() as $row) {
            $month = substr($row['date'], 0, 7);
            if ($row['row_type'] === 'payment' && in_array($month, $this->months(24), true)) {
                $this->assertMoney($row['interest'], $this->at($m, $month, 'bank_funding_cost'), $month, 0.02);
            }
        }
    }

    public function test_there_is_no_bank_interest_in_the_disbursement_month(): void
    {
        $this->assertMoney(0, $this->at($this->screenExample()['m'], '2026-01', 'bank_funding_cost'));
    }

    public function test_the_bank_lending_margin_in_the_general_assumptions_changes_the_bank_interest(): void
    {
        $base   = $this->at($this->screenExample()['m'], '2026-02', 'bank_funding_cost');
        $higher = $this->screenExample(['bank_margin' => 3.5])['m'];

        $this->assertMoney(800000 * 0.255 * 31 / 360, $this->at($higher, '2026-02', 'bank_funding_cost'), '', 0.05);   // CBE 22 % + 3.5 %, 31 days
        $this->assertGreaterThan($base, $this->at($higher, '2026-02', 'bank_funding_cost'));
    }

    public function test_the_client_spread_does_not_change_the_bank_interest(): void
    {
        $a = $this->screenExample(['spread' => 2])['m'];
        $b = $this->screenExample(['spread' => 5])['m'];

        $this->assertMoney($this->at($a, '2026-02', 'bank_funding_cost'), $this->at($b, '2026-02', 'bank_funding_cost'), '', 0.01);
        $this->assertGreaterThan($this->at($a, '2026-02', 'interest_income'), $this->at($b, '2026-02', 'interest_income'));
    }

    public function test_over_the_whole_loan_the_bank_interest_is_the_bank_schedule_total(): void
    {
        $r     = $this->screenExample(['years' => 5]);
        $total = array_sum($this->series($r['m'], 'bank_funding_cost'));
        $loan  = 0.0;
        foreach ($this->bankSchedule() as $row) {
            if ($row['row_type'] === 'payment' && substr($row['date'], 0, 7) <= '2030-12') {       // the last installment (Jan 2031) falls after the study
                $loan += $row['interest'];
            }
        }

        $this->assertMoney($loan, $total, '', 0.1);
        $this->assertGreaterThan(588000, $total);                                                // 589,822 on the Leasing page, less the last month
    }

    public function test_a_quarterly_loan_pays_the_bank_interest_of_three_months_at_the_end_of_each_quarter(): void
    {
        $m = $this->securitized(['years' => 2, 'tenor' => 24, 'interval' => 'quarterly', 'cbe' => 22, 'spread' => 2, 'bank_margin' => 1.5, 'disbursements' => [0 => 1000000], 'ecl_pct' => 0])['m'];
        $schedule = $this->bankSchedule(0.015, 'quarterly', 24);

        foreach ($schedule as $row) {
            $month = substr($row['date'], 0, 7);
            if ($row['row_type'] === 'disbursement' || ! in_array($month, $this->months(24), true)) {
                continue;
            }
            $this->assertMoney($row['monthly_interest'], $this->at($m, $month, 'bank_funding_cost'), "P&L {$month}", 0.02);                  // charged month by month
            $this->assertMoney($row['row_type'] === 'payment' ? $row['interest_payment'] : 0, $this->at($m, $month, 'bank_funding_cash'), "cash {$month}", 0.02);   // paid every third month
        }
    }

    public function test_the_unpaid_bank_interest_of_a_quarterly_loan_builds_up_and_clears_on_the_balance_sheet(): void
    {
        $m = $this->securitized(['years' => 2, 'tenor' => 24, 'interval' => 'quarterly', 'cbe' => 22, 'spread' => 2, 'bank_margin' => 1.5, 'disbursements' => [0 => 1000000], 'ecl_pct' => 0])['m'];

        $this->assertMoney(16188.89, $this->at($m, '2026-02', 'bs_accrued_expense'), '', 0.02);              // February slice
        $this->assertMoney(16188.89 + 14622.22, $this->at($m, '2026-03', 'bs_accrued_expense'), '', 0.02);   // + March slice
        $this->assertMoney(0, $this->at($m, '2026-04', 'bs_accrued_expense'));                                // paid in April
    }

    public function test_the_balance_sheet_balances_with_the_new_bank_interest(): void
    {
        foreach (['monthly', 'quarterly', 'semi_annual'] as $interval) {
            $this->assertBalanced($this->screenExample(['interval' => $interval])['m'], $interval);
        }
    }

    public function test_two_cohorts_each_pay_the_interest_of_their_own_bank_loan(): void
    {
        $m = $this->securitized(['years' => 2, 'tenor' => 24, 'cbe' => 22, 'spread' => 2, 'bank_margin' => 2,
            'disbursements' => [0 => 1000000, 1 => 500000], 'ecl_pct' => 0])['m'];

        $jan = $this->bankSchedule(0.02, 'monthly', 24);
        $feb = LoanEngine::generate([
            'principal' => 400000, 'annual_rate' => 0.24, 'term_months' => 24, 'disbursement_date' => '2026-02-01',
            'payment_timing' => 'end', 'installment_interval' => 'monthly', 'schedule_type' => 'normal',
            'corridor_changes' => [['date' => '2026-02-01', 'corridor_rate' => 0.22, 'margin' => 0.02]],
        ])['schedule'];

        foreach (['2026-03', '2026-04', '2026-10'] as $month) {
            $expected = 0.0;
            foreach ([$jan, $feb] as $loan) {
                foreach ($loan as $row) {
                    if ($row['row_type'] === 'payment' && substr($row['date'], 0, 7) === $month) {
                        $expected += $row['interest'];
                    }
                }
            }
            $this->assertMoney($expected, $this->at($m, $month, 'bank_funding_cost'), $month, 0.03);
        }
    }

    // ── The principal repaid to the bank follows the bank loan, not the client loan ──────────

    /** Client spread 3 % but bank margin only 1.5 %: the two loans amortise differently. */
    private function unequalRates(array $override = []): array
    {
        return $this->screenExample(array_merge(['spread' => 3, 'bank_margin' => 1.5, 'years' => 5], $override));
    }

    public function test_the_principal_repaid_to_the_bank_is_the_principal_of_the_bank_loan_schedule(): void
    {
        $m = $this->unequalRates()['m'];

        foreach ($this->bankSchedule(0.015) as $row) {
            $month = substr($row['date'], 0, 7);
            if ($row['row_type'] === 'payment' && $month <= '2030-12') {
                $this->assertMoney($row['principal'], $this->at($m, $month, 'bank_funding_repayment'), $month, 0.02);
            }
        }
    }

    public function test_the_bank_loan_on_the_balance_sheet_is_the_balance_of_the_bank_loan_schedule(): void
    {
        $m = $this->unequalRates()['m'];

        foreach ($this->bankSchedule(0.015) as $row) {
            $month = substr($row['date'], 0, 7);
            if ($month <= '2030-12') {
                $this->assertMoney($row['closing_balance'], $this->at($m, $month, 'bs_portfolio_loans'), $month, 0.05);
            }
        }
    }

    public function test_the_cash_paid_to_the_bank_each_month_is_the_installment_of_the_bank_loan(): void
    {
        $m = $this->unequalRates()['m'];

        foreach ($this->bankSchedule(0.015) as $row) {
            $month = substr($row['date'], 0, 7);
            if ($row['row_type'] === 'payment' && $month <= '2030-12') {
                $this->assertMoney($row['installment'], -$this->at($m, $month, 'cf_bank_funding_payment'), $month, 0.05);
            }
        }
    }

    public function test_the_bank_loan_ends_at_zero_when_it_is_fully_repaid(): void
    {
        $m = $this->unequalRates(['tenor' => 24])['m'];

        $this->assertMoney(0, $this->at($m, '2028-01', 'bs_portfolio_loans'), '', 0.05);
        $this->assertBalanced($m);
    }

    public function test_a_quarterly_bank_loan_also_follows_its_own_schedule(): void
    {
        $r = $this->unequalRates(['interval' => 'quarterly', 'years' => 2, 'tenor' => 24]);
        $m = $r['m'];

        foreach ($this->bankSchedule(0.015, 'quarterly', 24) as $row) {
            $month = substr($row['date'], 0, 7);
            if ($month <= '2027-12') {
                $this->assertMoney($row['closing_balance'], $this->at($m, $month, 'bs_portfolio_loans'), $month, 0.05);
            }
            if ($row['row_type'] === 'payment' && $month <= '2027-12') {
                $this->assertMoney($row['principal'], $this->at($m, $month, 'bank_funding_repayment'), $month, 0.02);
            }
        }
        $this->assertBalanced($m);
    }

    public function test_a_study_calculated_before_this_change_keeps_the_old_rule_until_it_is_calculated_again(): void
    {
        $r = $this->unequalRates(['years' => 2, 'tenor' => 24]);
        DB::table('leasing_projection_results')->where('study_id', $r['studyId'])->update(['bank_principal_repaid' => null]);   // as saved before the change

        $old = FinancialResultsAggregator::build($r['studyId'], $r['months'], DB::table('financial_studies')->find($r['studyId']), $r['ga'], $r['products']);

        foreach (['2026-03', '2026-09'] as $month) {
            $client = $this->at($old, $month, 'principal_collected');
            $this->assertMoney(round($client * 0.8, 2), $this->at($old, $month, 'bank_funding_repayment'), $month, 0.02);     // client principal × 80 %
        }
        $this->assertBalanced($old);
    }
}
