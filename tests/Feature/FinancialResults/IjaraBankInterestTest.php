<?php

namespace Tests\Feature\FinancialResults;

use App\Http\Controllers\IjaraProjectionController;
use App\Services\FinancialResults\FinancialResultsAggregator;
use App\Services\LoanEngine;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\BuildsFinancialResults;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  FinVero NBFS — Ijara Mortgage: the bank loan in the financial statements
//  Location: tests/Feature/FinancialResults/IjaraBankInterestTest.php
//
//  Ijara behaves like Leasing: the bank lends its share of each disbursement at
//  CBE + the Ijara bank margin (actual days / 360). The Income Statement, Cash Flow
//  and Balance Sheet must follow that bank loan schedule.
//
//  Example: 1,000,000 disbursed in Jan 2026, 24 months, CBE 22 %, client spread 2 %,
//  bank margin 2 %, 20 % equity -> bank loan 800,000 at 24 %.
//  These tests press "Calculate" through the REAL Ijara calculation.
// ══════════════════════════════════════════════════════════════════
class IjaraBankInterestTest extends TestCase
{
    use BuildsFinancialResults;

    private function ijara(array $o = []): array
    {
        $years       = $o['years'] ?? 2;
        $totalMonths = $years * 12;
        $months      = $this->months($totalMonths);
        $ga = [
            'cbe_corridor'          => array_fill(0, $totalMonths, 22),
            'cbe_changes'           => array_fill(0, $totalMonths, 0),
            'margin_ijara_mortgage' => array_fill(0, $totalMonths, $o['bank_margin'] ?? 2),
            'credit_interest'       => array_fill(0, $totalMonths, 0),
            'reserve'               => ['legal_reserve_rate' => 0],
        ];
        $products  = ['ijara_mortgage'];
        $companyId = DB::table('companies')->insertGetId(['name' => 'Ijara Test Co ' . uniqid()]);
        $studyId   = DB::table('financial_studies')->insertGetId([
            'company_id'          => $companyId,
            'name'                => 'Ijara Test Study',
            'study_start_date'    => '2026-01-01',
            'duration_years'      => $years,
            'corporate_tax_rate'  => 0,
            'general_assumptions' => json_encode($ga),
            'products'            => json_encode($products),
            'expenses_data'       => json_encode([]),
            'fixed_assets_data'   => json_encode([]),
        ]);

        $portfolio = array_fill(0, $totalMonths, 0);
        $portfolio[0] = 1000000;
        DB::table('ijara_projection_rows')->insert([
            'study_id'                  => $studyId,
            'row_order'                 => 0,
            'property_type'             => 'Residential',
            'loan_nature'               => 'fixed_at_end',
            'loan_type'                 => 'normal',
            'installment_interval'      => $o['interval'] ?? 'monthly',
            'tenor_months'              => $o['tenor'] ?? 24,
            'grace_months'              => 0,
            'spread_rate'               => 2,
            'installment_interval_step' => 'annual',
            'step_pct'                  => 0,
            'portfolio_by_year'         => json_encode($portfolio),
            'admin_fee_monthly'         => json_encode(array_fill(0, $totalMonths, 0)),
            'ecl_rate_monthly'          => json_encode(array_fill(0, $totalMonths, 0)),
            'funding_equity_pct'        => json_encode(array_fill(0, $totalMonths, 20)),
            'funding_loans_pct'         => json_encode(array_fill(0, $totalMonths, 80)),
        ]);
        DB::table('study_opening_balances')->insert([
            'financial_study_id' => $studyId,
            'cash_bank'          => 0,
            'equity_data'        => json_encode(['paid_up_capital' => 0]),
            'fixed_assets'       => json_encode([]),
            'portfolio'          => json_encode([]),
            'liabilities_data'   => json_encode([]),
        ]);

        (new IjaraProjectionController())->calculate(Request::create('/'), $companyId, $studyId);

        $study = DB::table('financial_studies')->find($studyId);

        return ['m' => FinancialResultsAggregator::build($studyId, $months, $study, $ga, $products), 'studyId' => $studyId];
    }

    private function bankSchedule(string $interval = 'monthly', int $tenor = 24, float $margin = 0.02): array
    {
        return LoanEngine::generate([
            'principal' => 800000, 'annual_rate' => 0.22 + $margin, 'term_months' => $tenor, 'disbursement_date' => '2026-01-01',
            'payment_timing' => 'end', 'installment_interval' => $interval, 'schedule_type' => 'normal',
            'corridor_changes' => [['date' => '2026-01-01', 'corridor_rate' => 0.22, 'margin' => $margin]],
        ])['schedule'];
    }

