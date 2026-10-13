<?php

namespace App\Http\Controllers;

use App\Models\FinancialStudy;
use App\Services\LoanEngine;
use App\Services\StudySectionStatus;
use App\Services\SecuritizationCalculator;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

/**
 * FinVero NBFS — Securitization Controller
 *
 * Architecture:
 *  - securitization_configs  : one row per entry the user creates
 *  - securitization_results  : calculated summary per config row
 *
 * The "tagging" is VIRTUAL — we never touch source stream tables.
 * Deleting a config row is all that's needed to fully revert.
 *
 * Eligible streams: leasing, ijara_mortgage, portfolio_mortgage,
 *                   micro_finance, consumer_finance
 * (Direct Factoring removed — short-term product, not eligible for securitization)
 *
 * Calculation flow per config row:
 *  1. Regenerate loan schedules for the disbursement cohort (same as Loan Report)
 *  2. Filter rows from securitization_date onward
 *  3. NPV = Σ [ installment / (1 + monthly_rate)^t ]
 *  4. Schedule Amounts = Σ remaining installments
 *  5. Interest in schedule = Σ interest column from sec. date onward
 *  6. Profit/Loss = npv − (schedule_amounts − interest_in_schedule)
 *                 = npv − principal_amounts_in_schedule
 *  7. Settlement Expense = bank_facility_balance_at_sec_date × mtl_early_settlement_rate
 *  8. Collection Revenue (monthly) = each period's installment × collection_revenue_rate
 *  9. Securitization Expense = fixed amount, expensed in securitization month
 */
class SecuritizationController extends Controller
{
    // ── Streams that can be securitized ──────────────────────────────────────
    const ELIGIBLE_STREAMS = [
        'leasing',
        'ijara_mortgage',
        'portfolio_mortgage',
        'micro_finance',
        'consumer_finance',
    ];

    // ─────────────────────────────────────────────────────────────────────────
    //  HELPERS
    // ─────────────────────────────────────────────────────────────────────────

