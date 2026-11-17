<?php

namespace App\Http\Controllers;

use App\Support\StudyPeriod;
use App\Support\OperationStart;
use App\Support\MonthlySeries;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Carbon\Carbon;
use App\Services\LoanEngine;
use App\Services\StudySectionStatus;
use App\Services\SecuritizationCalculator;

class ConsumerFinanceProjectionController extends Controller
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

    /**
     * Who lends a product's debt share in the month it is disbursed, as fractions: ['bank' => 0.8, 'oda' => 0.0].
     * The product's "Funded by" decides: By MTLs → the bank (funding_loans_pct), By ODAs → the ODA (funding_oda_pct),
     * never both, as the page's two funding tables show (ODA-funded products, MTL-funded products) and as
     * microfinance and Vero do. The page sends the same debt share (100 − equity %) in both columns, so reading both
     * used to fund 160 % of every loan (fix A2). The securitization rebuild uses it too.
     *
     * @param  array<int, float|int|string>  $fundingLoansPct
     * @param  array<int, float|int|string>  $fundingOdaPct
     * @return array{bank: float, oda: float}
     */
    public static function fundingShares(?string $fundedBy, array $fundingLoansPct, array $fundingOdaPct, int $disbMonth): array
    {
        // a month with nothing saved takes the month before it (round 3, as Vero's HArr::valueAtOrBefore; it took 80 %)
        if ($fundedBy === 'by_odas') {
            return ['bank' => 0.0, 'oda' => MonthlySeries::valueAt($fundingOdaPct, $disbMonth, 80) / 100];
        }

        return ['bank' => MonthlySeries::valueAt($fundingLoansPct, $disbMonth, 80) / 100, 'oda' => 0.0];
    }

    /**
     * Flat-rate to decreasing-rate (IRR) conversion.
     * Standard Egyptian consumer finance convention — same algorithm as Microfinance.
     * Flat rate is annual %, tenor in months (amortising months after grace).
     */
    public static function flatToDecreasing(float $flatAnnualPct, int $amortMonths): float
    {
        if ($amortMonths <= 0 || $flatAnnualPct <= 0) return 0.0;
        $n   = $amortMonths;
        $pmt = ($flatAnnualPct / 100 / 12) + (1.0 / $n);
        $irr = $flatAnnualPct / 100 / 12;
        for ($i = 0; $i < 200; $i++) {
            if (abs($irr) < 1e-12) break;
            $disc = pow(1 + $irr, -$n);
            $f    = $pmt * (1 - $disc) / $irr - 1.0;
            $df   = $pmt * (
                ($n * $disc / ($irr * (1 + $irr)))
                - (1 - $disc) / ($irr * $irr)
            );
            if (abs($df) < 1e-14) break;
            $irr_new = $irr - $f / $df;
            if ($irr_new <= 0) $irr_new = $irr / 2;
            if (abs($irr_new - $irr) < 1e-12) { $irr = $irr_new; break; }
            $irr = $irr_new;
        }
        return $irr * 12; // returns annual decimal (e.g. 0.45 = 45%)
    }

    /**
     * The schedule of a row's loan, or the calculation stops with the reason (round 3: an error was swallowed, so a
     * customer loan could vanish while its bank loan was still booked, or a bank loan was booked with no repayment).
     */
    private function schedule(array $params, object $row, Carbon $disbursed, string $what): array
    {
        try {
            return LoanEngine::generate($params);
        } catch (\Throwable $e) {
            throw ValidationException::withMessages([
                'rows' => "{$row->product_name}: the {$what} of {$disbursed->format('M Y')} cannot be calculated ({$e->getMessage()}).",
            ]);
        }
    }

    /**
     * Build corridor change array for bank/ODA loans only.
     * Client loans are locked at origination — NOT affected by corridor changes.
     *
     * The list starts at the loan's own disbursement month ($fromMonth) and every change is dated from the
     * STUDY start (same as Leasing): a loan disbursed in March meets a July CBE change in July, and starts at
     * March's CBE rate, not January's.
     */
    private function buildBankCorridorChanges(array $cbeRates, float $margin, Carbon $studyStart, int $fromMonth = 0): array
    {
        $changes  = [];
        $prevRate = null;
        foreach ($cbeRates as $mi => $rate) {
            if ($mi < $fromMonth) continue;
            // rate and margin are already in decimal (e.g. 0.22, 0.03)
            // applyCorridorChanges adds corridor_rate + margin directly → keep as decimal
            $annualRate = round(($rate + $margin) * 10000) / 10000;
            if ($prevRate === null || $annualRate !== $prevRate) {
                $changeDate = $studyStart->copy()->addMonths($mi)->startOfMonth();
                $changes[]  = [
                    'date'          => $changeDate->format('Y-m-d'),
                    'corridor_rate' => round($rate, 6),      // decimal (e.g. 0.22)
                    'margin'        => round($margin, 6),    // decimal (e.g. 0.03)
                ];
                $prevRate = $annualRate;
            }
        }
        return $changes;
    }

    // ══════════════════════════════════════════════════════════════════════════
    //  A — INDEX (GET)
    //  Route: GET /companies/{company}/financial-studies/{study}/sales/consumer-finance
    // ══════════════════════════════════════════════════════════════════════════

    public function index($companyId, $studyId)
    {
        [$company, $study] = $this->resolveStudy($companyId, $studyId);

        $revenueStreams  = json_decode($study->products ?? '[]', true) ?? [];
        $sectionStatuses = StudySectionStatus::forStudy((int) $studyId);
        $totalMonths     = StudyPeriod::months($study);   // to December of the last year (round 3, as Vero)
        $ga              = $this->getGA($study);

        // ── Load consumer finance products from company settings ──────────────
        $cfProducts = DB::table('consumer_finance_products')
            ->where('company_id', $companyId)
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get(['id', 'name'])
            ->toArray();

        // ── Load saved rows ───────────────────────────────────────────────────
        $savedRows = DB::table('consumer_finance_projection_rows')
            ->where('study_id', $studyId)
            ->orderBy('row_order')
            ->get()
            ->map(fn($r) => [
                'id'                 => $r->id,
                'product_id'         => $r->product_id,
                'product_name'       => $r->product_name,
                'flat_rate_monthly'  => json_decode($r->flat_rate_monthly ?? '[]', true) ?? [],
                'tenor_months'       => (int)   $r->tenor_months,
                'funded_by'          => $r->funded_by ?? 'by_bank',
                'portfolio_by_year'  => json_decode($r->portfolio_by_year ?? '[]', true) ?? [],
                'admin_fee_monthly'  => json_decode($r->admin_fee_monthly  ?? '[]', true) ?? [],
                'ecl_rate_monthly'   => json_decode($r->ecl_rate_monthly   ?? '[]', true) ?? [],
                'funding_equity_pct' => json_decode($r->funding_equity_pct ?? '[]', true) ?? [],
                'funding_loans_pct'  => json_decode($r->funding_loans_pct  ?? '[]', true) ?? [],
                'funding_loans_rate' => json_decode($r->funding_loans_rate ?? '[]', true) ?? [],
                'funding_oda_pct'    => json_decode($r->funding_oda_pct    ?? '[]', true) ?? [],
                'funding_oda_rate'   => json_decode($r->funding_oda_rate   ?? '[]', true) ?? [],
            ])
            ->values()
            ->toArray();

        // ── Load saved results ────────────────────────────────────────────────
        $savedResults = DB::table('consumer_finance_projection_results')
            ->where('study_id', $studyId)
            ->orderBy('month')
            ->get()
            ->map(fn($r) => [
                'month'                 => (int)   $r->month,
                'date'                  => $r->date,
                'new_disbursements'     => (float) $r->new_disbursements,
                'outstanding_portfolio' => (float) $r->outstanding_portfolio,
                'principal_collected'   => (float) $r->principal_collected,
                'interest_income'       => (float) $r->interest_income,
                'admin_fee_income'      => (float) $r->admin_fee_income,
                'ecl_provision'         => (float) $r->ecl_provision,
                'bank_funding_cost'     => (float) $r->bank_funding_cost,
                'oda_funding_cost'      => (float) $r->oda_funding_cost,
                'equity_funding_cost'   => (float) $r->equity_funding_cost,
                'active_contracts'      => (int)   $r->active_contracts,
            ])
            ->values()
            ->toArray();

        return Inertia::render('FinancialStudies/Sales/ConsumerFinanceProjection', [
            'company'          => ['id' => $company->id, 'name' => $company->name],
            'study'            => [
                'id'               => $study->id,
                'operation_start_index' => OperationStart::index($study),   // the page locks the months before it (round 2)
                'total_months' => StudyPeriod::months($study),   // to December of the last year (round 3, as Vero)
                'name'             => $study->name,
                'duration_years'   => (int)($study->duration_years ?? 1),
                'study_start_date' => $study->study_start_date,
            ],
            'revenueStreams'    => $revenueStreams,
            'sectionStatuses'  => $sectionStatuses,
            'cfProducts'       => $cfProducts,
            'savedRows'        => $savedRows,
            'savedResults'     => $savedResults,
            // a month with nothing saved takes the month before it (round 3); the ODA margin is the one the statements
            // charge (CashFlowBuilder: GA odas_margin, 2.75 when nothing is saved; the page defaulted to 5)
            'gaMarginConsumer' => array_map(fn ($i) => MonthlySeries::valueAt($ga['margin_consumer'] ?? null, $i, 3), range(0, $totalMonths - 1)),
            'gaOdaRate'        => array_map(fn ($i) => MonthlySeries::valueAt($ga['odas_margin'] ?? null, $i, 2.75), range(0, $totalMonths - 1)),
            'gaCbeRates'       => array_map(fn($r) => round($r * 100, 4), $this->buildCbeRates($ga, $totalMonths)),
            'totalMonths'      => $totalMonths,
        ]);
    }

    // ══════════════════════════════════════════════════════════════════════════
    //  B — SAVE (POST)
    //  Route: POST /companies/{company}/financial-studies/{study}/sales/consumer-finance
    // ══════════════════════════════════════════════════════════════════════════

    public function save(Request $request, $companyId, $studyId)
    {
        [$company, $study] = $this->resolveStudy($companyId, $studyId);

        // a loan lasts at least a month, as the page's tenor field (round 3: a tenor of 0 was saved and the calculation
        // turned it into a 1-month loan)
        $request->validate(['rows' => 'array', 'rows.*.tenor_months' => 'nullable|integer|min:1|max:240']);
        $rows = $request->input('rows', []);

        // Nothing is lent before the operation start (round 2, as Vero's pages, which show the operation months only):
        // the page locks those months; this is the server's check.
        OperationStart::rejectBefore($study, $rows, 'portfolio_by_year', 'disbursement');

        // Delete all existing rows for this study and re-insert
        DB::table('consumer_finance_projection_rows')
            ->where('study_id', $studyId)
            ->delete();
        if ($rows === []) {
            // no product lends any more: the last calculation goes with them, or the statements keep reading it (round 3),
            // and a sale of consumer finance loans sells nothing (it kept its NPV and gain)
            DB::table('consumer_finance_projection_results')->where('study_id', $studyId)->delete();
            SecuritizationCalculator::recalculateForStudy((int) $studyId, 'consumer_finance');
        }

        foreach ($rows as $order => $row) {
            DB::table('consumer_finance_projection_rows')->insert([
                'study_id'           => $studyId,
                'product_id'         => $row['product_id']         ?? null,
                'product_name'       => $row['product_name']        ?? '',
                'flat_rate_monthly'  => json_encode($row['flat_rate_monthly'] ?? []),
                'tenor_months'       => (int)($row['tenor_months']  ?? 24),
                'grace_months'       => 0,   // a consumer finance loan has no grace period (phase 4)
                'funded_by'          => $row['funded_by'] ?? 'by_bank',
                'row_order'          => $order,
                'portfolio_by_year'  => json_encode($row['portfolio_by_year'] ?? []),
                'admin_fee_monthly'  => json_encode($row['admin_fee_monthly']  ?? []),
                'ecl_rate_monthly'   => json_encode($row['ecl_rate_monthly']   ?? []),
                'funding_equity_pct' => json_encode($row['funding_equity_pct'] ?? []),
                'funding_loans_pct'  => json_encode($row['funding_loans_pct']  ?? []),
                'funding_loans_rate' => json_encode($row['funding_loans_rate'] ?? []),
                'funding_oda_pct'    => json_encode($row['funding_oda_pct']    ?? []),
                'funding_oda_rate'   => json_encode($row['funding_oda_rate']   ?? []),
                'created_at'         => now(),
                'updated_at'         => now(),
            ]);
        }

        StudySectionStatus::markSaved($studyId, 'consumer_finance');

        return back()->with('flash', ['type' => 'success', 'message' => 'Consumer Finance data saved successfully.']);
    }

    // ══════════════════════════════════════════════════════════════════════════
    //  C — CALCULATE (POST)
    //  Route: POST /companies/{company}/financial-studies/{study}/sales/consumer-finance/calculate
    // ══════════════════════════════════════════════════════════════════════════

    public function calculate(Request $request, $companyId, $studyId)
    {
        [$company, $study] = $this->resolveStudy($companyId, $studyId);

        $ga          = $this->getGA($study);
        $durationYrs = (int)($study->duration_years ?? 1);
        $totalMonths = StudyPeriod::months($study);   // to December of the last year (round 3, as Vero)
        $startDate   = Carbon::parse($study->study_start_date)->startOfMonth();
        $cbeRates    = $this->buildCbeRates($ga, $totalMonths);
        $marginArr   = $ga['margin_consumer'] ?? array_fill(0, $totalMonths, 3);
        $odaRateArr  = $ga['odas_margin']     ?? [];   // nothing saved: 2.75, as the statements (round 3)

        $rows = DB::table('consumer_finance_projection_rows')
            ->where('study_id', $studyId)
            ->orderBy('row_order')
            ->get();

        if ($rows->isEmpty()) {
            // nothing to lend: the results of the last calculation go too, or the statements keep reading them (round 3),
            // and a sale of consumer finance loans sells nothing
            DB::table('consumer_finance_projection_results')->where('study_id', $studyId)->delete();
            SecuritizationCalculator::recalculateForStudy((int) $studyId, 'consumer_finance');
            return back()->withErrors(['rows' => 'No Consumer Finance rows found. Please save rows first.']);
        }

        // ── Monthly aggregation buckets ───────────────────────────────────────
        $agg = [];
        for ($m = 0; $m < $totalMonths; $m++) {
            $agg[$m] = [
                'date'                  => $startDate->copy()->addMonths($m)->format('Y-m-01'),
                'new_disbursements'     => 0.0,
                'new_disbursements_bank' => 0.0,  // the debt share lent by the bank (products funded By MTLs)
                'new_disbursements_oda' => 0.0,   // the debt share drawn on the ODA (products funded By ODAs)
                'outstanding_portfolio' => 0.0,
                'principal_collected'   => 0.0,
                'interest_income'       => 0.0,
                'admin_fee_income'      => 0.0,
                'bank_funding_cost'     => 0.0,
                'bank_principal_repaid' => 0.0,   // principal of the bank loan schedule (what is really repaid to the bank)
                'oda_funding_cost'      => 0.0,
                'ecl_balance'           => 0.0,   // IFRS 9 stock
                'ecl_provision'         => 0.0,
                'active_contracts'      => 0,
            ];
        }

        foreach ($rows as $row) {
            $portfolioByYear = OperationStart::ignoreBefore(json_decode($row->portfolio_by_year ?? '[]', true) ?? [], OperationStart::index($study)); // an amount stored before the operation start (it was moved later) lends nothing
            $fundingLoansPct  = json_decode($row->funding_loans_pct ?? '[]', true) ?? [];
            $fundingOdaPct    = json_decode($row->funding_oda_pct   ?? '[]', true) ?? [];
            $fundingLoansRate = json_decode($row->funding_loans_rate ?? '[]', true) ?? [];
            $fundingOdaRate   = json_decode($row->funding_oda_rate   ?? '[]', true) ?? [];
            $adminFeeMonthly  = json_decode($row->admin_fee_monthly  ?? '[]', true) ?? [];
            $eclRateMonthly   = json_decode($row->ecl_rate_monthly   ?? '[]', true) ?? [];
            $flatRateMonthly  = json_decode($row->flat_rate_monthly  ?? '[]', true) ?? [];

            $tenor      = (int)($row->tenor_months ?? 24);
            // a consumer finance loan is a normal loan: no grace period (phase 4; a grace saved before is not read),
            // so the flat rate is converted over the whole tenor
            $grace      = 0;
            $amortMonths = max(1, $tenor);

            for ($disbMonth = 0; $disbMonth < $totalMonths; $disbMonth++) {
                $principal = (float)($portfolioByYear[$disbMonth] ?? 0);
                if ($principal <= 0) continue;
                if ($tenor < 1) {
                    // a row saved before the save checked it (round 3): a loan of 0 months is never repaid, it would
                    // leave the portfolio the month after with nothing collected
                    throw ValidationException::withMessages(['rows' => "{$row->product_name}: the tenor must be at least 1 month."]);
                }

                $disbDate = $startDate->copy()->addMonths($disbMonth)->startOfMonth();

                // Pick the flat rate for the month of disbursement, convert to decreasing
                // flatToDecreasing() returns annual decimal (e.g. 0.4992) — pass directly to LoanEngine
                $flatRate  = MonthlySeries::valueAt($flatRateMonthly, $disbMonth, 30);   // nothing saved: the month before (round 3)
                $decAnnual = self::flatToDecreasing($flatRate, $amortMonths);

                // ── CLIENT LOAN — no corridor changes (locked at origination) ──
                $clientParams = [
                    'principal'            => $principal,
                    'annual_rate'          => $decAnnual,           // ← decimal (e.g. 0.4992)
                    'term_months'          => $tenor,
                    'grace_months'         => $grace,
                    'disbursement_date'    => $disbDate->format('Y-m-d'),
                    'schedule_type'        => 'normal',
                    'payment_timing'       => 'end',
                    'installment_interval' => 'monthly',
                    'step_pct'             => 0,
                    'step_interval'        => 'annual',
                    'corridor_changes'     => [],   // ← locked, no corridor effect
                ];

                // round 3: a loan that cannot be calculated stops the calculation with the reason; it was skipped
                // silently while its bank loan could still be booked
                $clientResult = $this->schedule($clientParams, $row, $disbDate, 'loan');

                // Who lends the debt share: the bank (By MTLs) or the ODA (By ODAs), never both
                $shares = self::fundingShares($row->funded_by ?? 'by_bank', $fundingLoansPct, $fundingOdaPct, $disbMonth);

                // ── BANK MTL LOAN — corridor changes apply ─────────────────────
                $bankLoansPct  = $shares['bank'];
                $bankPrincipal = round($principal * $bankLoansPct, 2);

                // margin_consumer from GA is stored as % (e.g. 3) → convert to decimal
                $bankMargin = MonthlySeries::valueAt($marginArr, $disbMonth, 3) / 100;
                // bank rate in decimal (e.g. 0.25) — LoanEngine expects decimal
                $bankRate   = $cbeRates[$disbMonth] + $bankMargin;
                $bankCorridorChanges = $this->buildBankCorridorChanges($cbeRates, $bankMargin, $startDate, $disbMonth);

                $bankResult = null;
                if ($bankPrincipal > 0) {
                        $bankResult = $this->schedule([
                            'principal'            => $bankPrincipal,
                            'annual_rate'          => $bankRate,   // ← decimal (e.g. 0.25)
                            'term_months'          => $tenor,
                            'grace_months'         => $grace,
                            'disbursement_date'    => $disbDate->format('Y-m-d'),
                            'schedule_type'        => 'normal',
                            'payment_timing'       => 'end',
                            'installment_interval' => 'monthly',
                            'step_pct'             => 0,
                            'step_interval'        => 'annual',
                            'corridor_changes'     => $bankCorridorChanges,
                        ], $row, $disbDate, 'bank loan');
                }

                // ── ODA LOAN — no corridor changes (fixed rate facility) ────────
                $odaPct       = $shares['oda'];
                $odaPrincipal = round($principal * $odaPct, 2);
                // oda_rate stored as % (e.g. 5) → convert to decimal for LoanEngine
                $odaRate      = MonthlySeries::valueAt($fundingOdaRate, $disbMonth, MonthlySeries::valueAt($odaRateArr, $disbMonth, 2.75)) / 100;

                $odaResult = null;
                if ($odaPrincipal > 0) {
                        $odaResult = $this->schedule([
                            'principal'            => $odaPrincipal,
                            'annual_rate'          => $odaRate,
                            'term_months'          => $tenor,
                            'grace_months'         => $grace,
                            'disbursement_date'    => $disbDate->format('Y-m-d'),
                            'schedule_type'        => 'normal',
                            'payment_timing'       => 'end',
                            'installment_interval' => 'monthly',
                            'step_pct'             => 0,
                            'step_interval'        => 'annual',
                            'corridor_changes'     => [],
                        ], $row, $disbDate, 'ODA loan');
                }

                // ── Accumulate client schedule into monthly buckets ────────────
                $clientSchedule = $clientResult['schedule'] ?? [];
                foreach ($clientSchedule as $p) {
                    $rowType = $p['row_type'] ?? '';
                      if ($rowType === 'disbursement') {
                        // Disbursement row — count new_disbursements + outstanding from day 1
                        $agg[$disbMonth]['new_disbursements']      += $principal;
                        $agg[$disbMonth]['new_disbursements_bank'] += $bankPrincipal;
                        $agg[$disbMonth]['new_disbursements_oda']  += $odaPrincipal;
                        $agg[$disbMonth]['active_contracts']      += 1;
                        // Admin fee: one-time charge at disbursement on face value (principal)
                        $adminFeePct = MonthlySeries::valueAt($adminFeeMonthly, $disbMonth, 1) / 100;
                        $agg[$disbMonth]['admin_fee_income']      += $principal * $adminFeePct;
                        // Outstanding portfolio from day 1 so ECL fires in disbursement month
                        $agg[$disbMonth]['outstanding_portfolio'] += $principal;
                        continue;
                    }
                    // Determine which calendar month this schedule row falls in
                    $rowDate  = Carbon::parse($p['date'] ?? $p['period_end'] ?? null);
                    if (!$rowDate) continue;
                    $mi = (int) $startDate->copy()->diffInMonths($rowDate);
                    if ($mi < 0 || $mi >= $totalMonths) continue;

                    $interest    = (float)($p['interest'] ?? $p['interest_payment'] ?? 0);
                    $principal_p = (float)($p['principal'] ?? 0);

                    $agg[$mi]['interest_income']      += $interest;
                    $agg[$mi]['principal_collected']  += $principal_p;
                    // Replace disbursement-month opening balance with payment-row closing balance
                    // (disbursement month already seeded above; subsequent months accumulate normally)
                    if ($mi === $disbMonth) {
                        // First payment falls in same month as disbursement — replace the opening seed
                        $agg[$mi]['outstanding_portfolio'] -= $principal;
                        $agg[$mi]['outstanding_portfolio'] += (float)($p['closing_balance'] ?? 0);
                    } else {
                        $agg[$mi]['outstanding_portfolio'] += (float)($p['closing_balance'] ?? 0);
                    }
                }

                // ── Bank schedule → bank_funding_cost ─────────────────────────
                if ($bankResult) {
                    $bankSchedule = $bankResult['schedule'] ?? [];
                    foreach ($bankSchedule as $bp) {
                        if (($bp['row_type'] ?? '') === 'disbursement') continue;
                        $rowDate = Carbon::parse($bp['date'] ?? $bp['period_end'] ?? null);
                        if (!$rowDate) continue;
                        $mi = (int) $startDate->copy()->diffInMonths($rowDate);
                        if ($mi < 0 || $mi >= $totalMonths) continue;
                        $agg[$mi]['bank_funding_cost'] += (float)($bp['interest'] ?? $bp['interest_payment'] ?? 0);
                        if (($bp['row_type'] ?? '') === 'payment') {
                            $agg[$mi]['bank_principal_repaid'] += (float)($bp['principal'] ?? 0);
                        }
                    }
                }

                // ── ODA schedule → oda_funding_cost ───────────────────────────
                if ($odaResult) {
                    $odaSchedule = $odaResult['schedule'] ?? [];
                    foreach ($odaSchedule as $op) {
                        if (($op['row_type'] ?? '') === 'disbursement') continue;
                        $rowDate = Carbon::parse($op['date'] ?? $op['period_end'] ?? null);
                        if (!$rowDate) continue;
                        $mi = (int) $startDate->copy()->diffInMonths($rowDate);
                        if ($mi < 0 || $mi >= $totalMonths) continue;
                        $agg[$mi]['oda_funding_cost'] += (float)($op['interest'] ?? $op['interest_payment'] ?? 0);
                    }
                }
            }
        }

        // ── Second pass: IFRS 9 ECL stock model ──────────────────────────────
        // ECL balance = outstanding_portfolio × ecl_rate% (recalculated every month)
        // ECL P&L cost = this month balance − last month balance
        // Rate: use the first row's ecl_rate_monthly (global rate, same for all rows)
        $firstRow = DB::table('consumer_finance_projection_rows')
            ->where('study_id', $studyId)
            ->orderBy('row_order')
            ->first();
        $eclRateArr = $firstRow
            ? (json_decode($firstRow->ecl_rate_monthly ?? '[]', true) ?? [])
            : [];

        $prevEclBalance = 0.0;
        for ($m = 0; $m < $totalMonths; $m++) {
            $eclRate       = MonthlySeries::valueAt($eclRateArr, $m, 1) / 100;
            $eclBalance    = $agg[$m]['outstanding_portfolio'] * $eclRate;
            $agg[$m]['ecl_provision'] = $eclBalance - $prevEclBalance;
            $prevEclBalance = $eclBalance;
        }

        // ── Persist results ───────────────────────────────────────────────────
        DB::table('consumer_finance_projection_results')
            ->where('study_id', $studyId)
            ->delete();

        foreach ($agg as $m => $row) {
            DB::table('consumer_finance_projection_results')->insert([
                'study_id'              => $studyId,
                'month'                 => $m,
                'date'                  => $row['date'],
                'new_disbursements'     => round($row['new_disbursements'],     2),
                'new_disbursements_bank' => round($row['new_disbursements_bank'], 2),
                'new_disbursements_oda' => round($row['new_disbursements_oda'], 2),
                'outstanding_portfolio' => round($row['outstanding_portfolio'], 2),
                'principal_collected'   => round($row['principal_collected'],   2),
                'interest_income'       => round($row['interest_income'],       2),
                'admin_fee_income'      => round($row['admin_fee_income'],      2),
                'ecl_provision'         => round($row['ecl_provision'],         2),
                'bank_funding_cost'     => round($row['bank_funding_cost'],     2),
                'bank_principal_repaid' => round($row['bank_principal_repaid'], 2),
                'oda_funding_cost'      => round($row['oda_funding_cost'],      2),
                'equity_funding_cost'   => 0.0,   // equity has no explicit cost in this model
                'active_contracts'      => $row['active_contracts'],
                'created_at'            => now(),
                'updated_at'            => now(),
            ]);
        }

        StudySectionStatus::markCalculated($studyId, 'consumer_finance');

        // Auto-update securitization if this study uses it and has consumer finance configs
        SecuritizationCalculator::recalculateForStudy((int) $studyId, 'consumer_finance');

        return back()->with('flash', ['type' => 'success', 'message' => 'Consumer Finance projection calculated successfully.']);
    }

    // ══════════════════════════════════════════════════════════════════════════
    //  D — LOAN REPORT JSON API (GET)
    //  Route: GET /companies/{company}/financial-studies/{study}/sales/consumer-finance/report
    // ══════════════════════════════════════════════════════════════════════════

    public function loanReport($companyId, $studyId)
    {
        [$company, $study] = $this->resolveStudy($companyId, $studyId);

        $ga          = $this->getGA($study);
        $durationYrs = (int)($study->duration_years ?? 1);
        $totalMonths = StudyPeriod::months($study);   // to December of the last year (round 3, as Vero)
        $startDate   = Carbon::parse($study->study_start_date)->startOfMonth();
        $cbeRates    = $this->buildCbeRates($ga, $totalMonths);
        $marginArr   = $ga['margin_consumer'] ?? array_fill(0, $totalMonths, 3);
        $odaRateArr  = $ga['odas_margin']     ?? [];   // nothing saved: 2.75, as the statements (round 3)

        $rows = DB::table('consumer_finance_projection_rows')
            ->where('study_id', $studyId)
            ->orderBy('row_order')
            ->get();

        if ($rows->isEmpty()) {
            return response()->json(['loans' => []]);
        }

        $loans = [];

        foreach ($rows as $row) {
            $portfolioByYear = OperationStart::ignoreBefore(json_decode($row->portfolio_by_year ?? '[]', true) ?? [], OperationStart::index($study)); // an amount stored before the operation start (it was moved later) lends nothing
            $fundingLoansPct  = json_decode($row->funding_loans_pct ?? '[]', true) ?? [];
            $fundingOdaPct    = json_decode($row->funding_oda_pct   ?? '[]', true) ?? [];
            $fundingLoansRate = json_decode($row->funding_loans_rate ?? '[]', true) ?? [];
            $fundingOdaRate   = json_decode($row->funding_oda_rate   ?? '[]', true) ?? [];
            $flatRateMonthly  = json_decode($row->flat_rate_monthly  ?? '[]', true) ?? [];

            $tenor       = (int)($row->tenor_months ?? 24);
            // no grace period on a consumer finance loan (phase 4; a grace saved before is not read)
            $grace       = 0;
            $amortMonths = max(1, $tenor);

            for ($disbMonth = 0; $disbMonth < $totalMonths; $disbMonth++) {
                $principal = (float)($portfolioByYear[$disbMonth] ?? 0);
                if ($principal <= 0) continue;

                $disbDate = $startDate->copy()->addMonths($disbMonth)->startOfMonth();

                // Pick flat rate for this disbursement month, convert to decreasing (decimal)
                $flatRate  = MonthlySeries::valueAt($flatRateMonthly, $disbMonth, 30);   // nothing saved: the month before (round 3)
                $decAnnual = self::flatToDecreasing($flatRate, $amortMonths);
                // Display only (for loan report header):
                $decAnnualPct = round($decAnnual * 100, 4);

                // Client loan
                $clientSchedule = [];
                $clientSummary  = ['total_interest' => 0, 'total_paid' => 0];
                try {
                    $cr = LoanEngine::generate([
                        'principal'            => $principal,
                        'annual_rate'          => $decAnnual,   // ← decimal (e.g. 0.4992)
                        'term_months'          => $tenor,
                        'grace_months'         => $grace,
                        'disbursement_date'    => $disbDate->format('Y-m-d'),
                        'schedule_type'        => 'normal',
                        'payment_timing'       => 'end',
                        'installment_interval' => 'monthly',
                        'step_pct'             => 0,
                        'step_interval'        => 'annual',
                        'corridor_changes'     => [],
                    ]);
                    $clientSchedule = $cr['schedule'] ?? [];
                    foreach ($clientSchedule as $p) {
                        if (($p['row_type'] ?? '') === 'disbursement') continue;
                        $clientSummary['total_interest'] += (float)($p['interest'] ?? $p['interest_payment'] ?? 0);
                        $clientSummary['total_paid']     += (float)($p['installment'] ?? 0);
                    }
                } catch (\Exception $e) {}

                // Who lends the debt share, as calculate() decides it
                $shares = self::fundingShares($row->funded_by ?? 'by_bank', $fundingLoansPct, $fundingOdaPct, $disbMonth);

                // Bank MTL loan
                $bankLoansPct  = $shares['bank'];
                $bankPrincipal = round($principal * $bankLoansPct, 2);
                $bankMargin    = MonthlySeries::valueAt($marginArr, $disbMonth, 3) / 100;    // % → decimal
                $bankRate      = $cbeRates[$disbMonth] + $bankMargin;            // decimal (e.g. 0.25)
                $bankCorridorChanges = $this->buildBankCorridorChanges($cbeRates, $bankMargin, $startDate, $disbMonth);

                $bankSchedule = [];
                $bankSummary  = ['total_interest' => 0, 'total_paid' => 0];
                if ($bankPrincipal > 0) {
                    try {
                        $br = LoanEngine::generate([
                            'principal'            => $bankPrincipal,
                            'annual_rate'          => $bankRate,   // ← decimal (e.g. 0.25)
                            'term_months'          => $tenor,
                            'grace_months'         => $grace,
                            'disbursement_date'    => $disbDate->format('Y-m-d'),
                            'schedule_type'        => 'normal',
                            'payment_timing'       => 'end',
                            'installment_interval' => 'monthly',
                            'step_pct'             => 0,
                            'step_interval'        => 'annual',
                            'corridor_changes'     => $bankCorridorChanges,
                        ]);
                        $bankSchedule = $br['schedule'] ?? [];
                        foreach ($bankSchedule as $bp) {
                            if (($bp['row_type'] ?? '') === 'disbursement') continue;
                            $bankSummary['total_interest'] += (float)($bp['interest'] ?? $bp['interest_payment'] ?? 0);
                            $bankSummary['total_paid']     += (float)($bp['installment'] ?? 0);
                        }
                    } catch (\Exception $e) {}
                }

                // ODA loan — rate stored as % (e.g. 5) → convert to decimal
                $odaPct       = $shares['oda'];
                $odaPrincipal = round($principal * $odaPct, 2);
                $odaRatePct   = MonthlySeries::valueAt($fundingOdaRate, $disbMonth, MonthlySeries::valueAt($odaRateArr, $disbMonth, 2.75));
                $odaRate      = $odaRatePct / 100;   // decimal (e.g. 0.05)

                $odaSchedule = [];
                $odaSummary  = ['total_interest' => 0, 'total_paid' => 0];
                if ($odaPrincipal > 0) {
                    try {
                        $or = LoanEngine::generate([
                            'principal'            => $odaPrincipal,
                            'annual_rate'          => $odaRate,    // ← decimal (e.g. 0.05)
                            'term_months'          => $tenor,
                            'grace_months'         => $grace,
                            'disbursement_date'    => $disbDate->format('Y-m-d'),
                            'schedule_type'        => 'normal',
                            'payment_timing'       => 'end',
                            'installment_interval' => 'monthly',
                            'step_pct'             => 0,
                            'step_interval'        => 'annual',
                            'corridor_changes'     => [],
                        ]);
                        $odaSchedule = $or['schedule'] ?? [];
                        foreach ($odaSchedule as $op) {
                            if (($op['row_type'] ?? '') === 'disbursement') continue;
                            $odaSummary['total_interest'] += (float)($op['interest'] ?? $op['interest_payment'] ?? 0);
                            $odaSummary['total_paid']     += (float)($op['installment'] ?? 0);
                        }
                    } catch (\Exception $e) {}
                }

                $loans[] = [
                    'product_name'      => $row->product_name,
                    'disb_month_label'  => $disbDate->format('M Y'),
                    'flat_rate_pct'     => $flatRate,
                    'dec_rate_pct'      => $decAnnualPct,
                    'tenor_months'      => $tenor,
                    // Client
                    'client_principal'  => $principal,
                    'client_rate_pct'   => $decAnnualPct,
                    'client_schedule'   => $clientSchedule,
                    'client_summary'    => $clientSummary,
                    // Bank MTL
                    'bank_pct'          => round($bankLoansPct * 100, 2),
                    'bank_principal'    => $bankPrincipal,
                    'bank_rate_pct'     => round($bankRate * 100, 4),  // display as %
                    'bank_schedule'     => $bankSchedule,
                    'bank_summary'      => $bankSummary,
                    // ODA
                    'oda_pct'           => round($odaPct * 100, 2),
                    'oda_principal'     => $odaPrincipal,
                    'oda_rate_pct'      => $odaRatePct,
                    'oda_schedule'      => $odaSchedule,
                    'oda_summary'       => $odaSummary,
                ];
            }
        }

        return response()->json(['loans' => $loans]);
    }

    // ══════════════════════════════════════════════════════════════════════════
    //  E — LOAN REPORT EXCEL EXPORT (GET)
    //  Route: GET /companies/{company}/financial-studies/{study}/sales/consumer-finance/report/export
    // ══════════════════════════════════════════════════════════════════════════

    public function loanReportExport($companyId, $studyId)
    {
        $reportResponse = $this->loanReport($companyId, $studyId);
        $data  = json_decode($reportResponse->getContent(), true);
        $loans = $data['loans'] ?? [];

        if (empty($loans)) {
            abort(404, 'No loan data to export.');
        }

        $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
        $spreadsheet->removeSheetByIndex(0);

        $navy  = 'FF0B1120';
        $blue  = 'FF1E3A5F';
        $green = 'FF0D2010';
        $white = 'FFFFFFFF';
        $cyan  = 'FF67E8F9';
        $amber = 'FFFBBF24';

        foreach ($loans as $li => $loan) {
            $sheetName = substr(
                ($loan['product_name'] ?? 'Product') . ' ' . ($loan['disb_month_label'] ?? ''),
                0, 31
            );
            $sheet = new \PhpOffice\PhpSpreadsheet\Worksheet\Worksheet($spreadsheet, $sheetName);
            $spreadsheet->addSheet($sheet);

            // Header
            $sheet->setCellValue('A1', 'Consumer Finance Loan Report');
            $sheet->setCellValue('A2', 'Product: ' . ($loan['product_name'] ?? ''));
            $sheet->setCellValue('A3', 'Disbursement: ' . ($loan['disb_month_label'] ?? ''));
            $sheet->setCellValue('A4', 'Flat Rate: ' . ($loan['flat_rate_pct'] ?? '') . '% | Decreasing Rate: ' . ($loan['dec_rate_pct'] ?? '') . '%');
            $sheet->setCellValue('A5', 'Tenor: ' . ($loan['tenor_months'] ?? '') . 'm');   // no grace period on a consumer finance loan (phase 4)

            // CLIENT SCHEDULE
            $sheet->setCellValue('A7', 'CLIENT LOAN SCHEDULE');
            $headers = ['Period', 'Date', 'Type', 'Opening Balance', 'Interest', 'Principal', 'Installment', 'Closing Balance'];
            foreach ($headers as $ci => $h) {
                $sheet->setCellValue([$ci + 1, 8], $h);
            }

            $r = 9;
            foreach (($loan['client_schedule'] ?? []) as $row) {
                $sheet->setCellValue([1, $r], $row['period']          ?? '');
                $sheet->setCellValue([2, $r], $row['date']            ?? '');
                $sheet->setCellValue([3, $r], $row['row_type']        ?? '');
                $sheet->setCellValue([4, $r], $row['opening_balance'] ?? 0);
                $sheet->setCellValue([5, $r], $row['interest']        ?? $row['interest_payment'] ?? 0);
                $sheet->setCellValue([6, $r], $row['principal']       ?? 0);
                $sheet->setCellValue([7, $r], $row['installment']     ?? 0);
                $sheet->setCellValue([8, $r], $row['closing_balance'] ?? 0);
                $r++;
            }

            // BANK SCHEDULE (below client)
            $r += 2;
            $sheet->setCellValue([1, $r], 'BANK MTL FUNDING SCHEDULE');
            $r++;
            foreach ($headers as $ci => $h) {
                $sheet->setCellValue([$ci + 1, $r], $h);
            }
            $r++;
            foreach (($loan['bank_schedule'] ?? []) as $row) {
                $sheet->setCellValue([1, $r], $row['period']          ?? '');
                $sheet->setCellValue([2, $r], $row['date']            ?? '');
                $sheet->setCellValue([3, $r], $row['row_type']        ?? '');
                $sheet->setCellValue([4, $r], $row['opening_balance'] ?? 0);
                $sheet->setCellValue([5, $r], $row['interest']        ?? $row['interest_payment'] ?? 0);
                $sheet->setCellValue([6, $r], $row['principal']       ?? 0);
                $sheet->setCellValue([7, $r], $row['installment']     ?? 0);
                $sheet->setCellValue([8, $r], $row['closing_balance'] ?? 0);
                $r++;
            }

            // ODA SCHEDULE (if any)
            if (!empty($loan['oda_schedule'])) {
                $r += 2;
                $sheet->setCellValue([1, $r], 'ODA FUNDING SCHEDULE');
                $r++;
                foreach ($headers as $ci => $h) {
                    $sheet->setCellValue([$ci + 1, $r], $h);
                }
                $r++;
                foreach ($loan['oda_schedule'] as $row) {
                    $sheet->setCellValue([1, $r], $row['period']          ?? '');
                    $sheet->setCellValue([2, $r], $row['date']            ?? '');
                    $sheet->setCellValue([3, $r], $row['row_type']        ?? '');
                    $sheet->setCellValue([4, $r], $row['opening_balance'] ?? 0);
                    $sheet->setCellValue([5, $r], $row['interest']        ?? $row['interest_payment'] ?? 0);
                    $sheet->setCellValue([6, $r], $row['principal']       ?? 0);
                    $sheet->setCellValue([7, $r], $row['installment']     ?? 0);
                    $sheet->setCellValue([8, $r], $row['closing_balance'] ?? 0);
                    $r++;
                }
            }
        }

        $filename = 'ConsumerFinance_LoanReport_' . now()->format('Ymd_His') . '.xlsx';
        $writer   = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);

        return response()->streamDownload(function () use ($writer) {
            $writer->save('php://output');
        }, $filename, [
            'Content-Type'  => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'max-age=0',
        ]);
    }
}