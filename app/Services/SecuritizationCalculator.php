<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use App\Services\LoanEngine;
use App\Services\StudySectionStatus;

/**
 * FinVero NBFS — Securitization Calculator Service
 *
 * Extracted from SecuritizationController so that eligible stream controllers
 * can trigger an automatic recalculation after their own calculate() runs.
 *
 * Eligible streams: leasing, ijara_mortgage, portfolio_mortgage,
 *                   micro_finance, consumer_finance
 * (Direct Factoring removed — short-term product, not eligible for securitization)
 *
 * Usage:
 *   // From SecuritizationController (recalculate all configs):
 *   SecuritizationCalculator::recalculateForStudy($studyId);
 *
 *   // From a stream controller after its own calculate() (one stream only):
 *   SecuritizationCalculator::recalculateForStudy($studyId, 'leasing');
 *
 * Guards (returns immediately with no DB work if either fails):
 *   1. Study does not have 'securitization' in its products JSON
 *   2. No securitization_configs exist for the given stream (or study)
 */
class SecuritizationCalculator
{
    const ELIGIBLE_STREAMS = [
        'leasing',
        'ijara_mortgage',
        'portfolio_mortgage',
        'micro_finance',
        'consumer_finance',
    ];

    // ─────────────────────────────────────────────────────────────────────────
    //  PUBLIC ENTRY POINT
    // ─────────────────────────────────────────────────────────────────────────

    /**
     * Recalculate securitization results for a study.
     *
     * @param int         $studyId      The financial study ID
     * @param string|null $streamFilter If provided, only recalculate configs for this stream.
     *                                  If null, recalculate all configs in the study.
     */
    public static function recalculateForStudy(int $studyId, ?string $streamFilter = null): void
    {
        // Guard 1 — study must have securitization as an active product
        $study = DB::table('financial_studies')->where('id', $studyId)->first();
        if (!$study) return;

        $products = json_decode($study->products ?? '[]', true) ?? [];
        if (!in_array('securitization', $products)) return;

        // Guard 2 — must have configs for this stream (or any stream if no filter)
        $configQuery = DB::table('securitization_configs')->where('study_id', $studyId);
        if ($streamFilter) {
            $configQuery->where('revenue_stream', $streamFilter);
        }
        if (!$configQuery->exists()) return;

        // All clear — proceed with calculation
        $ga          = json_decode($study->general_assumptions ?? '{}', true) ?? [];
        $durationYrs = (int)($study->duration_years ?? 1);
        $totalMonths = $durationYrs * 12;
        $startDate   = Carbon::parse($study->study_start_date)->startOfMonth();
        $cbeRates    = self::buildCbeRates($ga, $totalMonths);

        // Load configs to recalculate
        $configs = DB::table('securitization_configs')
            ->where('study_id', $studyId)
            ->when($streamFilter, fn($q) => $q->where('revenue_stream', $streamFilter))
            ->orderBy('row_order')
            ->get();

        foreach ($configs as $config) {
            $result = self::calculateOneConfig($config, $study, $ga, $totalMonths, $startDate, $cbeRates);

            // Delete old result for this config and insert fresh
            DB::table('securitization_results')->where('config_id', $config->id)->delete();

            DB::table('securitization_results')->insert([
                'study_id'                     => $studyId,
                'config_id'                    => $config->id,
                'revenue_stream'               => $config->revenue_stream,
                'disbursement_date'            => $config->disbursement_date,
                'securitization_date'          => $config->securitization_date,
                'disbursement_amount'          => $result['disbursement_amount'],
                'schedule_amounts'             => $result['schedule_amounts'],
                'net_present_value'            => $result['net_present_value'],
                'interest_in_schedule'         => $result['interest_in_schedule'],
                'profit_or_loss'               => $result['profit_or_loss'],
                'collection_revenue_total'     => $result['collection_revenue_total'],
                'collection_revenue_monthly'   => json_encode($result['collection_revenue_monthly']),
                'cohort_monthly_data'          => json_encode($result['cohort_monthly_data']),
                'settlement_expense'           => $result['settlement_expense'],
                'securitization_expense'       => (float)$config->securitization_expense,
                'bank_facility_balance_at_sec' => $result['bank_facility_balance_at_sec'],
                'created_at'                   => now(),
                'updated_at'                   => now(),
            ]);
        }

        // Mark securitization section as calculated and current
        StudySectionStatus::markCalculated($studyId, 'securitization');
    }

