<?php

namespace App\Services\FinancialResults;

use Illuminate\Support\Facades\DB;

/**
 * ExpensesAggregator
 *
 * Applies the expenses_data JSON onto the monthly array ($m).
 * Returns the expense-line metadata array consumed by Vue.
 *
 * Usage:
 *   $expenseLines = (new ExpensesAggregator())->apply($m, $expensesData, $studyMonths, $study);
 *
 * Fixed:
 *   1. Percentage tab now respects pct_basis (pct_revenue / pct_portfolio /
 *      pct_collection / pct_disbursement / cost_per_contract).
 *   2. Quarterly / Semi-Annual / Annual payment policy = ADVANCE payment at
 *      the start of each cycle (cash leads P&L). The difference sits in
 *      bs_other_debtors (prepaid expense asset) and unwinds as P&L is charged.
 *   3. Cash payment policy — Monthly = same-month (cash = P&L, no BS delta).
 *      Custom tranches with days < 0 = advance → bs_other_debtors.
 *      Custom tranches with days > 0 = arrears → bs_other_creditors.
 *   4. bs_other_debtors / bs_other_creditors accumulated correctly as running
 *      month-end balances across all expenses.
 */
class ExpensesAggregator
{
    // ─────────────────────────────────────────────────────────────────────
    //  Entry point — mutates $m in place, returns line metadata
    // ─────────────────────────────────────────────────────────────────────
    public function apply(
        array  &$m,
        array  $expensesData,
        array  $studyMonths,
        object $study
    ): array {
        $studyStartYear   = (int) substr($studyMonths[0] ?? '2026-01', 0, 4);
        $totalStudyMonths = count($studyMonths);
        $expenseLines     = [];

        // Headcount map for per_employee tab
        $headcountMap = $this->buildHeadcountMap($study->id, $totalStudyMonths);

        // Contract count map for cost_per_contract basis:
        // [ym => [stream_key => count_of_rows_disbursed_that_month]]
        $contractCountMap = $this->buildContractCountMap($study->id, $studyMonths);

        // We track the running BS delta per expense line across months.
        // IMPORTANT: debtors and creditors are tracked SEPARATELY so arrears
        // expenses never reduce the Other Debtors balance and prepaid expenses
        // never reduce the Other Creditors balance.
        // Structure (debtor combined):   [ym => positive_delta_total]
        // Structure (creditor combined): [ym => negative_delta_total]
        // Structure (per-expense):       [idx][ym => delta] (signed: + = debtor, - = creditor)
        $bsDebtorDeltaByMonth   = array_fill_keys($studyMonths, 0.0);  // only positive deltas
        $bsCreditorDeltaByMonth = array_fill_keys($studyMonths, 0.0);  // only negative deltas (stored as negative)
        $bsDeltaPerExpense      = [];  // [idx => [ym => delta]] signed

        foreach ($expensesData as $idx => $exp) {
            $tabType    = $exp['tab_type']           ?? 'fixed_recurring';
            $frequency  = $exp['frequency']          ?? 'monthly';
            $startYm    = substr($exp['start_date'] ?? ($studyMonths[0] ?? ''), 0, 7);
            $endYm      = substr($exp['end_date']   ?? ($studyMonths[$totalStudyMonths - 1] ?? ''), 0, 7);
            $annualIncr = (float) ($exp['annual_increase_pct'] ?? 0) / 100;
            $expKey     = "expense_{$idx}";
            $cfKey      = "cf_expense_{$idx}";

            $policy   = $exp['payment_policy'] ?? ['preset' => 'cash'];
            $preset   = $policy['preset']       ?? 'cash';
            $tranches = $policy['tranches']     ?? [['pct' => 100, 'days' => 0]];

            $label = $exp['_label'] ?? $exp['expense_item_name'] ?? "Expense #" . ($idx + 1);

            // For percentage / cost_per_contract: which streams & products apply
            $appliedStreams   = $exp['applied_streams']   ?? [];
            $appliedProducts  = $exp['applied_products']  ?? [];
            $pctBasis         = $exp['pct_basis']         ?? 'pct_revenue';

            $expenseLines[] = [
                'key'          => $expKey,
                'cf_key'       => $cfKey,
                'bs_deb_key'   => "bs_exp_debtor_{$idx}",
                'bs_cred_key'  => "bs_exp_creditor_{$idx}",
                'label'        => $label,
                'tab_type'     => $tabType,
                'preset'       => $preset,
            ];

            // Per-expense BS delta tracking (initialise for this expense)
            $bsDeltaPerExpense[$idx] = array_fill_keys($studyMonths, 0.0);

            // ── P&L: compute monthly charge ───────────────────────────────
            foreach ($studyMonths as $miIdx => $ym) {
                if ($ym < $startYm) continue;

                $ymYear     = (int) substr($ym, 0, 4);
                $yearOffset = $ymYear - $studyStartYear;
                $incrFactor = pow(1 + $annualIncr, $yearOffset);
                $monthNum   = (int) substr($ym, 5, 2);

                $monthlyCharge = 0;

                if ($tabType === 'fixed_recurring') {
                    if ($ym > $endYm) continue;
                    $base = (float) ($exp['amount'] ?? 0) * $incrFactor;
                    if ($frequency === 'monthly') {
                        $monthlyCharge = $base;
                    } elseif ($frequency === 'quarterly') {
                        if ($monthNum % 3 === 0) $monthlyCharge = $base * 3;
                    } elseif ($frequency === 'semi_annual') {
                        if ($monthNum % 6 === 0) $monthlyCharge = $base * 6;
                    } elseif ($frequency === 'annual') {
                        if ($monthNum === 12) $monthlyCharge = $base * 12;
                    }

                } elseif ($tabType === 'one_time') {
                    $amortMonths = max(1, (int) ($exp['amortization_months'] ?? 1));
                    $startIdx    = array_search($startYm, $studyMonths);
                    if ($startIdx === false) $startIdx = 0;
                    if ($miIdx < $startIdx || $miIdx >= $startIdx + $amortMonths) continue;
                    $monthlyCharge = (float) ($exp['amount'] ?? 0) / $amortMonths;

                } elseif ($tabType === 'percentage') {
                    if ($ym > $endYm) continue;
                    $rate = (float) ($exp['rate'] ?? 0) / 100;

                    if ($pctBasis === 'cost_per_contract') {
                        // Flat amount per new contract disbursed this month
                        $contractCount = $this->resolveContractCount(
                            $contractCountMap,
                            $ym,
                            $appliedStreams,
                            $appliedProducts
                        );
                        $monthlyCharge = (float) ($exp['rate'] ?? 0) * $contractCount * $incrFactor;
                    } else {
                        // Pick the correct base from $m
                        $base = $this->resolvePctBase($m, $ym, $pctBasis, $appliedStreams);
                        $monthlyCharge = $base * $rate * $incrFactor;
                    }

                } elseif ($tabType === 'per_employee') {
                    if ($ym > $endYm) continue;
                    $amtPerEmp = (float) ($exp['amount'] ?? 0) * $incrFactor;
                    $headcount = $this->resolveHeadcount(
                        $headcountMap,
                        $miIdx,
                        $exp['applied_departments'] ?? [],
                        $exp['applied_titles']      ?? [],
                        $study->company_id
                    );
                    $base = $amtPerEmp * $headcount;
                    if ($frequency === 'monthly') {
                        $monthlyCharge = $base;
                    } elseif ($frequency === 'quarterly') {
                        if ($monthNum % 3 === 0) $monthlyCharge = $base * 3;
                    } elseif ($frequency === 'annual') {
                        if ($monthNum === 12) $monthlyCharge = $base * 12;
                    }
                }

                if ($monthlyCharge != 0) {
                    $m[$ym][$expKey]          = ($m[$ym][$expKey] ?? 0) + $monthlyCharge;
                    $m[$ym]['total_expenses'] += $monthlyCharge;
                }
            }

            // ── Cash Flow + BS delta: apply payment policy ────────────────
            // For one_time: cash = full amount in start month; P&L = amortised monthly.
            // For all others: cash follows payment policy applied against the P&L charge.
            //
            // BS delta logic:
            //   cash_out_month vs pl_charge_month:
            //   If cash fires BEFORE P&L  → creates Other Debtors (prepaid asset, positive delta on cash month)
            //                               then unwinds (negative delta) on each P&L charge month
            //   If cash fires AFTER  P&L  → creates Other Creditors (accrued payable, negative delta on P&L month)
            //                               then settles (positive delta) on cash month

            if ($preset === 'cash') {
                // For regular expenses: cash = P&L same month — no BS impact.
                // For one_time: cash fires as lump-sum in start month only, but
                // P&L is amortised over N months → Other Debtors (prepaid asset)
                // created for full amount in startYm, unwound monthly as P&L charges.

                // one_time BS: write full prepaid asset in startYm first
                if ($tabType === 'one_time') {
                    $fullAmount = (float) ($exp['amount'] ?? 0);
                    if ($fullAmount > 0 && isset($bsDebtorDeltaByMonth[$startYm])) {
                        $bsDebtorDeltaByMonth[$startYm]    += $fullAmount;
                        $bsDeltaPerExpense[$idx][$startYm] += $fullAmount;
                    }
                }

                foreach ($studyMonths as $miIdx => $ym) {
                    $plCharge = $m[$ym][$expKey] ?? 0;
                    if ($plCharge == 0) continue;
                    $cashAmount = $this->resolveCashAmount($tabType, $exp, $ym, $startYm, $plCharge);
                    if ($cashAmount > 0) {
                        $m[$ym][$cfKey] = ($m[$ym][$cfKey] ?? 0) + $cashAmount;
                    }
                    // one_time: unwind the prepaid asset by P&L charge every amortization month
                    if ($tabType === 'one_time') {
                        $bsDebtorDeltaByMonth[$ym]    -= $plCharge;
                        $bsDeltaPerExpense[$idx][$ym] -= $plCharge;
                    }
                    // fixed_recurring / percentage / per_employee with cash: no BS delta
                }

            } elseif ($preset === 'quarterly' || $preset === 'semi_annual' || $preset === 'annual') {
                // ── ADVANCE payment at start of each cycle ────────────────
                // Cycle lengths:
                $cycleLen = match($preset) {
                    'quarterly'   => 3,
                    'semi_annual' => 6,
                    'annual'      => 12,
                };

                // Find the first cash payment month: the first study month >= startYm
                // that begins a cycle (relative to expense start month).
                $startIdx = array_search($startYm, $studyMonths);
                if ($startIdx === false) {
                    // startYm before study start — use month 0 as anchor
                    $startIdx = 0;
                }

                // Group P&L charges into cycles of $cycleLen months.
                // Cycle anchor = startIdx. Each cycle: months [anchor, anchor+1, ..., anchor+cycleLen-1]
                // Cash fires in the FIRST month of each cycle that has any P&L charge.

                $totalMonths = count($studyMonths);
                $cycleStart  = $startIdx;

                while ($cycleStart < $totalMonths) {
                    $cycleEnd = min($cycleStart + $cycleLen - 1, $totalMonths - 1);

                    // Sum P&L charges in this cycle
                    $cyclePL = 0.0;
                    for ($ci = $cycleStart; $ci <= $cycleEnd; $ci++) {
                        $cyclePL += ($m[$studyMonths[$ci]][$expKey] ?? 0);
                    }

                    if ($cyclePL > 0) {
                        // Determine cash amount: for one_time, full amount on start month cash
                        $cashYm     = $studyMonths[$cycleStart];
                        $cashAmount = ($tabType === 'one_time')
                            ? (float) ($exp['amount'] ?? 0)
                            : $cyclePL;

                        if ($cashAmount > 0) {
                            // Cash out in first month of cycle
                            $m[$cashYm][$cfKey] = ($m[$cashYm][$cfKey] ?? 0) + $cashAmount;

                            // BS: cash paid upfront → Other Debtors asset created in cash month
                            // Then unwound month by month as P&L is charged
                            $bsDebtorDeltaByMonth[$cashYm]    += $cashAmount;
                            $bsDeltaPerExpense[$idx][$cashYm] += $cashAmount;

                            // Delta in each P&L month within cycle = -plCharge (asset unwound)
                            for ($ci = $cycleStart; $ci <= $cycleEnd; $ci++) {
                                $plYm     = $studyMonths[$ci];
                                $plCharge = $m[$plYm][$expKey] ?? 0;
                                if ($plCharge != 0) {
                                    $bsDebtorDeltaByMonth[$plYm]    -= $plCharge;
                                    $bsDeltaPerExpense[$idx][$plYm] -= $plCharge;
                                }
                            }
                        }
                    }

                    $cycleStart += $cycleLen;
                }

            } else {
                // ── Custom tranches ───────────────────────────────────────
                // days > 0  = paid after P&L (arrears) → Other Creditors
                // days = 0  = same month as P&L → no BS impact
                // days < 0  = paid before P&L (advance) → Other Debtors
                // (Custom tranches currently use days >= 0 per the Vue,
                //  but we handle all cases for correctness.)

                foreach ($studyMonths as $miIdx => $ym) {
                    $plCharge = $m[$ym][$expKey] ?? 0;
                    if ($plCharge == 0) continue;

                    $cashAmount = $this->resolveCashAmount($tabType, $exp, $ym, $startYm, $plCharge);
                    if ($cashAmount == 0) continue;

                    foreach ($tranches as $t) {
                        $pct  = (float) ($t['pct']  ?? 0);
                        $days = (int)   ($t['days'] ?? 0);
                        if ($pct <= 0) continue;

                        $trancheAmount = $cashAmount * $pct / 100;
                        $offsetMonths  = (int) floor(abs($days) / 30);

                        if ($days === 0) {
                            // Same month — no BS impact
                            $payIdx = $miIdx;
                            $payYm  = $studyMonths[min($payIdx, count($studyMonths) - 1)];
                            $m[$payYm][$cfKey] = ($m[$payYm][$cfKey] ?? 0) + $trancheAmount;

                        } elseif ($days > 0) {
                            // Arrears: P&L first, cash later → Other Creditors (never touches Debtors)
                            $payIdx = min($miIdx + $offsetMonths, count($studyMonths) - 1);
                            $payYm  = $studyMonths[$payIdx];
                            $m[$payYm][$cfKey] = ($m[$payYm][$cfKey] ?? 0) + $trancheAmount;

                            // P&L month: creditor created (negative on creditor track)
                            $bsCreditorDeltaByMonth[$ym]      -= $trancheAmount;
                            $bsDeltaPerExpense[$idx][$ym]     -= $trancheAmount;
                            // Cash month: creditor settled (positive on creditor track)
                            $bsCreditorDeltaByMonth[$payYm]   += $trancheAmount;
                            $bsDeltaPerExpense[$idx][$payYm]  += $trancheAmount;

                        } else {
                            // Advance: cash before P&L → Other Debtors (never touches Creditors)
                            $payIdx = max($miIdx - $offsetMonths, 0);
                            $payYm  = $studyMonths[$payIdx];
                            $m[$payYm][$cfKey] = ($m[$payYm][$cfKey] ?? 0) + $trancheAmount;

                            // Cash month: debtor created (positive on debtor track)
                            $bsDebtorDeltaByMonth[$payYm]     += $trancheAmount;
                            $bsDeltaPerExpense[$idx][$payYm]  += $trancheAmount;
                            // P&L month: debtor unwound (negative on debtor track)
                            $bsDebtorDeltaByMonth[$ym]        -= $trancheAmount;
                            $bsDeltaPerExpense[$idx][$ym]     -= $trancheAmount;
                        }
                    }
                }
            }
        }

        // ── Convert combined BS deltas to running month-end balances ─────────
        // Debtors and Creditors are accumulated SEPARATELY so they never net.
        // runningDebtor  → Other Debtors  (asset,     always >= 0)
        // runningCreditor → Other Creditors (liability, stored positive, always >= 0)
        $runningDebtor   = 0.0;
        $runningCreditor = 0.0;
        foreach ($studyMonths as $ym) {
            $runningDebtor   += $bsDebtorDeltaByMonth[$ym];
            $runningCreditor += $bsCreditorDeltaByMonth[$ym];  // stays <= 0 internally

            if ($runningDebtor > 0) {
                $m[$ym]['bs_other_debtors']  = ($m[$ym]['bs_other_debtors']  ?? 0) + $runningDebtor;
            }
            if ($runningCreditor < 0) {
                $m[$ym]['bs_other_creditors'] = ($m[$ym]['bs_other_creditors'] ?? 0) + abs($runningCreditor);
            }
        }

        // ── Per-expense running balances → individual BS sub-keys ─────────────
        // Key pattern:
        //   bs_exp_debtor_{idx}   — prepaid balance (asset,     positive sign)
        //   bs_exp_creditor_{idx} — accrued payable (liability, stored positive)
        // Sign of bsDeltaPerExpense determines which bucket: positive = debtor, negative = creditor.
        foreach ($expensesData as $idx => $exp) {
            if (!isset($bsDeltaPerExpense[$idx])) continue;
            $runningExp = 0.0;
            foreach ($studyMonths as $ym) {
                $runningExp += ($bsDeltaPerExpense[$idx][$ym] ?? 0.0);
                if ($runningExp > 0) {
                    $m[$ym]["bs_exp_debtor_{$idx}"]  = $runningExp;
                    $m[$ym]["bs_exp_creditor_{$idx}"] = 0.0;
                } elseif ($runningExp < 0) {
                    $m[$ym]["bs_exp_debtor_{$idx}"]  = 0.0;
                    $m[$ym]["bs_exp_creditor_{$idx}"] = abs($runningExp);
                } else {
                    $m[$ym]["bs_exp_debtor_{$idx}"]  = 0.0;
                    $m[$ym]["bs_exp_creditor_{$idx}"] = 0.0;
                }
            }
        }

        // ── Merge duplicate-label expenses ───────────────────────────────────
        // When two expenses share the same label, sum their P&L, CF and BS values
        // into the first occurrence's keys, then keep only one expenseLines entry.
        // bsDeltaPerExpense must be merged BEFORE the zero-balance check below.
        $labelToFirstIdx = [];
        foreach ($expenseLines as $line) {
            $idx = (int) str_replace('expense_', '', $line['key']);
            $label = $line['label'];
            if (!isset($labelToFirstIdx[$label])) {
                $labelToFirstIdx[$label] = $idx;
            } else {
                $firstIdx  = $labelToFirstIdx[$label];
                $firstKey  = "expense_{$firstIdx}";
                $firstCf   = "cf_expense_{$firstIdx}";
                $firstDeb  = "bs_exp_debtor_{$firstIdx}";
                $firstCred = "bs_exp_creditor_{$firstIdx}";
                $dupKey    = "expense_{$idx}";
                $dupCf     = "cf_expense_{$idx}";
                $dupDeb    = "bs_exp_debtor_{$idx}";
                $dupCred   = "bs_exp_creditor_{$idx}";

                foreach ($studyMonths as $ym) {
                    // Merge P&L
                    $m[$ym][$firstKey] = ($m[$ym][$firstKey] ?? 0) + ($m[$ym][$dupKey] ?? 0);
                    unset($m[$ym][$dupKey]);
                    // Merge CF
                    $m[$ym][$firstCf] = ($m[$ym][$firstCf] ?? 0) + ($m[$ym][$dupCf] ?? 0);
                    unset($m[$ym][$dupCf]);
                    // Merge BS debtor
                    $m[$ym][$firstDeb] = ($m[$ym][$firstDeb] ?? 0) + ($m[$ym][$dupDeb] ?? 0);
                    unset($m[$ym][$dupDeb]);
                    // Merge BS creditor
                    $m[$ym][$firstCred] = ($m[$ym][$firstCred] ?? 0) + ($m[$ym][$dupCred] ?? 0);
                    unset($m[$ym][$dupCred]);
                }

                // Merge bsDeltaPerExpense so zero-balance check sees the full merged delta
                foreach ($studyMonths as $ym) {
                    $bsDeltaPerExpense[$firstIdx][$ym] = ($bsDeltaPerExpense[$firstIdx][$ym] ?? 0.0)
                                                       + ($bsDeltaPerExpense[$idx][$ym]      ?? 0.0);
                }
            }
        }

        // Keep only first expenseLines entry per label
        $seenLabels   = [];
        $expenseLines = array_values(array_filter(
            $expenseLines,
            function ($line) use (&$seenLabels) {
                if (isset($seenLabels[$line['label']])) return false;
                $seenLabels[$line['label']] = true;
                return true;
            }
        ));

        // ── Zero-balance BS sub-rows: set keys to null so Vue skips them ─────
        // Uses the merged bsDeltaPerExpense to correctly detect non-zero balances
        // even when the first occurrence was cash (zero) but the duplicate was advance.
        foreach ($expenseLines as &$line) {
            $idx        = (int) str_replace('expense_', '', $line['key']);
            $hasBalance = false;
            if (isset($bsDeltaPerExpense[$idx])) {
                $running = 0.0;
                foreach ($studyMonths as $ym) {
                    $running += ($bsDeltaPerExpense[$idx][$ym] ?? 0.0);
                    if (abs($running) > 0.001) { $hasBalance = true; break; }
                }
            }
            if (!$hasBalance) {
                $line['bs_deb_key']  = null;
                $line['bs_cred_key'] = null;
            }
        }
        unset($line);

        return $expenseLines;
    }

