<?php

namespace App\Services;

use App\Support\MonthlySeries;
use App\Support\OperationStart;
use App\Support\StudyPeriod;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use App\Http\Controllers\MicrofinanceProjectionController;
use App\Services\LoanEngine;
use App\Services\StudySectionStatus;

/**
 * FinVero NBFS — Securitization Calculator Service
 *
 * Extracted from SecuritizationController so that eligible stream controllers
 * can trigger an automatic recalculation after their own calculate() runs.
 *
 * Eligible streams: leasing, ijara_mortgage, micro_finance, consumer_finance
 * (Direct Factoring removed — short-term product, not eligible for securitization; Portfolio Mortgage removed on
 * 2026-12-02, the user's decision, as Vero: its sale left the cheques, the unearned discount and the bank loan on the
 * balance sheet)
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
        'micro_finance',
        'consumer_finance',
    ];

    // ─────────────────────────────────────────────────────────────────────────
    //  PUBLIC ENTRY POINT
    // ─────────────────────────────────────────────────────────────────────────

    /** Whether a disbursement month is one the calculation can read: 'YYYY-MM' (e.g. '2026-01'). */
    public static function isDisbursementMonth(mixed $month): bool
    {
        return is_string($month) && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month) === 1;
    }

    /**
     * Recalculate securitization results for a study.
     *
     * @param int         $studyId      The financial study ID
     * @param string|null $streamFilter If provided, only recalculate configs for this stream.
     *                                  If null, recalculate all configs in the study.
     */
    /**
     * Whether a saved sale sells anything. A row saved before a rule of the page refused it sells nothing: a month that
     * cannot be read, a stream that cannot be sold any more (Portfolio Mortgage, 2026-12-02), a sale before the loans
     * are lent (2026-12-02).
     */
    private static function sells(object $config): bool
    {
        return self::isDisbursementMonth($config->disbursement_date)
            && in_array($config->revenue_stream, self::ELIGIBLE_STREAMS, true)
            && !self::soldBeforeLent($config->disbursement_date, (string) $config->securitization_date);
    }

    /** Whether the sale month is before the month the loans are lent ('2026-04' sold on '2026-03-01'). */
    public static function soldBeforeLent(string $disbursementMonth, string $securitizationDate): bool
    {
        return substr($securitizationDate, 0, 7) < $disbursementMonth;
    }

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
        $totalMonths = StudyPeriod::months($study);   // to December of the last year (round 3, as Vero)
        $startDate   = Carbon::parse($study->study_start_date)->startOfMonth();
        $cbeRates    = self::buildCbeRates($ga, $totalMonths);

        // Load configs to recalculate
        $configs = DB::table('securitization_configs')
            ->where('study_id', $studyId)
            ->when($streamFilter, fn($q) => $q->where('revenue_stream', $streamFilter))
            ->orderBy('row_order')
            ->get();

        foreach ($configs as $config) {
            // a row saved with a month the calculation cannot read (the save refuses it now) sells nothing: its result goes
            // (an old save could store '2026-1', which the old calculation read as January), and it no longer stops the
            // calculation, nor with it the Calculate of the stream sold
            if (!self::sells($config)) {
                DB::table('securitization_results')->where('config_id', $config->id)->delete();
                continue;
            }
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
                // a sale that sells nothing (its month is before the operation start, or nothing was lent in it) has no
                // expense either (round 3: it was charged on a sale of nothing)
                'securitization_expense'       => $result['disbursement_amount'] > 0 ? (float)$config->securitization_expense : 0.0,
                'bank_facility_balance_at_sec' => $result['bank_facility_balance_at_sec'],
                'created_at'                   => now(),
                'updated_at'                   => now(),
            ]);
        }

        // Mark securitization section as calculated and current — once no sale is left without its result or with an
        // old one. A stream's Calculate recalculates that stream's sales only: a sale of another stream saved and not
        // calculated yet (the page's Save removes the results) keeps the section waiting for the Securitization
        // Calculate, and so does any sale of another stream when the section was to be recalculated (the General
        // Assumptions changed, the study was copied): its result is from before. It used to be marked calculated with
        // that sale missing from the statements, or on its old figures.
        $othersToRecalculate = $streamFilter !== null
            && (bool) DB::table('study_section_statuses')->where('study_id', $studyId)->where('section', 'securitization')->value('needs_recalculation')
            && DB::table('securitization_configs')->where('study_id', $studyId)->where('revenue_stream', '!=', $streamFilter)->exists();
        $waiting = DB::table('securitization_configs as c')
            ->leftJoin('securitization_results as r', 'r.config_id', '=', 'c.id')
            ->where('c.study_id', $studyId)
            ->whereNull('r.id')
            ->get(['c.revenue_stream', 'c.disbursement_date', 'c.securitization_date'])
            ->contains(fn ($c) => self::sells($c));   // a row that sells nothing has no result to wait for
        if (!$waiting && !$othersToRecalculate) {
            StudySectionStatus::markCalculated($studyId, 'securitization');
        }
    }

    // ─────────────────────────────────────────────────────────────────────────
    //  CORE CALCULATION ENGINE — one config row
    // ─────────────────────────────────────────────────────────────────────────

    /**
     * Whether a loan schedule is paid at the beginning of each period: its first installment row falls in its
     * disbursement month (LoanEngine, payment_timing "begin"); paid at the end it falls a month or a period later.
     * A microfinance loan with installments paid in advance has such a row too; its interest is paid as it is earned, so its
     * accrued balance stays zero either way.
     */
    private static function paidAtBeginning(array $schedule): bool
    {
        $disbursedIn = null;
        foreach ($schedule as $row) {
            $month = substr((string) ($row['date'] ?? ''), 0, 7);
            if (($row['row_type'] ?? '') === 'disbursement') {
                $disbursedIn = $month;
                continue;
            }

            return $disbursedIn !== null && $month === $disbursedIn;
        }

        return false;
    }

    /**
     * The bank interest paid on a payment row: `interest_payment`, or `interest` when that is 0 (a monthly loan paid at
     * the beginning carries its interest there; reading only interest_payment, the sale settled January's interest again).
     */
    private static function bankInterestPaid(array $row): float
    {
        $paid = (float) ($row['interest_payment'] ?? 0);

        return $paid != 0.0 ? $paid : (float) ($row['interest'] ?? 0);
    }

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

        // nothing is lent before the operation start: every product's calculation ignores an amount stored there (round
        // 2), so a sale of that month's loans sells nothing (round 3: the rebuild lent it again)
        if ($disbMonthIdx < OperationStart::index($study)) {
            $stream = null;
        }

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
            $paidAtBeginning = self::paidAtBeginning($schedule);
            $disbursedMk   = null; // the disbursement month while its balance still stands for the loan's
            $disbursedBal  = 0.0;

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
                    $disbursedMk  = $mk;
                    $disbursedBal = $disbPrinc;
                    continue;
                }
                // a loan paid at the beginning of the month has a row in its disbursement month whose closing is the
                // month's balance: it replaces the disbursed amount (round 2: the cohort's balance was counted twice)
                if ($mk === $disbursedMk) {
                    $cohortMonthly[$mk]['outstanding'] -= $disbursedBal;
                    $disbursedMk = null;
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
                    // Capitalised grace (grace row with no installment): the accrued interest joins the loan balance.
                    $isCapRow      = !empty($row['is_grace']) && $installment == 0.0;
                    if ($paidAtBeginning) {
                        // the period's interest is settled (paid or capitalised) in its first month and earned over its
                        // months: negative (collected in advance) until the period ends, as in the stream (round 2)
                        $bsRevRunning -= $isCapRow ? $closing - (float)($row['opening_balance'] ?? $closing) : $cashInterest;
                    } else {
                        $bsRevRunning  = $isCapRow ? 0.0 : max(0.0, $bsRevRunning - $cashInterest);
                    }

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
                        // Discount by the MONTHS between the sale and this installment (the sale month counts as month 1).
                        // Counting installments instead of months under-discounts quarterly / semi-annual loans.
                        $monthsFromSale = (int) $secDate->diffInMonths($rowDate) + 1;
                        $npv += $installment / pow(1 + $monthlyDisc, $monthsFromSale);

                        // The company keeps collecting the sold installments for the buyer, from the sale month's one
                        // (it is sold: in the NPV above), and earns its fee on each. Round 2 (Vero's method, the user's
                        // rule for conventions): it started the month after, so the sale month's fee was missing
                        // (study 87: 1 % × 144,971 = 1,449.71 in September 2025).
                        $collAmt = round($installment * $collRate, 2);
                        $collectionMonthly[$mk] = ($collectionMonthly[$mk] ?? 0) + $collAmt;
                    }
                }
            }
        }

        foreach ($allBankSchedules as $schedule) {
            $lastClosingBeforeSec = 0.0;
            $bsExpRunning         = 0.0;  // running BS accrued expense stock for this loan
            $paidAtBeginning      = self::paidAtBeginning($schedule);

            foreach ($schedule as $row) {
                $rowType = $row['row_type'] ?? 'payment';
                $rowDate = Carbon::parse($row['date'])->startOfMonth();
                $mk      = $rowDate->format('Y-m');

                if ($rowType === 'disbursement') {
                    // Sold in the month of the disbursement or the month after: the bank balance at the sale is the
                    // amount the bank lent (no installment has been paid yet). Vero settles the bank loan's balance at
                    // the start of the sale month, the whole loan when it is sold the month it is lent (2026-12-02).
                    if ($rowDate->lte($secDate)) $lastClosingBeforeSec = (float)($row['closing_balance'] ?? 0);
                    continue;
                }

                $closing    = (float)($row['closing_balance'] ?? 0);
                $installment= (float)($row['installment']     ?? 0);

                // Ensure bs_accrued_expense key exists
                $cohortMonthly[$mk]['bs_accrued_expense'] = $cohortMonthly[$mk]['bs_accrued_expense'] ?? 0.0;

                // A capitalised-grace payment row: nothing is paid, the period's interest is added to the bank loan.
                $isBankCapRow = ($rowType !== 'accrual') && !empty($row['is_grace']) && $installment == 0.0;

                if ($rowDate->lt($secDate)) {
                    // a loan repaid before the sale leaves nothing to settle (as Vero); every LoanEngine row has its balance
                    $lastClosingBeforeSec = $closing;
                    if ($paidAtBeginning && $rowType !== 'accrual') {
                        // paid at the beginning (round 2): the period's bank interest is settled — paid or capitalised —
                        // in its first month and expensed over its months: negative (prepaid) until the period ends
                        $bankSlice = (float)($row['monthly_interest'] ?? 0);
                        $settled   = $isBankCapRow
                            ? $closing - (float)($row['opening_balance'] ?? $closing)
                            : self::bankInterestPaid($row);
                        $bsExpRunning += $bankSlice - $settled;
                        foreach (['interest_income','accrued_revenue','principal_collected','outstanding','bank_funding_cost','bs_accrued_revenue','new_disbursements'] as $k) {
                            $cohortMonthly[$mk][$k] = $cohortMonthly[$mk][$k] ?? 0.0;
                        }
                        if (! $isBankCapRow) {
                            $cohortMonthly[$mk]['bank_funding_cost'] += $settled;
                        }
                        $cohortMonthly[$mk]['bs_accrued_expense'] += $bsExpRunning;
                        continue;
                    }
                    if ($isBankCapRow) {
                        $bsExpRunning += (float)($row['monthly_interest'] ?? 0);
                        $bsExpRunning  = 0.0;   // joins the loan balance
                        continue;
                    }
                    if ($rowType === 'accrual') {
                        $bankSlice    = (float)($row['monthly_interest'] ?? 0);
                        $bsExpRunning += $bankSlice;
                        $cohortMonthly[$mk]['bs_accrued_expense'] += $bsExpRunning;
                    } elseif ($installment > 0) {
                        $bankCash     = self::bankInterestPaid($row);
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

                // Principal the cohort's bank loan would have repaid this month (the aggregator removes it
                // from the stream's bank repayments, so the sold cohort's bank loan stops being repaid).
                $cohortMonthly[$mk]['bank_principal_repaid'] = ($cohortMonthly[$mk]['bank_principal_repaid'] ?? 0.0)
                    + (($rowType === 'payment') ? (float) ($row['principal'] ?? 0) : 0.0);

                if ($isBankCapRow) {
                    $bankSlice     = (float)($row['monthly_interest'] ?? 0);
                    $bsExpRunning += $bankSlice;
                    $cohortMonthly[$mk]['bank_funding_cost']        += $bankSlice;          // P&L: earned (expensed), no cash
                    $cohortMonthly[$mk]['bank_funding_cost_cash']    = $cohortMonthly[$mk]['bank_funding_cost_cash'] ?? 0.0;
                    // paid at the beginning (round 2), the whole period's interest joins the loan now, expensed over the period
                    $capitalised   = $paidAtBeginning ? $closing - (float)($row['opening_balance'] ?? $closing) : $bsExpRunning;
                    $cohortMonthly[$mk]['bank_interest_capitalised'] = ($cohortMonthly[$mk]['bank_interest_capitalised'] ?? 0.0) + $capitalised;
                    $bsExpRunning -= $capitalised;                                           // joins the loan balance
                    $cohortMonthly[$mk]['bs_accrued_expense']       += $bsExpRunning;
                    continue;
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
                    // paid at the beginning (round 2): negative (prepaid) until the period ends, so not clipped at 0
                    $bsExpRunning  = $paidAtBeginning ? $bsExpRunning - $bankCash : max(0.0, $bsExpRunning - $bankCash);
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

        // What the seller really carries on its books the day before the sale is the client balance of the cohort.
        // For a cohort sold DURING a capitalised grace period the buyer's installments later repay principal that also
        // contains interest still to be capitalised after the sale: that part is interest the buyer earns, not principal
        // the seller gives up. (For every other loan the two amounts are the same, so nothing changes.)
        $bookPrincipal = (float) ($cohortMonthly[$prevYmKey]['outstanding'] ?? 0);
        if ($bookPrincipal > 0 && ($principalAmounts - $bookPrincipal) > 1.0) {
            $interestInSchedule += ($principalAmounts - $bookPrincipal);
            $principalAmounts    = round($bookPrincipal, 2);
        }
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

    /**
     * Microfinance — rebuilt exactly as the Microfinance pages calculate it. The cohort of a month is everything
     * the company lent that month, from the existing branches AND the new branches:
     *  • disbursement = loan officers (initial + hired) x cases x product mix % x average loan amount
     *  • CLIENT loan: the flat rate all-in with the setup fee, as the pages build it (MicrofinanceLoanSchedule): monthly,
     *    paid at the end, no grace, NO corridor changes (the client rate is locked at origination); the installments paid
     *    in advance are collected in the disbursement month and the rest move earlier (they were sold again with the loan)
     *  • BANK loan (bank-funded products only): its share (mtl_loans_pct, default 80 %) at CBE of the disbursement month
     *    + the microfinance bank margin (margin_micro, default 3 %), following the CBE changes from the disbursement month on.
     */
    private static function rebuildMicrofinanceSchedules(
        object $study, array $ga, int $totalMonths, Carbon $startDate, array $cbeRates, int $disbMonthIdx
    ): array {
        $clientSchedules = [];
        $bankSchedules   = [];
        $totalDisbursed  = 0.0;

        $fundingConfig = DB::table('microfinance_funding_configs')->where('study_id', $study->id)->first();
        $mtlPct        = $fundingConfig ? (json_decode($fundingConfig->mtl_loans_pct ?? '[]', true) ?? []) : [];
        $bankMarginArr = MicrofinanceProjectionController::bankMargins($ga);
        $disbDate      = $startDate->copy()->addMonths($disbMonthIdx)->startOfMonth();

        foreach (self::microfinanceCohortItems($study, $totalMonths, $disbMonthIdx) as $item) {
            $tenor = (int) $item['tenor'];

            $common = [
                'term_months'          => $tenor,
                'disbursement_date'    => $disbDate->format('Y-m-d'),
                'schedule_type'        => 'normal',
                'payment_timing'       => 'end',
                'installment_interval' => 'monthly',
                'step_pct'             => 0,
                'step_interval'        => 'annual',
            ];

            $clientSchedule = MicrofinanceLoanSchedule::client(
                (float) $item['principal'], (float) $item['flat'], (float) $item['setup_fee'], (int) $item['setup_fee_months'], $tenor, $disbDate
            );
            if ($clientSchedule === []) {
                continue;
            }
            $clientSchedules[] = MicrofinanceProjectionController::applyEarlyPaymentToSchedule($clientSchedule, $item['early_count']);
            $totalDisbursed   += $item['principal'];

            if (!in_array($item['funded_by'], ['by_bank', 'by_mtl'], true)) {
                continue;   // an ODA-funded product has no bank loan
            }

            $bankPrincipal = $item['principal'] * (float)($mtlPct[$disbMonthIdx] ?? 80) / 100;
            if ($bankPrincipal > 0) {
                $bankMargin = (float)($bankMarginArr[$disbMonthIdx] ?? 3) / 100;
                try {
                    $bankResult      = LoanEngine::generate(array_merge($common, [
                        'principal'        => $bankPrincipal,
                        'annual_rate'      => ($cbeRates[$disbMonthIdx] ?? 0.22) + $bankMargin,
                        'corridor_changes' => self::buildCorridorChanges($cbeRates, $disbMonthIdx, $totalMonths, $startDate, $bankMargin),
                    ]));
                    $bankSchedules[] = $bankResult['schedule'] ?? [];
                } catch (\Throwable $e) {
                    \Log::error("SecuritizationCalculator Microfinance bank schedule error: " . $e->getMessage());
                }
            }
        }

        return [$clientSchedules, $bankSchedules, $totalDisbursed];
    }

    /**
     * Every loan group the company disburses in one month, as the Microfinance pages work them out
     * (existing branches: loan officers of the config x the product rows; new branches: their own officers and product mix).
     * The Microfinance funding page and its loan report show the same loans (2026-12-02).
     * @return array<int, array{product_name:string, loans:float, principal:float, flat:float, setup_fee:float, setup_fee_months:int, tenor:int, early_count:int, funded_by:string}>
     */
    public static function microfinanceCohortItems(object $study, int $totalMonths, int $disbMonthIdx): array
    {
        $items = [];
        $mi    = $disbMonthIdx;

        // ── Existing branches ────────────────────────────────────────────────
        // before the operation start nobody is hired: a hire stored there is ignored, as the Microfinance pages do
        $operationStart = OperationStart::index($study);

        $config = DB::table('microfinance_projection_configs')->where('study_id', $study->id)->first();
        if ($config) {
            $totalLoans = 0;
            foreach ((json_decode($config->loan_officers_hiring ?? '[]', true) ?? []) as $lo) {
                $cum = (int)($lo['initial_count'] ?? 0);
                for ($k = $operationStart; $k <= $mi; $k++) {
                    $cum += (int)(($lo['hiring'] ?? [])[$k] ?? 0);
                }
                $totalLoans += $cum * (int)(($lo['cases'] ?? [])[$mi] ?? 0);
            }

            $rows = DB::table('microfinance_projection_rows')
                ->where('study_id', $study->id)->where('scope_type', 'all_branches')->orderBy('row_order')->get();
            foreach ($rows as $row) {
                $mix   = json_decode($row->product_mix_monthly ?? '[]', true) ?? [];
                $avg   = json_decode($row->avg_amount_monthly ?? '[]', true) ?? [];
                $flat  = json_decode($row->flat_rate_monthly ?? '[]', true) ?? [];
                $fee   = json_decode($row->setup_fee_rate_monthly ?? 'null', true) ?? [];
                $feeMo = json_decode($row->setup_fee_duration_monthly ?? 'null', true) ?? [];
                // no rounding of the loans, as the page (MicrofinanceProjectionController::productLoans)
                $loans = MicrofinanceProjectionController::productLoans($totalLoans, (float)($mix[$mi] ?? 0) / 100);
                $avgL  = (float)($avg[$mi] ?? 0);
                if ($loans <= 0 || $avgL <= 0) continue;
                $items[] = [
                    'product_name' => (string) $row->product_name, 'loans' => $loans,
                    'principal' => $loans * $avgL, 'flat' => (float)($flat[$mi] ?? 30),
                    'setup_fee' => (float)($fee[$mi] ?? 1), 'setup_fee_months' => (int) round((float)($feeMo[$mi] ?? 12)),
                    'tenor' => (int)$row->tenor_months, 'early_count' => (int)$row->early_payment_installments_count,
                    'funded_by' => (string)$row->funded_by,
                ];
            }
        }

        // ── New branches ─────────────────────────────────────────────────────
        $nb = DB::table('microfinance_new_branch_configs')
            ->where('study_id', $study->id)->where('scope_type', 'all_branches')->first();
        if ($nb) {
            $hiringList = json_decode($nb->new_loan_officers_hiring ?? '[]', true) ?? [];
            $casesList  = json_decode($nb->new_loan_officers_cases  ?? '[]', true) ?? [];
            $totalLoans = 0;
            foreach ($hiringList as $idx => $entry) {
                $cum = (int)($entry['initial_count'] ?? 0);
                for ($k = $operationStart; $k <= $mi; $k++) {
                    $cum += (int)(($entry['hiring_by_month'] ?? [])[$k] ?? 0);
                }
                $totalLoans += $cum * (int)((($casesList[$idx] ?? [])['cases_by_month'] ?? [])[$mi] ?? 0);
            }
            foreach ((json_decode($nb->product_mix_config ?? '[]', true) ?? []) as $r) {
                $avg   = $r['avg_amount_monthly'] ?? array_fill(0, $totalMonths, (float)($r['avg_loan_amount'] ?? 0));
                $mix   = $r['product_mix_monthly'] ?? [];
                $flat  = $r['flat_rate_monthly'] ?? [];
                // no rounding of the loans, as the page (MicrofinanceProjectionController::productLoans)
                $loans = MicrofinanceProjectionController::productLoans($totalLoans, (float)($mix[$mi] ?? 0) / 100);
                $avgL  = (float)($avg[$mi] ?? 0);
                if ($loans <= 0 || $avgL <= 0) continue;
                $items[] = [
                    'product_name' => (string) ($r['product_name'] ?? ''), 'loans' => $loans,
                    'principal' => $loans * $avgL, 'flat' => (float)($flat[$mi] ?? 30),
                    'setup_fee' => (float)(($r['setup_fee_rate_monthly'] ?? [])[$mi] ?? 1),
                    'setup_fee_months' => (int) round((float)(($r['setup_fee_duration_monthly'] ?? [])[$mi] ?? 12)),
                    'tenor' => (int)($r['tenor_months'] ?? 12), 'early_count' => (int)($r['early_payment_installments_count'] ?? 0),
                    'funded_by' => (string)($r['funded_by'] ?? 'by_odas'),
                ];
            }
        }

        return $items;
    }

    /**
     * Consumer Finance — rebuilt exactly as the Consumer Finance page calculates it:
     *  • CLIENT loan: the flat rate of the disbursement month converted to a decreasing rate, normal schedule,
     *    monthly, paid at the end, NO corridor changes (the client rate is locked at origination).
     *  • BANK loan: its share (funding_loans_pct, default 80 %) at CBE of the disbursement month + margin_consumer
     *    (default 3 %), following the CBE changes from the disbursement month on. Only products funded By MTLs
     *    borrow from the bank; a product funded By ODAs draws its share on the ODA
     *    (ConsumerFinanceProjectionController::fundingShares).
     */
    private static function rebuildConsumerFinanceSchedules(
        object $study, array $ga, int $totalMonths, Carbon $startDate, array $cbeRates, int $disbMonthIdx
    ): array {
        $bankMarginArr = $ga['margin_consumer'] ?? array_fill(0, $totalMonths, 3);
        $rows = DB::table('consumer_finance_projection_rows')
            ->where('study_id', $study->id)->orderBy('row_order')->get();

        $clientSchedules = [];
        $bankSchedules   = [];
        $totalDisbursed  = 0.0;
        $disbDate        = $startDate->copy()->addMonths($disbMonthIdx)->startOfMonth();

        foreach ($rows as $row) {
            $portfolioByMonth = json_decode($row->portfolio_by_year   ?? '[]', true) ?? [];
            $flatRates        = json_decode($row->flat_rate_monthly   ?? '[]', true) ?? [];
            $fundingLoansPct  = json_decode($row->funding_loans_pct   ?? '[]', true) ?? [];
            $fundingOdaPct    = json_decode($row->funding_oda_pct     ?? '[]', true) ?? [];

            $principal = (float)($portfolioByMonth[$disbMonthIdx] ?? 0);
            if ($principal <= 0) continue;

            $tenor       = (int)($row->tenor_months ?? 24);
            // no grace period on a consumer finance loan (phase 4; a grace saved before is not read)
            $grace       = 0;
            $amortMonths = max(1, $tenor);
            // a month with nothing saved takes the month before it, as the consumer finance calculation (round 3)
            $flatRate    = MonthlySeries::valueAt($flatRates, $disbMonthIdx, 30);
            $decAnnual   = \App\Http\Controllers\ConsumerFinanceProjectionController::flatToDecreasing($flatRate, $amortMonths);

            $common = [
                'term_months'          => $tenor,
                'grace_months'         => $grace,
                'disbursement_date'    => $disbDate->format('Y-m-d'),
                'schedule_type'        => 'normal',
                'payment_timing'       => 'end',
                'installment_interval' => 'monthly',
                'step_pct'             => 0,
                'step_interval'        => 'annual',
            ];

            try {
                $clientResult      = LoanEngine::generate(array_merge($common, [
                    'principal'        => $principal,
                    'annual_rate'      => $decAnnual,
                    'corridor_changes' => [],
                ]));
                $clientSchedules[] = $clientResult['schedule'] ?? [];
                $totalDisbursed   += $principal;
            } catch (\Throwable $e) {
                \Log::error("SecuritizationCalculator Consumer Finance client schedule error: " . $e->getMessage());
                continue;
            }

            $bankShare     = \App\Http\Controllers\ConsumerFinanceProjectionController::fundingShares(
                $row->funded_by ?? 'by_bank', $fundingLoansPct, $fundingOdaPct, $disbMonthIdx
            )['bank'];
            $bankPrincipal = round($principal * $bankShare, 2);
            if ($bankPrincipal > 0) {
                $bankMargin = MonthlySeries::valueAt($bankMarginArr, $disbMonthIdx, 3) / 100;
                $bankRate   = ($cbeRates[$disbMonthIdx] ?? 0.22) + $bankMargin;
                try {
                    $bankResult      = LoanEngine::generate(array_merge($common, [
                        'principal'        => $bankPrincipal,
                        'annual_rate'      => $bankRate,
                        'corridor_changes' => self::buildCorridorChanges($cbeRates, $disbMonthIdx, $totalMonths, $startDate, $bankMargin),
                    ]));
                    $bankSchedules[] = $bankResult['schedule'] ?? [];
                } catch (\Throwable $e) {
                    \Log::error("SecuritizationCalculator Consumer Finance bank schedule error: " . $e->getMessage());
                }
            }
        }

        return [$clientSchedules, $bankSchedules, $totalDisbursed];
    }

    // ─────────────────────────────────────────────────────────────────────────
    //  GENERIC LOAN-BASED SCHEDULE REBUILDER
    //  Shared by Leasing, Ijara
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
                // the bank's share is lent with the client loan's payment timing, as the Leasing and Ijara pages lend it
                // (a loan paid at the beginning was rebuilt paid at the end: the last month was out by one installment)
                $bankParams = array_merge($params, [
                    'principal'        => $bankPrincipal,
                    'annual_rate'      => $bankRate,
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
            // a month with nothing saved takes the month before it (App\Support\MonthlySeries), like the GA page
            $rates[] = (MonthlySeries::valueAt($corridor, $i, 22) + MonthlySeries::valueAt($changes, $i, 0)) / 100;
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