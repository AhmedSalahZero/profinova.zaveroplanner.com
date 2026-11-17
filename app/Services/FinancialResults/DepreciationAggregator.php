<?php

namespace App\Services\FinancialResults;

use App\Support\OperationStart;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * DepreciationAggregator
 *
 * Applies depreciation (and FA cash-flow items) from three sources:
 *   1. Opening Balance existing FA  (monthly_dep_amount, remaining_dep_months)
 *   2. New FA from fixed_assets_data JSON  (general tab)
 *   3. Per-employee FA from per_employee_assets_data JSON (one unit per new hire)
 *   (2 and 3 add Vero's replacement cost every replacement interval)
 *
 * Usage:
 *   (new DepreciationAggregator())->apply($m, $study, $studyMonths);
 */
class DepreciationAggregator
{
    // ─────────────────────────────────────────────────────────────────────
    //  Entry point — mutates $m in place
    // ─────────────────────────────────────────────────────────────────────
    public function apply(array &$m, object $study, array $studyMonths): void
    {
        $this->applyOpeningBalanceFA($m, $study, $studyMonths);
        $this->applyNewFA($m, $study, $studyMonths);
        $this->applyPerEmployeeFA($m, $study, $studyMonths);
        $this->applyNewBranchFA($m, $study, $studyMonths);
    }

    // ─────────────────────────────────────────────────────────────────────
    //  Source 1 — Opening Balance FA
    // ─────────────────────────────────────────────────────────────────────
    private function applyOpeningBalanceFA(array &$m, object $study, array $studyMonths): void
    {
        $ob = DB::table('study_opening_balances')
            ->where('financial_study_id', $study->id)
            ->first();

        if (!$ob) return;

        $fixedAssets = $this->decodeJson($ob->fixed_assets, []);

        foreach ($fixedAssets as $fa) {
            $monthlyDep   = (float) ($fa['monthly_dep']           ?? 0);
            $remainingMos = (int)   ($fa['dep_months_remaining']  ?? 0);
            if ($monthlyDep <= 0 || $remainingMos <= 0) continue;

            for ($i = 0; $i < $remainingMos && $i < count($studyMonths); $i++) {
                $ym = $studyMonths[$i] ?? null;
                if ($ym && isset($m[$ym])) {
                    $m[$ym]['dep_existing_fa']   += $monthlyDep;
                    $m[$ym]['total_depreciation'] += $monthlyDep;
                    $m[$ym]['accum_depreciation'] += $monthlyDep;
                }
            }
        }
    }

    // ─────────────────────────────────────────────────────────────────────
    //  Source 2 — New FA from fixed_assets_data JSON
    // ─────────────────────────────────────────────────────────────────────
    private function applyNewFA(array &$m, object $study, array $studyMonths): void
    {
        $fixedAssetsData = $this->decodeJson($study->fixed_assets_data, []);

        foreach ($fixedAssetsData as $fa) {
            $cost          = (float) ($fa['total'] ?? $fa['cost'] ?? $fa['total_cost'] ?? 0);
            $usefulLifeYrs = (int)   ($fa['depreciation_duration'] ?? $fa['useful_life_months'] ?? $fa['useful_life'] ?? 0);
            $usefulLifeMos = $usefulLifeYrs * 12; // stored as years
            $startYm       = $fa['start_date'] ?? $fa['start_month'] ?? $fa['purchase_month'] ?? ($studyMonths[0] ?? '');

            if ($cost <= 0 || $usefulLifeMos <= 0) continue;

            $equityPct   = (float) ($fa['equity_pct']   ?? 100) / 100;
            $debtPct     = (float) ($fa['debt_pct']      ?? 0)  / 100;
            $interestPct = (float) ($fa['interest_pct']  ?? 0);
            $tenorMonths = (int)   ($fa['tenor_months']  ?? 0);
            $graceMos    = (int)   ($fa['grace_months']  ?? 0);
            $debtAmount  = $cost * $debtPct;

            // ── Depreciation ──────────────────────────────────────────
            $monthlyDep = $cost / $usefulLifeMos;
            // Bought at the end of the month (the system's convention): depreciation starts the month after
            // the purchase, the same as Vero. 1,200,000 over 5 years bought in March → 20,000 a month from April.
            // An asset bought before the operation starts depreciates from the operation start (phase 6, as Vero).
            $depStart   = Carbon::parse($startYm . '-01')->startOfMonth()->addMonthNoOverflow();
            $purchaseIdx = array_search($startYm, $studyMonths, true);
            $operationStartIdx = OperationStart::monthIndex($study, $studyMonths);
            if ($purchaseIdx !== false && $purchaseIdx < $operationStartIdx) {
                $depStart = Carbon::parse($studyMonths[$operationStartIdx] . '-01')->startOfMonth();
            }

            foreach ($studyMonths as $ym) {
                $ymDate            = Carbon::parse($ym . '-01')->startOfMonth();
                if ($ymDate < $depStart) continue;
                $monthsDepreciated = $depStart->diffInMonths($ymDate) + 1;
                if ($monthsDepreciated > $usefulLifeMos) continue;
                $m[$ym]['dep_new_fa']         += $monthlyDep;
                $m[$ym]['total_depreciation'] += $monthlyDep;
            }

            // Gross FA in acquisition month
            if (isset($m[$startYm])) {
                $m[$startYm]['new_fa_additions'] += $cost;
            }

            // ── Replacement cost (Vero's rule, phase 6): every interval from the purchase, or from the operation start ──
            if ($purchaseIdx !== false) {
                $this->applyReplacements($m, $studyMonths, max($purchaseIdx, $operationStartIdx), $cost, $usefulLifeMos, $fa);
            }

            // ── Payment schedule → supplier payable / CF ─────────────
            $paySchedule = $this->buildPaymentSchedule($cost, $fa, $studyMonths);
            foreach ($paySchedule as $pmYm => $pmAmt) {
                if (!isset($m[$pmYm])) continue;
                // the asset is paid from the company's cash (the bank share comes in as cf_fa_loan_drawdown);
                // it is no longer booked as new shareholder capital (fix A)
                $m[$pmYm]['cf_fa_supplier_payment'] += $pmAmt;
            }

            // ── Debt schedule → FA bank loan balance + interest ───────
            if ($debtAmount > 0 && $tenorMonths > 0) {
                if (isset($m[$startYm])) {
                    $m[$startYm]['cf_fa_loan_drawdown'] += $debtAmount;
                }

                $startIdx     = array_search($startYm, $studyMonths);
                if ($startIdx === false) $startIdx = 0;
                $repayStartYm = $studyMonths[min($startIdx + $graceMos, count($studyMonths) - 1)] ?? $startYm;

                $debtSched = $this->buildDebtSchedule($debtAmount, $interestPct, $tenorMonths, $repayStartYm, $studyMonths);

                foreach ($debtSched as $dYm => $dRow) {
                    if (!isset($m[$dYm])) continue;
                    $m[$dYm]['cf_fa_loan_repayment']      += $dRow['principal'];
                    $m[$dYm]['cf_fa_loan_interest']       += $dRow['interest'];
                    $m[$dYm]['fa_loan_interest_expense']   = ($m[$dYm]['fa_loan_interest_expense'] ?? 0) + $dRow['interest'];
                }
            }
        }
    }

    // ─────────────────────────────────────────────────────────────────────
    //  Source 3 — Per-employee FA
    // ─────────────────────────────────────────────────────────────────────
    private function applyPerEmployeeFA(array &$m, object $study, array $studyMonths): void
    {
        $perEmpData = $this->decodeJson($study->per_employee_assets_data, []);
        if (empty($perEmpData)) return;

        // Phase 6 (Vero's rule): one unit for every new hire of the departments / titles the asset applies to (none
        // selected = all), bought in the month of the hire, as the page says. It used to book a single unit at the
        // study start, whatever the manpower plan. 3 hires in January and 4 in March at 40,000 → 120,000 in January
        // and 160,000 in March, each depreciated from the month after.
        $totalMonths = count($studyMonths);
        $operationStartIdx = OperationStart::monthIndex($study, $studyMonths);
        $headcount   = ManpowerHeadcount::forStudy($study->id, $totalMonths, $operationStartIdx);
        $ga          = $this->decodeJson($study->general_assumptions ?? null, []);
        $newCompany  = (bool) ($ga['new_company'] ?? true);

        foreach ($perEmpData as $fa) {
            // FixedAssetsPerEmployee.vue saves: unit_amount, unit_amount_increase_pct, depreciation_duration (years),
            // applied_departments, applied_titles, replacement_cost_pct, replacement_interval
            $unit          = (float) ($fa['unit_amount'] ?? $fa['cost_per_employee'] ?? 0);
            $usefulLifeMos = (int) ($fa['depreciation_duration'] ?? $fa['useful_life'] ?? 0) * 12;
            if ($unit <= 0 || $usefulLifeMos <= 0) continue;

            // the unit cost rises by its yearly % every 12 months from the study start (as Vero)
            $increase = (float) ($fa['unit_amount_increase_pct'] ?? 0) / 100;
            $hires    = $headcount->hires($totalMonths, $newCompany, $fa['applied_departments'] ?? [], $fa['applied_titles'] ?? []);

            foreach ($hires as $idx => $count) {
                if ($count <= 0) continue;
                $ym   = $studyMonths[$idx];
                $cost = $count * $unit * (1 + $increase) ** intdiv($idx, 12);

                // paid in cash in the month of the hire (the page has no debt or instalment option) from the
                // company's cash (fix A: no automatic capital); CashFlowBuilder negates it into cf_capex
                $m[$ym]['new_fa_additions']       += $cost;
                $m[$ym]['cf_fa_supplier_payment'] += $cost;
                // bought before the operation starts → depreciated from the operation start (as Vero)
                $depFrom = $idx < $operationStartIdx ? $operationStartIdx : $idx + 1;
                $this->depreciateFrom($m, $studyMonths, $depFrom, $cost / $usefulLifeMos, $usefulLifeMos);
                $this->applyReplacements($m, $studyMonths, max($idx, $operationStartIdx), $cost, $usefulLifeMos, $fa);
            }
        }
    }

    /**
     * Vero's replacement cost (phase 6): every interval after the purchase, the replacement % of the asset's gross
     * cost so far (its cost and the replacements before) is spent again — paid in cash that month, added to the
     * assets and depreciated over the asset's useful life from the month after. FinVero stored the two fields and
     * never used them.
     * Example: 2,000,000 bought in January 2026, 1 % every year → 20,000 in January 2027, 20,200 in January 2028.
     */
    private function applyReplacements(array &$m, array $studyMonths, int $purchaseIdx, float $cost, int $usefulLifeMos, array $fa): void
    {
        $ratePct        = (float) ($fa['replacement_cost_pct'] ?? 0);
        $intervalMonths = (int) ($fa['replacement_interval'] ?? 0) * 12;   // '5y' → 60
        if ($ratePct <= 0 || $intervalMonths <= 0) return;

        $gross = $cost;
        for ($idx = $purchaseIdx + $intervalMonths; $idx < count($studyMonths); $idx += $intervalMonths) {
            $replacement = $gross * $ratePct / 100;
            $gross      += $replacement;
            $ym          = $studyMonths[$idx];
            $m[$ym]['fa_replacement_cost']     = ($m[$ym]['fa_replacement_cost'] ?? 0) + $replacement;
            $m[$ym]['new_fa_additions']       += $replacement;
            $m[$ym]['cf_fa_supplier_payment'] += $replacement;
            $this->depreciateFrom($m, $studyMonths, $idx + 1, $replacement / $usefulLifeMos, $usefulLifeMos);
        }
    }

    /** Monthly depreciation of an addition: $months months from the month index $fromIdx (inside the study). */
    private function depreciateFrom(array &$m, array $studyMonths, int $fromIdx, float $monthly, int $months): void
    {
        for ($idx = $fromIdx; $idx < $fromIdx + $months && $idx < count($studyMonths); $idx++) {
            $ym = $studyMonths[$idx];
            $m[$ym]['dep_new_fa']         += $monthly;
            $m[$ym]['total_depreciation'] += $monthly;
        }
    }

    // ─────────────────────────────────────────────────────────────────────
    //  Source 4 — New Branch FA from new_branch_assets_data JSON
    //
    //  Logic: each asset is purchased once per branch batch on batch.start_date.
    //  Total cost per batch = asset.total × batch.count
    //  Depreciation starts the month after the batch start_date (bought at the end of the month).
    //  All assets are cash purchases (no debt option on that page).
    // ─────────────────────────────────────────────────────────────────────
    private function applyNewBranchFA(array &$m, object $study, array $studyMonths): void
    {
        $branchAssets = $this->decodeJson($study->new_branch_assets_data, []);
        if (empty($branchAssets)) return;

        // Read branch batches from microfinance_new_branch_configs
        $newBranchConfig = DB::table('microfinance_new_branch_configs')
            ->where('study_id', $study->id)
            ->where('scope_type', 'all_branches')
            ->first();

        if (!$newBranchConfig) return;

        $rawOpenings = $this->decodeJson($newBranchConfig->branch_openings, []);
        if (empty($rawOpenings)) return;

        // Build normalised batch list: [ ['start_date' => 'YYYY-MM', 'count' => N], ... ]
        $batches = [];
        foreach ($rawOpenings as $item) {
            if (is_array($item)) {
                $mo = $item['start_date'] ?? $item['opening_month'] ?? $item['month'] ?? null;
                if (!$mo) continue;
                $ym = substr($mo, 0, 7); // normalise to YYYY-MM
                if (!preg_match('/^\d{4}-\d{2}$/', $ym)) continue;
                $batches[] = [
                    'start_date' => $ym,
                    'count'      => max(1, (int) ($item['count'] ?? 1)),
                ];
            }
        }

        if (empty($batches)) return;

        // For each asset × each batch: apply cost, depreciation, and CF
        foreach ($branchAssets as $fa) {
            $unitTotal     = (float) ($fa['total'] ?? 0);
            if ($unitTotal <= 0) {
                $unitTotal = (float) ($fa['unit_amount'] ?? 0) * max(1, (int) ($fa['count'] ?? 1));
            }
            $depYears      = (int) ($fa['depreciation_duration'] ?? 0);
            $usefulLifeMos = $depYears * 12;

            if ($unitTotal <= 0 || $usefulLifeMos <= 0) continue;

            foreach ($batches as $batch) {
                $startYm    = $batch['start_date'];
                $branchCount = $batch['count'];
                $batchCost  = $unitTotal * $branchCount;

                $monthlyDep = $batchCost / $usefulLifeMos;
                $depStart   = Carbon::parse($startYm . '-01')->startOfMonth()->addMonthNoOverflow();   // the month after the purchase

                // ── Depreciation ─────────────────────────────────────────
                foreach ($studyMonths as $ym) {
                    $ymDate            = Carbon::parse($ym . '-01')->startOfMonth();
                    if ($ymDate < $depStart) continue;
                    $monthsDepreciated = $depStart->diffInMonths($ymDate) + 1;
                    if ($monthsDepreciated > $usefulLifeMos) continue;
                    $m[$ym]['dep_new_fa']         += $monthlyDep;
                    $m[$ym]['total_depreciation'] += $monthlyDep;
                }

                // ── BS gross addition + CF supplier payment via payment schedule ─────
                // Build an asset entry with start_date = batch start_date and the
                // batch_cost as the total, so buildPaymentSchedule handles cash /
                // installment / customize correctly — same as applyNewFA.
                $faEntry = array_merge($fa, [
                    'start_date' => $startYm,
                    'total'      => $batchCost,
                ]);
                $paySchedule = $this->buildPaymentSchedule($batchCost, $faEntry, $studyMonths);
                foreach ($paySchedule as $pmYm => $pmAmt) {
                    if (!isset($m[$pmYm])) continue;
                    $m[$pmYm]['cf_fa_supplier_payment'] += $pmAmt;   // paid from the company's cash (fix A: no automatic capital)
                }

                // Gross FA addition always in the acquisition month
                if (isset($m[$startYm])) {
                    $m[$startYm]['new_fa_additions'] += $batchCost;
                }
            }
        }
    }


    private function buildPaymentSchedule(float $cost, array $fa, array $studyMonths): array
    {
        $startYm     = $fa['start_date'] ?? $fa['start_month'] ?? $fa['purchase_month'] ?? ($studyMonths[0] ?? '');
        $paymentTerm = $fa['payment_term'] ?? 'cash';
        $schedule    = [];

        if ($paymentTerm === 'cash') {
            if ($startYm !== '') {
                $schedule[$startYm] = ($schedule[$startYm] ?? 0) + $cost;
            }
            return $schedule;
        }

        if ($paymentTerm === 'installment') {
            $cfg         = $fa['installment_config'] ?? [];
            $resvPct     = (float) ($cfg['reservation_pct'] ?? 0) / 100;
            $contrPct    = (float) ($cfg['contractual_pct'] ?? 0) / 100;
            $afterMonths = (int)   ($cfg['after_months']    ?? 0);
            $gracePeriod = (int)   ($cfg['grace_period']    ?? 0);
            $count       = max(1,  (int) ($cfg['count']     ?? 1));
            $interval    = $cfg['interval'] ?? 'monthly';
            $remainPct   = max(0.0, 1.0 - $resvPct - $contrPct);

            $intervalMonths = match($interval) {
                'quarterly'   => 3,
                'semi-annual' => 6,
                'annual'      => 12,
                default       => 1,
            };

            $startIdx = array_search($startYm, $studyMonths);
            if ($startIdx === false) $startIdx = 0;

            if ($resvPct > 0) {
                $ym = $studyMonths[$startIdx] ?? null;
                if ($ym) $schedule[$ym] = ($schedule[$ym] ?? 0) + $cost * $resvPct;
            }

            if ($contrPct > 0) {
                $idx = min($startIdx + $afterMonths, count($studyMonths) - 1);
                $ym  = $studyMonths[$idx] ?? null;
                if ($ym) $schedule[$ym] = ($schedule[$ym] ?? 0) + $cost * $contrPct;
            }

            if ($remainPct > 0 && $count > 0) {
                $instalment   = ($cost * $remainPct) / $count;
                $firstInstIdx = $startIdx + $afterMonths + $gracePeriod + $intervalMonths;
                for ($i = 0; $i < $count; $i++) {
                    $idx = min($firstInstIdx + $i * $intervalMonths, count($studyMonths) - 1);
                    $ym  = $studyMonths[$idx] ?? null;
                    if ($ym) $schedule[$ym] = ($schedule[$ym] ?? 0) + $instalment;
                }
            }
            return $schedule;
        }

        if ($paymentTerm === 'customize') {
            $tranches = $fa['custom_payment']['tranches'] ?? [];
            $startIdx = array_search($startYm, $studyMonths);
            if ($startIdx === false) $startIdx = 0;

            foreach ($tranches as $t) {
                $pct  = (float) ($t['rate'] ?? 0) / 100;
                $days = (int)   ($t['days'] ?? 0);
                if ($pct <= 0) continue;
                $offsetMonths = (int) floor($days / 30);
                $idx = min($startIdx + $offsetMonths, count($studyMonths) - 1);
                $ym  = $studyMonths[$idx] ?? null;
                if ($ym) $schedule[$ym] = ($schedule[$ym] ?? 0) + $cost * $pct;
            }
            return $schedule;
        }

        return $schedule;
    }

    // ─────────────────────────────────────────────────────────────────────
    //  Build simple equal-principal debt schedule for FA bank loan
    // ─────────────────────────────────────────────────────────────────────
    private function buildDebtSchedule(
        float  $debtAmount,
        float  $annualRatePct,
        int    $tenorMonths,
        string $startYm,
        array  $studyMonths
    ): array {
        if ($debtAmount <= 0 || $tenorMonths <= 0) return [];

        $monthlyRate    = $annualRatePct / 100 / 12;
        $principalSlice = $debtAmount / $tenorMonths;
        $startIdx       = array_search($startYm, $studyMonths);
        if ($startIdx === false) $startIdx = 0;

        $schedule = [];
        $balance  = $debtAmount;

        for ($i = 0; $i < $tenorMonths; $i++) {
            $idx = $startIdx + $i;
            if ($idx >= count($studyMonths)) break;
            $ym       = $studyMonths[$idx];
            $interest = $balance * $monthlyRate;
            $schedule[$ym] = [
                'principal' => $principalSlice,
                'interest'  => $interest,
            ];
            $balance -= $principalSlice;
        }

        return $schedule;
    }

    // ─────────────────────────────────────────────────────────────────────
    //  Helper
    // ─────────────────────────────────────────────────────────────────────
    private function decodeJson($value, $default = [])
    {
        if (is_array($value)) return $value;
        if (is_string($value) && $value !== '') {
            $decoded = json_decode($value, true);
            return is_array($decoded) ? $decoded : $default;
        }
        return $default;
    }
}