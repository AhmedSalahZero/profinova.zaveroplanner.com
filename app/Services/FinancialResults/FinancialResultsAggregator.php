<?php

namespace App\Services\FinancialResults;

use App\Support\TaxLossCarryForward;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * FinancialResultsAggregator
 *
 * Builds the full month-keyed $monthly array used by every page
 * (Results view, Enter Actuals, Variance, Export).
 *
 * Call:  FinancialResultsAggregator::build($studyId, $studyMonths, $study, $ga, $streams)
 * Returns: array  [
 *    'YYYY-MM' => [ ...all P&L / BS / CF keys... ],
 *    '__expense_lines'       => [...],
 *    '__manpower_dept_lines' => [...],
 * ]
 */
class FinancialResultsAggregator
{
    // ─────────────────────────────────────────────────────────────────────
    //  Entry point
    // ─────────────────────────────────────────────────────────────────────
    public static function build(
        int    $studyId,
        array  $studyMonths,
        object $study,
        array  $ga,
        array  $streams
    ): array {
        $self = new self();
        return $self->buildMonthlyAggregation($studyId, $studyMonths, $study, $ga, $streams);
    }

    // ─────────────────────────────────────────────────────────────────────
    //  Main aggregation
    // ─────────────────────────────────────────────────────────────────────
    private function buildMonthlyAggregation(
        int    $studyId,
        array  $studyMonths,
        object $study,
        array  $ga,
        array  $streams
    ): array {
        $totalMonths     = count($studyMonths);
        $taxRate         = (float) ($study->corporate_tax_rate ?? 22.5) / 100;

        // ── Initialize zero array for every month ─────────────────────
        $m = [];
        foreach ($studyMonths as $ym) {
            $m[$ym] = $this->zeroMonth();
        }

        // ── 1. SALES STREAM RESULTS ────────────────────────────────────

        // Map stream key → rows table (to read funding_loans_pct)
        $streamRowsTables = [
            'leasing'            => 'leasing_projection_rows',
            'ijara_mortgage'     => 'ijara_projection_rows',
            'direct_factoring'   => 'direct_factoring_projection_rows',
            'reverse_factoring'  => 'reverse_factoring_projection_rows',
            'portfolio_mortgage' => 'portfolio_mortgage_projection_rows',
            'consumer_finance'   => 'consumer_finance_projection_rows',
            'sukuk'              => null,  // sukuk has no bank funding
        ];

        // ── 1b. OPENING BALANCE — revenue and cost schedules ─────────────
        $ob = OpeningSchedules::capped(DB::table('study_opening_balances')
            ->where('financial_study_id', $studyId)
            ->first());   // every schedule stopped at its balance (OpeningSchedules)

        if ($ob) {
            $obLiabsRaw  = json_decode($ob->liabilities_data ?? '{}', true) ?? [];
            $obPortfolio = json_decode($ob->portfolio         ?? '{}', true) ?? [];
            $obLtInvest  = json_decode($ob->lt_investments    ?? '[]', true) ?? [];

            // Helper: convert [{month, amount}] array → keyed map
            $toMap = function(array $slots): array {
                $map = [];
                foreach ($slots as $s) {
                    $mo = $s['month'] ?? null;
                    if ($mo) $map[$mo] = ($map[$mo] ?? 0) + (float) ($s['amount'] ?? 0);
                }
                return $map;
            };

            // OB portfolio loan interest → P&L cost + CF cash outflow
            $obIntMap = $toMap($obLiabsRaw['portfolio_loans_interest_schedule'] ?? []);
            foreach ($studyMonths as $ym) {
                $intExp = (float) ($obIntMap[$ym] ?? 0);
                // a negative month (a correction the user typed, study 107: −3,009,932 in December) is booked too, as
                // Vero (round 2: it was dropped from both the cost and the cash)
                if ($intExp != 0) {
                    $m[$ym]['bank_funding_cost']             += $intExp;  // P&L
                    $m[$ym]['ob_portfolio_loan_interest']    += $intExp;  // named sub-line
                    $m[$ym]['bank_funding_cash']             += $intExp;  // CF cash outflow
                }
            }

            // OB portfolio loan principal repayments → CF cash outflow
            $obPrincMap = $toMap($obLiabsRaw['portfolio_loans_principal_schedule'] ?? []);
            foreach ($studyMonths as $ym) {
                $princRep = (float) ($obPrincMap[$ym] ?? 0);
                if ($princRep > 0) {
                    $m[$ym]['bank_funding_repayment'] += $princRep;
                }
            }

            // OB performing + non-performing portfolio interest → P&L interest_income + CF
            foreach (['performing', 'non_performing'] as $bucket) {
                $intMap = $toMap($obPortfolio[$bucket]['interest_schedule'] ?? []);
                foreach ($studyMonths as $ym) {
                    $intInc = (float) ($intMap[$ym] ?? 0);
                    // a negative month (a correction the user typed, study 107: −1,318,886 in December) is booked too, as
                    // Vero and as the cash flow does (CashFlowBuilder): it used to reach the cash only, so the balance
                    // sheet was out by it (round 2)
                    if ($intInc != 0) {
                        $m[$ym]['interest_income']              += $intInc;  // P&L
                        $m[$ym]['accrued_revenue']              += $intInc;  // P&L accrual line
                        $m[$ym]['ob_portfolio_interest_income'] += $intInc;  // named sub-line
                        $m[$ym]['total_revenue']                += $intInc;  // running total
                    }
                }
            }

            // OB portfolio principal collections → dedicated CF key
            foreach (['performing', 'non_performing'] as $bucket) {
                $princMap = $toMap($obPortfolio[$bucket]['principal_schedule'] ?? []);
                foreach ($studyMonths as $ym) {
                    $princInc = (float) ($princMap[$ym] ?? 0);
                    if ($princInc > 0) {
                        $m[$ym]['ob_portfolio_principal_collected'] += $princInc;
                    }
                }
            }

            // OB LT Bank Loan interest → fa_loan_interest_expense (Other Items, deducted in EBT)
            $obLtBankLoans = json_decode($ob->lt_bank_loans ?? '[]', true) ?? [];
            foreach ($obLtBankLoans as $item) {
                $intMap = $toMap($item['interest_schedule'] ?? []);
                foreach ($studyMonths as $ym) {
                    $intExp = (float) ($intMap[$ym] ?? 0);
                    if ($intExp > 0) {
                        $m[$ym]['fa_loan_interest_expense']  = ($m[$ym]['fa_loan_interest_expense']  ?? 0) + $intExp;
                        $m[$ym]['ob_lt_bank_loan_interest']  = ($m[$ym]['ob_lt_bank_loan_interest']  ?? 0) + $intExp;
                    }
                }
            }

            // OB Lease Rent interest → ob_lease_rent_interest (Other Items, deducted in EBT)
            $obLeaseRentItems = json_decode($ob->lease_rent_liabilities ?? '[]', true) ?? [];
            foreach ($obLeaseRentItems as $item) {
                $intMap = $toMap($item['interest_schedule'] ?? []);
                foreach ($studyMonths as $ym) {
                    $intExp = (float) ($intMap[$ym] ?? 0);
                    if ($intExp > 0) {
                        $m[$ym]['ob_lease_rent_interest'] = ($m[$ym]['ob_lease_rent_interest'] ?? 0) + $intExp;
                    }
                }
            }

            // OB right-of-use assets → ob_rou_amortisation: the asset is used up month by month along its schedule,
            // a non-cash expense below EBITDA (with the depreciation), like Vero's right_of_user_amortization. It used
            // to be booked as cash coming back in the investing section, with no expense (fix R1, found in study 149).
            // The balance sheet reduces the asset along the same schedule (BalanceSheetBuilder).
            foreach (json_decode($ob->rou_assets ?? '[]', true) ?? [] as $item) {
                $amortMap = $toMap($item['settlement_schedule'] ?? []);
                foreach ($studyMonths as $ym) {
                    $amort = (float) ($amortMap[$ym] ?? 0);
                    if ($amort != 0) {
                        $m[$ym]['ob_rou_amortisation'] += $amort;
                    }
                }
            }

            // ── OB Portfolio ECL — IFRS 9 second pass ────────────────────
            // Each bucket has a fixed ECL rate (%). Each month, the remaining
            // OB outstanding = opening amount − cumulative principal collected.
            // ECL Balance (month N) = remaining outstanding × ecl_rate %
            // ECL Cost   (month N) = ECL Balance(N) − ECL Balance(N−1)
            // Month 0: ECL Balance(−1) = opening ecl_amount (the reserve already on the books).
            // The delta is injected into ecl_provision so BalanceSheetBuilder's
            // running formula (prevEclReserve + ecl_provision) naturally arrives at
            // ECL Balance(N) after month 0, just like study-stream ECL.

            foreach (['performing', 'non_performing'] as $bucket) {
                $bucketAmount  = (float) ($obPortfolio[$bucket]['amount']    ?? 0);
                $bucketEclRate = (float) ($obPortfolio[$bucket]['ecl_rate']  ?? 0) / 100;
                $bucketEclOb   = (float) ($obPortfolio[$bucket]['ecl_amount'] ?? 0); // opening reserve seed

                if ($bucketAmount <= 0 || $bucketEclRate <= 0) continue;

                // Build cumulative principal collected through each month
                $princMap   = $toMap($obPortfolio[$bucket]['principal_schedule'] ?? []);
                $cumPrinc   = 0.0;
                $prevEclBal = $bucketEclOb; // ECL Balance at end of month −1 = opening ecl_amount

                foreach ($studyMonths as $ym) {
                    $cumPrinc      += (float) ($princMap[$ym] ?? 0);
                    $remaining      = max(0.0, $bucketAmount - $cumPrinc);
                    $eclBalThisMonth = $remaining * $bucketEclRate;
                    $eclCost         = $eclBalThisMonth - $prevEclBal; // positive = charge, negative = release

                    if ($eclCost != 0) {
                        $m[$ym]['ecl_provision'] += $eclCost;
                        // Keep per-stream breakdown clean — attribute to a dedicated OB sub-key
                        // so the ECL group in the Income Statement totals correctly
                        $m[$ym]['ob_portfolio_ecl_provision'] = ($m[$ym]['ob_portfolio_ecl_provision'] ?? 0) + $eclCost;
                    }

                    $prevEclBal = $eclBalThisMonth;
                }
            }

            // ── OB Portfolio Corridor Change Gain / (Loss) ───────────────────────
            // Each month: OB outstanding at the start of the month × CBE changes % for that month ÷ 12 (yearly rate,
            // one month). The month's interest runs on the balance before the month's principal is collected (as
            // Vero, and as every loan schedule); it used to be the balance after it.
            // cbe_changes[mi] is the DELTA rate only (not full corridor), in percent.
            // Positive change → gain | Negative change → loss
            // Flows to: P&L Revenue (ob_corridor_change_gain_loss)
            //           CF Operating inflow (cf_ob_corridor_change)
            $cbeChangesArr = $ga['cbe_changes'] ?? array_fill(0, $totalMonths, 0);

            foreach (['performing', 'non_performing'] as $bucket) {
                $bucketAmount = (float) ($obPortfolio[$bucket]['amount'] ?? 0);
                if ($bucketAmount <= 0) continue;

                $princMap = $toMap($obPortfolio[$bucket]['principal_schedule'] ?? []);
                foreach ($this->openingCorridorEffect($bucketAmount, $princMap, $cbeChangesArr, $studyMonths) as $ym => $gainLoss) {
                    $m[$ym]['ob_corridor_change_gain_loss'] = ($m[$ym]['ob_corridor_change_gain_loss'] ?? 0) + $gainLoss;
                    $m[$ym]['cf_ob_corridor_change']        = ($m[$ym]['cf_ob_corridor_change']        ?? 0) + $gainLoss;
                }
            }

            // ── OB Portfolio Loans Corridor Change: the bank loans that fund the opening portfolio are re-priced the
            // same way, loan outstanding at the start of the month × change ÷ 12 — more interest paid when the
            // corridor goes up. Vero charges it (Existing Portfolio Corridor Changes); FinVero did not.
            // Flows to: P&L funding cost and the bank payment of the month.
            $obLoansAmount = (float) ($obLiabsRaw['portfolio_loans_amount'] ?? 0);
            if ($obLoansAmount > 0) {
                $obLoansPrincMap = $toMap($obLiabsRaw['portfolio_loans_principal_schedule'] ?? []);
                foreach ($this->openingCorridorEffect($obLoansAmount, $obLoansPrincMap, $cbeChangesArr, $studyMonths) as $ym => $extraInterest) {
                    $m[$ym]['ob_portfolio_loan_corridor_change'] += $extraInterest;
                    $m[$ym]['bank_funding_cost']                 += $extraInterest;  // P&L
                    $m[$ym]['bank_funding_cash']                 += $extraInterest;  // CF cash outflow
                }
            }

            // LT Investment dividends → P&L other income as dedicated key
            foreach ($obLtInvest as $inv) {
                $divMap = $toMap($inv['dividends_schedule'] ?? []);
                foreach ($studyMonths as $ym) {
                    $divInc = (float) ($divMap[$ym] ?? 0);
                    if ($divInc > 0) {
                        $m[$ym]['ob_lt_invest_dividends'] += $divInc;  // named sub-line → feeds EBT directly
                    }
                }
            }
        }

        // Build per-stream per-month average funding_loans_pct from the rows table.
        $streamLoansPct = [];
        foreach ($streamRowsTables as $sk => $rowsTable) {
            if (!in_array($sk, $streams) || !$rowsTable) {
                $streamLoansPct[$sk] = array_fill(0, $totalMonths, 0.0);
                continue;
            }
            $pRows  = DB::table($rowsTable)->where('study_id', $studyId)->get();
            $sums   = array_fill(0, $totalMonths, 0.0);
            $counts = array_fill(0, $totalMonths, 0);
            foreach ($pRows as $pRow) {
                // Prefer funding_loans_pct if stored; fall back to deriving from funding_equity_pct.
                // funding_equity_pct is the authoritative column (always written on save).
                $loansArr  = json_decode($pRow->funding_loans_pct  ?? '[]', true) ?? [];
                $equityArr = json_decode($pRow->funding_equity_pct ?? '[]', true) ?? [];
                for ($i = 0; $i < $totalMonths; $i++) {
                    // Use loans_pct if present and non-zero; otherwise derive from equity_pct
                    if (isset($loansArr[$i]) && (float)$loansArr[$i] > 0) {
                        $val = (float) $loansArr[$i];
                    } elseif (isset($equityArr[$i])) {
                        $val = max(0.0, 100.0 - (float) $equityArr[$i]);
                    } else {
                        $val = 0.0;
                    }
                    if ($val > 0) { $sums[$i] += $val; $counts[$i]++; }
                }
            }
            $streamLoansPct[$sk] = [];
            for ($i = 0; $i < $totalMonths; $i++) {
                $streamLoansPct[$sk][$i] = $counts[$i] > 0
                    ? min(1.0, ($sums[$i] / $counts[$i]) / 100)
                    : 0.0;
            }
        }

        // Map stream key → results table
        $loanStreamTables = [
            'leasing'            => 'leasing_projection_results',
            'ijara_mortgage'     => 'ijara_projection_results',
            'direct_factoring'   => 'direct_factoring_projection_results',
            'reverse_factoring'  => 'reverse_factoring_projection_results',
            'portfolio_mortgage' => 'portfolio_mortgage_projection_results',
            'consumer_finance'   => 'consumer_finance_projection_results',
            'sukuk'              => 'sukuk_projection_results',
        ];

        // Per-stream column aliases
        $streamColumnMap = [
            'leasing'            => ['interest_col' => 'interest_income',         'bank_cost_col' => 'bank_funding_cost',    'oda_cost_col' => null],
            'ijara_mortgage'     => ['interest_col' => 'interest_income',         'bank_cost_col' => 'debt_funding_cost',    'oda_cost_col' => null],
            'direct_factoring'   => ['interest_col' => 'discount_fee_recognised', 'bank_cost_col' => 'bank_interest_expense','oda_cost_col' => 'oda_interest_expense'],
            'reverse_factoring'  => ['interest_col' => 'interest_income',         'bank_cost_col' => 'bank_funding_cost',    'oda_cost_col' => null],
            'portfolio_mortgage' => ['interest_col' => 'discount_fee_recognised', 'bank_cost_col' => 'bank_interest_expense','oda_cost_col' => null],
            'consumer_finance'   => ['interest_col' => 'interest_income',         'bank_cost_col' => 'bank_funding_cost',    'oda_cost_col' => 'oda_funding_cost'],
            // sukuk bought: the interest of the bank loan funding the purchase (round 3; NULL loan = calculated before, see below)
            'sukuk'              => ['interest_col' => 'distribution_income',     'bank_cost_col' => 'bank_funding_cost',    'oda_cost_col' => null],
        ];

        foreach ($loanStreamTables as $streamKey => $table) {
            if (!in_array($streamKey, $streams)) continue;

            $colMap  = $streamColumnMap[$streamKey];
            $intCol  = $colMap['interest_col'];
            $bankCol = $colMap['bank_cost_col'];
            $odaCol  = $colMap['oda_cost_col'];
            $sk      = $streamKey;

            // consumer_finance results are indexed by integer month (0-based),
            // all other streams use a date column.
            $isCF = ($sk === 'consumer_finance');

            $rows = DB::table($table)
                ->where('study_id', $studyId)
                ->orderBy($isCF ? 'month' : 'month')
                ->get();
            $sukukReceivable = 0.0;   // sukuk bought: distributions earned and not yet received (a running balance)

            foreach ($rows as $row) {
                if ($isCF) {
                    $idx = (int) ($row->month ?? 0);
                    $ym  = $studyMonths[$idx] ?? null;
                } else {
                    $ym = substr($row->month, 0, 7);
                }
                if (!$ym || !isset($m[$ym])) continue;

                $mi = array_search($ym, $studyMonths);
                if ($mi === false) continue;

                $intInc  = (float) ($row->{$intCol}            ?? 0);
                $admFee  = (float) ($row->admin_fee_income      ?? 0);
                $ecl     = (float) ($row->ecl_provision         ?? 0);
                $bkCost  = $bankCol ? (float) ($row->{$bankCol} ?? 0) : 0.0;
                $odaCost = $odaCol  ? (float) ($row->{$odaCol}  ?? 0) : 0.0;
                // Sukuk bought (round 3): its funding works in the statements. Results calculated before have no bank
                // loan behind their bank cost (it was shown on the page only), so it is not booked until Calculate.
                $sukukRound3 = $sk === 'sukuk' && ($row->carrying_value ?? null) !== null;
                if ($sk === 'sukuk' && ($row->bank_loan_drawn ?? null) === null) {
                    $bkCost = 0.0;
                }

                // For Direct Factoring: deferred_revenue column is repurposed as bank_cash_payment
                // (bridge: principal + all interest at maturity | ODA rows: nothing, the ODA statement pays the ODA).
                // This is the actual cash paid to bank — used for CF only, NOT for P&L.
                $dfBankCash = ($sk === 'direct_factoring')
                    ? (float) ($row->deferred_revenue ?? 0)
                    : 0.0;

                // Global aggregates
                $m[$ym]['interest_income']   += $intInc;
                $m[$ym]['admin_fee_income']  += $admFee;
                $m[$ym]['ecl_provision']     += $ecl;
                $m[$ym]["{$sk}_oda_funding_cost"] += $odaCost;

                // Per-stream P&L breakdowns
                $m[$ym]["{$sk}_interest_income"]   += $intInc;
                $m[$ym]["{$sk}_admin_fee_income"]  += $admFee;
                $m[$ym]["{$sk}_ecl_provision"]     += $ecl;

                // Accrued items
                // For DF bridge: accrued_expense = bkCost (monthly bank interest accrual → BS liability)
                // For PM: nothing — the discount earned is discount_fee_recognised and the bank cost its loan's interest.
                //   PM's accrued_revenue / accrued_expense held a revaluation of the open cheques when the corridor
                //   changed, which took the place of that month's discount income or bank interest (fix D1: not booked
                //   any more, like Vero). Results saved by an older Calculate may still carry it, so they are not read.
                // For other streams: accrued_expense comes from results table accrued_expense column
                $isPm            = ($sk === 'portfolio_mortgage');
                $accruedRevDelta = $isPm ? 0.0 : (float) ($row->accrued_revenue ?? 0);
                $accruedExpDelta = match (true) {
                    $sk === 'direct_factoring' => $bkCost,   // DF: bank_interest_expense = monthly accrual (P&L + BS liability)
                    $isPm                      => 0.0,
                    default                    => (float) ($row->accrued_expense ?? 0),
                };

                // ── P&L Interest Income (accrual basis) ──────────────────────────
                $plInterest = $accruedRevDelta > 0 ? $accruedRevDelta : $intInc;
                // sukuk bought below or above face: the discount is earned (the premium charged) over the tenor, as the
                // carrying value grows (falls) to the face value (round 3; it was not booked)
                if ($sukukRound3) {
                    $plInterest += (float) ($row->premium_amortisation ?? 0);
                }
                $m[$ym]['accrued_revenue']           += $plInterest;
                $m[$ym]["{$sk}_accrued_revenue"]     += $plInterest;

                // ── P&L Bank Funding Cost (accrual basis) ────────────────────────
                // For DF: bkCost = bank_interest_expense (monthly accrual) → plBankCost = bkCost ✅
                // For other streams: uses accruedExpDelta or bkCost as before
                $plBankCost = $accruedExpDelta > 0 ? $accruedExpDelta : $bkCost;
                $m[$ym]['bank_funding_cost']           += $plBankCost;
                $m[$ym]["{$sk}_bank_funding_cost"]     += $plBankCost;

                // ── CF: actual cash paid to bank ─────────────────────────────────
                // For DF:  dfBankCash = full bridge cash (principal + interest at maturity)
                // For PM:  bank_installment = monthly P+I installment (amortizing MTL)
                // For other streams: bkCost = monthly interest cash paid
                $pmBankInstallment = ($sk === 'portfolio_mortgage')
                    ? (float) ($row->bank_installment ?? 0)
                    : 0.0;
                if ($sk === 'direct_factoring') {
                    $m[$ym]['bank_funding_cash'] += $dfBankCash;
                } elseif ($sk === 'portfolio_mortgage') {
                    $m[$ym]['bank_funding_cash'] += $pmBankInstallment;
                } else {
                    $m[$ym]['bank_funding_cash'] += $bkCost;
                }

                // accrued_expense on the monthly array is purely for P&L (bank funding cost logic above).
                $m[$ym]['accrued_expense'] += $accruedExpDelta;

                // ── BS Accrued Revenue & Expense (asset) ─────────────────────
                // Leasing / Ijara / Reverse Factoring:
                // pre-computed running BS balances stored by controllers.
                // PM: none — the discount fee is a Deferred Revenue liability and the bank interest is paid every
                //     month (its bs_accrued_expense carried the corridor revaluation, not read any more — fix D1).
                if ($sk === 'leasing' || $sk === 'ijara_mortgage' || $sk === 'reverse_factoring') {
                    $m[$ym]['bs_accrued_revenue'] += (float) ($row->bs_accrued_revenue ?? 0);
                    $m[$ym]['bs_accrued_expense'] += (float) ($row->bs_accrued_expense ?? 0);
                }
                // Sukuk bought (round 3): the distribution is income every month and cash on its payment dates (it was
                // cash every month); in between it is a receivable. The custody fee is a cost of the month, paid then.
                if ($sk === 'sukuk') {
                    $sukukReceivable += (float) ($row->accrued_distribution ?? 0);
                    $m[$ym]['bs_accrued_revenue']  += $sukukReceivable;
                    $m[$ym]['sukuk_cash_received'] += (float) ($row->cash_received ?? 0);
                    $m[$ym]['sukuk_custody_fee']   += (float) ($row->custody_fee_cost ?? 0);
                }

                // ── BS Deferred Revenue (liability) — Direct Factoring + Portfolio Mortgage ──
                // Both DF and PM book a Deferred Revenue liability:
                //   DF:  bs_accrued_revenue column holds the running deferred revenue balance
                //   PM:  deferred_revenue column holds the running deferred revenue balance
                // It is NOT an asset — do NOT add it to bs_accrued_revenue.
                if ($sk === 'direct_factoring') {
                    $m[$ym]['bs_deferred_revenue'] += (float) ($row->bs_accrued_revenue ?? 0);
                    $m[$ym]['bs_accrued_expense']  += (float) ($row->bs_accrued_expense ?? 0);
                }
                if ($sk === 'portfolio_mortgage') {
                    $m[$ym]['bs_deferred_revenue']  += (float) ($row->deferred_revenue   ?? 0);
                    $m[$ym]['pm_bank_loan_closing'] += (float) ($row->bank_loan_closing  ?? 0);
                }

                // Portfolio totals
                // Sukuk bought keeps its own column names: new_investments (cash paid) and
                // principal_matured (face value returned at maturity).
                // Round 3: the cash paid is face × purchase price and the asset its amortised cost (calculated before: the
                // face value for both).
                $disbAmt     = ($sk === 'sukuk')
                    ? (float) ($row->cash_paid ?? $row->new_investments ?? 0)
                    : (float) ($row->new_disbursements ?? 0);
                $outstandAmt = (float) ($row->outstanding_portfolio ?? 0);
                // The sukuk page counts a tranche as outstanding during its last month too, but the face value
                // comes back in cash that same month — so at month end it is no longer held (as for every loan stream).
                if ($sk === 'sukuk') {
                    $outstandAmt = ($row->carrying_value ?? null) !== null
                        ? (float) $row->carrying_value
                        : max(0.0, $outstandAmt - (float) ($row->principal_matured ?? 0));
                }

                // For Direct Factoring and Portfolio Mortgage:
                //   BS portfolio grows by FACE VALUE (what the client owes),
                //   not net disbursement (cash sent out).
                //   The difference = deferred revenue (discount fee) — a LIABILITY.
                //   *_face_value_disbursed stored separately so CashFlowBuilder
                //   continues to use new_disbursements (net cash) for equity injection
                //   and CF disbursement lines — those must stay as net cash.
                //
                // Collection:
                //   DF:  face_value_collected (full face repaid by client at maturity)
                //   PM:  principal_collected column = face value collected at check maturity
                //   Others: principal_collected as normal
                $princCollected = ($sk === 'direct_factoring')
                    ? (float) ($row->face_value_collected ?? 0)
                    : (($sk === 'sukuk')
                        ? (float) ($row->principal_matured ?? 0)
                        : (float) ($row->principal_collected ?? 0));

                if ($sk === 'direct_factoring') {
                    $m[$ym]['df_face_value_disbursed'] += (float) ($row->new_face_value ?? 0);
                }
                if ($sk === 'portfolio_mortgage') {
                    $m[$ym]['pm_face_value_disbursed'] += (float) ($row->new_face_value ?? 0);
                }

                $m[$ym]['outstanding_portfolio'] += $outstandAmt;
                $m[$ym]['new_disbursements']     += $disbAmt;   // net cash — CF only
                // DF and PM face value collections are handled separately below.
                // Exclude both from global principal_collected to avoid over-reducing bs_portfolio.
                // BalanceSheetBuilder adjusts bs_portfolio for DF via df_face_value_disbursed
                // and for PM via pm_face_value_disbursed separately.
                if ($sk !== 'direct_factoring' && $sk !== 'portfolio_mortgage') {
                    $m[$ym]['principal_collected'] += $princCollected;
                }

                // Per-stream CF tracking — DF uses net disbursement (cash actually sent)
                $m[$ym]["{$sk}_new_disbursements"]     += $disbAmt;
                $m[$ym]["{$sk}_principal_collected"]   += $princCollected;
                $m[$ym]["{$sk}_outstanding_portfolio"] += $outstandAmt;

                // Bank loan received = new_disbursements × funding_loans_pct.
                // Direct Factoring and Consumer Finance save what the bank lent (new_disbursements_bank): only their
                // bank-funded rows borrow from the bank, the ODA-funded rows draw on the ODA (fix A2). Portfolio Mortgage
                // saves it too: the balance sheet carries the loan the last Calculate made (bank_loan_closing), so the cash
                // received must be that loan, not the bank share of the rows as they are now. Results calculated before
                // that column (NULL) keep the old rule until Calculate is pressed again.
                $loansPct = $streamLoansPct[$sk][$mi] ?? 0.0;
                $bankLent = in_array($sk, ['direct_factoring', 'consumer_finance', 'portfolio_mortgage'], true) ? ($row->new_disbursements_bank ?? null) : null;
                if ($bankLent !== null) {
                    if ((float) $bankLent > 0) {
                        $m[$ym]["{$sk}_bank_loan_received"] += round((float) $bankLent, 2);
                    }
                } elseif ($disbAmt > 0 && $loansPct > 0) {
                    $m[$ym]["{$sk}_bank_loan_received"] += round($disbAmt * $loansPct, 2);
                }
                // Sukuk bought (round 3, the user's decision): the bank lends its share of the price with the purchase
                // (repaid at maturity, below) and the ODA its share, drawn on the study's ODA like the other products'.
                if ($sk === 'sukuk') {
                    $m[$ym]['sukuk_bank_loan_received'] += (float) ($row->bank_loan_drawn ?? 0);
                    $m[$ym]['sukuk_oda_received']       += (float) ($row->oda_drawn ?? 0);
                }

                // ── ODA drawdown tracking (for ODA Statement) ─────────────────
                // Direct Factoring: new_disbursements_oda saved by DF controller
                if ($sk === 'direct_factoring') {
                    $odaDisbAmt = (float) ($row->new_disbursements_oda ?? 0);
                    if ($odaDisbAmt > 0) {
                        // same key as "{$sk}_oda_received" - add once only
                        $m[$ym]['direct_factoring_oda_received'] += $odaDisbAmt;
                    }
                    // ODA repayment ≈ principal_collected × oda_share
                    $totalDisbThisMonth = $disbAmt;
                    $odaShare = ($totalDisbThisMonth > 0 && $odaDisbAmt > 0)
                        ? ($odaDisbAmt / $totalDisbThisMonth)
                        : 0.0;
                    $princColl = (float) ($row->principal_collected ?? 0);
                    if ($princColl > 0 && $odaShare > 0) {
                        $m[$ym]['direct_factoring_oda_repaid'] += round($princColl * $odaShare, 2);
                    }
                }

                // Consumer Finance: new_disbursements_oda saved after patch
                if ($sk === 'consumer_finance') {
                    $cfOdaDisb = (float) ($row->new_disbursements_oda ?? 0);
                    if ($cfOdaDisb > 0) {
                        // same key as "{$sk}_oda_received" - add once only
                        $m[$ym]['consumer_finance_oda_received'] += $cfOdaDisb;
                    }
                    // ODA repayment ≈ principal_collected × oda share
                    $cfOdaShare = ($disbAmt > 0 && $cfOdaDisb > 0) ? ($cfOdaDisb / $disbAmt) : 0.0;
                    $cfPrinc = (float) ($row->principal_collected ?? 0);
                    if ($cfPrinc > 0 && $cfOdaShare > 0) {
                        $m[$ym]['consumer_finance_oda_repaid'] += round($cfPrinc * $cfOdaShare, 2);
                    }
                }

                // Bank principal repayment = principal_collected × funding_loans_pct
                // For Direct Factoring (bridge): repayment = bank_principal_repaid (at maturity only)
                //   Written to df_bank_principal_repaid (BS-only key) — NOT to bank_funding_repayment.
                //   Reason: bank_funding_cash for DF already includes principal + interest (full cash).
                //   Adding bank_principal_repaid to bank_funding_repayment would double-count principal in CF.
                //   BalanceSheetBuilder reads df_bank_principal_repaid to reduce bs_portfolio_loans.
                // For Portfolio Mortgage: same pattern as DF.
                //   bank_principal_repaid = netDisb × loansPct at check maturity.
                //   Written to pm_bank_principal_repaid — NOT to bank_funding_repayment.
                //   CF outflow is already captured in bank_funding_cash (bank_interest_expense is cash).
                //   BalanceSheetBuilder reads pm_bank_principal_repaid to reduce bs_portfolio_loans.
                // For all other streams: principal_collected × loansPct goes to bank_funding_repayment (CF use).
                if ($sk === 'direct_factoring') {
                    $dfPrincipalRepaid = (float) ($row->bank_principal_repaid ?? 0);
                    if ($dfPrincipalRepaid > 0) {
                        $m[$ym]['df_bank_principal_repaid'] += $dfPrincipalRepaid;
                    }
                } elseif ($sk === 'portfolio_mortgage') {
                    $pmPrincipalRepaid = (float) ($row->bank_principal_repaid ?? 0);
                    if ($pmPrincipalRepaid > 0) {
                        $m[$ym]['pm_bank_principal_repaid'] += $pmPrincipalRepaid;
                    }
                } elseif (in_array($sk, ['leasing', 'ijara_mortgage', 'reverse_factoring', 'consumer_finance', 'micro_finance', 'sukuk'], true) && ($row->bank_principal_repaid ?? null) !== null) {
                    // Leasing: the principal repaid to the bank comes from the bank loan schedule itself
                    // (the schedule that also gives the bank interest), not from the client's principal.
                    // Reverse factoring too since fix RF2 (NULL = calculated before: the old rule below).
                    $m[$ym]['bank_funding_repayment'] += (float) $row->bank_principal_repaid;
                    // Interest the bank did not collect during a capitalised grace is added to the bank loan.
                    $m[$ym]['bank_funding_capitalised'] += (float) ($row->bank_interest_capitalised ?? 0);
                } else {
                    $princCollected = (float) ($row->principal_collected ?? 0);
                    if ($princCollected > 0 && $loansPct > 0) {
                        $m[$ym]['bank_funding_repayment'] += round($princCollected * $loansPct, 2);
                    }
                }
            }
        }

        // ── Microfinance (different schema — uses month_index) ─────────
        if (in_array('micro_finance', $streams)) {
            $mfConfig = DB::table('microfinance_funding_configs')
                ->where('study_id', $studyId)
                ->first();
            $mfMtlPct = $mfConfig
                ? (json_decode($mfConfig->mtl_loans_pct ?? '[]', true) ?? [])
                : array_fill(0, $totalMonths, 80);

            $rows = DB::table('microfinance_projection_results')
                ->where('study_id', $studyId)
                ->orderBy('month_index')
                ->get();

            foreach ($rows as $row) {
                $idx = (int) ($row->month_index ?? 0);   // month_index is 0-based (stored by calculate() as $mi = 0..N-1)
                $ym  = $studyMonths[$idx] ?? null;
                if (!$ym || !isset($m[$ym])) continue;

                $intInc   = (float) ($row->interest_income   ?? 0);
                $admFee   = (float) ($row->admin_fee_income  ?? 0);
                $setupFee = (float) ($row->setup_fee_income  ?? 0);
                $ecl      = (float) ($row->ecl_provision     ?? 0);
                $bkCost   = (float) ($row->bank_funding_cost ?? 0);
                $disbAmt  = (float) ($row->new_disbursements ?? 0);

                // Global aggregates (ODA interest excluded here — computed in ODA Statement)
                $m[$ym]['interest_income']       += $intInc;
                $m[$ym]['admin_fee_income']      += $admFee;

                // Setup fees — separate P&L revenue row (never merged into admin_fee_income)
                if ($setupFee != 0) {
                    $m[$ym]['micro_finance_setup_fee_income'] = ($m[$ym]['micro_finance_setup_fee_income'] ?? 0) + $setupFee;
                    $m[$ym]['cf_micro_finance_setup_fee']     = ($m[$ym]['cf_micro_finance_setup_fee']     ?? 0) + $setupFee;
                }
                $m[$ym]['ecl_provision']         += $ecl;
                $m[$ym]['bank_funding_cost']     += $bkCost;

                // Microfinance is monthly-paying — accrued_revenue = interest_income (no separate accrual column)
                // Must be set so the Income Statement's Interest / Discount Income row shows MF revenue.
                $m[$ym]['accrued_revenue']                  += $intInc;
                $m[$ym]['micro_finance_accrued_revenue']    += $intInc;

                // CF: bank funding cash paid = bkCost (monthly interest, same as payment streams)
                $m[$ym]['bank_funding_cash']     += $bkCost;

                // store stream-level ODA cost for breakdown display only
                $m[$ym]['micro_finance_oda_funding_cost'] += (float) ($row->oda_funding_cost ?? 0);
                $m[$ym]['outstanding_portfolio'] += (float) ($row->outstanding_portfolio ?? 0);
                $m[$ym]['new_disbursements']     += $disbAmt;
                $m[$ym]['principal_collected']   += (float) ($row->principal_collected   ?? 0);

                // Per-stream breakdowns
                $m[$ym]['micro_finance_interest_income']     += $intInc;
                $m[$ym]['micro_finance_admin_fee_income']    += $admFee;
                $m[$ym]['micro_finance_ecl_provision']       += $ecl;
                $m[$ym]['micro_finance_bank_funding_cost']   += $bkCost;
                $m[$ym]['micro_finance_new_disbursements']   += $disbAmt;
                $m[$ym]['micro_finance_principal_collected'] += (float) ($row->principal_collected ?? 0);
                $m[$ym]['micro_finance_outstanding_portfolio'] += (float) ($row->outstanding_portfolio ?? 0);

                // Bank loan received = new_disbursements × mtl_loans_pct
                $loansPct = min(1.0, (float) ($mfMtlPct[$idx] ?? 80) / 100);
                $mfPrinc  = (float) ($row->principal_collected ?? 0);
                if (($row->bank_principal_repaid ?? null) !== null) {
                    // Calculated with the bank loan itself: only bank-funded products borrow from the bank, and the
                    // principal repaid is the principal of the bank loan schedule (CBE + margin), not a share of the client's.
                    $bankRecv = (float) ($row->new_disbursements_bank ?? 0);
                    if ($bankRecv > 0) {
                        $m[$ym]['micro_finance_bank_loan_received'] += round($bankRecv, 2);
                    }
                    $m[$ym]['bank_funding_repayment'] += (float) $row->bank_principal_repaid;
                } else {
                    // Calculated before this change: the old rule (disbursement and principal x funding %)
                    if ($disbAmt > 0 && $loansPct > 0) {
                        $m[$ym]['micro_finance_bank_loan_received'] += round($disbAmt * $loansPct, 2);
                    }
                    if ($mfPrinc > 0 && $loansPct > 0) {
                        $m[$ym]['bank_funding_repayment'] += round($mfPrinc * $loansPct, 2);
                    }
                }

                // ── ODA drawdown tracking ─────────────────────────────────────
                $mfOdaDisb = (float) ($row->new_disbursements_oda ?? 0);
                if ($mfOdaDisb > 0) {
                    $m[$ym]['micro_finance_oda_received']    += $mfOdaDisb;
                    $m[$ym]['micro_finance_oda_received_cf'] += $mfOdaDisb;
                }
                // ODA repayment ≈ principal_collected × oda share
                $mfOdaShare = ($disbAmt > 0 && $mfOdaDisb > 0) ? ($mfOdaDisb / $disbAmt) : 0.0;
                if ($mfPrinc > 0 && $mfOdaShare > 0) {
                    $m[$ym]['micro_finance_oda_repaid'] += round($mfPrinc * $mfOdaShare, 2);
                }

                // ── Manpower — branch staff salaries ─────────────────────────
                // manpower_cost is the gross total; manpower_cc_breakdown JSON carries the
                // per-cost-center split computed by calculate() using manpower_titles settings.
                // Split gross back into net / salary-tax / social-ins so BS payables and
                // CF payments populate correctly — same pattern as HQ manpower (step 3).
                $mfManpower  = (float) ($row->manpower_cost ?? 0);
                $mfBreakdown = json_decode($row->manpower_cc_breakdown ?? '{}', true) ?? [];
                if ($mfManpower > 0) {
                    // Tax and social insurance are deducted from the gross (SalaryGrossUp), the rest is the net:
                    // gross 14,285.71, tax 20%, social insurance 10% → 2,857.14 + 1,428.57, net 10,000.
                    $mfSalTaxPct = (float) ($ga['salary_tax_rate']      ?? 0) / 100;
                    $mfSocInsPct = (float) ($ga['social_insurance_rate'] ?? 0) / 100;
                    $mfSalTax    = $mfManpower * $mfSalTaxPct;
                    $mfSocIns    = $mfManpower * $mfSocInsPct;
                    $mfNet       = $mfManpower - $mfSalTax - $mfSocIns;

                    $m[$ym]['manpower_gross_cost']  += $mfManpower;
                    $m[$ym]['manpower_net_salary']  += $mfNet;
                    $m[$ym]['manpower_salary_tax']  += $mfSalTax;
                    $m[$ym]['manpower_social_ins']  += $mfSocIns;

                    // Distribute into correct cost-center keys for income statement
                    if (!empty($mfBreakdown)) {
                        foreach ($mfBreakdown as $ccBrKey => $amt) {
                            $m[$ym][$ccBrKey] = ($m[$ym][$ccBrKey] ?? 0) + (float) $amt;
                        }
                    } else {
                        // Fallback for rows calculated before the breakdown column existed
                        $m[$ym]['manpower_cc_cost_of_service'] = ($m[$ym]['manpower_cc_cost_of_service'] ?? 0) + $mfManpower;
                    }
                }
            }
        }

        // ── Securitization overlays ────────────────────────────────────
        if (in_array('securitization', $streams)) {
            $secRows = DB::table('securitization_results')
                ->where('study_id', $studyId)
                ->get();

            foreach ($secRows as $secRow) {
                $secYm = substr($secRow->securitization_date ?? '', 0, 7);
                if (isset($m[$secYm])) {
                    $m[$secYm]['securitization_profit_loss']      += (float) ($secRow->profit_or_loss        ?? 0);
                    $m[$secYm]['securitization_expense']          += (float) ($secRow->securitization_expense ?? 0);
                    $m[$secYm]['settlement_expense']              += (float) ($secRow->settlement_expense     ?? 0);
                    // CF keys — NPV proceeds (inflow), MTL early settlement fee (outflow),
                    // MTL early settlement principal repaid to bank (outflow), securitization expense (outflow)
                    $m[$secYm]['cf_securitization_npv']           += (float) ($secRow->net_present_value      ?? 0);
                    $m[$secYm]['cf_securitization_settlement']    += (float) ($secRow->settlement_expense     ?? 0);
                    $m[$secYm]['cf_securitization_mtl_principal'] += (float) ($secRow->bank_facility_balance_at_sec ?? 0);
                    $m[$secYm]['cf_securitization_expense']       += (float) ($secRow->securitization_expense ?? 0);
                }

                $collMonthly = json_decode($secRow->collection_revenue_monthly ?? '{}', true) ?? [];
                foreach ($collMonthly as $colYm => $colAmt) {
                    if (isset($m[$colYm])) {
                        $m[$colYm]['collection_revenue'] += (float) $colAmt;
                    }
                }
            }

            // ── Subtract securitized cohort's exact figures from the stream totals ──
            //
            // securitization_results.cohort_monthly_data contains the EXACT per-month
            // P&L and B/S contribution of the securitized row(s) — computed by
            // SecuritizationCalculator by re-running LoanEngine on those rows only.
            //
            // We subtract these exact values from $m from secYm onward.
            // No ratios, no approximations. Works correctly when multiple rows
            // disburse in the same month (they are all summed in cohort_monthly_data).
            // ── Credit-loss reserve of each securitized stream BEFORE any sale ─────────
            // Needed so that every sold cohort takes ITS OWN share of the reserve, whatever the order
            // of the entries and however many entries the stream has:
            //   reserve held by the stream in month m  = running total of its monthly ECL charges
            //   reserve of a sold cohort in month m    = that reserve × (cohort outstanding ÷ stream outstanding)
            $origEclReserve = [];   // [stream][ym] => reserve held by the whole stream
            $origEclOutst   = [];   // [stream][ym] => outstanding portfolio of the whole stream
            foreach ($secRows as $snapRow) {
                $snapStream = $snapRow->revenue_stream ?? null;
                if (!$snapStream || isset($origEclReserve[$snapStream])) continue;
                $running = 0.0;
                foreach ($studyMonths as $snapYm) {
                    $running += (float) ($m[$snapYm]["{$snapStream}_ecl_provision"] ?? 0);
                    $origEclReserve[$snapStream][$snapYm] = $running;
                    $origEclOutst[$snapStream][$snapYm]   = (float) ($m[$snapYm]["{$snapStream}_outstanding_portfolio"] ?? 0);
                }
            }

            foreach ($secRows as $secRow) {
                $secStream = $secRow->revenue_stream ?? null;
                $secYm     = substr($secRow->securitization_date ?? '', 0, 7);
                if (!$secStream || !$secYm) continue;

                $cohortData = json_decode($secRow->cohort_monthly_data ?? '{}', true) ?? [];
                if (empty($cohortData)) continue;

                $intKey    = "{$secStream}_interest_income";
                $acrKey    = "{$secStream}_accrued_revenue";
                $princKey  = "{$secStream}_principal_collected";
                $bkCostKey = "{$secStream}_bank_funding_cost";
                $eclKey    = "{$secStream}_ecl_provision";

                // Reserve of the sold cohort in a given month (see the snapshot above).
                $cohortEclAt = function (string $eclYm) use ($origEclReserve, $origEclOutst, $secStream, $cohortData): float {
                    $streamOutst = (float) ($origEclOutst[$secStream][$eclYm] ?? 0);
                    if ($streamOutst <= 0) return 0.0;
                    $cohortOutst = (float) ($cohortData[$eclYm]['outstanding'] ?? 0);
                    return (float) ($origEclReserve[$secStream][$eclYm] ?? 0) * min(1.0, $cohortOutst / $streamOutst);
                };

                // ECL release in the sale month = the whole reserve of the sold cohort at that month.
                $cohortEclRelease = round($cohortEclAt($secYm), 4);
                $cohortEclPrev    = 0.0;   // cohort reserve of the previous month (for the months after the sale)

                // ── BS Accrued Revenue / Expense running balance for this cohort ──
                // For quarterly/semi-annual schedules, the cohort builds up a BS accrued
                // revenue asset (and bank accrued expense liability) during accrual months.
                // cohort_monthly_data does not store these BS stock values directly, but
                // we can reconstruct them: accumulate the monthly slice, reset to 0 on the
                // payment month (when interest_income > 0 = cash collected).
                // After the securitization month the cohort leaves the books entirely, so
                // both balances are forced to 0 — the remainder is removed in secYm.
                // For monthly schedules these stay 0 throughout (no accrual builds up).
                // BS accrual: only secYm is adjusted — see block below.

                foreach ($studyMonths as $idx => $ym) {
                    if ($ym < $secYm) continue;

                    // Credit-loss reserve of the sold cohort.
                    //  · sale month : the normal charge stays (it includes the cohort's change this month) and the
                    //                 cohort's whole reserve is released once (below).
                    //  · later months: the stream's charge falls by the change of the cohort's reserve, so the
                    //                 reserve left is always the stream's reserve minus the cohort's reserve.
                    $cohortEclNow = $cohortEclAt($ym);
                    if ($ym !== $secYm) {
                        $cEclChange = round($cohortEclNow - $cohortEclPrev, 4);
                        $m[$ym][$eclKey]         = ($m[$ym][$eclKey]         ?? 0) - $cEclChange;
                        $m[$ym]['ecl_provision'] = ($m[$ym]['ecl_provision'] ?? 0) - $cEclChange;
                    }
                    $cohortEclPrev = $cohortEclNow;

                    if (!isset($cohortData[$ym])) continue;

                    $mi = $idx;

                    $cInt      = (float) ($cohortData[$ym]['interest_income']       ?? 0);
                    $cAcr      = (float) ($cohortData[$ym]['accrued_revenue']       ?? 0);
                    $cPrinc    = (float) ($cohortData[$ym]['principal_collected']   ?? 0);
                    $cBkCst    = (float) ($cohortData[$ym]['bank_funding_cost']     ?? 0); // P&L slice
                    $cBkCash   = (float) ($cohortData[$ym]['bank_funding_cost_cash'] ?? $cBkCst); // CF cash (falls back to P&L slice for monthly — they are equal)
                    // A cohort sold in the month it is lent is still lent that month, as Vero (the user's decision
                    // 2026-12-02): its disbursement stays. (Sold before the month it is lent: unchanged.)
                    $cDisb     = $ym === $secYm ? 0.0 : (float) ($cohortData[$ym]['new_disbursements'] ?? 0);

                    $cohortOutst = (float) ($cohortData[$ym]['outstanding'] ?? 0);

                    // Subtract from per-stream keys
                    $m[$ym][$intKey]    = max(0.0, ($m[$ym][$intKey]    ?? 0) - $cInt);
                    $m[$ym][$acrKey]    = max(0.0, ($m[$ym][$acrKey]    ?? 0) - $cAcr);
                    $m[$ym][$princKey]  = max(0.0, ($m[$ym][$princKey]  ?? 0) - $cPrinc);
                    $m[$ym][$bkCostKey] = max(0.0, ($m[$ym][$bkCostKey] ?? 0) - $cBkCst);

                    $disbKey  = "{$secStream}_new_disbursements";
                    $outstKey = "{$secStream}_outstanding_portfolio";
                    $m[$ym][$disbKey]               = max(0.0, ($m[$ym][$disbKey]               ?? 0) - $cDisb);
                    $m[$ym][$outstKey]              = max(0.0, ($m[$ym][$outstKey]              ?? 0) - $cohortOutst);
                    $m[$ym]['new_disbursements']     = max(0.0, ($m[$ym]['new_disbursements']     ?? 0) - $cDisb);
                    $m[$ym]['outstanding_portfolio'] = max(0.0, ($m[$ym]['outstanding_portfolio'] ?? 0) - $cohortOutst);

                    // Subtract from global aggregates
                    $m[$ym]['interest_income']    = max(0.0, ($m[$ym]['interest_income']     ?? 0) - $cInt);
                    $m[$ym]['accrued_revenue']     = max(0.0, ($m[$ym]['accrued_revenue']     ?? 0) - $cAcr);
                    $m[$ym]['principal_collected'] = max(0.0, ($m[$ym]['principal_collected'] ?? 0) - $cPrinc);
                    $m[$ym]['bank_funding_cost']   = max(0.0, ($m[$ym]['bank_funding_cost']   ?? 0) - $cBkCst);

                    // ECL release in securitization month.
                    // Stored ONLY in ecl_release_securitization — NOT subtracted from ecl_provision.
                    // BalanceSheetBuilder: prevReserve + ecl_provision − ecl_release_securitization.
                    // Subtracting from ecl_provision as well would double-apply the release to bs_ecl_reserve.
                    // P&L credit is handled in gross_profit which adds ecl_release_securitization back.
                    if ($ym === $secYm) {
                        $m[$ym]['ecl_release_securitization'] += $cohortEclRelease;
                    }

                    // bank_funding_repayment: subtract cohort's principal × loansPct
                    if ($secStream !== 'direct_factoring' && $secStream !== 'portfolio_mortgage') {
                        $loansPctForStream = (float) ($streamLoansPct[$secStream][$mi] ?? 0);
                        // Leasing repays the bank along the bank loan schedule: remove exactly what that cohort's
                        // bank loan would have repaid. Other streams keep the rule principal × funding %.
                        $cohortRepay = (in_array($secStream, ['leasing', 'ijara_mortgage', 'consumer_finance', 'micro_finance'], true) && isset($cohortData[$ym]['bank_principal_repaid']))
                            ? round((float) $cohortData[$ym]['bank_principal_repaid'], 2)
                            : round($cPrinc * $loansPctForStream, 2);
                        $m[$ym]['bank_funding_repayment'] = max(0.0,
                            ($m[$ym]['bank_funding_repayment'] ?? 0) - $cohortRepay
                        );
                        // Capitalised grace of the sold cohort's bank loan stops being added to the bank loan.
                        if (in_array($secStream, ['leasing', 'ijara_mortgage', 'consumer_finance', 'micro_finance'], true) && isset($cohortData[$ym]['bank_interest_capitalised'])) {
                            $m[$ym]['bank_funding_capitalised'] = max(0.0,
                                ($m[$ym]['bank_funding_capitalised'] ?? 0) - (float) $cohortData[$ym]['bank_interest_capitalised']
                            );
                        }
                    }

                    // bank_funding_cash: subtract cohort's actual bank cash payment this month.
                    // For monthly schedules: cBkCash == cBkCst (same value, fallback ensures this).
                    // For quarterly/semi-annual: cBkCash = 0 on accrual months, full period on payment month.
                    $m[$ym]['bank_funding_cash'] = max(0.0,
                        ($m[$ym]['bank_funding_cash'] ?? 0) - $cBkCash
                    );

                    // ── BS Accrued Revenue / Expense ──────────────────────────────────
                    // Subtract the cohort's BS accrual stock for ALL months from secYm onward.
                    //
                    // Why: the stream's _projection_results table has bs_accrued_revenue written
                    // for ALL loans combined (Jan cohort + Feb + Mar...). After securitization the
                    // Jan cohort leaves the books — its contribution to the BS stock must be removed
                    // every month from secYm onward, not just in secYm.
                    //
                    // cohort_monthly_data now stores bs_accrued_revenue / bs_accrued_expense for
                    // ALL months (SecuritizationCalculator no longer suppresses post-secDate writes),
                    // so we can directly subtract the cohort's stock value for each month.
                    //
                    // Note: for monthly schedules bsRevRunning resets to 0 on every payment month,
                    // so cohortData[ym]['bs_accrued_revenue'] is 0 for those months — no harm done.
                    $m[$ym]['bs_accrued_revenue'] = max(0.0,
                        ($m[$ym]['bs_accrued_revenue'] ?? 0)
                        - (float) ($cohortData[$ym]['bs_accrued_revenue'] ?? 0)
                    );
                    $m[$ym]['bs_accrued_expense'] = max(0.0,
                        ($m[$ym]['bs_accrued_expense'] ?? 0)
                        - (float) ($cohortData[$ym]['bs_accrued_expense'] ?? 0)
                    );
                }
            }
        }

        // ── Sukuk Issuance (liability stream) ─────────────────────────
        // This is the OPPOSITE of sukuk purchase:
        //   P&L:  net_financing_cost    → a COST (reduces EBT as "Other Items")
        //   B/S:  outstanding_liability → LIABILITY (bs_sukuk_liability)
        //         accrued_distribution  → LIABILITY (bs_accrued_sukuk_dist)
        //   CF:   proceeds_received     → Financing INFLOW
        //         distribution_paid     → Financing OUTFLOW (stored positive in DB, negated in CF)
        //         principal_repaid      → Financing OUTFLOW
        //         issuance_cost_cash    → Financing OUTFLOW
        if (in_array('sukuk', $streams)) {
            $issuanceRows = DB::table('sukuk_issuance_projection_results')
                ->where('study_id', $studyId)
                ->orderBy('month')
                ->get();

            foreach ($issuanceRows as $row) {
                $ym = substr($row->month, 0, 7);
                if (!$ym || !isset($m[$ym])) continue;

                // P&L — financing cost (sits in Other Items, reduces EBT)
                $m[$ym]['sukuk_issuance_net_financing_cost'] += (float) ($row->net_financing_cost ?? 0);

                // B/S — liabilities
                // at amortised cost: the face value less the discount not yet amortised (round 3; calculated before: the face value)
                $m[$ym]['bs_sukuk_liability']    = (float) ($row->carrying_liability ?? $row->outstanding_liability ?? 0);
                $m[$ym]['bs_accrued_sukuk_dist'] = (float) ($row->accrued_distribution  ?? 0);

                // CF — financing section (stored positive in DB; CashFlowBuilder will negate outflows)
                $m[$ym]['cf_sukuk_proceeds_received']  += (float) ($row->proceeds_received  ?? 0);
                $m[$ym]['cf_sukuk_distribution_paid']  += (float) ($row->distribution_paid  ?? 0);
                $m[$ym]['cf_sukuk_principal_repaid']   += (float) ($row->principal_repaid   ?? 0);
                $m[$ym]['cf_sukuk_issuance_cost_cash'] += (float) ($row->issuance_cost_cash ?? 0);
            }
        }

        // ── 2. TOTAL REVENUE ──────────────────────────────────────────
        // NOTE: surplus_cash_interest_income is NOT included here —
        //       it is an Other Item added directly into EBT (below EBIT).
        // NOTE: securitization_profit_loss is NOT included here —
        //       it is a below-EBIT item added directly into EBT (line ~512).
        //       Including it here would double-count it in gross_profit and EBITDA.
        foreach ($studyMonths as $ym) {
            // Securitization Gain/(Loss) is recognised as Revenue.
            // Securitization Expense and MTL Early Settlement Exp. are Cost of Service.
            $m[$ym]['total_revenue'] = $m[$ym]['accrued_revenue']
                + $m[$ym]['admin_fee_income']
                + $m[$ym]['collection_revenue']
                + ($m[$ym]['securitization_profit_loss']     ?? 0)
                + ($m[$ym]['ob_corridor_change_gain_loss']   ?? 0)
                + ($m[$ym]['micro_finance_setup_fee_income'] ?? 0);
        }

        // ── 3. MANPOWER RESULTS ───────────────────────────────────────
        $deptCostCenters = DB::table('manpower_departments')
            ->where('company_id', $study->company_id)
            ->get()
            ->keyBy('department_name')
            ->map(fn($d) => $d->cost_center ?? 'Administration & General');

        $manpowerRows = DB::table('manpower_projection_results')
            ->where('study_id', $studyId)
            ->orderBy('month')
            ->get();

        foreach ($manpowerRows as $row) {
            $ym = isset($row->month)
                ? substr($row->month, 0, 7)
                : ($studyMonths[((int) ($row->month_index ?? 1)) - 1] ?? null);
            if (!$ym || !isset($m[$ym])) continue;

            $m[$ym]['manpower_net_salary']  += (float) ($row->net_salary_cost      ?? 0);
            $m[$ym]['manpower_salary_tax']  += (float) ($row->salary_taxes_expense ?? 0);
            $m[$ym]['manpower_social_ins']  += (float) ($row->social_ins_expense   ?? 0);
            $m[$ym]['manpower_gross_cost']  += (float) ($row->gross_salary_cost    ?? 0);
            $m[$ym]['salary_tax_payable']   += (float) ($row->salary_taxes_payable ?? 0);
            $m[$ym]['social_ins_payable']   += (float) ($row->social_ins_payable   ?? 0);

            $breakdown = json_decode($row->department_breakdown ?? '{}', true) ?? [];
            foreach ($breakdown as $deptName => $cols) {
                $cc    = $deptCostCenters->get($deptName, 'Administration & General');
                $gross = (float) ($cols['gross'] ?? 0);
                $key   = 'manpower_cc_' . $this->ccKey($cc);
                $m[$ym][$key] = ($m[$ym][$key] ?? 0) + $gross;
            }
        }

        // ── 4. EXPENSES ───────────────────────────────────────────────
        $expensesData = json_decode($study->expenses_data ?? '[]', true) ?? [];
        $expenseLines = (new ExpensesAggregator())->apply($m, $expensesData, $studyMonths, $study);

        // ── 4b. MICROFINANCE BRANCH EXPENSES ──────────────────────────
        // Reads microfinance_branch_expense_results (written by MF calculate()).
        // Returns per-item metadata merged into $expenseLines so Vue renders
        // each MF branch expense as its own named row — no Vue changes needed.
        if (in_array('micro_finance', $streams)) {
            $mfExpenseLines = (new MicrofinanceExpensesAggregator())->apply($m, $studyId, $studyMonths);
            if (!empty($mfExpenseLines)) {
                $expenseLines = array_merge($expenseLines, $mfExpenseLines);
            }
        }

        // ── 4c. CROSS-SET DUPLICATE LABEL MERGE ───────────────────────
        // After combining study-level expenses (expense_N keys) and MF branch
        // expenses (mf_expense_N keys), merge any rows that share the same label
        // so they appear as one line in the Income Statement and Cash Flow.
        // Works with any key pattern — does not assume "expense_" prefix.
        $labelToFirstLine = [];

        foreach ($expenseLines as $line) {
            $label = $line['label'];
            if (!isset($labelToFirstLine[$label])) {
                $labelToFirstLine[$label] = $line;
            } else {
                // Duplicate — merge its monthly values into the first line's keys
                $firstLine = $labelToFirstLine[$label];
                // A first line with no balance of its own (paid in cash) takes the duplicate's balance sub-line, whose
                // values stay under its key. They used to go to an empty key: Other Debtors / Creditors showed the
                // balance with no sub-line under it.
                foreach (['bs_deb_key', 'bs_cred_key'] as $bsKey) {
                    if (empty($firstLine[$bsKey]) && !empty($line[$bsKey])) {
                        $firstLine[$bsKey] = $line[$bsKey];
                        $line[$bsKey]      = null;
                    }
                }
                $labelToFirstLine[$label] = $firstLine;
                foreach ($studyMonths as $ym) {
                    // P&L
                    if (isset($m[$ym][$line['key']])) {
                        $m[$ym][$firstLine['key']] = ($m[$ym][$firstLine['key']] ?? 0) + $m[$ym][$line['key']];
                        unset($m[$ym][$line['key']]);
                    }
                    // CF
                    if (isset($m[$ym][$line['cf_key']])) {
                        $m[$ym][$firstLine['cf_key']] = ($m[$ym][$firstLine['cf_key']] ?? 0) + $m[$ym][$line['cf_key']];
                        unset($m[$ym][$line['cf_key']]);
                    }
                    // BS debtor
                    if ($line['bs_deb_key'] && isset($m[$ym][$line['bs_deb_key']])) {
                        $m[$ym][$firstLine['bs_deb_key']] = ($m[$ym][$firstLine['bs_deb_key']] ?? 0) + $m[$ym][$line['bs_deb_key']];
                        unset($m[$ym][$line['bs_deb_key']]);
                    }
                    // BS creditor
                    if ($line['bs_cred_key'] && isset($m[$ym][$line['bs_cred_key']])) {
                        $m[$ym][$firstLine['bs_cred_key']] = ($m[$ym][$firstLine['bs_cred_key']] ?? 0) + $m[$ym][$line['bs_cred_key']];
                        unset($m[$ym][$line['bs_cred_key']]);
                    }
                }
            }
        }

        // Keep only the first line per label (in the order they came), with the balance sub-lines it took
        $expenseLines = array_values($labelToFirstLine);

        // ── 5. DEPRECIATION ───────────────────────────────────────────
        (new DepreciationAggregator())->apply($m, $study, $studyMonths);

        // ── 6. TOTAL COSTS & P&L ──────────────────────────────────────
        // NOTE: oda_funding_cost on each month is intentionally LEFT AS ZERO here.
        // The real ODA interest is computed in CashFlowBuilder (ODA Statement pass)
        // and written back into $m[$ym]['oda_funding_cost'] before P&L is finalised.
        // We therefore run the P&L *after* CashFlowBuilder.

        // ── 7. BALANCE SHEET ──────────────────────────────────────────
        // (runs before P&L finalisation — BS builder reads net_profit which
        //  will be corrected after ODA interest is known. We call BS *after* CF.)

        // ── 8. CASH FLOW + ODA STATEMENT ─────────────────────────────
        // CashFlowBuilder runs first: it calculates the ODA Statement, writes
        // oda_funding_cost back into $m, then P&L is finalised, then BS runs.
        // ── SETTLEMENT LOOP: cash flow → P&L → tax → distributions, repeated until stable ──────────
        // The tax of year Y and the profit distributions of year Y are PAID in April of year Y+1.
        // But they are only known AFTER the P&L, and the P&L depends on cash (interest on surplus
        // cash, overdraft cost), which depends on those payments. So each pass feeds the April
        // payments found by the previous pass back into the cash flow, until they stop changing
        // (normally 2 passes; studies with no tax and no distribution need only 1).
        $baseM       = $m;       // everything calculated so far, before the cash flow
        $injected    = [];       // April payments fed into the cash flow: [ym => [key => amount]]
        $maxPasses   = 8;
        for ($pass = 1; $pass <= $maxPasses; $pass++) {
            $m = $baseM;
            foreach ($injected as $injYm => $injValues) {
                foreach ($injValues as $injKey => $injAmount) {
                    $m[$injYm][$injKey] = $injAmount;
                }
            }

            (new CashFlowBuilder())->build($m, $study, $studyMonths, $expenseLines, $ga);

            // ── 6 (deferred). TOTAL COSTS & P&L ─────────────────────────
            // Now oda_funding_cost is correct (set by CashFlowBuilder ODA pass).
            foreach ($studyMonths as $ym) {
                $m[$ym]['total_funding_cost'] = $m[$ym]['bank_funding_cost']
                    + $m[$ym]['oda_funding_cost'];

                $cosManpower = $m[$ym]['manpower_cc_cost_of_service'] ?? 0;

                // Securitization Expense and MTL Early Settlement Exp. are Cost of Service —
                // deducted at Gross Profit level (below Revenue, above EBITDA).
                // The ECL is not (phase 8, the user's presentation decision, as Vero): it is deducted after EBITDA with the
                // depreciation and the right-of-use amortisation. Net profit is the same; Gross Profit and EBITDA are
                // higher by the ECL. Example: revenue 100, funding 60, service salaries 5, other costs 15, ECL 3,
                // depreciation 1 → Gross Profit 35 (it was 32), EBITDA 20 (17), EBIT 16 (16).
                // The expenses of a cost-of-service category are deducted here too, like the cost-of-service salaries
                // (phase 8, as Vero; they were all below Gross Profit). EBITDA is the same.
                $cosExpenses = (float) ($m[$ym]['cos_expenses'] ?? 0);
                $m[$ym]['gross_profit'] = $m[$ym]['total_revenue']
                    - $m[$ym]['total_funding_cost']
                    - $cosManpower
                    - $cosExpenses
                    - ($m[$ym]['securitization_expense'] ?? 0)
                    - ($m[$ym]['settlement_expense']     ?? 0)
                    - ($m[$ym]['sukuk_custody_fee']      ?? 0);   // the custody of the sukuk bought (round 3; it was not booked)

                $opexManpower = $m[$ym]['manpower_gross_cost'] - $cosManpower;

                // everything between Gross Profit and EBIT (phase 8: the cost-of-service expenses are above Gross Profit,
                // the ECL below EBITDA), so Gross Profit − total_opex = EBIT
                $m[$ym]['total_opex'] = $opexManpower
                    + ($m[$ym]['total_expenses'] - $cosExpenses)
                    + $m[$ym]['ecl_provision']
                    - ($m[$ym]['ecl_release_securitization'] ?? 0)
                    + $m[$ym]['total_depreciation']
                    + $m[$ym]['ob_rou_amortisation'];

                $m[$ym]['ebitda'] = $m[$ym]['gross_profit'] - $opexManpower - ($m[$ym]['total_expenses'] - $cosExpenses);
                // ECL (net of the securitized cohort's ECL reserve release — a non-cash provision reversal), depreciation
                // and amortisation of the opening right-of-use assets (fix R1)
                $m[$ym]['ebit']   = $m[$ym]['ebitda']
                    - $m[$ym]['ecl_provision']
                    + ($m[$ym]['ecl_release_securitization'] ?? 0)
                    - $m[$ym]['total_depreciation']
                    - $m[$ym]['ob_rou_amortisation'];

                // EBT: securitization_profit_loss is now in total_revenue (above EBIT),
                // securitization_expense and settlement_expense are in gross_profit (above EBIT).
                // They must NOT appear again here — remove them from Other Items.
                $m[$ym]['ebt'] = $m[$ym]['ebit']
                    + $m[$ym]['surplus_cash_interest_income']
                    + ($m[$ym]['ob_lt_invest_dividends']            ?? 0)
                    - ($m[$ym]['fa_loan_interest_expense']          ?? 0)
                    - ($m[$ym]['ob_lease_rent_interest']            ?? 0)
                    - ($m[$ym]['sukuk_issuance_net_financing_cost'] ?? 0);
            }

            // Pass 2: corporate tax year by year, a loss carried forward 5 years (TaxLossCarryForward). It used to be
            // charged on every month only when the whole study made a profit, so a loss year was set against any
            // later year, and a study with a loss overall paid no tax on its profitable years.
            $monthlyEbt = [];
            foreach ($studyMonths as $ym) {
                $monthlyEbt[$ym] = (float) $m[$ym]['ebt'];
            }
            $monthlyTax = TaxLossCarryForward::monthlyTax($monthlyEbt, $taxRate);
            foreach ($studyMonths as $ym) {
                $m[$ym]['income_tax'] = $monthlyTax[$ym];
                $m[$ym]['net_profit'] = $m[$ym]['ebt'] - $m[$ym]['income_tax'];
            }

            // ── Pass 3: PROFIT DISTRIBUTION ──────────────────────────────
            // Computes Legal Reserve, FRA Reserve, Employee Profit Share, Shareholders First Dividend,
            // Board Profit Share, Shareholders Dividend (cash, shares or both) per year-end.
            // All items use the annual net_profit. The reserves are booked in December; the other items are
            // recognised in January of the following year and paid in April of the following year.
            // Shares dividend is added to paid-up capital in January of the following year.
            // The inputs are the ones the General Assumptions page saves (ProfitDistributionInputs — fix K): the
            // reserves' rates and caps, one row of rates per study year. The engine used to read keys the page never
            // writes, so every study had a 5 % legal reserve and no distribution. The reserve caps are a % of the
            // paid-up capital at the END of the year (opening capital + capital injected + shares dividends
            // capitalised so far), as the law reads; it used to be the opening capital only.
            $inputs = ProfitDistributionInputs::fromGeneralAssumptions($ga, (int) substr($studyMonths[0], 0, 4));

            // Opening Balance equity
            $obEquityForDist = $ob ? (json_decode($ob->equity_data ?? '{}', true) ?? []) : [];
            $openingPaidUpForDist = (float) ($obEquityForDist['paid_up_capital'] ?? 0);
            $openingRetainedForDist = (float) ($obEquityForDist['retained_earnings'] ?? 0);
            $openingLegalResForDist = (float) ($obEquityForDist['legal_reserve'] ?? 0);
            $openingFraResForDist   = (float) ($obEquityForDist['fra_reserve'] ?? 0);
            // The distributions of the opening retained earnings, by month (the cash flow pays them, the balance sheet takes
            // them from the retained earnings in their month)
            $obRetainedDivByMonth = [];
            foreach ($obEquityForDist['retained_earnings_dividend_schedule'] ?? [] as $slot) {
                $mo = $slot['month'] ?? null;
                if ($mo) $obRetainedDivByMonth[$mo] = ($obRetainedDivByMonth[$mo] ?? 0) + (float) ($slot['amount'] ?? 0);
            }

            // Capital the user injects on the results page, by month (part of the paid-up capital of the caps)
            $extraEquityByMonth = json_decode($study->extra_equity_injections ?? '{}', true) ?? [];

            // Group study months by year
            $monthsByYear = [];
            foreach ($studyMonths as $ym) {
                $yr = (int) substr($ym, 0, 4);
                $monthsByYear[$yr][] = $ym;
            }

            // Running retained earnings across years (starts at OB retained_earnings): the profits less the reserves
            // and the distributions taken from them, as the balance sheet keeps them. It used to add up the profits
            // only, so a year after a loss could distribute from profits already paid out.
            $runningRetained = $openingRetainedForDist;
            // Running cumulative reserves (start at the OB reserves)
            $runningLegalReserve = $openingLegalResForDist;
            $runningFraReserve   = $openingFraResForDist;
            // Paid-up capital at the end of the year being distributed
            $runningPaidUp = $openingPaidUpForDist;

            // We need manpower gross salaries per year for the employee profit share cap.
            // Sum manpower_gross_cost across all months of each year.
            $annualGrossSalaries = [];
            foreach ($studyMonths as $ym) {
                $yr = (int) substr($ym, 0, 4);
                $annualGrossSalaries[$yr] = ($annualGrossSalaries[$yr] ?? 0) + (float) ($m[$ym]['manpower_gross_cost'] ?? 0);
            }

            // Pending distribution items from year Y, to be recognised in Jan of Y+1
            // Keys: employee_profit_share, shareholders_first_div, board_profit_share,
            //       shareholders_div_cash, shareholders_div_shares
            $pendingDistribution = [];

            foreach ($monthsByYear as $yr => $yms) {
                // The year's paid-up capital: last year's shares dividend joins it in January, injections as they come
                $runningPaidUp += $pendingDistribution[$yr - 1]['shareholders_div_shares'] ?? 0.0;
                foreach ($yms as $ym) {
                    $runningPaidUp += (float) ($extraEquityByMonth[$ym] ?? 0);
                    // the year's distributions of the opening retained earnings leave them before the year is closed
                    $runningRetained -= $obRetainedDivByMonth[$ym] ?? 0;
                }

                // Compute annual net profit for this year
                $annualNetProfit = 0.0;
                foreach ($yms as $ym) {
                    $annualNetProfit += (float) ($m[$ym]['net_profit'] ?? 0);
                }

                // ── General gate: if net profit ≤ 0, skip all distributions for this year ──
                // A year whose December falls after the study is not closed inside it: nothing is appropriated.
                $decYm = $yr . '-12';
                if ($annualNetProfit <= 0 || ! in_array($decYm, $yms, true)) {
                    $runningRetained += $annualNetProfit;
                    continue;
                }

                // ── Legal Reserve and FRA Reserve — booked in December ─────
                // rate × the year's net profit, as far as the cap leaves room (cap 0 = no cap). The FRA reserve used
                // to be taken from December's profit only, with no cap (fix K2).
                $legalReserveAmount = $this->reserveTransfer($annualNetProfit, $inputs->legalReserveRate(), $inputs->legalReserveCap() * $runningPaidUp, $runningLegalReserve);
                $fraReserveAmount   = $this->reserveTransfer($annualNetProfit, $inputs->fraReserveRate(), $inputs->fraReserveCap() * $runningPaidUp, $runningFraReserve);
                $m[$decYm]['legal_reserve_transfer'] = $legalReserveAmount;
                $m[$decYm]['fra_reserve_transfer']   = $fraReserveAmount;
                $runningLegalReserve += $legalReserveAmount;
                $runningFraReserve   += $fraReserveAmount;

                // ── Retained Earnings check for all other distributions ────
                // Gate: retained_earnings_b/f + net_profit must be positive
                $retainedPlusProfit = $runningRetained + $annualNetProfit;
                if ($retainedPlusProfit <= 0) {
                    $runningRetained += $annualNetProfit - $legalReserveAmount - $fraReserveAmount;
                    continue;
                }

                // ── Employee Profit Share ──────────────────────────────────
                $empPSAmount = 0.0;
                $empProfitShareRate = $inputs->employeeShare($yr);
                if ($empProfitShareRate > 0) {
                    $tentativeEPS = $annualNetProfit * $empProfitShareRate;
                    $grossSalCap  = $annualGrossSalaries[$yr] ?? 0;
                    $empPSAmount  = ($grossSalCap > 0) ? min($tentativeEPS, $grossSalCap) : $tentativeEPS;
                }

                // ── Shareholders First Dividend ────────────────────────────
                $sh1DivAmount = $annualNetProfit * $inputs->firstDividend($yr);

                // ── Base for Board & Shareholders Dividend ────────────────
                // base = net_profit − legal_reserve − employee_profit_share − sh_first_dividend
                $baseForBoard = $annualNetProfit - $legalReserveAmount - $empPSAmount - $sh1DivAmount;

                // ── Board of Directors Profit Share ───────────────────────
                $boardPSAmount = $baseForBoard > 0 ? $baseForBoard * $inputs->boardShare($yr) : 0.0;

                // ── Shareholders Dividend — in cash, in shares, or both ('mixed': its cash % / shares %) ──
                $shDivAmount = $baseForBoard > 0 ? $baseForBoard * $inputs->dividendPayout($yr) : 0.0;
                $cashPart    = $inputs->dividendCashPart($yr);

                // Store pending items — recognised in Jan of year+1
                $pendingDistribution[$yr] = [
                    'employee_profit_share'    => $empPSAmount,
                    'shareholders_first_div'   => $sh1DivAmount,
                    'board_profit_share'       => $boardPSAmount,
                    'shareholders_div_cash'    => $shDivAmount * $cashPart,
                    'shareholders_div_shares'  => $shDivAmount * (1 - $cashPart),
                ];

                // Advance retained earnings: the profit less what was taken from it (the distributions leave in January)
                $runningRetained += $annualNetProfit - $legalReserveAmount - $fraReserveAmount
                    - $empPSAmount - $sh1DivAmount - $boardPSAmount - $shDivAmount;
            }

            // ── Write distribution amounts into monthly array ───────────────
            // Jan of (Y+1): recognise liabilities (or paid-up capital for shares dividend).
            // Apr of (Y+1): pay cash for liabilities.
            foreach ($pendingDistribution as $yr => $dist) {
                $janYm = ($yr + 1) . '-01';
                $aprYm = ($yr + 1) . '-04';

                if (isset($m[$janYm])) {
                    $m[$janYm]['employee_profit_share']   = $dist['employee_profit_share'];
                    $m[$janYm]['shareholders_first_dividend'] = $dist['shareholders_first_div'];
                    $m[$janYm]['board_profit_share']      = $dist['board_profit_share'];
                    $m[$janYm]['shareholders_dividend_cash']   = $dist['shareholders_div_cash'];
                    $m[$janYm]['shareholders_dividend_shares'] = $dist['shareholders_div_shares'];
                    // Note: BalanceSheetBuilder reads these keys to build BS payables and paid-up capital.
                }
                if (isset($m[$aprYm])) {
                    // CF outflows — stored here so CashFlowBuilder / BalanceSheetBuilder can read them.
                    // Negation happens in CashFlowBuilder (same pattern as tax_paid).
                    $m[$aprYm]['cf_employee_profit_share_paid']   = $dist['employee_profit_share'];
                    $m[$aprYm]['cf_shareholders_first_div_paid']  = $dist['shareholders_first_div'];
                    $m[$aprYm]['cf_board_profit_share_paid']      = $dist['board_profit_share'];
                    $m[$aprYm]['cf_shareholders_div_paid']        = $dist['shareholders_div_cash'];
                }
            }


            $payments = $this->collectAprilPayments($m, $studyMonths);
            if ($this->paymentsAreStable($injected, $payments)) {
                break;
            }
            $injected = $payments;
        }

        // ── 7 (deferred). BALANCE SHEET ──────────────────────────────
        (new BalanceSheetBuilder())->build($m, $study, $studyMonths, $ga, $taxRate);

        // ── 9. META: expense line definitions + manpower dept lines ───
        $manpowerDeptLines = $this->buildManpowerDeptLines($study->company_id);

        // If Microfinance is active, inject a line for each cost-center used by branch titles
        // that is not already represented in manpowerDeptLines (which covers HQ depts only).
        // The cc keys and labels are derived from manpower_titles settings — same source the
        // controller used when writing manpower_cc_breakdown — so they always match.
        if (in_array('micro_finance', $streams)) {
            $existingKeys = array_column($manpowerDeptLines, 'key');
            $ccNormalise  = fn(string $cc): string =>
                strtolower(preg_replace('/[^a-zA-Z0-9]+/', '_', trim($cc)));

            // cc_label: human-readable label for each raw cost_center value
            $ccLabels = [
                'cost_of_service'       => 'Cost of Service',
                'opex'                  => 'Operating Expenses',
                'sales_marketing'       => 'Sales & Marketing',
                'admin_general'         => 'Administration & General',
            ];

            // Fetch distinct cost_centers used by branch titles for this company
            $branchTitleCcs = DB::table('manpower_titles')
                ->where('company_id', $study->company_id)
                ->where('is_branch_title', true)
                ->distinct()
                ->pluck('cost_center')
                ->toArray();

            // For each cc, build a group label from all title names sharing that cc
            $ccTitleNames = DB::table('manpower_titles')
                ->where('company_id', $study->company_id)
                ->where('is_branch_title', true)
                ->get(['title_name', 'cost_center'])
                ->groupBy(fn($t) => $ccNormalise($t->cost_center ?? 'admin_general'));

            foreach ($branchTitleCcs as $rawCc) {
                $normCc = $ccNormalise($rawCc ?? 'admin_general');
                $key    = 'manpower_cc_' . $normCc;
                if (in_array($key, $existingKeys)) {
                    // HQ dept already covers this cc: the branch staff pay is added to that same line, so say so in its label
                    foreach ($manpowerDeptLines as &$hqLine) {
                        if ($hqLine['key'] === $key && !str_contains($hqLine['dept_name'], 'Branch Staff')) {
                            $hqLine['dept_name'] .= ' + Branch Staff';
                        }
                    }
                    unset($hqLine);
                    continue;
                }

                $titles     = $ccTitleNames->get($normCc, collect())->pluck('title_name')->join(' / ');
                $deptName   = 'MF — ' . ($ccLabels[$normCc] ?? ucwords(str_replace('_', ' ', $normCc)));
                $ccLabel    = $ccLabels[$normCc] ?? ucwords(str_replace('_', ' ', $normCc));

                // Insert at position that respects cost_of_service before Gross Profit
                if ($normCc === 'cost_of_service') {
                    array_unshift($manpowerDeptLines, [
                        'key'         => $key,
                        'cf_key'      => 'cf_' . $key,
                        'dept_name'   => $deptName,
                        'cost_center' => $ccLabel,
                    ]);
                } else {
                    $manpowerDeptLines[] = [
                        'key'         => $key,
                        'cf_key'      => 'cf_' . $key,
                        'dept_name'   => $deptName,
                        'cost_center' => $ccLabel,
                    ];
                }
                $existingKeys[] = $key; // prevent duplicates within this loop
            }
        }

        $m['__expense_lines']       = $expenseLines;
        $m['__manpower_dept_lines'] = $manpowerDeptLines;

        return $m;
    }

