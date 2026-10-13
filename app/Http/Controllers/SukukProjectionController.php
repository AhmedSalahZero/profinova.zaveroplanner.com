<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use App\Services\StudySectionStatus;
use Carbon\Carbon;

class SukukProjectionController extends Controller
{
    // ══════════════════════════════════════════════════════════════════════════
    //  SHARED — resolve company + study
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

    // ══════════════════════════════════════════════════════════════════════════
    //  INDEX  — render Sukuk projection page (both tabs)
    // ══════════════════════════════════════════════════════════════════════════
    public function index($companyId, $studyId)
    {
        [$company, $study] = $this->resolveStudy($companyId, $studyId);

        $totalMonths = (int)($study->duration_years ?? 1) * 12;
        $ga = json_decode($study->assumptions ?? '{}', true) ?? [];

        // ── GA rates (flat keys, not nested) ───────────────────────────────
        $cbeCorridor          = $ga['cbe_corridor']          ?? array_fill(0, $totalMonths, 22);
        $cbeChanges           = $ga['cbe_changes']           ?? array_fill(0, $totalMonths, 0);
        $gaMarginSukuk        = $ga['margin_sukuk']          ?? array_fill(0, $totalMonths, 2);
        $gaMarginSukukIssuance= $ga['margin_sukuk_issuance'] ?? array_fill(0, $totalMonths, 2);

        // ── Purchase tab: saved rows ───────────────────────────────────────
        $savedRows = DB::table('sukuk_projection_rows')
            ->where('study_id', $studyId)
            ->orderBy('row_order')
            ->get()
            ->map(fn($r) => [
                'id'                     => $r->id,
                'issuer_name'            => $r->issuer_name,
                'sukuk_structure'        => $r->sukuk_structure,
                'distribution_rate'      => (float)$r->distribution_rate,
                'tenor_months'           => (int)$r->tenor_months,
                'distribution_frequency' => $r->distribution_frequency,
                'purchase_price_pct'     => (float)$r->purchase_price_pct,
                'issuer_rating'          => $r->issuer_rating,
                'currency'               => $r->currency,
                'monthly_amounts'        => json_decode($r->monthly_amounts    ?? '[]', true),
                'ecl_rate_monthly'       => json_decode($r->ecl_rate_monthly   ?? '[]', true),
                'custody_fee_monthly'    => json_decode($r->custody_fee_monthly ?? '[]', true),
                'funding_equity_pct'     => json_decode($r->funding_equity_pct ?? '[]', true),
                'funding_bank_pct'       => json_decode($r->funding_bank_pct   ?? '[]', true),
                'funding_oda_pct'        => json_decode($r->funding_oda_pct    ?? '[]', true),
                'funding_bank_rate'      => json_decode($r->funding_bank_rate  ?? '[]', true),
                'funding_oda_rate'       => json_decode($r->funding_oda_rate   ?? '[]', true),
            ])->toArray();

        // ── Purchase tab: saved results ────────────────────────────────────
        $savedResults = DB::table('sukuk_projection_results')
            ->where('study_id', $studyId)
            ->orderBy('month')
            ->get()
            ->map(fn($r) => [
                'month'                  => $r->month,
                'new_investments'        => (float)$r->new_investments,
                'outstanding_portfolio'  => (float)$r->outstanding_portfolio,
                'distribution_income'    => (float)$r->distribution_income,
                'accrued_distribution'   => (float)$r->accrued_distribution,
                'cash_received'          => (float)$r->cash_received,
                'premium_amortisation'   => (float)$r->premium_amortisation,
                'ecl_provision'          => (float)$r->ecl_provision,
                'custody_fee_cost'       => (float)$r->custody_fee_cost,
                'bank_funding_cost'      => (float)$r->bank_funding_cost,
                'oda_funding_cost'       => (float)$r->oda_funding_cost,
                'net_investment_income'  => (float)$r->net_investment_income,
                'principal_matured'      => (float)$r->principal_matured,
                'active_tranches'        => (int)$r->active_tranches,
            ])->toArray();

        // ── Issuance tab: saved rows ───────────────────────────────────────
        $savedIssuanceRows = DB::table('sukuk_issuance_projection_rows')
            ->where('study_id', $studyId)
            ->orderBy('row_order')
            ->get()
            ->map(fn($r) => [
                'id'                     => $r->id,
                'tranche_name'           => $r->tranche_name,
                'sukuk_structure'        => $r->sukuk_structure,
                'rate_type'              => $r->rate_type,
                'distribution_rate'      => (float)$r->distribution_rate,
                'margin_over_cbe'        => (float)$r->margin_over_cbe,
                'repayment_type'         => $r->repayment_type,
                'tenor_months'           => (int)$r->tenor_months,
                'distribution_frequency' => $r->distribution_frequency,
                'issue_price_pct'        => (float)$r->issue_price_pct,
                'issuance_cost'          => (float)$r->issuance_cost,
                'investor_rating'        => $r->investor_rating,
                'currency'               => $r->currency,
                'funding_use'            => $r->funding_use,
                'monthly_amounts'        => json_decode($r->monthly_amounts ?? '[]', true),
            ])->toArray();

        // ── Issuance tab: saved results ────────────────────────────────────
        $savedIssuanceResults = DB::table('sukuk_issuance_projection_results')
            ->where('study_id', $studyId)
            ->orderBy('month')
            ->get()
            ->map(fn($r) => [
                'month'                  => $r->month,
                'new_issuances'          => (float)$r->new_issuances,
                'outstanding_liability'  => (float)$r->outstanding_liability,
                'accrued_distribution'   => (float)$r->accrued_distribution,
                'distribution_cost'      => (float)$r->distribution_cost,
                'prem_disc_amortisation' => (float)$r->prem_disc_amortisation,
                'issuance_cost_expense'  => (float)$r->issuance_cost_expense,
                'net_financing_cost'     => (float)$r->net_financing_cost,
                'proceeds_received'      => (float)$r->proceeds_received,
                'distribution_paid'      => (float)$r->distribution_paid,
                'principal_repaid'       => (float)$r->principal_repaid,
                'issuance_cost_cash'     => (float)$r->issuance_cost_cash,
                'active_tranches'        => (int)$r->active_tranches,
            ])->toArray();

        $sectionStatuses = StudySectionStatus::forStudy((int)$studyId);

        return Inertia::render('FinancialStudies/Sales/SukukProjection', [
            'company'               => ['id' => $company->id, 'name' => $company->name],
            'study'                 => [
                'id'               => $study->id,
                'name'             => $study->name,
                'study_start_date' => $study->study_start_date,
                'study_end_date'   => $study->study_end_date,
                'duration_years'   => (int)($study->duration_years ?? 1),
                'study_currency'   => $study->study_currency ?? 'EGP',
            ],
            'revenueStreams'         => json_decode($study->products ?? '[]', true) ?? [],
            'sectionStatuses'        => $sectionStatuses,

            // Purchase tab
            'savedRows'              => $savedRows,
            'savedResults'           => $savedResults,
            'gaMarginSukuk'          => array_values((array)$gaMarginSukuk),
            'cbeCorridor'            => array_values((array)$cbeCorridor),
            'cbeChanges'             => array_values((array)$cbeChanges),

            // Issuance tab
            'savedIssuanceRows'      => $savedIssuanceRows,
            'savedIssuanceResults'   => $savedIssuanceResults,
            'gaMarginSukukIssuance'  => array_values((array)$gaMarginSukukIssuance),
        ]);
    }

