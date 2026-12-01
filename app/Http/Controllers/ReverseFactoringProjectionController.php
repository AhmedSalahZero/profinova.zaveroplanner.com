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
use App\Services\StudySectionStatus;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Style\Border;

class ReverseFactoringProjectionController extends Controller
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

    private function rfStructureParams(string $ps): array
    {
        return match ($ps) {
            'm_interest_m_installment' => ['installment_interval' => 'monthly',     'interest_interval' => 'monthly',     'accrued' => false],
            'm_interest_q_installment' => ['installment_interval' => 'quarterly',   'interest_interval' => 'monthly',     'accrued' => false],
            'q_interest_q_installment' => ['installment_interval' => 'quarterly',   'interest_interval' => 'quarterly',   'accrued' => true ],
            'm_interest_s_installment' => ['installment_interval' => 'semi_annual', 'interest_interval' => 'monthly',     'accrued' => false],
            'q_interest_s_installment' => ['installment_interval' => 'semi_annual', 'interest_interval' => 'quarterly',   'accrued' => true ],
            's_interest_s_installment' => ['installment_interval' => 'semi_annual', 'interest_interval' => 'semi_annual', 'accrued' => true ],
            default                    => ['installment_interval' => 'monthly',     'interest_interval' => 'monthly',     'accrued' => false],
        };
    }

    /** Months in one period of each payment interval. */
    private const INTERVAL_MONTHS = ['monthly' => 1, 'quarterly' => 3, 'semi_annual' => 6];

    /**
     * A LoanEngine schedule with its interest collected on the structure's interest interval (fix G, as Vero's
     * CalculateVariableLoanAtEndService). LoanEngine collects interest only with the installments, so a "monthly
     * interest, quarterly installment" loan used to collect its interest every 3 months. Every row except the
     * disbursement gets:
     *   _slice  — the interest earned in the month (income statement)
     *   _cash   — the interest collected in the month: what was earned since the last collection, every
     *             $interestMonths months and with each installment (cash flow)
     *   _unpaid — earned and not yet collected at the month end (balance sheet)
     * When the interest is collected more often than the installments, interest_payment and installment follow
     * _cash, so the loan report shows the same collections. $round rounds the amounts to the cent (the bank side).
     */
    private static function collectInterestOnItsInterval(array $schedule, int $interestMonths, int $installMonths, bool $round = false): array
    {
        $expanded     = $installMonths > 1;
        $moreOften    = $interestMonths < $installMonths;
        $out          = [];
        $periodSlices = 0.0;   // interest earned in the current installment period, before this row
        $periodCash   = 0.0;   // interest collected in the current installment period, before this row
        $unpaid       = 0.0;
        foreach ($schedule as $row) {
            $type = $row['row_type'] ?? 'payment';
            if ($type === 'disbursement') {
                $out[] = $row;
                continue;
            }
            $isAccrual = $type === 'accrual';
            $monthly   = (float) ($row['monthly_interest'] ?? 0);
            $period    = (float) ($row['interest_payment'] ?? 0);
            if ($round) {
                $monthly = round($monthly, 2);
                $period  = round($period, 2);
            }

            if ($isAccrual) {
                $slice   = $monthly;
                $collect = $moreOften && ((int) ($row['month_num'] ?? 0)) % $interestMonths === 0;
                $cash    = $collect ? $unpaid + $slice : 0.0;
            } elseif ($expanded) {
                $slice = round($period - $periodSlices, 2);    // the period's interest less what its earlier months earned
                $cash  = $period - $periodCash;                // the rest of the period's interest
            } else {
                $slice = $monthly;                             // monthly installments: earned and collected together
                $cash  = $monthly;
            }
            $unpaid = max(0.0, $unpaid + $slice - $cash);

            if ($moreOften) {
                $row['interest_payment'] = $round ? round($cash, 2) : $cash;
                $row['installment']      = (float) ($row['principal'] ?? 0) + $row['interest_payment'];
            }
            $out[] = $row + ['_slice' => $slice, '_cash' => $cash, '_unpaid' => $unpaid];

            if ($isAccrual) {
                $periodSlices += $slice;
                $periodCash   += $cash;
            } else {
                $periodSlices = 0.0;
                $periodCash   = 0.0;
            }
        }

        return $out;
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

        $rows = DB::table('reverse_factoring_projection_rows')
            ->where('study_id', $studyId)
            ->orderBy('row_order')
            ->get()
            ->map(fn($r) => [
                'id'                  => $r->id,
                'client_name'         => $r->investing_category,
                'tenor_months'        => (int)($r->tenor_months  ?? 12),
                'spread_rate'         => (float)($r->spread_rate  ?? 2),
                'admin_fee_pct'       => (float)($r->step_pct     ?? 0.5),
                'payment_structure'   => $r->loan_nature          ?? 'm_interest_m_installment',
                'portfolio_by_year'   => json_decode($r->portfolio_by_year ?? '[]', true) ?? [],
                'admin_fee_monthly'   => json_decode($r->admin_fee_monthly  ?? '[]', true) ?? [],
                'ecl_rate_monthly'    => json_decode($r->ecl_rate_monthly   ?? '[]', true) ?? [],
                'funding_equity_pct'  => json_decode($r->funding_equity_pct ?? '[]', true) ?? [],
                'funding_loans_pct'   => json_decode($r->funding_loans_pct  ?? '[]', true) ?? [],
                'funding_loans_rate'  => json_decode($r->funding_loans_rate ?? '[]', true) ?? [],
            ])
            ->values()
            ->toArray();

        $results = DB::table('reverse_factoring_projection_results')
            ->where('study_id', $studyId)
            ->orderBy('month')
            ->get()
            ->map(fn($r) => [
                'month'                 => $r->month,
                'interest_income'       => (float) $r->interest_income,
                'accrued_revenue'       => (float)($r->accrued_revenue  ?? 0),
                'accrued_expense'       => (float)($r->accrued_expense  ?? 0),
                'admin_fee_income'      => (float) $r->admin_fee_income,
                'outstanding_portfolio' => (float) $r->outstanding_portfolio,
                'new_disbursements'     => (float) $r->new_disbursements,
                'principal_collected'   => (float) $r->principal_collected,
                'ecl_provision'         => (float) $r->ecl_provision,
                'active_contracts'      => (int)   $r->active_contracts,
            ])
            ->values()
            ->toArray();

        $cbeCorridor = $ga['cbe_corridor'] ?? array_fill(0, $totalMonths, 22);
        $cbeChanges  = $ga['cbe_changes']  ?? array_fill(0, $totalMonths, 0);
        $gaMarginRF  = $ga['margin_reverse_factoring'] ?? array_fill(0, $totalMonths, 2);

        return Inertia::render('FinancialStudies/Sales/ReverseFactoringProjection', [
            'company'         => ['id' => $company->id, 'name' => $company->name],
            'study'           => [
                'id'               => $study->id,
                'operation_start_index' => OperationStart::index($study),   // the page locks the months before it (round 2)
                'total_months' => StudyPeriod::months($study),   // to December of the last year (round 3, as Vero)
                'name'             => $study->name,
                'duration_years'   => (int)($study->duration_years ?? 1),
                'study_start_date' => $study->study_start_date,
            ],
            'revenueStreams'   => $revenueStreams,
            'sectionStatuses' => $sectionStatuses,
            'savedRows'       => $rows,
            'savedResults'    => $results,
            'cbeCorridor'     => array_values((array) $cbeCorridor),
            'cbeChanges'      => array_values((array) $cbeChanges),
            'gaMarginRF'      => array_values((array) $gaMarginRF),
        ]);
    }

    // ══════════════════════════════════════════════════════════════════════════
    //  SAVE (POST)
    // ══════════════════════════════════════════════════════════════════════════

    public function save(Request $request, $companyId, $studyId)
    {
        [$company, $study] = $this->resolveStudy($companyId, $studyId);

        $inRows      = $request->input('rows', []);

        // Nothing is lent before the operation start (round 2, as Vero's pages, which show the operation months only):
        // the page locks those months; this is the server's check.
        OperationStart::rejectBefore($study, $inRows, 'portfolio_by_year', 'disbursement');
        $durationYrs = (int)($study->duration_years ?? 1);
        $totalMonths = StudyPeriod::months($study);   // to December of the last year (round 3, as Vero)

        DB::table('reverse_factoring_projection_rows')
            ->where('study_id', $studyId)
            ->delete();
        if ($inRows === []) {
            // no row lends any more: the last calculation goes with them, or the statements keep reading it
            // (as consumer finance)
            DB::table('reverse_factoring_projection_results')->where('study_id', $studyId)->delete();
        }

        foreach ($inRows as $order => $r) {
            $portfolioByYear = array_slice((array)($r['portfolio_by_year'] ?? []), 0, $totalMonths);
            while (count($portfolioByYear) < $totalMonths) $portfolioByYear[] = 0;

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

            $paymentStructure = $r['payment_structure'] ?? 'm_interest_m_installment';
            $structParams     = $this->rfStructureParams($paymentStructure);

            DB::table('reverse_factoring_projection_rows')->insert([
                'study_id'                  => $studyId,
                'row_order'                 => $order,
                'investing_category'        => $r['client_name']            ?? 'Client ' . ($order + 1),
                'tenor_months'              => (int)($r['tenor_months'] ?? 12),
                'spread_rate'               => (float)($r['spread_rate']     ?? 2),
                'step_pct'                  => (float)($r['admin_fee_pct']   ?? 0.5),
                'loan_nature'               => $paymentStructure,
                'loan_type'                 => 'variable',
                'installment_interval'      => $structParams['installment_interval'],
                'grace_months'              => 0,
                'installment_interval_step' => 'annual',
                'portfolio_by_year'         => json_encode(array_values($portfolioByYear)),
                'admin_fee_monthly'         => json_encode(array_values($adminFeeMonthly)),
                'ecl_rate_monthly'          => json_encode(array_values($eclRateMonthly)),
                'funding_equity_pct'        => json_encode(array_values($fundingEquityPct)),
                'funding_loans_pct'         => json_encode(array_values($fundingLoansPct)),
                'funding_loans_rate'        => json_encode(array_values($fundingLoansRate)),
                'is_calculated'             => false,
                'created_at'                => now(),
                'updated_at'                => now(),
            ]);
        }

        StudySectionStatus::markSaved((int) $studyId, 'reverse_factoring');

        return back()->with('flash_success', 'Reverse Factoring rows saved successfully.');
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
        $marginArr   = $ga['margin_reverse_factoring'] ?? array_fill(0, $totalMonths, 2);

        $rows = DB::table('reverse_factoring_projection_rows')
            ->where('study_id', $studyId)
            ->orderBy('row_order')
            ->get();

        if ($rows->isEmpty()) {
            // nothing to lend: the results of the last calculation go too, or the statements keep reading them
            DB::table('reverse_factoring_projection_results')->where('study_id', $studyId)->delete();
            return back()->withErrors(['rows' => 'No Reverse Factoring rows found. Please save rows first.']);
        }

        $agg = [];
        for ($m = 0; $m < $totalMonths; $m++) {
            $agg[$m] = [
                'date'                  => $startDate->copy()->addMonths($m)->format('Y-m-01'),
                'interest_income'       => 0.0,
                'accrued_revenue'       => 0.0,
                'accrued_expense'       => 0.0,
                'admin_fee_income'      => 0.0,
                'principal_collected'   => 0.0,
                'outstanding_portfolio' => 0.0,
                'new_disbursements'     => 0.0,
                'ecl_balance'           => 0.0,
                'ecl_provision'         => 0.0,
                'bank_funding_cost'     => 0.0,
                'bank_principal_repaid' => 0.0,  // principal repaid to the bank, from the bank loan's own schedule
                'active_contracts'      => 0,
                'bs_accrued_revenue'    => 0.0,  // running BS balance: unearned client interest
                'bs_accrued_expense'    => 0.0,  // running BS balance: unpaid bank interest
            ];
        }

        foreach ($rows as $row) {
            $portfolioByYear = OperationStart::ignoreBefore(json_decode($row->portfolio_by_year ?? '[]', true) ?? [], OperationStart::index($study)); // an amount stored before the operation start (it was moved later) lends nothing
            $fundingLoansPct = json_decode($row->funding_loans_pct ?? '[]', true) ?? [];
            $adminFeeMonthly = json_decode($row->admin_fee_monthly  ?? '[]', true) ?? [];
            $eclRateMonthly  = json_decode($row->ecl_rate_monthly   ?? '[]', true) ?? [];

            $termMonths       = max(1, (int)($row->tenor_months ?? 12));
            $spreadRate       = (float)($row->spread_rate ?? 2) / 100;
            $paymentStructure = $row->loan_nature ?? 'm_interest_m_installment';
            $structParams     = $this->rfStructureParams($paymentStructure);
            $installInterval  = $structParams['installment_interval'];
            $installMonths    = self::INTERVAL_MONTHS[$installInterval] ?? 1;
            $interestMonths   = self::INTERVAL_MONTHS[$structParams['interest_interval']] ?? $installMonths;

            for ($disbMonth = 0; $disbMonth < $totalMonths; $disbMonth++) {
                $principal = (float)($portfolioByYear[$disbMonth] ?? 0);
                if ($principal <= 0) continue;

                $cbeNet        = $cbeRates[$disbMonth] ?? 0.22;
                $annualRate    = $cbeNet + $spreadRate;
                $bankLoansPct  = (float)($fundingLoansPct[$disbMonth] ?? 80) / 100;
                $bankPrincipal = round($principal * $bankLoansPct, 2);
                $bankMargin    = (float)($marginArr[$disbMonth] ?? 2) / 100;
                $bankRate      = $cbeNet + $bankMargin;

                $disbDate = $startDate->copy()->addMonths($disbMonth)->startOfMonth();

                $corridorChanges = [];
                $prev = null;
                for ($m = $disbMonth; $m < $totalMonths; $m++) {
                    $rate = $cbeRates[$m];
                    if ($rate !== $prev) {
                        $corridorChanges[] = [
                            'date'          => $startDate->copy()->addMonths($m)->format('Y-m-d'),
                            'corridor_rate' => $rate,
                            'margin'        => $spreadRate,
                        ];
                        $prev = $rate;
                    }
                }

                $bankCorridorChanges = [];
                $prev = null;
                for ($m = $disbMonth; $m < $totalMonths; $m++) {
                    $rate = $cbeRates[$m];
                    if ($rate !== $prev) {
                        $bankCorridorChanges[] = [
                            'date'          => $startDate->copy()->addMonths($m)->format('Y-m-d'),
                            'corridor_rate' => $rate,
                            'margin'        => $bankMargin,
                        ];
                        $prev = $rate;
                    }
                }

                $clientParams = [
                    'principal'            => $principal,
                    'annual_rate'          => $annualRate,
                    'term_months'          => $termMonths,
                    'disbursement_date'    => $disbDate->format('Y-m-d'),
                    'payment_timing'       => 'end',
                    'installment_interval' => $installInterval,
                    'schedule_type'        => 'variable',
                    'grace_months'         => 0,
                    'step_pct'             => 0,
                    'step_interval'        => 'annual',
                    'corridor_changes'     => $corridorChanges,
                    'margin'               => $spreadRate,
                    // the rate is set at the start of each interest period: monthly interest re-prices every month,
                    // also inside a quarterly installment (it used to keep the quarter's first rate for 3 months)
                    'rate_reset_months'    => $interestMonths,
                ];

                $bankParams = array_merge($clientParams, [
                    'principal'        => $bankPrincipal,
                    'annual_rate'      => $bankRate,
                    'corridor_changes' => $bankCorridorChanges,
                    'margin'           => $bankMargin,
                ]);

                try {
                    $clientResult = LoanEngine::generate($clientParams);
                    $clientSched  = $clientResult['schedule'] ?? [];
                    $bankResult   = ($bankPrincipal > 0)
                        ? LoanEngine::generate($bankParams)
                        : ['schedule' => []];
                    $bankSched    = $bankResult['schedule'] ?? [];
                } catch (\Throwable $e) {
                    \Log::error("RFCalc EXCEPTION row#{$row->id} disbMonth#{$disbMonth}: " . $e->getMessage());
                    continue;
                }

                // ── Process CLIENT schedule ───────────────────────────────────
                // Interest: earned month by month (P&L), collected on the structure's interest interval (cash), the
                // part earned and not yet collected is a balance-sheet asset (fix G).
                foreach (self::collectInterestOnItsInterval($clientSched, $interestMonths, $installMonths) as $schedRow) {
                    if (($schedRow['row_type'] ?? '') === 'disbursement') {
                        $agg[$disbMonth]['new_disbursements']     += $principal;
                        $agg[$disbMonth]['outstanding_portfolio'] += (float)($schedRow['closing_balance'] ?? $principal);
                        $adminFeePct = (float)($adminFeeMonthly[$disbMonth] ?? 1) / 100;
                        $agg[$disbMonth]['admin_fee_income'] += $principal * $adminFeePct;
                        $eclPct = (float)($eclRateMonthly[$disbMonth] ?? 1) / 100;
                        $agg[$disbMonth]['ecl_balance'] += $principal * $eclPct;
                        continue;
                    }

                    $rowDateStr = $schedRow['date'] ?? null;
                    if (!$rowDateStr) continue;

                    $studyMonth = (int) $startDate->copy()->diffInMonths(
                        Carbon::parse($rowDateStr)->startOfMonth()
                    );
                    if ($studyMonth < 0 || $studyMonth >= $totalMonths) continue;

                    $principalPaid = (float)($schedRow['principal']        ?? 0);
                    $closing       = (float)($schedRow['closing_balance']  ?? 0);
                    $eclPct        = (float)($eclRateMonthly[$studyMonth]  ?? 1) / 100;

                    $agg[$studyMonth]['accrued_revenue']    += $schedRow['_slice'];    // P&L: earned this month
                    $agg[$studyMonth]['interest_income']    += $schedRow['_cash'];     // cash: collected this month
                    $agg[$studyMonth]['bs_accrued_revenue'] += $schedRow['_unpaid'];   // BS: earned, not yet collected

                    $agg[$studyMonth]['principal_collected']   += $principalPaid;
                    $agg[$studyMonth]['outstanding_portfolio'] += $closing;
                    $agg[$studyMonth]['ecl_balance']           += $closing * $eclPct;
                    $agg[$studyMonth]['active_contracts']      += 1;
                }

                // ── Process BANK schedule ─────────────────────────────────────
                // The bank loan follows the client's structure: interest accrued month by month (P&L), paid on the
                // interest interval (cash), the unpaid part a balance-sheet liability (fix G). The principal repaid to
                // the bank comes from this schedule (fix RF2 — it used to be the client's principal × the bank share).
                foreach (self::collectInterestOnItsInterval($bankSched, $interestMonths, $installMonths, true) as $schedRow) {
                    if (($schedRow['row_type'] ?? '') === 'disbursement') continue;

                    $rowDateStr = $schedRow['date'] ?? null;
                    if (!$rowDateStr) continue;

                    $studyMonth = (int) $startDate->copy()->diffInMonths(
                        Carbon::parse($rowDateStr)->startOfMonth()
                    );
                    if ($studyMonth < 0 || $studyMonth >= $totalMonths) continue;

                    $agg[$studyMonth]['accrued_expense']       += $schedRow['_slice'];   // P&L: accrued this month
                    $agg[$studyMonth]['bank_funding_cost']     += $schedRow['_cash'];    // cash: paid this month
                    $agg[$studyMonth]['bs_accrued_expense']    += $schedRow['_unpaid'];  // BS: accrued, not yet paid
                    $agg[$studyMonth]['bank_principal_repaid'] += (float)($schedRow['principal'] ?? 0);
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
        DB::table('reverse_factoring_projection_results')
            ->where('study_id', $studyId)
            ->delete();

        foreach ($agg as $bucket) {
            DB::table('reverse_factoring_projection_results')->insert([
                'study_id'              => $studyId,
                'month'                 => $bucket['date'],
                'interest_income'       => round($bucket['interest_income'],       2),
                'accrued_revenue'       => round($bucket['accrued_revenue'],        2),
                'accrued_expense'       => round($bucket['accrued_expense'],        2),
                'admin_fee_income'      => round($bucket['admin_fee_income'],       2),
                'principal_collected'   => round($bucket['principal_collected'],    2),
                'outstanding_portfolio' => round($bucket['outstanding_portfolio'],  2),
                'new_disbursements'     => round($bucket['new_disbursements'],      2),
                'ecl_provision'         => round($bucket['ecl_provision'],          2),
                'bank_funding_cost'     => round($bucket['bank_funding_cost'],      2),
                'bank_principal_repaid' => round($bucket['bank_principal_repaid'],  2),
                'active_contracts'      => $bucket['active_contracts'],
                'bs_accrued_revenue'    => round($bucket['bs_accrued_revenue'],     4),
                'bs_accrued_expense'    => round($bucket['bs_accrued_expense'],     4),
                'created_at'            => now(),
                'updated_at'            => now(),
            ]);
        }

        DB::table('reverse_factoring_projection_rows')
            ->where('study_id', $studyId)
            ->update(['is_calculated' => true, 'updated_at' => now()]);

        StudySectionStatus::markCalculated((int) $studyId, 'reverse_factoring');

        return back()->with('flash_success', 'Reverse Factoring projection calculated successfully.');
    }

    // ══════════════════════════════════════════════════════════════════════════
    //  DISBURSEMENTS API (GET — JSON, used by Expenses form)
    // ══════════════════════════════════════════════════════════════════════════

    public function disbursementsApi($companyId, $studyId)
    {
        [$company, $study] = $this->resolveStudy($companyId, $studyId);

        $totalMonths = StudyPeriod::months($study);   // to December of the last year (round 3, as Vero)
        $startDate   = Carbon::parse($study->study_start_date)->startOfMonth();

        $rows = DB::table('reverse_factoring_projection_results')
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
            'study_id'                  => (int) $studyId,
            'total_months'              => $totalMonths,
            'study_start_date'          => $study->study_start_date,
            'reverse_factoring'         => $disbursements,
            'reverse_factoring_portfolio' => $portfolio,
            'reverse_factoring_interest'  => $interest,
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
        $marginArr   = $ga['margin_reverse_factoring'] ?? array_fill(0, $totalMonths, 2);

        $rows = DB::table('reverse_factoring_projection_rows')
            ->where('study_id', $studyId)
            ->orderBy('row_order')
            ->get();

        $loans = [];

        foreach ($rows as $row) {
            $portfolioByYear = OperationStart::ignoreBefore(json_decode($row->portfolio_by_year ?? '[]', true) ?? [], OperationStart::index($study)); // an amount stored before the operation start (it was moved later) lends nothing
            $fundingLoansPct = json_decode($row->funding_loans_pct ?? '[]', true) ?? [];

            $termMonths       = max(1, (int)($row->tenor_months ?? 12));
            $spreadRate       = (float)($row->spread_rate ?? 2) / 100;
            $paymentStructure = $row->loan_nature ?? 'm_interest_m_installment';
            $structParams     = $this->rfStructureParams($paymentStructure);
            $installInterval  = $structParams['installment_interval'];
            $installMonths    = self::INTERVAL_MONTHS[$installInterval] ?? 1;
            $interestMonths   = self::INTERVAL_MONTHS[$structParams['interest_interval']] ?? $installMonths;

            for ($disbMonth = 0; $disbMonth < $totalMonths; $disbMonth++) {
                $principal = (float)($portfolioByYear[$disbMonth] ?? 0);
                if ($principal <= 0) continue;

                $cbeNet        = $cbeRates[$disbMonth] ?? 0.22;
                $annualRate    = $cbeNet + $spreadRate;
                $bankLoansPct  = (float)($fundingLoansPct[$disbMonth] ?? 80) / 100;
                $bankPrincipal = round($principal * $bankLoansPct, 2);
                $bankMargin    = (float)($marginArr[$disbMonth] ?? 2) / 100;
                $bankRate      = $cbeNet + $bankMargin;

                $disbDate = $startDate->copy()->addMonths($disbMonth)->startOfMonth();

                $corridorChanges = [];
                $prev = null;
                for ($m = $disbMonth; $m < $totalMonths; $m++) {
                    $r = $cbeRates[$m];
                    if ($r !== $prev) {
                        $corridorChanges[] = ['date' => $startDate->copy()->addMonths($m)->format('Y-m-d'), 'corridor_rate' => $r, 'margin' => $spreadRate];
                        $prev = $r;
                    }
                }

                $bankCorridorChanges = [];
                $prev = null;
                for ($m = $disbMonth; $m < $totalMonths; $m++) {
                    $r = $cbeRates[$m];
                    if ($r !== $prev) {
                        $bankCorridorChanges[] = ['date' => $startDate->copy()->addMonths($m)->format('Y-m-d'), 'corridor_rate' => $r, 'margin' => $bankMargin];
                        $prev = $r;
                    }
                }

                $clientParams = [
                    'principal'            => $principal,
                    'annual_rate'          => $annualRate,
                    'term_months'          => $termMonths,
                    'disbursement_date'    => $disbDate->format('Y-m-d'),
                    'payment_timing'       => 'end',
                    'installment_interval' => $installInterval,
                    'schedule_type'        => 'variable',
                    'grace_months'         => 0,
                    'step_pct'             => 0,
                    'step_interval'        => 'annual',
                    'corridor_changes'     => $corridorChanges,
                    'margin'               => $spreadRate,
                    // the rate is set at the start of each interest period: monthly interest re-prices every month,
                    // also inside a quarterly installment (it used to keep the quarter's first rate for 3 months)
                    'rate_reset_months'    => $interestMonths,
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
                    \Log::error("RFLoanReport EXCEPTION row#{$row->id} disbMonth#{$disbMonth}: " . $e->getMessage());
                    continue;
                }

                $loans[] = [
                    'client_name'       => $row->investing_category,
                    'tenor_months'      => $termMonths,
                    'payment_structure' => $paymentStructure,
                    'disb_month_label'  => $disbDate->format('M Y'),
                    'client_principal'  => $principal,
                    'client_rate_pct'   => $annualRate * 100,
                    'client_spread_pct' => $spreadRate * 100,
                    'client_summary'    => $clientResult['summary']  ?? [],
                    // the interest collected on the structure's interest interval, as calculate() books it (fix G)
                    'client_schedule'   => self::collectInterestOnItsInterval($clientResult['schedule'] ?? [], $interestMonths, $installMonths),
                    'bank_loans_pct'    => $bankLoansPct * 100,
                    'bank_principal'    => $bankPrincipal,
                    'bank_rate_pct'     => $bankRate * 100,
                    'bank_margin_pct'   => $bankMargin * 100,
                    'bank_summary'      => $bankResult['summary']    ?? [],
                    'bank_schedule'     => self::collectInterestOnItsInterval($bankResult['schedule'] ?? [], $interestMonths, $installMonths, true),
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

        $NAVY    = '0B1120';
        $WHITE   = 'FFFFFF';
        $HDR_BG  = '1e3a5f';
        $HDR_BNK = '0f3a2a';
        $SCHED_C = '0b1323';
        $SCHED_B = '08101c';

        // ── Summary sheet ─────────────────────────────────────────────────────
        $summary = $spreadsheet->createSheet();
        $summary->setTitle('Summary');
        $summary->setCellValue('A1', 'Reverse Factoring Loan Report — ' . $study->name);
        $summary->setCellValue('A2', 'Generated: ' . now()->format('d M Y H:i'));

        $sumHdrs = ['A'=>'Client','B'=>'Disb. Month','C'=>'Tenor (mo)','D'=>'Structure',
                    'E'=>'Client Principal','F'=>'Client Rate %','G'=>'Total Interest','H'=>'Total Paid',
                    'I'=>'Bank %','J'=>'Bank Principal','K'=>'Bank Rate %','L'=>'Bank Interest'];
        foreach ($sumHdrs as $col => $hdr) $summary->setCellValue("{$col}4", $hdr);

        $summary->getStyle('A4:L4')->applyFromArray([
            'font' => ['bold' => true, 'size' => 9, 'color' => ['rgb' => $WHITE]],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '1e3a5f']],
        ]);

        $sr = 5;
        foreach ($loans as $loan) {
            $cs = $loan['client_summary'] ?? [];
            $bs = $loan['bank_summary']   ?? [];
            $summary->setCellValue("A{$sr}", $loan['client_name']);
            $summary->setCellValue("B{$sr}", $loan['disb_month_label']);
            $summary->setCellValue("C{$sr}", $loan['tenor_months']);
            $summary->setCellValue("D{$sr}", $loan['payment_structure'] ?? '');
            $summary->setCellValue("E{$sr}", $loan['client_principal']);
            $summary->setCellValue("F{$sr}", round($loan['client_rate_pct'] ?? 0, 2));
            $summary->setCellValue("G{$sr}", $cs['total_interest']     ?? 0);
            $summary->setCellValue("H{$sr}", $cs['total_installments'] ?? 0);
            $summary->setCellValue("I{$sr}", $loan['bank_loans_pct']   ?? 0);
            $summary->setCellValue("J{$sr}", $loan['bank_principal']   ?? 0);
            $summary->setCellValue("K{$sr}", round($loan['bank_rate_pct'] ?? 0, 2));
            $summary->setCellValue("L{$sr}", $bs['total_interest']     ?? 0);
            foreach (['E','G','H','J','L'] as $c) {
                $summary->getStyle("{$c}{$sr}")->getNumberFormat()->setFormatCode('#,##0.00');
            }
            $sr++;
        }

        // ── Per-loan detail sheets ─────────────────────────────────────────────
        foreach ($loans as $li => $loan) {
            $sheetName = substr(preg_replace('/[^a-z0-9]/i', '_', $loan['client_name']), 0, 20) . '_' . ($li + 1);
            $ws = $spreadsheet->createSheet();
            $ws->setTitle($sheetName);

            $ws->setCellValue('A1', 'CLIENT: ' . $loan['client_name']
                . ' | Disb: ' . $loan['disb_month_label']
                . ' | Tenor: ' . $loan['tenor_months'] . 'mo'
                . ' | Rate: ' . round($loan['client_rate_pct'] ?? 0, 2) . '%');
            $ws->setCellValue('J1', 'BANK LOAN'
                . ' | Rate: ' . round($loan['bank_rate_pct'] ?? 0, 2) . '%'
                . ' (CBE+' . round($loan['bank_margin_pct'] ?? 0, 2) . '%)');

            $ws->getStyle('A1')->applyFromArray(['font' => ['bold' => true, 'size' => 9, 'color' => ['rgb' => '93c5fd']]]);
            $ws->getStyle('J1')->applyFromArray(['font' => ['bold' => true, 'size' => 9, 'color' => ['rgb' => '6ee7b7']]]);
            $ws->getStyle('A1:R1')->applyFromArray(['fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => $NAVY]]]);

            $clientCols = ['A'=>'Period','B'=>'Date','C'=>'Days','D'=>'Opening','E'=>'Interest','F'=>'Installment','G'=>'Principal','H'=>'Closing'];
            $bankCols   = ['J'=>'Period','K'=>'Date','L'=>'Days','M'=>'Opening','N'=>'Interest','O'=>'Installment','P'=>'Principal','Q'=>'Closing'];
            foreach ($clientCols as $col => $hdr) $ws->setCellValue("{$col}3", $hdr);
            foreach ($bankCols   as $col => $hdr) $ws->setCellValue("{$col}3", $hdr);

            $ws->getStyle('A3:H3')->applyFromArray(['font' => ['bold' => true, 'size' => 9, 'color' => ['rgb' => $WHITE]], 'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => $HDR_BG]], 'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER]]);
            $ws->getStyle('J3:Q3')->applyFromArray(['font' => ['bold' => true, 'size' => 9, 'color' => ['rgb' => $WHITE]], 'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => $HDR_BNK]], 'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER]]);

            $clientSched = $loan['client_schedule'];
            $bankSched   = $loan['bank_schedule'];
            $maxRows     = max(count($clientSched), count($bankSched));
            $dataRow     = 4;

            for ($idx = 0; $idx < $maxRows; $idx++) {
                $c = $clientSched[$idx] ?? null;
                $b = $bankSched[$idx]   ?? null;
                $isDisb = ($c['row_type'] ?? '') === 'disbursement' || ($b['row_type'] ?? '') === 'disbursement';
                $isAdj  = ($c['is_adjusted'] ?? false) || ($b['is_adjusted'] ?? false);
                $rowBgC = $isDisb ? '1a2c1a' : ($isAdj ? '1A2D1F' : ($idx % 2 === 0 ? $SCHED_C : '0e1520'));
                $rowBgB = $isDisb ? '0d1f0d' : ($isAdj ? '0d1f0d' : ($idx % 2 === 0 ? $SCHED_B : '0a140e'));

                if ($c) {
                    $ws->setCellValue("A{$dataRow}", $c['period']         ?? '');
                    $ws->setCellValue("B{$dataRow}", $c['date']            ?? '');
                    $ws->setCellValue("C{$dataRow}", $c['days_in_period']  ?? '');
                    $ws->setCellValue("D{$dataRow}", $c['opening_balance'] ?? 0);
                    $ws->setCellValue("E{$dataRow}", $c['interest']        ?? ($c['interest_payment'] ?? 0));
                    $ws->setCellValue("F{$dataRow}", $c['installment']     ?? 0);
                    $ws->setCellValue("G{$dataRow}", $c['principal']       ?? 0);
                    $ws->setCellValue("H{$dataRow}", $c['closing_balance'] ?? 0);
                    foreach (['D','E','F','G','H'] as $col) $ws->getStyle("{$col}{$dataRow}")->getNumberFormat()->setFormatCode('#,##0.00');
                    $ws->getStyle("A{$dataRow}:H{$dataRow}")->applyFromArray(['fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => $rowBgC]], 'font' => ['color' => ['rgb' => ($isDisb ? '4ade80' : 'cbd5e1')], 'size' => 8]]);
                }
                if ($b) {
                    $ws->setCellValue("J{$dataRow}", $b['period']         ?? '');
                    $ws->setCellValue("K{$dataRow}", $b['date']            ?? '');
                    $ws->setCellValue("L{$dataRow}", $b['days_in_period']  ?? '');
                    $ws->setCellValue("M{$dataRow}", $b['opening_balance'] ?? 0);
                    $ws->setCellValue("N{$dataRow}", $b['interest']        ?? ($b['interest_payment'] ?? 0));
                    $ws->setCellValue("O{$dataRow}", $b['installment']     ?? 0);
                    $ws->setCellValue("P{$dataRow}", $b['principal']       ?? 0);
                    $ws->setCellValue("Q{$dataRow}", $b['closing_balance'] ?? 0);
                    foreach (['M','N','O','P','Q'] as $col) $ws->getStyle("{$col}{$dataRow}")->getNumberFormat()->setFormatCode('#,##0.00');
                    $ws->getStyle("J{$dataRow}:Q{$dataRow}")->applyFromArray(['fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => $rowBgB]], 'font' => ['color' => ['rgb' => ($isDisb ? '4ade80' : 'a7f3d0')], 'size' => 8]]);
                }
                $ws->getRowDimension($dataRow)->setRowHeight(16);
                $dataRow++;
            }

            foreach (['A'=>7,'B'=>11,'C'=>6,'D'=>14,'E'=>13,'F'=>13,'G'=>13,'H'=>13,'I'=>2,'J'=>7,'K'=>11,'L'=>6,'M'=>14,'N'=>13,'O'=>13,'P'=>13,'Q'=>13] as $col => $w) {
                $ws->getColumnDimension($col)->setWidth($w);
            }
            $ws->getStyle("I1:I{$dataRow}")->applyFromArray(['fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '050a10']]]);
        }

        $spreadsheet->setActiveSheetIndex(0);
        $filename = 'RF_Loan_Report_' . preg_replace('/[^a-z0-9]/i', '_', $study->name) . '_' . date('Ymd') . '.xlsx';
        $writer   = new Xlsx($spreadsheet);

        return response()->streamDownload(
            fn() => $writer->save('php://output'),
            $filename,
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'Cache-Control' => 'max-age=0']
        );
    }
}