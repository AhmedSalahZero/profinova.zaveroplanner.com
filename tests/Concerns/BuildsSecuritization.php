<?php

namespace Tests\Concerns;

use App\Http\Controllers\LeasingProjectionController;
use App\Services\FinancialResults\FinancialResultsAggregator;
use App\Services\LoanEngine;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

// ══════════════════════════════════════════════════════════════════
//  FinVero NBFS — shared helpers for the Securitization tests
//  Location: tests/Concerns/BuildsSecuritization.php
//
//  securitized([...]) builds a study with ONE Leasing row that disburses in
//  several months (each month = one "cohort"), optionally adds one or
//  more securitization entries, presses "Calculate" on the Leasing page by calling the REAL
//  Leasing calculation (which also runs the REAL SecuritizationCalculator), runs the REAL
//  Financial Results engine, and returns everything.
//
//  Options (all optional):
//    years           study length in years                              (default 2)
//    disbursements   [month number from 0 => amount]                    (default [0 => 1,000,000, 1 => 500,000])
//    tenor           loan term in months                                (default 24)
//    interval        monthly | quarterly | semi_annual                  (default monthly)
//    spread          client margin over the CBE rate, %                 (default 3)
//    equity_pct      shareholders' share of each disbursement, %        (default 20 → 80 % bank loans)
//    ecl_pct         ECL rate on the outstanding portfolio, %           (default 2)
//    securitize      list of entries: [disbursement_date, securitization_date, annual_discount_rate,
//                    collection_revenue_rate, mtl_early_settlement_rate, securitization_expense]
//                    — an empty list means "no securitization at all"   (default none)
//    with_product    switch the Securitization product on even with no entries (default false)
//    loan_nature     fixed_at_end | fixed_at_beginning                  (default fixed_at_end)
//  Fixed: CBE corridor 20 %, bank margin 2 %, no tax, no expenses, no admin fee, no interest on cash.
// ══════════════════════════════════════════════════════════════════
trait BuildsSecuritization
{
    /** @return array{m: array, results: list<object>, studyId: int, months: list<string>} */
    protected function securitized(array $o = []): array
    {
        $years       = $o['years'] ?? 2;
        $totalMonths = $years * 12;
        $months      = $this->months($totalMonths);
        $startDate   = Carbon::parse('2026-01-01');
        $secEntries  = $o['securitize'] ?? [];

        $ga = [
            'cbe_corridor'      => array_fill(0, $totalMonths, $o['cbe'] ?? 20),
            'cbe_changes'       => array_fill(0, $totalMonths, 0),
            'margin_leasing'    => array_fill(0, $totalMonths, $o['bank_margin'] ?? 2),
            'credit_interest'   => array_fill(0, $totalMonths, 0),
            'reserve' => ['legal_reserve_rate' => 0],
        ];

        $products  = ($secEntries || ($o['with_product'] ?? false)) ? ['leasing', 'securitization'] : ['leasing'];
        $companyId = DB::table('companies')->insertGetId(['name' => 'Sec Test Co ' . uniqid()]);
        $studyId   = DB::table('financial_studies')->insertGetId([
            'company_id'          => $companyId,
            'name'                => 'Sec Test Study',
            'study_start_date'    => '2026-01-01',
            'duration_years'      => $years,
            'corporate_tax_rate'  => 0,
            'general_assumptions' => json_encode($ga),
            'products'            => json_encode($products),
            'expenses_data'       => json_encode([]),
            'fixed_assets_data'   => json_encode([]),
        ]);

        $disbursements = $o['disbursements'] ?? [0 => 1000000, 1 => 500000];
        $portfolio     = array_fill(0, $totalMonths, 0);
        foreach ($disbursements as $idx => $amount) {
            $portfolio[$idx] = $amount;
        }
        $equityPct = $o['equity_pct'] ?? 20;

        $row = [
            'study_id'                  => $studyId,
            'row_order'                 => 0,
            'loan_nature'               => $o['loan_nature'] ?? 'fixed_at_end',
            'loan_type'                 => $o['loan_type'] ?? 'normal',
            'installment_interval'      => $o['interval'] ?? 'monthly',
            'tenor_months'              => $o['tenor'] ?? 24,
            'grace_months'              => $o['grace'] ?? 0,
            'spread_rate'               => $o['spread'] ?? 3,
            'installment_interval_step' => 'annual',
            'step_pct'                  => 0,
            'portfolio_by_year'         => json_encode($portfolio),
            'admin_fee_monthly'         => json_encode(array_fill(0, $totalMonths, 0)),
            'ecl_rate_monthly'          => json_encode(array_fill(0, $totalMonths, $o['ecl_pct'] ?? 2)),
            'funding_equity_pct'        => json_encode(array_fill(0, $totalMonths, $equityPct)),
            'funding_loans_pct'         => json_encode(array_fill(0, $totalMonths, 100 - $equityPct)),
        ];
        DB::table('leasing_projection_rows')->insert($row);

        DB::table('study_opening_balances')->insert([
            'financial_study_id' => $studyId,
            'cash_bank'          => 0,
            'equity_data'        => json_encode(['paid_up_capital' => 0]),
            'fixed_assets'       => json_encode([]),
            'portfolio'          => json_encode([]),
            'liabilities_data'   => json_encode([]),
        ]);

        foreach ($secEntries as $i => $entry) {
            DB::table('securitization_configs')->insert([
                'study_id'                  => $studyId,
                'revenue_stream'            => 'leasing',
                'disbursement_date'         => $entry['disbursement_date'],
                'securitization_date'       => $entry['securitization_date'],
                'annual_discount_rate'      => $entry['annual_discount_rate'] ?? 10,
                'collection_revenue_rate'   => $entry['collection_revenue_rate'] ?? 0,
                'mtl_early_settlement_rate' => $entry['mtl_early_settlement_rate'] ?? 0,
                'securitization_expense'    => $entry['securitization_expense'] ?? 0,
                'row_order'                 => $i,
            ]);
        }

        // Press "Calculate" on the Leasing page: the REAL Leasing calculation stores the Leasing results
        // and, when the study has securitization entries, recalculates them (SecuritizationCalculator).
        (new LeasingProjectionController())->calculate(Request::create('/'), $companyId, $studyId);

        $study = DB::table('financial_studies')->find($studyId);
        $m     = FinancialResultsAggregator::build($studyId, $months, $study, $ga, $products);

        return [
            'm'       => $m,
            'results' => DB::table('securitization_results')->where('study_id', $studyId)->get()->all(),
            'studyId' => $studyId,
            'months'  => $months,
            'ga'      => $ga,
            'products' => $products,
        ];
    }

