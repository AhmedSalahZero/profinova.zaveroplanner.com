<?php

namespace App\Http\Controllers;

use App\Support\StudyPeriod;
use App\Support\MonthlySeries;
use App\Support\OperationStart;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Carbon\Carbon;
use App\Services\LoanEngine;
use Illuminate\Validation\ValidationException;
use App\Services\StudySectionStatus;
use App\Services\SecuritizationCalculator;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Style\Border;

class LeasingProjectionController extends Controller
{
    // ══════════════════════════════════════════════════════════════════════════
    //  HELPERS
    // ══════════════════════════════════════════════════════════════════════════

    private function resolveStudy($companyId, $studyId): array
    {
        $company = DB::table('companies')->where('id', $companyId)->firstOrFail();
        $study   = DB::table('financial_studies')
            ->where('id', $studyId)
            ->where('company_id', $companyId)
            ->firstOrFail();
        return [$company, $study];
    }

    private function getGA($study): array
    {
        return json_decode($study->general_assumptions ?? '{}', true) ?? [];
    }

    private function buildCbeRates(array $ga, int $totalMonths): array
    {
        $corridor = $ga['cbe_corridor'] ?? array_fill(0, $totalMonths, 22);
        $changes  = $ga['cbe_changes']  ?? array_fill(0, $totalMonths, 0);
        $rates    = [];
        for ($i = 0; $i < $totalMonths; $i++) {
            // a month with nothing saved takes the month before it (App\Support\MonthlySeries), like the GA page
            $rates[] = (MonthlySeries::valueAt($corridor, $i, 22) + MonthlySeries::valueAt($changes, $i, 0)) / 100;
        }
        return $rates;
    }

    // ══════════════════════════════════════════════════════════════════════════
    //  INDEX (GET)
    // ══════════════════════════════════════════════════════════════════════════

    public function index($companyId, $studyId)
    {
        [$company, $study] = $this->resolveStudy($companyId, $studyId);

        $revenueStreams   = json_decode($study->products  ?? '[]', true) ?? [];
        $sectionStatuses  = StudySectionStatus::forStudy((int) $studyId);
        $totalMonths      = StudyPeriod::months($study);   // to December of the last year (round 3, as Vero)
        $ga               = $this->getGA($study);

        $rows = DB::table('leasing_projection_rows')
            ->where('study_id', $studyId)
            ->orderBy('row_order')
            ->get()
            ->map(fn($r) => [
                'id'                        => $r->id,
                'investing_category'        => $r->investing_category,
                'loan_nature'               => $r->loan_nature,
                'loan_type'                 => $r->loan_type,
                'installment_interval'      => $r->installment_interval,
                'tenor_months'              => (int)   $r->tenor_months,
                'grace_months'              => (int)   $r->grace_months,
                'spread_rate'               => (float) $r->spread_rate,
                'disbursement_month'        => $r->disbursement_month,
                'installment_interval_step' => $r->installment_interval_step,
                'step_pct'                  => (float) $r->step_pct,
                'portfolio_by_year'         => json_decode($r->portfolio_by_year ?? '[]', true) ?? [],
                'admin_fee_monthly'         => json_decode($r->admin_fee_monthly  ?? '[]', true) ?? [],
                'ecl_rate_monthly'          => json_decode($r->ecl_rate_monthly   ?? '[]', true) ?? [],
                'funding_equity_pct'        => json_decode($r->funding_equity_pct ?? '[]', true) ?? [],
                'funding_loans_pct'         => json_decode($r->funding_loans_pct  ?? '[]', true) ?? [],
                'is_calculated'             => (bool)  $r->is_calculated,
                'row_order'                 => (int)   $r->row_order,
            ])
            ->values()
            ->toArray();

        $results = DB::table('leasing_projection_results')
            ->where('study_id', $studyId)
            ->orderBy('month')
            ->get()
            ->map(fn($r) => [
                'month'                 => $r->month,
                'interest_income'       => (float) $r->interest_income,
                'admin_fee_income'      => (float) $r->admin_fee_income,
                'principal_collected'   => (float) $r->principal_collected,
                'outstanding_portfolio' => (float) $r->outstanding_portfolio,
                'new_disbursements'     => (float) $r->new_disbursements,
                'ecl_provision'         => (float) $r->ecl_provision,
                'bank_funding_cost'     => (float) ($r->bank_funding_cost ?? 0),
                'active_contracts'      => (int)   $r->active_contracts,
            ])
            ->values()
            ->toArray();

        return Inertia::render('FinancialStudies/Sales/LeasingProjection', [
            'company'          => ['id' => $company->id, 'name' => $company->name],
            'study'            => [
                'id'               => $study->id,
                'operation_start_index' => OperationStart::index($study),   // the page locks the months before it (round 2)
                'total_months' => StudyPeriod::months($study),   // to December of the last year (round 3, as Vero)
                'name'             => $study->name,
                'study_start_date' => $study->study_start_date,
                'study_end_date'   => $study->study_end_date,
                'duration_years'   => (int)($study->duration_years ?? 1),
                'study_currency'   => $study->study_currency ?? 'EGP',
            ],
            'revenueStreams'    => $revenueStreams,
            'sectionStatuses'  => $sectionStatuses,
            'savedRows'        => $rows,
            'savedResults'     => $results,
            'gaMarginLeasing'  => $ga['margin_leasing'] ?? array_fill(0, $totalMonths, 2),
            'cbeCorridor'      => $ga['cbe_corridor']   ?? array_fill(0, $totalMonths, 22),
            'cbeChanges'       => $ga['cbe_changes']    ?? array_fill(0, $totalMonths, 0),
        ]);
    }

    // ══════════════════════════════════════════════════════════════════════════
    //  SAVE (POST)
    // ══════════════════════════════════════════════════════════════════════════