    public function test_bank_interest_equals_the_independent_bank_loan_schedule_every_month(): void
    {
        $m = $this->ijara()['m'];

        foreach ($this->bankSchedule() as $row) {
            $month = substr($row['date'], 0, 7);
            if ($row['row_type'] === 'payment' && $month <= '2027-12') {
                $this->assertMoney($row['interest'], $this->at($m, $month, 'bank_funding_cost'), $month, 0.02);
            }
        }
    }

    public function test_the_principal_repaid_to_the_bank_is_the_principal_of_the_bank_loan_schedule(): void
    {
        $m = $this->ijara()['m'];

        foreach ($this->bankSchedule() as $row) {
            $month = substr($row['date'], 0, 7);
            if ($row['row_type'] === 'payment' && $month <= '2027-12') {
                $this->assertMoney($row['principal'], $this->at($m, $month, 'bank_funding_repayment'), $month, 0.02);
            }
        }
    }

    public function test_the_bank_loan_on_the_balance_sheet_is_the_balance_of_the_bank_loan_schedule(): void
    {
        $m = $this->ijara()['m'];

        foreach ($this->bankSchedule() as $row) {
            $month = substr($row['date'], 0, 7);
            if ($month <= '2027-12') {
                $this->assertMoney($row['closing_balance'], $this->at($m, $month, 'bs_portfolio_loans'), $month, 0.05);
            }
        }
    }

    public function test_the_cash_paid_to_the_bank_each_month_is_the_installment_of_the_bank_loan(): void
    {
        $m = $this->ijara()['m'];

        foreach ($this->bankSchedule() as $row) {
            $month = substr($row['date'], 0, 7);
            if ($row['row_type'] === 'payment' && $month <= '2027-12') {
                $this->assertMoney($row['installment'], -$this->at($m, $month, 'cf_bank_funding_payment'), $month, 0.05);
            }
        }
    }

    public function test_the_bank_margin_in_the_general_assumptions_changes_the_bank_interest(): void
    {
        $m = $this->ijara(['bank_margin' => 3.5])['m'];

        $this->assertMoney(800000 * 0.255 * 31 / 360, $this->at($m, '2026-02', 'bank_funding_cost'), '', 0.05);   // CBE 22 % + 3.5 %, 31 days
    }

    public function test_the_bank_loan_ends_at_zero_and_the_balance_sheet_balances(): void
    {
        // paying at the end, the last installment of a 24-month loan falls in January 2028 - one month after a 2-year study,
        // so the study is 3 years long here to see the loan close
        $m = $this->ijara(['years' => 3])['m'];

        $this->assertMoney(0, $this->at($m, '2028-01', 'bs_portfolio_loans'), '', 0.05);
        $this->assertBalanced($m);
    }

    public function test_a_quarterly_loan_charges_monthly_pays_quarterly_and_still_balances(): void
    {
        $m = $this->ijara(['interval' => 'quarterly'])['m'];

        foreach ($this->bankSchedule('quarterly') as $row) {
            $month = substr($row['date'], 0, 7);
            if ($row['row_type'] === 'disbursement' || $month > '2027-12') {
                continue;
            }
            $this->assertMoney($row['monthly_interest'], $this->at($m, $month, 'bank_funding_cost'), "P&L {$month}", 0.02);
            $this->assertMoney($row['closing_balance'], $this->at($m, $month, 'bs_portfolio_loans'), "loan {$month}", 0.05);
        }
        $this->assertBalanced($m);
    }

    public function test_a_study_calculated_before_this_change_keeps_the_old_rule_until_it_is_calculated_again(): void
    {
        $r = $this->ijara();
        DB::table('ijara_projection_results')->where('study_id', $r['studyId'])->update(['bank_principal_repaid' => null]);   // as saved before the change
        $study = DB::table('financial_studies')->find($r['studyId']);
        $ga    = json_decode($study->general_assumptions, true);

        $old = FinancialResultsAggregator::build($r['studyId'], $this->months(24), $study, $ga, ['ijara_mortgage']);

        foreach (['2026-03', '2026-09'] as $month) {
            $this->assertMoney(round($this->at($old, $month, 'principal_collected') * 0.8, 2), $this->at($old, $month, 'bank_funding_repayment'), $month, 0.02);
        }
        $this->assertBalanced($old);
    }
}