    /**
     * The client loan of one cohort, calculated independently with the LoanEngine
     * (monthly rate = CBE 20 % + margin 3 %), disbursed on the 1st of the month given.
     */
    protected function clientLoan(float $principal, string $disbursement, string $interval = 'monthly'): array
    {
        return LoanEngine::generate([
            'principal' => $principal, 'annual_rate' => 0.23, 'term_months' => 24, 'disbursement_date' => $disbursement,
            'payment_timing' => 'end', 'installment_interval' => $interval, 'schedule_type' => 'normal',
            'corridor_changes' => [['date' => $disbursement, 'corridor_rate' => 0.20, 'margin' => 0.03]],
        ])['schedule'];
    }

    /** The bank loan behind the same cohort (80 % of the principal at CBE 20 % + bank margin 2 %). */
    protected function bankLoan(float $principal, string $disbursement, string $interval = 'monthly'): array
    {
        return LoanEngine::generate([
            'principal' => $principal * 0.8, 'annual_rate' => 0.22, 'term_months' => 24, 'disbursement_date' => $disbursement,
            'payment_timing' => 'end', 'installment_interval' => $interval, 'schedule_type' => 'normal',
            'corridor_changes' => [['date' => $disbursement, 'corridor_rate' => 0.20, 'margin' => 0.02]],
        ])['schedule'];
    }

    /**
     * What the sale of a cohort should give, from the client schedule alone:
     * installments from the securitization date, their NPV (monthly compounding, one month per installment
     * on a monthly loan), the interest inside them, and the collection fee from the sale month (round 2, as Vero: the
     * sale month's installment is sold and collected for the buyer; the fee used to start the month after).
     *
     * @return array{amounts: float, interest: float, npv: float, principal: float, collection: array<string,float>}
     */
    protected function expectedSale(array $schedule, string $secDate, float $annualDiscountPct, float $collectionPct, string $interval = 'monthly'): array
    {
        $sec = Carbon::parse($secDate)->startOfMonth();
        $out = ['amounts' => 0.0, 'interest' => 0.0, 'npv' => 0.0, 'principal' => 0.0, 'collection' => []];
        $n   = 0;

        foreach ($schedule as $row) {
            if ($row['row_type'] !== 'payment' || $row['installment'] <= 0) {
                continue;
            }
            $date = Carbon::parse($row['date'])->startOfMonth();
            if ($date->lt($sec)) {
                continue;
            }
            $n++;
            $cashInterest = $interval === 'monthly' ? $row['interest'] : $row['interest_payment'];
            $out['amounts']  += $row['installment'];
            $out['interest'] += $cashInterest;
            $out['npv']      += $row['installment'] / pow(1 + $annualDiscountPct / 100 / 12, $n);
            $out['collection'][$date->format('Y-m')] = round($row['installment'] * $collectionPct / 100, 2);
        }
        $out['principal'] = $out['amounts'] - $out['interest'];

        return $out;
    }

    /** The closing balance of the last row before the given month. */
    protected function balanceBefore(array $schedule, string $month): float
    {
        $balance = 0.0;
        foreach ($schedule as $row) {
            if (Carbon::parse($row['date'])->format('Y-m') < $month) {
                $balance = (float) $row['closing_balance'];
            }
        }

        return $balance;
    }
}