    public function save(Request $request, $companyId, $studyId)
    {
        [$company, $study] = $this->resolveStudy($companyId, $studyId);

        $rows        = $request->input('rows', []);
        $durationYrs = (int)($study->duration_years ?? 1);
        $totalMonths = StudyPeriod::months($study);   // to December of the last year (round 3, as Vero)

        // Only the grace loan types have a grace period: a normal or step loan with one is refused (phase 4).
        // The page locks the field at 0 for them; this is the server's check.
        foreach ($rows as $i => $row) {
            if ((int) ($row['grace_months'] ?? 0) > 0 && ! LoanEngine::takesGrace((string) ($row['loan_type'] ?? 'normal'))) {
                throw ValidationException::withMessages([
                    "rows.{$i}.grace_months" => 'Row ' . ($i + 1) . ': a ' . str_replace('_', ' ', (string) ($row['loan_type'] ?? 'normal'))
                        . ' loan has no grace period. Choose a Grace loan type or set the grace to 0.',
                ]);
            }
        }

        // Nothing is lent before the operation start (round 2, as Vero's pages, which show the operation months only):
        // the page locks those months; this is the server's check.
        OperationStart::rejectBefore($study, $rows, 'monthly_amounts', 'disbursement');
        OperationStart::rejectBefore($study, $rows, 'portfolio_by_year', 'disbursement');

        DB::table('leasing_projection_rows')->where('study_id', $studyId)->delete();
        if ($rows === []) {
            // no row lends any more: the last calculation goes with them, or the statements keep reading it, and a sale of
            // leasing loans sells nothing (as consumer finance)
            DB::table('leasing_projection_results')->where('study_id', $studyId)->delete();
            SecuritizationCalculator::recalculateForStudy((int) $studyId, 'leasing');
        }

        foreach ($rows as $i => $row) {
            $adminFeeMonthly = array_values(array_slice(
                array_pad((array)($row['admin_fee_monthly'] ?? []), $totalMonths, 1),
                0, $totalMonths
            ));
            $eclRateMonthly = array_values(array_slice(
                array_pad((array)($row['ecl_rate_monthly'] ?? []), $totalMonths, 1),
                0, $totalMonths
            ));
            $monthlyAmounts = array_values(array_slice(
                array_pad((array)($row['monthly_amounts'] ?? $row['portfolio_by_year'] ?? []), $totalMonths, 0),
                0, $totalMonths
            ));
            $fundingEquityPct = array_values(array_slice(
                array_pad((array)($row['funding_equity_pct'] ?? []), $totalMonths, 20),
                0, $totalMonths
            ));
            $fundingLoansPct = array_values(array_slice(
                array_pad((array)($row['funding_loans_pct'] ?? []), $totalMonths, 80),
                0, $totalMonths
            ));

            DB::table('leasing_projection_rows')->insert([
                'study_id'                  => $studyId,
                'row_order'                 => $i,
                'investing_category'        => $row['investing_category']        ?? 'Real Estate',
                'loan_nature'               => $row['loan_nature']               ?? 'fixed_at_end',
                'loan_type'                 => $row['loan_type']                 ?? 'normal',
                'installment_interval'      => $row['installment_interval']      ?? 'monthly',
                'tenor_months'              => (int)($row['tenor_months']        ?? 60),
                'grace_months'              => (int)($row['grace_months']        ?? 0),
                'spread_rate'               => (float)($row['spread_rate']       ?? 2),
                'disbursement_month'        => $row['disbursement_month']        ?? null,
                'installment_interval_step' => $row['installment_interval_step'] ?? 'annual',
                'step_pct'                  => (float)($row['step_pct']          ?? 0),
                'portfolio_by_year'         => json_encode($monthlyAmounts),
                'admin_fee_monthly'         => json_encode($adminFeeMonthly),
                'ecl_rate_monthly'          => json_encode($eclRateMonthly),
                'funding_equity_pct'        => json_encode($fundingEquityPct),
                'funding_loans_pct'         => json_encode($fundingLoansPct),
                'is_calculated'             => false,
                'created_at'                => now(),
                'updated_at'                => now(),
            ]);
        }

        StudySectionStatus::markSaved((int) $studyId, 'leasing');

        return back()->with('flash_success', 'Leasing rows saved successfully.');
    }

    // ══════════════════════════════════════════════════════════════════════════
    //  CALCULATE (POST)
    // ══════════════════════════════════════════════════════════════════════════

