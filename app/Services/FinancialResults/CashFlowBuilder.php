<?php

namespace App\Services\FinancialResults;

use App\Support\MonthlySeries;
use App\Support\OperationStart;
use Illuminate\Support\Facades\DB;

/**
 * CashFlowBuilder
 *
 * Populates all cf_* keys AND the full ODA Statement on the monthly array.
 * Must run BEFORE P&L finalisation (it writes oda_funding_cost back into $m).
 * BalanceSheetBuilder runs after this class.
 *
 * Execution order inside FinancialResultsAggregator:
 *   1. CashFlowBuilder::build()   ← writes oda_funding_cost, surplus_cash_interest_income, cf_*
 *   2. P&L pass (aggregator)      ← now uses correct oda_funding_cost
 *   3. Tax pass (aggregator)
 *   4. BalanceSheetBuilder::build() ← reads net_profit, tax_paid, bs_oda from oda_end_balance
 *
 * Interest on the bank account (phase 5, the same rule as Vero), each month in this order:
 *   1. cash before interest = opening + every flow of the month (stream overdraft drawdowns included) − the
 *      overdraft repaid from the cash above the minimum;
 *   2. surplus cash interest = credit rate ÷ 12 × (opening + cash before interest) ÷ 2, nothing when that average is
 *      negative;
 *   3. overdraft interest = (CBE corridor + overdraft margin) ÷ 12 × (opening overdraft + overdraft after this
 *      month's drawdowns and repayment) ÷ 2, added to the overdraft;
 *   4. closing cash = cash before interest + its interest; below the minimum, the gap is drawn on the overdraft at
 *      the month end, so it earns no interest that month.
 *   Example: opening 10,000,000, cash before interest 20,000,000, 18 % → 15,000,000 × 18 % ÷ 12 = 225,000.
 *   It used to be the closing cash of the month before × the actual days ÷ 360 (and the overdraft at the month end
 *   × days ÷ 360).
 *
 * Usage:
 *   (new CashFlowBuilder())->build($m, $study, $studyMonths, $expenseLines, $ga);
 */