    // ─────────────────────────────────────────────────────────────────────
    //  Resolve the cash amount for CF purposes
    //  One-time: full amount in start month only (P&L is amortised but cash is lump-sum)
    //  All others: cash = P&L charge
    // ─────────────────────────────────────────────────────────────────────
    private function resolveCashAmount(
        string $tabType,
        array  $exp,
        string $ym,
        string $startYm,
        float  $plCharge
    ): float {
        if ($tabType === 'one_time') {
            return ($ym === $startYm) ? (float) ($exp['amount'] ?? 0) : 0.0;
        }
        return $plCharge;
    }

    // ─────────────────────────────────────────────────────────────────────
    //  Resolve the percentage base value from $m for the given month
    // ─────────────────────────────────────────────────────────────────────
    private function resolvePctBase(
        array  $m,
        string $ym,
        string $pctBasis,
        array  $appliedStreams
    ): float {
        // If specific streams are selected, sum per-stream keys; otherwise use global key
        switch ($pctBasis) {
            case 'pct_revenue':
                if (!empty($appliedStreams)) {
                    $total = 0.0;
                    foreach ($appliedStreams as $sk) {
                        $total += (float) ($m[$ym]["{$sk}_interest_income"]  ?? 0);
                        $total += (float) ($m[$ym]["{$sk}_admin_fee_income"] ?? 0);
                    }
                    return $total;
                }
                return (float) ($m[$ym]['total_revenue'] ?? 0);

            case 'pct_portfolio':
                if (!empty($appliedStreams)) {
                    $total = 0.0;
                    foreach ($appliedStreams as $sk) {
                        $total += (float) ($m[$ym]["{$sk}_outstanding_portfolio"] ?? 0);
                    }
                    return $total;
                }
                return (float) ($m[$ym]['outstanding_portfolio'] ?? 0);

            case 'pct_collection':
                if (!empty($appliedStreams)) {
                    $total = 0.0;
                    foreach ($appliedStreams as $sk) {
                        // Full scheduled collection = principal + interest cash (P+I)
                        $total += (float) ($m[$ym]["{$sk}_principal_collected"] ?? 0);
                        $total += (float) ($m[$ym]["{$sk}_interest_income"]     ?? 0);
                    }
                    return $total;
                }
                // Global: principal_collected + interest_income (cash, not accrual)
                return (float) ($m[$ym]['principal_collected'] ?? 0)
                     + (float) ($m[$ym]['interest_income']     ?? 0);

            case 'pct_disbursement':
                if (!empty($appliedStreams)) {
                    $total = 0.0;
                    foreach ($appliedStreams as $sk) {
                        $total += (float) ($m[$ym]["{$sk}_new_disbursements"] ?? 0);
                    }
                    return $total;
                }
                return (float) ($m[$ym]['new_disbursements'] ?? 0);

            default:
                return (float) ($m[$ym]['total_revenue'] ?? 0);
        }
    }