    public function calculate(Request $request, $companyId, $studyId)
    {
        [$company, $study] = $this->resolveStudy($companyId, $studyId);

        $ga          = $this->getGA($study);
        $durationYrs = (int)($study->duration_years ?? 1);
        $totalMonths = StudyPeriod::months($study);   // to December of the last year (round 3, as Vero)
        $startDate   = Carbon::parse($study->study_start_date)->startOfMonth();

        $cbeRates  = $this->buildCbeRates($ga, $totalMonths);
        $marginArr = $ga['margin_leasing'] ?? array_fill(0, $totalMonths, 2);

        $rows = DB::table('leasing_projection_rows')
            ->where('study_id', $studyId)
            ->orderBy('row_order')
            ->get();

        if ($rows->isEmpty()) {
            // nothing to lend: the results of the last calculation go too, and a sale of leasing loans sells nothing
            DB::table('leasing_projection_results')->where('study_id', $studyId)->delete();
            SecuritizationCalculator::recalculateForStudy((int) $studyId, 'leasing');
            return back()->withErrors(['rows' => 'No leasing rows found. Please save rows first.']);
        }

        $agg = [];
        for ($mi = 0; $mi < $totalMonths; $mi++) {
            $agg[$mi] = [
                'date'                    => $startDate->copy()->addMonths($mi)->format('Y-m-01'),
                'interest_income'         => 0.0,  // cash interest — payment rows only
                'accrued_revenue'         => 0.0,  // interest earned not yet cash — accrual rows only (BS asset)
                'admin_fee_income'        => 0.0,
                'principal_collected'     => 0.0,
                'outstanding_portfolio'   => 0.0,
                'new_disbursements'       => 0.0,
                'ecl_balance'             => 0.0,
                'ecl_provision'           => 0.0,
                'bank_funding_cost'       => 0.0,  // bank interest cash paid — payment rows only
                'accrued_expense'         => 0.0,  // bank interest accrued not yet paid (BS liability)
                'bs_accrued_revenue'      => 0.0,  // running BS balance: unearned client interest (summed across all loans)
                'bs_accrued_expense'      => 0.0,  // running BS balance: unpaid bank interest (summed across all loans)
                'bank_principal_repaid'   => 0.0,  // bank loan principal repaid this month (from the bank loan schedule)
                'bank_interest_capitalised' => 0.0, // bank interest added to the bank loan during a capitalised grace (no cash)
                'active_contracts'        => 0,
            ];
        }

        foreach ($rows as $row) {
            $portfolioByYear      = json_decode($row->portfolio_by_year ?? '[]', true) ?? [];
            $adminFeeMonthly      = json_decode($row->admin_fee_monthly  ?? '[]', true) ?? [];
            $eclRateMonthly       = json_decode($row->ecl_rate_monthly   ?? '[]', true) ?? [];
            $fundingEquityPctCalc = json_decode($row->funding_equity_pct ?? '[]', true) ?? [];

            $fundingLoansPct = [];
            for ($mi2 = 0; $mi2 < $totalMonths; $mi2++) {
                $eq2 = (float)($fundingEquityPctCalc[$mi2] ?? 20);
                $fundingLoansPct[$mi2] = 100 - $eq2;
            }

            $portfolioByMonth = [];
            for ($mi = 0; $mi < $totalMonths; $mi++) {
                $portfolioByMonth[$mi] = (float)($portfolioByYear[$mi] ?? 0);
            }
            // an amount stored before the operation start (it was moved later) lends nothing
            $portfolioByMonth = OperationStart::ignoreBefore($portfolioByMonth, OperationStart::index($study));

            $paymentTiming = ($row->loan_nature === 'fixed_at_beginning') ? 'begin' : 'end';

            for ($disbMonth = 0; $disbMonth < $totalMonths; $disbMonth++) {
                $principal = (float)($portfolioByMonth[$disbMonth] ?? 0);
                if ($principal <= 0) continue;

                $cbeNet     = $cbeRates[$disbMonth] ?? 0.22;
                $margin     = (float)$row->spread_rate / 100;
                $annualRate = $cbeNet + $margin;

                $corridorChanges = [];
                $prev = null;
                for ($mi = $disbMonth; $mi < $totalMonths; $mi++) {
                    $r = $cbeRates[$mi];
                    if ($r !== $prev) {
                        $corridorChanges[] = [
                            'date'          => $startDate->copy()->addMonths($mi)->format('Y-m-d'),
                            'corridor_rate' => $r,
                            'margin'        => $margin,
                        ];
                        $prev = $r;
                    }
                }

                $disbDate = $startDate->copy()->addMonths($disbMonth)->startOfMonth();

                $params = [
                    'principal'            => $principal,
                    'annual_rate'          => $annualRate,
                    'term_months'          => (int) $row->tenor_months,
                    'disbursement_date'    => $disbDate->format('Y-m-d'),
                    'payment_timing'       => $paymentTiming,
                    'installment_interval' => $row->installment_interval,
                    'schedule_type'        => $row->loan_type,
                    'grace_months'         => (int) $row->grace_months,
                    'step_pct'             => (float) $row->step_pct / 100,
                    'step_interval'        => $row->installment_interval_step,
                    'corridor_changes'     => $corridorChanges,
                    'margin'               => $margin,
                ];

                try {
                    $result   = LoanEngine::generate($params);
                    $schedule = $result['schedule'] ?? [];
                } catch (\Throwable $e) {
                    \Log::error("LeasingCalc EXCEPTION row#{$row->id} disbMonth#{$disbMonth}: " . $e->getMessage() . "\n" . $e->getTraceAsString());
                    continue;
                }

                // Per-loan BS accrual running balances.
                // Each loan is tracked independently so that one loan's payment month
                // does not affect another loan's accumulated balance.
                // Formula (from accrual statement):
                //   bs_accrued_revenue[m] = prev + recognized_slice - cash_collected
                //   (bank side: see the bank loan block after this loop)
                // Result is always >= 0. Resets to 0 on payment months naturally.
                $loanBsRev     = 0.0;  // running revenue accrual balance for THIS loan

                foreach ($schedule as $schedRow) {
                    if (($schedRow['row_type'] ?? '') === 'disbursement') {
                        $agg[$disbMonth]['new_disbursements']     += $principal;
                        $adminFeePct = (float)($adminFeeMonthly[$disbMonth] ?? 1) / 100;
                        $agg[$disbMonth]['admin_fee_income'] += $principal * $adminFeePct;
                        // A loan paid at the beginning of the month has its first row in the disbursement month, and that
                        // row carries the month's balance: counted here too, the portfolio (and its ECL) held the loan
                        // twice (round 2, scenario "leasing-loan-types": 1,000,000 + 926,513 in January instead of 926,513).
                        if ($paymentTiming !== 'begin') {
                            $agg[$disbMonth]['outstanding_portfolio'] += (float)($schedRow['closing_balance'] ?? $principal);
                            $eclPct = (float)($eclRateMonthly[$disbMonth] ?? 1) / 100;
                            $agg[$disbMonth]['ecl_balance'] += $principal * $eclPct;
                        }
                        continue;
                    }

                    $rowDateStr = $schedRow['date'] ?? $schedRow['period_end'] ?? null;
                    if (!$rowDateStr) continue;

                    $studyMonth = (int) $startDate->copy()->diffInMonths(
                        Carbon::parse($rowDateStr)->startOfMonth()
                    );
                    if ($studyMonth < 0 || $studyMonth >= $totalMonths) continue;

                    $rowType       = $schedRow['row_type'] ?? 'payment';
                    $principalPaid = (float)($schedRow['principal']       ?? 0);
                    $closing       = (float)($schedRow['closing_balance'] ?? 0);
                    $eclPct        = (float)($eclRateMonthly[$studyMonth] ?? 1) / 100;
                    $loansPct      = (float)($fundingLoansPct[$disbMonth] ?? 80) / 100;

                    $monthlyInt    = (float)($schedRow['monthly_interest'] ?? 0);
                    $interestPaymt = (float)($schedRow['interest_payment'] ?? 0);
                    $isExpanded    = ($row->installment_interval === 'quarterly'
                                   || $row->installment_interval === 'semi_annual');

                    // A grace payment row with no installment: the interest of the period is NOT collected,
                    // it is added to the loan balance (capitalised). Income is earned, but no cash comes in.
                    $isCapRow = $rowType !== 'accrual' && !empty($schedRow['is_grace']) && (float)($schedRow['installment'] ?? 0) == 0.0;

                    if ($rowType === 'accrual') {
                        $agg[$studyMonth]['accrued_revenue'] += $monthlyInt;

                        // Per-loan BS running balance — accrual month:
                        // prev balance + this month's recognized slice (no payment yet)
                        $loanBsRev += $monthlyInt;
                        $agg[$studyMonth]['bs_accrued_revenue'] += $loanBsRev;

                        $agg[$studyMonth]['outstanding_portfolio'] += $closing;
                        $agg[$studyMonth]['ecl_balance']           += $closing * $eclPct;
                        $agg[$studyMonth]['active_contracts']      += 1;

                    } elseif ($isExpanded) {
                        // Payment month of quarterly/semi-annual schedule (client side).
                        //   interest_income = cash received (full period) ← CF reads this
                        //   accrued_revenue = P&L slice (this month)        ← P&L reads this
                        $agg[$studyMonth]['accrued_revenue']      += $monthlyInt;
                        $agg[$studyMonth]['interest_income']      += $interestPaymt;
                        $agg[$studyMonth]['principal_collected']  += $principalPaid;
                        $agg[$studyMonth]['outstanding_portfolio'] += $closing;
                        $agg[$studyMonth]['ecl_balance']           += $closing * $eclPct;
                        $agg[$studyMonth]['active_contracts']      += 1;

                        // Per-loan BS running balance — payment month:
                        // prev + current slice - full cash collected = 0 (resets exactly)
                        // interestPaymt = sum of all slices in period → balance clears to 0
                        // Capitalised grace: the accrued interest moves into the loan balance (the portfolio),
                        // so it must leave the accrued-interest asset.
                        if ($paymentTiming === 'begin') {
                            // Paid at the beginning (round 2, as Vero): the period's interest is settled — paid, or added
                            // to the loan in a capitalised grace — in its first month and earned over its months, so the
                            // balance is negative (collected in advance) until the period ends, then 0.
                            $settled   = $isCapRow ? $closing - (float)($schedRow['opening_balance'] ?? $closing) : $interestPaymt;
                            $loanBsRev = $loanBsRev + $monthlyInt - $settled;
                        } else {
                            $loanBsRev = $isCapRow ? 0.0 : max(0.0, $loanBsRev + $monthlyInt   - $interestPaymt);
                        }
                        $agg[$studyMonth]['bs_accrued_revenue'] += $loanBsRev;

                    } else {
                        // Monthly schedule — payment every month.
                        // P&L: monthly_interest IS the interest earned and received this month.
                        // No accrual builds up — interest is recognized and collected same month.
                        // accrued_revenue stays 0; interest_income gets the full monthly amount.
                        $agg[$studyMonth]['interest_income']      += $isCapRow ? 0.0 : $monthlyInt;   // cash: none while capitalised
                        $agg[$studyMonth]['accrued_revenue'] += $monthlyInt;                                // P&L: always earned
                        $agg[$studyMonth]['principal_collected']  += $principalPaid;
                        $agg[$studyMonth]['outstanding_portfolio'] += $closing;
                        $agg[$studyMonth]['ecl_balance']           += $closing * $eclPct;
                        $agg[$studyMonth]['active_contracts']      += 1;
                    }
                }

                // ── Bank loan behind this cohort ───────────────────────────────────────
                // Bank interest (Income Statement, Cash Flow, balance sheet accrual) comes from the SAME
                // bank loan schedule the Loan Report shows: the bank's share of the disbursement, at
                // CBE + the bank lending margin (General Assumptions → "Leasing MTLs Banks Lending Margin %"),
                // with the same term, type and payment timing as the client loan.
                $bankPrincipal = round($principal * ((float)($fundingLoansPct[$disbMonth] ?? 80) / 100), 2);
                if ($bankPrincipal > 0) {
                    $bankMargin  = ((float)($marginArr[$disbMonth] ?? 2)) / 100;
                    $bankParams  = array_merge($params, [
                        'principal'        => $bankPrincipal,
                        'annual_rate'      => $cbeNet + $bankMargin,
                        'margin'           => $bankMargin,
                        'corridor_changes' => array_map(fn ($c) => [
                            'date'          => $c['date'],
                            'corridor_rate' => $c['corridor_rate'],
                            'margin'        => $bankMargin,
                        ], $corridorChanges),
                    ]);

                    try {
                        $bankSchedule = LoanEngine::generate($bankParams)['schedule'] ?? [];
                    } catch (\Throwable $e) {
                        \Log::error("LeasingCalc BANK EXCEPTION row#{$row->id} disbMonth#{$disbMonth}: " . $e->getMessage());
                        $bankSchedule = [];
                    }

                    $expandedLoan = in_array($row->installment_interval, ['quarterly', 'semi_annual'], true);
                    $bankBsExp    = 0.0;   // running BS balance of unpaid bank interest for THIS loan

                    foreach ($bankSchedule as $bankRow) {
                        if (($bankRow['row_type'] ?? '') === 'disbursement') continue;

                        $bankDateStr = $bankRow['date'] ?? null;
                        if (!$bankDateStr) continue;
                        $bankMonth = (int) $startDate->copy()->diffInMonths(Carbon::parse($bankDateStr)->startOfMonth());
                        if ($bankMonth < 0 || $bankMonth >= $totalMonths) continue;

                        // P&L: the interest of THIS month. CF: the cash actually paid (payment rows only).
                        $bankSlice = (float)($bankRow['monthly_interest'] ?? 0);
                        $agg[$bankMonth]['accrued_expense'] += $bankSlice;
                        $bankBsExp += $bankSlice;

                        if (($bankRow['row_type'] ?? 'payment') === 'payment') {
                            $agg[$bankMonth]['bank_principal_repaid'] += (float) ($bankRow['principal'] ?? 0);

                            $bankCapitalised = !empty($bankRow['is_grace']) && (float)($bankRow['installment'] ?? 0) == 0.0;
                            if ($paymentTiming === 'begin') {
                                // Paid at the beginning (round 2, as Vero): the period's bank interest is settled — paid,
                                // or added to the bank loan in a capitalised grace — in its first month and expensed over
                                // its months, so the balance is negative (paid in advance) until the period ends, then 0.
                                if ($bankCapitalised) {
                                    $settledBank = (float)($bankRow['closing_balance'] ?? 0) - (float)($bankRow['opening_balance'] ?? 0);
                                    $agg[$bankMonth]['bank_interest_capitalised'] += $settledBank;
                                } else {
                                    $settledBank = $expandedLoan
                                        ? (float)($bankRow['interest_payment'] ?? 0)
                                        : (float)($bankRow['interest']         ?? 0);
                                    $agg[$bankMonth]['bank_funding_cost'] += $settledBank;
                                }
                                $bankBsExp -= $settledBank;
                            } elseif ($bankCapitalised) {
                                // Capitalised grace: the bank is not paid. The interest of the period is added to the
                                // bank loan balance and leaves the "unpaid bank interest" liability.
                                $agg[$bankMonth]['bank_interest_capitalised'] += $bankBsExp;
                                $bankBsExp = 0.0;
                            } else {
                                $bankCash = $expandedLoan
                                    ? (float)($bankRow['interest_payment'] ?? 0)
                                    : (float)($bankRow['interest']         ?? 0);
                                $agg[$bankMonth]['bank_funding_cost'] += $bankCash;
                                $bankBsExp = max(0.0, $bankBsExp - $bankCash);
                            }
                        }
                        $agg[$bankMonth]['bs_accrued_expense'] += $bankBsExp;
                    }
                }
            }
        }

        // ── Pass 2: IFRS 9 ECL ────────────────────────────────────────────────
        $prevEclBalance = 0.0;
        for ($mi = 0; $mi < $totalMonths; $mi++) {
            $agg[$mi]['ecl_provision'] = round($agg[$mi]['ecl_balance'] - $prevEclBalance, 2);
            $prevEclBalance            = $agg[$mi]['ecl_balance'];
        }

        // ── Persist ───────────────────────────────────────────────────────────
        DB::table('leasing_projection_results')->where('study_id', $studyId)->delete();

        foreach ($agg as $bucket) {
            DB::table('leasing_projection_results')->insert([
                'study_id'              => $studyId,
                'month'                 => $bucket['date'],
                'interest_income'       => round($bucket['interest_income'],    2),
                'accrued_revenue'       => round($bucket['accrued_revenue'],    2),
                'admin_fee_income'      => round($bucket['admin_fee_income'],   2),
                'principal_collected'   => round($bucket['principal_collected'],2),
                'outstanding_portfolio' => round($bucket['outstanding_portfolio'],2),
                'new_disbursements'     => round($bucket['new_disbursements'],  2),
                'ecl_provision'         => round($bucket['ecl_provision'],      2),
                'bank_funding_cost'     => round($bucket['bank_funding_cost'],    2),
                'accrued_expense'       => round($bucket['accrued_expense'],      2),
                'bs_accrued_revenue'    => round($bucket['bs_accrued_revenue'],   2),
                'bs_accrued_expense'    => round($bucket['bs_accrued_expense'],   2),
                'bank_principal_repaid' => round($bucket['bank_principal_repaid'], 2),
                'bank_interest_capitalised' => round($bucket['bank_interest_capitalised'], 2),
                'active_contracts'      => $bucket['active_contracts'],
                'created_at'            => now(),
                'updated_at'            => now(),
            ]);
        }

        DB::table('leasing_projection_rows')
            ->where('study_id', $studyId)
            ->update(['is_calculated' => true, 'updated_at' => now()]);

        StudySectionStatus::markCalculated((int) $studyId, 'leasing');

        // Auto-update securitization if this study uses it and has leasing configs
        SecuritizationCalculator::recalculateForStudy((int) $studyId, 'leasing');

        return back()->with('flash_success', 'Leasing projection calculated successfully.');
    }

