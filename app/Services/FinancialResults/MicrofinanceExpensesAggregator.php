<?php

namespace App\Services\FinancialResults;

use Illuminate\Support\Facades\DB;

/**
 * MicrofinanceExpensesAggregator
 *
 * Reads microfinance_branch_expense_results (written by MicrofinanceProjectionController::calculate())
 * and injects per-item P&L, CF, and BS keys into the monthly array — exactly like ExpensesAggregator
 * does for study-level expenses.
 *
 * Returns an array of expense-line metadata that gets merged into $expenseLines so that
 * FinancialResults.vue renders each MF branch expense as its own named row in both the
 * Income Statement and Cash Flow — with no changes needed in the Vue.
 *
 * Usage:
 *   $mfExpenseLines = (new MicrofinanceExpensesAggregator())->apply($m, $studyId, $studyMonths);
 */
class MicrofinanceExpensesAggregator
{
    public function apply(
        array &$m,
        int   $studyId,
        array $studyMonths
    ): array {
        $totalMonths  = count($studyMonths);
        $expenseLines = [];

        // ── Load all rows for this study ──────────────────────────────────────
        $rows = DB::table('microfinance_branch_expense_results')
            ->where('study_id', $studyId)
            ->orderBy('expense_key')
            ->orderBy('month_index')
            ->get();

        if ($rows->isEmpty()) {
            return [];
        }

        // ── Group by expense_key ──────────────────────────────────────────────
        $byKey = [];
        foreach ($rows as $row) {
            $byKey[$row->expense_key][] = $row;
        }

        // ── Per-key running BS balance (to detect if BS keys are needed) ─────
        $bsDeltaRunning = [];  // [expKey => running_balance]

        foreach ($byKey as $expKey => $keyRows) {
            // Derive display label from first row
            $label = $keyRows[0]->label ?? $expKey;

            // P&L key  → "expense_N" pattern replaced by "mf_expense_X"
            // CF key   → "cf_expense_N" replaced by "cf_mf_expense_X"
            // BS keys  → "bs_exp_debtor_N" / "bs_exp_creditor_N" replaced similarly
            $cfKey      = 'cf_' . $expKey;                    // e.g. cf_mf_expense_0
            $bsDebKey   = 'bs_deb_' . $expKey;               // e.g. bs_deb_mf_expense_0
            $bsCredKey  = 'bs_cred_' . $expKey;              // e.g. bs_cred_mf_expense_0

            $hasBalance = false;
            $runningBs  = 0.0;

            // ── Inject into monthly array ─────────────────────────────────────
            foreach ($keyRows as $row) {
                $idx = (int)($row->month_index ?? 0);
                $ym  = $studyMonths[$idx] ?? null;
                if (!$ym || !isset($m[$ym])) continue;

                $pl      = (float)($row->pl_amount       ?? 0);
                $cf      = (float)($row->cf_amount       ?? 0);
                $bsDeb   = (float)($row->bs_debtor_delta  ?? 0);
                $bsCred  = (float)($row->bs_creditor_delta ?? 0);

                // P&L — accumulates into total_expenses (same as ExpensesAggregator)
                if ($pl != 0) {
                    $m[$ym][$expKey]          = ($m[$ym][$expKey]          ?? 0) + $pl;
                    $m[$ym]['total_expenses'] = ($m[$ym]['total_expenses']  ?? 0) + $pl;
                }

                // CF — stored positive here; CashFlowBuilder negates via $totalExpCF loop
                // We store it under $cfKey so CashFlowBuilder's expenseLines loop picks it up.
                if ($cf != 0) {
                    $m[$ym][$cfKey] = ($m[$ym][$cfKey] ?? 0) + $cf;
                }

                // BS deltas — accumulate running balance to build month-end BS positions
                $runningBs += $bsDeb + $bsCred;  // debtor positive, creditor negative
                if (abs($runningBs) > 0.001) $hasBalance = true;

                if ($bsDeb != 0) {
                    $m[$ym]['bs_other_debtors']   = ($m[$ym]['bs_other_debtors']   ?? 0) + $bsDeb;
                    $m[$ym][$bsDebKey]             = ($m[$ym][$bsDebKey]            ?? 0) + $bsDeb;
                }
                if ($bsCred != 0) {
                    // Creditor delta: negative = liability created, positive = settled
                    // Other Creditors on BS is stored as a positive (absolute) liability
                    $m[$ym]['bs_other_creditors']  = ($m[$ym]['bs_other_creditors'] ?? 0) + abs($bsCred);
                    $m[$ym][$bsCredKey]             = ($m[$ym][$bsCredKey]          ?? 0) + $bsCred;
                }
            }

            // ── Register metadata for Vue expenseLines ────────────────────────
            $expenseLines[] = [
                'key'        => $expKey,
                'cf_key'     => $cfKey,
                'bs_deb_key' => $hasBalance ? $bsDebKey  : null,
                'bs_cred_key'=> $hasBalance ? $bsCredKey : null,
                'label'      => $label,
                'tab_type'   => 'fixed_recurring',
                'preset'     => 'cash',  // informational only — policy already applied
            ];
        }

        return $expenseLines;
    }
}