    // ─────────────────────────────────────────────────────────────────────
    //  Settlement loop helpers
    // ─────────────────────────────────────────────────────────────────────

    /**
     * The effect of the CBE corridor changes on an opening balance (a portfolio or its bank loans): each month, the
     * balance at the start of the month × that month's change ÷ 12 (the change is a yearly rate).
     * Example: 1,200,000 at the start of the month, change −1 % → −1,000.
     *
     * @param  array<string, float>  $principalByMonth  'YYYY-MM' => principal collected or repaid that month
     * @return array<string, float>  'YYYY-MM' => effect (months with none are left out)
     */
    private function openingCorridorEffect(float $amount, array $principalByMonth, array $changes, array $studyMonths): array
    {
        $effect = [];
        $balance = $amount;
        foreach ($studyMonths as $idx => $ym) {
            $changeRatePct = \App\Support\MonthlySeries::valueAt($changes, $idx, 0.0);
            if ($balance > 0 && $changeRatePct != 0) {
                $effect[$ym] = $balance * ($changeRatePct / 100 / 12);
            }
            $balance = max(0.0, $balance - (float) ($principalByMonth[$ym] ?? 0));
        }

        return $effect;
    }

    /** A reserve's transfer from a year's profit: rate × profit, limited to what the cap leaves (cap 0 = no cap). */
    private function reserveTransfer(float $annualProfit, float $rate, float $cap, float $reserveSoFar): float
    {
        $transfer = $annualProfit * $rate;

        return $cap > 0 ? max(0.0, min($transfer, $cap - $reserveSoFar)) : $transfer;
    }