    private function resolveStudy($companyId, $studyId): array
    {
        $company = DB::table('companies')->where('id', $companyId)->first();
        $study   = DB::table('financial_studies')->where('id', $studyId)->where('company_id', $companyId)->firstOrFail();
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
            $rates[] = ((float)($corridor[$i] ?? 22) + (float)($changes[$i] ?? 0)) / 100;
        }
        return $rates;
    }

    // ─────────────────────────────────────────────────────────────────────────
    //  INDEX (GET)
    // ─────────────────────────────────────────────────────────────────────────

    public function index($companyId, $studyId)
    {
        [$company, $study] = $this->resolveStudy($companyId, $studyId);

        $revenueStreams = json_decode($study->products ?? '[]', true) ?? [];

        // Active streams that are also securitization-eligible
        $eligibleStreams = array_values(array_intersect($revenueStreams, self::ELIGIBLE_STREAMS));

        // Load saved configs
        $configs = DB::table('securitization_configs')
            ->where('study_id', $studyId)
            ->orderBy('row_order')
            ->get()
            ->map(fn($c) => [
                'id'                      => $c->id,
                'revenue_stream'          => $c->revenue_stream,
                'disbursement_date'       => $c->disbursement_date,
                'securitization_date'     => $c->securitization_date,
                'annual_discount_rate'    => (float)$c->annual_discount_rate,
                'collection_revenue_rate' => (float)$c->collection_revenue_rate,
                'mtl_early_settlement_rate' => (float)$c->mtl_early_settlement_rate,
                'securitization_expense'  => (float)$c->securitization_expense,
                'row_order'               => $c->row_order,
            ])
            ->toArray();

        // Load calculated results
        $results = DB::table('securitization_results')
            ->where('study_id', $studyId)
            ->get()
            ->keyBy('config_id')
            ->map(fn($r) => [
                'config_id'                    => $r->config_id,
                'revenue_stream'               => $r->revenue_stream,
                'disbursement_date'            => $r->disbursement_date,
                'securitization_date'          => $r->securitization_date,
                'disbursement_amount'          => (float)$r->disbursement_amount,
                'schedule_amounts'             => (float)$r->schedule_amounts,
                'net_present_value'            => (float)$r->net_present_value,
                'interest_in_schedule'         => (float)$r->interest_in_schedule,
                'profit_or_loss'               => (float)$r->profit_or_loss,
                'collection_revenue_total'     => (float)$r->collection_revenue_total,
                'collection_revenue_monthly'   => json_decode($r->collection_revenue_monthly ?? '{}', true) ?? [],
                'settlement_expense'           => (float)$r->settlement_expense,
                'securitization_expense'       => (float)$r->securitization_expense,
                'bank_facility_balance_at_sec' => (float)$r->bank_facility_balance_at_sec,
            ])
            ->toArray();

        $sectionStatus = StudySectionStatus::forStudy((int)$studyId);

        return Inertia::render('FinancialStudies/Sales/SecuritizationProjection', [
            'company'         => ['id' => $company->id, 'name' => $company->name],
            'study'           => [
                'id'               => $study->id,
                'name'             => $study->name,
                'study_start_date' => $study->study_start_date,
                'duration_years'   => (int)($study->duration_years ?? 1),
            ],
            'revenueStreams'   => $revenueStreams,
            'eligibleStreams'  => $eligibleStreams,
            'configs'         => array_values($configs),
            'results'         => $results,
            'sectionStatuses' => $sectionStatus,
        ]);
    }

    // ─────────────────────────────────────────────────────────────────────────
    //  SAVE (POST)
    // ─────────────────────────────────────────────────────────────────────────

    public function save(Request $request, $companyId, $studyId)
    {
        [$company, $study] = $this->resolveStudy($companyId, $studyId);

        $rows = $request->input('rows', []);

        // Wipe and rewrite all configs for this study
        DB::table('securitization_configs')->where('study_id', $studyId)->delete();

        foreach ($rows as $order => $row) {
            $stream = $row['revenue_stream'] ?? '';
            if (!in_array($stream, self::ELIGIBLE_STREAMS)) continue;

            DB::table('securitization_configs')->insert([
                'study_id'                  => $studyId,
                'revenue_stream'            => $stream,
                'disbursement_date'         => $row['disbursement_date'] ?? '',
                'securitization_date'       => $row['securitization_date'] ?? now()->format('Y-m-d'),
                'annual_discount_rate'      => (float)($row['annual_discount_rate'] ?? 10),
                'collection_revenue_rate'   => (float)($row['collection_revenue_rate'] ?? 0),
                'mtl_early_settlement_rate' => (float)($row['mtl_early_settlement_rate'] ?? 0),
                'securitization_expense'    => (float)($row['securitization_expense'] ?? 0),
                'row_order'                 => $order,
                'created_at'               => now(),
                'updated_at'               => now(),
            ]);
        }

        StudySectionStatus::markSaved($studyId, 'securitization');

        return back()->with('success', 'Securitization configuration saved.');
    }

    // ─────────────────────────────────────────────────────────────────────────
    //  CALCULATE (POST)
    // ─────────────────────────────────────────────────────────────────────────

    public function calculate(Request $request, $companyId, $studyId)
    {
        // Validate configs exist before delegating
        $exists = DB::table('securitization_configs')->where('study_id', $studyId)->exists();
        if (!$exists) {
            return back()->withErrors(['error' => 'No securitization rows to calculate. Please save first.']);
        }

        // Delegate all calculation logic to the shared service
        SecuritizationCalculator::recalculateForStudy((int)$studyId);

        return back()->with('success', 'Securitization calculated successfully.');
    }

    // ─────────────────────────────────────────────────────────────────────────
    //  CORE CALCULATION ENGINE — one config row
    // ─────────────────────────────────────────────────────────────────────────

    private function calculateOneConfig(
        object $config,
        object $study,
        array  $ga,
        int    $totalMonths,
        Carbon $startDate,
        array  $cbeRates
    ): array {
        $stream         = $config->revenue_stream;
        $disbYearMonth  = $config->disbursement_date;       // e.g. "2026-01"
        $secDate        = Carbon::parse($config->securitization_date)->startOfMonth();
        $discountRate   = (float)$config->annual_discount_rate / 100;        // e.g. 0.10
        $monthlyDisc    = $discountRate / 12;
        $collRate       = (float)$config->collection_revenue_rate / 100;
        $settlRate      = (float)$config->mtl_early_settlement_rate / 100;

        // Which study month index is the disbursement month?
        [$disbYear, $disbMonth] = explode('-', $disbYearMonth);
        $disbCarbon   = Carbon::create((int)$disbYear, (int)$disbMonth, 1);
        $disbMonthIdx = (int)$startDate->diffInMonths($disbCarbon);

        // Rebuild loan schedules for every row in the chosen stream
        $allClientSchedules = [];
        $allBankSchedules   = [];
        $totalDisbursed     = 0.0;

        switch ($stream) {
            case 'leasing':
                [$allClientSchedules, $allBankSchedules, $totalDisbursed] =
                    $this->rebuilLeasingSchedules($study, $ga, $totalMonths, $startDate, $cbeRates, $disbMonthIdx);
                break;

            case 'ijara_mortgage':
                [$allClientSchedules, $allBankSchedules, $totalDisbursed] =
                    $this->rebuildIjaraSchedules($study, $ga, $totalMonths, $startDate, $cbeRates, $disbMonthIdx);
                break;

            case 'portfolio_mortgage':
                [$allClientSchedules, $allBankSchedules, $totalDisbursed] =
                    $this->rebuildPortfolioMortgageSchedules($study, $ga, $totalMonths, $startDate, $cbeRates, $disbMonthIdx);
                break;

            case 'micro_finance':
                [$allClientSchedules, $allBankSchedules, $totalDisbursed] =
                    $this->rebuildMicrofinanceSchedules($study, $ga, $totalMonths, $startDate, $cbeRates, $disbMonthIdx);
                break;

            case 'direct_factoring':
                [$allClientSchedules, $allBankSchedules, $totalDisbursed] =
                    $this->rebuildDirectFactoringSchedules($study, $ga, $totalMonths, $startDate, $cbeRates, $disbMonthIdx);
                break;

            case 'consumer_finance':
                // Placeholder — same pattern as leasing when consumer finance is built
                [$allClientSchedules, $allBankSchedules, $totalDisbursed] = [[], [], 0.0];
                break;
        }

        // ── Aggregate remaining installments from securitization date onward ──
        $scheduleAmounts    = 0.0;
        $interestInSchedule = 0.0;
        $npv                = 0.0;
        $bankBalanceAtSec   = 0.0;

        // Collection revenue: keyed by 'YYYY-MM' => amount
        $collectionMonthly = [];

        // Process client schedules
        foreach ($allClientSchedules as $schedule) {
            $periodCount = 0; // periods after securitization date for NPV discounting

            foreach ($schedule as $row) {
                if (($row['row_type'] ?? '') === 'disbursement') continue;

                $rowDate = Carbon::parse($row['date'])->startOfMonth();

                // NPV and schedule amounts include all rows from secDate onward.
                // Collection revenue starts from the month AFTER secDate — in the
                // securitization month the company still collects; the SPV takes over
                // from the next month.
                if ($rowDate->lt($secDate)) {
                    continue;
                }

                $isCollectionMonth = $rowDate->gt($secDate);

                $rowType     = $row['row_type'] ?? 'payment';
                $installment = (float)($row['installment'] ?? 0);
                $interest    = (float)($row['interest_payment'] ?? 0);

                // For accrual rows (quarterly/semi-annual non-payment months),
                // the interest is in accrued_interest and installment is 0
                if ($rowType === 'accrual') {
                    $interest    = (float)($row['accrued_interest'] ?? 0);
                    $installment = 0.0;
                }

                if ($installment > 0) {
                    $periodCount++;
                    $scheduleAmounts    += $installment;
                    $interestInSchedule += $interest;

                    // NPV: discount each installment back to securitization date
                    $npv += $installment / pow(1 + $monthlyDisc, $periodCount);

                    // Collection revenue starts the month AFTER securitization
                    if ($isCollectionMonth) {
                        $monthKey = $rowDate->format('Y-m');
                        $collAmt  = round($installment * $collRate, 2);
                        $collectionMonthly[$monthKey] = ($collectionMonthly[$monthKey] ?? 0) + $collAmt;
                    }
                }
            }
        }

        // Process bank schedules — find outstanding balance at securitization date.
        // We want the closing_balance of the LAST row before secDate for each loan's
        // bank schedule — that is the remaining principal owed to the bank at sec date.
        // We must NOT sum all closing_balances before secDate (each row carries a
        // different running balance — summing them massively overstates the amount).
        foreach ($allBankSchedules as $schedule) {
            $lastClosingBeforeSec = 0.0;
            foreach ($schedule as $row) {
                if (($row['row_type'] ?? '') === 'disbursement') continue;

                $rowDate = Carbon::parse($row['date'])->startOfMonth();

                if ($rowDate->lt($secDate)) {
                    // Keep overwriting — we want only the LAST closing balance before secDate
                    $closing = (float)($row['closing_balance'] ?? 0);
                    if ($closing > 0) {
                        $lastClosingBeforeSec = $closing;
                    }
                    continue;
                }
                break; // Past securitization date — stop
            }
            $bankBalanceAtSec += $lastClosingBeforeSec;
        }

        // ── Final calculations ────────────────────────────────────────────────
        // Principal Amounts = Schedule Amounts − Interest in Schedule
        // Profit / Loss = NPV − Principal Amounts
        $profitOrLoss       = round($npv - ($scheduleAmounts - $interestInSchedule), 2);
        $settlementExpense  = round($bankBalanceAtSec * $settlRate, 2);
        $collTotal          = round(array_sum($collectionMonthly), 2);

        return [
            'disbursement_amount'          => round($totalDisbursed, 2),
            'schedule_amounts'             => round($scheduleAmounts, 2),
            'net_present_value'            => round($npv, 2),
            'interest_in_schedule'         => round($interestInSchedule, 2),
            'profit_or_loss'               => $profitOrLoss,
            'collection_revenue_total'     => $collTotal,
            'collection_revenue_monthly'   => $collectionMonthly,
            'settlement_expense'           => $settlementExpense,
            'bank_facility_balance_at_sec' => round($bankBalanceAtSec, 2),
        ];
    }

    // ─────────────────────────────────────────────────────────────────────────
    //  STREAM SCHEDULE REBUILDERS
    //  Each returns: [clientSchedules[], bankSchedules[], totalDisbursed]
    //  Only builds schedules for loans disbursed in $disbMonthIdx
    // ─────────────────────────────────────────────────────────────────────────

    private function rebuilLeasingSchedules(
        object $study, array $ga, int $totalMonths, Carbon $startDate, array $cbeRates, int $disbMonthIdx
    ): array {
        $bankMarginArr = $ga['margin_leasing'] ?? array_fill(0, $totalMonths, 2);

        $rows = DB::table('leasing_projection_rows')
            ->where('study_id', $study->id)
            ->orderBy('row_order')
            ->get();

        return $this->rebuildLoanBasedSchedules(
            $rows, $totalMonths, $startDate, $cbeRates, $bankMarginArr, $disbMonthIdx,
            fn($row) => [
                'portfolio_by_month' => json_decode($row->portfolio_by_year ?? '[]', true) ?? [],
                'payment_timing'     => $row->loan_nature === 'fixed_at_beginning' ? 'begin' : 'end',
                'tenor_months'       => (int)$row->tenor_months,
                'grace_months'       => (int)$row->grace_months,
                'spread_rate'        => (float)$row->spread_rate,
                'installment_interval' => $row->installment_interval,
                'schedule_type'      => $row->loan_type,
                'step_pct'           => (float)$row->step_pct,
                'step_interval'      => $row->installment_interval_step,
                'funding_loans_pct'  => json_decode($row->funding_loans_pct ?? '[]', true) ?? [],
            ]
        );
    }

    private function rebuildIjaraSchedules(
        object $study, array $ga, int $totalMonths, Carbon $startDate, array $cbeRates, int $disbMonthIdx
    ): array {
        $bankMarginArr = $ga['margin_ijara_mortgage'] ?? array_fill(0, $totalMonths, 2);

        $rows = DB::table('ijara_projection_rows')
            ->where('study_id', $study->id)
            ->orderBy('row_order')
            ->get();

        return $this->rebuildLoanBasedSchedules(
            $rows, $totalMonths, $startDate, $cbeRates, $bankMarginArr, $disbMonthIdx,
            fn($row) => [
                'portfolio_by_month' => json_decode($row->portfolio_by_year ?? '[]', true) ?? [],
                'payment_timing'     => $row->loan_nature === 'fixed_at_beginning' ? 'begin' : 'end',
                'tenor_months'       => (int)$row->tenor_months,
                'grace_months'       => (int)$row->grace_months,
                'spread_rate'        => (float)$row->spread_rate,
                'installment_interval' => $row->installment_interval,
                'schedule_type'      => $row->loan_type,
                'step_pct'           => (float)$row->step_pct,
                'step_interval'      => $row->installment_interval_step,
                'funding_loans_pct'  => json_decode($row->funding_loans_pct ?? '[]', true) ?? [],
            ]
        );
    }

    private function rebuildPortfolioMortgageSchedules(
        object $study, array $ga, int $totalMonths, Carbon $startDate, array $cbeRates, int $disbMonthIdx
    ): array {
        $bankMarginArr = $ga['margin_portfolio_mortgage'] ?? array_fill(0, $totalMonths, 2);

        $rows = DB::table('portfolio_mortgage_projection_rows')
            ->where('study_id', $study->id)
            ->orderBy('row_order')
            ->get();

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
            $fundingLoanRate = json_decode($row->funding_loans_rate ?? '[]', true) ?? [];

            if ($principal <= 0) continue;

            $cbeNet     = $cbeRates[$purchaseMonthIdx] ?? 0.22;
            $annualRate = $cbeNet + $spreadRate;
            $disbDate   = $startDate->copy()->addMonths($purchaseMonthIdx)->startOfMonth();

            $corridorChanges = $this->buildCorridorChanges($cbeRates, $purchaseMonthIdx, $totalMonths, $startDate, $spreadRate);

            try {
                $clientResult = LoanEngine::generate([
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
                \Log::error("SecuritizationCtrl PM client schedule error: " . $e->getMessage());
            }

            // Bank loan
            $loanPct       = (float)($fundingLoanPct[$purchaseMonthIdx] ?? 80) / 100;
            $bankPrincipal = $principal * $loanPct;
            $bankRate      = ($cbeNet + ((float)($bankMarginArr[$purchaseMonthIdx] ?? 2) / 100));

            if ($bankPrincipal > 0) {
                $bankCorridorChanges = $this->buildCorridorChanges($cbeRates, $purchaseMonthIdx, $totalMonths, $startDate, (float)($bankMarginArr[$purchaseMonthIdx] ?? 2) / 100);
                try {
                    $bankResult = LoanEngine::generate([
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
                        'margin'               => (float)($bankMarginArr[$purchaseMonthIdx] ?? 2) / 100,
                    ]);
                    $bankSchedules[] = $bankResult['schedule'] ?? [];
                } catch (\Throwable $e) {
                    \Log::error("SecuritizationCtrl PM bank schedule error: " . $e->getMessage());
                }
            }

            $totalDisbursed += $principal;
        }

        return [$clientSchedules, $bankSchedules, $totalDisbursed];
    }

    private function rebuildMicrofinanceSchedules(
        object $study, array $ga, int $totalMonths, Carbon $startDate, array $cbeRates, int $disbMonthIdx
    ): array {
        $rows = DB::table('microfinance_projection_rows')
            ->where('study_id', $study->id)
            ->orderBy('row_order')
            ->get();

        $config = DB::table('microfinance_projection_configs')
            ->where('study_id', $study->id)
            ->first();

        $clientSchedules = [];
        $bankSchedules   = [];
        $totalDisbursed  = 0.0;

        if (!$config) return [$clientSchedules, $bankSchedules, $totalDisbursed];

        $fundingLoanRate = json_decode($config->funding_loans_rate ?? '[]', true) ?? [];
        $fundingLoanPct  = json_decode($config->funding_loans_pct  ?? '[]', true) ?? [];

        foreach ($rows as $row) {
            $portfolioByMonth = json_decode($row->portfolio_by_year ?? '[]', true) ?? [];
            $avgByMonth       = json_decode($row->avg_amount_monthly ?? '[]', true) ?? [];
            $flatRateByMonth  = json_decode($row->flat_rate_monthly ?? '[]', true) ?? [];

            $monthlyPortfolio = (float)($portfolioByMonth[$disbMonthIdx] ?? 0);
            if ($monthlyPortfolio <= 0) continue;

            $avgAmount  = (float)($avgByMonth[$disbMonthIdx] ?? 0);
            if ($avgAmount <= 0) continue;

            $loanCount  = (int)round($monthlyPortfolio / $avgAmount);
            $flatRate   = (float)($flatRateByMonth[$disbMonthIdx] ?? 2) / 100; // monthly flat
            $annualRate = $flatRate * 12; // approximate annual for LoanEngine

            $disbDate = $startDate->copy()->addMonths($disbMonthIdx)->startOfMonth();

            // Build one representative schedule then scale up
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

                // Scale by loan count
                $scaled = array_map(function ($r) use ($loanCount) {
                    return array_merge($r, [
                        'opening_balance'  => (float)$r['opening_balance']  * $loanCount,
                        'installment'      => (float)$r['installment']      * $loanCount,
                        'interest_payment' => (float)$r['interest_payment'] * $loanCount,
                        'accrued_interest' => (float)($r['accrued_interest'] ?? 0) * $loanCount,
                        'closing_balance'  => (float)$r['closing_balance']  * $loanCount,
                        'disbursement'     => (float)$r['disbursement']     * $loanCount,
                    ]);
                }, $clientResult['schedule'] ?? []);

                $clientSchedules[] = $scaled;
                $totalDisbursed   += $monthlyPortfolio;

            } catch (\Throwable $e) {
                \Log::error("SecuritizationCtrl Microfinance schedule error: " . $e->getMessage());
            }

            // Bank loan
            $loanPct       = (float)($fundingLoanPct[$disbMonthIdx] ?? 70) / 100;
            $bankPrincipal = $monthlyPortfolio * $loanPct;
            $bankRateAnn   = (float)($fundingLoanRate[$disbMonthIdx] ?? 25) / 100;

            if ($bankPrincipal > 0) {
                try {
                    $bankResult = LoanEngine::generate([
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
                    \Log::error("SecuritizationCtrl Microfinance bank schedule error: " . $e->getMessage());
                }
            }
        }

        return [$clientSchedules, $bankSchedules, $totalDisbursed];
    }

    private function rebuildDirectFactoringSchedules(
        object $study, array $ga, int $totalMonths, Carbon $startDate, array $cbeRates, int $disbMonthIdx
    ): array {
        $bankMarginArr = $ga['margin_direct_factoring'] ?? array_fill(0, $totalMonths, 2);

        $rows = DB::table('direct_factoring_projection_rows')
            ->where('study_id', $study->id)
            ->orderBy('row_order')
            ->get();

        $clientSchedules = [];
        $bankSchedules   = [];
        $totalDisbursed  = 0.0;

        foreach ($rows as $row) {
            $faceValueByMonth = json_decode($row->face_value_monthly ?? '[]', true) ?? [];
            $faceValue        = (float)($faceValueByMonth[$disbMonthIdx] ?? 0);
            if ($faceValue <= 0) continue;

            $tenorDays   = (int)($row->invoice_tenor_days ?? 90);
            $tenorMonths = (int)ceil($tenorDays / 30);
            $spreadRate  = (float)$row->spread_rate / 100;
            $cbeNet      = $cbeRates[$disbMonthIdx] ?? 0.22;
            $annualRate  = $cbeNet + $spreadRate;
            $disbDate    = $startDate->copy()->addMonths($disbMonthIdx)->startOfMonth();

            $corridorChanges = $this->buildCorridorChanges($cbeRates, $disbMonthIdx, $totalMonths, $startDate, $spreadRate);

            try {
                $clientResult = LoanEngine::generate([
                    'principal'            => $faceValue,
                    'annual_rate'          => $annualRate,
                    'term_months'          => max(1, $tenorMonths),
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
                $totalDisbursed   += $faceValue;
            } catch (\Throwable $e) {
                \Log::error("SecuritizationCtrl DF client schedule error: " . $e->getMessage());
            }

            // Bank loan
            $fundingLoanPct = json_decode($row->funding_loans_pct ?? '[]', true) ?? [];
            $loanPct        = (float)($fundingLoanPct[$disbMonthIdx] ?? 80) / 100;
            $bankPrincipal  = $faceValue * $loanPct;
            $bankMargin     = (float)($bankMarginArr[$disbMonthIdx] ?? 2) / 100;
            $bankRate       = $cbeNet + $bankMargin;

            if ($bankPrincipal > 0) {
                $bankCorridorChanges = $this->buildCorridorChanges($cbeRates, $disbMonthIdx, $totalMonths, $startDate, $bankMargin);
                try {
                    $bankResult = LoanEngine::generate([
                        'principal'            => $bankPrincipal,
                        'annual_rate'          => $bankRate,
                        'term_months'          => max(1, $tenorMonths),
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
                    \Log::error("SecuritizationCtrl DF bank schedule error: " . $e->getMessage());
                }
            }
        }

        return [$clientSchedules, $bankSchedules, $totalDisbursed];
    }

    // ─────────────────────────────────────────────────────────────────────────
    //  GENERIC LOAN-BASED SCHEDULE REBUILDER
    //  Used by Leasing and Ijara which share the same row schema
    // ─────────────────────────────────────────────────────────────────────────

    private function rebuildLoanBasedSchedules(
        $rows,
        int    $totalMonths,
        Carbon $startDate,
        array  $cbeRates,
        array  $bankMarginArr,
        int    $disbMonthIdx,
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

            $corridorChanges = $this->buildCorridorChanges($cbeRates, $disbMonthIdx, $totalMonths, $startDate, $spreadRate);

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
                $clientResult    = LoanEngine::generate($params);
                $clientSchedules[] = $clientResult['schedule'] ?? [];
                $totalDisbursed  += $principal;
            } catch (\Throwable $e) {
                \Log::error("SecuritizationCtrl client schedule error ({$row->id}): " . $e->getMessage());
                continue;
            }

            // Bank loan
            $fundingLoansPct = $mapped['funding_loans_pct'];
            $loanPct         = (float)($fundingLoansPct[$disbMonthIdx] ?? 80) / 100;
            $bankPrincipal   = $principal * $loanPct;
            $bankMargin      = (float)($bankMarginArr[$disbMonthIdx] ?? 2) / 100;
            $bankRate        = $cbeNet + $bankMargin;

            if ($bankPrincipal > 0) {
                $bankCorridorChanges = $this->buildCorridorChanges($cbeRates, $disbMonthIdx, $totalMonths, $startDate, $bankMargin);
                $bankParams = array_merge($params, [
                    'principal'        => $bankPrincipal,
                    'annual_rate'      => $bankRate,
                    'payment_timing'   => 'end',
                    'corridor_changes' => $bankCorridorChanges,
                    'margin'           => $bankMargin,
                ]);

                try {
                    $bankResult    = LoanEngine::generate($bankParams);
                    $bankSchedules[] = $bankResult['schedule'] ?? [];
                } catch (\Throwable $e) {
                    \Log::error("SecuritizationCtrl bank schedule error ({$row->id}): " . $e->getMessage());
                }
            }
        }

        return [$clientSchedules, $bankSchedules, $totalDisbursed];
    }

    // ─────────────────────────────────────────────────────────────────────────
    //  BUILD CORRIDOR CHANGES ARRAY (shared helper)
    // ─────────────────────────────────────────────────────────────────────────

    private function buildCorridorChanges(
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