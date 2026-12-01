<?php

namespace App\Http\Controllers;

use App\Support\StudyPeriod;
use App\Support\OperationStart;
use App\Support\MonthlySeries;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Carbon\Carbon;
use App\Services\StudySectionStatus;
use App\Services\SecuritizationCalculator;
use App\Services\LoanEngine;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;

class PortfolioMortgageController extends Controller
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

    /**
     * Net CBE rate per month as decimal (corridor + changes) / 100
     */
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

    /**
     * Actual days in a calendar month given a Carbon start-of-month date.
     */
    private function daysInMonth(Carbon $startDate, int $monthOffset): int
    {
        return (int) $startDate->copy()->addMonths($monthOffset)->daysInMonth;
    }

    // ══════════════════════════════════════════════════════════════════════════
    //  INDEX (GET)
    // ══════════════════════════════════════════════════════════════════════════

    public function index($companyId, $studyId)
    {
        [$company, $study] = $this->resolveStudy($companyId, $studyId);

        $revenueStreams  = json_decode($study->products   ?? '[]', true) ?? [];
        $sectionStatuses = StudySectionStatus::forStudy((int) $studyId);
        $totalMonths     = StudyPeriod::months($study);   // to December of the last year (round 3, as Vero)
        $ga              = $this->getGA($study);

        // ── Saved rows ────────────────────────────────────────────────────────
        $rows = DB::table('portfolio_mortgage_projection_rows')
            ->where('study_id', $studyId)
            ->orderBy('row_order')
            ->get()
            ->map(fn($r) => [
                'id'                 => $r->id,
                'portfolio_name'     => $r->portfolio_name,
                'total_face_value'   => (float) $r->total_face_value,
                'tenor_months'       => (int)   $r->tenor_months,
                'spread_rate'        => (float) $r->spread_rate,
                'purchase_month'     => (int)   $r->purchase_month,
                'admin_fee_monthly'  => json_decode($r->admin_fee_monthly  ?? '[]', true) ?? [],
                'ecl_rate_monthly'   => json_decode($r->ecl_rate_monthly   ?? '[]', true) ?? [],
                'funding_equity_pct' => json_decode($r->funding_equity_pct ?? '[]', true) ?? [],
                'funding_loans_pct'  => json_decode($r->funding_loans_pct  ?? '[]', true) ?? [],
                'funding_loans_rate' => json_decode($r->funding_loans_rate  ?? '[]', true) ?? [],
                'is_calculated'      => (bool)  $r->is_calculated,
                'row_order'          => (int)   $r->row_order,
            ])
            ->values()
            ->toArray();

        // ── Saved results ─────────────────────────────────────────────────────
        $results = DB::table('portfolio_mortgage_projection_results')
            ->where('study_id', $studyId)
            ->orderBy('month')
            ->get()
            ->map(fn($r) => [
                'month'                    => $r->month,
                'new_face_value'           => (float) $r->new_face_value,
                'new_disbursements'        => (float) $r->new_disbursements,
                'outstanding_portfolio'    => (float) $r->outstanding_portfolio,
                'discount_fee_recognised'  => (float) $r->discount_fee_recognised,
                'accrued_revenue'          => (float) $r->accrued_revenue,
                'accrued_expense'          => (float) $r->accrued_expense,
                'admin_fee_income'         => (float) $r->admin_fee_income,
                'ecl_provision'            => (float) $r->ecl_provision,
                'deferred_revenue'         => (float) $r->deferred_revenue,
                'bank_interest_expense'    => (float) $r->bank_interest_expense,
                'active_contracts'         => (int)   $r->active_contracts,
            ])
            ->values()
            ->toArray();

        $cbeCorridor   = $ga['cbe_corridor']             ?? array_fill(0, $totalMonths, 22);
        $cbeChanges    = $ga['cbe_changes']               ?? array_fill(0, $totalMonths, 0);
        $gaMarginPM    = $ga['margin_portfolio_mortgage'] ?? array_fill(0, $totalMonths, 2);

        return Inertia::render('FinancialStudies/Sales/PortfolioMortgageProjection', [
            'company'         => ['id' => $company->id, 'name' => $company->name],
            'study'           => [
                'id'               => $study->id,
                'operation_start_index' => OperationStart::index($study),   // the page locks the months before it (round 2)
                'total_months' => StudyPeriod::months($study),   // to December of the last year (round 3, as Vero)
                'name'             => $study->name,
                'duration_years'   => (int)($study->duration_years ?? 1),
                'study_start_date' => $study->study_start_date,
                'study_currency'   => $study->study_currency ?? 'EGP',
            ],
            'revenueStreams'   => $revenueStreams,
            'sectionStatuses' => $sectionStatuses,
            'savedRows'        => $rows,
            'savedResults'     => $results,
            'cbeCorridor'      => array_values((array) $cbeCorridor),
            'cbeChanges'       => array_values((array) $cbeChanges),
            'gaMarginPM'       => array_values((array) $gaMarginPM),
        ]);
    }

    // ══════════════════════════════════════════════════════════════════════════
    //  SAVE (POST)
    // ══════════════════════════════════════════════════════════════════════════

    public function save(Request $request, $companyId, $studyId)
    {
        [$company, $study] = $this->resolveStudy($companyId, $studyId);

        $inRows      = $request->input('rows', []);

        // Nothing is bought before the operation start (round 2, as Vero's pages, which show the operation months only):
        // the page offers the operation months only; this is the server's check.
        OperationStart::rejectMonthBefore($study, $inRows, 'purchase_month', 'total_face_value', 'portfolio purchase');
        $durationYrs = (int)($study->duration_years ?? 1);
        $totalMonths = StudyPeriod::months($study);   // to December of the last year (round 3, as Vero)

        DB::table('portfolio_mortgage_projection_rows')
            ->where('study_id', $studyId)
            ->delete();
        if ($inRows === []) {
            // no portfolio is bought any more: the last calculation goes with them, or the statements keep reading it, and
            // a sale of the cheques sells nothing (as consumer finance)
            DB::table('portfolio_mortgage_projection_results')->where('study_id', $studyId)->delete();
            SecuritizationCalculator::recalculateForStudy((int) $studyId, 'portfolio_mortgage');
        }

        foreach ($inRows as $order => $r) {

            $adminFeeMonthly = array_slice((array)($r['admin_fee_monthly'] ?? []), 0, $totalMonths);
            while (count($adminFeeMonthly) < $totalMonths) $adminFeeMonthly[] = 1;

            $eclRateMonthly = array_slice((array)($r['ecl_rate_monthly'] ?? []), 0, $totalMonths);
            while (count($eclRateMonthly) < $totalMonths) $eclRateMonthly[] = 1;

            $fundingEquityPct = array_slice((array)($r['funding_equity_pct'] ?? []), 0, $totalMonths);
            while (count($fundingEquityPct) < $totalMonths) $fundingEquityPct[] = 20;

            $fundingLoansPct = array_slice((array)($r['funding_loans_pct'] ?? []), 0, $totalMonths);
            while (count($fundingLoansPct) < $totalMonths) $fundingLoansPct[] = 80;

            $fundingLoansRate = array_slice((array)($r['funding_loans_rate'] ?? []), 0, $totalMonths);
            while (count($fundingLoansRate) < $totalMonths) $fundingLoansRate[] = 22;

            DB::table('portfolio_mortgage_projection_rows')->insert([
                'study_id'           => $studyId,
                'row_order'          => $order,
                'portfolio_name'     => $r['portfolio_name']   ?? 'Portfolio ' . ($order + 1),
                'total_face_value'   => (float)($r['total_face_value'] ?? 0),
                'tenor_months'       => (int)($r['tenor_months']       ?? 60),
                'spread_rate'        => (float)($r['spread_rate']      ?? 2),
                'purchase_month'     => (int)($r['purchase_month']     ?? 0),
                'admin_fee_monthly'  => json_encode(array_values($adminFeeMonthly)),
                'ecl_rate_monthly'   => json_encode(array_values($eclRateMonthly)),
                'funding_equity_pct' => json_encode(array_values($fundingEquityPct)),
                'funding_loans_pct'  => json_encode(array_values($fundingLoansPct)),
                'funding_loans_rate' => json_encode(array_values($fundingLoansRate)),
                'is_calculated'      => false,
                'created_at'         => now(),
                'updated_at'         => now(),
            ]);
        }

        StudySectionStatus::markSaved((int) $studyId, 'portfolio_mortgage');

        return back()->with('flash_success', 'Portfolio Mortgage rows saved successfully.');
    }

    // ══════════════════════════════════════════════════════════════════════════
    //  CALCULATE (POST)
    //
    //  Portfolio Mortgage — months-based discounting:
    //
    //  The NBFS company buys a portfolio of checks at purchase_month.
    //  Each check = total_face_value / tenor_months  (equal split).
    //  Check i (0-indexed) matures at study month: purchase_month + i + 1
    //  (i.e. first check matures one month after purchase, last at purchase+tenor)
    //
    //  Discounting per check:
    //    daily_rate   = (cbe_at_purchase + spread) / 360
    //    actual_days  = sum of calendar days from purchase_month to maturity_month
    //    net_disb     = face / (1 + daily_rate)^actual_days          ← compound disc.
    //    discount_fee = face - net_disb                              ← Deferred Revenue
    //    monthly_amort= discount_fee / tenor_months                  ← P&L each month
    //
    //  CBE corridor change:
    //    The cheques are bought at a discount fixed on the purchase day, so a later corridor change does not
    //    revalue them: the discount income stays as above, only the bank loan follows the new rate.
    //    (It used to book the change in the open cheques' present value as a gain or a loss in the month of the
    //    change — fix D1, compared with Vero; accrued_revenue, accrued_expense and bs_accrued_expense stay 0.)
    //
    //  Bank funding: overdraft-style on the net disbursed balance outstanding.
    //    interest = opening_balance × bank_rate × days_in_month / 360
    //    opening_balance reduces linearly each month (face value of checks maturing).
    // ══════════════════════════════════════════════════════════════════════════

    public function calculate(Request $request, $companyId, $studyId)
    {
        [$company, $study] = $this->resolveStudy($companyId, $studyId);

        $ga          = $this->getGA($study);
        $durationYrs = (int)($study->duration_years ?? 1);
        $totalMonths = StudyPeriod::months($study);   // to December of the last year (round 3, as Vero)
        $startDate   = Carbon::parse($study->study_start_date)->startOfMonth();

        $cbeRates  = $this->buildCbeRates($ga, $totalMonths);
        $marginArr = $ga['margin_portfolio_mortgage'] ?? array_fill(0, $totalMonths, 2);

        $rows = DB::table('portfolio_mortgage_projection_rows')
            ->where('study_id', $studyId)
            ->orderBy('row_order')
            ->get();

        if ($rows->isEmpty()) {
            // nothing to buy: the results of the last calculation go too, and a sale of the cheques sells nothing
            DB::table('portfolio_mortgage_projection_results')->where('study_id', $studyId)->delete();
            SecuritizationCalculator::recalculateForStudy((int) $studyId, 'portfolio_mortgage');
            return back()->withErrors(['rows' => 'No Portfolio Mortgage rows found. Please save rows first.']);
        }

        // ── Monthly aggregation buckets ───────────────────────────────────────
        $agg = [];
        for ($m = 0; $m < $totalMonths; $m++) {
            $agg[$m] = [
                'date'                    => $startDate->copy()->addMonths($m)->format('Y-m-01'),
                'new_face_value'          => 0.0,
                'new_disbursements'       => 0.0,
                'new_disbursements_bank'  => 0.0,   // what the bank lent with the month's purchases (the loan's opening balance)
                'outstanding_portfolio'   => 0.0,
                'discount_fee_recognised' => 0.0,
                'accrued_revenue'         => 0.0,
                'accrued_expense'         => 0.0,
                'deferred_revenue_added'  => 0.0,
                'admin_fee_income'        => 0.0,
                'ecl_balance'             => 0.0,
                'ecl_provision'           => 0.0,
                'bank_interest_expense'   => 0.0,
                'active_contracts'        => 0,
                'principal_collected'     => 0.0,
                'bank_principal_repaid'   => 0.0,
                'bank_installment'        => 0.0,
                'bank_loan_closing'       => 0.0,
                'bs_accrued_expense'      => 0.0,
            ];
        }

        foreach ($rows as $row) {
            $adminFeeMonthly  = json_decode($row->admin_fee_monthly  ?? '[]', true) ?? [];
            $eclRateMonthly   = json_decode($row->ecl_rate_monthly   ?? '[]', true) ?? [];
            $fundingLoansPct  = json_decode($row->funding_loans_pct  ?? '[]', true) ?? [];
            $fundingLoansRate = json_decode($row->funding_loans_rate  ?? '[]', true) ?? [];

            $totalFaceValue = (float) $row->total_face_value;
            $tenorMonths    = (int)   $row->tenor_months;
            $spreadRate     = (float) $row->spread_rate / 100;
            $purchaseMonth  = (int)   $row->purchase_month;  // 0-based study month index

            if ($totalFaceValue <= 0 || $tenorMonths <= 0) continue;
            // a portfolio stored as bought before the operation start (it was moved later) is ignored
            if ($purchaseMonth < OperationStart::index($study)) continue;

            // Each check = equal slice of the total portfolio
            $checkFaceValue = $totalFaceValue / $tenorMonths;

            // Rate at purchase (locked in — this is the original discount rate)
            $cbeAtPurchase  = $cbeRates[$purchaseMonth] ?? 0.22;
            $clientRateYear = $cbeAtPurchase + $spreadRate;
            // The cheques are monthly, so they are discounted by whole months at the rate ÷ 12, as Vero
            // (PortfolioPresentValue): 100,000 due in 6 months at 24 % → 100,000 ÷ 1.02^6 = 88,797.14.
            // (It used to compound the rate ÷ 360 over the actual days: 100,000 ÷ (1 + 24 %/360)^181 = 88,636.50.)
            $monthlyRate    = $clientRateYear / 12;

            // ── Walk each check in the portfolio (client side) ────────────────
            for ($checkIdx = 0; $checkIdx < $tenorMonths; $checkIdx++) {
                // EVERY cheque of the portfolio is bought and calculated — also the ones that fall due after the
                // study ends. The statements only show what happens inside the study months (the walk below and
                // the collection are limited to the study), so those cheques simply stay open at the end.
                $dueMonth = $purchaseMonth + $checkIdx + 1;

                $lifeMonths   = $checkIdx + 1;
                $netDisb      = $checkFaceValue / pow(1 + $monthlyRate, $lifeMonths);
                $discountFee  = $checkFaceValue - $netDisb;
                $monthlyAmort = $discountFee / $lifeMonths;

                $agg[$purchaseMonth]['new_face_value']         += $checkFaceValue;
                $agg[$purchaseMonth]['new_disbursements']      += $netDisb;
                $agg[$purchaseMonth]['deferred_revenue_added'] += $discountFee;

                $adminFeePct = (float)($adminFeeMonthly[$purchaseMonth] ?? 1) / 100;
                $agg[$purchaseMonth]['admin_fee_income'] += $checkFaceValue * $adminFeePct;

                // The discount is earned in equal parts from the month after the purchase to the due month, as Vero
                // and as the interest of every loan here (bought at the end of the month). It used to start in the
                // purchase month while the bank loan's interest started the month after.
                for ($studyMonth = $purchaseMonth + 1; $studyMonth <= $dueMonth && $studyMonth < $totalMonths; $studyMonth++) {
                    $agg[$studyMonth]['discount_fee_recognised'] += $monthlyAmort;
                }

                for ($studyMonth = $purchaseMonth; $studyMonth < $dueMonth && $studyMonth < $totalMonths; $studyMonth++) {
                    $agg[$studyMonth]['outstanding_portfolio']   += $checkFaceValue;

                    $eclPct = (float)($eclRateMonthly[$studyMonth] ?? 1) / 100;
                    $agg[$studyMonth]['ecl_balance']        += $checkFaceValue * $eclPct;
                    $agg[$studyMonth]['active_contracts']   += 1;
                }

                // Check collected at maturity
                if ($dueMonth < $totalMonths) {
                    $agg[$dueMonth]['principal_collected'] += $checkFaceValue;
                }
            }

            // ── Bank MTL Loan — one LoanEngine call per portfolio row ─────────
            //
            // The bank funds the whole portfolio row as one amortising MTL loan:
            //   principal  = total net disbursements × funding_loans_pct at purchase month
            //   tenor      = tenor_months of the row
            //   rate       = CBE at purchase month + margin at purchase month
            //   schedule   = normal (equal installments), timing = end, monthly
            //
            // Corridor changes: if CBE changes at any month during the loan's life,
            // LoanEngine re-levels the installment from that month onward automatically
            // via the corridor_changes array.
            //
            // bank_interest_expense (P&L) = LoanEngine interest on each payment row
            // bank_installment (CF)        = LoanEngine installment on each payment row
            // bank_loan_closing (BS)       = LoanEngine closing_balance on each payment row
            // bank_principal_repaid        = LoanEngine principal on each payment row

            $bankLoansPct   = (float)($fundingLoansPct[$purchaseMonth] ?? 80) / 100;
            // Total net disbursements for this row = sum of all check netDisbs
            // We recompute from the already-accumulated agg to keep it consistent.
            // Simpler: total_net_disb = sum over checks that fit within study window.
            $totalNetDisb = 0.0;
            for ($checkIdx = 0; $checkIdx < $tenorMonths; $checkIdx++) {
                $totalNetDisb += $checkFaceValue / pow(1 + $monthlyRate, $checkIdx + 1);
            }

            $bankPrincipal = round($totalNetDisb * $bankLoansPct, 2);
            if ($bankPrincipal <= 0) continue;

            $bankMargin = (float)($marginArr[$purchaseMonth] ?? 2) / 100;
            $bankRate   = $cbeAtPurchase + $bankMargin;

            // Build corridor_changes array for this loan — include every CBE rate
            // change from purchaseMonth through the end of the loan's life.
            // LoanEngine uses these to re-level installments at each change point.
            $corridorChanges = [];
            $prevCbe = null;
            $loanEndMonth = $purchaseMonth + $tenorMonths;
            for ($mi = $purchaseMonth; $mi < $loanEndMonth && $mi < $totalMonths; $mi++) {
                $r = $cbeRates[$mi];
                if ($r !== $prevCbe) {
                    $corridorChanges[] = [
                        'date'          => $startDate->copy()->addMonths($mi)->format('Y-m-d'),
                        'corridor_rate' => $r,
                        'margin'        => $bankMargin,
                    ];
                    $prevCbe = $r;
                }
            }

            $disbDate = $startDate->copy()->addMonths($purchaseMonth)->startOfMonth();

            $bankParams = [
                'principal'            => $bankPrincipal,
                'annual_rate'          => $bankRate,
                'term_months'          => $tenorMonths,
                'disbursement_date'    => $disbDate->format('Y-m-d'),
                'payment_timing'       => 'end',
                'installment_interval' => 'monthly',
                'schedule_type'        => 'normal',
                'grace_months'         => 0,
                'step_pct'             => 0,
                'step_interval'        => 'monthly',
                'corridor_changes'     => $corridorChanges,
                'margin'               => $bankMargin,
            ];

            try {
                $bankResult   = LoanEngine::generate($bankParams);
                $bankSchedule = $bankResult['schedule'] ?? [];
            } catch (\Throwable $e) {
                \Log::error("PM Bank LoanEngine row#{$row->id} purchaseMonth#{$purchaseMonth}: " . $e->getMessage());
                continue;
            }

            // Monthly normal schedule: interest paid every month → no unpaid-interest BS accrual builds up.
            // We track the bank loan BS closing as the pre-computed running balance.
            foreach ($bankSchedule as $schedRow) {
                $rowType = $schedRow['row_type'] ?? '';

                // Disbursement row — book the opening bank loan balance in the purchase month
                if ($rowType === 'disbursement') {
                    $agg[$purchaseMonth]['bank_loan_closing'] += (float)($schedRow['closing_balance'] ?? 0);
                    // the cash the bank lent: the same amount, so the cash flow and the balance sheet read one loan
                    $agg[$purchaseMonth]['new_disbursements_bank'] += (float)($schedRow['closing_balance'] ?? 0);
                    continue;
                }

                $rowDateStr = $schedRow['date'] ?? $schedRow['period_end'] ?? null;
                if (!$rowDateStr) continue;

                $studyMonth = (int) $startDate->copy()->diffInMonths(
                    Carbon::parse($rowDateStr)->startOfMonth()
                );
                if ($studyMonth < 0 || $studyMonth >= $totalMonths) continue;
                if ($rowType !== 'payment') continue;

                $bankInterest      = (float)($schedRow['interest']        ?? 0);
                $bankPrincipalPaid = (float)($schedRow['principal']       ?? 0);
                $bankInstallmt     = (float)($schedRow['installment']     ?? 0);
                $bankClosing       = (float)($schedRow['closing_balance'] ?? 0);

                $agg[$studyMonth]['bank_interest_expense'] += $bankInterest;
                $agg[$studyMonth]['bank_installment']      += $bankInstallmt;
                $agg[$studyMonth]['bank_principal_repaid'] += $bankPrincipalPaid;
                $agg[$studyMonth]['bank_loan_closing']     += $bankClosing;
            }
        }

        // ── Running deferred revenue balance (B/S liability) ─────────────────
        $deferredRevClosing = array_fill(0, $totalMonths, 0.0);
        $runningDR = 0.0;
        for ($m = 0; $m < $totalMonths; $m++) {
            $runningDR += $agg[$m]['deferred_revenue_added'];
            $runningDR -= $agg[$m]['discount_fee_recognised'];
            $deferredRevClosing[$m] = max(0.0, round($runningDR, 2));
        }

        // ── ECL second pass (IFRS 9 provision stock model) ───────────────────
        // ECL Balance already accumulated per check in the loop above.
        // ECL Cost (P&L) = ECL Balance this month − ECL Balance last month
        $eclBalancePrev = 0.0;
        for ($m = 0; $m < $totalMonths; $m++) {
            $agg[$m]['ecl_provision'] = round($agg[$m]['ecl_balance'] - $eclBalancePrev, 2);
            $eclBalancePrev           = $agg[$m]['ecl_balance'];
        }

        // PM bank loan is monthly normal — interest paid every month in cash, so no unpaid-interest accrual builds
        // between payments: bs_accrued_expense stays 0. (It used to carry the corridor-change loss of the cheques,
        // not booked any more — fix D1.)

        // ── Persist ───────────────────────────────────────────────────────────
        DB::table('portfolio_mortgage_projection_results')
            ->where('study_id', $studyId)
            ->delete();

        foreach ($agg as $m => $bucket) {
            DB::table('portfolio_mortgage_projection_results')->insert([
                'study_id'                 => $studyId,
                'month'                    => $bucket['date'],
                'new_face_value'           => round($bucket['new_face_value'],          2),
                'new_disbursements'        => round($bucket['new_disbursements'],       2),
                'new_disbursements_bank'   => round($bucket['new_disbursements_bank'],  2),
                'outstanding_portfolio'    => round($bucket['outstanding_portfolio'],   2),
                'discount_fee_recognised'  => round($bucket['discount_fee_recognised'], 2),
                'accrued_revenue'          => round($bucket['accrued_revenue'],         2),
                'accrued_expense'          => round($bucket['accrued_expense'],         2),
                'admin_fee_income'         => round($bucket['admin_fee_income'],        2),
                'ecl_provision'            => round($bucket['ecl_provision'],           2),
                'deferred_revenue'         => $deferredRevClosing[$m],
                'bank_interest_expense'    => round($bucket['bank_interest_expense'],   2),
                'active_contracts'         => $bucket['active_contracts'],
                // ── New columns ───────────────────────────────────────────────
                'principal_collected'      => round($bucket['principal_collected'],     2),
                'bank_principal_repaid'    => round($bucket['bank_principal_repaid'],   2),
                'bank_installment'         => round($bucket['bank_installment'],        2),
                'bank_loan_closing'        => $bucket['bank_loan_closing'],
                'bs_accrued_expense'       => $bucket['bs_accrued_expense'],
                'created_at'               => now(),
                'updated_at'               => now(),
            ]);
        }

        DB::table('portfolio_mortgage_projection_rows')
            ->where('study_id', $studyId)
            ->update(['is_calculated' => true, 'updated_at' => now()]);

        StudySectionStatus::markCalculated((int) $studyId, 'portfolio_mortgage');

        // Auto-update securitization if this study uses it and has portfolio mortgage configs
        SecuritizationCalculator::recalculateForStudy((int) $studyId, 'portfolio_mortgage');

        return back()->with('flash_success', 'Portfolio Mortgage projection calculated successfully.');
    }
}