    // ══════════════════════════════════════════════════════════════════════════
    //  SAVE (Purchase)  — persist Sukuk purchase tranche rows
    // ══════════════════════════════════════════════════════════════════════════
    public function save(Request $request, $companyId, $studyId)
    {
        [$company, $study] = $this->resolveStudy($companyId, $studyId);
        $totalMonths = (int)($study->duration_years ?? 1) * 12;

        $rows = $request->input('rows', []);

        DB::table('sukuk_projection_rows')->where('study_id', $studyId)->delete();

        foreach ($rows as $order => $r) {
            $monthlyAmounts    = $this->padArray($r['monthly_amounts']    ?? [], $totalMonths, 0);
            $eclRateMonthly    = $this->padArray($r['ecl_rate_monthly']   ?? [], $totalMonths, 0.5);
            $custodyFeeMonthly = $this->padArray($r['custody_fee_monthly'] ?? [], $totalMonths, 0.1);
            $fundingEquityPct  = $this->padArray($r['funding_equity_pct'] ?? [], $totalMonths, 30);
            $fundingBankPct    = $this->padArray($r['funding_bank_pct']   ?? [], $totalMonths, 60);
            $fundingOdaPct     = $this->padArray($r['funding_oda_pct']    ?? [], $totalMonths, 10);
            $fundingBankRate   = $this->padArray($r['funding_bank_rate']  ?? [], $totalMonths, 18);
            $fundingOdaRate    = $this->padArray($r['funding_oda_rate']   ?? [], $totalMonths, 8);

            DB::table('sukuk_projection_rows')->insert([
                'study_id'               => $studyId,
                'row_order'              => $order,
                'issuer_name'            => $r['issuer_name']            ?? 'Unnamed Tranche',
                'sukuk_structure'        => $r['sukuk_structure']        ?? 'ijara',
                'distribution_rate'      => (float)($r['distribution_rate']  ?? 12),
                'tenor_months'           => (int)($r['tenor_months']         ?? 60),
                'distribution_frequency' => $r['distribution_frequency'] ?? 'semi_annual',
                'purchase_price_pct'     => (float)($r['purchase_price_pct'] ?? 100),
                'issuer_rating'          => $r['issuer_rating']          ?? 'sovereign',
                'currency'               => $r['currency']               ?? 'EGP',
                'monthly_amounts'        => json_encode(array_values($monthlyAmounts)),
                'ecl_rate_monthly'       => json_encode(array_values($eclRateMonthly)),
                'custody_fee_monthly'    => json_encode(array_values($custodyFeeMonthly)),
                'funding_equity_pct'     => json_encode(array_values($fundingEquityPct)),
                'funding_bank_pct'       => json_encode(array_values($fundingBankPct)),
                'funding_oda_pct'        => json_encode(array_values($fundingOdaPct)),
                'funding_bank_rate'      => json_encode(array_values($fundingBankRate)),
                'funding_oda_rate'       => json_encode(array_values($fundingOdaRate)),
                'is_calculated'          => false,
                'created_at'             => now(),
                'updated_at'             => now(),
            ]);
        }

        StudySectionStatus::markSaved((int)$studyId, 'sukuk');

        return back()->with('flash_success', 'Sukuk purchase rows saved successfully.');
    }