    /**
     * The cash that leaves in April for last year's tax and profit distributions.
     * Tax follows the same rule as BalanceSheetBuilder: each month's income tax builds up,
     * the year total is carried at December, and a positive balance is paid in April.
     *
     * @return array<string, array<string, float>>  [ 'YYYY-04' => ['tax_paid' => x, 'cf_..._paid' => y, ...] ]
     */
    private function collectAprilPayments(array $m, array $studyMonths): array
    {
        $payments   = [];
        $cumTax     = 0.0;
        $prevYearTax = 0.0;

        foreach ($studyMonths as $ym) {
            $month   = (int) substr($ym, 5, 2);
            $cumTax += (float) ($m[$ym]['income_tax'] ?? 0);

            if ($month === 12) {
                $prevYearTax += $cumTax;
                $cumTax       = 0.0;
            }

            if ($month === 4) {
                $taxPaid = 0.0;
                if ($prevYearTax > 0) {
                    $taxPaid     = $prevYearTax;
                    $prevYearTax = 0.0;
                }
                $payments[$ym] = [
                    'tax_paid'                       => $taxPaid,
                    'cf_employee_profit_share_paid'  => (float) ($m[$ym]['cf_employee_profit_share_paid']  ?? 0),
                    'cf_shareholders_first_div_paid' => (float) ($m[$ym]['cf_shareholders_first_div_paid'] ?? 0),
                    'cf_board_profit_share_paid'     => (float) ($m[$ym]['cf_board_profit_share_paid']     ?? 0),
                    'cf_shareholders_div_paid'       => (float) ($m[$ym]['cf_shareholders_div_paid']       ?? 0),
                ];
            }
        }

        return $payments;
    }