    // ─────────────────────────────────────────────────────────────────────────
    //  CORE CALCULATION ENGINE — one config row
    // ─────────────────────────────────────────────────────────────────────────

    private static function calculateOneConfig(
        object $config,
        object $study,
        array  $ga,
        int    $totalMonths,
        Carbon $startDate,
        array  $cbeRates
    ): array {
        $stream        = $config->revenue_stream;
        $disbYearMonth = $config->disbursement_date;
        $secDate       = Carbon::parse($config->securitization_date)->startOfMonth();
        $discountRate  = (float)$config->annual_discount_rate / 100;
        $monthlyDisc   = $discountRate / 12;
        $collRate      = (float)$config->collection_revenue_rate / 100;
        $settlRate     = (float)$config->mtl_early_settlement_rate / 100;

        [$disbYear, $disbMonth] = explode('-', $disbYearMonth);
        $disbCarbon   = Carbon::create((int)$disbYear, (int)$disbMonth, 1);
        $disbMonthIdx = (int)$startDate->diffInMonths($disbCarbon);

        $allClientSchedules = [];
        $allBankSchedules   = [];
        $totalDisbursed     = 0.0;

        switch ($stream) {
            case 'leasing':
                [$allClientSchedules, $allBankSchedules, $totalDisbursed] =
                    self::rebuildLeasingSchedules($study, $ga, $totalMonths, $startDate, $cbeRates, $disbMonthIdx);
                break;

            case 'ijara_mortgage':
                [$allClientSchedules, $allBankSchedules, $totalDisbursed] =
                    self::rebuildIjaraSchedules($study, $ga, $totalMonths, $startDate, $cbeRates, $disbMonthIdx);
                break;

            case 'portfolio_mortgage':
                [$allClientSchedules, $allBankSchedules, $totalDisbursed] =
                    self::rebuildPortfolioMortgageSchedules($study, $ga, $totalMonths, $startDate, $cbeRates, $disbMonthIdx);
                break;

            case 'micro_finance':
                [$allClientSchedules, $allBankSchedules, $totalDisbursed] =
                    self::rebuildMicrofinanceSchedules($study, $ga, $totalMonths, $startDate, $cbeRates, $disbMonthIdx);
                break;

            case 'consumer_finance':
                [$allClientSchedules, $allBankSchedules, $totalDisbursed] =
                    self::rebuildConsumerFinanceSchedules($study, $ga, $totalMonths, $startDate, $cbeRates, $disbMonthIdx);
                break;
        }

        // ── Per-month cohort figures (exact — no ratios) ─────────────────────
        //
        // $allClientSchedules = array of LoanEngine schedules, ONE per securitized row.
        // Multiple rows can disburse in the same month (e.g. 3 leasing rows in Jan).
        // We loop every schedule and += into cohortMonthly[YYYY-MM] so they all sum up.
        //
        // Keys mirror leasing/ijara/etc _projection_results columns:
        //   new_disbursements    — principal disbursed (disbursement row)
        //   outstanding          — closing balance end of month
        //   interest_income      — cash interest (payment rows only)
        //   accrued_revenue      — P&L interest slice (every month: monthly_interest)
        //   principal_collected  — principal repaid (payment rows only)
        //   bank_funding_cost    — bank interest cash paid (filled from bank schedules)
        $cohortMonthly = [];   // [YYYY-MM => [interest_income, accrued_revenue, principal_collected, outstanding, bank_funding_cost, new_disbursements]]

        // ── Pass 1: client schedules ─────────────────────────────────────────
        $scheduleAmounts    = 0.0;
        $interestInSchedule = 0.0;
        $npv                = 0.0;
        $bankBalanceAtSec   = 0.0;
        $collectionMonthly  = [];

        foreach ($allClientSchedules as $schedule) {
            // One schedule = one securitized row's full LoanEngine output.
            // Multiple rows in the same disbursement month → multiple schedules → all += into cohortMonthly.
            $periodCount   = 0;
            $bsRevRunning  = 0.0;  // running BS accrued revenue stock for this loan

            foreach ($schedule as $row) {
                $rowType = $row['row_type'] ?? 'payment';
                $rowDate = Carbon::parse($row['date'])->startOfMonth();
                $mk      = $rowDate->format('Y-m');

                // Ensure all keys initialised for this month
                foreach (['interest_income','accrued_revenue','principal_collected','outstanding','bank_funding_cost','bs_accrued_revenue','new_disbursements'] as $k) {
                    $cohortMonthly[$mk][$k] = $cohortMonthly[$mk][$k] ?? 0.0;
                }

                if ($rowType === 'disbursement') {
                    $disbPrinc = (float)($row['closing_balance'] ?? 0);
                    $cohortMonthly[$mk]['new_disbursements'] += $disbPrinc;
                    $cohortMonthly[$mk]['outstanding']       += $disbPrinc;
                    continue;
                }

                $closing    = (float)($row['closing_balance']  ?? 0);
                $principal  = (float)($row['principal']         ?? 0);
                $installment= (float)($row['installment']       ?? 0);

                if ($rowType === 'accrual') {
                    $monthlyInt   = (float)($row['monthly_interest'] ?? 0);
                    $bsRevRunning += $monthlyInt;
                    $cohortMonthly[$mk]['accrued_revenue']      += $monthlyInt;
                    $cohortMonthly[$mk]['outstanding']          += $closing;
                    // Track BS accrued revenue for ALL months — including post-secDate.
                    // The aggregator needs the post-secDate values to subtract the cohort's
                    // stock from the stream total each month after the cohort leaves the books.
                    $cohortMonthly[$mk]['bs_accrued_revenue']   += $bsRevRunning;

                } else {
                    $interestPaymt = (float)($row['interest_payment'] ?? 0);
                    $monthlyInt    = (float)($row['monthly_interest']  ?? 0);
                    if ($monthlyInt == 0.0) $monthlyInt = (float)($row['interest'] ?? 0);
                    $cashInterest  = $interestPaymt > 0 ? $interestPaymt : (float)($row['interest'] ?? 0);

                    // Payment: add final slice then clear
                    $bsRevRunning += $monthlyInt;
                    $bsRevRunning  = max(0.0, $bsRevRunning - $cashInterest);

                    $cohortMonthly[$mk]['accrued_revenue']      += $monthlyInt;
                    $cohortMonthly[$mk]['outstanding']          += $closing;
                    // Track BS accrued revenue for ALL months — including post-secDate.
                    $cohortMonthly[$mk]['bs_accrued_revenue']   += $bsRevRunning;

                    if ($installment > 0) {
                        $cohortMonthly[$mk]['interest_income']     += $cashInterest;
                        $cohortMonthly[$mk]['principal_collected'] += $principal;
                    }

                    // NPV / schedule totals (from secDate onward only)
                    if (!$rowDate->lt($secDate) && $installment > 0) {
                        $periodCount++;
                        $scheduleAmounts    += $installment;
                        $interestInSchedule += $cashInterest;
                        $npv += $installment / pow(1 + $monthlyDisc, $periodCount);

                        if ($rowDate->gt($secDate)) {
                            $collAmt = round($installment * $collRate, 2);
                            $collectionMonthly[$mk] = ($collectionMonthly[$mk] ?? 0) + $collAmt;
                        }
                    }
                }
            }
        }

        foreach ($allBankSchedules as $schedule) {
            $lastClosingBeforeSec = 0.0;
            $bsExpRunning         = 0.0;  // running BS accrued expense stock for this loan

            foreach ($schedule as $row) {
                $rowType = $row['row_type'] ?? 'payment';
                $rowDate = Carbon::parse($row['date'])->startOfMonth();
                $mk      = $rowDate->format('Y-m');

                if ($rowType === 'disbursement') continue;

                $closing    = (float)($row['closing_balance'] ?? 0);
                $installment= (float)($row['installment']     ?? 0);

                // Ensure bs_accrued_expense key exists
                $cohortMonthly[$mk]['bs_accrued_expense'] = $cohortMonthly[$mk]['bs_accrued_expense'] ?? 0.0;

                if ($rowDate->lt($secDate)) {
                    if ($closing > 0) $lastClosingBeforeSec = $closing;
                    if ($rowType === 'accrual') {
                        $bankSlice    = (float)($row['monthly_interest'] ?? 0);
                        $bsExpRunning += $bankSlice;
                        $cohortMonthly[$mk]['bs_accrued_expense'] += $bsExpRunning;
                    } elseif ($installment > 0) {
                        $bankCash     = (float)($row['interest_payment'] ?? $row['interest'] ?? 0);
                        $bsExpRunning = 0.0;  // payment clears accrual
                        foreach (['interest_income','accrued_revenue','principal_collected','outstanding','bank_funding_cost','bs_accrued_revenue','new_disbursements'] as $k) {
                            $cohortMonthly[$mk][$k] = $cohortMonthly[$mk][$k] ?? 0.0;
                        }
                        $cohortMonthly[$mk]['bank_funding_cost'] += $bankCash;
                    }
                    continue;
                }

                // From secDate onward
                foreach (['interest_income','accrued_revenue','principal_collected','outstanding','bank_funding_cost','bs_accrued_revenue','new_disbursements'] as $k) {
                    $cohortMonthly[$mk][$k] = $cohortMonthly[$mk][$k] ?? 0.0;
                }

                if ($rowType === 'accrual') {
                    $bankSlice    = (float)($row['monthly_interest'] ?? 0);
                    $bsExpRunning += $bankSlice;
                    $cohortMonthly[$mk]['bank_funding_cost']      += $bankSlice;
                    $cohortMonthly[$mk]['bank_funding_cost_cash'] = $cohortMonthly[$mk]['bank_funding_cost_cash'] ?? 0.0;
                    // Track BS accrued expense for ALL months — including post-secDate.
                    // The aggregator needs the post-secDate values to subtract the cohort's
                    // stock from the stream total each month after the cohort leaves the books.
                    $cohortMonthly[$mk]['bs_accrued_expense'] += $bsExpRunning;
                } elseif ($installment > 0) {
                    $bankSlice    = (float)($row['monthly_interest'] ?? 0);
                    $bankCash     = (float)($row['interest_payment'] ?? 0);
                    if ($bankSlice == 0.0) $bankSlice = (float)($row['interest'] ?? 0);
                    if ($bankCash  == 0.0) $bankCash  = (float)($row['interest'] ?? 0);
                    $bsExpRunning += $bankSlice;
                    $bsExpRunning  = max(0.0, $bsExpRunning - $bankCash);
                    $cohortMonthly[$mk]['bank_funding_cost']      += $bankSlice;
                    $cohortMonthly[$mk]['bank_funding_cost_cash'] = ($cohortMonthly[$mk]['bank_funding_cost_cash'] ?? 0.0) + $bankCash;
                    // Track BS accrued expense for ALL months — including post-secDate.
                    $cohortMonthly[$mk]['bs_accrued_expense'] += $bsExpRunning;
                }
            }

            $bankBalanceAtSec += $lastClosingBeforeSec;
        }

        // ── Final calculations ────────────────────────────────────────────────
        // Gain/(Loss) = NPV − Principal Amounts − BS Accrued Revenue at (secYm-1) − BS Accrued Bank Expense at (secYm-1)
        // Read the accrued balance from the month before secYm — this is the balance
        // that was sitting on the BS and will never be collected/paid after the sale.
        $prevYmKey         = $secDate->copy()->subMonth()->format('Y-m');
        $bsAccruedRevAtSec = (float) ($cohortMonthly[$prevYmKey]['bs_accrued_revenue'] ?? 0);
        $bsAccruedExpAtSec = (float) ($cohortMonthly[$prevYmKey]['bs_accrued_expense'] ?? 0);

        $principalAmounts  = round($scheduleAmounts - $interestInSchedule, 2);
        $profitOrLoss      = round($npv - $principalAmounts - $bsAccruedRevAtSec, 2);
        $settlementExpense = round($bankBalanceAtSec * $settlRate, 2);
        $collTotal         = round(array_sum($collectionMonthly), 2);

        // The total cash paid to the bank at early settlement =
        //   principal outstanding + accrued bank interest at (secYm-1)
        $bankFacilityBalanceTotal = round($bankBalanceAtSec + $bsAccruedExpAtSec, 2);

        // Round all cohortMonthly values
        foreach ($cohortMonthly as $mk => &$vals) {
            foreach ($vals as $k => &$v) {
                $v = round($v, 2);
            }
        }
        unset($vals, $v);

        return [
            'disbursement_amount'          => round($totalDisbursed, 2),
            'schedule_amounts'             => round($scheduleAmounts, 2),
            'net_present_value'            => round($npv, 2),
            'interest_in_schedule'         => round($interestInSchedule, 2),
            'profit_or_loss'               => $profitOrLoss,
            'collection_revenue_total'     => $collTotal,
            'collection_revenue_monthly'   => $collectionMonthly,
            'cohort_monthly_data'          => $cohortMonthly,
            'settlement_expense'           => $settlementExpense,
            'bank_facility_balance_at_sec' => $bankFacilityBalanceTotal, // CF: principal + accrued interest
        ];
    }

