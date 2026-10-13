<?php

namespace App\Http\Controllers;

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

class DirectFactoringController extends Controller
{
    // ══════════════════════════════════════════════════════════════════════════
    //  HELPERS  (duplicated from SalesProjectionController — intentional)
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
     * Build net CBE rate per month as decimal (e.g. 0.22 = 22%)
     */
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

    // ══════════════════════════════════════════════════════════════════════════
    //  INDEX (GET)
    // ══════════════════════════════════════════════════════════════════════════

    public function index($companyId, $studyId)
    {
        [$company, $study] = $this->resolveStudy($companyId, $studyId);

        $revenueStreams   = json_decode($study->products   ?? '[]', true) ?? [];
        $sectionStatuses  = StudySectionStatus::forStudy((int) $studyId);
        $totalMonths      = (int)($study->duration_years ?? 1) * 12;
        $ga               = $this->getGA($study);

        // ── Saved rows ────────────────────────────────────────────────────────
        $rows = DB::table('direct_factoring_projection_rows')
            ->where('study_id', $studyId)
            ->orderBy('row_order')
            ->get()
            ->map(fn($r) => [
                'id'                   => $r->id,
                'investing_category'   => $r->investing_category,
                'funding_mode'         => $r->funding_mode        ?? 'bridge',
                'invoice_tenor_days'   => (int)   $r->invoice_tenor_days,
                'spread_rate'          => (float) $r->spread_rate,
                'face_value_monthly'   => json_decode($r->face_value_monthly ?? '[]', true) ?? [],
                'admin_fee_monthly'    => json_decode($r->admin_fee_monthly  ?? '[]', true) ?? [],
                'ecl_rate_monthly'     => json_decode($r->ecl_rate_monthly   ?? '[]', true) ?? [],
                'funding_equity_pct'   => json_decode($r->funding_equity_pct ?? '[]', true) ?? [],
                'funding_loans_pct'    => json_decode($r->funding_loans_pct  ?? '[]', true) ?? [],
                'funding_loans_rate'   => json_decode($r->funding_loans_rate ?? '[]', true) ?? [],
                'is_calculated'        => (bool)  $r->is_calculated,
                'row_order'            => (int)   $r->row_order,
            ])
            ->values()
            ->toArray();

        // ── Saved results ─────────────────────────────────────────────────────
        $results = DB::table('direct_factoring_projection_results')
            ->where('study_id', $studyId)
            ->orderBy('month')
            ->get()
            ->map(fn($r) => [
                'month'                    => $r->month,
                'new_face_value'           => (float) $r->new_face_value,
                'new_disbursements'        => (float) $r->new_disbursements,
                'outstanding_portfolio'    => (float) $r->outstanding_portfolio,
                'discount_fee_recognised'  => (float) $r->discount_fee_recognised,
                'corridor_adjustment'      => (float) $r->corridor_adjustment,
                'admin_fee_income'         => (float) $r->admin_fee_income,
                'ecl_provision'            => (float) $r->ecl_provision,
                'deferred_revenue'         => (float) $r->deferred_revenue,
                'bank_interest_expense'    => (float) $r->bank_interest_expense,
                'active_contracts'         => (int)   $r->active_contracts,
            ])
            ->values()
            ->toArray();

        $cbeCorridor = $ga['cbe_corridor']            ?? array_fill(0, $totalMonths, 22);
        $cbeChanges  = $ga['cbe_changes']             ?? array_fill(0, $totalMonths, 0);
        $gaMarginDF  = $ga['margin_direct_factoring'] ?? array_fill(0, $totalMonths, 2);

        return Inertia::render('FinancialStudies/Sales/DirectFactoringProjection', [
            'company'         => ['id' => $company->id, 'name' => $company->name],
            'study'           => [
                'id'               => $study->id,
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
            'gaMarginDF'       => array_values((array) $gaMarginDF),
        ]);
    }

    // ══════════════════════════════════════════════════════════════════════════
    //  SAVE (POST)
    // ══════════════════════════════════════════════════════════════════════════

    public function save(Request $request, $companyId, $studyId)
    {
        [$company, $study] = $this->resolveStudy($companyId, $studyId);

        $inRows      = $request->input('rows', []);
        $durationYrs = (int)($study->duration_years ?? 1);
        $totalMonths = $durationYrs * 12;

        DB::table('direct_factoring_projection_rows')
            ->where('study_id', $studyId)
            ->delete();

        foreach ($inRows as $order => $r) {
            $faceValueMonthly = array_slice((array)($r['face_value_monthly'] ?? []), 0, $totalMonths);
            while (count($faceValueMonthly) < $totalMonths) $faceValueMonthly[] = 0;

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

            DB::table('direct_factoring_projection_rows')->insert([
                'study_id'            => $studyId,
                'row_order'           => $order,
                'investing_category'  => $r['investing_category']      ?? 'Client ' . ($order + 1),
                'funding_mode'        => $r['funding_mode']             ?? 'bridge',
                'invoice_tenor_days'  => (int)($r['invoice_tenor_days'] ?? 90),
                'spread_rate'         => (float)($r['spread_rate']      ?? 0),
                'face_value_monthly'  => json_encode(array_values($faceValueMonthly)),
                'admin_fee_monthly'   => json_encode(array_values($adminFeeMonthly)),
                'ecl_rate_monthly'    => json_encode(array_values($eclRateMonthly)),
                'funding_equity_pct'  => json_encode(array_values($fundingEquityPct)),
                'funding_loans_pct'   => json_encode(array_values($fundingLoansPct)),
                'funding_loans_rate'  => json_encode(array_values($fundingLoansRate)),
                'is_calculated'       => false,
                'created_at'          => now(),
                'updated_at'          => now(),
            ]);
        }

        StudySectionStatus::markSaved((int) $studyId, 'direct_factoring');

        return back()->with('flash_success', 'Direct Factoring rows saved successfully.');
    }

    // ══════════════════════════════════════════════════════════════════════════
    //  CALCULATE (POST)
    //
    //  Engine logic per invoice batch (one row × one disburse month):
    //
    //  1. net_disbursement  = face_value / (1 + client_rate × tenor_days/360)
    //  2. discount_fee      = face_value − net_disbursement  → Deferred Revenue (liability)
    //  3. Deferred Revenue amortised evenly over term_months into P&L
    //
    //  4. Corridor change month:
    //     adjustment = (new_cbe − old_cbe) × remaining_days/360 × face_value
    //     → straight to P&L same month, no balance sheet entry
    //
    //  5. Bank funding:
    //     bridge   → variable schedule via LoanEngine, term = ceil(tenor_days/30) months
    //     overdraft → interest = opening_balance × bank_rate × days_in_month/360
    // ══════════════════════════════════════════════════════════════════════════

    public function calculate(Request $request, $companyId, $studyId)
    {
        [$company, $study] = $this->resolveStudy($companyId, $studyId);

        $ga          = $this->getGA($study);
        $durationYrs = (int)($study->duration_years ?? 1);
        $totalMonths = $durationYrs * 12;
        $startDate   = Carbon::parse($study->study_start_date)->startOfMonth();

        $cbeRates  = $this->buildCbeRates($ga, $totalMonths);
        $marginArr = $ga['margin_direct_factoring'] ?? array_fill(0, $totalMonths, 2);

        $rows = DB::table('direct_factoring_projection_rows')
            ->where('study_id', $studyId)
            ->orderBy('row_order')
            ->get();

        if ($rows->isEmpty()) {
            return back()->withErrors(['rows' => 'No Direct Factoring rows found. Please save rows first.']);
        }

        // ── Monthly aggregation buckets ───────────────────────────────────────
        $agg = [];
        for ($m = 0; $m < $totalMonths; $m++) {
            $agg[$m] = [
                'date'                    => $startDate->copy()->addMonths($m)->format('Y-m-01'),
                'new_face_value'          => 0.0,
                'new_disbursements'       => 0.0,
                'outstanding_portfolio'   => 0.0,
                'face_value_collected'    => 0.0,
                'discount_fee_recognised' => 0.0,
                'corridor_adjustment'     => 0.0,
                'admin_fee_income'        => 0.0,
                'ecl_balance'             => 0.0,
                'ecl_provision'           => 0.0,
                'deferred_revenue_added'  => 0.0,
                // bank_interest_expense  = monthly P&L accrual (every month, BS accrued expense)
                'bank_interest_expense'   => 0.0,
                // bank_cash_payment      = cash paid to bank at maturity (bridge: principal + all interest)
                //                          overdraft: same as bank_interest_expense (paid monthly)
                'bank_cash_payment'       => 0.0,
                // bank_principal_repaid  = bank principal repaid (bridge: at maturity | overdraft: 0)
                //                          used by BalanceSheetBuilder to reduce bs_portfolio_loans
                'bank_principal_repaid'   => 0.0,
                'active_contracts'        => 0,
                // BS balance deltas — converted to running balances in second passes (like ECL).
                //
                // bs_deferred_revenue_delta:
                //   Deferred/Unearned Revenue — a LIABILITY (not an asset).
                //   At disbursement month:    += discountFee  (full unearned fee booked as liability)
                //   Every life month:         -= monthlyAmort (slice recognised into P&L, liability shrinks)
                //   At maturity: balance naturally reaches 0 — no extra clearance needed.
                //   Running balance = discount fee received in advance but not yet earned.
                //
                // bs_accrued_expense_delta:
                //   Bridge only — every month: += monthlyBankInt
                //   At maturity:               -= totalBankInterest
                //   ODA / overdraft = 0 (no bridge accrual).
                'bs_deferred_revenue_delta' => 0.0,
                'bs_accrued_expense_delta'  => 0.0,
            ];
        }

        foreach ($rows as $row) {
            $faceValueMonthly = json_decode($row->face_value_monthly ?? '[]', true) ?? [];
            $adminFeeMonthly  = json_decode($row->admin_fee_monthly  ?? '[]', true) ?? [];
            $eclRateMonthly   = json_decode($row->ecl_rate_monthly   ?? '[]', true) ?? [];
            $fundingLoansPct  = json_decode($row->funding_loans_pct  ?? '[]', true) ?? [];

            $tenorDays   = (int)($row->invoice_tenor_days ?? 90);
            $spreadRate  = (float) $row->spread_rate / 100;
            $fundingMode = $row->funding_mode ?? 'bridge';
            $termMonths  = max(1, (int) ceil($tenorDays / 30));

            for ($disbMonth = 0; $disbMonth < $totalMonths; $disbMonth++) {
                $faceValue = (float)($faceValueMonthly[$disbMonth] ?? 0);
                if ($faceValue <= 0) continue;

                // ── Rates at disbursement ─────────────────────────────────────
                $cbeAtDisb  = $cbeRates[$disbMonth] ?? 0.22;
                $clientRate = $cbeAtDisb + $spreadRate;

                // ── Net disbursement & deferred revenue ───────────────────────
                $netDisb      = $faceValue / (1 + $clientRate * $tenorDays / 360);
                $discountFee  = $faceValue - $netDisb;
                $monthlyAmort = $termMonths > 0 ? $discountFee / $termMonths : $discountFee;

                // ── Book disbursement month ───────────────────────────────────
                $agg[$disbMonth]['new_face_value']         += $faceValue;
                $agg[$disbMonth]['new_disbursements']      += $netDisb;
                $agg[$disbMonth]['deferred_revenue_added'] += $discountFee;

                // Book the full discount fee as Deferred/Unearned Revenue LIABILITY at origination.
                // This liability counts down each month as the fee is recognised into P&L.
                $agg[$disbMonth]['bs_deferred_revenue_delta'] += $discountFee;

                // FIX: Admin fee one-time at origination = netDisb × rate%
                $adminFeePct = (float)($adminFeeMonthly[$disbMonth] ?? 1) / 100;
                $agg[$disbMonth]['admin_fee_income'] += $netDisb * $adminFeePct;

                // ── Face value collected at maturity ──────────────────────────
                // The full face value is received from the client when the invoice
                // matures (last period of its life = disbMonth + termMonths - 1).
                $maturityMonth = $disbMonth + $termMonths - 1;
                if ($maturityMonth < $totalMonths) {
                    $agg[$maturityMonth]['face_value_collected'] += $faceValue;
                }

                // ── Walk the invoice life ─────────────────────────────────────
                $prevCbe              = $cbeAtDisb;
                $totalBankInterest    = 0.0;

                for ($lifeIdx = 0; $lifeIdx < $termMonths; $lifeIdx++) {
                    $studyMonth = $disbMonth + $lifeIdx;
                    if ($studyMonth >= $totalMonths) break;

                    $currentCbe = $cbeRates[$studyMonth] ?? 0.22;

                    // Corridor adjustment — only when CBE changes mid-life
                    if ($lifeIdx > 0 && $currentCbe !== $prevCbe) {
                        $remainingDays = (int) round($tenorDays * ($termMonths - $lifeIdx) / $termMonths);
                        $corridorAdj = ($currentCbe - $prevCbe) * $remainingDays / 360 * $faceValue;
                        $agg[$studyMonth]['corridor_adjustment'] += $corridorAdj;
                    }
                    $prevCbe = $currentCbe;

                    // Deferred revenue amortisation into P&L each month.
                    $agg[$studyMonth]['discount_fee_recognised'] += $monthlyAmort;

                    // Deferred revenue LIABILITY decreases each month as fee is earned.
                    // +discountFee was booked at disbursement; -monthlyAmort each life month
                    // naturally zeros the balance at maturity. No separate clearance needed.
                    $agg[$studyMonth]['bs_deferred_revenue_delta'] -= $monthlyAmort;

                    // Outstanding portfolio (face value still open)
                    $agg[$studyMonth]['outstanding_portfolio'] += $faceValue;

                    $eclPct = (float)($eclRateMonthly[$studyMonth] ?? 1) / 100;
                    $agg[$studyMonth]['ecl_balance'] += $faceValue * $eclPct;

                    // Active contract count
                    $agg[$studyMonth]['active_contracts'] += 1;

                    // ── Bank funding interest ─────────────────────────────────
                    $bankLoansPct  = (float)($fundingLoansPct[$disbMonth] ?? 80) / 100;
                    $bankPrincipal = $netDisb * $bankLoansPct;

                    if ($bankPrincipal > 0) {
                        $bankRate    = $currentCbe + (float)($marginArr[$studyMonth] ?? 2) / 100;
                        $daysInMonth = (int) $startDate->copy()->addMonths($studyMonth)->daysInMonth;

                        if ($fundingMode === 'overdraft') {
                            // Overdraft: paid monthly — no accrual builds up
                            $monthlyBankInt = round($bankPrincipal * $bankRate * $daysInMonth / 360, 2);
                            $agg[$studyMonth]['bank_interest_expense'] += $monthlyBankInt;
                            $agg[$studyMonth]['bank_cash_payment']     += $monthlyBankInt;

                        } else {
                            // Bridge: accrues monthly, paid at maturity
                            $openingBalance = $bankPrincipal * ($termMonths - $lifeIdx) / $termMonths;
                            $monthlyBankInt = round($openingBalance * $bankRate * $daysInMonth / 360, 2);
                            $agg[$studyMonth]['bank_interest_expense']    += $monthlyBankInt;
                            $totalBankInterest                             += $monthlyBankInt;
                            // BS expense delta: +slice every month
                            $agg[$studyMonth]['bs_accrued_expense_delta'] += $monthlyBankInt;
                        }
                    }
                }

                // ── Bridge: write lump cash payment at maturity ───────────────
                if ($fundingMode !== 'overdraft') {
                    $bankLoansPct  = (float)($fundingLoansPct[$disbMonth] ?? 80) / 100;
                    $bankPrincipal = $netDisb * $bankLoansPct;
                    if ($bankPrincipal > 0 && $maturityMonth < $totalMonths) {
                        $agg[$maturityMonth]['bank_cash_payment']          += round($bankPrincipal + $totalBankInterest, 2);
                        $agg[$maturityMonth]['bank_principal_repaid']      += round($bankPrincipal, 2);
                        // BS expense delta: subtract full accumulated interest → resets to 0
                        $agg[$maturityMonth]['bs_accrued_expense_delta']   -= round($totalBankInterest, 4);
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

        // ── BS deferred revenue second pass ──────────────────────────────────
        // Converts discount fee deltas into a running liability balance.
        // +discountFee at disbursement, -monthlyAmort each life month → reaches 0 at maturity.
        $prevBsDef = 0.0;
        for ($m = 0; $m < $totalMonths; $m++) {
            $prevBsDef = round($prevBsDef + $agg[$m]['bs_deferred_revenue_delta'], 4);
            $agg[$m]['bs_deferred_revenue'] = max(0.0, $prevBsDef);
        }

        // ── BS accrued expense second pass ────────────────────────────────────
        // Converts bridge bank interest deltas into a running payable balance.
        // +monthlyBankInt every life month, −totalBankInterest at maturity → resets to 0.
        // ODA and overdraft rows contribute 0.
        $prevBsExp = 0.0;
        for ($m = 0; $m < $totalMonths; $m++) {
            $prevBsExp = round($prevBsExp + $agg[$m]['bs_accrued_expense_delta'], 4);
            $agg[$m]['bs_accrued_expense'] = max(0.0, $prevBsExp);
        }

        // ── Persist ───────────────────────────────────────────────────────────
        DB::table('direct_factoring_projection_results')
            ->where('study_id', $studyId)
            ->delete();

        foreach ($agg as $m => $bucket) {
            DB::table('direct_factoring_projection_results')->insert([
                'study_id'                 => $studyId,
                'month'                    => $bucket['date'],
                'new_face_value'           => round($bucket['new_face_value'],          2),
                'new_disbursements'        => round($bucket['new_disbursements'],       2),
                'outstanding_portfolio'    => round($bucket['outstanding_portfolio'],   2),
                'face_value_collected'     => round($bucket['face_value_collected'],    2),
                'discount_fee_recognised'  => round($bucket['discount_fee_recognised'], 2),
                'corridor_adjustment'      => round($bucket['corridor_adjustment'],     2),
                'admin_fee_income'         => round($bucket['admin_fee_income'],        2),
                'ecl_provision'            => round($bucket['ecl_provision'],           2),
                'deferred_revenue'         => round($bucket['bank_cash_payment'],       2),
                'bank_interest_expense'    => round($bucket['bank_interest_expense'],   2),
                'bank_principal_repaid'    => round($bucket['bank_principal_repaid'],   2),
                'bs_accrued_revenue'       => round($bucket['bs_deferred_revenue'],    4),
                'bs_accrued_expense'       => round($bucket['bs_accrued_expense'],      4),
                'active_contracts'         => $bucket['active_contracts'],
                'created_at'               => now(),
                'updated_at'               => now(),
            ]);
        }

        DB::table('direct_factoring_projection_rows')
            ->where('study_id', $studyId)
            ->update(['is_calculated' => true, 'updated_at' => now()]);

        StudySectionStatus::markCalculated((int) $studyId, 'direct_factoring');

        return back()->with('flash_success', 'Direct Factoring projection calculated successfully.');
    }

    // ══════════════════════════════════════════════════════════════════════════
    //  LOAN REPORT API  (GET — bypasses Inertia middleware)
    //
    //  Bridge rows  → re-runs LoanEngine for the bank funding loan, returns
    //                 full amortisation schedule per disbursement batch.
    //  Overdraft rows → summary only, no schedule (no LoanEngine needed).
    // ══════════════════════════════════════════════════════════════════════════

    public function loanReport($companyId, $studyId)
    {
        [$company, $study] = $this->resolveStudy($companyId, $studyId);

        $ga          = $this->getGA($study);
        $durationYrs = (int)($study->duration_years ?? 1);
        $totalMonths = $durationYrs * 12;
        $startDate   = Carbon::parse($study->study_start_date)->startOfMonth();
        $cbeRates    = $this->buildCbeRates($ga, $totalMonths);
        $marginArr   = $ga['margin_direct_factoring'] ?? array_fill(0, $totalMonths, 2);

        $rows = DB::table('direct_factoring_projection_rows')
            ->where('study_id', $studyId)
            ->orderBy('row_order')
            ->get();

        $loans = [];

        foreach ($rows as $row) {
            $faceValueMonthly = json_decode($row->face_value_monthly ?? '[]', true) ?? [];
            $fundingLoansPct  = json_decode($row->funding_loans_pct  ?? '[]', true) ?? [];

            $tenorDays   = (int)($row->invoice_tenor_days ?? 90);
            $termMonths  = max(1, (int) ceil($tenorDays / 30));
            $spreadRate  = (float) $row->spread_rate / 100;
            $fundingMode = $row->funding_mode ?? 'bridge';

            for ($disbMonth = 0; $disbMonth < $totalMonths; $disbMonth++) {
                $faceValue = (float)($faceValueMonthly[$disbMonth] ?? 0);
                if ($faceValue <= 0) continue;

                $cbeAtDisb   = $cbeRates[$disbMonth] ?? 0.22;
                $clientRate  = $cbeAtDisb + $spreadRate;
                $netDisb     = $faceValue / (1 + $clientRate * $tenorDays / 360);
                $discountFee = $faceValue - $netDisb;

                $bankLoansPct  = (float)($fundingLoansPct[$disbMonth] ?? 80) / 100;
                $bankPrincipal = round($netDisb * $bankLoansPct, 2);
                $bankMargin    = (float)($marginArr[$disbMonth] ?? 2) / 100;
                $bankRate      = $cbeAtDisb + $bankMargin;
                $disbDate      = $startDate->copy()->addMonths($disbMonth)->startOfMonth();

                $bankSchedule = [];
                $bankSummary  = [];

                if ($fundingMode === 'bridge' && $bankPrincipal > 0) {
                    // Build corridor changes for the bank bridge loan
                    $bankCorridorChanges = [];
                    $prev = null;
                    for ($m = $disbMonth; $m < min($disbMonth + $termMonths, $totalMonths); $m++) {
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

                    $bankParams = [
                        'principal'            => $bankPrincipal,
                        'annual_rate'          => $bankRate,
                        'term_months'          => $termMonths,
                        'disbursement_date'    => $disbDate->format('Y-m-d'),
                        'payment_timing'       => 'end',
                        'installment_interval' => 'monthly',
                        'schedule_type'        => 'variable',
                        'grace_months'         => 0,
                        'step_pct'             => 0,
                        'step_interval'        => 'annual',
                        'corridor_changes'     => $bankCorridorChanges,
                        'margin'               => $bankMargin,
                    ];

                    try {
                        $bankResult   = LoanEngine::generate($bankParams);
                        $bankSchedule = $bankResult['schedule'] ?? [];
                        $bankSummary  = $bankResult['summary']  ?? [];
                    } catch (\Throwable $e) {
                        \Log::error("DFLoanReport EXCEPTION row#{$row->id} disbMonth#{$disbMonth}: " . $e->getMessage());
                        continue;
                    }
                }

                $loans[] = [
                    'client_name'        => $row->investing_category,
                    'funding_mode'       => $fundingMode,
                    'tenor_days'         => $tenorDays,
                    'term_months'        => $termMonths,
                    'disb_month_label'   => $disbDate->format('M Y'),
                    'client_face_value'  => round($faceValue,    2),
                    'client_net_disb'    => round($netDisb,      2),
                    'client_discount_fee'=> round($discountFee,  2),
                    'client_rate_pct'    => $clientRate * 100,
                    'client_cbe_pct'     => $cbeAtDisb  * 100,
                    'client_spread_pct'  => $spreadRate * 100,
                    'bank_loans_pct'     => $bankLoansPct * 100,
                    'bank_principal'     => $bankPrincipal,
                    'bank_rate_pct'      => $bankRate  * 100,
                    'bank_margin_pct'    => $bankMargin * 100,
                    'bank_summary'       => $bankSummary,
                    'bank_schedule'      => $bankSchedule,
                ];
            }
        }

        return response()->json(['loans' => $loans]);
    }

    // ══════════════════════════════════════════════════════════════════════════
    //  LOAN REPORT EXCEL EXPORT  (GET)
    // ══════════════════════════════════════════════════════════════════════════

    public function loanExport($companyId, $studyId)
    {
        $reportData = json_decode(
            $this->loanReport($companyId, $studyId)->getContent(),
            true
        );
        $loans = $reportData['loans'] ?? [];

        [$company, $study] = $this->resolveStudy($companyId, $studyId);

        $NAVY     = '0B1120';
        $WHITE    = 'FFFFFF';
        $HDR_BG   = '1e3a5f';
        $HDR_BANK = '0f3a2a';
        $SCHED_B  = '08101c';

        $spreadsheet = new Spreadsheet();
        $spreadsheet->removeSheetByIndex(0);

        // ── Summary sheet ─────────────────────────────────────────────────────
        $summary = $spreadsheet->createSheet();
        $summary->setTitle('Summary');
        $summary->setCellValue('A1', 'Direct Factoring Report — ' . $study->name);
        $summary->setCellValue('A2', 'Generated: ' . now()->format('d M Y H:i'));

        $headers = [
            'A' => 'Client / Category', 'B' => 'Disb. Month',   'C' => 'Tenor (Days)',
            'D' => 'Term (Months)',      'E' => 'Face Value',     'F' => 'Net Disbursed',
            'G' => 'Discount Fee',       'H' => 'Client Rate %',  'I' => 'Funding Mode',
            'J' => 'Bank Principal',     'K' => 'Bank Rate %',
        ];
        foreach ($headers as $col => $hdr) { $summary->setCellValue("{$col}4", $hdr); }

        $summary->getStyle('A4:K4')->applyFromArray([
            'font'      => ['bold' => true, 'size' => 9, 'color' => ['rgb' => $WHITE]],
            'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => $HDR_BG]],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
        ]);

        $sumRow = 5;
        foreach ($loans as $loan) {
            $summary->setCellValue("A{$sumRow}", $loan['client_name']);
            $summary->setCellValue("B{$sumRow}", $loan['disb_month_label']);
            $summary->setCellValue("C{$sumRow}", $loan['tenor_days']);
            $summary->setCellValue("D{$sumRow}", $loan['term_months']);
            $summary->setCellValue("E{$sumRow}", $loan['client_face_value']);
            $summary->setCellValue("F{$sumRow}", $loan['client_net_disb']);
            $summary->setCellValue("G{$sumRow}", $loan['client_discount_fee']);
            $summary->setCellValue("H{$sumRow}", round($loan['client_rate_pct'], 2));
            $summary->setCellValue("I{$sumRow}", strtoupper($loan['funding_mode']));
            $summary->setCellValue("J{$sumRow}", $loan['bank_principal']);
            $summary->setCellValue("K{$sumRow}", round($loan['bank_rate_pct'], 2));

            foreach (['E', 'F', 'G', 'J'] as $col) {
                $summary->getStyle("{$col}{$sumRow}")->getNumberFormat()->setFormatCode('#,##0.00');
            }
            $bg = ($sumRow % 2 === 0) ? '0b1323' : '0e1520';
            $summary->getStyle("A{$sumRow}:K{$sumRow}")->applyFromArray([
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => $bg]],
                'font' => ['color' => ['rgb' => 'cbd5e1'], 'size' => 8],
            ]);
            $sumRow++;
        }

        foreach (['A'=>22,'B'=>12,'C'=>12,'D'=>12,'E'=>16,'F'=>16,'G'=>14,'H'=>12,'I'=>12,'J'=>16,'K'=>12] as $col=>$w) {
            $summary->getColumnDimension($col)->setWidth($w);
        }
        $summary->getStyle('A1:K3')->applyFromArray([
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => $NAVY]],
            'font' => ['color' => ['rgb' => $WHITE]],
        ]);

        // ── Per-loan sheets (bridge only) ─────────────────────────────────────
        foreach ($loans as $loanIdx => $loan) {
            if ($loan['funding_mode'] !== 'bridge') continue;
            if (empty($loan['bank_schedule'])) continue;

            $sheetTitle = substr(
                preg_replace('/[^a-z0-9 ]/i', '', $loan['client_name'])
                . ' ' . $loan['disb_month_label'],
                0, 31
            );

            $ws = $spreadsheet->createSheet();
            $ws->setTitle($sheetTitle ?: 'Loan_' . ($loanIdx + 1));

            $ws->setCellValue('A1', $loan['client_name'] . ' — ' . $loan['disb_month_label']);
            $ws->setCellValue('A2',
                'Face Value: '    . number_format($loan['client_face_value'],   2) .
                '  |  Net Disb: ' . number_format($loan['client_net_disb'],     2) .
                '  |  Discount Fee: ' . number_format($loan['client_discount_fee'], 2) .
                '  |  Rate: '     . round($loan['client_rate_pct'], 2) . '%'
            );

            // Invoice summary block
            $ws->setCellValue('A4', '▸ CLIENT INVOICE');
            foreach ([
                'A5' => 'Tenor (days)',   'B5' => $loan['tenor_days'],
                'A6' => 'Face Value',     'B6' => $loan['client_face_value'],
                'A7' => 'Net Disbursed',  'B7' => $loan['client_net_disb'],
                'A8' => 'Discount Fee',   'B8' => $loan['client_discount_fee'],
                'A9' => 'Discount Rate %','B9' => round($loan['client_rate_pct'], 2),
            ] as $cell => $val) {
                $ws->setCellValue($cell, $val);
            }
            foreach (['B6', 'B7', 'B8'] as $cell) {
                $ws->getStyle($cell)->getNumberFormat()->setFormatCode('#,##0.00');
            }

            // Bank schedule block
            $ws->setCellValue('J4', '▸ BANK BRIDGE SCHEDULE');
            $ws->setCellValue('J2',
                'Principal: ' . number_format($loan['bank_principal'], 2) .
                '  |  Rate: ' . round($loan['bank_rate_pct'], 2) . '%' .
                '  |  Margin: ' . round($loan['bank_margin_pct'], 2) . '%'
            );

            $bankCols = [
                'J' => 'Period', 'K' => 'Date',       'L' => 'Days',
                'M' => 'Opening Bal', 'N' => 'Interest', 'O' => 'Installment',
                'P' => 'Principal',   'Q' => 'Closing Bal',
            ];
            foreach ($bankCols as $col => $hdr) { $ws->setCellValue("{$col}5", $hdr); }
            $ws->getStyle('J5:Q5')->applyFromArray([
                'font'      => ['bold' => true, 'size' => 9, 'color' => ['rgb' => $WHITE]],
                'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => $HDR_BANK]],
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
            ]);

            $dataRow = 6;
            foreach ($loan['bank_schedule'] as $idx => $b) {
                $isDisb = ($b['row_type'] ?? '') === 'disbursement';
                $isLast = ($b['is_adjusted'] ?? false);
                $bg = $isDisb ? '0d1f0d' : ($isLast ? '0d1f0d' : ($idx % 2 === 0 ? $SCHED_B : '0a140e'));

                $ws->setCellValue("J{$dataRow}", $b['period']          ?? '');
                $ws->setCellValue("K{$dataRow}", $b['date']            ?? ($b['period_end'] ?? ''));
                $ws->setCellValue("L{$dataRow}", $b['days']            ?? '');
                $ws->setCellValue("M{$dataRow}", $b['opening_balance'] ?? 0);
                $ws->setCellValue("N{$dataRow}", $b['interest']        ?? ($b['interest_payment'] ?? 0));
                $ws->setCellValue("O{$dataRow}", $b['installment']     ?? 0);
                $ws->setCellValue("P{$dataRow}", $b['principal']       ?? 0);
                $ws->setCellValue("Q{$dataRow}", $b['closing_balance'] ?? 0);

                foreach (['M', 'N', 'O', 'P', 'Q'] as $col) {
                    $ws->getStyle("{$col}{$dataRow}")->getNumberFormat()->setFormatCode('#,##0.00');
                }
                $ws->getStyle("J{$dataRow}:Q{$dataRow}")->applyFromArray([
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => $bg]],
                    'font' => ['color' => ['rgb' => ($isDisb ? '4ade80' : 'a7f3d0')], 'size' => 8],
                ]);
                $ws->getRowDimension($dataRow)->setRowHeight(16);
                $dataRow++;
            }

            foreach (['A'=>18,'B'=>14,'J'=>7,'K'=>11,'L'=>6,'M'=>14,'N'=>13,'O'=>13,'P'=>13,'Q'=>14] as $col=>$w) {
                $ws->getColumnDimension($col)->setWidth($w);
            }
            $ws->getStyle("A1:Q3")->applyFromArray([
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => $NAVY]],
                'font' => ['color' => ['rgb' => $WHITE]],
            ]);
            $ws->getRowDimension(1)->setRowHeight(22);
        }

        $spreadsheet->setActiveSheetIndex(0);

        $filename = 'DirectFactoring_Report_'
            . preg_replace('/[^a-z0-9]/i', '_', $study->name)
            . '_' . date('Ymd') . '.xlsx';

        $writer = new Xlsx($spreadsheet);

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