class CashFlowBuilder
{
    public function build(
        array  &$m,
        object $study,
        array  $studyMonths,
        array  $expenseLines = [],
        array  $ga           = []
    ): void {
        // ── Opening balances ──────────────────────────────────────────
        $ob = OpeningSchedules::capped(DB::table('study_opening_balances')
            ->where('financial_study_id', $study->id)
            ->first());   // every schedule stopped at its balance (OpeningSchedules)

        $obCash       = $ob ? (float) ($ob->cash_bank   ?? 0) : 0.0;
        $openingODA   = $ob ? (float) ($ob->oda_amount  ?? 0) : 0.0;
        // Fallback: oda_amount may be nested in liabilities_data JSON
        if ($openingODA === 0.0 && $ob) {
            $obLiabs    = json_decode($ob->liabilities_data ?? '{}', true) ?? [];
            $openingODA = (float) ($obLiabs['oda_amount'] ?? 0);
        }

        // ── OB schedule maps — convert [{month,amount}] → keyed map ──
        $toMap = function(array $slots): array {
            $map = [];
            foreach ($slots as $s) {
                $mo = $s['month'] ?? null;
                if ($mo) $map[$mo] = ($map[$mo] ?? 0) + (float) ($s['amount'] ?? 0);
            }
            return $map;
        };

        // Portfolio interest collections (operating inflow)
        $obPortfolioInterestByMonth = [];
        if ($ob) {
            $obPort = json_decode($ob->portfolio ?? '{}', true) ?? [];
            foreach (['performing', 'non_performing'] as $bucket) {
                foreach ($toMap($obPort[$bucket]['interest_schedule'] ?? []) as $mo => $amt) {
                    $obPortfolioInterestByMonth[$mo] = ($obPortfolioInterestByMonth[$mo] ?? 0) + $amt;
                }
            }
        }

        // Portfolio principal collections (operating inflow) — already in bank_funding_repayment
        // but we also need the raw amount for cf_total_collections
        $obPortfolioPrincipalByMonth = [];
        if ($ob) {
            $obPort = json_decode($ob->portfolio ?? '{}', true) ?? [];
            foreach (['performing', 'non_performing'] as $bucket) {
                foreach ($toMap($obPort[$bucket]['principal_schedule'] ?? []) as $mo => $amt) {
                    $obPortfolioPrincipalByMonth[$mo] = ($obPortfolioPrincipalByMonth[$mo] ?? 0) + $amt;
                }
            }
        }

        // LT Investment settlements (investing inflow)
        $obLtInvestSettleByMonth = [];
        // LT Investment dividends (operating inflow)
        $obLtInvestDivByMonth = [];
        if ($ob) {
            foreach (json_decode($ob->lt_investments ?? '[]', true) ?? [] as $item) {
                foreach ($toMap($item['settlement_schedule'] ?? []) as $mo => $amt) {
                    $obLtInvestSettleByMonth[$mo] = ($obLtInvestSettleByMonth[$mo] ?? 0) + $amt;
                }
                foreach ($toMap($item['dividends_schedule'] ?? []) as $mo => $amt) {
                    $obLtInvestDivByMonth[$mo] = ($obLtInvestDivByMonth[$mo] ?? 0) + $amt;
                }
            }
        }

        // Other LT Assets settlements (investing inflow)
        $obOtherLtSettleByMonth = [];
        if ($ob) {
            foreach (json_decode($ob->other_lt_assets ?? '[]', true) ?? [] as $item) {
                foreach ($toMap($item['settlement_schedule'] ?? []) as $mo => $amt) {
                    $obOtherLtSettleByMonth[$mo] = ($obOtherLtSettleByMonth[$mo] ?? 0) + $amt;
                }
            }
        }

        // ROU Assets: their schedule is amortisation (no cash) — see ob_rou_amortisation in FinancialResultsAggregator.
        // They used to be read here as cash coming back (investing inflow), which nobody pays (fix R1).

        // Other Debtors settlements (operating inflow)
        $obOtherDebSettleByMonth = [];
        if ($ob) {
            foreach (json_decode($ob->other_debtors ?? '[]', true) ?? [] as $item) {
                foreach ($toMap($item['settlement_schedule'] ?? []) as $mo => $amt) {
                    $obOtherDebSettleByMonth[$mo] = ($obOtherDebSettleByMonth[$mo] ?? 0) + $amt;
                }
            }
        }

        // Other Creditors settlements (operating outflow)
        $obOtherCredPayByMonth = [];
        if ($ob) {
            foreach (json_decode($ob->other_creditors ?? '[]', true) ?? [] as $item) {
                foreach ($toMap($item['settlement_schedule'] ?? []) as $mo => $amt) {
                    $obOtherCredPayByMonth[$mo] = ($obOtherCredPayByMonth[$mo] ?? 0) + $amt;
                }
            }
        }

        // LT Bank Loans principal installments (financing outflow)
        $obLtBankInstallByMonth = [];
        // LT Bank Loans interest (financing outflow)
        $obLtBankInterestByMonth = [];
        if ($ob) {
            foreach (json_decode($ob->lt_bank_loans ?? '[]', true) ?? [] as $item) {
                foreach ($toMap($item['installment_schedule'] ?? []) as $mo => $amt) {
                    $obLtBankInstallByMonth[$mo] = ($obLtBankInstallByMonth[$mo] ?? 0) + $amt;
                }
                foreach ($toMap($item['interest_schedule'] ?? []) as $mo => $amt) {
                    $obLtBankInterestByMonth[$mo] = ($obLtBankInterestByMonth[$mo] ?? 0) + $amt;
                }
            }
        }

        // Lease Rent total cash payments (financing outflow)
        // rent_schedule = total cash payment (principal + interest combined) — one CF line only
        $obLeaseRentPayByMonth = [];
        if ($ob) {
            foreach (json_decode($ob->lease_rent_liabilities ?? '[]', true) ?? [] as $item) {
                foreach ($toMap($item['rent_schedule'] ?? []) as $mo => $amt) {
                    $obLeaseRentPayByMonth[$mo] = ($obLeaseRentPayByMonth[$mo] ?? 0) + $amt;
                }
            }
        }

        // Other LT Liabilities settlements (financing outflow)
        $obOtherLtLiabPayByMonth = [];
        if ($ob) {
            foreach (json_decode($ob->other_lt_liabilities ?? '[]', true) ?? [] as $item) {
                foreach ($toMap($item['settlement_schedule'] ?? []) as $mo => $amt) {
                    $obOtherLtLiabPayByMonth[$mo] = ($obOtherLtLiabPayByMonth[$mo] ?? 0) + $amt;
                }
            }
        }

        // Retained earnings dividends (financing outflow)
        $obDivByMonth = [];
        if ($ob) {
            $obEquity = json_decode($ob->equity_data ?? '{}', true) ?? [];
            foreach ($toMap($obEquity['retained_earnings_dividend_schedule'] ?? []) as $mo => $amt) {
                $obDivByMonth[$mo] = $amt;
            }
        }

        // ── GA rate arrays (per-month) ────────────────────────────────
        // All stored as % e.g. 22.0, 2.75, 16.0 — divide by 100 for fraction
        $cbeCorridorArr   = $ga['cbe_corridor']    ?? [];   // CBE Lending Corridor %
        $cbeChangesArr    = $ga['cbe_changes']     ?? [];   // CBE Corridor Changes %
        $odaMarginArr     = $ga['odas_margin']     ?? [];   // ODA Banks Lending Margin %
        $creditIntArr     = $ga['credit_interest'] ?? [];   // Credit Interest for Surplus Cash %
        $minCashFixedArr  = $ga['cash_fixed']       ?? [];  // Fixed floor amount per month

        // Minimum cash — % of disbursements component
        $cashDisbPctArr   = $ga['cash_disbursement'] ?? [];   // % per month (stored as 0–100)
        $cashDisbOf       = $ga['cash']['disbursement_of'] ?? ($ga['cash_disbursement_of'] ?? 'next_1');
        $cashDisbLookAhead = match(true) {
            str_contains((string) $cashDisbOf, '3') => 3,
            str_contains((string) $cashDisbOf, '2') => 2,
            default                                  => 1,
        };

        // Minimum cash — % of costs component
        $cashCostsPctArr  = $ga['cash_costs'] ?? [];          // % per month (stored as 0–100)
        $cashCostsOf      = $ga['cash']['costs_of'] ?? ($ga['cash_costs_of'] ?? 'next_1');
        $cashCostsLookAhead = match(true) {
            str_contains((string) $cashCostsOf, '3') => 3,
            str_contains((string) $cashCostsOf, '2') => 2,
            default                                   => 1,
        };

        // ── Extra equity injections (user-entered per month, saved on study) ──
        $extraEquityJson = json_decode($study->extra_equity_injections ?? '{}', true) ?? [];

        // ── Streams ───────────────────────────────────────────────────
        $streams     = json_decode($study->products ?? '[]', true) ?? [];
        $loanStreams  = array_filter($streams, fn($s) => $s !== 'securitization');

        // ── Securitization: collections are already correct in $m ────────────
        // The FinancialResultsAggregator already subtracted the securitized cohort's
        // exact principal_collected, interest_income, bank_funding_cost from $m.
        // CashFlowBuilder reads $m directly — no further subtraction needed here.
        // We only need to know WHICH streams have securitization configs so we can
        // keep the collection_revenue addition (SPV fee) correct.
        $securedStreams = [];   // [stream] = true — streams that have been securitized
        if (in_array('securitization', $streams)) {
            $secResults = DB::table('securitization_results')
                ->where('study_id', $study->id)
                ->get();
            foreach ($secResults as $sr) {
                $sk = $sr->revenue_stream ?? null;
                if ($sk) $securedStreams[$sk] = true;
            }
        }

        // ── Operation start: no minimum cash to hold before it (phase 6, as Vero) ──
        $operationStartIdx = OperationStart::monthIndex($study, $studyMonths);

        // ── Running totals ────────────────────────────────────────────
        $cumCash    = $obCash;   // tracks ending cash balance month by month
        $cumODA     = $openingODA;

        // ═════════════════════════════════════════════════════════════
        //  MAIN LOOP
        // ═════════════════════════════════════════════════════════════
        foreach ($studyMonths as $idx => $ym) {
            $r   = &$m[$ym];

            // ── GA rates for this month ───────────────────────────────
            $cbeCorridorPct = MonthlySeries::valueAt($cbeCorridorArr, $idx, 22.0);   // a month with nothing saved takes the month before
            $cbeChangesPct  = MonthlySeries::valueAt($cbeChangesArr, $idx, 0.0);
            $netCbePct      = $cbeCorridorPct + $cbeChangesPct;           // e.g. 22.0
            $odaMarginPct   = MonthlySeries::valueAt($odaMarginArr, $idx, 2.75);
            $odaMonthlyRate = ($netCbePct + $odaMarginPct) / 100 / 12;   // the bank account runs on months: rate ÷ 12
            $creditIntPct   = MonthlySeries::valueAt($creditIntArr, $idx, 16.0);
            $creditMonthlyRate = $creditIntPct / 100 / 12;

            // ── Minimum Cash Balance — three-component formula ────────────────
            // Component 1: Fixed floor amount
            $minCashFixed = MonthlySeries::valueAt($minCashFixedArr, $idx, 0.0);

            // Component 2: % of next N months' total disbursements
            $cashDisbPct = MonthlySeries::valueAt($cashDisbPctArr, $idx, 0.0) / 100;
            $futureDisbursements = 0.0;
            for ($fwd = 1; $fwd <= $cashDisbLookAhead; $fwd++) {
                $fwdIdx = $idx + $fwd;
                if ($fwdIdx < count($studyMonths)) {
                    $fwdYm = $studyMonths[$fwdIdx];
                    // Sum all stream new disbursements for that forward month
                    foreach ($loanStreams as $sk) {
                        $futureDisbursements += (float) ($m[$fwdYm]["{$sk}_new_disbursements"] ?? 0);
                    }
                }
            }
            $minCashFromDisb = $futureDisbursements * $cashDisbPct;

            // Component 3: % of next N months' total costs & expenses
            // Costs = manpower (gross) + all expense CF items. The bank installments are not costs to cover: they are
            // paid from the client collections that run with them (decided in phase 4, as Vero's Study::getTotalExpenses).
            $cashCostsPct = MonthlySeries::valueAt($cashCostsPctArr, $idx, 0.0) / 100;
            $futureCosts = 0.0;
            for ($fwd = 1; $fwd <= $cashCostsLookAhead; $fwd++) {
                $fwdIdx = $idx + $fwd;
                if ($fwdIdx < count($studyMonths)) {
                    $fwdYm = $studyMonths[$fwdIdx];
                    $fwdR  = $m[$fwdYm];
                    // Salaries (gross payroll)
                    $futureCosts += (float) ($fwdR['manpower_gross_cost'] ?? 0);
                    // All expense lines (stored positive by ExpensesAggregator)
                    foreach ($expenseLines as $line) {
                        $futureCosts += abs((float) ($fwdR[$line['cf_key']] ?? 0));
                    }
                    // (the bank funding payment used to be added here, but it is set later in this loop, so it was always 0)
                }
            }
            $minCashFromCosts = $futureCosts * $cashCostsPct;

            // Before the business starts operating there is no minimum to hold, so no overdraft is drawn for it (only to
            // keep the cash from going below zero), as Vero, whose minimum cash only covers the operation months
            if ($idx < $operationStartIdx) {
                $minCashFixed = $minCashFromDisb = $minCashFromCosts = 0.0;
            }

            // Final minimum cash = sum of all three components
            $minCash = $minCashFixed + $minCashFromDisb + $minCashFromCosts;

            $extraEquity    = (float) ($extraEquityJson[$ym]  ?? 0.0);

            // ═══════════════════════════════════════════════════════════
            //  PASS A — ODA STATEMENT
            //  Must run before CF so that oda_funding_cost is correct
            // ═══════════════════════════════════════════════════════════

            // A1. ODA Beginning Balance
            $r['oda_beginning_balance'] = $cumODA;

            // A2. ODA Withdrawals this month (new drawdowns from all 3 ODA streams
            //     PLUS extra ODA withdrawal — we compute extra ODA below in the
            //     policy section; for now set from stream drawdowns only; extra is
            //     added back at the end of this month's loop)
            $streamOdaDrawdowns = ($r['direct_factoring_oda_received'] ?? 0)
                                + ($r['consumer_finance_oda_received'] ?? 0)
                                + ($r['micro_finance_oda_received']    ?? 0)
                                + ($r['sukuk_oda_received']            ?? 0);   // the ODA's share of a sukuk bought (round 3)
            // Extra ODA withdrawal will be computed after we know the cash shortfall
            // We will add it to oda_withdrawals at the end of the loop (A7 below)

            // A3. ODA Settlements — surplus cash directed to settle ODA.
            //     We cannot compute this until we know the pre-policy cumulative cash.
            //     We use $cumCash (the running balance from the *previous* month)
            //     as the base for this month's surplus assessment.
            //     Full settlement computation is deferred to the policy section (B).

            // ═══════════════════════════════════════════════════════════
            //  PASS B — OPERATING CASH FLOWS (before policy)
            // ═══════════════════════════════════════════════════════════

            // B1. Negate expense CF keys (ExpensesAggregator stores them positive)
            $totalExpCF = 0;
            foreach ($expenseLines as $line) {
                $raw = ($r[$line['cf_key']] ?? 0);
                $r[$line['cf_key']] = -abs($raw);
                $totalExpCF        += $raw;
            }

            // B2. Surplus cash interest income: on the month's average balance, after the overdraft is repaid (C2)

            // B3. Cash & Bank Beginning Balance (display row)
            $r['cf_cash_beginning_balance'] = $cumCash;

            // B4. Collections per stream
            //
            // For most streams: collection = principal_collected + interest_income + admin_fee_income
            //   (interest is paid as cash alongside principal each period)
            //
            // For Direct Factoring: collection = face_value_collected + admin_fee_income
            //   The discount fee (interest) is DEFERRED REVENUE — it is embedded in the face value
            //   and is NOT a separate cash receipt. The client pays back the full face value at
            //   maturity. principal_collected already holds face_value_collected after the aggregator.
            //   interest_income (discount_fee_recognised) is a P&L accrual only — NOT cash.
            // B4. Collections per stream
            //
            // Admin fees are split into a SEPARATE CF row (cf_admin_fee_collection)
            // so management can see fee income distinctly from principal+interest recovery.
            //
            // For Direct Factoring: collection = face_value_collected (no separate interest —
            //   the discount fee is DEFERRED REVENUE embedded in the face value and NOT
            //   a separate cash receipt). Admin fee is added to the admin fee row.
            //
            // For all other streams: collection = principal_collected + interest_income.
            //   (interest is paid as cash alongside principal each period.)
            //   Admin fee goes to the separate admin fee row.
            $totalCollections = 0;
            $totalAdminFees   = 0;
            foreach ($loanStreams as $sk) {
                $adminFee = (float) ($r["{$sk}_admin_fee_income"] ?? 0);
                $totalAdminFees += $adminFee;

                // $m already has the securitized cohort's amounts removed by the aggregator.
                // Just read $m directly — the remaining values are the non-securitized cohorts.
                if ($sk === 'direct_factoring') {
                    $streamColl = (float) ($r['direct_factoring_principal_collected'] ?? 0);
                } elseif ($sk === 'portfolio_mortgage') {
                    $streamColl = (float) ($r['portfolio_mortgage_principal_collected'] ?? 0);
                } elseif ($sk === 'sukuk') {
                    // sukuk bought (round 3): the distributions received on their payment dates; the face value repaid
                    // at maturity is an investing cash flow (the user's decision), below
                    $streamColl = (float) ($r['sukuk_cash_received'] ?? 0);
                } else {
                    $streamColl = (float) ($r["{$sk}_principal_collected"] ?? 0)
                                + (float) ($r["{$sk}_interest_income"]     ?? 0);
                }
                $r["cf_collection_{$sk}"] = $streamColl;
                $totalCollections        += $streamColl;
            }
            if (in_array('securitization', $streams)) {
                $totalCollections += (float) ($r['collection_revenue'] ?? 0);
            }
            $r['cf_admin_fee_collection'] = $totalAdminFees;
            $r['cf_total_collections']    = $totalCollections;

            // B5. Disbursements per stream
            $totalDisb = 0;
            foreach ($loanStreams as $sk) {
                if ($sk === 'sukuk') {
                    // the price of the sukuk bought is an investing cash flow (round 3, the user's decision), below
                    $r['cf_disbursement_sukuk'] = 0.0;
                    continue;
                }
                $r["cf_disbursement_{$sk}"] = -($r["{$sk}_new_disbursements"] ?? 0);
                $totalDisb                 +=  ($r["{$sk}_new_disbursements"] ?? 0);
            }
            $r['cf_total_disbursements'] = -$totalDisb;

            // B6. Bank funding received (MTL drawdowns) per stream.
            // The share of a disbursement the bank does not fund is paid from the company's own cash; when the cash
            // runs short, the minimum-cash policy below draws on the overdraft (C3). It used to be booked as new
            // shareholder capital every month (disbursement − bank loan), which nobody had decided, made idle cash
            // earn interest, and funded ODA-funded loans twice (found comparing with Vero, fix A). Only the equity the
            // user enters on the results page is capital (cf_extra_equity_injection). The per-stream keys stay at 0
            // for the statements' rows and the actuals.
            $totalBankFunding = 0;
            foreach ($loanStreams as $sk) {
                $recv = ($r["{$sk}_bank_loan_received"] ?? 0);
                $r["cf_bank_received_{$sk}"] = $recv;
                $totalBankFunding           += $recv;
                $r["cf_equity_injection_{$sk}"] = 0.0;
            }
            $r['cf_total_bank_funding_received']  = $totalBankFunding;
            $r['cf_total_portfolio_equity_injection'] = 0.0;

            // B7. ODA drawdowns received (stream-level — NOT extra ODA yet)
            $totalODAReceived = 0;
            foreach ($loanStreams as $sk) {
                $recv = ($r["{$sk}_oda_received"] ?? 0);
                $r["cf_oda_received_{$sk}"] = $recv;
                $totalODAReceived           += $recv;
            }
            // cf_total_oda_received will be updated after extra ODA is computed (C3)

            // B8. Bank funding repayment + interest (one combined outflow)
            // bank_funding_cash = actual cash interest paid (fullBankPayment on payment months only)
            // bank_funding_cost = P&L accrual slice (every month) — NOT used for CF
            // For securitized streams: the bank loan was settled at securitization date via
            // cf_securitization_settlement — no further principal or interest payments occur.
            // The aggregator already zeroed bank_funding_repayment and bank_funding_cash for
            // those streams, so the formula below naturally produces zero for them.
            $r['cf_bank_funding_payment'] = -(($r['bank_funding_repayment'] ?? 0)
                                            + ($r['bank_funding_cash']      ?? 0));

            // B9. Securitization cash flows — four separate Operating lines
            // NPV proceeds: cash inflow received from the SPV (positive)
            // Settlement expense: penalty fee paid to early-settle bank loans (outflow)
            // MTL principal: full outstanding bank loan principal repaid to bank (outflow)
            // Sec expense:   cash fee paid in securitization month (outflow)
            $r['cf_securitization_npv']           =  ($r['cf_securitization_npv']           ?? 0);
            $r['cf_securitization_settlement']    = -($r['cf_securitization_settlement']    ?? 0);
            $r['cf_securitization_mtl_principal'] = -($r['cf_securitization_mtl_principal'] ?? 0);
            $r['cf_securitization_expense']       = -($r['cf_securitization_expense']       ?? 0);
            // the custody fee of the sukuk bought, paid in its month (round 3)
            $r['cf_sukuk_custody_fee_paid']       = -(float) ($r['sukuk_custody_fee'] ?? 0);

            // B10. Other operating
            $r['cf_manpower_paid'] = -($r['manpower_net_salary'] ?? 0);

            // Salary Tax & Social Insurance: recognised in month N, paid in month N+1.
            // Read the PREVIOUS month's recognised amounts and pay them as cash this month.
            // Month 1 has nothing to pay (no prior month in the study).
            $prevYm = $idx > 0 ? $studyMonths[$idx - 1] : null;
            $r['cf_salary_tax_paid'] = $prevYm
                ? -abs((float) ($m[$prevYm]['manpower_salary_tax'] ?? 0))
                : 0.0;
            $r['cf_social_ins_paid'] = $prevYm
                ? -abs((float) ($m[$prevYm]['manpower_social_ins'] ?? 0))
                : 0.0;

            $r['cf_expenses_paid'] = -$totalExpCF;
            // the withholding kept from the expense payments, paid to the tax authority quarterly (ExpensesAggregator)
            $r['cf_withhold_tax_paid'] = -(float) ($r['withhold_tax_paid'] ?? 0);
            $r['cf_tax_paid']      = -($r['tax_paid'] ?? 0);

            // B11. ODA settlements placeholder (computed in section C)
            $r['cf_oda_settlements'] = 0;

            // B12. OB operating CF items
            $obPortfolioPrincipal = (float) ($obPortfolioPrincipalByMonth[$ym] ?? 0);
            $obPortfolioInterest  = (float) ($obPortfolioInterestByMonth[$ym]  ?? 0);
            $obOtherDebSettle     = (float) ($obOtherDebSettleByMonth[$ym]     ?? 0);
            $obOtherCredPay       = (float) ($obOtherCredPayByMonth[$ym]       ?? 0);
            $obLtInvestDiv        = (float) ($obLtInvestDivByMonth[$ym]        ?? 0);

            $r['cf_ob_other_deb_settled'] = $obOtherDebSettle;
            $r['cf_ob_other_cred_paid']   = $obOtherCredPay;

            // Dedicated named CF keys for OB portfolio collections
            $r['cf_ob_portfolio_principal_collected'] = $obPortfolioPrincipal;
            $r['cf_ob_portfolio_interest_collected']  = $obPortfolioInterest;
            // Dedicated named CF key for OB LT investment dividends
            $r['cf_ob_lt_invest_dividends'] = $obLtInvestDiv;

            // OB portfolio collections feed into cf_total_collections as a combined amount
            $obPortfolioCash = $obPortfolioPrincipal + $obPortfolioInterest;

            // B13. Net Operating (before settlements & extra ODA — updated in C)
            // cf_admin_fee_collection is added separately here (not inside cf_total_collections)
            // to prevent double-counting.
            $operatingBase = $r['cf_total_collections']
                + ($r['cf_admin_fee_collection'] ?? 0)
                + $r['cf_total_disbursements']
                + $r['cf_total_bank_funding_received']
                + $totalODAReceived
                + $r['cf_bank_funding_payment']
                + ($r['cf_securitization_npv']           ?? 0)
                + ($r['cf_securitization_settlement']    ?? 0)
                + ($r['cf_securitization_mtl_principal'] ?? 0)
                + ($r['cf_securitization_expense']       ?? 0)
                + $r['cf_sukuk_custody_fee_paid']
                + $r['cf_manpower_paid']
                + $r['cf_salary_tax_paid']
                + $r['cf_social_ins_paid']
                + $r['cf_expenses_paid']
                + $r['cf_withhold_tax_paid']
                + $r['cf_tax_paid']
                + $obPortfolioCash       // OB portfolio principal + interest collected
                + $obOtherDebSettle      // OB other debtors collected
                - $obOtherCredPay        // OB other creditors paid
                + ($r['cf_ob_corridor_change']      ?? 0)  // OB corridor change gain/(loss) — operating inflow/outflow
                + ($r['cf_micro_finance_setup_fee'] ?? 0); // MF setup fees — operating inflow

            // ── INVESTING ─────────────────────────────────────────────
            // OB asset settlements = cash inflows in investing
            $obLtInvestSettle  = (float) ($obLtInvestSettleByMonth[$ym]  ?? 0);
            $obOtherLtSettle   = (float) ($obOtherLtSettleByMonth[$ym]   ?? 0);
            $obRouSettle       = 0.0;   // no cash: the right-of-use asset is amortised (fix R1)
            $r['cf_ob_lt_invest_settled'] = $obLtInvestSettle;
            $r['cf_ob_other_lt_settled']  = $obOtherLtSettle;
            $r['cf_ob_rou_settled']       = $obRouSettle;

            $r['cf_capex']         = -($r['cf_fa_supplier_payment'] ?? 0);
            // sukuk bought (round 3, the user's decision): the price paid and the face value repaid at maturity
            $r['cf_sukuk_purchase'] = -(float) ($r['sukuk_new_disbursements']   ?? 0);
            $r['cf_sukuk_matured']  =  (float) ($r['sukuk_principal_collected'] ?? 0);
            $r['cf_net_investing'] =   $r['cf_capex']
                                     + $r['cf_sukuk_purchase']
                                     + $r['cf_sukuk_matured']
                                     + $obLtInvestSettle
                                     + $obLtInvestDiv      // OB LT investment dividends received
                                     + $obOtherLtSettle
                                     + $obRouSettle;

            // ── FINANCING ─────────────────────────────────────────────
            // OB financing items: LT bank loan installments + interest,
            // lease rent payments + interest, other LT liab settlements, dividends
            $obLtBankInstall   = (float) ($obLtBankInstallByMonth[$ym]    ?? 0);
            $obLtBankInterest  = (float) ($obLtBankInterestByMonth[$ym]   ?? 0);
            $obLeaseRentPay    = (float) ($obLeaseRentPayByMonth[$ym]     ?? 0);
            $obOtherLtLiabPay  = (float) ($obOtherLtLiabPayByMonth[$ym]  ?? 0);
            $obDivPay          = (float) ($obDivByMonth[$ym]              ?? 0);

            $r['cf_ob_other_lt_liab_paid'] = $obOtherLtLiabPay;
            $r['cf_ob_dividends_paid']     = $obDivPay;

            // Dedicated named CF keys for OB LT bank loan and lease rent
            $r['cf_ob_lt_bank_loan_paid']     = $obLtBankInstall;
            $r['cf_ob_lt_bank_interest_paid'] = $obLtBankInterest;
            $r['cf_ob_lease_rent_paid']       = $obLeaseRentPay;  // total cash payment (principal + interest)

            $r['cf_net_financing'] = ($r['cf_fa_loan_drawdown']                  ?? 0)
                                   - ($r['cf_fa_loan_repayment']                 ?? 0)
                                   - ($r['cf_fa_loan_interest']                  ?? 0)
                                   + ($r['cf_fa_equity_injection']               ?? 0)
                                   + ($r['cf_total_portfolio_equity_injection']  ?? 0)
                                   + $extraEquity
                                   - $obLtBankInstall
                                   - $obLtBankInterest
                                   - $obLeaseRentPay
                                   - $obOtherLtLiabPay
                                   - $obDivPay
                                   // ── Profit Distribution payments (April of following year) ──
                                   // Amounts written by FinancialResultsAggregator (Pass 3).
                                   // Stored as positive; negated here as cash outflows.
                                   - ($r['cf_employee_profit_share_paid']   ?? 0)
                                   - ($r['cf_shareholders_first_div_paid']  ?? 0)
                                   - ($r['cf_board_profit_share_paid']      ?? 0)
                                   - ($r['cf_shareholders_div_paid']        ?? 0)
                                   // ── Sukuk Issuance CF (Financing section) ─────────────
                                   // Proceeds: inflow (positive) — cash raised from issuing Sukuk
                                   // Distribution paid, principal repaid, issuance cost: outflows (negative)
                                   // Stored positive in DB by SukukProjectionController; negated here.
                                   + ($r['cf_sukuk_proceeds_received']      ?? 0)
                                   - ($r['cf_sukuk_distribution_paid']      ?? 0)
                                   - ($r['cf_sukuk_principal_repaid']       ?? 0)
                                   - ($r['cf_sukuk_issuance_cost_cash']     ?? 0);

            // ═══════════════════════════════════════════════════════════
            //  PASS C — MINIMUM CASH BALANCE POLICY
            // ═══════════════════════════════════════════════════════════

            // Net cash before policy = cumCash + Operating + Investing + Financing, before the interest of the month.
            // extraEquity is already inside cf_net_financing — do NOT add again here.
            $netBeforePolicy = $cumCash
                + $operatingBase
                + $r['cf_net_investing']
                + $r['cf_net_financing'];

            $r['cf_min_cash_balance']            = $minCash;
            $r['cf_min_cash_fixed']              = $minCashFixed;
            $r['cf_min_cash_from_disbursements'] = $minCashFromDisb;
            $r['cf_min_cash_from_costs']         = $minCashFromCosts;
            $r['cf_extra_equity_injection'] = $extraEquity;   // always record what user entered

            // C1. Surplus → ODA Settlement
            // The cash above the minimum repays the overdraft, up to what is owed on it: the opening balance and this
            // month's drawdowns (as Vero). A month that draws the overdraft for a disbursement while it has cash to
            // spare repays it at once; it used to keep the drawdown, paying overdraft interest on it while the cash
            // earned the credit rate.
            $odaSettlement      = 0.0;
            $extraODAWithdrawal = 0.0;

            $odaOwed = $cumODA + $streamOdaDrawdowns;
            if ($netBeforePolicy > $minCash && $odaOwed > 0) {
                $odaSettlement = min($netBeforePolicy - $minCash, $odaOwed);
            }

            // C2. Surplus cash interest: credit rate ÷ 12 × the month's average balance, (opening + cash before
            // interest) ÷ 2, nothing when the average is negative
            $cashBeforeInterest = $netBeforePolicy - $odaSettlement;
            $surplusInterest    = round(max(0.0, ($cumCash + $cashBeforeInterest) / 2) * $creditMonthlyRate, 2);
            $r['surplus_cash_interest_income'] = $surplusInterest;
            $r['cf_surplus_cash_interest']     = $surplusInterest;  // cash inflow

            // C2b. Shortfall → Extra ODA Withdrawal at the month end
            // (equity was already fully applied above — ODA covers what's still missing)
            $cashAfterInterest = $cashBeforeInterest + $surplusInterest;
            if ($cashAfterInterest < $minCash) {
                $extraODAWithdrawal = $minCash - $cashAfterInterest;   // ODA covers the full remaining gap
            }

            // C3. Write policy rows
            $r['cf_oda_settlements']    = -$odaSettlement;     // outflow
            $r['cf_extra_oda_withdrawal'] = $extraODAWithdrawal; // inflow

            // C4. Update total ODA received (stream + extra)
            $r['cf_total_oda_received'] = $totalODAReceived + $extraODAWithdrawal;

            // C5. Net operating (final, including settlements and extra ODA)
            $r['cf_net_operating'] = $operatingBase
                + $surplusInterest
                + $r['cf_oda_settlements']
                + $extraODAWithdrawal;

            // C6. Net change = Operating + Investing + Financing
            // (extraEquity is already inside cf_net_financing — do NOT add again here)
            $r['cf_net_change'] = $r['cf_net_operating']
                + $r['cf_net_investing']
                + $r['cf_net_financing'];

            // C7. Cumulative cash (ending balance)
            $cumCash += $r['cf_net_change'];
            $r['cf_cumulative_cash']  = $cumCash;
            $r['cf_net_after_policy'] = $cumCash;

            // ═══════════════════════════════════════════════════════════
            //  PASS A (continued) — Complete ODA Statement
            // ═══════════════════════════════════════════════════════════

            // A2 (final). ODA Withdrawals = stream drawdowns + extra ODA withdrawal
            $r['oda_withdrawals'] = $streamOdaDrawdowns + $extraODAWithdrawal;

            // A3 (final). ODA Settlements
            $r['oda_settlements'] = $odaSettlement;

            // A4. ODA Total Dues = Beginning + Withdrawals − Settlements
            $r['oda_total_dues'] = $r['oda_beginning_balance']
                                 + $r['oda_withdrawals']
                                 - $r['oda_settlements'];

            // A5. ODA Interest = ODA rate ÷ 12 × the month's average balance: (opening + the balance after this month's
            //     drawdowns and repayment) ÷ 2. The extra withdrawal comes at the month end: no interest this month.
            $odaBeforeInterest = $r['oda_beginning_balance'] + $streamOdaDrawdowns - $odaSettlement;
            $odaInterest = round(($r['oda_beginning_balance'] + $odaBeforeInterest) / 2 * $odaMonthlyRate, 2);
            $r['oda_interest_expense'] = $odaInterest;

            // A6. Extra ODA Withdrawal (already computed above)
            $r['oda_extra_withdrawal'] = $extraODAWithdrawal;

            // A7. ODA End Balance = Total Dues + Interest
            $odaEndBalance      = $r['oda_total_dues'] + $odaInterest;
            $r['oda_end_balance'] = $odaEndBalance;

            // A8. Write ODA interest back as the authoritative oda_funding_cost
            //     This overwrites any stream-level values. The P&L pass (which runs
            //     AFTER this method) will use this correct figure.
            $r['oda_funding_cost'] = $odaInterest;

            // A9. ODA End Balance feeds bs_oda (BalanceSheetBuilder reads it directly)
            $r['bs_oda'] = $odaEndBalance;

            // Advance running ODA balance for next month
            $cumODA = $odaEndBalance;

            unset($r); // critical — avoid PHP reference bug
        }
    }
}