    // ─────────────────────────────────────────────────────────────────────────
    //  STREAM SCHEDULE REBUILDERS
    // ─────────────────────────────────────────────────────────────────────────

    private static function rebuildLeasingSchedules(
        object $study, array $ga, int $totalMonths, Carbon $startDate, array $cbeRates, int $disbMonthIdx
    ): array {
        $bankMarginArr = $ga['margin_leasing'] ?? array_fill(0, $totalMonths, 2);
        $rows = DB::table('leasing_projection_rows')
            ->where('study_id', $study->id)->orderBy('row_order')->get();

        return self::rebuildLoanBasedSchedules(
            $rows, $totalMonths, $startDate, $cbeRates, $bankMarginArr, $disbMonthIdx,
            fn($row) => [
                'portfolio_by_month'   => json_decode($row->portfolio_by_year ?? '[]', true) ?? [],
                'payment_timing'       => $row->loan_nature === 'fixed_at_beginning' ? 'begin' : 'end',
                'tenor_months'         => (int)$row->tenor_months,
                'grace_months'         => (int)$row->grace_months,
                'spread_rate'          => (float)$row->spread_rate,
                'installment_interval' => $row->installment_interval,
                'schedule_type'        => $row->loan_type,
                'step_pct'             => (float)$row->step_pct,
                'step_interval'        => $row->installment_interval_step,
                'funding_loans_pct'    => json_decode($row->funding_loans_pct ?? '[]', true) ?? [],
            ]
        );
    }