    // ─────────────────────────────────────────────────────────────────────
    //  Resolve contract count for cost_per_contract basis
    //  = new contracts disbursed in $ym, filtered by applied streams/products
    // ─────────────────────────────────────────────────────────────────────
    private function resolveContractCount(
        array  $contractCountMap,
        string $ym,
        array  $appliedStreams,
        array  $appliedProducts
    ): int {
        $total = 0;

        foreach ($contractCountMap as $streamKey => $monthMap) {
            // Filter by applied streams (empty = all)
            if (!empty($appliedStreams) && !in_array($streamKey, $appliedStreams)) continue;

            $productMap = $monthMap[$ym] ?? [];

            foreach ($productMap as $productKey => $count) {
                // Filter by applied products (format: "stream::productName", empty = all)
                if (!empty($appliedProducts) && !in_array($productKey, $appliedProducts)) continue;
                $total += $count;
            }
        }

        return $total;
    }

    // ─────────────────────────────────────────────────────────────────────
    //  Build contract count map — new contracts disbursed per month
    //
    //  Source strategy per stream:
    //   leasing, reverse_factoring      → rows table: count rows where disbursement_month = ym
    //   ijara_mortgage                  → rows table: count rows where disbursement_month = ym
    //   direct_factoring                → rows table: count rows where disbursement_month = ym
    //   portfolio_mortgage              → rows table: count rows where purchase_month index = ym
    //   consumer_finance                → rows table: one row per product, portfolio_by_year
    //                                     has monthly disbursement amounts — count months with > 0
    //                                     BUT: consumer_finance has no per-row disbursement_month.
    //                                     Use results table new_disbursements > 0 per month index.
    //   sukuk                           → rows table: monthly_amounts JSON, count months with > 0
    //   micro_finance                   → results table: new_contracts column (stored directly)
    //
    //  Structure: [stream_key][ym][stream::product_label] = new_contract_count
    // ─────────────────────────────────────────────────────────────────────
    private function buildContractCountMap(int $studyId, array $studyMonths): array
    {
        $map = [];

        // ── Streams with disbursement_month on rows table ──────────────
        // Only leasing and reverse_factoring have a disbursement_month column.
        // ijara_mortgage and direct_factoring use JSON monthly arrays instead.
        $rowsTableStreams = [
            'leasing'          => ['table' => 'leasing_projection_rows',           'month_col' => 'disbursement_month', 'product_col' => 'investing_category'],
            'reverse_factoring'=> ['table' => 'reverse_factoring_projection_rows', 'month_col' => 'disbursement_month', 'product_col' => 'investing_category'],
        ];

        foreach ($rowsTableStreams as $streamKey => $cfg) {
            $map[$streamKey] = [];
            $rows = DB::table($cfg['table'])
                ->where('study_id', $studyId)
                ->whereNotNull($cfg['month_col'])
                ->get([$cfg['month_col'], $cfg['product_col'] ?? DB::raw("NULL as product_col")]);

            foreach ($rows as $row) {
                $ym          = $row->{$cfg['month_col']} ?? null;
                if (!$ym || strlen($ym) < 7) continue;
                $ym          = substr($ym, 0, 7);  // normalise to YYYY-MM
                $productName = $cfg['product_col'] ? ($row->{$cfg['product_col']} ?? 'all') : 'all';
                $productKey  = "{$streamKey}::{$productName}";
                if (!isset($map[$streamKey][$ym])) $map[$streamKey][$ym] = [];
                $map[$streamKey][$ym][$productKey] = ($map[$streamKey][$ym][$productKey] ?? 0) + 1;
            }
        }

        // ── Ijara Mortgage — portfolio_by_year JSON ────────────────────
        $map['ijara_mortgage'] = [];
        $ijaraRows = DB::table('ijara_projection_rows')
            ->where('study_id', $studyId)
            ->get(['portfolio_by_year', 'property_type']);

        foreach ($ijaraRows as $row) {
            $amounts      = json_decode($row->portfolio_by_year ?? '[]', true) ?? [];
            $propertyType = $row->property_type ?? 'all';
            $productKey   = "ijara_mortgage::{$propertyType}";
            foreach ($amounts as $miIdx => $amount) {
                if ((float) $amount <= 0) continue;
                $ym = $studyMonths[$miIdx] ?? null;
                if (!$ym) continue;
                if (!isset($map['ijara_mortgage'][$ym])) $map['ijara_mortgage'][$ym] = [];
                $map['ijara_mortgage'][$ym][$productKey] = ($map['ijara_mortgage'][$ym][$productKey] ?? 0) + 1;
            }
        }

        // ── Direct Factoring — face_value_monthly JSON ────────────────
        $map['direct_factoring'] = [];
        $dfRows = DB::table('direct_factoring_projection_rows')
            ->where('study_id', $studyId)
            ->get(['face_value_monthly', 'investing_category']);

        foreach ($dfRows as $row) {
            $amounts    = json_decode($row->face_value_monthly ?? '[]', true) ?? [];
            $category   = $row->investing_category ?? 'all';
            $productKey = "direct_factoring::{$category}";
            foreach ($amounts as $miIdx => $amount) {
                if ((float) $amount <= 0) continue;
                $ym = $studyMonths[$miIdx] ?? null;
                if (!$ym) continue;
                if (!isset($map['direct_factoring'][$ym])) $map['direct_factoring'][$ym] = [];
                $map['direct_factoring'][$ym][$productKey] = ($map['direct_factoring'][$ym][$productKey] ?? 0) + 1;
            }
        }

        // ── Portfolio Mortgage — rows table, purchase_month is an integer index ──
        $map['portfolio_mortgage'] = [];
        $pmRows = DB::table('portfolio_mortgage_projection_rows')
            ->where('study_id', $studyId)
            ->get(['purchase_month', 'portfolio_name']);

        foreach ($pmRows as $row) {
            $idx = (int) ($row->purchase_month ?? 0);
            $ym  = $studyMonths[$idx] ?? null;
            if (!$ym) continue;
            $productKey = "portfolio_mortgage::" . ($row->portfolio_name ?? 'all');
            if (!isset($map['portfolio_mortgage'][$ym])) $map['portfolio_mortgage'][$ym] = [];
            $map['portfolio_mortgage'][$ym][$productKey] = ($map['portfolio_mortgage'][$ym][$productKey] ?? 0) + 1;
        }

        // ── Consumer Finance — results table, one aggregated row per month index ──
        // new_disbursements > 0 means at least one new contract disbursed that month.
        // We treat each month with disbursements as 1 contract event (no per-product breakdown).
        $map['consumer_finance'] = [];
        $cfRows = DB::table('consumer_finance_projection_results')
            ->where('study_id', $studyId)
            ->where('new_disbursements', '>', 0)
            ->get(['month']);

        foreach ($cfRows as $row) {
            $idx = (int) ($row->month ?? 0);
            $ym  = $studyMonths[$idx] ?? null;
            if (!$ym) continue;
            $productKey = 'consumer_finance::all';
            if (!isset($map['consumer_finance'][$ym])) $map['consumer_finance'][$ym] = [];
            $map['consumer_finance'][$ym][$productKey] = ($map['consumer_finance'][$ym][$productKey] ?? 0) + 1;
        }

        // ── Sukuk — rows table, monthly_amounts JSON, count months with amount > 0 ──
        $map['sukuk'] = [];
        $sukukRows = DB::table('sukuk_projection_rows')
            ->where('study_id', $studyId)
            ->get(['monthly_amounts', 'issuer_name']);

        foreach ($sukukRows as $row) {
            $amounts    = json_decode($row->monthly_amounts ?? '[]', true) ?? [];
            $issuerName = $row->issuer_name ?? 'all';
            $productKey = "sukuk::{$issuerName}";
            foreach ($amounts as $miIdx => $amount) {
                if ((float) $amount <= 0) continue;
                $ym = $studyMonths[$miIdx] ?? null;
                if (!$ym) continue;
                if (!isset($map['sukuk'][$ym])) $map['sukuk'][$ym] = [];
                $map['sukuk'][$ym][$productKey] = ($map['sukuk'][$ym][$productKey] ?? 0) + 1;
            }
        }

        // ── Microfinance — results table has new_contracts column directly ──
        $map['micro_finance'] = [];
        $mfRows = DB::table('microfinance_projection_results')
            ->where('study_id', $studyId)
            ->where('new_contracts', '>', 0)
            ->get(['month_index', 'new_contracts']);

        foreach ($mfRows as $row) {
            $idx   = (int) ($row->month_index ?? 1) - 1;
            $ym    = $studyMonths[$idx] ?? null;
            if (!$ym) continue;
            $productKey = 'micro_finance::all';
            if (!isset($map['micro_finance'][$ym])) $map['micro_finance'][$ym] = [];
            $map['micro_finance'][$ym][$productKey] = ($map['micro_finance'][$ym][$productKey] ?? 0) + (int) $row->new_contracts;
        }

        return $map;
    }