    /** True when two sets of April payments are the same to the cent. */
    private function paymentsAreStable(array $previous, array $current): bool
    {
        foreach ($current as $ym => $values) {
            foreach ($values as $key => $amount) {
                if (abs($amount - (float) ($previous[$ym][$key] ?? 0)) > 0.005) {
                    return false;
                }
            }
        }

        return true;
    }

    // ─────────────────────────────────────────────────────────────────────
    //  Build manpower dept lines metadata for Vue
    // ─────────────────────────────────────────────────────────────────────
    private function buildManpowerDeptLines(int $companyId): array
    {
        $depts = DB::table('manpower_departments')
            ->where('company_id', $companyId)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        $lines = [];
        foreach ($depts as $dept) {
            $cc      = $dept->cost_center ?? 'Administration & General';
            $lines[] = [
                'key'         => 'manpower_cc_' . $this->ccKey($cc),
                'cf_key'      => 'cf_manpower_cc_' . $this->ccKey($cc),
                'dept_name'   => $dept->department_name,
                'cost_center' => $cc,
            ];
        }

        // Deduplicate by key (multiple depts can share same cost_center)
        $seen   = [];
        $unique = [];
        foreach ($lines as $line) {
            if (!in_array($line['key'], $seen)) {
                $seen[]   = $line['key'];
                $unique[] = $line;
            } else {
                foreach ($unique as &$u) {
                    if ($u['key'] === $line['key']) {
                        $u['dept_name'] .= ' / ' . $line['dept_name'];
                        break;
                    }
                }
                unset($u);
            }
        }

        return $unique;
    }