    private static function rebuildIjaraSchedules(
        object $study, array $ga, int $totalMonths, Carbon $startDate, array $cbeRates, int $disbMonthIdx
    ): array {
        $bankMarginArr = $ga['margin_ijara_mortgage'] ?? array_fill(0, $totalMonths, 2);
        $rows = DB::table('ijara_projection_rows')
            ->where('study_id', $study->id)->orderBy('row_order')->get();

        return self::rebuildLoanBasedSchedules(
            $rows, $totalMonths, $startDate, $cbeRates, $bankMarginArr, $disbMonthIdx,
            fn($row) => [
                'portfolio_by_month'   => json_decode($row->portfolio_by_year ?? '[]', true) ?? [],
                'payment_timing'       => $row->loan_nature === 'fixed_at_beginning' ? 'begin' : 'end',
                'tenor_months'         => (int)$row->tenor_months,
                'grace_months'         => (int)$row->grace_months,
                'spread_rate'          => (float)$row->spread_rate,
                'installment_interval' => $row->installment_interval,
                'schedule_type'        => $row->loan_type,
                'step_pct'             => (float)$row->step_pct,
                'step_interval'        => $row->installment_interval_step,
                'funding_loans_pct'    => json_decode($row->funding_loans_pct ?? '[]', true) ?? [],
            ]
        );
    }