    // ══════════════════════════════════════════════════════════════════════════
    //  DISBURSEMENTS API (GET — JSON, used by Expenses form)
    // ══════════════════════════════════════════════════════════════════════════

    public function disbursementsApi($companyId, $studyId)
    {
        [$company, $study] = $this->resolveStudy($companyId, $studyId);

        $totalMonths = StudyPeriod::months($study);   // to December of the last year (round 3, as Vero)
        $startDate   = Carbon::parse($study->study_start_date)->startOfMonth();

        $leasingResults = DB::table('leasing_projection_results')
            ->where('study_id', $studyId)
            ->orderBy('month')
            ->get(['month', 'new_disbursements', 'outstanding_portfolio', 'interest_income']);

        $leasing          = array_fill(0, $totalMonths, 0.0);
        $leasingPortfolio = array_fill(0, $totalMonths, 0.0);
        $leasingInterest  = array_fill(0, $totalMonths, 0.0);

        foreach ($leasingResults as $row) {
            $mi = (int) $startDate->diffInMonths(
                Carbon::parse($row->month)->startOfMonth(), false
            );
            if ($mi >= 0 && $mi < $totalMonths) {
                $leasing[$mi]          = (float) $row->new_disbursements;
                $leasingPortfolio[$mi] = (float) $row->outstanding_portfolio;
                $leasingInterest[$mi]  = (float) $row->interest_income;
            }
        }

        return response()->json([
            'study_id'          => (int) $studyId,
            'total_months'      => $totalMonths,
            'study_start_date'  => $study->study_start_date,
            'leasing'           => $leasing,
            'leasing_portfolio' => $leasingPortfolio,
            'leasing_interest'  => $leasingInterest,
        ]);
    }