    // ══════════════════════════════════════════════════════════════════════════
    //  CALCULATE (Purchase)  — build monthly Sukuk revenue projection
    // ══════════════════════════════════════════════════════════════════════════
    public function calculate(Request $request, $companyId, $studyId)
    {
        [$company, $study] = $this->resolveStudy($companyId, $studyId);
        $totalMonths = (int)($study->duration_years ?? 1) * 12;
        $startDate   = Carbon::parse($study->study_start_date);

        $rows = DB::table('sukuk_projection_rows')
            ->where('study_id', $studyId)
            ->orderBy('row_order')
            ->get();

        if ($rows->isEmpty()) {
            return back()->withErrors(['calculate' => 'No Sukuk rows found. Please save rows first.']);
        }

        // ── Aggregate buckets ────────────────────────────────────────────────
        $agg = [];
        for ($m = 0; $m < $totalMonths; $m++) {
            $monthDate = $startDate->copy()->addMonths($m);
            $agg[$m] = [
                'date'                  => $monthDate->format('Y-m-01'),
                'new_investments'       => 0.0,
                'outstanding_portfolio' => 0.0,
                'distribution_income'   => 0.0,
                'accrued_distribution'  => 0.0,
                'cash_received'         => 0.0,
                'premium_amortisation'  => 0.0,
                'ecl_balance'           => 0.0,
                'bank_funding_cost'     => 0.0,
                'oda_funding_cost'      => 0.0,
                'custody_fee_cost'      => 0.0,
                'principal_matured'     => 0.0,
                'active_tranches'       => 0,
                'ecl_rate'              => 0.0,
                'custody_fee'           => 0.0,
                'bank_pct'              => 0.0,
                'bank_rate'             => 0.0,
                'oda_pct'               => 0.0,
                'oda_rate'              => 0.0,
            ];
        }

        $firstRow      = $rows->first();
        $eclRateArr    = json_decode($firstRow->ecl_rate_monthly    ?? '[]', true);
        $custodyFeeArr = json_decode($firstRow->custody_fee_monthly ?? '[]', true);
        $bankPctArr    = json_decode($firstRow->funding_bank_pct    ?? '[]', true);
        $bankRateArr   = json_decode($firstRow->funding_bank_rate   ?? '[]', true);
        $odaPctArr     = json_decode($firstRow->funding_oda_pct     ?? '[]', true);
        $odaRateArr    = json_decode($firstRow->funding_oda_rate    ?? '[]', true);

        for ($m = 0; $m < $totalMonths; $m++) {
            $agg[$m]['ecl_rate']    = (float)($eclRateArr[$m]    ?? 0.5) / 100;
            $agg[$m]['custody_fee'] = (float)($custodyFeeArr[$m] ?? 0.1) / 100;
            $agg[$m]['bank_pct']    = (float)($bankPctArr[$m]    ?? 60)  / 100;
            $agg[$m]['bank_rate']   = (float)($bankRateArr[$m]   ?? 18)  / 100;
            $agg[$m]['oda_pct']     = (float)($odaPctArr[$m]     ?? 10)  / 100;
            $agg[$m]['oda_rate']    = (float)($odaRateArr[$m]    ?? 8)   / 100;
        }

        foreach ($rows as $row) {
            $monthlyAmounts   = json_decode($row->monthly_amounts ?? '[]', true);
            $distributionRate = (float)$row->distribution_rate / 100;
            $tenorMonths      = (int)$row->tenor_months;
            $purchasePricePct = (float)$row->purchase_price_pct / 100;
            $distFreq         = $row->distribution_frequency;

            $freqMap = [
                'monthly'     => 1,
                'quarterly'   => 3,
                'semi_annual' => 6,
                'annual'      => 12,
                'at_maturity' => $tenorMonths,
            ];
            $freqMonths = $freqMap[$distFreq] ?? 6;

            for ($purchaseMonth = 0; $purchaseMonth < $totalMonths; $purchaseMonth++) {
                $faceValue = (float)($monthlyAmounts[$purchaseMonth] ?? 0);
                if ($faceValue <= 0) continue;

                $costBasis        = $faceValue * $purchasePricePct;
                $premDiscPerMonth = ($costBasis - $faceValue) / max($tenorMonths, 1);

                $agg[$purchaseMonth]['new_investments'] += $faceValue;

                $monthsSinceLastPayment = 0;
                $accruedBalance         = 0.0;

                for ($lifeMonth = 0; $lifeMonth < $tenorMonths; $lifeMonth++) {
                    $studyMonth = $purchaseMonth + $lifeMonth;
                    if ($studyMonth >= $totalMonths) break;

                    $monthDate   = $startDate->copy()->addMonths($studyMonth);
                    $daysInMonth = $monthDate->daysInMonth;

                    $agg[$studyMonth]['outstanding_portfolio'] += $faceValue;
                    $agg[$studyMonth]['active_tranches']++;

                    $monthlyIncome = $faceValue * $distributionRate * $daysInMonth / 360;
                    $agg[$studyMonth]['distribution_income']  += $monthlyIncome;
                    $agg[$studyMonth]['premium_amortisation'] += $premDiscPerMonth;

                    $monthsSinceLastPayment++;
                    $isPaymentMonth = ($monthsSinceLastPayment >= $freqMonths)
                                   || ($lifeMonth === $tenorMonths - 1);

                    if ($isPaymentMonth) {
                        $cashThisCycle = $accruedBalance + $monthlyIncome;
                        $agg[$studyMonth]['cash_received']        += $cashThisCycle;
                        $agg[$studyMonth]['accrued_distribution']  -= $accruedBalance;
                        $accruedBalance                            = 0.0;
                        $monthsSinceLastPayment                    = 0;
                    } else {
                        $accruedBalance                           += $monthlyIncome;
                        $agg[$studyMonth]['accrued_distribution'] += $monthlyIncome;
                    }

                    if ($lifeMonth === $tenorMonths - 1) {
                        $agg[$studyMonth]['principal_matured'] += $faceValue;
                    }
                }
            }
        }

        // ── Second pass: ECL + funding costs ────────────────────────────────
        $prevEclBalance = 0.0;
        for ($m = 0; $m < $totalMonths; $m++) {
            $outstanding = $agg[$m]['outstanding_portfolio'];

            $eclBalance               = $outstanding * $agg[$m]['ecl_rate'];
            $agg[$m]['ecl_provision'] = round($eclBalance - $prevEclBalance, 2);
            $prevEclBalance           = $eclBalance;

            $agg[$m]['bank_funding_cost']     = round($outstanding * $agg[$m]['bank_pct'] * $agg[$m]['bank_rate'] / 12, 2);
            $agg[$m]['oda_funding_cost']       = round($outstanding * $agg[$m]['oda_pct']  * $agg[$m]['oda_rate']  / 12, 2);
            $agg[$m]['custody_fee_cost']       = round($outstanding * $agg[$m]['custody_fee'] / 12, 2);

            $agg[$m]['net_investment_income']  = round(
                $agg[$m]['distribution_income']
                + $agg[$m]['premium_amortisation']
                - $agg[$m]['ecl_provision']
                - $agg[$m]['custody_fee_cost']
                - $agg[$m]['bank_funding_cost']
                - $agg[$m]['oda_funding_cost'],
                2
            );
        }

        // ── Persist ──────────────────────────────────────────────────────────
        DB::table('sukuk_projection_results')->where('study_id', $studyId)->delete();

        foreach ($agg as $bucket) {
            DB::table('sukuk_projection_results')->insert([
                'study_id'               => $studyId,
                'month'                  => $bucket['date'],
                'new_investments'        => round($bucket['new_investments'],       2),
                'outstanding_portfolio'  => round($bucket['outstanding_portfolio'], 2),
                'distribution_income'    => round($bucket['distribution_income'],   2),
                'accrued_distribution'   => round($bucket['accrued_distribution'],  2),
                'cash_received'          => round($bucket['cash_received'],         2),
                'premium_amortisation'   => round($bucket['premium_amortisation'],  2),
                'ecl_provision'          => round($bucket['ecl_provision'],         2),
                'custody_fee_cost'       => round($bucket['custody_fee_cost'],      2),
                'bank_funding_cost'      => round($bucket['bank_funding_cost'],     2),
                'oda_funding_cost'       => round($bucket['oda_funding_cost'],      2),
                'net_investment_income'  => round($bucket['net_investment_income'], 2),
                'principal_matured'      => round($bucket['principal_matured'],     2),
                'active_tranches'        => $bucket['active_tranches'],
                'created_at'             => now(),
                'updated_at'             => now(),
            ]);
        }

        DB::table('sukuk_projection_rows')
            ->where('study_id', $studyId)
            ->update(['is_calculated' => true, 'updated_at' => now()]);

        StudySectionStatus::markCalculated((int)$studyId, 'sukuk');

        return back()->with('flash_success', 'Sukuk purchase projection calculated successfully.');
    }