    private static function rebuildPortfolioMortgageSchedules(
        object $study, array $ga, int $totalMonths, Carbon $startDate, array $cbeRates, int $disbMonthIdx
    ): array {
        $bankMarginArr = $ga['margin_portfolio_mortgage'] ?? array_fill(0, $totalMonths, 2);
        $rows = DB::table('portfolio_mortgage_projection_rows')
            ->where('study_id', $study->id)->orderBy('row_order')->get();

        $clientSchedules = [];
        $bankSchedules   = [];
        $totalDisbursed  = 0.0;

        foreach ($rows as $row) {
            $purchaseMonthIdx = (int)$row->purchase_month;
            if ($purchaseMonthIdx !== $disbMonthIdx) continue;

            $principal      = (float)$row->total_face_value;
            $tenorMonths    = (int)$row->tenor_months;
            $spreadRate     = (float)$row->spread_rate / 100;
            $fundingLoanPct = json_decode($row->funding_loans_pct ?? '[]', true) ?? [];

            if ($principal <= 0) continue;

            $cbeNet     = $cbeRates[$purchaseMonthIdx] ?? 0.22;
            $annualRate = $cbeNet + $spreadRate;
            $disbDate   = $startDate->copy()->addMonths($purchaseMonthIdx)->startOfMonth();

            $corridorChanges = self::buildCorridorChanges($cbeRates, $purchaseMonthIdx, $totalMonths, $startDate, $spreadRate);

            try {
                $clientResult      = LoanEngine::generate([
                    'principal'            => $principal,
                    'annual_rate'          => $annualRate,
                    'term_months'          => $tenorMonths,
                    'disbursement_date'    => $disbDate->format('Y-m-d'),
                    'payment_timing'       => 'end',
                    'installment_interval' => 'monthly',
                    'schedule_type'        => 'normal',
                    'grace_months'         => 0,
                    'step_pct'             => 0,
                    'step_interval'        => 'annual',
                    'corridor_changes'     => $corridorChanges,
                    'margin'               => $spreadRate,
                ]);
                $clientSchedules[] = $clientResult['schedule'] ?? [];
            } catch (\Throwable $e) {
                \Log::error("SecuritizationCalculator PM client: " . $e->getMessage());
            }

            $loanPct       = (float)($fundingLoanPct[$purchaseMonthIdx] ?? 80) / 100;
            $bankMargin    = (float)($bankMarginArr[$purchaseMonthIdx] ?? 2) / 100;
            $bankPrincipal = $principal * $loanPct;
            $bankRate      = $cbeNet + $bankMargin;

            if ($bankPrincipal > 0) {
                $bankCorridorChanges = self::buildCorridorChanges($cbeRates, $purchaseMonthIdx, $totalMonths, $startDate, $bankMargin);
                try {
                    $bankResult      = LoanEngine::generate([
                        'principal'            => $bankPrincipal,
                        'annual_rate'          => $bankRate,
                        'term_months'          => $tenorMonths,
                        'disbursement_date'    => $disbDate->format('Y-m-d'),
                        'payment_timing'       => 'end',
                        'installment_interval' => 'monthly',
                        'schedule_type'        => 'normal',
                        'grace_months'         => 0,
                        'step_pct'             => 0,
                        'step_interval'        => 'annual',
                        'corridor_changes'     => $bankCorridorChanges,
                        'margin'               => $bankMargin,
                    ]);
                    $bankSchedules[] = $bankResult['schedule'] ?? [];
                } catch (\Throwable $e) {
                    \Log::error("SecuritizationCalculator PM bank: " . $e->getMessage());
                }
            }

            $totalDisbursed += $principal;
        }

        return [$clientSchedules, $bankSchedules, $totalDisbursed];
    }

