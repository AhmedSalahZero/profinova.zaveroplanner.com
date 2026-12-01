<?php

namespace App\Http\Controllers;

use App\Support\StudyPeriod;
use App\Support\OperationStart;
use App\Support\MonthlySeries;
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

class IjaraProjectionController extends Controller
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

        $rows = DB::table('ijara_projection_rows')
            ->where('study_id', $studyId)
            ->orderBy('row_order')
            ->get()
            ->map(fn($r) => [
                'id'                        => $r->id,
                'property_type'             => $r->property_type,
                'loan_nature'               => $r->loan_nature,
                'loan_type'                 => $r->loan_type,
                'installment_interval'      => $r->installment_interval,
                'tenor_months'              => (int)   $r->tenor_months,
                'grace_months'              => (int)   $r->grace_months,
                'spread_rate'               => (float) $r->spread_rate,
                'installment_interval_step' => $r->installment_interval_step,
                'step_pct'                  => (float) $r->step_pct,
                'portfolio_by_year'         => json_decode($r->portfolio_by_year   ?? '[]', true) ?? [],
                'admin_fee_monthly'         => json_decode($r->admin_fee_monthly    ?? '[]', true) ?? [],
                'ecl_rate_monthly'          => json_decode($r->ecl_rate_monthly     ?? '[]', true) ?? [],
                'funding_equity_pct'        => json_decode($r->funding_equity_pct   ?? '[]', true) ?? [],
                'funding_equity_rate'       => json_decode($r->funding_equity_rate  ?? '[]', true) ?? [],
                'funding_loans_pct'         => json_decode($r->funding_loans_pct    ?? '[]', true) ?? [],
                'funding_loans_rate'        => json_decode($r->funding_loans_rate   ?? '[]', true) ?? [],
                'is_calculated'             => (bool)  $r->is_calculated,
                'row_order'                 => (int)   $r->row_order,
            ])
            ->values()
            ->toArray();

        $results = DB::table('ijara_projection_results')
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
                'equity_funding_cost'   => (float)($r->equity_funding_cost ?? 0),
                'debt_funding_cost'     => (float)($r->debt_funding_cost   ?? 0),
                'active_contracts'      => (int)   $r->active_contracts,
            ])
            ->values()
            ->toArray();

        return Inertia::render('FinancialStudies/Sales/IjaraProjection', [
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
            'gaMarginIjara'    => $ga['margin_ijara_mortgage'] ?? array_fill(0, $totalMonths, 2),
            'cbeCorridor'      => $ga['cbe_corridor']          ?? array_fill(0, $totalMonths, 22),
            'cbeChanges'       => $ga['cbe_changes']           ?? array_fill(0, $totalMonths, 0),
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

        DB::table('ijara_projection_rows')->where('study_id', $studyId)->delete();
        if ($rows === []) {
            // no row lends any more: the last calculation goes with them, or the statements keep reading it, and a sale of
            // Ijara loans sells nothing (as consumer finance)
            DB::table('ijara_projection_results')->where('study_id', $studyId)->delete();
            SecuritizationCalculator::recalculateForStudy((int) $studyId, 'ijara_mortgage');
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
            $fundingEquityRate = array_values(array_slice(
                array_pad((array)($row['funding_equity_rate'] ?? []), $totalMonths, 12),
                0, $totalMonths
            ));
            $fundingLoansPct = array_values(array_slice(
                array_pad((array)($row['funding_loans_pct'] ?? []), $totalMonths, 80),
                0, $totalMonths
            ));
            $fundingLoansRate = array_values(array_slice(
                array_pad((array)($row['funding_loans_rate'] ?? []), $totalMonths, 22),
                0, $totalMonths
            ));

            DB::table('ijara_projection_rows')->insert([
                'study_id'                  => $studyId,
                'row_order'                 => $i,
                'property_type'             => $row['property_type']             ?? 'Residential',
                'loan_nature'               => $row['loan_nature']               ?? 'fixed_at_end',
                'loan_type'                 => $row['loan_type']                 ?? 'normal',
                'installment_interval'      => $row['installment_interval']      ?? 'monthly',
                'tenor_months'              => (int)($row['tenor_months']        ?? 120),
                'grace_months'              => (int)($row['grace_months']        ?? 0),
                'spread_rate'               => (float)($row['spread_rate']       ?? 2),
                'installment_interval_step' => $row['installment_interval_step'] ?? 'annual',
                'step_pct'                  => (float)($row['step_pct']          ?? 0),
                'portfolio_by_year'         => json_encode($monthlyAmounts),
                'admin_fee_monthly'         => json_encode($adminFeeMonthly),
                'ecl_rate_monthly'          => json_encode($eclRateMonthly),
                'funding_equity_pct'        => json_encode($fundingEquityPct),
                'funding_equity_rate'       => json_encode($fundingEquityRate),
                'funding_loans_pct'         => json_encode($fundingLoansPct),
                'funding_loans_rate'        => json_encode($fundingLoansRate),
                'is_calculated'             => false,
                'created_at'                => now(),
                'updated_at'                => now(),
            ]);
        }

        StudySectionStatus::markSaved((int) $studyId, 'ijara_mortgage');

        return back()->with('flash_success', 'Ijara rows saved successfully.');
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
        $cbeRates    = $this->buildCbeRates($ga, $totalMonths);
        $marginArr   = $ga['margin_ijara_mortgage'] ?? array_fill(0, $totalMonths, 2);

        $rows = DB::table('ijara_projection_rows')
            ->where('study_id', $studyId)
            ->orderBy('row_order')
            ->get();

        if ($rows->isEmpty()) {
            // nothing to lend: the results of the last calculation go too, and a sale of Ijara loans sells nothing
            DB::table('ijara_projection_results')->where('study_id', $studyId)->delete();
            SecuritizationCalculator::recalculateForStudy((int) $studyId, 'ijara_mortgage');
            return back()->withErrors(['rows' => 'No Ijara rows found. Please save rows first.']);
        }

        $agg = [];
        for ($m = 0; $m < $totalMonths; $m++) {
            $agg[$m] = [
                'date'                  => $startDate->copy()->addMonths($m)->format('Y-m-01'),
                'interest_income'       => 0.0,  // cash interest — payment rows only
                'accrued_revenue'       => 0.0,  // interest earned not yet cash — accrual rows only (BS asset)
                'admin_fee_income'      => 0.0,
                'principal_collected'   => 0.0,
                'outstanding_portfolio' => 0.0,
                'new_disbursements'     => 0.0,
                'ecl_balance'           => 0.0,
                'ecl_provision'         => 0.0,
                'active_contracts'      => 0,
                'equity_funding_cost'   => 0.0,
                'debt_funding_cost'     => 0.0,  // bank interest cash paid — payment rows only
                'accrued_expense'       => 0.0,  // bank interest accrued not yet paid (BS liability)
                'bs_accrued_revenue'    => 0.0,  // running BS balance: unearned client interest (summed across all loans)
                'bs_accrued_expense'    => 0.0,  // running BS balance: unpaid bank interest (summed across all loans)
                'bank_principal_repaid'     => 0.0,  // principal repaid to the bank, from the bank loan schedule
                'bank_interest_capitalised' => 0.0,  // bank interest added to the bank loan during a capitalised grace
            ];
        }

        foreach ($rows as $row) {
            $portfolioByYear = OperationStart::ignoreBefore(json_decode($row->portfolio_by_year  ?? '[]', true) ?? [], OperationStart::index($study)); // an amount stored before the operation start (it was moved later) lends nothing
            $adminFeeMonthly   = json_decode($row->admin_fee_monthly   ?? '[]', true) ?? [];
            $eclRateMonthly    = json_decode($row->ecl_rate_monthly    ?? '[]', true) ?? [];
            $fundingEquityPct  = json_decode($row->funding_equity_pct  ?? '[]', true) ?? [];
            $fundingEquityRate = json_decode($row->funding_equity_rate ?? '[]', true) ?? [];
            $fundingLoansPct   = json_decode($row->funding_loans_pct   ?? '[]', true) ?? [];
            $fundingLoansRate  = json_decode($row->funding_loans_rate  ?? '[]', true) ?? [];

            $paymentTiming = ($row->loan_nature === 'fixed_at_beginning') ? 'begin' : 'end';

            for ($disbMonth = 0; $disbMonth < $totalMonths; $disbMonth++) {
                $principal = (float)($portfolioByYear[$disbMonth] ?? 0);
                if ($principal <= 0) continue;

                $cbeNet     = $cbeRates[$disbMonth] ?? 0.22;
                $margin     = (float)$row->spread_rate / 100;
                $annualRate = $cbeNet + $margin;

                $corridorChanges = [];
                $prev = null;
                for ($m = $disbMonth; $m < $totalMonths; $m++) {
                    $r = $cbeRates[$m];
                    if ($r !== $prev) {
                        $corridorChanges[] = [
                            'date'          => $startDate->copy()->addMonths($m)->format('Y-m-d'),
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
                    \Log::error("IjaraCalc EXCEPTION row#{$row->id} disbMonth#{$disbMonth}: " . $e->getMessage());
                    continue;
                }

                // Per-loan BS accrual running balances.
                // Each loan tracked independently — one loan's payment month does not
                // affect another loan's accumulated balance.
                // Formula: balance = prev + slice - cash_payment (resets to 0 on payment months)
                // Per-loan BS accrual running balances — mirrors Leasing exactly.
                // Each loan tracked independently.
                $loanBsRev          = 0.0;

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
                    $opening       = (float)($schedRow['opening_balance'] ?? 0);
                    $closing       = (float)($schedRow['closing_balance'] ?? 0);

                    $eclPct    = (float)($eclRateMonthly[$studyMonth]   ?? 1)  / 100;
                    $equityPct = (float)($fundingEquityPct[$studyMonth]  ?? 20) / 100;
                    $equityRate= (float)($fundingEquityRate[$studyMonth] ?? 12) / 100;
                    $loansPct  = (float)($fundingLoansPct[$studyMonth]   ?? 80) / 100;
                    $loansRate = (float)($fundingLoansRate[$studyMonth]  ?? 22) / 100;

                    if ($rowType === 'accrual') {
                        // ── Accrual month ──────────────────────────────────────────────────
                        $accruedInt   = (float)($schedRow['monthly_interest'] ?? 0);

                        $agg[$studyMonth]['accrued_revenue']     += $accruedInt;
                        $agg[$studyMonth]['equity_funding_cost'] += $opening * $equityPct * $equityRate / 12;

                        // BS running balance — accrual month: accumulate the client slice
                        // (the bank side is taken from the bank loan schedule after this loop)
                        $loanBsRev += $accruedInt;
                        $agg[$studyMonth]['bs_accrued_revenue'] += $loanBsRev;

                        $agg[$studyMonth]['outstanding_portfolio'] += $closing;
                        $agg[$studyMonth]['ecl_balance']           += $closing * $eclPct;
                        $agg[$studyMonth]['active_contracts']      += 1;

                    } else {
                        // ── Payment month — mirrors Leasing isExpanded branch exactly ──────
                        //   Revenue:  interest_income  = full cash collected       ← CF
                        //             accrued_revenue  = current month P&L slice   ← P&L
                        //   Expense:  debt_funding_cost = full bank cash paid       ← CF
                        //             accrued_expense   = current month P&L slice   ← P&L
                        //   BS:       prev + currentSlice - fullCash = 0 (resets)
                        $fullCash     = (float)($schedRow['interest_payment'] ?? 0) + (float)($schedRow['interest'] ?? 0);
                        $currentSlice = (float)($schedRow['monthly_interest'] ?? 0);

                        $agg[$studyMonth]['interest_income']       += $fullCash;
                        $agg[$studyMonth]['accrued_revenue']       += $currentSlice;
                        $agg[$studyMonth]['principal_collected']   += $principalPaid;
                        $agg[$studyMonth]['outstanding_portfolio'] += $closing;
                        $agg[$studyMonth]['ecl_balance']           += $closing * $eclPct;
                        $agg[$studyMonth]['active_contracts']      += 1;

                        $agg[$studyMonth]['equity_funding_cost'] += $opening * $equityPct * $equityRate / 12;

                        // BS running balance — payment month resets to 0 exactly.
                        if ($paymentTiming === 'begin') {
                            // Paid at the beginning (round 2, as Vero): the period's interest is settled — paid, or added
                            // to the loan in a capitalised grace — in its first month and earned over its months, so the
                            // balance is negative (collected in advance) until the period ends, then 0.
                            $isCapRow  = !empty($schedRow['is_grace']) && (float)($schedRow['installment'] ?? 0) == 0.0;
                            $loanBsRev = $loanBsRev + $currentSlice - ($isCapRow ? $closing - $opening : $fullCash);
                        } else {
                            $loanBsRev = max(0.0, $loanBsRev + $currentSlice - $fullCash);
                        }
                        $agg[$studyMonth]['bs_accrued_revenue'] += $loanBsRev;
                    }
                }

                // ── Bank loan behind this cohort (same rule as Leasing) ────────────────
                // Bank interest (Income Statement, Cash Flow, balance sheet accrual) comes from the SAME
                // bank loan schedule the Loan Report shows: the bank's share of the disbursement, at
                // CBE + the bank lending margin (General Assumptions → Ijara bank lending margin),
                // with the same term, type and payment timing as the client loan.
                $bankPrincipal = round($principal * ((float)($fundingLoansPct[$disbMonth] ?? 80) / 100), 2);
                if ($bankPrincipal > 0) {
                    $bankMargin = ((float)($marginArr[$disbMonth] ?? 2)) / 100;
                    $bankParams = array_merge($params, [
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
                        \Log::error("IjaraCalc BANK EXCEPTION row#{$row->id} disbMonth#{$disbMonth}: " . $e->getMessage());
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
                                    $agg[$bankMonth]['debt_funding_cost'] += $settledBank;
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
                                $agg[$bankMonth]['debt_funding_cost'] += $bankCash;
                                $bankBsExp = max(0.0, $bankBsExp - $bankCash);
                            }
                        }
                        $agg[$bankMonth]['bs_accrued_expense'] += $bankBsExp;
                    }
                }
            }
        }

        // ── IFRS 9 ECL second pass ────────────────────────────────────────────
        $prevEclBalance = 0.0;
        for ($m = 0; $m < $totalMonths; $m++) {
            $agg[$m]['ecl_provision'] = round($agg[$m]['ecl_balance'] - $prevEclBalance, 2);
            $prevEclBalance           = $agg[$m]['ecl_balance'];
        }

        // ── Persist ───────────────────────────────────────────────────────────
        DB::table('ijara_projection_results')->where('study_id', $studyId)->delete();

        foreach ($agg as $bucket) {
            DB::table('ijara_projection_results')->insert([
                'study_id'              => $studyId,
                'month'                 => $bucket['date'],
                'interest_income'       => round($bucket['interest_income'],       4),
                'accrued_revenue'       => round($bucket['accrued_revenue'],        4),
                'admin_fee_income'      => round($bucket['admin_fee_income'],       4),
                'principal_collected'   => round($bucket['principal_collected'],    4),
                'outstanding_portfolio' => round($bucket['outstanding_portfolio'],  4),
                'new_disbursements'     => round($bucket['new_disbursements'],      4),
                'ecl_provision'         => round($bucket['ecl_provision'],          4),
                'active_contracts'      => $bucket['active_contracts'],
                'equity_funding_cost'   => round($bucket['equity_funding_cost'],    4),
                'debt_funding_cost'     => round($bucket['debt_funding_cost'],      4),
                'accrued_expense'       => round($bucket['accrued_expense'],        4),
                'bs_accrued_revenue'    => round($bucket['bs_accrued_revenue'],     4),
                'bs_accrued_expense'    => round($bucket['bs_accrued_expense'],     4),
                'bank_principal_repaid'     => round($bucket['bank_principal_repaid'],     2),
                'bank_interest_capitalised' => round($bucket['bank_interest_capitalised'], 2),
                'created_at'            => now(),
                'updated_at'            => now(),
            ]);
        }

        DB::table('ijara_projection_rows')
            ->where('study_id', $studyId)
            ->update(['is_calculated' => true, 'updated_at' => now()]);

        StudySectionStatus::markCalculated((int) $studyId, 'ijara_mortgage');

        // Auto-update securitization if this study uses it and has ijara configs
        SecuritizationCalculator::recalculateForStudy((int) $studyId, 'ijara_mortgage');

        return back()->with('flash_success', 'Ijara Mortgage projection calculated successfully.');
    }

    // ══════════════════════════════════════════════════════════════════════════
    //  DISBURSEMENTS API (GET — JSON, used by Expenses form)
    // ══════════════════════════════════════════════════════════════════════════

    public function disbursementsApi($companyId, $studyId)
    {
        [$company, $study] = $this->resolveStudy($companyId, $studyId);

        $totalMonths = StudyPeriod::months($study);   // to December of the last year (round 3, as Vero)
        $startDate   = Carbon::parse($study->study_start_date)->startOfMonth();

        $rows = DB::table('ijara_projection_results')
            ->where('study_id', $studyId)
            ->orderBy('month')
            ->get(['month', 'new_disbursements', 'outstanding_portfolio', 'interest_income']);

        $disbursements = array_fill(0, $totalMonths, 0.0);
        $portfolio     = array_fill(0, $totalMonths, 0.0);
        $interest      = array_fill(0, $totalMonths, 0.0);

        foreach ($rows as $row) {
            $mi = (int) $startDate->diffInMonths(Carbon::parse($row->month)->startOfMonth(), false);
            if ($mi >= 0 && $mi < $totalMonths) {
                $disbursements[$mi] = (float) $row->new_disbursements;
                $portfolio[$mi]     = (float) $row->outstanding_portfolio;
                $interest[$mi]      = (float) $row->interest_income;
            }
        }

        return response()->json([
            'study_id'         => (int) $studyId,
            'total_months'     => $totalMonths,
            'study_start_date' => $study->study_start_date,
            'ijara'            => $disbursements,
            'ijara_portfolio'  => $portfolio,
            'ijara_interest'   => $interest,
        ]);
    }

    // ══════════════════════════════════════════════════════════════════════════
    //  LOAN REPORT — JSON API (GET)
    // ══════════════════════════════════════════════════════════════════════════

    public function loanReport($companyId, $studyId)
    {
        [$company, $study] = $this->resolveStudy($companyId, $studyId);

        $ga          = $this->getGA($study);
        $durationYrs = (int)($study->duration_years ?? 1);
        $totalMonths = StudyPeriod::months($study);   // to December of the last year (round 3, as Vero)
        $startDate   = Carbon::parse($study->study_start_date)->startOfMonth();
        $cbeRates    = $this->buildCbeRates($ga, $totalMonths);
        $marginArr   = $ga['margin_ijara_mortgage'] ?? array_fill(0, $totalMonths, 2);

        $rows = DB::table('ijara_projection_rows')
            ->where('study_id', $studyId)
            ->orderBy('row_order')
            ->get();

        $loans = [];

        foreach ($rows as $row) {
            $portfolioByYear = OperationStart::ignoreBefore(json_decode($row->portfolio_by_year  ?? '[]', true) ?? [], OperationStart::index($study)); // an amount stored before the operation start (it was moved later) lends nothing
            $fundingEquityPct = json_decode($row->funding_equity_pct ?? '[]', true) ?? [];
            $fundingLoansPct  = json_decode($row->funding_loans_pct  ?? '[]', true) ?? [];
            $paymentTiming    = ($row->loan_nature === 'fixed_at_beginning') ? 'begin' : 'end';

            for ($disbMonth = 0; $disbMonth < $totalMonths; $disbMonth++) {
                $principal = (float)($portfolioByYear[$disbMonth] ?? 0);
                if ($principal <= 0) continue;

                $cbeNet        = $cbeRates[$disbMonth] ?? 0.22;
                $margin        = (float)$row->spread_rate / 100;
                $annualRate    = $cbeNet + $margin;
                $bankLoansPct  = (float)($fundingLoansPct[$disbMonth]  ?? 80) / 100;
                $bankPrincipal = round($principal * $bankLoansPct, 2);
                $bankMargin    = (float)($marginArr[$disbMonth] ?? 2) / 100;
                $bankRate      = $cbeNet + $bankMargin;

                $corridorChanges = [];
                $prev = null;
                for ($m = $disbMonth; $m < $totalMonths; $m++) {
                    $r = $cbeRates[$m];
                    if ($r !== $prev) {
                        $corridorChanges[] = [
                            'date'          => $startDate->copy()->addMonths($m)->format('Y-m-d'),
                            'corridor_rate' => $r,
                            'margin'        => $margin,
                        ];
                        $prev = $r;
                    }
                }

                $bankCorridorChanges = [];
                $prev = null;
                for ($m = $disbMonth; $m < $totalMonths; $m++) {
                    $r = $cbeRates[$m];
                    if ($r !== $prev) {
                        $bankCorridorChanges[] = [
                            'date'          => $startDate->copy()->addMonths($m)->format('Y-m-d'),
                            'corridor_rate' => $r,
                            'margin'        => $bankMargin,
                        ];
                        $prev = $r;
                    }
                }

                $disbDate = $startDate->copy()->addMonths($disbMonth)->startOfMonth();

                $clientParams = [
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

                $bankParams = array_merge($clientParams, [
                    'principal'        => $bankPrincipal,
                    'annual_rate'      => $bankRate,
                    'corridor_changes' => $bankCorridorChanges,
                    'margin'           => $bankMargin,
                ]);

                try {
                    $clientResult = LoanEngine::generate($clientParams);
                    $bankResult   = ($bankPrincipal > 0)
                        ? LoanEngine::generate($bankParams)
                        : ['schedule' => [], 'summary' => []];
                } catch (\Throwable $e) {
                    \Log::error("IjaraLoanReport EXCEPTION row#{$row->id} disbMonth#{$disbMonth}: " . $e->getMessage());
                    continue;
                }

                $loans[] = [
                    'property_type'      => $row->property_type,
                    'loan_nature'        => $row->loan_nature,
                    'loan_type'          => $row->loan_type,
                    'installment_interval' => $row->installment_interval,
                    'tenor_months'       => (int) $row->tenor_months,
                    'grace_months'       => (int) $row->grace_months,
                    'disb_month_label'   => $disbDate->format('M Y'),
                    'client_principal'   => $principal,
                    'client_rate_pct'    => $annualRate * 100,
                    'client_cbe_pct'     => $cbeNet * 100,
                    'client_spread_pct'  => $margin * 100,
                    'client_summary'     => $clientResult['summary']  ?? [],
                    'client_schedule'    => $clientResult['schedule'] ?? [],
                    'bank_loans_pct'     => $bankLoansPct * 100,
                    'bank_principal'     => $bankPrincipal,
                    'bank_rate_pct'      => $bankRate * 100,
                    'bank_margin_pct'    => $bankMargin * 100,
                    'bank_summary'       => $bankResult['summary']    ?? [],
                    'bank_schedule'      => $bankResult['schedule']   ?? [],
                ];
            }
        }

        return response()->json(['loans' => $loans]);
    }

    // ══════════════════════════════════════════════════════════════════════════
    //  LOAN REPORT EXCEL EXPORT (GET)
    // ══════════════════════════════════════════════════════════════════════════

    public function loanExport($companyId, $studyId)
    {
        $reportResponse = $this->loanReport($companyId, $studyId);
        $reportData     = json_decode($reportResponse->getContent(), true);
        $loans          = $reportData['loans'] ?? [];

        [$company, $study] = $this->resolveStudy($companyId, $studyId);

        $spreadsheet = new Spreadsheet();
        $spreadsheet->removeSheetByIndex(0);

        $NAVY     = '0B1120';
        $WHITE    = 'FFFFFF';
        $HDR_BG   = '1e3a5f';
        $HDR_BANK = '0f3a2a';
        $SCHED_C  = '0b1323';
        $SCHED_B  = '08101c';

        // ── Summary sheet ─────────────────────────────────────────────────────
        $summary = $spreadsheet->createSheet();
        $summary->setTitle('Summary');
        $summary->setCellValue('A1', 'Ijara Mortgage Loan Report — ' . $study->name);
        $summary->setCellValue('A2', 'Generated: ' . now()->format('d M Y H:i'));

        $sumHeaders = ['A'=>'Property Type','B'=>'Disb. Month','C'=>'Tenor','D'=>'Grace',
                       'E'=>'Client Principal','F'=>'Client Rate %','G'=>'Total Interest','H'=>'Total Paid',
                       'I'=>'Bank %','J'=>'Bank Principal','K'=>'Bank Rate %','L'=>'Bank Interest'];
        foreach ($sumHeaders as $col => $hdr) {
            $summary->setCellValue("{$col}4", $hdr);
        }
        $summary->getStyle('A4:L4')->applyFromArray([
            'font'      => ['bold'=>true,'size'=>9,'color'=>['rgb'=>$WHITE]],
            'fill'      => ['fillType'=>Fill::FILL_SOLID,'startColor'=>['rgb'=>$HDR_BG]],
            'alignment' => ['horizontal'=>Alignment::HORIZONTAL_CENTER],
        ]);

        $sr = 5;
        foreach ($loans as $li => $loan) {
            $clientSched = $loan['client_schedule'];
            $isExpanded  = in_array($loan['installment_interval'], ['quarterly', 'semi_annual']);
            $cs = $loan['client_summary'] ?? [];
            $bs = $loan['bank_summary']   ?? [];

            $summary->setCellValue("A{$sr}", $loan['property_type']);
            $summary->setCellValue("B{$sr}", $loan['disb_month_label']);
            $summary->setCellValue("C{$sr}", $loan['tenor_months'] . 'm');
            $summary->setCellValue("D{$sr}", $loan['grace_months'] > 0 ? $loan['grace_months'] . 'm' : '—');
            $summary->setCellValue("E{$sr}", $loan['client_principal']);
            $summary->setCellValue("F{$sr}", number_format($loan['client_rate_pct'], 2) . '%');
            $summary->setCellValue("G{$sr}", $cs['total_interest'] ?? 0);
            $summary->setCellValue("H{$sr}", $cs['total_paid']     ?? 0);
            $summary->setCellValue("I{$sr}", number_format($loan['bank_loans_pct'], 0) . '%');
            $summary->setCellValue("J{$sr}", $loan['bank_principal']);
            $summary->setCellValue("K{$sr}", number_format($loan['bank_rate_pct'], 2) . '%');
            $summary->setCellValue("L{$sr}", $bs['total_interest'] ?? 0);
            foreach (['E','G','H','J','L'] as $col) {
                $summary->getStyle("{$col}{$sr}")->getNumberFormat()->setFormatCode('#,##0.00');
            }
            $bg = $li % 2 === 0 ? $SCHED_C : $SCHED_B;
            $summary->getStyle("A{$sr}:L{$sr}")->applyFromArray([
                'fill' => ['fillType'=>Fill::FILL_SOLID,'startColor'=>['rgb'=>$bg]],
                'font' => ['color'=>['rgb'=>'cbd5e1'],'size'=>8],
            ]);
            $sr++;

            // ── Individual loan sheet ─────────────────────────────────────────
            $sheetTitle = substr(preg_replace('/[^a-z0-9]/i','_',$loan['property_type']),0,20) . '_' . ($li + 1);
            $ws = $spreadsheet->createSheet();
            $ws->setTitle($sheetTitle);

            $ws->setCellValue('A1', 'Ijara Mortgage — ' . $loan['property_type']);
            $ws->setCellValue('A2', 'Disbursement: ' . $loan['disb_month_label']
                . ' | Tenor: ' . $loan['tenor_months'] . 'm'
                . ' | Grace: ' . ($loan['grace_months'] > 0 ? $loan['grace_months'] . 'm' : 'None')
                . ' | Client Rate: ' . number_format($loan['client_rate_pct'],2) . '%'
                . ' | Bank Rate: '   . number_format($loan['bank_rate_pct'],2)   . '%');
            $ws->setCellValue('A3', 'Client Loan (Company → Property Owner / Seller)');
            $ws->setCellValue('J3', 'Bank Loan (Bank → Company)');

            $ws->getStyle('A1')->applyFromArray(['font'=>['bold'=>true,'size'=>11,'color'=>['rgb'=>'93c5fd']]]);
            $ws->getStyle('A2')->applyFromArray(['font'=>['size'=>9,'color'=>['rgb'=>'64748b']]]);
            $ws->getStyle('A3')->applyFromArray(['font'=>['bold'=>true,'size'=>9,'color'=>['rgb'=>'93c5fd']]]);
            $ws->getStyle('J3')->applyFromArray(['font'=>['bold'=>true,'size'=>9,'color'=>['rgb'=>'6ee7b7']]]);
            $ws->getStyle('A1:R3')->applyFromArray([
                'fill' => ['fillType'=>Fill::FILL_SOLID,'startColor'=>['rgb'=>$NAVY]],
            ]);

            if ($isExpanded) {
                $clientCols = ['A'=>'Period','B'=>'Date','C'=>'Days','D'=>'Opening Bal',
                               'E'=>'Accrued Int','F'=>'Int Payment','G'=>'Installment',
                               'H'=>'Principal','I'=>'Closing Bal'];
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
                'fill'      => ['fillType'=>Fill::FILL_SOLID,'startColor'=>['rgb'=>$HDR_BG]],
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

                $rowBgC = $isDisb ? '1a2c1a' : ($isGrace ? '2D2A1A' : ($isLast ? '1A2D1F' : ($idx%2===0 ? $SCHED_C : '0e1520')));
                $rowBgB = $isDisb ? '0d1f0d' : ($isGrace ? '2A2010' : ($isLast ? '0d1f0d' : ($idx%2===0 ? $SCHED_B : '0a140e')));

                if ($c) {
                    $ws->setCellValue("A{$dataRow}", $c['period']       ?? '');
                    $ws->setCellValue("B{$dataRow}", $c['date'] ?? ($c['period_end'] ?? ''));
                    $ws->setCellValue("C{$dataRow}", $c['days']         ?? '');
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
                    $ws->setCellValue("J{$dataRow}", $b['period']       ?? '');
                    $ws->setCellValue("K{$dataRow}", $b['date'] ?? ($b['period_end'] ?? ''));
                    $ws->setCellValue("L{$dataRow}", $b['days']         ?? '');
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

        $filename = 'Ijara_Loan_Report_' . preg_replace('/[^a-z0-9]/i','_',$study->name) . '_' . date('Ymd') . '.xlsx';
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