    // ══════════════════════════════════════════════════════════════════════════
    //  SAVE ISSUANCE  — persist issued Sukuk tranche rows
    // ══════════════════════════════════════════════════════════════════════════
    public function saveIssuance(Request $request, $companyId, $studyId)
    {
        [$company, $study] = $this->resolveStudy($companyId, $studyId);
        $totalMonths = (int)($study->duration_years ?? 1) * 12;

        $rows = $request->input('rows', []);

        DB::table('sukuk_issuance_projection_rows')->where('study_id', $studyId)->delete();

        foreach ($rows as $order => $r) {
            $monthlyAmounts = $this->padArray($r['monthly_amounts'] ?? [], $totalMonths, 0);

            DB::table('sukuk_issuance_projection_rows')->insert([
                'study_id'               => $studyId,
                'row_order'              => $order,
                'tranche_name'           => $r['tranche_name']           ?? 'Unnamed Tranche',
                'sukuk_structure'        => $r['sukuk_structure']        ?? 'ijara',
                'rate_type'              => $r['rate_type']              ?? 'fixed',
                'distribution_rate'      => (float)($r['distribution_rate']  ?? 12),
                'margin_over_cbe'        => (float)($r['margin_over_cbe']    ?? 2),
                'repayment_type'         => $r['repayment_type']         ?? 'bullet',
                'tenor_months'           => (int)($r['tenor_months']         ?? 60),
                'distribution_frequency' => $r['distribution_frequency'] ?? 'semi_annual',
                'issue_price_pct'        => (float)($r['issue_price_pct']    ?? 100),
                'issuance_cost'          => (float)($r['issuance_cost']      ?? 0),
                'investor_rating'        => $r['investor_rating']        ?? 'investment_grade',
                'currency'               => $r['currency']               ?? 'EGP',
                'funding_use'            => $r['funding_use']            ?? 'lending_portfolio',
                'monthly_amounts'        => json_encode(array_values($monthlyAmounts)),
                'is_calculated'          => false,
                'created_at'             => now(),
                'updated_at'             => now(),
            ]);
        }

        StudySectionStatus::markSaved((int)$studyId, 'sukuk_issuance');

        return back()->with('flash_success', 'Sukuk issuance rows saved successfully.');
    }