    // ─────────────────────────────────────────────────────────────────────
    //  Build headcount map: [dept_id][title_id][month_index] = count
    // ─────────────────────────────────────────────────────────────────────
    private function buildHeadcountMap(int $studyId, int $totalMonths): array
    {
        $rows = DB::table('manpower_projection_rows')
            ->where('study_id', $studyId)
            ->get();

        $map = [];

        foreach ($rows as $row) {
            $titleId = (int) ($row->manpower_title_id      ?? 0);
            $deptId  = (int) ($row->manpower_department_id ?? 0);
            $y1      = json_decode($row->y1_count    ?? '[]', true) ?? [];
            $y2      = json_decode($row->y2_count    ?? '[]', true) ?? [];
            $annual  = json_decode($row->annual_count ?? '[]', true) ?? [];

            if (!isset($map[$deptId]))           $map[$deptId] = [];
            if (!isset($map[$deptId][$titleId])) $map[$deptId][$titleId] = array_fill(0, $totalMonths, 0);

            for ($mi = 0; $mi < $totalMonths; $mi++) {
                $yearIndex = (int) floor($mi / 12);
                if ($yearIndex === 0) {
                    $count = (int) ($y1[$mi] ?? 0);
                } elseif ($yearIndex === 1) {
                    $count = (int) ($y2[$mi - 12] ?? 0);
                } else {
                    $count = (int) ($annual[$yearIndex - 2] ?? 0);
                }
                $map[$deptId][$titleId][$mi] = max($map[$deptId][$titleId][$mi], $count);
            }
        }

        return $map;
    }

    // ─────────────────────────────────────────────────────────────────────
    //  Resolve headcount for a per_employee expense at a given month
    // ─────────────────────────────────────────────────────────────────────
    private function resolveHeadcount(
        array $headcountMap,
        int   $monthIdx,
        array $appliedDepts,
        array $appliedTitles,
        int   $companyId
    ): int {
        $total = 0;

        foreach ($headcountMap as $deptId => $titleMap) {
            if (!empty($appliedDepts) && !in_array($deptId, $appliedDepts)) continue;
            foreach ($titleMap as $titleId => $monthCounts) {
                if (!empty($appliedTitles) && !in_array($titleId, $appliedTitles)) continue;
                $total += (int) ($monthCounts[$monthIdx] ?? 0);
            }
        }

        return $total;
    }
}