    private static function rebuildMicrofinanceSchedules(
        object $study, array $ga, int $totalMonths, Carbon $startDate, array $cbeRates, int $disbMonthIdx
    ): array {
        $rows = DB::table('microfinance_projection_rows')
            ->where('study_id', $study->id)->orderBy('row_order')->get();

        $config = DB::table('microfinance_projection_configs')
            ->where('study_id', $study->id)->first();

        $clientSchedules = [];
        $bankSchedules   = [];
        $totalDisbursed  = 0.0;

        if (!$config) return [$clientSchedules, $bankSchedules, $totalDisbursed];

        $fundingLoanRate = json_decode($config->funding_loans_rate ?? '[]', true) ?? [];
        $fundingLoanPct  = json_decode($config->funding_loans_pct  ?? '[]', true) ?? [];

        foreach ($rows as $row) {
            $portfolioByMonth = json_decode($row->portfolio_by_year  ?? '[]', true) ?? [];
            $avgByMonth       = json_decode($row->avg_amount_monthly ?? '[]', true) ?? [];
            $flatRateByMonth  = json_decode($row->flat_rate_monthly  ?? '[]', true) ?? [];

            $monthlyPortfolio = (float)($portfolioByMonth[$disbMonthIdx] ?? 0);
            if ($monthlyPortfolio <= 0) continue;

            $avgAmount = (float)($avgByMonth[$disbMonthIdx] ?? 0);
            if ($avgAmount <= 0) continue;

            $loanCount  = (int)round($monthlyPortfolio / $avgAmount);
            $flatRate   = (float)($flatRateByMonth[$disbMonthIdx] ?? 2) / 100;
            $annualRate = $flatRate * 12;
            $disbDate   = $startDate->copy()->addMonths($disbMonthIdx)->startOfMonth();

            try {
                $clientResult = LoanEngine::generate([
                    'principal'            => $avgAmount,
                    'annual_rate'          => $annualRate,
                    'term_months'          => (int)$row->tenor_months,
                    'disbursement_date'    => $disbDate->format('Y-m-d'),
                    'payment_timing'       => 'end',
                    'installment_interval' => 'monthly',
                    'schedule_type'        => 'normal',
                    'grace_months'         => (int)$row->grace_months,
                    'step_pct'             => 0,
                    'step_interval'        => 'annual',
                    'corridor_changes'     => [],
                    'margin'               => $annualRate,
                ]);

                // Scale the representative schedule up to full portfolio volume
                $scaled = array_map(fn($r) => array_merge($r, [
                    'opening_balance'  => (float)$r['opening_balance']        * $loanCount,
                    'installment'      => (float)$r['installment']            * $loanCount,
                    'interest'         => (float)($r['interest'] ?? 0)        * $loanCount,
                    'interest_payment' => (float)($r['interest_payment'] ?? 0) * $loanCount,
                    'accrued_interest' => (float)($r['accrued_interest'] ?? 0) * $loanCount,
                    'principal'        => (float)($r['principal'] ?? 0)        * $loanCount,
                    'closing_balance'  => (float)$r['closing_balance']        * $loanCount,
                    'disbursement'     => (float)($r['disbursement'] ?? 0)    * $loanCount,
                ]), $clientResult['schedule'] ?? []);

                $clientSchedules[] = $scaled;
                $totalDisbursed   += $monthlyPortfolio;

            } catch (\Throwable $e) {
                \Log::error("SecuritizationCalculator Microfinance client: " . $e->getMessage());
            }

            $loanPct       = (float)($fundingLoanPct[$disbMonthIdx] ?? 70) / 100;
            $bankPrincipal = $monthlyPortfolio * $loanPct;
            $bankRateAnn   = (float)($fundingLoanRate[$disbMonthIdx] ?? 25) / 100;

            if ($bankPrincipal > 0) {
                try {
                    $bankResult      = LoanEngine::generate([
                        'principal'            => $bankPrincipal,
                        'annual_rate'          => $bankRateAnn,
                        'term_months'          => (int)$row->tenor_months,
                        'disbursement_date'    => $disbDate->format('Y-m-d'),
                        'payment_timing'       => 'end',
                        'installment_interval' => 'monthly',
                        'schedule_type'        => 'normal',
                        'grace_months'         => 0,
                        'step_pct'             => 0,
                        'step_interval'        => 'annual',
                        'corridor_changes'     => [],
                        'margin'               => $bankRateAnn,
                    ]);
                    $bankSchedules[] = $bankResult['schedule'] ?? [];
                } catch (\Throwable $e) {
                    \Log::error("SecuritizationCalculator Microfinance bank: " . $e->getMessage());
                }
            }
        }

        return [$clientSchedules, $bankSchedules, $totalDisbursed];
    }