    // ══════════════════════════════════════════════════════════════════════════
    //  CALCULATE ISSUANCE
    //
    //  Model:
    //  - Each tranche has monthly_amounts[] = face value issued that month
    //  - Distribution cost accrues: face × rate × days / 360
    //    Fixed rate: uses distribution_rate directly
    //    Variable rate: CBE corridor[month] + margin_over_cbe (% pa, annualised)
    //  - Bullet: full face value outstanding until maturity → principal repaid at end
    //  - Amortising: equal principal slices per distribution period → outstanding reduces
    //  - Accrual: between payment dates, cost is accrued (B/S liability). Cash out on payment date.
    //  - Premium / discount: (face_value - issue_proceeds) / tenor_months per month (straight-line)
    //    Issue at discount (issue_price_pct < 100): positive additional cost
    //    Issue at premium (issue_price_pct > 100): negative adjustment (reduces cost)
    //  - Issuance cost: full amount expensed in the month of issuance (month where face_value > 0)
    //  - CF: proceeds in month of issuance; distribution paid on payment months; principal repaid at maturity
    // ══════════════════════════════════════════════════════════════════════════
    public function calculateIssuance(Request $request, $companyId, $studyId)
    {
        [$company, $study] = $this->resolveStudy($companyId, $studyId);
        $totalMonths = (int)($study->duration_years ?? 1) * 12;
        $startDate   = Carbon::parse($study->study_start_date);

        // Load CBE rates from GA for variable-rate tranches
        $ga          = json_decode($study->assumptions ?? '{}', true) ?? [];
        $cbeCorridor = (array)($ga['cbe_corridor'] ?? array_fill(0, $totalMonths, 22));
        $cbeChanges  = (array)($ga['cbe_changes']  ?? array_fill(0, $totalMonths, 0));

        $rows = DB::table('sukuk_issuance_projection_rows')
            ->where('study_id', $studyId)
            ->orderBy('row_order')
            ->get();

        if ($rows->isEmpty()) {
            return back()->withErrors(['calculate' => 'No Sukuk issuance rows found. Please save rows first.']);
        }

        // ── Initialise aggregate buckets ─────────────────────────────────────
        $agg = [];
        for ($m = 0; $m < $totalMonths; $m++) {
            $monthDate = $startDate->copy()->addMonths($m);
            $agg[$m] = [
                'date'                   => $monthDate->format('Y-m-01'),
                'new_issuances'          => 0.0,
                'outstanding_liability'  => 0.0,
                'accrued_distribution'   => 0.0, // running B/S liability stock
                'distribution_cost'      => 0.0, // P&L cost (accrual-based, every month)
                'prem_disc_amortisation' => 0.0, // P&L adjustment (straight-line)
                'issuance_cost_expense'  => 0.0, // P&L one-time cost
                'proceeds_received'      => 0.0, // CF inflow
                'distribution_paid'      => 0.0, // CF outflow (on payment months)
                'principal_repaid'       => 0.0, // CF outflow (at maturity / amortisation)
                'issuance_cost_cash'     => 0.0, // CF outflow (same month as issuance)
                'active_tranches'        => 0,
            ];
        }

        // ── Process each issued tranche ──────────────────────────────────────
        foreach ($rows as $row) {
            $monthlyAmounts   = json_decode($row->monthly_amounts ?? '[]', true);
            $rateType         = $row->rate_type;          // fixed | variable
            $fixedRate        = (float)$row->distribution_rate / 100;   // annual, only used if fixed
            $marginOverCbe    = (float)$row->margin_over_cbe / 100;      // annual, only used if variable
            $repaymentType    = $row->repayment_type;     // bullet | amortising
            $tenorMonths      = (int)$row->tenor_months;
            $distFreq         = $row->distribution_frequency;
            $issuanceCost     = (float)$row->issuance_cost;
            $issuePricePct    = (float)$row->issue_price_pct / 100; // e.g. 0.98 for 98%

            $freqMap = [
                'monthly'     => 1,
                'quarterly'   => 3,
                'semi_annual' => 6,
                'annual'      => 12,
                'at_maturity' => $tenorMonths,
            ];
            $freqMonths = $freqMap[$distFreq] ?? 6;

            // ── Compute principal schedule for amortising ──────────────────
            // Amortising: equal principal slice paid on each distribution payment date
            $periodsCount    = (int)ceil($tenorMonths / $freqMonths);
            $principalSlice  = $repaymentType === 'amortising'
                ? 1.0 / max($periodsCount, 1)  // as fraction of face value
                : 0.0;                           // bullet — no principal until maturity

            // ── For each issuance event (month where face value > 0) ────────
            for ($issuanceMonth = 0; $issuanceMonth < $totalMonths; $issuanceMonth++) {
                $faceValue = (float)($monthlyAmounts[$issuanceMonth] ?? 0);
                if ($faceValue <= 0) continue;

                // Issue proceeds = face × issue price
                $issueProceeds = $faceValue * $issuePricePct;

                // Premium/discount per month: positive = discount (extra cost), negative = premium (cost reduction)
                // discount: issue_price < 100  → issueProceeds < faceValue → (face - proceeds) > 0 → cost
                // premium:  issue_price > 100  → issueProceeds > faceValue → (face - proceeds) < 0 → saving
                $premDiscPerMonth = ($faceValue - $issueProceeds) / max($tenorMonths, 1);

                // Record proceeds inflow and costs in issuance month
                $agg[$issuanceMonth]['new_issuances']      += $faceValue;
                $agg[$issuanceMonth]['proceeds_received']  += $issueProceeds;
                $agg[$issuanceMonth]['issuance_cost_expense'] += $issuanceCost;
                $agg[$issuanceMonth]['issuance_cost_cash']    += $issuanceCost;

                // ── Run this tranche life month by month ──────────────────
                $monthsSinceLastPayment  = 0;
                $accruedCostBalance      = 0.0;  // running accrued distribution liability (stock)
                $remainingOutstanding    = $faceValue; // for amortising, reduces over time
                $periodPaymentCount      = 0;    // how many payment events have occurred

                for ($lifeMonth = 0; $lifeMonth < $tenorMonths; $lifeMonth++) {
                    $studyMonth = $issuanceMonth + $lifeMonth;
                    if ($studyMonth >= $totalMonths) break;

                    $monthDate   = $startDate->copy()->addMonths($studyMonth);
                    $daysInMonth = $monthDate->daysInMonth;

                    // ── Effective distribution rate this month ──────────────
                    if ($rateType === 'variable') {
                        $netCbe   = ((float)($cbeCorridor[$studyMonth] ?? 22))
                                  + ((float)($cbeChanges[$studyMonth]  ?? 0));
                        $annualRate = ($netCbe / 100) + $marginOverCbe;
                    } else {
                        $annualRate = $fixedRate;
                    }

                    // ── Monthly distribution cost ───────────────────────────
                    $monthlyDistCost = $remainingOutstanding * $annualRate * $daysInMonth / 360;
                    $agg[$studyMonth]['distribution_cost'] += $monthlyDistCost;

                    // ── Premium / discount amortisation ─────────────────────
                    $agg[$studyMonth]['prem_disc_amortisation'] += $premDiscPerMonth;

                    // ── Accrual logic ───────────────────────────────────────
                    $monthsSinceLastPayment++;
                    $isLastMonth    = ($lifeMonth === $tenorMonths - 1);
                    $isPaymentMonth = ($monthsSinceLastPayment >= $freqMonths) || $isLastMonth;

                    if ($isPaymentMonth) {
                        // Cash paid out = accrued balance + this month's cost
                        $cashPaid = $accruedCostBalance + $monthlyDistCost;
                        $agg[$studyMonth]['distribution_paid'] += $cashPaid;

                        // Accrued liability fully settled on payment month → stock resets to 0
                        $accruedCostBalance     = 0.0;
                        $monthsSinceLastPayment = 0;
                        $periodPaymentCount++;

                        // ── Principal repayment ───────────────────────────
                        if ($repaymentType === 'amortising') {
                            $principalPayment = $faceValue * $principalSlice;
                            // Clamp so we don't overpay due to rounding
                            $principalPayment = min($principalPayment, $remainingOutstanding);
                            $agg[$studyMonth]['principal_repaid'] += $principalPayment;
                            $remainingOutstanding                 -= $principalPayment;
                        } elseif ($isLastMonth) {
                            // Bullet: repay full face at maturity
                            $agg[$studyMonth]['principal_repaid'] += $remainingOutstanding;
                            $remainingOutstanding                  = 0.0;
                        }
                    } else {
                        // Accumulate accrued distribution liability stock
                        $accruedCostBalance += $monthlyDistCost;
                    }

                    // ── Outstanding liability (after principal reduction) ────
                    // Must come AFTER principal repayment so the maturity month
                    // records 0 outstanding (cash out and liability gone same month).
                    $agg[$studyMonth]['outstanding_liability'] += $remainingOutstanding;
                    $agg[$studyMonth]['active_tranches']++;

                    // ── B/S accrued distribution — stored as running stock ───
                    // The aggregator reads this with a direct assignment (=), not +=,
                    // so we must write the cumulative stock value here, not a delta.
                    // Payment month: stock = 0 (reset above). Accrual month: stock grows.
                    $agg[$studyMonth]['accrued_distribution'] += $accruedCostBalance;

                } // end life-month loop
            } // end issuance-month loop
        } // end rows loop

        // ── Compute net_financing_cost per month ─────────────────────────────
        for ($m = 0; $m < $totalMonths; $m++) {
            $agg[$m]['net_financing_cost'] = round(
                $agg[$m]['distribution_cost']
                + $agg[$m]['prem_disc_amortisation']
                + $agg[$m]['issuance_cost_expense'],
                2
            );
        }

        // ── Persist results ───────────────────────────────────────────────────
        DB::table('sukuk_issuance_projection_results')->where('study_id', $studyId)->delete();

        foreach ($agg as $bucket) {
            DB::table('sukuk_issuance_projection_results')->insert([
                'study_id'               => $studyId,
                'month'                  => $bucket['date'],
                'new_issuances'          => round($bucket['new_issuances'],          2),
                'outstanding_liability'  => round($bucket['outstanding_liability'],  2),
                'accrued_distribution'   => round($bucket['accrued_distribution'],   2),
                'distribution_cost'      => round($bucket['distribution_cost'],      2),
                'prem_disc_amortisation' => round($bucket['prem_disc_amortisation'], 2),
                'issuance_cost_expense'  => round($bucket['issuance_cost_expense'],  2),
                'net_financing_cost'     => round($bucket['net_financing_cost'],     2),
                'proceeds_received'      => round($bucket['proceeds_received'],      2),
                'distribution_paid'      => round($bucket['distribution_paid'],      2),
                'principal_repaid'       => round($bucket['principal_repaid'],       2),
                'issuance_cost_cash'     => round($bucket['issuance_cost_cash'],     2),
                'active_tranches'        => $bucket['active_tranches'],
                'created_at'             => now(),
                'updated_at'             => now(),
            ]);
        }

        DB::table('sukuk_issuance_projection_rows')
            ->where('study_id', $studyId)
            ->update(['is_calculated' => true, 'updated_at' => now()]);

        StudySectionStatus::markCalculated((int)$studyId, 'sukuk_issuance');

        return back()->with('flash_success', 'Sukuk issuance projection calculated successfully.');
    }

