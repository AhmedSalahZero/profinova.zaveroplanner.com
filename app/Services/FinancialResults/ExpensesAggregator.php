<?php

namespace App\Services\FinancialResults;

use App\Support\OperationStart;
use Carbon\Carbon;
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
 *      The policy pays the invoice: the charge with its VAT (3.3, round 2: see
 *      apply() and paymentSchedule()); a deductible VAT is bs_vat_recoverable,
 *      the withholding bs_withhold_tax_payable until it is paid quarterly.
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

        // The cost centre of each expense category: a cost-of-service expense is deducted above Gross Profit, like the
        // cost-of-service salaries (phase 8, as Vero's "Cost Of Service" expenses)
        $categoryCostCentres = DB::table('expense_categories')->where('company_id', $study->company_id)->pluck('cost_center', 'id')
            ->map(fn ($cc) => strtolower(preg_replace('/[^a-zA-Z0-9]+/', '_', trim((string) $cc))))->all();

        // Headcount by department / title and month, for the per_employee tab
        $headcount = ManpowerHeadcount::forStudy($study->id, $totalStudyMonths, OperationStart::monthIndex($study, $studyMonths));

        // The study's loan streams: "% of revenue" with no stream selected is on all of them (the page shows
        // "All active streams")
        $studyStreams = array_values(array_filter(
            json_decode($study->products ?? '[]', true) ?? [],
            fn ($sk) => $sk !== 'securitization'
        ));

        // Contract count map for cost_per_contract basis:
        // [ym => [stream_key => count_of_rows_disbursed_that_month]]
        $contractCountMap = $this->buildContractCountMap($study->id, $studyMonths, OperationStart::monthIndex($study, $studyMonths));

        // We track the running BS delta per expense line across months: paid − invoiced (+ a one-time expense's
        // prepaid part). Each expense's balance is a prepaid asset when positive and a payable when negative, so an
        // arrears expense never reduces another expense's prepaid balance.
        // Structure (per-expense):       [idx][ym => delta] (signed: + = debtor, - = creditor)
        $bsDeltaPerExpense      = [];  // [idx => [ym => delta]] signed
        $withheldByMonth        = [];  // withholding kept from the payments, by month
        $vatRecoverableByMonth  = [];  // deductible VAT, by month

        foreach ($expensesData as $idx => $exp) {
            $tabType    = $exp['tab_type']           ?? 'fixed_recurring';
            $frequency  = $exp['frequency']          ?? 'monthly';
            $startYm    = substr($exp['start_date'] ?? ($studyMonths[0] ?? ''), 0, 7);
            $endYm      = substr($exp['end_date']   ?? ($studyMonths[$totalStudyMonths - 1] ?? ''), 0, 7);
            $increase   = $this->increaseFactors($exp, $studyMonths, $startYm, $studyStartYear);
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

            $isCostOfService = ($categoryCostCentres[(int) ($exp['expense_category_id'] ?? 0)] ?? '') === 'cost_of_service';
            $expenseLines[] = [
                'key'          => $expKey,
                'cf_key'       => $cfKey,
                'cost_center'  => $isCostOfService ? 'cost_of_service' : 'opex',
                'bs_deb_key'   => "bs_exp_debtor_{$idx}",
                'bs_cred_key'  => "bs_exp_creditor_{$idx}",
                'label'        => $label,
                'tab_type'     => $tabType,
                'preset'       => $preset,
            ];

            // Per-expense BS delta tracking (initialise for this expense)
            $bsDeltaPerExpense[$idx] = array_fill_keys($studyMonths, 0.0);

            // VAT and withholding tax (3.3, round 2: Vero's fields, with Vero's deductible-VAT bugs fixed in both
            // systems). B = the charge before VAT. Expense: B, or B × (1 + VAT) when the VAT is not deductible. Invoice
            // (what the payment policy pays): B × (1 + VAT). A deductible VAT is recoverable: an asset. The withholding
            // B × rate is kept from each payment and paid to the tax authority quarterly.
            // Example: rent 1,000 a month, VAT 14 % deductible, withholding 1 %, cash → expense 1,000, supplier paid
            // 1,130, recoverable VAT +140, withholding payable +10.
            $vatRate       = max(0.0, (float) ($exp['vat_rate'] ?? 0)) / 100;
            $isDeductible  = filter_var($exp['is_deductible'] ?? false, FILTER_VALIDATE_BOOLEAN);
            $whtRate       = max(0.0, (float) ($exp['withhold_tax_rate'] ?? 0)) / 100;
            $chargeFactor  = $isDeductible ? 1.0 : 1.0 + $vatRate;
            $invoiceFactor = 1.0 + $vatRate;
            $due           = array_fill_keys($studyMonths, 0.0);   // invoiced that month (with its VAT)
            $vatAssetDelta = array_fill_keys($studyMonths, 0.0);   // deductible VAT recovered later
            $deferral      = array_fill_keys($studyMonths, 0.0);   // one-time: prepaid expense created / released

            // ── P&L: compute monthly charge ───────────────────────────────
            foreach ($studyMonths as $miIdx => $ym) {
                if ($ym < $startYm) continue;

                $incrFactor = $increase[$miIdx] ?? 1.0;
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
                        $base = $this->resolvePctBase($m, $ym, $pctBasis, $appliedStreams, $studyStreams);
                        $monthlyCharge = $base * $rate * $incrFactor;
                    }

                } elseif ($tabType === 'per_employee') {
                    if ($ym > $endYm) continue;
                    $amtPerEmp = (float) ($exp['amount'] ?? 0) * $incrFactor;
                    $employees = $headcount->headcount(
                        $miIdx,
                        $exp['applied_departments'] ?? [],
                        $exp['applied_titles']      ?? []
                    );
                    $base = $amtPerEmp * $employees;
                    if ($frequency === 'monthly') {
                        $monthlyCharge = $base;
                    } elseif ($frequency === 'quarterly') {
                        if ($monthNum % 3 === 0) $monthlyCharge = $base * 3;
                    } elseif ($frequency === 'annual') {
                        if ($monthNum === 12) $monthlyCharge = $base * 12;
                    }
                }

                if ($monthlyCharge != 0) {
                    $charge = $monthlyCharge * $chargeFactor;
                    $m[$ym][$expKey]          = ($m[$ym][$expKey] ?? 0) + $charge;
                    $m[$ym]['total_expenses'] += $charge;
                    if ($isCostOfService) {
                        $m[$ym]['cos_expenses'] = ($m[$ym]['cos_expenses'] ?? 0) + $charge;
                    }
                    if ($tabType !== 'one_time') {
                        $due[$ym]           += $monthlyCharge * $invoiceFactor;
                        $vatAssetDelta[$ym] += $isDeductible ? $monthlyCharge * $vatRate : 0.0;
                    }
                }
            }

            // ── Cash Flow + BS: the payment policy pays the invoice ───────
            // A one-time expense is invoiced in full in its start month; the part that is not recoverable VAT is a
            // prepaid expense (Other Debtors), released by each month's charge.
            if ($tabType === 'one_time') {
                $startIdx = array_search($startYm, $studyMonths);
                $invoiceYm = $studyMonths[$startIdx === false ? 0 : $startIdx] ?? null;
                $amount = (float) ($exp['amount'] ?? 0);
                if ($invoiceYm !== null && $amount != 0) {
                    $due[$invoiceYm]           += $amount * $invoiceFactor;
                    $vatAssetDelta[$invoiceYm] += $isDeductible ? $amount * $vatRate : 0.0;
                    $deferral[$invoiceYm]      += $amount * $chargeFactor;
                    foreach ($studyMonths as $ym) {
                        $deferral[$ym] -= (float) ($m[$ym][$expKey] ?? 0);
                    }
                }
            }

            $cash = $this->paymentSchedule($preset, $tranches, $due, $studyMonths, $startYm);

            // The supplier is paid the invoice less the withholding; the withholding waits for the tax authority.
            // The expense's balance = paid − invoiced + prepaid: positive is prepaid (Other Debtors), negative is
            // payable (Other Creditors).
            $withheldShare = $whtRate / $invoiceFactor;
            foreach ($studyMonths as $ym) {
                $paid     = $cash[$ym];
                $withheld = $paid * $withheldShare;
                if ($paid - $withheld != 0) {
                    $m[$ym][$cfKey] = ($m[$ym][$cfKey] ?? 0) + ($paid - $withheld);
                }
                $withheldByMonth[$ym]       = ($withheldByMonth[$ym] ?? 0.0) + $withheld;
                $vatRecoverableByMonth[$ym] = ($vatRecoverableByMonth[$ym] ?? 0.0) + $vatAssetDelta[$ym];
                $bsDeltaPerExpense[$idx][$ym] += $paid - $due[$ym] + $deferral[$ym];
            }
        }

        // ── Other Debtors / Other Creditors: every expense's month-end balance ──
        // Prepaid (positive) adds to Other Debtors, payable (negative) to Other Creditors.
        $running = [];
        foreach ($studyMonths as $ym) {
            $debtors = 0.0;
            $creditors = 0.0;
            foreach ($bsDeltaPerExpense as $idx => $deltas) {
                $running[$idx] = ($running[$idx] ?? 0.0) + ($deltas[$ym] ?? 0.0);
                if ($running[$idx] > 0.000001) {
                    $debtors += $running[$idx];
                } elseif ($running[$idx] < -0.000001) {
                    $creditors -= $running[$idx];
                }
            }
            if ($debtors > 0) {
                $m[$ym]['bs_other_debtors'] = ($m[$ym]['bs_other_debtors'] ?? 0) + $debtors;
            }
            if ($creditors > 0) {
                $m[$ym]['bs_other_creditors'] = ($m[$ym]['bs_other_creditors'] ?? 0) + $creditors;
            }
        }

        // ── Recoverable VAT and withholding tax payable (3.3, round 2) ──
        // The withholding is paid to the tax authority in January, April, July and October: the balance at the end of
        // the month before (as Vero, HasCollectionOrPaymentStatement::calculateWithholdStatement). 10 withheld in
        // February and 10 in March → 20 paid in April.
        $vatRecoverable = 0.0;
        $withholdPayable = 0.0;
        foreach ($studyMonths as $ym) {
            $settled = in_array((int) substr($ym, 5, 2), [1, 4, 7, 10], true) ? $withholdPayable : 0.0;
            $withholdPayable += ($withheldByMonth[$ym] ?? 0.0) - $settled;
            $vatRecoverable  += $vatRecoverableByMonth[$ym] ?? 0.0;
            $m[$ym]['withhold_tax_paid']       = ($m[$ym]['withhold_tax_paid'] ?? 0) + $settled;
            $m[$ym]['bs_withhold_tax_payable'] = ($m[$ym]['bs_withhold_tax_payable'] ?? 0) + $withholdPayable;
            $m[$ym]['bs_vat_recoverable']      = ($m[$ym]['bs_vat_recoverable'] ?? 0) + $vatRecoverable;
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
    //  What is paid each month for what is invoiced each month ($due), by the payment policy
    //   cash                        the month it is invoiced
    //   quarterly / semi_annual /   in advance: from the expense's start month, every 3 / 6 / 12 months, the
    //   annual                      invoices of the coming 3 / 6 / 12 months (as Vero, CollectionPolicyService::
    //                               sumForInterval). A one-time expense is invoiced once, so it is paid once (it used
    //                               to be paid again in every cycle of its amortization: 12,000 over 12 months paid
    //                               quarterly = 48,000)
    //   custom tranches             pct of each invoice, floor(|days| ÷ 30) months later (days > 0) or earlier (< 0)
    // ─────────────────────────────────────────────────────────────────────
    /**
     * The increase factor of an expense in each study month (round 2, the user's decision: Vero's model,
     * MonthlyFixedRepeatingAmountEquation). The amount rises every 3, 6 or 12 months counted from the expense's own start
     * month (increase_interval: quarterly / semi_annual / annual), each time by the rate of the study year the rise
     * falls in: increase_rates[0] for the second year, [1] for the third… (none in the first year). A row saved before
     * has only annual_increase_pct: the same rate every year. It used to rise every January by one rate.
     * Example (Vero study 132): 16,348,865 a month from January 2026, 45 % then 25 % → 23,705,854 from January 2027
     * and 29,632,318 from January 2028 (it was × 1.45 × 1.45 = 34,373,489). An expense from March rises in March.
     *
     * @return array<int, float> study month index => factor
     */
    private function increaseFactors(array $exp, array $studyMonths, string $startYm, int $studyStartYear): array
    {
        $every = match ($exp['increase_interval'] ?? 'annual') {
            'quarterly'   => 3,
            'semi_annual' => 6,
            default       => 12,
        };
        $rates = $exp['increase_rates'] ?? null;
        if (! is_array($rates)) {
            $years = (int) substr((string) end($studyMonths), 0, 4) - $studyStartYear + 1;
            $rates = array_fill(0, max(0, $years - 1), (float) ($exp['annual_increase_pct'] ?? 0));
        }
        $rates = array_values($rates);
        $start = Carbon::createFromFormat('Y-m', $startYm)->startOfMonth();

        $factor  = 1.0;
        $factors = [];
        foreach ($studyMonths as $mi => $ym) {
            $sinceStart = (int) $start->diffInMonths(Carbon::createFromFormat('Y-m', $ym)->startOfMonth(), false);
            if ($sinceStart > 0 && $sinceStart % $every === 0) {
                $studyYear = (int) substr($ym, 0, 4) - $studyStartYear;   // 0 = the first year
                $factor   *= 1 + (float) ($rates[$studyYear - 1] ?? 0) / 100;
            }
            $factors[$mi] = $factor;
        }

        return $factors;
    }

    /**
     * @param array<string, float> $due 'YYYY-MM' => invoiced
     * @return array<string, float> 'YYYY-MM' => paid
     */
    private function paymentSchedule(string $preset, array $tranches, array $due, array $studyMonths, string $startYm): array
    {
        $cash  = array_fill_keys($studyMonths, 0.0);
        $count = count($studyMonths);

        if ($preset === 'cash') {
            foreach ($due as $ym => $amount) {
                $cash[$ym] += $amount;
            }

            return $cash;
        }

        if (in_array($preset, ['quarterly', 'semi_annual', 'annual'], true)) {
            $cycleLen = match ($preset) { 'quarterly' => 3, 'semi_annual' => 6, 'annual' => 12 };
            $startIdx = array_search($startYm, $studyMonths);
            $startIdx = $startIdx === false ? 0 : $startIdx;
            for ($cycleStart = $startIdx; $cycleStart < $count; $cycleStart += $cycleLen) {
                $sum = 0.0;
                for ($ci = $cycleStart; $ci <= min($cycleStart + $cycleLen - 1, $count - 1); $ci++) {
                    $sum += $due[$studyMonths[$ci]];
                }
                $cash[$studyMonths[$cycleStart]] += $sum;
            }

            return $cash;
        }

        foreach ($studyMonths as $mi => $ym) {
            if ($due[$ym] == 0) {
                continue;
            }
            foreach ($tranches as $tranche) {
                $pct  = (float) ($tranche['pct']  ?? 0);
                $days = (int)   ($tranche['days'] ?? 0);
                if ($pct <= 0) {
                    continue;
                }
                $offset = (int) floor(abs($days) / 30);
                $payIdx = $days > 0 ? $mi + $offset : ($days < 0 ? max($mi - $offset, 0) : $mi);
                // a share due after the study ends is not paid in it: it stays a payable at the end (round 2, as Vero;
                // it was paid in the study's last month, before it was due)
                if ($payIdx >= $count) {
                    continue;
                }
                $cash[$studyMonths[$payIdx]] += $due[$ym] * $pct / 100;
            }
        }

        return $cash;
    }

    // ─────────────────────────────────────────────────────────────────────
    //  Resolve the percentage base value from $m for the given month
    // ─────────────────────────────────────────────────────────────────────
    private function resolvePctBase(
        array  $m,
        string $ym,
        string $pctBasis,
        array  $appliedStreams,
        array  $studyStreams = []
    ): float {
        // If specific streams are selected, sum per-stream keys; otherwise use global key
        switch ($pctBasis) {
            case 'pct_revenue':
                // The interest revenue of the selected streams on the income statement (their accrued revenue: a loan
                // paying its interest every quarter earns it every month) — all the study's streams when none is
                // selected — without the admin and setup fees, the opening portfolio's interest and the surplus cash
                // interest, as Vero (phase 6). It used to add each stream's admin fees to the interest collected, and
                // with no stream selected it took the total revenue. Example: 1 % of 600,000 of leasing interest
                // earned = 6,000, whatever the admin fees.
                $total = 0.0;
                foreach ($appliedStreams ?: $studyStreams as $sk) {
                    $total += (float) ($m[$ym]["{$sk}_accrued_revenue"] ?? $m[$ym]["{$sk}_interest_income"] ?? 0);
                    // a microfinance loan's first instalment carries its setup fee instead of the month's interest (Vero's
                    // schedule), so Vero's "revenue" holds it (round 2, study 132: 1.5 % of 861,120 = 12,917 in January)
                    if ($sk === 'micro_finance') {
                        $total += (float) ($m[$ym]['micro_finance_setup_fee_income'] ?? 0);
                    }
                }
                return $total;

            // Round 2 (all production studies through the gate, study 110): with no stream selected the page means
            // "All active streams", so the base is the study's streams, as for the revenue above and as Vero — not the
            // global totals, which also hold the opening portfolio (its collections and interest). Example: 2 % of the
            // microfinance collections of 11,677,418 = 233,548; on the global total with the opening portfolio it was
            // 726,938.
            case 'pct_portfolio':
                $total = 0.0;
                foreach ($appliedStreams ?: $studyStreams as $sk) {
                    $total += (float) ($m[$ym]["{$sk}_outstanding_portfolio"] ?? 0);
                }
                return $total;
            case 'pct_collection':
                $total = 0.0;
                foreach ($appliedStreams ?: $studyStreams as $sk) {
                    // Full scheduled collection = principal + interest cash (P+I); a microfinance loan's first instalment
                    // carries its setup fee instead of the month's interest (as Vero's schedule), so it is collected too
                    $total += (float) ($m[$ym]["{$sk}_principal_collected"] ?? 0);
                    $total += (float) ($m[$ym]["{$sk}_interest_income"]     ?? 0);
                    if ($sk === 'micro_finance') {
                        $total += (float) ($m[$ym]['micro_finance_setup_fee_income'] ?? 0);
                    }
                }
                return $total;
            case 'pct_disbursement':
                $total = 0.0;
                foreach ($appliedStreams ?: $studyStreams as $sk) {
                    $total += (float) ($m[$ym]["{$sk}_new_disbursements"] ?? 0);
                }
                return $total;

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
    //   leasing, reverse_factoring      → rows table: portfolio_by_year JSON, one per row and month with > 0
    //   ijara_mortgage                  → rows table: portfolio_by_year JSON, one per row and month with > 0
    //   direct_factoring                → rows table: face_value_monthly JSON, one per row and month with > 0
    //   portfolio_mortgage              → rows table: count rows where purchase_month index = ym
    //   consumer_finance                → rows table: one row per product, portfolio_by_year
    //                                     has monthly disbursement amounts — count months with > 0
    //                                     BUT: consumer_finance has no per-row disbursement_month.
    //                                     Use results table new_disbursements > 0 per month index.
    //   sukuk                           → rows table: monthly_amounts JSON, count months with > 0
    //   micro_finance                   → results table: new_contracts (by product: new_contracts_by_product)
    //
    //  Structure: [stream_key][ym][stream::product_label] = new_contract_count
    // ─────────────────────────────────────────────────────────────────────
    private function buildContractCountMap(int $studyId, array $studyMonths, int $operationStart = 0): array
    {
        $map = [];

        // ── Leasing and Reverse Factoring — portfolio_by_year JSON (the amount lent each month) ──
        // One contract per row and month with an amount, like Ijara and Direct Factoring, under the product key the
        // Expenses page sends (stream::investing category). They used to be read from a disbursement_month column
        // the pages never fill in, so their contracts were never counted (fix M1).
        foreach (['leasing' => 'leasing_projection_rows', 'reverse_factoring' => 'reverse_factoring_projection_rows'] as $streamKey => $table) {
            $map[$streamKey] = [];
            $rows = DB::table($table)->where('study_id', $studyId)->get(['portfolio_by_year', 'investing_category']);
            foreach ($rows as $row) {
                $productKey = "{$streamKey}::" . ($row->investing_category ?? 'all');
                foreach (json_decode($row->portfolio_by_year ?? '[]', true) ?? [] as $miIdx => $amount) {
                    if ((float) $amount <= 0) continue;
                    $ym = $studyMonths[$miIdx] ?? null;
                    if (!$ym) continue;
                    $map[$streamKey][$ym][$productKey] = ($map[$streamKey][$ym][$productKey] ?? 0) + 1;
                }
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
        // month_index is 0-based (0 = the first study month); it used to be read one month early, so the contracts
        // of the first month were lost (fix M1). By product (micro_finance::product name, as the Expenses page sends
        // it) when the calculation saved it; results calculated before keep one "all products" figure.
        $map['micro_finance'] = [];
        $mfRows = DB::table('microfinance_projection_results')
            ->where('study_id', $studyId)
            ->where('new_contracts', '>', 0)
            ->get(['month_index', 'new_contracts', 'new_contracts_by_product']);

        foreach ($mfRows as $row) {
            $idx   = (int) ($row->month_index ?? 0);
            $ym    = $studyMonths[$idx] ?? null;
            if (!$ym) continue;
            $byProduct = $row->new_contracts_by_product !== null ? (json_decode($row->new_contracts_by_product, true) ?? []) : null;
            $counts = $byProduct ? $byProduct : ['all' => (int) $row->new_contracts];
            foreach ($counts as $product => $count) {
                $productKey = "micro_finance::{$product}";
                $map['micro_finance'][$ym][$productKey] = ($map['micro_finance'][$ym][$productKey] ?? 0) + (int) $count;
            }
        }

        // Nothing is lent before the operation start (round 2): an amount stored in those months (the operation start was
        // moved later) is not a contract, as the stream calculations ignore it (OperationStart::ignoreBefore)
        if ($operationStart > 0 && isset($studyMonths[$operationStart])) {
            foreach ($map as $streamKey => $months) {
                $map[$streamKey] = array_filter($months, fn ($ym) => $ym >= $studyMonths[$operationStart], ARRAY_FILTER_USE_KEY);
            }
        }

        return $map;
    }
}