    private static function rebuildConsumerFinanceSchedules(
        object $study, array $ga, int $totalMonths, Carbon $startDate, array $cbeRates, int $disbMonthIdx
    ): array {
        $bankMarginArr = $ga['margin_consumer_finance'] ?? array_fill(0, $totalMonths, 2);
        $rows = DB::table('consumer_finance_projection_rows')
            ->where('study_id', $study->id)->orderBy('row_order')->get();

        return self::rebuildLoanBasedSchedules(
            $rows, $totalMonths, $startDate, $cbeRates, $bankMarginArr, $disbMonthIdx,
            fn($row) => [
                'portfolio_by_month'   => json_decode($row->portfolio_by_year ?? '[]', true) ?? [],
                'payment_timing'       => 'end',
                'tenor_months'         => (int)$row->tenor_months,
                'grace_months'         => (int)($row->grace_months ?? 0),
                'spread_rate'          => (float)$row->spread_rate,
                'installment_interval' => $row->installment_interval ?? 'monthly',
                'schedule_type'        => $row->loan_type ?? 'normal',
                'step_pct'             => (float)($row->step_pct ?? 0),
                'step_interval'        => $row->installment_interval_step ?? 'annual',
                'funding_loans_pct'    => json_decode($row->funding_loans_pct ?? '[]', true) ?? [],
            ]
        );
    }

    // ─────────────────────────────────────────────────────────────────────────
    //  GENERIC LOAN-BASED SCHEDULE REBUILDER
    //  Shared by Leasing, Ijara, Consumer Finance
    // ─────────────────────────────────────────────────────────────────────────

