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

        $revenueStreams   = json_decode($study->products   ?? '[]', true) ?? [];
        $sectionStatuses  = StudySectionStatus::forStudy((int) $studyId);
        $totalMonths      = StudyPeriod::months($study);   // to December of the last year (round 3, as Vero)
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
        // The ODA panel shows CBE + this margin: the rate the ODA statement of the Financial Results charges.
        $gaOdaRate   = $ga['odas_margin']             ?? array_fill(0, $totalMonths, 2.75);

        return Inertia::render('FinancialStudies/Sales/DirectFactoringProjection', [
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
            'gaMarginDF'       => array_values((array) $gaMarginDF),
            'gaOdaRate'        => array_values((array) $gaOdaRate),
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
        OperationStart::rejectBefore($study, $inRows, 'face_value_monthly', 'invoice purchase');
        $durationYrs = (int)($study->duration_years ?? 1);
        $totalMonths = StudyPeriod::months($study);   // to December of the last year (round 3, as Vero)

        DB::table('direct_factoring_projection_rows')
            ->where('study_id', $studyId)
            ->delete();
        if ($inRows === []) {
            // no row buys invoices any more: the last calculation goes with them, or the statements keep reading it
            // (as consumer finance)
            DB::table('direct_factoring_projection_results')->where('study_id', $studyId)->delete();
        }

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
    //  1. discount_fee      = face_value × client_rate × tenor_days/360 (discount on the face value, Vero's rule)
    //     net_disbursement  = face_value − discount_fee; the admin fee is a % of the face value
    //  2. discount_fee → Deferred Revenue (liability), earned 30 days a month from the purchase month and the days
    //     left in the last month (Vero's 30-day slices): 45 days → 30/45 in month 1, 15/45 in month 2
    //  3. The face value is collected ceil(tenor_days/30) months after the purchase month (bought at the end of the
    //     month: 31 January + 270 days = 28 October → collected in October)
    //
    //  4. Corridor change month:
    //     adjustment = (new_cbe − old_cbe) × remaining_days/360 × face_value
    //     → straight to P&L same month, no balance sheet entry
    //
    //  5. Funding of the debt share:
    //     bridge → a bank loan of the whole bank principal, interest paid every month on the month's days/360 while
    //              the invoice is open, principal repaid in the collection month (new_disbursements_bank), as Vero
    //     ODA    → drawn on the ODA facility in the disbursement month (new_disbursements_oda); the ODA statement
    //              of the Financial Results charges the interest and settles it from surplus cash. No bank loan.
    // ══════════════════════════════════════════════════════════════════════════

    public function calculate(Request $request, $companyId, $studyId)
    {
        [$company, $study] = $this->resolveStudy($companyId, $studyId);

        $ga          = $this->getGA($study);
        $durationYrs = (int)($study->duration_years ?? 1);
        $totalMonths = StudyPeriod::months($study);   // to December of the last year (round 3, as Vero)
        $startDate   = Carbon::parse($study->study_start_date)->startOfMonth();

        $cbeRates  = $this->buildCbeRates($ga, $totalMonths);
        $marginArr = $ga['margin_direct_factoring'] ?? array_fill(0, $totalMonths, 2);

        $rows = DB::table('direct_factoring_projection_rows')
            ->where('study_id', $studyId)
            ->orderBy('row_order')
            ->get();

        if ($rows->isEmpty()) {
            // nothing to buy: the results of the last calculation go too, or the statements keep reading them
            DB::table('direct_factoring_projection_results')->where('study_id', $studyId)->delete();
            return back()->withErrors(['rows' => 'No Direct Factoring rows found. Please save rows first.']);
        }

        // ── Monthly aggregation buckets ───────────────────────────────────────
        $agg = [];
        for ($m = 0; $m < $totalMonths; $m++) {
            $agg[$m] = [
                'date'                    => $startDate->copy()->addMonths($m)->format('Y-m-01'),
                'new_face_value'          => 0.0,
                'new_disbursements'       => 0.0,
                // the debt share of the month's disbursements, by lender (bridge rows → bank, ODA rows → ODA)
                'new_disbursements_bank'  => 0.0,
                'new_disbursements_oda'   => 0.0,
                'outstanding_portfolio'   => 0.0,
                'face_value_collected'    => 0.0,
                'discount_fee_recognised' => 0.0,
                'corridor_adjustment'     => 0.0,
                'admin_fee_income'        => 0.0,
                'ecl_balance'             => 0.0,
                'ecl_provision'           => 0.0,
                'deferred_revenue_added'  => 0.0,
                // bank_interest_expense  = the month's bank interest (P&L), paid the same month
                'bank_interest_expense'   => 0.0,
                // bank_cash_payment      = cash paid to the bank (bridge: the month's interest, and the principal in
                //                          the collection month)
                'bank_cash_payment'       => 0.0,
                // bank_principal_repaid  = bank principal repaid (bridge: in the collection month | ODA rows: no bank loan)
                //                          used by BalanceSheetBuilder to reduce bs_portfolio_loans
                'bank_principal_repaid'   => 0.0,
                'active_contracts'        => 0,
                // BS balance deltas — converted to running balances in second passes (like ECL).
                //
                // bs_deferred_revenue_delta:
                //   Deferred/Unearned Revenue — a LIABILITY (not an asset).
                //   At disbursement month:    += discountFee  (full unearned fee booked as liability)
                //   Every life month:         -= the month's 30-day slice (recognised into P&L, liability shrinks)
                //   Last life month: balance naturally reaches 0 — no extra clearance needed.
                //   Running balance = discount fee received in advance but not yet earned.
                //
                // bs_accrued_expense_delta:
                //   Always 0: the bridge interest is paid every month (nothing accrued since phase 4).
                'bs_deferred_revenue_delta' => 0.0,
                'bs_accrued_expense_delta'  => 0.0,
            ];
        }

        foreach ($rows as $row) {
            $faceValueMonthly = OperationStart::ignoreBefore(json_decode($row->face_value_monthly ?? '[]', true) ?? [], OperationStart::index($study)); // an amount stored before the operation start (it was moved later) lends nothing
            $adminFeeMonthly  = json_decode($row->admin_fee_monthly  ?? '[]', true) ?? [];
            $eclRateMonthly   = json_decode($row->ecl_rate_monthly   ?? '[]', true) ?? [];
            $fundingLoansPct  = json_decode($row->funding_loans_pct  ?? '[]', true) ?? [];
            $fundingEquityPct = json_decode($row->funding_equity_pct ?? '[]', true) ?? [];

            $tenorDays   = (int)($row->invoice_tenor_days ?? 90);
            $spreadRate  = (float) $row->spread_rate / 100;
            $odaFunded   = self::isOdaFunded($row->funding_mode ?? 'bridge');
            $termMonths  = max(1, (int) ceil($tenorDays / 30));

            for ($disbMonth = 0; $disbMonth < $totalMonths; $disbMonth++) {
                $faceValue = (float)($faceValueMonthly[$disbMonth] ?? 0);
                if ($faceValue <= 0) continue;

                // ── Rates at disbursement ─────────────────────────────────────
                $cbeAtDisb  = $cbeRates[$disbMonth] ?? 0.22;
                $clientRate = $cbeAtDisb + $spreadRate;

                // ── Discount on the face value & deferred revenue (Vero's rule, phase 4) ─────────────
                // Face 21,000,000 for 270 days at 26 %: discount 21,000,000 × 26 % × 270/360 = 4,095,000, paid out
                // 16,905,000. (It used to be a true discount: 21,000,000 ÷ (1 + 26 % × 270/360) = 17,573,222.)
                $discountFee   = $faceValue * $clientRate * $tenorDays / 360;
                $netDisb       = $faceValue - $discountFee;
                $discountSlices = self::discountByMonth($discountFee, $tenorDays);

                // ── Book disbursement month ───────────────────────────────────
                $agg[$disbMonth]['new_face_value']         += $faceValue;
                $agg[$disbMonth]['new_disbursements']      += $netDisb;
                $agg[$disbMonth]['deferred_revenue_added'] += $discountFee;

                // Book the full discount fee as Deferred/Unearned Revenue LIABILITY at origination.
                // This liability counts down each month as the fee is recognised into P&L.
                $agg[$disbMonth]['bs_deferred_revenue_delta'] += $discountFee;

                // Admin fee one-time at origination = face value × rate % (on the face value, as Vero and as this
                // system's Portfolio Mortgage; it used to be on the net disbursement)
                $adminFeePct = (float)($adminFeeMonthly[$disbMonth] ?? 1) / 100;
                $agg[$disbMonth]['admin_fee_income'] += $faceValue * $adminFeePct;

                // ── Face value collected ceil(tenor/30) months after the purchase month ─────────────
                // The invoice is open at the end of its termMonths life months and the full face value comes in the
                // month after them (it used to come in the last life month, one month early).
                $collectionMonth = $disbMonth + $termMonths;
                if ($collectionMonth < $totalMonths) {
                    $agg[$collectionMonth]['face_value_collected'] += $faceValue;
                }

                // ── Debt share: a bank bridge loan (Bridge rows) or an ODA drawdown (ODA rows) ────────────
                // An ODA row borrows nothing from the bank: its debt share (100 − equity %) is drawn on the ODA, and the
                // ODA statement of the Financial Results charges the interest. It used to be booked by the Financial
                // Results as a bank loan of that share that cost nothing and was never repaid (fix A2, found comparing
                // with Vero).
                $bankPrincipal = 0.0;
                if ($odaFunded) {
                    $odaPct = max(0.0, 100 - (float)($fundingEquityPct[$disbMonth] ?? 20)) / 100;
                    $agg[$disbMonth]['new_disbursements_oda'] += $netDisb * $odaPct;
                } else {
                    $bankPrincipal = $netDisb * (float)($fundingLoansPct[$disbMonth] ?? 80) / 100;
                    $agg[$disbMonth]['new_disbursements_bank'] += $bankPrincipal;
                }

                // ── Walk the invoice life ─────────────────────────────────────
                $prevCbe              = $cbeAtDisb;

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

                    // Deferred revenue earned this month: the month's 30-day slice of the discount.
                    $agg[$studyMonth]['discount_fee_recognised'] += $discountSlices[$lifeIdx];

                    // Deferred revenue LIABILITY decreases each month as fee is earned.
                    // +discountFee was booked at disbursement; the slices add up to it, so the balance
                    // reaches 0 in the last life month. No separate clearance needed.
                    $agg[$studyMonth]['bs_deferred_revenue_delta'] -= $discountSlices[$lifeIdx];

                    // Outstanding portfolio (face value still open)
                    $agg[$studyMonth]['outstanding_portfolio'] += $faceValue;

                    $eclPct = (float)($eclRateMonthly[$studyMonth] ?? 1) / 100;
                    $agg[$studyMonth]['ecl_balance'] += $faceValue * $eclPct;

                    // Active contract count
                    $agg[$studyMonth]['active_contracts'] += 1;

                    // ── Bank bridge loan interest ─────────────────────────────
                    if ($bankPrincipal > 0) {
                        $bankRate    = $currentCbe + (float)($marginArr[$studyMonth] ?? 2) / 100;
                        $daysInMonth = (int) $startDate->copy()->addMonths($studyMonth)->daysInMonth;

                        // The whole principal is outstanding until the invoice is collected and the bank is repaid in
                        // one go, so the interest runs on all of it (fix C1, compared with Vero). The interest is paid
                        // every month, as Vero (it used to be accrued and paid with the principal at maturity).
                        $monthlyBankInt = round($bankPrincipal * $bankRate * $daysInMonth / 360, 2);
                        $agg[$studyMonth]['bank_interest_expense'] += $monthlyBankInt;
                        $agg[$studyMonth]['bank_cash_payment']     += $monthlyBankInt;
                    }
                }

                // ── Bridge: the principal is repaid in the collection month ───────────
                if ($bankPrincipal > 0 && $collectionMonth < $totalMonths) {
                    $agg[$collectionMonth]['bank_cash_payment']     += round($bankPrincipal, 2);
                    $agg[$collectionMonth]['bank_principal_repaid'] += round($bankPrincipal, 2);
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
        // +discountFee at disbursement, −the month's slice each life month → reaches 0 in the last life month.
        $prevBsDef = 0.0;
        for ($m = 0; $m < $totalMonths; $m++) {
            $prevBsDef = round($prevBsDef + $agg[$m]['bs_deferred_revenue_delta'], 4);
            $agg[$m]['bs_deferred_revenue'] = max(0.0, $prevBsDef);
        }

        // ── BS accrued expense second pass ────────────────────────────────────
        // Running payable balance of the deltas. The bridge interest is paid every month, so it stays 0; the column
        // is still written for the results table and the Financial Results that read it.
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
                'new_disbursements_bank'   => round($bucket['new_disbursements_bank'],  2),
                'new_disbursements_oda'    => round($bucket['new_disbursements_oda'],   2),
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
    //  Bridge rows → the bank bridge loan per disbursement batch, month by month, exactly as calculate()
    //                books it (bridgeLoanSchedule).
    //  ODA rows    → summary only: no bank loan, the debt share is drawn on the ODA.
    // ══════════════════════════════════════════════════════════════════════════

    public function loanReport($companyId, $studyId)
    {
        [$company, $study] = $this->resolveStudy($companyId, $studyId);

        $ga          = $this->getGA($study);
        $durationYrs = (int)($study->duration_years ?? 1);
        $totalMonths = StudyPeriod::months($study);   // to December of the last year (round 3, as Vero)
        $startDate   = Carbon::parse($study->study_start_date)->startOfMonth();
        $cbeRates    = $this->buildCbeRates($ga, $totalMonths);
        $marginArr   = $ga['margin_direct_factoring'] ?? array_fill(0, $totalMonths, 2);

        $rows = DB::table('direct_factoring_projection_rows')
            ->where('study_id', $studyId)
            ->orderBy('row_order')
            ->get();

        $loans = [];

        foreach ($rows as $row) {
            $faceValueMonthly = OperationStart::ignoreBefore(json_decode($row->face_value_monthly ?? '[]', true) ?? [], OperationStart::index($study)); // an amount stored before the operation start (it was moved later) lends nothing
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
                // The same discount on the face value as calculate()
                $discountFee = $faceValue * $clientRate * $tenorDays / 360;
                $netDisb     = $faceValue - $discountFee;

                $bankLoansPct  = self::isOdaFunded($fundingMode) ? 0.0 : (float)($fundingLoansPct[$disbMonth] ?? 80) / 100;
                $bankPrincipal = round($netDisb * $bankLoansPct, 2);
                $bankMargin    = (float)($marginArr[$disbMonth] ?? 2) / 100;
                $bankRate      = $cbeAtDisb + $bankMargin;
                $disbDate      = $startDate->copy()->addMonths($disbMonth)->startOfMonth();

                $bankSchedule = [];
                $bankSummary  = [];

                if ($bankPrincipal > 0) {
                    // The same bridge loan as calculate(): the whole principal for the invoice's life, interest paid
                    // each month at that month's corridor + the bank margin, the principal repaid in the collection month.
                    [$bankSchedule, $bankSummary] = $this->bridgeLoanSchedule(
                        $bankPrincipal, $cbeRates, $marginArr, $disbMonth, $termMonths, $totalMonths, $startDate
                    );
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
                    'client_schedule'    => self::clientSchedule($discountFee, $tenorDays, $disbMonth, $startDate),
                ];
            }
        }

        return response()->json(['loans' => $loans]);
    }

    /**
     * The discount of one invoice batch earned month by month, as Vero: 30 days in each month from the purchase month
     * and the days left in the last one. 45 days → 30/45 then 15/45 of the discount; 270 days → 9 × 30/270.
     *
     * @return list<float> one amount per life month (ceil(tenor / 30) months), adding up to the discount
     */
    private static function discountByMonth(float $discount, int $tenorDays): array
    {
        if ($tenorDays <= 0) {
            return [$discount];
        }
        $slices = [];
        for ($days = $tenorDays; $days > 0; $days -= 30) {
            $slices[] = $discount * min(30, $days) / $tenorDays;
        }

        return $slices;
    }

    /**
     * The discount earned month by month for the loan report, from discountByMonth(): what calculate() books.
     *
     * @return list<array{month_label: string, recognised: float, cumulative: float, deferred_balance: float}>
     */
    private static function clientSchedule(float $discount, int $tenorDays, int $disbMonth, Carbon $startDate): array
    {
        $rows = [];
        $cumulative = 0.0;
        foreach (self::discountByMonth($discount, $tenorDays) as $lifeIdx => $earned) {
            $cumulative += $earned;
            $rows[] = [
                'month_label'      => $startDate->copy()->addMonths($disbMonth + $lifeIdx)->format('M Y'),
                'recognised'       => round($earned, 2),
                'cumulative'       => round($cumulative, 2),
                'deferred_balance' => round(max(0.0, $discount - $cumulative), 2),
            ];
        }

        return $rows;
    }

    /**
     * The bridge loan behind one month's invoices, as calculate() books it: the whole principal is outstanding while
     * the invoices are open, the interest of each month (that month's corridor + the bank margin on the month's
     * days / 360) is paid that month, and the principal is repaid in the collection month, ceil(tenor / 30) months after
     * the purchase month. Rows use LoanEngine's field names (the report and the export read them).
     *
     * @return array{0: list<array<string,mixed>>, 1: array<string,float|int>}
     */
    private function bridgeLoanSchedule(float $principal, array $cbeRates, array $marginArr, int $disbMonth, int $termMonths, int $totalMonths, Carbon $startDate): array
    {
        $disbDate = $startDate->copy()->addMonths($disbMonth)->startOfMonth();
        $rows = [[
            'row_type' => 'disbursement', 'period' => 0, 'date' => $disbDate->format('Y-m-d'), 'days' => 0,
            'opening_balance' => 0.0, 'interest' => 0.0, 'installment' => 0.0, 'principal' => 0.0,
            'closing_balance' => round($principal, 2), 'is_adjusted' => false,
        ]];
        $totalInterest = 0.0;
        for ($lifeIdx = 0; $lifeIdx < $termMonths; $lifeIdx++) {
            $studyMonth = $disbMonth + $lifeIdx;
            if ($studyMonth >= $totalMonths) {
                break;
            }
            $month = $startDate->copy()->addMonths($studyMonth);
            $rate = ($cbeRates[$studyMonth] ?? 0.22) + (float) ($marginArr[$studyMonth] ?? 2) / 100;
            $interest = round($principal * $rate * $month->daysInMonth / 360, 2);
            $totalInterest += $interest;
            $rows[] = [
                'row_type' => 'payment', 'period' => $lifeIdx + 1, 'date' => $month->copy()->endOfMonth()->format('Y-m-d'),
                'days' => $month->daysInMonth, 'opening_balance' => round($principal, 2), 'interest' => $interest,
                'installment' => $interest, 'principal' => 0.0, 'closing_balance' => round($principal, 2), 'is_adjusted' => false,
            ];
        }
        $collectionMonth = $disbMonth + $termMonths;
        if ($collectionMonth < $totalMonths) {
            $month = $startDate->copy()->addMonths($collectionMonth);
            $rows[] = [
                'row_type' => 'payment', 'period' => $termMonths + 1, 'date' => $month->copy()->endOfMonth()->format('Y-m-d'),
                'days' => 0, 'opening_balance' => round($principal, 2), 'interest' => 0.0,
                'installment' => round($principal, 2), 'principal' => round($principal, 2), 'closing_balance' => 0.0, 'is_adjusted' => false,
            ];
        }
        $summary = [
            'original_principal' => round($principal, 2),
            'total_interest' => round($totalInterest, 2),
            'total_principal_paid' => round(array_sum(array_column($rows, 'principal')), 2),
            'total_installments' => round(array_sum(array_column($rows, 'installment')), 2),
            'periods' => count($rows),
        ];

        return [$rows, $summary];
    }

    /**
     * Whether a row's debt share is drawn on the ODA facility rather than lent by a bank bridge loan. The page sends
     * 'oda' for its "ODA Facility" option; 'overdraft' is the name the table was created with ('bridge' | 'overdraft').
     */
    private static function isOdaFunded(string $fundingMode): bool
    {
        return in_array($fundingMode, ['oda', 'overdraft'], true);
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