    // ══════════════════════════════════════════════════════════════════════════
    //  ISSUANCE SCHEDULE REPORT  — tranche-level cash flow report (JSON)
    // ══════════════════════════════════════════════════════════════════════════
    public function issuanceReport(Request $request, $companyId, $studyId)
    {
        [$company, $study] = $this->resolveStudy($companyId, $studyId);
        $totalMonths = (int)($study->duration_years ?? 1) * 12;
        $startDate   = Carbon::parse($study->study_start_date);

        $ga          = json_decode($study->assumptions ?? '{}', true) ?? [];
        $cbeCorridor = (array)($ga['cbe_corridor'] ?? array_fill(0, $totalMonths, 22));
        $cbeChanges  = (array)($ga['cbe_changes']  ?? array_fill(0, $totalMonths, 0));

        $trancheId = (int)$request->query('tranche_id', 0);

        $query = DB::table('sukuk_issuance_projection_rows')
            ->where('study_id', $studyId)
            ->orderBy('row_order');

        if ($trancheId > 0) {
            $query->where('id', $trancheId);
        }

        $rows = $query->get();

        if ($rows->isEmpty()) {
            return response()->json(['rows' => [], 'tranches' => []]);
        }

        // Build schedule rows for each tranche
        $schedule     = [];
        $tranchesList = [];

        foreach ($rows as $row) {
            $tranchesList[] = [
                'id'   => $row->id,
                'name' => $row->tranche_name,
            ];

            $monthlyAmounts = json_decode($row->monthly_amounts ?? '[]', true);
            $rateType       = $row->rate_type;
            $fixedRate      = (float)$row->distribution_rate / 100;
            $marginOverCbe  = (float)$row->margin_over_cbe / 100;
            $repaymentType  = $row->repayment_type;
            $tenorMonths    = (int)$row->tenor_months;
            $distFreq       = $row->distribution_frequency;
            $issuePricePct  = (float)$row->issue_price_pct / 100;
            $issuanceCost   = (float)$row->issuance_cost;

            $freqMap = [
                'monthly'     => 1,
                'quarterly'   => 3,
                'semi_annual' => 6,
                'annual'      => 12,
                'at_maturity' => $tenorMonths,
            ];
            $freqMonths    = $freqMap[$distFreq] ?? 6;
            $periodsCount  = (int)ceil($tenorMonths / $freqMonths);
            $principalSlice = $repaymentType === 'amortising'
                ? 1.0 / max($periodsCount, 1) : 0.0;

            for ($issuanceMonth = 0; $issuanceMonth < $totalMonths; $issuanceMonth++) {
                $faceValue = (float)($monthlyAmounts[$issuanceMonth] ?? 0);
                if ($faceValue <= 0) continue;

                $issueProceeds   = $faceValue * $issuePricePct;
                $premDiscPerMonth = ($faceValue - $issueProceeds) / max($tenorMonths, 1);

                // Issuance row
                $issuanceDate = $startDate->copy()->addMonths($issuanceMonth)->format('Y-m-01');
                $schedule[] = [
                    'tranche_id'         => $row->id,
                    'tranche_name'       => $row->tranche_name,
                    'date'               => $issuanceDate,
                    'row_type'           => 'issuance',
                    'opening_balance'    => 0,
                    'proceeds'           => round($issueProceeds, 2),
                    'distribution_cost'  => 0,
                    'principal_repaid'   => 0,
                    'issuance_cost'      => round($issuanceCost, 2),
                    'prem_disc_amort'    => 0,
                    'closing_balance'    => round($faceValue, 2),
                ];

                $remainingOutstanding   = $faceValue;
                $monthsSinceLastPayment = 0;
                $accruedCostBalance     = 0.0;

                for ($lifeMonth = 0; $lifeMonth < $tenorMonths; $lifeMonth++) {
                    $studyMonth = $issuanceMonth + $lifeMonth;
                    if ($studyMonth >= $totalMonths) break;

                    $monthDate   = $startDate->copy()->addMonths($studyMonth);
                    $daysInMonth = $monthDate->daysInMonth;

                    if ($rateType === 'variable') {
                        $netCbe     = ((float)($cbeCorridor[$studyMonth] ?? 22))
                                    + ((float)($cbeChanges[$studyMonth]  ?? 0));
                        $annualRate = ($netCbe / 100) + $marginOverCbe;
                    } else {
                        $annualRate = $fixedRate;
                    }

                    $monthlyDistCost = $remainingOutstanding * $annualRate * $daysInMonth / 360;
                    $monthsSinceLastPayment++;
                    $isLastMonth    = ($lifeMonth === $tenorMonths - 1);
                    $isPaymentMonth = ($monthsSinceLastPayment >= $freqMonths) || $isLastMonth;

                    $principalPayment = 0.0;
                    $cashPaid         = 0.0;

                    if ($isPaymentMonth) {
                        $cashPaid = $accruedCostBalance + $monthlyDistCost;

                        if ($repaymentType === 'amortising') {
                            $principalPayment    = min($faceValue * $principalSlice, $remainingOutstanding);
                            $remainingOutstanding -= $principalPayment;
                        } elseif ($isLastMonth) {
                            $principalPayment    = $remainingOutstanding;
                            $remainingOutstanding = 0.0;
                        }

                        $accruedCostBalance     = 0.0;
                        $monthsSinceLastPayment = 0;

                        $schedule[] = [
                            'tranche_id'        => $row->id,
                            'tranche_name'      => $row->tranche_name,
                            'date'              => $monthDate->format('Y-m-01'),
                            'row_type'          => $isLastMonth ? 'maturity' : 'payment',
                            'opening_balance'   => round($remainingOutstanding + $principalPayment, 2),
                            'proceeds'          => 0,
                            'distribution_cost' => round($cashPaid, 2),
                            'principal_repaid'  => round($principalPayment, 2),
                            'issuance_cost'     => 0,
                            'prem_disc_amort'   => round($premDiscPerMonth, 2),
                            'closing_balance'   => round($remainingOutstanding, 2),
                        ];
                    } else {
                        $accruedCostBalance += $monthlyDistCost;

                        $schedule[] = [
                            'tranche_id'        => $row->id,
                            'tranche_name'      => $row->tranche_name,
                            'date'              => $monthDate->format('Y-m-01'),
                            'row_type'          => 'accrual',
                            'opening_balance'   => round($remainingOutstanding, 2),
                            'proceeds'          => 0,
                            'distribution_cost' => round($monthlyDistCost, 2),
                            'principal_repaid'  => 0,
                            'issuance_cost'     => 0,
                            'prem_disc_amort'   => round($premDiscPerMonth, 2),
                            'closing_balance'   => round($remainingOutstanding, 2),
                        ];
                    }
                }
            }
        }

        return response()->json([
            'tranches' => $tranchesList,
            'rows'     => $schedule,
        ]);
    }