    // ══════════════════════════════════════════════════════════════════════════
    //  LOAN REPORT — JSON API (GET)
    // ══════════════════════════════════════════════════════════════════════════

    public function loanReport(Request $request, $companyId, $studyId)
    {
        [$company, $study] = $this->resolveStudy($companyId, $studyId);

        $ga          = $this->getGA($study);
        $durationYrs = (int)($study->duration_years ?? 1);
        $totalMonths = StudyPeriod::months($study);   // to December of the last year (round 3, as Vero)
        $startDate   = Carbon::parse($study->study_start_date)->startOfMonth();
        $cbeRates    = $this->buildCbeRates($ga, $totalMonths);
        $bankMarginArr = $ga['margin_leasing'] ?? array_fill(0, $totalMonths, 2);

        $rows = DB::table('leasing_projection_rows')
            ->where('study_id', $studyId)
            ->orderBy('row_order')
            ->get();

        if ($rows->isEmpty()) {
            return response()->json(['error' => 'No saved leasing rows. Please save first.'], 422);
        }

        $loans = [];

        foreach ($rows as $rowIndex => $row) {
            $portfolioByMonth = OperationStart::ignoreBefore(json_decode($row->portfolio_by_year ?? '[]', true) ?? [], OperationStart::index($study));
            $paymentTiming    = ($row->loan_nature === 'fixed_at_beginning') ? 'begin' : 'end';

            $fundingEquityPct = json_decode($row->funding_equity_pct ?? '[]', true) ?? [];
            $fundingLoansPct  = [];
            for ($m = 0; $m < $totalMonths; $m++) {
                $eq = (float)($fundingEquityPct[$m] ?? 20);
                $fundingLoansPct[$m] = 100 - $eq;
            }

            for ($disbMonth = 0; $disbMonth < $totalMonths; $disbMonth++) {
                $principal = (float)($portfolioByMonth[$disbMonth] ?? 0);
                if ($principal <= 0) continue;

                $cbeNet     = (float)($cbeRates[$disbMonth] ?? 0.22);
                $spreadRate = (float)$row->spread_rate / 100;
                $bankMargin = ((float)($bankMarginArr[$disbMonth] ?? 2)) / 100;
                $clientRate = $cbeNet + $spreadRate;
                $bankRate   = $cbeNet + $bankMargin;

                $baseCorridor = [];
                $prev = null;
                for ($m = $disbMonth; $m < $totalMonths; $m++) {
                    $r = $cbeRates[$m];
                    if ($r !== $prev) {
                        $baseCorridor[] = [
                            'date'          => $startDate->copy()->addMonths($m)->format('Y-m-d'),
                            'corridor_rate' => $r,
                        ];
                        $prev = $r;
                    }
                }

                $clientCorridorChanges = array_map(fn($c) => [
                    'date'          => $c['date'],
                    'corridor_rate' => $c['corridor_rate'],
                    'margin'        => $spreadRate,
                ], $baseCorridor);

                $bankCorridorChanges = array_map(fn($c) => [
                    'date'          => $c['date'],
                    'corridor_rate' => $c['corridor_rate'],
                    'margin'        => $bankMargin,
                ], $baseCorridor);

                $disbDate        = $startDate->copy()->addMonths($disbMonth)->startOfMonth();
                $loansPct        = (float)($fundingLoansPct[$disbMonth] ?? 80) / 100;
                $equityPct       = 1 - $loansPct;
                $equityPrincipal = round($principal * $equityPct, 2);
                $bankPrincipal   = round($principal * $loansPct,  2);

                $baseParams = [
                    'term_months'          => (int)$row->tenor_months,
                    'disbursement_date'    => $disbDate->format('Y-m-d'),
                    'payment_timing'       => $paymentTiming,
                    'installment_interval' => $row->installment_interval,
                    'schedule_type'        => $row->loan_type,
                    'grace_months'         => (int)$row->grace_months,
                    'step_pct'             => (float)$row->step_pct / 100,
                    'step_interval'        => $row->installment_interval_step,
                ];

                $clientParams                     = $baseParams;
                $clientParams['principal']        = $principal;
                $clientParams['annual_rate']      = $clientRate;
                $clientParams['margin']           = $spreadRate;
                $clientParams['corridor_changes'] = $clientCorridorChanges;

                try {
                    $clientResult   = LoanEngine::generate($clientParams);
                    $clientSchedule = $clientResult['schedule'] ?? [];
                    $clientSummary  = $clientResult['summary']  ?? [];
                } catch (\Throwable $e) {
                    \Log::error("LeasingReport CLIENT row#{$row->id} disbMonth#{$disbMonth}: " . $e->getMessage());
                    continue;
                }

                $bankSummary  = null;
                $bankSchedule = [];

                if ($bankPrincipal > 0) {
                    $bankParams                     = $baseParams;
                    $bankParams['principal']        = $bankPrincipal;
                    $bankParams['annual_rate']      = $bankRate;
                    $bankParams['margin']           = $bankMargin;
                    $bankParams['corridor_changes'] = $bankCorridorChanges;

                    try {
                        $bankResult   = LoanEngine::generate($bankParams);
                        $bankSchedule = $bankResult['schedule'] ?? [];
                        $bankSummary  = $bankResult['summary']  ?? [];
                    } catch (\Throwable $e) {
                        \Log::error("LeasingReport BANK row#{$row->id} disbMonth#{$disbMonth}: " . $e->getMessage());
                    }
                }

                $loans[] = [
                    'row_index'              => $rowIndex,
                    'investing_category'     => $row->investing_category,
                    'loan_nature'            => $row->loan_nature,
                    'loan_type'              => $row->loan_type,
                    'installment_interval'   => $row->installment_interval,
                    'tenor_months'           => (int)$row->tenor_months,
                    'grace_months'           => (int)$row->grace_months,
                    'disb_month_index'       => $disbMonth,
                    'disb_date'              => $disbDate->format('Y-m-d'),
                    'disb_month_label'       => $disbDate->format('M Y'),
                    'full_disbursement'      => $principal,
                    'equity_pct'             => round($equityPct * 100, 2),
                    'loans_pct'              => round($loansPct * 100, 2),
                    'client_principal'       => $principal,
                    'client_rate_pct'        => round($clientRate * 100, 4),
                    'client_cbe_pct'         => round($cbeNet * 100, 4),
                    'client_spread_pct'      => round($spreadRate * 100, 4),
                    'client_summary'         => $clientSummary,
                    'client_schedule'        => $clientSchedule,
                    'bank_principal'         => $bankPrincipal,
                    'bank_rate_pct'          => round($bankRate * 100, 4),
                    'bank_margin_pct'        => round($bankMargin * 100, 4),
                    'bank_loans_pct'         => round($loansPct * 100, 2),
                    'bank_equity_pct'        => round($equityPct * 100, 2),
                    'bank_summary'           => $bankSummary,
                    'bank_schedule'          => $bankSchedule,
                ];
            }
        }

        return response()->json([
            'study_id'    => (int)$studyId,
            'study_name'  => $study->name,
            'company'     => $company->name,
            'currency'    => $study->study_currency ?? 'EGP',
            'total_loans' => count($loans),
            'loans'       => $loans,
        ]);
    }

