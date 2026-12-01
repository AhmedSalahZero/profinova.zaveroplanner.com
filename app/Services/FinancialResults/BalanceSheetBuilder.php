<?php

namespace App\Services\FinancialResults;

use Illuminate\Support\Facades\DB;

/**
 * BalanceSheetBuilder
 *
 * Builds all bs_* keys on the monthly array, month by month,
 * using the opening balance row + P&L data already populated.
 *
 * IMPORTANT: Must run AFTER CashFlowBuilder, because:
 *   - bs_oda   is already set by CashFlowBuilder (ODA Statement end balance)
 *   - tax_paid is already set by CashFlowBuilder (BalanceSheetBuilder reads it)
 *   - oda_funding_cost is already correct (set by CashFlowBuilder ODA pass)
 *
 * Usage:
 *   (new BalanceSheetBuilder())->build($m, $study, $studyMonths, $ga, $taxRate);
 */
class BalanceSheetBuilder
{
    public function build(
        array  &$m,
        object $study,
        array  $studyMonths,
        array  $ga,
        float  $taxRate
    ): void {
        $ob = OpeningSchedules::capped(DB::table('study_opening_balances')
            ->where('financial_study_id', $study->id)
            ->first());   // every schedule stopped at its balance (OpeningSchedules)

        $streams = json_decode($study->products ?? '[]', true) ?? [];

        // ── Securitization ────────────────────────────────────────────
        // outstanding_portfolio is already reduced in $m by FinancialResultsAggregator.
        // BalanceSheetBuilder reads $m directly — same as income statement reads interest_income.
        // Only secLoanReduction is needed here (bank loan balance at sec date).
        $secLoanReduction = [];
        if (in_array('securitization', $streams)) {
            $secResults = DB::table('securitization_results')
                ->where('study_id', $study->id)
                ->get();
            foreach ($secResults as $sr) {
                $secYm = substr($sr->securitization_date ?? '', 0, 7);
                if (!$secYm) continue;

                // bank_facility_balance_at_sec = bank principal + accrued bank interest at secYm-1.
                // For BS loan reduction we need principal ONLY — the accrued interest is a CF
                // settlement item, not a loan principal. Using the full amount would over-reduce
                // bs_portfolio_loans and incorrectly eat into non-securitized cohorts' balance.
                // Derive: bankPrincipal = bank_facility_balance_at_sec − bs_accrued_expense at (secYm-1).
                // bs_accrued_expense at secYm-1 is already stored in cohort_monthly_data.
                $cohortData    = json_decode($sr->cohort_monthly_data ?? '{}', true) ?? [];
                $prevYm        = \Carbon\Carbon::parse($sr->securitization_date)->subMonth()->format('Y-m');
                $accruedExpAtSec = (float) ($cohortData[$prevYm]['bs_accrued_expense'] ?? 0);
                $bankPrincipalAtSec = max(0.0, (float) ($sr->bank_facility_balance_at_sec ?? 0) - $accruedExpAtSec);

                foreach ($studyMonths as $ym) {
                    if ($ym < $secYm) continue;
                    $secLoanReduction[$ym] = ($secLoanReduction[$ym] ?? 0) + $bankPrincipalAtSec;
                }
            }
        }


        $ob_cash    = $ob ? (float) ($ob->cash_bank ?? 0) : 0;
        $obEquity   = $ob ? $this->decodeJson($ob->equity_data,      []) : [];
        $obLiabs    = $ob ? $this->decodeJson($ob->liabilities_data,  []) : [];
        $obPortfolio = $ob ? $this->decodeJson($ob->portfolio,        []) : [];
        $obFAs       = $ob ? $this->decodeJson($ob->fixed_assets,     []) : [];

        $openingPaidUpCapital = (float) ($obEquity['paid_up_capital']   ?? 0);
        $openingLegalReserve  = (float) ($obEquity['legal_reserve']     ?? 0);
        $openingFRAReserve    = (float) ($obEquity['fra_reserve']       ?? 0);
        $openingGenReserve    = (float) ($obEquity['general_reserve']   ?? 0);
        $openingRetained      = (float) ($obEquity['retained_earnings'] ?? 0);

        $openingPortfolioLoans = (float) ($obLiabs['portfolio_loans_amount'] ?? 0);

        // ── Fixed Assets — KEYS match what Vue saves ──────────────────
        // Vue saves: gross_amount, accum_dep (NOT gross_fa / accumulated_depreciation)
        $openingGrossFA  = 0;
        $openingAccumDep = 0;
        foreach ($obFAs as $fa) {
            $openingGrossFA  += (float) ($fa['gross_amount'] ?? 0);
            $openingAccumDep += (float) ($fa['accum_dep']    ?? 0);
        }

        // ── Opening Portfolio ─────────────────────────────────────────
        $openingPortfolioOutstanding = (float) ($obPortfolio['performing']['amount']     ?? 0)
                                     + (float) ($obPortfolio['non_performing']['amount'] ?? 0);

        // Opening ECL reserve seed — sum of ecl_amount from both buckets
        $openingEclReserve = (float) ($obPortfolio['performing']['ecl_amount']     ?? 0)
                           + (float) ($obPortfolio['non_performing']['ecl_amount'] ?? 0);

        // Portfolio principal collections per month (reduces bs_portfolio)
        // Stored as [{month: 'Jan 2025', amount: X}, ...]
        $obPortfolioPrincipalByMonth = [];
        foreach ([$obPortfolio['performing'] ?? [], $obPortfolio['non_performing'] ?? []] as $bucket) {
            foreach ($bucket['principal_schedule'] ?? [] as $slot) {
                $mo = $slot['month'] ?? null;
                if ($mo) {
                    $obPortfolioPrincipalByMonth[$mo] = ($obPortfolioPrincipalByMonth[$mo] ?? 0)
                                                      + (float) ($slot['amount'] ?? 0);
                }
            }
        }

        // ── Opening static assets — opening balance then schedule-driven reductions ──
        $obAssetLtInvest         = 0;
        $obLtInvestSettleByMonth = [];
        foreach ($this->decodeJson($ob->lt_investments ?? null, []) as $item) {
            $obAssetLtInvest += (float) ($item['amount'] ?? 0);
            foreach ($item['settlement_schedule'] ?? [] as $slot) {
                $mo = $slot['month'] ?? null;
                if ($mo) $obLtInvestSettleByMonth[$mo] = ($obLtInvestSettleByMonth[$mo] ?? 0) + (float) ($slot['amount'] ?? 0);
            }
        }

        $obAssetOtherLt          = 0;
        $obOtherLtSettleByMonth  = [];
        foreach ($this->decodeJson($ob->other_lt_assets ?? null, []) as $item) {
            $obAssetOtherLt += (float) ($item['amount'] ?? 0);
            foreach ($item['settlement_schedule'] ?? [] as $slot) {
                $mo = $slot['month'] ?? null;
                if ($mo) $obOtherLtSettleByMonth[$mo] = ($obOtherLtSettleByMonth[$mo] ?? 0) + (float) ($slot['amount'] ?? 0);
            }
        }

        $obAssetROU              = 0;
        $obRouSettleByMonth      = [];
        foreach ($this->decodeJson($ob->rou_assets ?? null, []) as $item) {
            $obAssetROU += (float) ($item['amount'] ?? 0);
            foreach ($item['settlement_schedule'] ?? [] as $slot) {
                $mo = $slot['month'] ?? null;
                if ($mo) $obRouSettleByMonth[$mo] = ($obRouSettleByMonth[$mo] ?? 0) + (float) ($slot['amount'] ?? 0);
            }
        }

        $obAssetOtherDeb             = 0;
        $obOtherDebSettleByMonth     = [];
        foreach ($this->decodeJson($ob->other_debtors ?? null, []) as $item) {
            $obAssetOtherDeb += (float) ($item['amount'] ?? 0);
            foreach ($item['settlement_schedule'] ?? [] as $slot) {
                $mo = $slot['month'] ?? null;
                if ($mo) $obOtherDebSettleByMonth[$mo] = ($obOtherDebSettleByMonth[$mo] ?? 0) + (float) ($slot['amount'] ?? 0);
            }
        }

        // ── Opening static liabilities — schedule-driven reductions ───
        $obLiabOtherCred             = 0;
        $obOtherCredSettleByMonth    = [];
        foreach ($this->decodeJson($ob->other_creditors ?? null, []) as $item) {
            $obLiabOtherCred += (float) ($item['amount'] ?? 0);
            foreach ($item['settlement_schedule'] ?? [] as $slot) {
                $mo = $slot['month'] ?? null;
                if ($mo) $obOtherCredSettleByMonth[$mo] = ($obOtherCredSettleByMonth[$mo] ?? 0) + (float) ($slot['amount'] ?? 0);
            }
        }

        $obLiabLtBankLoans           = 0;
        $obLtBankInstallByMonth      = [];   // principal repayments → reduce BS liability
        $obLtBankInterestByMonth     = [];   // interest expense → P&L + CF
        foreach ($this->decodeJson($ob->lt_bank_loans ?? null, []) as $item) {
            $obLiabLtBankLoans += (float) ($item['amount'] ?? 0);
            foreach ($item['installment_schedule'] ?? [] as $slot) {
                $mo = $slot['month'] ?? null;
                if ($mo) $obLtBankInstallByMonth[$mo] = ($obLtBankInstallByMonth[$mo] ?? 0) + (float) ($slot['amount'] ?? 0);
            }
            foreach ($item['interest_schedule'] ?? [] as $slot) {
                $mo = $slot['month'] ?? null;
                if ($mo) $obLtBankInterestByMonth[$mo] = ($obLtBankInterestByMonth[$mo] ?? 0) + (float) ($slot['amount'] ?? 0);
            }
        }

        $obLiabOtherLt                  = 0;
        $obOtherLtLiabSettleByMonth     = [];
        foreach ($this->decodeJson($ob->other_lt_liabilities ?? null, []) as $item) {
            $obLiabOtherLt += (float) ($item['amount'] ?? 0);
            foreach ($item['settlement_schedule'] ?? [] as $slot) {
                $mo = $slot['month'] ?? null;
                if ($mo) $obOtherLtLiabSettleByMonth[$mo] = ($obOtherLtLiabSettleByMonth[$mo] ?? 0) + (float) ($slot['amount'] ?? 0);
            }
        }

        $obLiabLeaseRent                = 0;
        $obLeaseRentPayByMonth          = [];   // total cash payments (principal + interest) → reduce BS liability
        $obLeaseRentInterestByMonth     = [];   // interest expense → added back to BS liability + P&L + CF
        foreach ($this->decodeJson($ob->lease_rent_liabilities ?? null, []) as $item) {
            $obLiabLeaseRent += (float) ($item['amount'] ?? 0);
            foreach ($item['rent_schedule'] ?? [] as $slot) {
                $mo = $slot['month'] ?? null;
                if ($mo) $obLeaseRentPayByMonth[$mo] = ($obLeaseRentPayByMonth[$mo] ?? 0) + (float) ($slot['amount'] ?? 0);
            }
            foreach ($item['interest_schedule'] ?? [] as $slot) {
                $mo = $slot['month'] ?? null;
                if ($mo) $obLeaseRentInterestByMonth[$mo] = ($obLeaseRentInterestByMonth[$mo] ?? 0) + (float) ($slot['amount'] ?? 0);
            }
        }

        // Retained earnings dividend distribution (CF outflow)
        $obRetainedDivByMonth = [];
        $obEquityData = $ob ? $this->decodeJson($ob->equity_data, []) : [];
        foreach ($obEquityData['retained_earnings_dividend_schedule'] ?? [] as $slot) {
            $mo = $slot['month'] ?? null;
            if ($mo) $obRetainedDivByMonth[$mo] = ($obRetainedDivByMonth[$mo] ?? 0) + (float) ($slot['amount'] ?? 0);
        }

        // ── Running cumulative values ─────────────────────────────────
        $cumNetProfit      = 0;
        $cumLegalReserve   = $openingLegalReserve;
        $cumFRAReserve     = $openingFRAReserve;
        $cumGenReserve     = $openingGenReserve;
        $cumRetained       = $openingRetained;
        $cumAccumDep       = $openingAccumDep;
        $cumGrossFA        = $openingGrossFA;
        $cumCash           = $ob_cash;
        $cumPortfolioLoans = $openingPortfolioLoans;
        $cumObPortfolioLoans = $openingPortfolioLoans;  // OB portion only — reduces per repayment schedule
        $cumTaxPayable        = 0;
        $prevYearTaxPayable   = 0.0;
        $cumFASupplierPayable = 0.0;
        $cumFABankLoan        = 0.0;
        $cumExtraEquity       = 0.0;
        $cumSalaryTaxPayable  = 0.0;
        $cumSocialInsPayable  = 0.0;
        // ── Profit Distribution running payables ──────────────────────
        $cumEmpPSPayable      = 0.0;  // Employee Profit Share payable
        $cumSh1DivPayable     = 0.0;  // Shareholders First Dividend payable
        $cumBoardPSPayable    = 0.0;  // Board of Directors Profit Share payable
        $cumShDivPayable      = 0.0;  // Shareholders Cash Dividend payable
        $cumPaidUpCapital     = $openingPaidUpCapital; // tracks additions from shares dividends

        // ── Running BS balances for schedule-driven OB accounts ───────
        // Assets (start at opening amount, reduce as schedules pay out)
        $cumObLtInvest   = $obAssetLtInvest;
        $cumObOtherLt    = $obAssetOtherLt;
        $cumObROU        = $obAssetROU;
        $cumObOtherDeb   = $obAssetOtherDeb;
        // OB portfolio outstanding (separate from study-period portfolio)
        $cumObPortfolio  = $openingPortfolioOutstanding;
        // Liabilities (start at opening amount, reduce as schedules pay out)
        $cumObOtherCred      = $obLiabOtherCred;
        $cumObLtBankLoans    = $obLiabLtBankLoans;
        $cumObOtherLtLiab    = $obLiabOtherLt;
        $cumObLeaseRent      = $obLiabLeaseRent;

        // Opening balance principal repay schedule (from liabilities_data JSON)
        // Vue stores schedules as [{month:'Jan 2025', amount:X}] — convert to keyed map.
        $obLiabsData            = $ob ? $this->decodeJson($ob->liabilities_data, []) : [];
        $principalRepaySchedule = $this->toMonthMap($obLiabsData['portfolio_loans_principal_schedule'] ?? []);

        foreach ($studyMonths as $miIdx => $ym) {
            $r = &$m[$ym];

            // ── Fixed Assets ─────────────────────────────────────────
            $cumGrossFA  += $r['new_fa_additions'];
            $cumAccumDep += $r['total_depreciation'];

            $r['bs_gross_fa']  = $cumGrossFA;
            $r['bs_accum_dep'] = $cumAccumDep;
            $r['bs_net_fa']    = max(0, $cumGrossFA - $cumAccumDep);

            // ── OB schedule reductions — applied FIRST so BS shows correct balance ──
            // Assets: reduce by settlement amounts due this month
            $obLtInvestSettle  = (float) ($obLtInvestSettleByMonth[$ym]       ?? 0);
            $obOtherLtSettle   = (float) ($obOtherLtSettleByMonth[$ym]        ?? 0);
            $obRouSettle       = (float) ($obRouSettleByMonth[$ym]            ?? 0);
            $obOtherDebSettle  = (float) ($obOtherDebSettleByMonth[$ym]       ?? 0);
            $cumObLtInvest    -= $obLtInvestSettle;
            $cumObLtInvest     = max(0, $cumObLtInvest);
            $cumObOtherLt     -= $obOtherLtSettle;
            $cumObOtherLt      = max(0, $cumObOtherLt);
            $cumObROU         -= $obRouSettle;
            $cumObROU          = max(0, $cumObROU);
            $cumObOtherDeb    -= $obOtherDebSettle;
            $cumObOtherDeb     = max(0, $cumObOtherDeb);

            // Liabilities: reduce by payments due this month
            $obOtherCredSettle  = (float) ($obOtherCredSettleByMonth[$ym]     ?? 0);
            $obOtherLtLiabSettle= (float) ($obOtherLtLiabSettleByMonth[$ym]   ?? 0);
            $cumObOtherCred    -= $obOtherCredSettle;
            $cumObOtherCred     = max(0, $cumObOtherCred);
            $cumObOtherLtLiab  -= $obOtherLtLiabSettle;
            $cumObOtherLtLiab   = max(0, $cumObOtherLtLiab);

            // LT Bank Loans: reduce by installment (principal) payment
            $obLtBankInstall   = (float) ($obLtBankInstallByMonth[$ym]        ?? 0);
            $cumObLtBankLoans -= $obLtBankInstall;
            $cumObLtBankLoans  = max(0, $cumObLtBankLoans);

            // Lease Rent Liabilities (IFRS 16):
            // End Balance = Opening Balance + Interest - Total Cash Payment
            // rent_schedule = total cash payment (principal + interest combined)
            // interest_schedule = interest portion (unwinding of discount)
            // Net effect = reduction by principal only, computed via gross amounts.
            $obLeaseRentPay      = (float) ($obLeaseRentPayByMonth[$ym]      ?? 0);
            $obLeaseRentInterest = (float) ($obLeaseRentInterestByMonth[$ym] ?? 0);
            $cumObLeaseRent     += $obLeaseRentInterest;
            $cumObLeaseRent     -= $obLeaseRentPay;
            $cumObLeaseRent      = max(0, $cumObLeaseRent);

            // OB portfolio: reduce by principal collections this month
            $obPrincipalThisMonth = (float) ($obPortfolioPrincipalByMonth[$ym] ?? 0);
            $cumObPortfolio      -= $obPrincipalThisMonth;
            $cumObPortfolio       = max(0, $cumObPortfolio);

            // ── OB P&L items — NOTE ───────────────────────────────────────
            // ob_lt_bank_loan_interest, fa_loan_interest_expense, and ob_lease_rent_interest
            // are now computed in FinancialResultsAggregator (before EBT) from the OB JSON.
            // BalanceSheetBuilder must NOT write them again — that would double-count them.
            // Reading the already-correct values here for reference only (no writes).

            // ── Portfolio ─────────────────────────────────────────────
            // Per-stream bs_portfolio_{sk} values are computed in the loop below.
            // Global bs_portfolio is derived as their sum + OB portfolio — no separate
            // accumulation needed. Securitization correctness flows naturally because
            // each stream already has the cohort's outstanding subtracted by the aggregator.
            $r['bs_ob_portfolio'] = max(0, $cumObPortfolio);
            // NOTE: $r['bs_portfolio'] is assigned AFTER the per-stream loop below.

            // ECL reserve: accumulates monthly provisions, released when a stream is securitized.
            // ecl_release_securitization is set by FinancialResultsAggregator in the securitization
            // month equal to the full accumulated ECL balance for the securitized stream —
            // this drains bs_ecl_reserve to zero for that cohort.
            $prevEclReserve      = ($miIdx === 0)
                ? $openingEclReserve
                : ($m[$studyMonths[$miIdx - 1]]['bs_ecl_reserve'] ?? $openingEclReserve);
            $eclRelease = (float) ($r['ecl_release_securitization'] ?? 0);
            $r['bs_ecl_reserve'] = max(0, $prevEclReserve + $r['ecl_provision'] - $eclRelease);

            // ── Per-stream portfolio breakdown ────────────────────────
            // FinancialResultsAggregator already writes {sk}_outstanding_portfolio
            // as the correct post-securitization value — it subtracts the securitized
            // cohort's exact outstanding each month. Reading it directly (rather than
            // accumulating prevBalance + newDisb − collections) is the same pattern
            // the Income Statement uses for interest_income: trust the aggregator.
            //
            // DF and PM are the only exceptions — their BS value is face value, not
            // net disbursement, so we keep the accumulation approach for those two.
            $streamPortfolioKeys = [
                'leasing', 'ijara_mortgage', 'direct_factoring', 'reverse_factoring',
                'portfolio_mortgage', 'consumer_finance', 'sukuk', 'micro_finance',
            ];
            foreach ($streamPortfolioKeys as $sk) {
                if ($sk === 'direct_factoring') {
                    // DF: BS uses face value — accumulate via face_value_disbursed / face_value_collected
                    $prevSkPortfolio = ($miIdx === 0)
                        ? 0.0
                        : ($m[$studyMonths[$miIdx - 1]]["bs_portfolio_{$sk}"] ?? 0.0);
                    $r["bs_portfolio_{$sk}"] = max(0.0,
                        $prevSkPortfolio
                        + (float) ($r['df_face_value_disbursed']              ?? 0)
                        - (float) ($r['direct_factoring_principal_collected'] ?? 0)
                    );
                } elseif ($sk === 'portfolio_mortgage') {
                    // PM: BS uses face value — accumulate via face_value_disbursed / face_value_collected
                    $prevSkPortfolio = ($miIdx === 0)
                        ? 0.0
                        : ($m[$studyMonths[$miIdx - 1]]["bs_portfolio_{$sk}"] ?? 0.0);
                    $r["bs_portfolio_{$sk}"] = max(0.0,
                        $prevSkPortfolio
                        + (float) ($r['pm_face_value_disbursed']               ?? 0)
                        - (float) ($r['portfolio_mortgage_principal_collected'] ?? 0)
                    );
                } else {
                    // All other streams: read directly from aggregator's outstanding_portfolio.
                    // The aggregator already subtracted any securitized cohort's outstanding,
                    // so this value is exact — no accumulation error, no securitization leakage.
                    $r["bs_portfolio_{$sk}"] = max(0.0,
                        (float) ($r["{$sk}_outstanding_portfolio"] ?? 0)
                    );
                }
            }

            // Global bs_portfolio = OB portfolio + sum of all per-stream study-period portfolios
            $studyPortfolioSum = 0.0;
            foreach ($streamPortfolioKeys as $sk) {
                $studyPortfolioSum += (float) ($r["bs_portfolio_{$sk}"] ?? 0);
            }
            $r['bs_portfolio'] = max(0, $r['bs_ob_portfolio'] + $studyPortfolioSum);

            // ── Tax Payable ───────────────────────────────────────────
            $ymMonth = (int) substr($ym, 5, 2);
            $cumTaxPayable += $r['income_tax'];
            if ($ymMonth === 12) {
                $prevYearTaxPayable += $cumTaxPayable;
                $cumTaxPayable       = 0;
            }
            if ($ymMonth === 4 && $prevYearTaxPayable > 0) {
                $r['tax_paid']      = $prevYearTaxPayable;
                $prevYearTaxPayable = 0;
            } else {
                $r['tax_paid'] = 0;
            }
            $r['bs_tax_payable'] = $prevYearTaxPayable + $cumTaxPayable;

            // ── FA Supplier Payable ───────────────────────────────────
            $cumFASupplierPayable += $r['new_fa_additions'];
            $cumFASupplierPayable -= $r['cf_fa_supplier_payment'];
            $cumFASupplierPayable  = max(0, $cumFASupplierPayable);
            $r['bs_fa_supplier_payable'] = $cumFASupplierPayable;

            // ── FA Bank Loan Balance ──────────────────────────────────
            $cumFABankLoan += $r['cf_fa_loan_drawdown'];
            $cumFABankLoan -= $r['cf_fa_loan_repayment'];
            $cumFABankLoan  = max(0, $cumFABankLoan);
            $r['bs_fa_bank_loan'] = $cumFABankLoan;

            // ── Salary & Social Insurance Payable ─────────────────────
            $cumSalaryTaxPayable += (float) ($r['manpower_salary_tax'] ?? 0);
            $cumSalaryTaxPayable -= abs((float) ($r['cf_salary_tax_paid'] ?? 0));
            $cumSocialInsPayable += (float) ($r['manpower_social_ins']   ?? 0);
            $cumSocialInsPayable -= abs((float) ($r['cf_social_ins_paid']   ?? 0));
            $r['bs_salary_tax_payable'] = max(0.0, $cumSalaryTaxPayable);
            $r['bs_social_ins_payable'] = max(0.0, $cumSocialInsPayable);

            // ── Portfolio Loans ───────────────────────────────────────
            $principalRepayThisMonth = (float) ($principalRepaySchedule[$ym] ?? 0);
            // OB loan portion: starts at opening amount, reduces by OB repayment schedule only
            $cumObPortfolioLoans    -= $principalRepayThisMonth;
            $cumObPortfolioLoans     = max(0, $cumObPortfolioLoans);
            $r['bs_ob_portfolio_loans'] = $cumObPortfolioLoans;
            // Combined: OB loans + new study-period loans.
            // NOTE: $principalRepayThisMonth (OB repayments) is already inside bank_funding_repayment
            // (added by the aggregator). Do NOT subtract it again here — that was the double-subtraction bug.
            $cumPortfolioLoans      += (float) ($r['cf_total_bank_funding_received']       ?? 0);
            $cumPortfolioLoans      -= (float) ($r['portfolio_mortgage_bank_loan_received'] ?? 0);
            $cumPortfolioLoans      += (float) ($r['bank_funding_capitalised']             ?? 0);   // capitalised grace: unpaid bank interest joins the loan
            $cumPortfolioLoans      -= (float) ($r['bank_funding_repayment']               ?? 0);
            $cumPortfolioLoans      -= (float) ($r['df_bank_principal_repaid']             ?? 0);
            $cumPortfolioLoans       = max(0, $cumPortfolioLoans);
            $pmLoanClosing           = (float) ($r['pm_bank_loan_closing']                 ?? 0);
            // Subtract securitized bank balance (exact balance at sec date, held constant from sec month)
            $secLoanRed              = (float) ($secLoanReduction[$ym]                     ?? 0);
            $r['bs_portfolio_loans'] = max(0, $cumPortfolioLoans + $pmLoanClosing - $secLoanRed);

            // ── Accrued Revenue / Expense (pre-computed by stream controllers) ─
            $r['bs_accrued_revenue'] = (float) ($r['bs_accrued_revenue'] ?? 0);
            $r['bs_accrued_expense'] = (float) ($r['bs_accrued_expense'] ?? 0);

            // ── Cash ─────────────────────────────────────────────────
            $r['bs_cash'] = $r['cf_cumulative_cash'];

            // ── Extra Equity Injections ───────────────────────────────
            // Only the capital the user enters (results page): disbursements and assets are paid from cash (fix A).
            $cumExtraEquity += (float) ($r['cf_extra_equity_injection']            ?? 0);
            $r['bs_extra_equity_injections'] = $cumExtraEquity;

            // ── Equity ────────────────────────────────────────────────
            $cumNetProfit += $r['net_profit'];
            // Legal and FRA Reserves: the December transfers computed by FinancialResultsAggregator from the year's
            // profit (the FRA reserve used to be computed here from December's profit only — fix K2)
            $legalResMonthly = (float) ($r['legal_reserve_transfer'] ?? 0);
            $fraResMonthly   = (float) ($r['fra_reserve_transfer']   ?? 0);
            $cumNetProfit   -= ($legalResMonthly + $fraResMonthly);
            $cumLegalReserve += $legalResMonthly;
            $cumFRAReserve   += $fraResMonthly;

            // ── Profit Distribution — January: recognise new payables / capital ──
            // These amounts were written into $m by FinancialResultsAggregator's Pass 3.
            $newEmpPS       = (float) ($r['employee_profit_share']         ?? 0);
            $newSh1Div      = (float) ($r['shareholders_first_dividend']   ?? 0);
            $newBoardPS     = (float) ($r['board_profit_share']            ?? 0);
            $newShDivCash   = (float) ($r['shareholders_dividend_cash']    ?? 0);
            $newShDivShares = (float) ($r['shareholders_dividend_shares']  ?? 0);

            if ($newEmpPS + $newSh1Div + $newBoardPS + $newShDivCash + $newShDivShares > 0) {
                // Remove total distribution from cumNetProfit (retained earnings / net profit period)
                $totalDistribution = $newEmpPS + $newSh1Div + $newBoardPS + $newShDivCash + $newShDivShares;
                $cumNetProfit -= $totalDistribution;
                // Build up new payables
                $cumEmpPSPayable  += $newEmpPS;
                $cumSh1DivPayable += $newSh1Div;
                $cumBoardPSPayable += $newBoardPS;
                $cumShDivPayable  += $newShDivCash;
                // Shares dividend: add to paid-up capital immediately
                $cumPaidUpCapital += $newShDivShares;
            }

            // ── Profit Distribution — April: liabilities paid, clear payables ──
            $paidEmpPS    = (float) ($r['cf_employee_profit_share_paid']   ?? 0);
            $paidSh1Div   = (float) ($r['cf_shareholders_first_div_paid']  ?? 0);
            $paidBoardPS  = (float) ($r['cf_board_profit_share_paid']      ?? 0);
            $paidShDiv    = (float) ($r['cf_shareholders_div_paid']        ?? 0);
            $cumEmpPSPayable   = max(0.0, $cumEmpPSPayable   - $paidEmpPS);
            $cumSh1DivPayable  = max(0.0, $cumSh1DivPayable  - $paidSh1Div);
            $cumBoardPSPayable = max(0.0, $cumBoardPSPayable - $paidBoardPS);
            $cumShDivPayable   = max(0.0, $cumShDivPayable   - $paidShDiv);

            $r['bs_employee_profit_share_payable']  = $cumEmpPSPayable;
            $r['bs_shareholders_first_div_payable'] = $cumSh1DivPayable;
            $r['bs_board_profit_share_payable']     = $cumBoardPSPayable;
            $r['bs_shareholders_div_payable']       = $cumShDivPayable;

            // A distribution of the opening retained earnings leaves them in its month, as Vero (the cash flow pays it then).
            // They stayed whole while the cash went out, so the balance sheet was out by every distribution paid.
            $cumRetained -= $obRetainedDivByMonth[$ym] ?? 0;

            $r['bs_legal_reserve']     = $cumLegalReserve;
            $r['bs_fra_reserve']       = $cumFRAReserve;
            $r['bs_paid_up_capital']   = $cumPaidUpCapital;
            $r['bs_general_reserve']   = $cumGenReserve;
            $r['bs_retained_earnings'] = $cumRetained;
            $r['bs_net_profit_period'] = $cumNetProfit;

            $r['bs_total_equity'] = $cumPaidUpCapital
                + $cumExtraEquity
                + $cumLegalReserve
                + $cumFRAReserve
                + $cumGenReserve
                + $cumRetained
                + $cumNetProfit;

            // ── OB static asset/liability BS assignments ──────────────
            // All cumulative variables are already reduced above — assign now.
            $r['bs_lt_investments']         = $cumObLtInvest;
            $r['bs_other_lt_assets']        = $cumObOtherLt;
            $r['bs_rou_assets']             = $cumObROU;
            $r['bs_ob_other_debtors']       = $cumObOtherDeb;  // OB portion as named sub-row
            $r['bs_other_debtors']          = ($r['bs_other_debtors']  ?? 0) + $cumObOtherDeb;
            $r['bs_ob_other_creditors']     = $cumObOtherCred; // OB portion as named sub-row
            $r['bs_other_creditors']        = ($r['bs_other_creditors'] ?? 0) + $cumObOtherCred;
            $r['bs_lt_bank_loans']          = $cumObLtBankLoans;
            $r['bs_other_lt_liabilities']   = $cumObOtherLtLiab;
            $r['bs_lease_rent_liabilities'] = $cumObLeaseRent;

            // ── Totals ────────────────────────────────────────────────
            $r['bs_total_assets'] = $r['bs_net_fa']
                + $r['bs_portfolio']
                - $r['bs_ecl_reserve']
                + $r['bs_accrued_revenue']
                + $r['bs_cash']
                + $r['bs_lt_investments']
                + $r['bs_other_lt_assets']
                + $r['bs_rou_assets']
                + $r['bs_other_debtors']
                + (float) ($r['bs_vat_recoverable'] ?? 0);   // deductible VAT on expenses (ExpensesAggregator)

            $r['bs_total_liabilities'] = $r['bs_portfolio_loans']
                + $r['bs_oda']
                + $r['bs_fa_supplier_payable']
                + $r['bs_fa_bank_loan']
                + $r['bs_tax_payable']
                + $r['bs_salary_tax_payable']
                + $r['bs_social_ins_payable']
                + $r['bs_accrued_expense']
                + $r['bs_deferred_revenue']
                + $r['bs_other_creditors']
                + (float) ($r['bs_withhold_tax_payable'] ?? 0)   // withholding kept from expense payments (ExpensesAggregator)
                + $r['bs_lt_bank_loans']
                + $r['bs_other_lt_liabilities']
                + $r['bs_lease_rent_liabilities']
                // Profit Distribution payables (recognised Jan, paid Apr)
                + $r['bs_employee_profit_share_payable']
                + $r['bs_shareholders_first_div_payable']
                + $r['bs_board_profit_share_payable']
                + $r['bs_shareholders_div_payable']
                // Sukuk Issuance liabilities — written monthly by FinancialResultsAggregator
                // as stock values read directly from sukuk_issuance_projection_results.
                // BalanceSheetBuilder does not compute them — it just includes them in totals.
                + (float) ($r['bs_sukuk_liability']    ?? 0)
                + (float) ($r['bs_accrued_sukuk_dist'] ?? 0);

            $r['bs_total_liab_equity'] = $r['bs_total_liabilities'] + $r['bs_total_equity'];
            $r['bs_check']             = $r['bs_total_assets'] - $r['bs_total_liab_equity'];

            unset($r); // critical — avoid reference bug
        }
    }

    // ─────────────────────────────────────────────────────────────────────
    //  Helpers
    // ─────────────────────────────────────────────────────────────────────

    /**
     * Convert Vue schedule array [{month:'Jan 2025', amount:X}, ...]
     * to a keyed map ['Jan 2025' => X, ...] for O(1) lookup in the loop.
     */
    private function toMonthMap(array $slots): array
    {
        $map = [];
        foreach ($slots as $s) {
            $mo = $s['month'] ?? null;
            if ($mo) $map[$mo] = ($map[$mo] ?? 0) + (float) ($s['amount'] ?? 0);
        }
        return $map;
    }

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