    // ─────────────────────────────────────────────────────────────────────
    //  Helpers
    // ─────────────────────────────────────────────────────────────────────
    public function ccKey(string $cc): string
    {
        return strtolower(preg_replace('/[^a-zA-Z0-9]+/', '_', trim($cc)));
    }

    private function zeroMonth(): array
    {
        $perStreamKeys = [];
        $streamKeys = ['leasing','ijara_mortgage','direct_factoring','reverse_factoring',
                       'portfolio_mortgage','consumer_finance','sukuk','micro_finance'];
        foreach ($streamKeys as $sk) {
            $perStreamKeys["{$sk}_interest_income"]      = 0;
            $perStreamKeys["{$sk}_accrued_revenue"]      = 0;
            $perStreamKeys["{$sk}_admin_fee_income"]     = 0;
            $perStreamKeys["{$sk}_ecl_provision"]        = 0;
            $perStreamKeys["{$sk}_bank_funding_cost"]    = 0;
            $perStreamKeys["{$sk}_oda_funding_cost"]     = 0;
            $perStreamKeys["{$sk}_principal_collected"]  = 0;
            $perStreamKeys["{$sk}_new_disbursements"]    = 0;
            $perStreamKeys["{$sk}_outstanding_portfolio"]= 0;
            $perStreamKeys["{$sk}_bank_loan_received"]   = 0;
            $perStreamKeys["{$sk}_oda_received"]         = 0;
            $perStreamKeys["bs_portfolio_{$sk}"]         = 0;
            $perStreamKeys["cf_collection_{$sk}"]        = 0;
            $perStreamKeys["cf_disbursement_{$sk}"]      = 0;
            $perStreamKeys["cf_bank_received_{$sk}"]    = 0;
            $perStreamKeys["cf_oda_received_{$sk}"]     = 0;
        }

        return array_merge([
            // Revenue
            'interest_income'                   => 0,
            'admin_fee_income'                  => 0,
            'collection_revenue'                => 0,
            'accrued_revenue'                   => 0,
            'accrued_revenue_released'          => 0,  // ← release of BS accrued-revenue asset on payment months
            'securitization_profit_loss'        => 0,
            'surplus_cash_interest_income'      => 0,  // ← new: interest earned on surplus cash
            'total_revenue'                     => 0,
            // Funding & ECL
            'bank_funding_cost'                 => 0,
            'bank_funding_cash'                 => 0,  // raw cash paid (CF use only, payment months only)
            'oda_funding_cost'                  => 0,  // ← set by ODA Statement pass in CashFlowBuilder
            'total_funding_cost'                => 0,
            'ecl_provision'                     => 0,
            'ecl_release_securitization'        => 0,  // ← ECL reserve released when securitized portfolio leaves BS
            'accrued_expense'                   => 0,
            'accrued_expense_released'          => 0,  // ← release of BS accrued-expense liability on payment months
            // Portfolio
            'outstanding_portfolio'             => 0,
            'new_disbursements'                 => 0,
            'principal_collected'               => 0,
            // Gross Profit
            'gross_profit'                      => 0,
            // Manpower
            'manpower_net_salary'               => 0,
            'manpower_salary_tax'               => 0,
            'manpower_social_ins'               => 0,
            'manpower_gross_cost'               => 0,
            'salary_tax_payable'                => 0,
            'social_ins_payable'                => 0,
            // Manpower by cost center
            'manpower_cc_cost_of_service'          => 0,
            'manpower_cc_opex'                     => 0,
            'manpower_cc_sales_marketing'          => 0,
            'manpower_cc_administration_general'   => 0,
            // Expenses
            'total_expenses'                    => 0,
            // Depreciation
            'dep_existing_fa'                   => 0,
            'dep_new_fa'                        => 0,
            'fa_replacement_cost'               => 0,
            'cos_expenses'                      => 0,  // the expenses of cost-of-service categories (above Gross Profit; in total_expenses)  // replacement cost of new / per-employee assets (in new_fa_additions)
            'total_depreciation'                => 0,
            'accum_depreciation'                => 0,
            'new_fa_additions'                  => 0,
            // Securitization costs
            'securitization_expense'            => 0,
            'settlement_expense'                => 0,
            // P&L summary
            'total_opex'                        => 0,
            'ebitda'                            => 0,
            'ebit'                              => 0,
            'ebt'                               => 0,
            'income_tax'                        => 0,
            'net_profit'                        => 0,
            'tax_paid'                          => 0,
            // Balance Sheet
            'bs_gross_fa'                       => 0,
            'bs_fa_supplier_payable'            => 0,
            'bs_fa_bank_loan'                   => 0,
            'bs_accum_dep'                      => 0,
            'bs_net_fa'                         => 0,
            'bs_portfolio'                      => 0,
            'bs_ecl_reserve'                    => 0,
            'bs_accrued_revenue'                => 0,
            'bs_cash'                           => 0,
            'bs_total_assets'                   => 0,
            'bs_portfolio_loans'                => 0,
            'bs_oda'                            => 0,  // = ODA End Balance from ODA Statement
            'bs_tax_payable'                    => 0,
            'bs_salary_tax_payable'             => 0,
            'bs_social_ins_payable'             => 0,
            'bs_accrued_expense'                => 0,
            'bs_total_liabilities'              => 0,
            'bs_paid_up_capital'                => 0,
            'bs_extra_equity_injections'      => 0,  // cumulative extra equity injections
            'bs_legal_reserve'                  => 0,
            'bs_fra_reserve'                    => 0,
            'bs_general_reserve'                => 0,
            'bs_retained_earnings'              => 0,
            'bs_net_profit_period'              => 0,
            'bs_total_equity'                   => 0,
            'bs_total_liab_equity'              => 0,
            'bs_check'                          => 0,
            // Portfolio tracking
            'bank_funding_repayment'            => 0,
            'bank_funding_capitalised'          => 0,  // bank interest added to the bank loan (capitalised grace) — BS only, no cash
            'df_bank_principal_repaid'          => 0,  // DF bridge principal repaid — BS use only, NOT CF
            'df_face_value_disbursed'           => 0,  // DF face value at disbursement — BS portfolio use only
            'pm_face_value_disbursed'           => 0,  // PM face value at disbursement — BS portfolio use only
            'pm_bank_principal_repaid'          => 0,  // PM bank principal repaid at maturity — reduces bs_portfolio_loans
            'pm_bank_loan_closing'              => 0,  // PM outstanding bank loan closing balance (BS) — read from results
            'bs_deferred_revenue'               => 0,  // DF + PM Deferred/Unearned Revenue — LIABILITY (not asset)
            'direct_factoring_oda_repaid'       => 0,
            'direct_factoring_oda_received'     => 0,
            'consumer_finance_oda_received'     => 0,
            'consumer_finance_oda_repaid'       => 0,
            'micro_finance_oda_received'        => 0,
            'micro_finance_oda_received_cf'     => 0,
            'micro_finance_oda_repaid'          => 0,
            // ODA Statement rows (computed in CashFlowBuilder)
            'oda_beginning_balance'             => 0,
            'oda_withdrawals'                   => 0,
            'oda_settlements'                   => 0,
            'oda_total_dues'                    => 0,
            'oda_interest_expense'              => 0,
            'oda_extra_withdrawal'              => 0,
            'oda_end_balance'                   => 0,
            // Cash Flow totals
            'cf_cash_beginning_balance'         => 0,  // ← new
            'cf_surplus_cash_interest'          => 0,  // ← new
            'cf_total_collections'              => 0,
            'cf_admin_fee_collection'           => 0,  // ← admin fees from all streams (separate CF row)
            'cf_total_disbursements'            => 0,
            'cf_total_bank_funding_received'    => 0,
            'cf_total_oda_received'             => 0,
            'cf_oda_settlements'                => 0,  // ← new outflow
            'cf_bank_funding_payment'           => 0,
            'cf_securitization_npv'             => 0,  // NPV proceeds inflow (Operating)
            'cf_securitization_settlement'      => 0,  // MTL early settlement EXPENSE outflow (Operating)
            'cf_securitization_mtl_principal'   => 0,  // MTL early settlement PRINCIPAL repaid to bank (Operating)
            'cf_securitization_expense'         => 0,  // Securitization expense cash outflow (Operating)
            'cf_manpower_paid'                  => 0,
            'cf_salary_tax_paid'                => 0,   // salary tax paid (prior month's recognised amount)
            'cf_social_ins_paid'                => 0,   // social insurance paid (prior month's recognised amount)
            'cf_expenses_paid'                  => 0,
            'cf_withhold_tax_paid'              => 0,   // withholding on expenses paid to the tax authority (3.3, round 2)
            'withhold_tax_paid'                 => 0,
            'bs_vat_recoverable'                => 0,   // deductible VAT on expenses
            'bs_withhold_tax_payable'           => 0,   // withholding kept from expense payments, not yet paid
            'cf_tax_paid'                       => 0,
            'cf_net_operating'                  => 0,
            'cf_capex'                          => 0,
            'cf_net_investing'                  => 0,
            'cf_net_financing'                  => 0,
            'cf_net_change'                     => 0,  // = Net Cash Before Min Cash Policy
            'cf_min_cash_balance'               => 0,  // ← new: the policy floor
            'cf_extra_equity_injection'         => 0,  // ← new: user-entered
            'cf_extra_oda_withdrawal'           => 0,  // ← new: auto-calculated
            'cf_net_after_policy'               => 0,  // ← new: ending cash after policy
            'cf_cumulative_cash'                => 0,
            'cf_fa_equity_injection'            => 0,
            'cf_fa_supplier_payment'            => 0,
            'cf_fa_loan_drawdown'               => 0,
            'cf_fa_loan_repayment'              => 0,
            'cf_fa_loan_interest'               => 0,
            // Opening Balance static assets
            'bs_lt_investments'                 => 0,
            'bs_other_lt_assets'                => 0,
            'bs_rou_assets'                     => 0,
            'bs_other_debtors'                  => 0,
            // Opening Balance static liabilities
            'bs_other_creditors'                => 0,
            'bs_lt_bank_loans'                  => 0,
            'bs_other_lt_liabilities'           => 0,
            'bs_lease_rent_liabilities'         => 0,
            // Opening Balance CF keys — settlements & dividends
            'cf_ob_lt_invest_settled'           => 0,
            'cf_ob_other_lt_settled'            => 0,
            'cf_ob_rou_settled'                 => 0,
            'cf_ob_other_deb_settled'           => 0,
            'cf_ob_other_cred_paid'             => 0,
            'cf_ob_other_lt_liab_paid'          => 0,
            'cf_ob_dividends_paid'              => 0,
            // Opening Balance dedicated P&L sub-lines (named rows in statements)
            'ob_portfolio_interest_income'      => 0,  // OB portfolio client interest → Revenue
            'ob_portfolio_loan_interest'        => 0,  // OB portfolio bank loan interest → Funding Cost
            'ob_portfolio_loan_corridor_change' => 0,  // OB portfolio bank loans × corridor change ÷ 12 → Funding Cost
            'ob_lt_bank_loan_interest'          => 0,  // OB LT bank loan interest → Other Items
            'ob_lease_rent_interest'            => 0,  // OB lease/ROU interest → Other Items
            'ob_rou_amortisation'               => 0,  // OB right-of-use asset used up this month → below EBITDA, no cash
            'ob_lt_invest_dividends'            => 0,  // OB LT investment dividends → Other Items
            'ob_corridor_change_gain_loss'      => 0,  // OB corridor change gain/(loss) → Revenue
            // Opening Balance dedicated CF sub-lines
            'ob_portfolio_principal_collected'      => 0,
            'cf_ob_portfolio_principal_collected'   => 0,  // OB portfolio principal cash collected → Operating
            'cf_ob_portfolio_interest_collected'    => 0,  // OB portfolio interest cash collected → Operating
            'cf_ob_corridor_change'                 => 0,  // OB corridor change gain/(loss) cash → Operating
            'cf_ob_lt_invest_dividends'             => 0,  // OB LT investment dividends → Operating
            'cf_ob_lt_bank_loan_paid'               => 0,  // OB LT bank loan principal repaid → Financing
            'cf_ob_lt_bank_interest_paid'           => 0,  // OB LT bank loan interest paid → Financing
            'cf_ob_lease_rent_paid'                 => 0,  // OB lease rent principal paid → Financing
            'cf_ob_lease_interest_paid'             => 0,  // OB lease interest paid → Financing
            // Opening Balance dedicated BS sub-lines
            'bs_ob_portfolio'                   => 0,  // OB portfolio outstanding (reduces per principal schedule)
            'bs_ob_portfolio_loans'             => 0,  // OB portfolio funding loans (reduces per repayment schedule)
            'bs_ob_other_debtors'               => 0,  // OB Other Debtors balance (reduces per settlement schedule)
            'bs_ob_other_creditors'             => 0,  // OB Other Creditors balance (reduces per settlement schedule)
            // ── Sukuk Issuance (liability stream) ─────────────────────────────────
            'sukuk_issuance_net_financing_cost' => 0,  // P&L — Other Items cost (reduces EBT)
            'sukuk_custody_fee'                 => 0,  // P&L — Cost of Service: custody of the sukuk bought (round 3)
            'sukuk_cash_received'               => 0,  // distributions of the sukuk bought received in cash (round 3)
            'cf_sukuk_custody_fee_paid'         => 0,  // CF Operating — the custody fee paid (round 3)
            'cf_sukuk_purchase'                 => 0,  // CF Investing — the price of the sukuk bought (round 3)
            'cf_sukuk_matured'                  => 0,  // CF Investing — the face value repaid at maturity (round 3)
            'bs_sukuk_liability'                => 0,  // B/S liability — outstanding face value issued
            'bs_accrued_sukuk_dist'             => 0,  // B/S liability — unpaid distribution accrual
            'cf_sukuk_proceeds_received'        => 0,  // CF Financing — cash raised from issuance (inflow)
            'cf_sukuk_distribution_paid'        => 0,  // CF Financing — distribution paid to investors (outflow)
            'cf_sukuk_principal_repaid'         => 0,  // CF Financing — principal returned to investors (outflow)
            'cf_sukuk_issuance_cost_cash'       => 0,  // CF Financing — one-time issuance cost cash (outflow)
            // ── Microfinance Setup Fees (separate from admin fees) ────────────────
            'micro_finance_setup_fee_income'    => 0,  // P&L Revenue — MF setup fees (separate named row)
            'cf_micro_finance_setup_fee'        => 0,  // CF Operating — MF setup fees cash inflow
            // ── Profit Distribution (year-end, recognised in following Jan/Apr) ───
            'legal_reserve_transfer'            => 0,  // Amount transferred to Legal Reserve this month (Dec only)
            'fra_reserve_transfer'              => 0,  // Amount transferred to the FRA Reserve this month (Dec only)
            'employee_profit_share'             => 0,  // Employee profit share accrual (Jan of following year)
            'shareholders_first_dividend'       => 0,  // Shareholders first dividend accrual (Jan of following year)
            'board_profit_share'                => 0,  // Board of Directors profit share accrual (Jan of following year)
            'shareholders_dividend_cash'        => 0,  // Shareholders dividend (cash) accrual (Jan of following year)
            'shareholders_dividend_shares'      => 0,  // Shareholders dividend (shares) — added to paid-up capital (Jan of following year)
            'bs_employee_profit_share_payable'  => 0,  // BS liability — employee profit share payable
            'bs_shareholders_first_div_payable' => 0,  // BS liability — shareholders first dividend payable
            'bs_board_profit_share_payable'     => 0,  // BS liability — board profit share payable
            'bs_shareholders_div_payable'       => 0,  // BS liability — shareholders cash dividend payable
            'cf_employee_profit_share_paid'     => 0,  // CF — employee profit share paid (April)
            'cf_shareholders_first_div_paid'    => 0,  // CF — shareholders first dividend paid (April)
            'cf_board_profit_share_paid'        => 0,  // CF — board profit share paid (April)
            'cf_shareholders_div_paid'          => 0,  // CF — shareholders cash dividend paid (April)
        ], $perStreamKeys);
    }
}