    // ══════════════════════════════════════════════════════════════════════════
    //  ISSUANCE SCHEDULE EXPORT  — download as XLSX
    // ══════════════════════════════════════════════════════════════════════════
    public function issuanceExport(Request $request, $companyId, $studyId)
    {
        // Reuse the report logic, then pipe through Excel
        $response = $this->issuanceReport($request, $companyId, $studyId);
        $data     = json_decode($response->getContent(), true);

        $rows = $data['rows'] ?? [];

        $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
        $sheet       = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Issuance Schedule');

        // Headers
        $headers = ['Tranche', 'Date', 'Type', 'Opening Balance', 'Proceeds Received',
                    'Distribution Cost', 'Principal Repaid', 'Issuance Cost', 'Prem/Disc Amort', 'Closing Balance'];
        foreach ($headers as $col => $header) {
            $sheet->setCellValueByColumnAndRow($col + 1, 1, $header);
        }

        $rowNum = 2;
        foreach ($rows as $row) {
            $sheet->setCellValueByColumnAndRow(1, $rowNum, $row['tranche_name']);
            $sheet->setCellValueByColumnAndRow(2, $rowNum, $row['date']);
            $sheet->setCellValueByColumnAndRow(3, $rowNum, $row['row_type']);
            $sheet->setCellValueByColumnAndRow(4, $rowNum, $row['opening_balance']);
            $sheet->setCellValueByColumnAndRow(5, $rowNum, $row['proceeds']);
            $sheet->setCellValueByColumnAndRow(6, $rowNum, $row['distribution_cost']);
            $sheet->setCellValueByColumnAndRow(7, $rowNum, $row['principal_repaid']);
            $sheet->setCellValueByColumnAndRow(8, $rowNum, $row['issuance_cost']);
            $sheet->setCellValueByColumnAndRow(9, $rowNum, $row['prem_disc_amort']);
            $sheet->setCellValueByColumnAndRow(10, $rowNum, $row['closing_balance']);
            $rowNum++;
        }

        $writer   = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);
        $filename = 'sukuk_issuance_schedule_' . $studyId . '.xlsx';
        $tempPath = storage_path('app/temp/' . $filename);

        if (!file_exists(dirname($tempPath))) {
            mkdir(dirname($tempPath), 0755, true);
        }

        $writer->save($tempPath);

        return response()->download($tempPath, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend(true);
    }

    // ══════════════════════════════════════════════════════════════════════════
    //  HELPER — pad / trim array to exact length
    // ══════════════════════════════════════════════════════════════════════════
    private function padArray(array $arr, int $length, $default): array
    {
        $arr = array_slice($arr, 0, $length);
        while (count($arr) < $length) {
            $arr[] = $default;
        }
        return $arr;
    }
}