    private static function rebuildLoanBasedSchedules(
        $rows,
        int      $totalMonths,
        Carbon   $startDate,
        array    $cbeRates,
        array    $bankMarginArr,
        int      $disbMonthIdx,
        callable $rowMapper
    ): array {
        $clientSchedules = [];
        $bankSchedules   = [];
        $totalDisbursed  = 0.0;

        foreach ($rows as $row) {
            $mapped           = $rowMapper($row);
            $portfolioByMonth = $mapped['portfolio_by_month'];
            $principal        = (float)($portfolioByMonth[$disbMonthIdx] ?? 0);
            if ($principal <= 0) continue;

            $cbeNet     = $cbeRates[$disbMonthIdx] ?? 0.22;
            $spreadRate = $mapped['spread_rate'] / 100;
            $annualRate = $cbeNet + $spreadRate;
            $disbDate   = $startDate->copy()->addMonths($disbMonthIdx)->startOfMonth();

            $corridorChanges = self::buildCorridorChanges($cbeRates, $disbMonthIdx, $totalMonths, $startDate, $spreadRate);

            $params = [
                'principal'            => $principal,
                'annual_rate'          => $annualRate,
                'term_months'          => $mapped['tenor_months'],
                'disbursement_date'    => $disbDate->format('Y-m-d'),
                'payment_timing'       => $mapped['payment_timing'],
                'installment_interval' => $mapped['installment_interval'],
                'schedule_type'        => $mapped['schedule_type'],
                'grace_months'         => $mapped['grace_months'],
                'step_pct'             => $mapped['step_pct'] / 100,
                'step_interval'        => $mapped['step_interval'],
                'corridor_changes'     => $corridorChanges,
                'margin'               => $spreadRate,
            ];

            try {
                $clientResult      = LoanEngine::generate($params);
                $clientSchedules[] = $clientResult['schedule'] ?? [];
                $totalDisbursed   += $principal;
            } catch (\Throwable $e) {
                \Log::error("SecuritizationCalculator client schedule error: " . $e->getMessage());
                continue;
            }

            $fundingLoansPct = $mapped['funding_loans_pct'];
            $loanPct         = (float)($fundingLoansPct[$disbMonthIdx] ?? 80) / 100;
            $bankMargin      = (float)($bankMarginArr[$disbMonthIdx] ?? 2) / 100;
            $bankPrincipal   = $principal * $loanPct;
            $bankRate        = $cbeNet + $bankMargin;

            if ($bankPrincipal > 0) {
                $bankCorridorChanges = self::buildCorridorChanges($cbeRates, $disbMonthIdx, $totalMonths, $startDate, $bankMargin);
                $bankParams = array_merge($params, [
                    'principal'        => $bankPrincipal,
                    'annual_rate'      => $bankRate,
                    'payment_timing'   => 'end',
                    'corridor_changes' => $bankCorridorChanges,
                    'margin'           => $bankMargin,
                ]);
                try {
                    $bankResult      = LoanEngine::generate($bankParams);
                    $bankSchedules[] = $bankResult['schedule'] ?? [];
                } catch (\Throwable $e) {
                    \Log::error("SecuritizationCalculator bank schedule error: " . $e->getMessage());
                }
            }
        }

        return [$clientSchedules, $bankSchedules, $totalDisbursed];
    }

    // ─────────────────────────────────────────────────────────────────────────
    //  HELPERS
    // ─────────────────────────────────────────────────────────────────────────

    private static function buildCbeRates(array $ga, int $totalMonths): array
    {
        $corridor = $ga['cbe_corridor'] ?? array_fill(0, $totalMonths, 22);
        $changes  = $ga['cbe_changes']  ?? array_fill(0, $totalMonths, 0);
        $rates    = [];
        for ($i = 0; $i < $totalMonths; $i++) {
            $rates[] = ((float)($corridor[$i] ?? 22) + (float)($changes[$i] ?? 0)) / 100;
        }
        return $rates;
    }

    private static function buildCorridorChanges(
        array  $cbeRates,
        int    $fromMonthIdx,
        int    $totalMonths,
        Carbon $startDate,
        float  $margin
    ): array {
        $changes = [];
        $prev    = null;
        for ($m = $fromMonthIdx; $m < $totalMonths; $m++) {
            $r = $cbeRates[$m] ?? 0.22;
            if ($r !== $prev) {
                $changes[] = [
                    'date'          => $startDate->copy()->addMonths($m)->format('Y-m-d'),
                    'corridor_rate' => $r,
                    'margin'        => $margin,
                ];
                $prev = $r;
            }
        }
        return $changes;
    }
}