    // ══════════════════════════════════════════════════════════════════════════
    //  LOAN REPORT EXCEL EXPORT (GET)
    // ══════════════════════════════════════════════════════════════════════════

    public function loanExport(Request $request, $companyId, $studyId)
    {
        [$company, $study] = $this->resolveStudy($companyId, $studyId);

        $reportResponse = $this->loanReport($request, $companyId, $studyId);
        $data           = json_decode($reportResponse->getContent(), true);

        if (isset($data['error'])) {
            abort(422, $data['error']);
        }

        $loans    = $data['loans']    ?? [];
        $currency = $data['currency'] ?? 'EGP';

        $spreadsheet = new Spreadsheet();
        $spreadsheet->getProperties()
            ->setTitle("Leasing Loan Report — {$study->name}")
            ->setCreator('FinVero NBFS');

        $NAVY       = '0B1120';
        $HDR_CLIENT = '1E3A5F';
        $HDR_BANK   = '1A3020';
        $SUM_CLIENT = '1d2d4a';
        $SUM_BANK   = '1a2d1e';
        $SCHED_C    = '111827';
        $SCHED_B    = '0F1A12';
        $WHITE      = 'FFFFFF';
        $CYAN       = '22D3EE';
        $GREEN      = '10B981';
        $AMBER      = 'F59E0B';
        $BORDER     = '1e3a5a';

        // ── SHEET 1: SUMMARY ──────────────────────────────────────────────────
        $sumSheet = $spreadsheet->getActiveSheet();
        $sumSheet->setTitle('Summary');
        $sumSheet->freezePane('A3');

        $sumSheet->mergeCells('A1:Q1');
        $sumSheet->setCellValue('A1', "Leasing Loan Report — {$company->name} · {$study->name}");
        $sumSheet->getStyle('A1')->applyFromArray([
            'font'      => ['bold' => true, 'size' => 13, 'color' => ['rgb' => $CYAN]],
            'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => $NAVY]],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_LEFT, 'indent' => 1],
        ]);
        $sumSheet->getRowDimension(1)->setRowHeight(26);

        $sumHeaders = [
            'A' => 'Category',       'B' => 'Disb. Month',    'C' => 'Tenor (mo)',
            'D' => 'Grace (mo)',     'E' => 'Interval',        'F' => 'Schedule Type',
            'G' => 'Client Principal','H' => 'Client Rate %',  'I' => 'Client CBE %',
            'J' => 'Client Spread %','K' => 'Client Total Interest','L' => 'Client Total Paid',
            'M' => 'Bank %',         'N' => 'Bank Principal',  'O' => 'Bank Rate %',
            'P' => 'Bank Margin %',  'Q' => 'Bank Total Interest',
        ];

        foreach ($sumHeaders as $col => $label) {
            $sumSheet->setCellValue("{$col}2", $label);
        }
        $sumSheet->getStyle('A2:Q2')->applyFromArray([
            'font'      => ['bold' => true, 'size' => 9, 'color' => ['rgb' => $WHITE]],
            'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => $HDR_CLIENT]],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
        ]);
        $sumSheet->getStyle('M2:Q2')->applyFromArray([
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => $HDR_BANK]],
        ]);
        $sumSheet->getRowDimension(2)->setRowHeight(30);

        $sumWidths = ['A'=>18,'B'=>12,'C'=>9,'D'=>9,'E'=>11,'F'=>15,
                      'G'=>17,'H'=>10,'I'=>10,'J'=>11,'K'=>18,'L'=>18,
                      'M'=>9, 'N'=>17,'O'=>10,'P'=>11,'Q'=>18];
        foreach ($sumWidths as $col => $w) {
            $sumSheet->getColumnDimension($col)->setWidth($w);
        }

        $sr = 3;
        foreach ($loans as $loan) {
            $sumSheet->setCellValue("A{$sr}", $loan['investing_category']);
            $sumSheet->setCellValue("B{$sr}", $loan['disb_month_label']);
            $sumSheet->setCellValue("C{$sr}", $loan['tenor_months']);
            $sumSheet->setCellValue("D{$sr}", $loan['grace_months']);
            $sumSheet->setCellValue("E{$sr}", ucfirst(str_replace('_',' ',$loan['installment_interval'])));
            $sumSheet->setCellValue("F{$sr}", ucfirst(str_replace('_',' ',$loan['loan_type'])));
            $sumSheet->setCellValue("G{$sr}", $loan['client_principal']);
            $sumSheet->setCellValue("H{$sr}", $loan['client_rate_pct']);
            $sumSheet->setCellValue("I{$sr}", $loan['client_cbe_pct']);
            $sumSheet->setCellValue("J{$sr}", $loan['client_spread_pct']);
            $sumSheet->setCellValue("K{$sr}", $loan['client_summary']['total_interest'] ?? 0);
            $sumSheet->setCellValue("L{$sr}", $loan['client_summary']['total_paid']     ?? 0);
            $sumSheet->setCellValue("M{$sr}", $loan['bank_loans_pct'] . '%');
            $sumSheet->setCellValue("N{$sr}", $loan['bank_principal']);
            $sumSheet->setCellValue("O{$sr}", $loan['bank_rate_pct']);
            $sumSheet->setCellValue("P{$sr}", $loan['bank_margin_pct']);
            $sumSheet->setCellValue("Q{$sr}", $loan['bank_summary']['total_interest'] ?? 0);
            foreach (['G','K','L','N','Q'] as $col) {
                $sumSheet->getStyle("{$col}{$sr}")->getNumberFormat()->setFormatCode('#,##0');
            }
            foreach (['H','I','J','O','P'] as $col) {
                $sumSheet->getStyle("{$col}{$sr}")->getNumberFormat()->setFormatCode('0.00');
            }
            $bg = ($sr % 2 === 0) ? '111827' : '0f1520';
            $sumSheet->getStyle("A{$sr}:Q{$sr}")->applyFromArray([
                'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => $bg]],
                'font'      => ['color' => ['rgb' => 'CBD5E1'], 'size' => 9],
                'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
            ]);
            $sumSheet->getRowDimension($sr)->setRowHeight(18);
            $sr++;
        }

        // ── SHEET 2+: ONE PER LOAN ────────────────────────────────────────────
        foreach ($loans as $li => $loan) {
            $sheetName = substr("L" . ($li + 1) . " " . $loan['disb_month_label'], 0, 31);
            $ws = new \PhpOffice\PhpSpreadsheet\Worksheet\Worksheet($spreadsheet, $sheetName);
            $spreadsheet->addSheet($ws);
            $ws->freezePane('A6');

            $ws->mergeCells('A1:H1');
            $ws->setCellValue('A1', "CLIENT LOAN — {$loan['investing_category']} | Disbursed: {$loan['disb_month_label']}");
            $ws->getStyle('A1')->applyFromArray([
                'font'      => ['bold'=>true,'size'=>11,'color'=>['rgb'=>$CYAN]],
                'fill'      => ['fillType'=>Fill::FILL_SOLID,'startColor'=>['rgb'=>$HDR_CLIENT]],
                'alignment' => ['horizontal'=>Alignment::HORIZONTAL_LEFT,'indent'=>1],
            ]);

            $ws->mergeCells('J1:Q1');
            $ws->setCellValue('J1', "BANK LOAN — {$loan['bank_loans_pct']}% of Disbursement | Rate: {$loan['bank_rate_pct']}%");
            $ws->getStyle('J1')->applyFromArray([
                'font'      => ['bold'=>true,'size'=>11,'color'=>['rgb'=>$GREEN]],
                'fill'      => ['fillType'=>Fill::FILL_SOLID,'startColor'=>['rgb'=>$HDR_BANK]],
                'alignment' => ['horizontal'=>Alignment::HORIZONTAL_LEFT,'indent'=>1],
            ]);

            $clientInfoCells = [
                'A2' => 'Principal:', 'B2' => number_format($loan['client_principal'], 0) . " {$currency}",
                'C2' => 'Rate:',      'D2' => $loan['client_rate_pct'] . '% (CBE ' . $loan['client_cbe_pct'] . '% + Spread ' . $loan['client_spread_pct'] . '%)',
                'E2' => 'Tenor:',     'F2' => $loan['tenor_months'] . ' mo',
                'G2' => 'Grace:',     'H2' => $loan['grace_months'] . ' mo',
            ];
            $bankInfoCells = [
                'J2' => 'Principal:', 'K2' => number_format($loan['bank_principal'], 0) . " {$currency}",
                'L2' => 'Rate:',      'M2' => $loan['bank_rate_pct'] . '% (CBE ' . $loan['client_cbe_pct'] . '% + Margin ' . $loan['bank_margin_pct'] . '%)',
                'N2' => 'Tenor:',     'O2' => $loan['tenor_months'] . ' mo',
                'P2' => 'Grace:',     'Q2' => $loan['grace_months'] . ' mo',
            ];
            foreach (array_merge($clientInfoCells, $bankInfoCells) as $cell => $val) {
                $ws->setCellValue($cell, $val);
            }

            $ws->setCellValue('A3', 'Total Interest:');
            $ws->setCellValue('B3', $loan['client_summary']['total_interest'] ?? 0);
            $ws->setCellValue('C3', 'Total Paid:');
            $ws->setCellValue('D3', $loan['client_summary']['total_paid']     ?? 0);
            $ws->setCellValue('J3', 'Total Interest:');
            $ws->setCellValue('K3', $loan['bank_summary']['total_interest']   ?? 0);
            $ws->setCellValue('L3', 'Total Paid:');
            $ws->setCellValue('M3', $loan['bank_summary']['total_paid']       ?? 0);
            foreach (['B3','D3','K3','M3'] as $c) {
                $ws->getStyle($c)->getNumberFormat()->setFormatCode('#,##0');
            }
            $ws->getStyle('A1:H3')->applyFromArray([
                'fill' => ['fillType'=>Fill::FILL_SOLID,'startColor'=>['rgb'=>'0d1a2e']],
                'font' => ['color'=>['rgb'=>'94a3b8'],'size'=>9],
            ]);
            $ws->getStyle('J1:Q3')->applyFromArray([
                'fill' => ['fillType'=>Fill::FILL_SOLID,'startColor'=>['rgb'=>'0d1f12']],
                'font' => ['color'=>['rgb'=>'94a3b8'],'size'=>9],
            ]);
            foreach (['A1','J1'] as $c) { $ws->getStyle($c)->getFont()->setSize(11)->setBold(true); }
            $ws->mergeCells('A4:Q4');
            $ws->getStyle('A4:Q4')->applyFromArray([
                'fill' => ['fillType'=>Fill::FILL_SOLID,'startColor'=>['rgb'=>$NAVY]],
            ]);

            $isExpanded = in_array($loan['installment_interval'], ['quarterly','semi_annual']);
            if ($isExpanded) {
                $clientCols = ['A'=>'Period','B'=>'Date','C'=>'Days','D'=>'Opening Bal',
                               'E'=>'Accrued Int','F'=>'Int Payment','G'=>'Installment','H'=>'Principal','I'=>'Closing Bal'];
                $bankCols   = ['J'=>'Period','K'=>'Date','L'=>'Days','M'=>'Opening Bal',
                               'N'=>'Accrued Int','O'=>'Int Payment','P'=>'Installment','Q'=>'Principal','R'=>'Closing Bal'];
            } else {
                $clientCols = ['A'=>'Period','B'=>'Date','C'=>'Days','D'=>'Opening Bal',
                               'E'=>'Interest','F'=>'Installment','G'=>'Principal','H'=>'Closing Bal'];
                $bankCols   = ['J'=>'Period','K'=>'Date','L'=>'Days','M'=>'Opening Bal',
                               'N'=>'Interest','O'=>'Installment','P'=>'Principal','Q'=>'Closing Bal'];
            }

            foreach ($clientCols as $col => $hdr) { $ws->setCellValue("{$col}5", $hdr); }
            foreach ($bankCols   as $col => $hdr) { $ws->setCellValue("{$col}5", $hdr); }

            $lastClientCol = array_key_last($clientCols);
            $lastBankCol   = array_key_last($bankCols);

            $ws->getStyle("A5:{$lastClientCol}5")->applyFromArray([
                'font'      => ['bold'=>true,'size'=>9,'color'=>['rgb'=>$WHITE]],
                'fill'      => ['fillType'=>Fill::FILL_SOLID,'startColor'=>['rgb'=>$HDR_CLIENT]],
                'alignment' => ['horizontal'=>Alignment::HORIZONTAL_CENTER,'vertical'=>Alignment::VERTICAL_CENTER],
            ]);
            $ws->getStyle("J5:{$lastBankCol}5")->applyFromArray([
                'font'      => ['bold'=>true,'size'=>9,'color'=>['rgb'=>$WHITE]],
                'fill'      => ['fillType'=>Fill::FILL_SOLID,'startColor'=>['rgb'=>$HDR_BANK]],
                'alignment' => ['horizontal'=>Alignment::HORIZONTAL_CENTER],
            ]);

            $clientSched = $loan['client_schedule'];
            $bankSched   = $loan['bank_schedule'];
            $maxRows     = max(count($clientSched), count($bankSched));
            $dataRow     = 6;

            for ($idx = 0; $idx < $maxRows; $idx++) {
                $c = $clientSched[$idx] ?? null;
                $b = $bankSched[$idx]   ?? null;

                $isDisb  = ($c['row_type'] ?? '') === 'disbursement' || ($b['row_type'] ?? '') === 'disbursement';
                $isGrace = ($c['is_grace'] ?? false) || ($b['is_grace'] ?? false);
                $isLast  = ($c['is_adjusted'] ?? false) || ($b['is_adjusted'] ?? false);

                $rowBgC = $isDisb ? '1a2c1a' : ($isGrace ? '2D2A1A' : ($isLast ? '1A2D1F' : ($idx % 2 === 0 ? $SCHED_C : '0e1520')));
                $rowBgB = $isDisb ? '0d1f0d' : ($isGrace ? '2A2010' : ($isLast ? '0d1f0d' : ($idx % 2 === 0 ? $SCHED_B : '0a140e')));

                if ($c) {
                    $ws->setCellValue("A{$dataRow}", $c['period']          ?? '');
                    $ws->setCellValue("B{$dataRow}", $c['date'] ?? ($c['period_end'] ?? ''));
                    $ws->setCellValue("C{$dataRow}", $c['days']            ?? '');
                    if ($isExpanded) {
                        $ws->setCellValue("D{$dataRow}", $c['opening_balance']  ?? 0);
                        $ws->setCellValue("E{$dataRow}", $c['monthly_interest'] ?? 0);
                        $ws->setCellValue("F{$dataRow}", $c['interest_payment'] ?? 0);
                        $ws->setCellValue("G{$dataRow}", $c['installment']      ?? 0);
                        $ws->setCellValue("H{$dataRow}", $c['principal']        ?? 0);
                        $ws->setCellValue("I{$dataRow}", $c['closing_balance']  ?? 0);
                        foreach (['D','E','F','G','H','I'] as $col) {
                            $ws->getStyle("{$col}{$dataRow}")->getNumberFormat()->setFormatCode('#,##0.00');
                        }
                    } else {
                        $ws->setCellValue("D{$dataRow}", $c['opening_balance'] ?? 0);
                        $ws->setCellValue("E{$dataRow}", $c['interest']        ?? ($c['interest_payment'] ?? 0));
                        $ws->setCellValue("F{$dataRow}", $c['installment']     ?? 0);
                        $ws->setCellValue("G{$dataRow}", $c['principal']       ?? 0);
                        $ws->setCellValue("H{$dataRow}", $c['closing_balance'] ?? 0);
                        foreach (['D','E','F','G','H'] as $col) {
                            $ws->getStyle("{$col}{$dataRow}")->getNumberFormat()->setFormatCode('#,##0.00');
                        }
                    }
                    $ws->getStyle("A{$dataRow}:{$lastClientCol}{$dataRow}")->applyFromArray([
                        'fill' => ['fillType'=>Fill::FILL_SOLID,'startColor'=>['rgb'=>$rowBgC]],
                        'font' => ['color'=>['rgb'=>($isDisb ? '4ade80' : ($isGrace ? 'fbbf24' : 'cbd5e1'))],'size'=>8],
                    ]);
                }

                if ($b) {
                    $ws->setCellValue("J{$dataRow}", $b['period']          ?? '');
                    $ws->setCellValue("K{$dataRow}", $b['date'] ?? ($b['period_end'] ?? ''));
                    $ws->setCellValue("L{$dataRow}", $b['days']            ?? '');
                    if ($isExpanded) {
                        $ws->setCellValue("M{$dataRow}", $b['opening_balance']  ?? 0);
                        $ws->setCellValue("N{$dataRow}", $b['monthly_interest'] ?? 0);
                        $ws->setCellValue("O{$dataRow}", $b['interest_payment'] ?? 0);
                        $ws->setCellValue("P{$dataRow}", $b['installment']      ?? 0);
                        $ws->setCellValue("Q{$dataRow}", $b['principal']        ?? 0);
                        $ws->setCellValue("R{$dataRow}", $b['closing_balance']  ?? 0);
                        foreach (['M','N','O','P','Q','R'] as $col) {
                            $ws->getStyle("{$col}{$dataRow}")->getNumberFormat()->setFormatCode('#,##0.00');
                        }
                    } else {
                        $ws->setCellValue("M{$dataRow}", $b['opening_balance'] ?? 0);
                        $ws->setCellValue("N{$dataRow}", $b['interest']        ?? ($b['interest_payment'] ?? 0));
                        $ws->setCellValue("O{$dataRow}", $b['installment']     ?? 0);
                        $ws->setCellValue("P{$dataRow}", $b['principal']       ?? 0);
                        $ws->setCellValue("Q{$dataRow}", $b['closing_balance'] ?? 0);
                        foreach (['M','N','O','P','Q'] as $col) {
                            $ws->getStyle("{$col}{$dataRow}")->getNumberFormat()->setFormatCode('#,##0.00');
                        }
                    }
                    $ws->getStyle("J{$dataRow}:{$lastBankCol}{$dataRow}")->applyFromArray([
                        'fill' => ['fillType'=>Fill::FILL_SOLID,'startColor'=>['rgb'=>$rowBgB]],
                        'font' => ['color'=>['rgb'=>($isDisb ? '4ade80' : ($isGrace ? 'fbbf24' : 'a7f3d0'))],'size'=>8],
                    ]);
                }

                $ws->getRowDimension($dataRow)->setRowHeight(16);
                $dataRow++;
            }

            $colWidths = ['A'=>7,'B'=>11,'C'=>6,'D'=>14,'E'=>13,'F'=>13,'G'=>13,'H'=>13,'I'=>14,
                          'J'=>7,'K'=>11,'L'=>6,'M'=>14,'N'=>13,'O'=>13,'P'=>13,'Q'=>13,'R'=>14];
            foreach ($colWidths as $col => $w) {
                $ws->getColumnDimension($col)->setWidth($w);
            }
            $ws->getColumnDimension('I')->setWidth(2);
            $ws->getStyle("I1:I{$dataRow}")->applyFromArray([
                'fill' => ['fillType'=>Fill::FILL_SOLID,'startColor'=>['rgb'=>'050a10']],
            ]);
            $ws->getRowDimension(1)->setRowHeight(22);
            $ws->getRowDimension(5)->setRowHeight(22);
        }

        $spreadsheet->setActiveSheetIndex(0);

        $filename = 'Leasing_Loan_Report_' . preg_replace('/[^a-z0-9]/i','_',$study->name) . '_' . date('Ymd') . '.xlsx';
        $writer   = new Xlsx($spreadsheet);

        return response()->streamDownload(
            fn() => $writer->save('php://output'),
            $filename,
            [
                'Content-Type'  => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'Cache-Control' => 'max-age=0',
            ]
        );
    }
}