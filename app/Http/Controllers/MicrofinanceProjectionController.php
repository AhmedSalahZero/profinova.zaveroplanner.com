<?php

namespace App\Http\Controllers;

use App\Support\StudyPeriod;
use App\Support\OperationStart;
use App\Support\MonthlySeries;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Carbon\Carbon;
use App\Services\LoanEngine;
use App\Services\MicrofinanceLoanSchedule;
use App\Services\StudySectionStatus;
use App\Services\SecuritizationCalculator;
use App\Support\SalaryGrossUp;
use Illuminate\Validation\ValidationException;

class MicrofinanceProjectionController extends Controller
{
    /**
     * The loans of a product in a month: the loan officers' cases × the product's share, with no rounding (round 2, the
     * user's decision, as Vero: 2,740 cases × 8 % = 219.2 loans, so 219.2 × 16,782 = 3,678,614 lent; rounded to 219 it
     * was 3,675,258). The contract counts by product keep the fraction too, as Vero's (cost per contract).
     */
    private static function productLoans(float $cases, float $mixPct): float
    {
        return $cases * $mixPct;
    }

    // ══════════════════════════════════════════════════════════════════════════
    //  HELPERS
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

    /**
     * The microfinance bank lending margin (% a year) of every month, under the key the General Assumptions page saves
     * it: "Microfinance MTLs Banks Lending Margin %" is margin_micro. The engine used to read margin_micro_finance, which
     * the page never writes, so every bank-funded microfinance loan was priced at the 3 % default whatever was entered
     * (fix H1). margin_micro_finance is still read when margin_micro is missing. The securitization rebuild uses it too.
     *
     * @return array<int, float|int|string>
     */
    public static function bankMargins(array $ga): array
    {
        return (array) ($ga['margin_micro'] ?? $ga['margin_micro_finance'] ?? []);
    }

    /**
     * The ODA lending rate (% a year) of every month = Net CBE corridor % + "ODAs Banks Lending Margin Rate %"
     * from the General Assumptions (the same rule the ODA Statement of the Financial Results uses).
     * It is derived, never typed: whatever ODA rate was saved earlier on the funding page is ignored.
     */
    private function odaRatesFromGA(array $ga, int $totalMonths): array
    {
        $cbe    = $this->buildCbeRates($ga, $totalMonths);          // fractions, e.g. 0.22
        $margin = $ga['odas_margin'] ?? [];
        $rates  = [];
        for ($i = 0; $i < $totalMonths; $i++) {
            $rates[] = round($cbe[$i] * 100 + (float)($margin[$i] ?? 2.75), 4);   // e.g. 24.75
        }
        return $rates;
    }

    /**
     * Flat-rate to decreasing-rate (IRR) conversion.
     * Standard Egyptian microfinance convention.
     */
    public static function flatToDecreasing(float $flatAnnualPct, int $tenor): float
    {
        if ($tenor <= 0 || $flatAnnualPct <= 0) return 0.0;
        $n   = $tenor;
        $pmt = ($flatAnnualPct / 100 / 12) + (1.0 / $n);
        $irr = $flatAnnualPct / 100 / 12;
        for ($i = 0; $i < 200; $i++) {
            if (abs($irr) < 1e-12) break;
            $disc = pow(1 + $irr, -$n);
            $f    = $pmt * (1 - $disc) / $irr - 1.0;
            $df   = $pmt * (
                ($n * $disc / ($irr * (1 + $irr)))
                - (1 - $disc) / ($irr * $irr)
            );
            if (abs($df) < 1e-14) break;
            $irr_new = $irr - $f / $df;
            if ($irr_new <= 0) $irr_new = $irr / 2;
            if (abs($irr_new - $irr) < 1e-12) { $irr = $irr_new; break; }
            $irr = $irr_new;
        }
        return $irr * 12;
    }

    /**
     * Build LoanEngine corridor_changes for bank loan only.
     * Client loans are NOT affected by corridor changes.
     *
     * The list starts at the loan's own disbursement month ($fromMonth) and every change is dated from the
     * STUDY start (same as Leasing): a loan disbursed in March meets a July CBE change in July.
     */
    private function buildBankCorridorChanges(array $cbeRates, float $margin, Carbon $studyStart, int $fromMonth = 0): array
    {
        $changes  = [];
        $prevRate = null;
        foreach ($cbeRates as $mi => $rate) {
            if ($mi < $fromMonth) continue;
            // $rate and $margin are already fractions (e.g. 0.22, 0.03)
            // LoanEngine::applyCorridorChanges() sums corridor_rate + margin directly
            // and uses the result as a decimal annual rate — so keep as fractions.
            $combinedRate = round($rate + $margin, 6);
            if ($prevRate === null || $combinedRate !== $prevRate) {
                $changeDate = $studyStart->copy()->addMonths($mi)->startOfMonth();
                $changes[]  = [
                    'date'          => $changeDate->format('Y-m-d'),
                    'corridor_rate' => $rate,    // fraction e.g. 0.22
                    'margin'        => $margin,  // fraction e.g. 0.03
                ];
                $prevRate = $combinedRate;
            }
        }
        return $changes;
    }

    /**
     * Apply early-payment bundling to a raw LoanEngine client schedule.
     *
     * For earlyCount = N: the first N payment installments are combined into
     * a single "Early" row placed right after the disbursement row, and the
     * remaining rows are re-numbered from 1 and dated N months earlier, as calculate() books them (fix H3; they used
     * to keep their original dates). The funding/bank schedule is NEVER passed through this method — it is always
     * unmodified.
     */
    private function applyEarlyPaymentToSchedule(array $rawSchedule, int $earlyCount): array
    {
        if ($earlyCount <= 0) return $rawSchedule;

        $disbRows    = array_values(array_filter($rawSchedule, fn($r) => ($r['row_type'] ?? '') === 'disbursement'));
        $paymentRows = array_values(array_filter($rawSchedule, fn($r) => ($r['row_type'] ?? '') !== 'disbursement'));

        if (empty($paymentRows)) return $rawSchedule;

        $bundleCount      = min($earlyCount, count($paymentRows));
        $earlyInterest    = 0.0;
        $earlyPrincipal   = 0.0;
        $earlyInstallment = 0.0;
        $earlyOpening     = (float)($paymentRows[0]['opening_balance'] ?? 0);

        for ($ei = 0; $ei < $bundleCount; $ei++) {
            $earlyInterest    += (float)($paymentRows[$ei]['interest'] ?? $paymentRows[$ei]['interest_payment'] ?? 0);
            $earlyPrincipal   += (float)($paymentRows[$ei]['principal'] ?? 0);
            $earlyInstallment += (float)($paymentRows[$ei]['installment'] ?? 0);
        }
        $earlyClosing = (float)($paymentRows[$bundleCount - 1]['closing_balance'] ?? 0);
        $earlyDate    = $disbRows[0]['date'] ?? ($paymentRows[0]['date'] ?? null);

        $earlyRow = [
            'row_type'        => 'payment',
            'period'          => 'E',
            'date'            => $earlyDate,
            'period_end'      => $earlyDate,
            'period_label'    => 'Early (' . $bundleCount . ' installments)',
            'opening_balance' => round($earlyOpening, 2),
            'closing_balance' => round($earlyClosing, 2),
            'interest'        => round($earlyInterest, 2),
            'interest_payment'=> 0.0,
            'principal'       => round($earlyPrincipal, 2),
            'installment'     => round($earlyInstallment, 2),
            'is_early_bundle' => true,
        ];

        $remaining = [];
        $periodNum = 1;
        for ($ri = $bundleCount; $ri < count($paymentRows); $ri++) {
            $r           = $paymentRows[$ri];
            $r['period'] = $periodNum++;
            foreach (['date', 'period_end'] as $dateKey) {
                if (!empty($r[$dateKey])) {
                    $r[$dateKey] = Carbon::parse($r[$dateKey])->subMonthsNoOverflow($bundleCount)->format('Y-m-d');
                }
            }
            $remaining[] = $r;
        }

        return array_merge($disbRows, [$earlyRow], $remaining);
    }

    /**
     * Get branch staff titles from settings.
     * Returns array of ['id', 'title'] from manpower_titles table
     * filtered by those flagged as branch staff.
     */
    private function getBranchStaffTitles(int $companyId): array
    {
        // Only branch staff titles (is_branch_title = true)
        // net_salary is entered per-study in the hiring grid, not stored in settings
        // cost_center is fetched here so calculate() can accumulate into the correct cc key
        $titles = DB::table('manpower_titles')
            ->where('company_id', $companyId)
            ->where('is_branch_title', true)
            ->orderBy('sort_order')
            ->get(['id', 'title_name', 'cost_center'])
            ->map(fn($t) => (object)[
                'id'          => $t->id,
                'title'       => $t->title_name,
                'cost_center' => $t->cost_center ?? 'admin_general',
            ])
            ->toArray();

        if (empty($titles)) {
            return [
                (object)['id' => 0, 'title' => 'Branch Manager',       'cost_center' => 'admin_general'],
                (object)['id' => 0, 'title' => 'Team Leader',          'cost_center' => 'cost_of_service'],
                (object)['id' => 0, 'title' => 'Senior Loan Officer',  'cost_center' => 'cost_of_service'],
                (object)['id' => 0, 'title' => 'Loan Officer',         'cost_center' => 'cost_of_service'],
                (object)['id' => 0, 'title' => 'Accountant',           'cost_center' => 'admin_general'],
                (object)['id' => 0, 'title' => 'Admin Assistance',     'cost_center' => 'admin_general'],
                (object)['id' => 0, 'title' => 'Security Officer',     'cost_center' => 'admin_general'],
            ];
        }
        return $titles;
    }

    /**
     * Get loan officer titles only (subset of branch staff).
     * Identifies them by title containing "loan officer" (case-insensitive).
     */
    private function getLoanOfficerTitles(int $companyId): array
    {
        $titles = DB::table('manpower_titles')
            ->where('company_id', $companyId)
            ->where('is_branch_title', true)
            ->where(function($q) {
                $q->whereRaw('LOWER(title_name) LIKE ?', ['%loan officer%'])
                  ->orWhereRaw('LOWER(title_name) LIKE ?', ['%loan%officer%']);
            })
            ->orderBy('sort_order')
            ->get(['id', 'title_name'])
            ->map(fn($t) => (object)[
                'id'    => $t->id,
                'title' => $t->title_name,
            ])
            ->toArray();

        if (empty($titles)) {
            return [
                (object)['id' => 0, 'title' => 'Senior Loan Officer'],
                (object)['id' => 0, 'title' => 'Loan Officer'],
            ];
        }
        return $titles;
    }

    /**
     * Get expense categories that have at least one item tagged is_branch_expense = true.
     * Returns [{id, name, items: [{id, name}]}]
     */
    private function getBranchExpenseCategories(int $companyId): array
    {
        $categories = DB::table('expense_categories')
            ->where('company_id', $companyId)
            ->orderBy('id')
            ->get(['id', 'category_name']);

        $items = DB::table('expense_items')
            ->join('expense_categories', 'expense_items.expense_category_id', '=', 'expense_categories.id')
            ->where('expense_categories.company_id', $companyId)
            ->where('expense_items.is_branch_expense', true)
            ->orderBy('expense_items.id')
            ->get(['expense_items.id', 'expense_items.item_name', 'expense_items.expense_category_id']);

        // Group items by category_id
        $itemsByCategory = [];
        foreach ($items as $item) {
            $itemsByCategory[(int)$item->expense_category_id][] = [
                'id'   => $item->id,
                'name' => $item->item_name,
            ];
        }

        // Only include categories that actually have branch items
        $result = [];
        foreach ($categories as $cat) {
            $catItems = $itemsByCategory[(int)$cat->id] ?? [];
            if (!empty($catItems)) {
                $result[] = [
                    'id'    => $cat->id,
                    'name'  => $cat->category_name,
                    'items' => $catItems,
                ];
            }
        }

        return $result;
    }

    /**
     * Get the count of existing branches where start_date <= study start date.
     */
    private function getExistingBranchCount(int $companyId, string $studyStartDate): int
    {
        return DB::table('company_branches')
            ->where('company_id', $companyId)
            ->where(function($q) use ($studyStartDate) {
                $q->whereNull('start_date')
                  ->orWhere('start_date', '<=', $studyStartDate);
            })
            ->count();
    }

    // ══════════════════════════════════════════════════════════════════════════
    //  A — INDEX (Existing Branches page)
    //  Routing: GET /sales/microfinance
    //  Reads planning_mode from config → redirects if by_branch or by_category
    // ══════════════════════════════════════════════════════════════════════════

    public function index($companyId, $studyId)
    {
        [$company, $study] = $this->resolveStudy($companyId, $studyId);

        $revenueStreams   = json_decode($study->products ?? '[]', true) ?? [];
        $sectionStatuses  = StudySectionStatus::forStudy((int) $studyId);
        $totalMonths      = StudyPeriod::months($study);   // to December of the last year (round 3, as Vero)
        $ga               = $this->getGA($study);

        // ── Load config ───────────────────────────────────────────────────────
        $config = DB::table('microfinance_projection_configs')
            ->where('study_id', $studyId)
            ->first();

        // ── Planning mode: read from study's general_assumptions (saved by Create.vue)
        //    Fall back to config, then default to all_branches
        $planningMode = $ga['micro_mode']
            ?? ($config->planning_mode ?? 'all_branches');

        // ── Only redirect if by_branch → Branch Status page ──────────────────
        if ($planningMode === 'by_branch') {
            return redirect()->route(
                'company.financial-studies.sales-projection.micro-finance.branch-status',
                ['company' => $companyId, 'study' => $studyId]
            );
        }

        // ── Auto-count existing branches from settings ────────────────────────
        $studyStartDate   = $study->study_start_date ?? now()->startOfYear()->toDateString();
        $existingBranchCount = (int)($config->existing_branches_count ?? $this->getExistingBranchCount($companyId, $studyStartDate));

        // ── Settings: branch staff and loan officer titles ────────────────────
        $branchStaffTitles = $this->getBranchStaffTitles($companyId);
        $loanOfficerTitles = $this->getLoanOfficerTitles($companyId);

        // ── MF Products from settings ─────────────────────────────────────────
        $mfProducts = DB::table('microfinance_products')
            ->where('company_id', $companyId)
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->get(['id', 'name'])
            ->toArray();

        // ── Saved rows ────────────────────────────────────────────────────────
        $savedRows = DB::table('microfinance_projection_rows')
            ->where('study_id', $studyId)
            ->where('scope_type', 'all_branches')
            ->orderBy('row_order')
            ->get()
            ->map(fn($r) => [
                'id'                               => $r->id,
                'product_name'                     => $r->product_name,
                'tenor_months'                     => (int) $r->tenor_months,
                'grace_months'                     => (int) $r->grace_months,
                'early_payment_installments_count' => (int) $r->early_payment_installments_count,
                'funded_by'                        => $r->funded_by,
                'flat_rate_monthly'                => json_decode($r->flat_rate_monthly, true) ?? [],
                'product_mix_monthly'              => json_decode($r->product_mix_monthly ?? 'null', true) ?? [],
                'avg_amount_monthly'               => json_decode($r->avg_amount_monthly, true) ?? [],
                'setup_fee_rate_monthly'           => json_decode($r->setup_fee_rate_monthly ?? 'null', true),
                'setup_fee_duration_monthly'       => json_decode($r->setup_fee_duration_monthly ?? 'null', true),
            ])
            ->toArray();

        // ── Saved manpower & loan officers ────────────────────────────────────
        $savedManpowerRaw = $config ? json_decode($config->manpower_hiring ?? '[]', true) : [];
        $savedLOfficersRaw = $config ? json_decode($config->loan_officers_hiring ?? '[]', true) : [];

        // ── Saved global rates (from config) ──────────────────────────────────
        $savedGlobalRates = [
            'admin_fee' => json_decode($config->admin_fee_monthly ?? 'null', true) ?? array_fill(0, $totalMonths, 1),
            'ecl_rate'  => json_decode($config->ecl_rate_monthly ?? 'null', true)  ?? array_fill(0, $totalMonths, 1),
        ];

        // ── Branch expenses ───────────────────────────────────────────────────
        $branchExpenses = DB::table('microfinance_branch_expenses')
            ->where('study_id', $studyId)
            ->where('scope_type', 'all_branches')
            ->orderBy('row_order')
            ->get()
            ->map(fn($e) => (array) $e)
            ->toArray();

        // ── Branch expense categories (from Company Settings, is_branch_expense = true) ──
        $branchExpenseCategories = $this->getBranchExpenseCategories($companyId);

        // ── Saved results — existing branches only ───────────────────────────────
        $savedResults = DB::table('microfinance_projection_results')
            ->where('study_id', $studyId)
            ->where('source', 'existing')
            ->orderBy('month_index')
            ->get()
            ->map(fn($r) => (array) $r)
            ->toArray();

        return Inertia::render('FinancialStudies/Sales/MicrofinanceProjection', [
            'company'            => $company,
            'study'              => $study,
            'branch'             => null,
            'revenueStreams'     => $revenueStreams,
            'sectionStatuses'    => $sectionStatuses,
            'planningMode'       => $planningMode,
            'scopeType'          => 'all_branches',
            'scopeId'            => null,
            'existingBranchCount'=> $existingBranchCount,
            'mfProducts'         => $mfProducts,
            'branchStaffTitles'  => $branchStaffTitles,
            'loanOfficerTitles'  => $loanOfficerTitles,
            'savedRows'          => $savedRows,
            'savedManpower'      => $savedManpowerRaw,
            'savedLoanOfficers'  => $savedLOfficersRaw,
            'branchExpenses'     => $branchExpenses,
            'branchExpenseCategories' => $branchExpenseCategories,
            'savedGlobalRates'   => $savedGlobalRates,
            'savedResults'       => $savedResults,
            'gaMarginMf'         => self::bankMargins($ga) ?: array_fill(0, $totalMonths, 3),
            'totalMonths'        => $totalMonths,
        ]);
    }


    // ══════════════════════════════════════════════════════════════════════════

    public function save(Request $request, $companyId, $studyId)
    {
        [$company, $study] = $this->resolveStudy($companyId, $studyId);

        $totalMonths = StudyPeriod::months($study);   // to December of the last year (round 3, as Vero)
        $scopeType   = $request->input('scope_type', 'all_branches');

        // Nobody is hired and nothing is lent before the operation start (round 2, as Vero's microfinance page, which shows
        // the operation months only); the staff at the start (initial count) stay. The page locks those months.
        OperationStart::rejectBefore($study, (array) $request->input('loan_officers', []), 'hiring', 'loan officers hired', 'loan_officers');
        OperationStart::rejectBefore($study, (array) $request->input('loan_officers', []), 'cases', 'cases per officer', 'loan_officers');
        OperationStart::rejectBefore($study, (array) $request->input('manpower', []), 'hiring', 'staff hired', 'manpower');

        // ── Upsert config ─────────────────────────────────────────────────────
        DB::table('microfinance_projection_configs')
            ->updateOrInsert(
                ['study_id' => $studyId],
                [
                    'existing_branches_count' => (int) $request->input('existing_branches_count', 0),
                    'admin_fee_monthly'        => json_encode($request->input('admin_fee_monthly', array_fill(0, $totalMonths, 1))),
                    'ecl_rate_monthly'         => json_encode($request->input('ecl_rate_monthly', array_fill(0, $totalMonths, 1))),
                    'manpower_hiring'          => json_encode($request->input('manpower', [])),
                    'loan_officers_hiring'     => json_encode($request->input('loan_officers', [])),
                    'updated_at'               => now(),
                    'created_at'               => now(),
                ]
            );

        // ── Delete + re-insert rows ───────────────────────────────────────────
        DB::table('microfinance_projection_rows')
            ->where('study_id', $studyId)
            ->where('scope_type', $scopeType)
            ->delete();

        foreach ($request->input('rows', []) as $order => $row) {
            DB::table('microfinance_projection_rows')->insert([
                'study_id'                          => $studyId,
                'scope_type'                        => $scopeType,
                'row_order'                         => $order,
                'product_name'                      => $row['product_name'] ?? '',
                'tenor_months'                      => (int)($row['tenor_months'] ?? 12),
                'grace_months'                      => 0,   // a microfinance loan has no grace period (phase 4)
                'early_payment_installments_count'  => (int)($row['early_payment_installments_count'] ?? 0),
                'funded_by'                         => $row['funded_by'] ?? 'by_odas',
                'flat_rate_monthly'                 => json_encode($row['flat_rate_monthly'] ?? array_fill(0, $totalMonths, 30)),
                'portfolio_by_year'                 => json_encode($row['portfolio_by_year'] ?? []),
                'product_mix_monthly'               => json_encode($row['product_mix_monthly'] ?? array_fill(0, $totalMonths, 0)),
                'avg_amount_monthly'                => json_encode($row['avg_amount_monthly'] ?? array_fill(0, $totalMonths, 25000)),
                'setup_fee_rate_monthly'            => isset($row['setup_fee_rate_monthly']) ? json_encode($row['setup_fee_rate_monthly']) : null,
                'setup_fee_duration_monthly'        => isset($row['setup_fee_duration_monthly']) ? json_encode($row['setup_fee_duration_monthly']) : null,
                'created_at'                        => now(),
                'updated_at'                        => now(),
            ]);
        }

        // ── Branch expenses ───────────────────────────────────────────────────
        DB::table('microfinance_branch_expenses')
            ->where('study_id', $studyId)
            ->where('scope_type', $scopeType)
            ->delete();

        foreach ($request->input('branch_expenses', []) as $ei => $exp) {
            DB::table('microfinance_branch_expenses')->insert([
                'study_id'         => $studyId,
                'scope_type'       => $scopeType,
                'expense_category' => $exp['expense_category'] ?? 'General Expense',
                'expense_name'     => $exp['expense_name'] ?? '',
                'start_date'       => $exp['start_date'] ?? null,
                'end_date'         => $exp['end_date'] ?? null,
                'monthly_amount'   => (float)($exp['monthly_amount'] ?? 0),
                'payment_terms'    => $exp['payment_terms'] ?? 'Cash',
                'vat_rate'         => (float)($exp['vat_rate'] ?? 0),
                'withhold_rate'    => (float)($exp['withhold_rate'] ?? 0),
                'row_order'        => $ei,
                'created_at'       => now(),
                'updated_at'       => now(),
            ]);
        }

        StudySectionStatus::markSaved($studyId, 'micro_finance');

        return back()->with('flash', ['type' => 'success', 'message' => 'Microfinance existing branch data saved.']);
    }

    // ══════════════════════════════════════════════════════════════════════════
    //  C — CALCULATE (Existing Branches — uses loan officer cases to drive disbursements)
    // ══════════════════════════════════════════════════════════════════════════

    public function calculate($companyId, $studyId, bool $returnResponse = true)
    {
        [$company, $study] = $this->resolveStudy($companyId, $studyId);

        $totalMonths  = StudyPeriod::months($study);   // to December of the last year (round 3, as Vero)
        $ga           = $this->getGA($study);
        $cbeRates     = $this->buildCbeRates($ga, $totalMonths);
        $studyStart   = Carbon::parse($study->study_start_date ?? now()->startOfYear());

        $config = DB::table('microfinance_projection_configs')
            ->where('study_id', $studyId)->first();

        $adminFeePct = json_decode($config->admin_fee_monthly ?? '[]', true) ?? array_fill(0, $totalMonths, 1);
        $eclRatePct  = json_decode($config->ecl_rate_monthly ?? '[]', true)  ?? array_fill(0, $totalMonths, 1);

        // ── Load product rows — existing branches only ──────────────────────────
        // calculate() on the Existing Branches page only processes all_branches scope rows.
        // New branches have their own newBranchesCalculate() method.
        $rows = DB::table('microfinance_projection_rows')
            ->where('study_id', $studyId)
            ->where('scope_type', 'all_branches')
            ->orderBy('row_order')
            ->get();

        // ── Load loan officers data (to compute disbursements from cases) ─────
        $loanOfficers = json_decode($config->loan_officers_hiring ?? '[]', true) ?? [];

        // Build monthly total loan count per officer type: initial + cumulative hiring × cases/officer
        $monthlyTotalLoans = array_fill(0, $totalMonths, 0);
        $operationStart    = OperationStart::index($study);
        foreach ($loanOfficers as $lo) {
            $initialCount = (int)($lo['initial_count'] ?? 0);
            $hiring       = $lo['hiring'] ?? [];
            $cases        = $lo['cases'] ?? [];
            $cumCount     = $initialCount;
            for ($mi = 0; $mi < $totalMonths; $mi++) {
                // before the operation start nobody is hired and nothing is lent (round 2): a value stored there is ignored
                if ($mi < $operationStart) continue;
                $cumCount += (int)($hiring[$mi] ?? 0);
                $monthlyTotalLoans[$mi] += $cumCount * (int)($cases[$mi] ?? 0);
            }
        }

        // ── Accumulator ───────────────────────────────────────────────────────
        // Use a loop (not array_fill) to avoid PHP shared-reference bug with array values.
        $acc = [];
        for ($i = 0; $i < $totalMonths; $i++) {
            $acc[$i] = [
                'new_disbursements'     => 0.0,
                'new_disbursements_oda' => 0.0,
                'outstanding_portfolio' => 0.0,
                'interest_income'       => 0.0,
                'setup_fee_income'      => 0.0,
                'admin_fee_income'      => 0.0,
                'bank_funding_cost'     => 0.0,
                'bank_principal_repaid' => 0.0,
                'new_disbursements_bank' => 0.0,
                'oda_funding_cost'      => 0.0,
                'equity_funding_cost'   => 0.0,
                'ecl_provision'         => 0.0,
                'principal_collected'   => 0.0,
                'active_contracts'      => 0,
                'new_contracts'         => 0,
                'new_contracts_by_product' => [],   // [product name => new contracts], for "cost per contract" expenses
                'manpower_cost'         => 0.0,
                'manpower_cc_breakdown' => [],
            ];
        }

        // ── Load funding structure from funding config ────────────────────────
        $fundingConfig = DB::table('microfinance_funding_configs')
            ->where('study_id', $studyId)
            ->first();

        $odaRate       = $this->odaRatesFromGA($ga, $totalMonths);   // CBE + ODA margin (General Assumptions)
        $mtlRate       = $fundingConfig ? json_decode($fundingConfig->mtl_loans_rate ?? '[]', true) : ($ga['margin_micro_finance'] ?? array_fill(0, $totalMonths, 22));
        $odaDebtPct    = $fundingConfig ? json_decode($fundingConfig->oda_oda_pct   ?? '[]', true) : array_fill(0, $totalMonths, 80);
        $mtlDebtPct    = $fundingConfig ? json_decode($fundingConfig->mtl_loans_pct ?? '[]', true) : array_fill(0, $totalMonths, 80);

        // LoanEngine uses static methods only

        foreach ($rows as $row) {
            $flatRates     = json_decode($row->flat_rate_monthly, true) ?? [];
            $mixRates      = json_decode($row->product_mix_monthly ?? '[]', true) ?? [];
            $avgAmts       = json_decode($row->avg_amount_monthly, true) ?? [];
            $tenor         = (int) $row->tenor_months;
            // A microfinance loan is a normal loan: it has no grace period (decided in phase 4; a grace saved before is
            // not read).
            $earlyCount    = (int) $row->early_payment_installments_count;
            $fundedBy      = $row->funded_by;

            $rowSetupFeeRate     = json_decode($row->setup_fee_rate_monthly ?? 'null', true) ?? array_fill(0, $totalMonths, 1);
            $rowSetupFeeDuration = json_decode($row->setup_fee_duration_monthly ?? 'null', true) ?? array_fill(0, $totalMonths, 12);

            for ($disbMi = 0; $disbMi < $totalMonths; $disbMi++) {
                // Compute disbursements from loan officer cases × product mix %
                $mixPct       = (float)($mixRates[$disbMi] ?? 0) / 100;
                $totalLoans   = $monthlyTotalLoans[$disbMi];
                $productLoans = self::productLoans($totalLoans, $mixPct);
                if ($productLoans <= 0) continue;

                $avgLoan      = (float)($avgAmts[$disbMi] ?? 0);
                if ($avgLoan <= 0) continue;   // zero avg loan amount = no disbursement this month

                $totalDisbAmt    = $productLoans * $avgLoan;
                $numLoans        = $productLoans;

                // Funding principal = only the debt-funded portion of disbursement
                $debtPct         = ($fundedBy === 'by_odas')
                    ? (float)($odaDebtPct[$disbMi] ?? 80) / 100
                    : (float)($mtlDebtPct[$disbMi] ?? 80) / 100;
                $fundingPrincipal = $totalDisbAmt * $debtPct;

                $flatPct  = (float)($flatRates[$disbMi] ?? 30);
                $disbDate = $studyStart->copy()->addMonths($disbMi)->startOfMonth();

                // Bank margin is already a fraction (e.g. 0.03)
                $bankMargin = (float)(self::bankMargins($ga)[$disbMi] ?? 3) / 100;
                $bankCorridorChanges = $this->buildBankCorridorChanges($cbeRates, $bankMargin, $studyStart, $disbMi);

                // Client loan: the flat rate all-in with the setup fee, as Vero (MicrofinanceLoanSchedule)
                $clientSchedule = MicrofinanceLoanSchedule::client(
                    $totalDisbAmt, $flatPct, (float)($rowSetupFeeRate[$disbMi] ?? 1),
                    (int) round((float)($rowSetupFeeDuration[$disbMi] ?? 12)), $tenor, $disbDate
                );

                // Funding loan (bank or ODA)
                // annual_rate must be a decimal fraction throughout
                $bankSchedule = [];
                $odaSchedule  = [];

                if ($fundedBy === 'by_bank' || $fundedBy === 'by_mtl') {
                    // $cbeRates[$disbMi] and $bankMargin are already fractions
                    $bankAnnualRate = $cbeRates[$disbMi] + $bankMargin;
                    try {
                        $bankResult   = LoanEngine::generate([
                            'principal'            => $fundingPrincipal,
                            'annual_rate'          => $bankAnnualRate,  // decimal fraction e.g. 0.25
                            'term_months'          => $tenor,
                            'disbursement_date'    => $disbDate->format('Y-m-d'),
                            'schedule_type'        => 'normal',
                            'payment_timing'       => 'end',
                            'installment_interval' => 'monthly',
                            'step_pct'             => 0,
                            'step_interval'        => 'annual',
                            'corridor_changes'     => $bankCorridorChanges,
                        ]);
                        $bankSchedule = $bankResult['schedule'] ?? [];
                    } catch (\Exception $e) { $bankSchedule = []; }
                } elseif ($fundedBy === 'by_odas') {
                    // odaRate stored as percentage (e.g. 5.0) — convert to fraction
                    $odaAnnualRate = (float)($odaRate[$disbMi] ?? 5) / 100;
                    try {
                        $odaResult   = LoanEngine::generate([
                            'principal'            => $fundingPrincipal,
                            'annual_rate'          => $odaAnnualRate,  // decimal fraction e.g. 0.05
                            'term_months'          => $tenor,
                            'disbursement_date'    => $disbDate->format('Y-m-d'),
                            'schedule_type'        => 'normal',
                            'payment_timing'       => 'end',
                            'installment_interval' => 'monthly',
                            'step_pct'             => 0,
                            'step_interval'        => 'annual',
                            'corridor_changes'     => [],   // ODA rate is fixed
                        ]);
                        $odaSchedule = $odaResult['schedule'] ?? [];
                    } catch (\Exception $e) { $odaSchedule = []; }
                }

                // ── Spread into monthly accumulators ─────────────────────────

                // ── FIX 1: Admin Fee — one-time at disbursement month only ──────
                $acc[$disbMi]['admin_fee_income'] += $totalDisbAmt * ((float)($adminFeePct[$disbMi] ?? 1) / 100);

                // ── FIX 3: ECL — outstanding starts at disbursement month ────────
                // Add disbursed amount to disbMi so ECL fires in month 0 of the loan
                $acc[$disbMi]['outstanding_portfolio'] += $totalDisbAmt;

                // ── FIX 4: Early Payment — build adjusted payment rows ───────────
                // Collect payment rows only (skip disbursement row)
                $paymentRows = array_values(array_filter(
                    $clientSchedule,
                    fn($r) => ($r['row_type'] ?? '') !== 'disbursement'
                ));

                // Bundle the first $earlyCount rows into disbMi; the rest move $earlyCount months earlier, so the
                // installments stay one a month (as Vero: HArr::replacePreviousValues)
                $adjustedPayments = [];
                if ($earlyCount > 0 && count($paymentRows) > 0) {
                    // Combined early row: sum interest + principal of first $earlyCount rows
                    $earlyInterest   = 0.0;
                    $earlyPrincipal  = 0.0;
                    $earlyInstallment = 0.0;
                    $earlyOpening    = (float)($paymentRows[0]['opening_balance'] ?? 0);
                    $earlyClosing    = 0.0;
                    $bundleCount     = min($earlyCount, count($paymentRows));
                    for ($ei = 0; $ei < $bundleCount; $ei++) {
                        $earlyInterest    += (float)($paymentRows[$ei]['interest'] ?? $paymentRows[$ei]['interest_payment'] ?? 0);
                        $earlyPrincipal   += (float)($paymentRows[$ei]['principal'] ?? 0);
                        $earlyInstallment += (float)($paymentRows[$ei]['installment'] ?? 0);
                    }
                    $earlyClosing = (float)($paymentRows[$bundleCount - 1]['closing_balance'] ?? 0);
                    // Place bundled row at disbursement month index
                    $adjustedPayments[] = [
                        '_mi'             => $disbMi,
                        'opening_balance' => $earlyOpening,
                        'closing_balance' => $earlyClosing,
                        'interest'        => $earlyInterest,
                        'principal'       => $earlyPrincipal,
                        'installment'     => $earlyInstallment,
                        'row_type'        => 'payment',
                    ];
                    // Remaining rows move as many months earlier as installments were paid in advance. They used to
                    // move one month whatever the count, which left empty months (no portfolio) when 2 or more were
                    // paid in advance (fix H3).
                    for ($ri = $bundleCount; $ri < count($paymentRows); $ri++) {
                        $origRow = $paymentRows[$ri];
                        $origDate = Carbon::parse($origRow['period_end'] ?? $origRow['date'] ?? null);
                        if (!$origDate) continue;
                        $origMi = (int) $studyStart->copy()->diffInMonths($origDate->startOfMonth());
                        $adjustedPayments[] = array_merge($origRow, ['_mi' => $origMi - $bundleCount]);
                    }
                } else {
                    // No early payment — use natural month index from date
                    foreach ($paymentRows as $pr) {
                        $origDate = Carbon::parse($pr['period_end'] ?? $pr['date'] ?? null);
                        if (!$origDate) continue;
                        $origMi = (int) $studyStart->copy()->diffInMonths($origDate->startOfMonth());
                        $adjustedPayments[] = array_merge($pr, ['_mi' => $origMi]);
                    }
                }

                // Spread adjusted payment rows into accumulators
                foreach ($adjustedPayments as $ap) {
                    $mi = $ap['_mi'];
                    if ($mi < 0 || $mi >= $totalMonths) continue;

                    // outstanding_portfolio: use closing_balance of this row UNLESS it's disbMi
                    // (disbMi already has totalDisbAmt added above — avoid double-counting month 0)
                    // closing_balance = balance AFTER this month's principal repayment, which is
                    // the correct outstanding figure for the portfolio at end of that month.
                    if ($mi !== $disbMi) {
                        $acc[$mi]['outstanding_portfolio'] += (float)($ap['closing_balance'] ?? 0);
                    } else {
                        // Installments paid in advance at disbursement: their principal is collected this month, so
                        // the portfolio at the month end is the amount lent less that principal. It used to stay at the
                        // full amount lent while the principal was already in cash (fix H3, found in study 149).
                        $acc[$mi]['outstanding_portfolio'] -= (float)($ap['principal'] ?? 0);
                    }
                    $acc[$mi]['interest_income']     += (float)($ap['interest'] ?? $ap['interest_payment'] ?? 0);
                    $acc[$mi]['principal_collected'] += (float)($ap['principal'] ?? 0);
                    $acc[$mi]['active_contracts']    += (int)$numLoans;
                }

                // ── Setup Fee — once, at disbursement, on the amount disbursed ───
                // It used to be charged a second time, on the balance still owed after the "setup fee duration"
                // (12 months by default); the fee is revenue of the disbursement month only, as in Vero (fix H2).
                $setupFeeRatePct = (float)($rowSetupFeeRate[$disbMi] ?? 1) / 100;
                $acc[$disbMi]['setup_fee_income'] += $totalDisbAmt * $setupFeeRatePct;

                $acc[$disbMi]['new_disbursements'] += $totalDisbAmt;
                $acc[$disbMi]['new_contracts']     += $numLoans;
                $productName = (string) ($row->product_name ?? '');
                $acc[$disbMi]['new_contracts_by_product'][$productName] = ($acc[$disbMi]['new_contracts_by_product'][$productName] ?? 0) + $numLoans;

                // ODA disbursement tracking — only the ODA-funded share
                if ($fundedBy === 'by_odas') {
                    $acc[$disbMi]['new_disbursements_oda'] += $fundingPrincipal;
                }

                // Bank funding cost
                foreach ($bankSchedule as $brow) {
                    if (($brow['row_type'] ?? '') === 'disbursement') continue;
                    $rowDate = Carbon::parse($brow['period_end'] ?? $brow['date'] ?? null);
                    if (!$rowDate) continue;
                    $mi = (int) $studyStart->copy()->diffInMonths($rowDate->startOfMonth());
                    if ($mi < 0 || $mi >= $totalMonths) continue;
                    $acc[$mi]['bank_funding_cost'] += (float)($brow['interest'] ?? $brow['interest_payment'] ?? 0);
                    // the principal repaid to the bank comes from the bank loan schedule itself
                    $acc[$mi]['bank_principal_repaid'] += (float)($brow['principal'] ?? 0);
                }
                if ($fundedBy === 'by_bank' || $fundedBy === 'by_mtl') {
                    $acc[$disbMi]['new_disbursements_bank'] += $fundingPrincipal;
                }

                // ODA funding cost
                foreach ($odaSchedule as $orow) {
                    if (($orow['row_type'] ?? '') === 'disbursement') continue;
                    $rowDate = Carbon::parse($orow['period_end'] ?? $orow['date'] ?? null);
                    if (!$rowDate) continue;
                    $mi = (int) $studyStart->copy()->diffInMonths($rowDate->startOfMonth());
                    if ($mi < 0 || $mi >= $totalMonths) continue;
                    $acc[$mi]['oda_funding_cost'] += (float)($orow['interest'] ?? $orow['interest_payment'] ?? 0);
                }
            }
        }

        // ── EXISTING BRANCHES — Manpower cost ────────────────────────────────
        // manpower_hiring JSON: [{ title, net_salary, initial_count, hiring: [...] }]
        // Loan officers also have a salary and count. Both arrays combined = total branch headcount.
        // Gross = net ÷ (1 − salary tax − social insurance) (SalaryGrossUp, the same rule as the Manpower page).
        // cost_center per title looked up from manpower_titles settings at calculate time.
        // salary_tax_rate and social_insurance_rate live inside the general_assumptions JSON
        $grossMultiplier = $this->branchSalaryGrossMultiplier($ga);

        $titleCcMap = DB::table('manpower_titles')
            ->where('company_id', $companyId)
            ->where('is_branch_title', true)
            ->pluck('cost_center', 'title_name')
            ->toArray();

        $mfCcKey = fn(string $cc): string =>
            'manpower_cc_' . strtolower(preg_replace('/[^a-zA-Z0-9]+/', '_', trim($cc)));

        $allStaffExisting = array_merge(
            json_decode($config->manpower_hiring ?? '[]', true) ?? [],
            json_decode($config->loan_officers_hiring ?? '[]', true) ?? []
        );
        foreach ($allStaffExisting as $pos) {
            $netSalary    = (float)($pos['net_salary'] ?? 0);
            $initialCount = (int)($pos['initial_count'] ?? 0);
            $hiring       = $pos['hiring'] ?? [];
            if ($netSalary <= 0) continue;
            $cc      = $titleCcMap[$pos['title'] ?? ''] ?? 'admin_general';
            $ccBrKey = $mfCcKey($cc);
            $cumCount = $initialCount;
            for ($mi = 0; $mi < $totalMonths; $mi++) {
                // the staff at the start are paid from the study start; a hire stored before the operation start is ignored
                $cumCount += $mi < $operationStart ? 0 : (int)($hiring[$mi] ?? 0);
                if ($cumCount > 0) {
                    $gross = $cumCount * $netSalary * $grossMultiplier;
                    $acc[$mi]['manpower_cost']                   += $gross;
                    $acc[$mi]['manpower_cc_breakdown'][$ccBrKey]  = ($acc[$mi]['manpower_cc_breakdown'][$ccBrKey] ?? 0) + $gross;
                }
            }
        }

        // ── EXISTING BRANCHES — Branch expenses (per item) ───────────────────
        // Read from microfinance_branch_expenses table.
        // Apply payment policy per item → write to microfinance_branch_expense_results.
        // Key prefix "mf_expense_{idx}" never collides with study-level expense keys.
        $existingExpenses = DB::table('microfinance_branch_expenses')
            ->where('study_id', $studyId)
            ->orderBy('row_order')
            ->get();

        // Collect rows for both existing + new branches before bulk insert
        $expenseResultsToInsert = [];
        $expKeyOffset = 0;  // global index across existing + new branch expenses

        // Build a simple month-string lookup once — avoids repeated Carbon calls
        $miToYm = [];
        for ($mi = 0; $mi < $totalMonths; $mi++) {
            $miToYm[$mi] = $studyStart->copy()->addMonths($mi)->format('Y-m');
        }
        $studyStartYm = $miToYm[0];
        $studyEndYm   = $miToYm[$totalMonths - 1];

        foreach ($existingExpenses as $exp) {
            $monthlyAmt = (float)($exp->monthly_amount ?? 0);
            $label      = trim(($exp->expense_category ?? '') . ' — ' . ($exp->expense_name ?? ''));
            if (!$label) $label = 'Branch Expense';
            $expKey     = "mf_expense_{$expKeyOffset}";
            $startYm    = $exp->start_date ? substr($exp->start_date, 0, 7) : $studyStartYm;
            $endYm      = $exp->end_date   ? substr($exp->end_date,   0, 7) : $studyEndYm;

            $policy   = [];
            $rawTerms = $exp->payment_terms ?? 'Cash';
            if ($rawTerms && $rawTerms !== 'Cash') {
                try { $policy = json_decode($rawTerms, true) ?? []; } catch (\Exception $e) {}
            }
            $preset   = $policy['preset']   ?? 'cash';
            $tranches = $policy['tranches'] ?? [['pct' => 100, 'days' => 0]];

            $plByMonth = array_fill(0, $totalMonths, 0.0);
            for ($mi = 0; $mi < $totalMonths; $mi++) {
                $ym = $miToYm[$mi];
                if ($ym >= $startYm && $ym <= $endYm && $monthlyAmt > 0) {
                    $plByMonth[$mi] = $monthlyAmt;
                }
            }

            [$cfByMonth, $bsDebtorDelta, $bsCreditorDelta] = $this->applyExpensePaymentPolicy(
                $plByMonth, $preset, $tranches, $totalMonths
            );

            for ($mi = 0; $mi < $totalMonths; $mi++) {
                if ($plByMonth[$mi] == 0 && $cfByMonth[$mi] == 0 && $bsDebtorDelta[$mi] == 0 && $bsCreditorDelta[$mi] == 0) continue;
                $expenseResultsToInsert[] = [
                    'study_id'          => $studyId,
                    'month_index'       => $mi,
                    'expense_key'       => $expKey,
                    'label'             => $label,
                    'pl_amount'         => round($plByMonth[$mi], 4),
                    'cf_amount'         => round($cfByMonth[$mi], 4),
                    'bs_debtor_delta'   => round($bsDebtorDelta[$mi], 4),
                    'bs_creditor_delta' => round($bsCreditorDelta[$mi], 4),
                    'created_at'        => now(),
                    'updated_at'        => now(),
                ];
            }
            $expKeyOffset++;
        }

        // New-branch data is calculated separately via newBranchesCalculate().

                // ── Second pass: ECL, Equity Cost ────────────────────────────────────
        // Admin Fee is already computed per-cohort in the first pass (one-time at disbursement).
        $eclBalance = 0.0;
        for ($mi = 0; $mi < $totalMonths; $mi++) {
            $outstanding = $acc[$mi]['outstanding_portfolio'];

            $newEclBalance = $outstanding * ((float)($eclRatePct[$mi] ?? 1) / 100);
            $acc[$mi]['ecl_provision'] = $newEclBalance - $eclBalance;
            $eclBalance = $newEclBalance;

            $eqRate = (float)(($ga['margin_micro_finance'][$mi] ?? 22)) / 100 / 12;
            $acc[$mi]['equity_funding_cost'] = $outstanding * 0.2 * $eqRate;
        }

        // ── Persist results — existing branches only ────────────────────────────
        // Delete only the 'existing' source rows so new_branches results are untouched.
        DB::table('microfinance_projection_results')
            ->where('study_id', $studyId)
            ->where('source', 'existing')
            ->delete();
        foreach ($acc as $mi => $data) {
            DB::table('microfinance_projection_results')->insert([
                'study_id'              => $studyId,
                'source'                => 'existing',
                'month_index'           => $mi,
                'new_disbursements'     => $data['new_disbursements'],
                'new_disbursements_oda' => $data['new_disbursements_oda'],
                'outstanding_portfolio' => $data['outstanding_portfolio'],
                'interest_income'       => $data['interest_income'],
                'setup_fee_income'      => $data['setup_fee_income'],
                'admin_fee_income'      => $data['admin_fee_income'],
                'ecl_provision'         => $data['ecl_provision'],
                'bank_funding_cost'     => $data['bank_funding_cost'],
                'oda_funding_cost'      => $data['oda_funding_cost'],
                'bank_principal_repaid' => round($data['bank_principal_repaid'], 4),
                'new_disbursements_bank' => round($data['new_disbursements_bank'], 4),
                'equity_funding_cost'   => $data['equity_funding_cost'],
                'principal_collected'   => $data['principal_collected'],
                'active_contracts'      => $data['active_contracts'],
                'new_contracts'         => $data['new_contracts'],
                'new_contracts_by_product' => json_encode($data['new_contracts_by_product'] ?? []),
                'manpower_cost'         => $data['manpower_cost'],
                'manpower_cc_breakdown' => json_encode($data['manpower_cc_breakdown'] ?? []),
                'created_at'            => now(),
                'updated_at'            => now(),
            ]);
        }

        // ── Persist branch expense results (per item) ─────────────────────────
        // Only the existing branches' expenses (mf_expense_*) are replaced: the new branches' ones (mf_nb_expense_*)
        // are written by newBranchesCalculate() and used to be wiped here until it ran again (fix X1).
        DB::table('microfinance_branch_expense_results')
            ->where('study_id', $studyId)
            ->where('expense_key', 'like', 'mf\\_expense\\_%')
            ->delete();
        foreach (array_chunk($expenseResultsToInsert, 500) as $chunk) {
            DB::table('microfinance_branch_expense_results')->insert($chunk);
        }

        if ($returnResponse) {
            StudySectionStatus::markCalculated($studyId, 'micro_finance');
            SecuritizationCalculator::recalculateForStudy((int) $studyId, 'micro_finance');
            return back()->with('flash', ['type' => 'success', 'message' => 'Microfinance calculation completed.']);
        }
    }

    /**
     * Gross ÷ net for the branch staff, from the study's salary tax and social insurance rates.
     * Rates that leave nothing to divide by (together 100% or more) stop the calculation with a validation error.
     */
    private function branchSalaryGrossMultiplier(array $ga): float
    {
        $taxPct = $ga['salary_tax_rate'] ?? 0;
        $socialInsurancePct = $ga['social_insurance_rate'] ?? 0;
        if ($message = SalaryGrossUp::invalidRatesMessage($taxPct, $socialInsurancePct)) {
            throw ValidationException::withMessages(['salary_tax_rate' => $message]);
        }

        return SalaryGrossUp::multiplier((float) $taxPct, (float) $socialInsurancePct);
    }

    /**
     * Apply a payment policy to a monthly P&L array.
     * Returns [cfByMonth, bsDebtorDelta, bsCreditorDelta] — all indexed 0..totalMonths-1.
     *
     * preset = 'cash'        → CF = P&L same month, no BS impact
     * preset = 'quarterly'   → cash paid in advance at start of each 3-month cycle
     * preset = 'semi_annual' → cash paid in advance at start of each 6-month cycle
     * preset = 'annual'      → cash paid in advance at start of each 12-month cycle
     * preset = 'custom'      → tranches with days offset (+ = arrears, - = advance)
     */
    private function applyExpensePaymentPolicy(
        array  $plByMonth,
        string $preset,
        array  $tranches,
        int    $totalMonths
    ): array {
        $cfByMonth      = array_fill(0, $totalMonths, 0.0);
        $bsDebtorDelta  = array_fill(0, $totalMonths, 0.0);
        $bsCreditorDelta= array_fill(0, $totalMonths, 0.0);

        if ($preset === 'cash') {
            for ($mi = 0; $mi < $totalMonths; $mi++) {
                $cfByMonth[$mi] = $plByMonth[$mi];
            }

        } elseif (in_array($preset, ['quarterly', 'semi_annual', 'annual'])) {
            $cycleLen = match($preset) { 'quarterly' => 3, 'semi_annual' => 6, default => 12 };
            // Find first non-zero P&L month as cycle anchor
            $anchor = 0;
            for ($mi = 0; $mi < $totalMonths; $mi++) {
                if ($plByMonth[$mi] > 0) { $anchor = $mi; break; }
            }
            $cycleStart = $anchor;
            while ($cycleStart < $totalMonths) {
                $cycleEnd = min($cycleStart + $cycleLen - 1, $totalMonths - 1);
                $cyclePL  = 0.0;
                for ($ci = $cycleStart; $ci <= $cycleEnd; $ci++) {
                    $cyclePL += $plByMonth[$ci];
                }
                if ($cyclePL > 0) {
                    // Cash out in first month of cycle (advance)
                    $cfByMonth[$cycleStart]     += $cyclePL;
                    $bsDebtorDelta[$cycleStart] += $cyclePL;   // prepaid asset created
                    // Unwind debtor as P&L is charged each month
                    for ($ci = $cycleStart; $ci <= $cycleEnd; $ci++) {
                        if ($plByMonth[$ci] > 0) {
                            $bsDebtorDelta[$ci] -= $plByMonth[$ci];
                        }
                    }
                }
                $cycleStart += $cycleLen;
            }

        } else {
            // Custom tranches — days > 0 = arrears, days = 0 = same month, days < 0 = advance
            for ($mi = 0; $mi < $totalMonths; $mi++) {
                $plCharge = $plByMonth[$mi];
                if ($plCharge == 0) continue;
                foreach ($tranches as $t) {
                    $pct  = (float)($t['pct']  ?? 0);
                    $days = (int)($t['days']    ?? 0);
                    if ($pct <= 0) continue;
                    $trancheAmt   = $plCharge * $pct / 100;
                    $offsetMonths = (int) floor(abs($days) / 30);
                    if ($days === 0) {
                        $payMi = $mi;
                        $cfByMonth[$payMi] += $trancheAmt;
                    } elseif ($days > 0) {
                        $payMi = min($mi + $offsetMonths, $totalMonths - 1);
                        $cfByMonth[$payMi]       += $trancheAmt;
                        $bsCreditorDelta[$mi]    -= $trancheAmt;  // creditor created on P&L month
                        $bsCreditorDelta[$payMi] += $trancheAmt;  // creditor settled on cash month
                    } else {
                        $payMi = max($mi - $offsetMonths, 0);
                        $cfByMonth[$payMi]      += $trancheAmt;
                        $bsDebtorDelta[$payMi]  += $trancheAmt;   // debtor created on cash month
                        $bsDebtorDelta[$mi]     -= $trancheAmt;   // debtor unwound on P&L month
                    }
                }
            }
        }

        return [$cfByMonth, $bsDebtorDelta, $bsCreditorDelta];
    }

    // ══════════════════════════════════════════════════════════════════════════
    //  D — FLAT → DECREASING API
    // ══════════════════════════════════════════════════════════════════════════

    public function flatToDecreasingApi(Request $request)
    {
        $flat  = (float) $request->input('flat_rate', 0);
        $tenor = (int)   $request->input('tenor', 12);
        $dec   = self::flatToDecreasing($flat, $tenor);
        return response()->json([
            'flat_annual_pct'       => $flat,
            'decreasing_annual_pct' => round($dec * 100, 4),
        ]);
    }

    // ══════════════════════════════════════════════════════════════════════════
    //  E — BRANCH PLANNING STATUS PAGE (by_branch mode)
    // ══════════════════════════════════════════════════════════════════════════

    public function branchPlanningStatus($companyId, $studyId)
    {
        [$company, $study] = $this->resolveStudy($companyId, $studyId);

        $revenueStreams  = json_decode($study->products ?? '[]', true) ?? [];
        $sectionStatuses = StudySectionStatus::forStudy((int) $studyId);

        // Branches existing at study start date
        $studyStartDate = $study->study_start_date ?? now()->startOfYear()->toDateString();
        $branches = DB::table('company_branches')
            ->where('company_id', $companyId)
            ->where(function($q) use ($studyStartDate) {
                $q->whereNull('start_date')
                  ->orWhere('start_date', '<=', $studyStartDate);
            })
            ->orderBy('branch_name')
            ->get(['id', 'branch_name as name'])
            ->toArray();

        $statuses = DB::table('microfinance_branch_planning_statuses')
            ->where('study_id', $studyId)
            ->get()
            ->keyBy('branch_id')
            ->toArray();

        return Inertia::render('FinancialStudies/Sales/MicrofinanceBranchStatus', [
            'company'         => $company,
            'study'           => $study,
            'revenueStreams'  => $revenueStreams,
            'sectionStatuses' => $sectionStatuses,
            'branches'        => $branches,
            'branchStatuses'  => $statuses,
        ]);
    }

    // ══════════════════════════════════════════════════════════════════════════
    //  F — BRANCH-LEVEL INDEX (by_branch mode)
    // ══════════════════════════════════════════════════════════════════════════

    public function branchIndex($companyId, $studyId, $branchId)
    {
        [$company, $study] = $this->resolveStudy($companyId, $studyId);

        $branch = DB::table('company_branches')
            ->where('id', $branchId)
            ->select('id', 'branch_name as name')
            ->firstOrFail();

        $revenueStreams  = json_decode($study->products ?? '[]', true) ?? [];
        $sectionStatuses = StudySectionStatus::forStudy((int) $studyId);
        $totalMonths     = StudyPeriod::months($study);   // to December of the last year (round 3, as Vero)
        $ga              = $this->getGA($study);

        $config = DB::table('microfinance_projection_configs')
            ->where('study_id', $studyId)->first();

        $mfProducts        = DB::table('microfinance_products')
            ->where('company_id', $companyId)
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->get(['id', 'name'])->toArray();

        $branchStaffTitles = $this->getBranchStaffTitles($companyId);
        $loanOfficerTitles = $this->getLoanOfficerTitles($companyId);

        $savedRows = DB::table('microfinance_projection_rows')
            ->where('study_id', $studyId)
            ->where('scope_type', 'branch')
            ->where('scope_id', $branchId)
            ->orderBy('row_order')
            ->get()
            ->map(fn($r) => [
                'id'                               => $r->id,
                'product_name'                     => $r->product_name,
                'tenor_months'                     => (int) $r->tenor_months,
                'grace_months'                     => (int) $r->grace_months,
                'early_payment_installments_count' => (int) $r->early_payment_installments_count,
                'funded_by'                        => $r->funded_by,
                'flat_rate_monthly'                => json_decode($r->flat_rate_monthly, true) ?? [],
                'product_mix_monthly'              => json_decode($r->product_mix_monthly ?? '[]', true) ?? [],
                'avg_amount_monthly'               => json_decode($r->avg_amount_monthly, true) ?? [],
                'setup_fee_rate_monthly'           => json_decode($r->setup_fee_rate_monthly ?? 'null', true),
                'setup_fee_duration_monthly'       => json_decode($r->setup_fee_duration_monthly ?? 'null', true),
            ])->toArray();

        $savedManpowerRaw  = $config ? json_decode($config->manpower_hiring ?? '[]', true) : [];
        $savedLOfficersRaw = $config ? json_decode($config->loan_officers_hiring ?? '[]', true) : [];
        $savedGlobalRates  = [
            'admin_fee' => json_decode($config->admin_fee_monthly ?? 'null', true) ?? array_fill(0, $totalMonths, 1),
            'ecl_rate'  => json_decode($config->ecl_rate_monthly ?? 'null', true)  ?? array_fill(0, $totalMonths, 1),
        ];

        $branchExpenses = DB::table('microfinance_branch_expenses')
            ->where('study_id', $studyId)
            ->where('scope_type', 'branch')
            ->orderBy('row_order')
            ->get()->map(fn($e) => (array)$e)->toArray();

        $branchExpenseCategories = $this->getBranchExpenseCategories($companyId);

        return Inertia::render('FinancialStudies/Sales/MicrofinanceProjection', [
            'company'            => $company,
            'study'              => $study,
            'branch'             => $branch,
            'revenueStreams'     => $revenueStreams,
            'sectionStatuses'    => $sectionStatuses,
            'planningMode'       => 'by_branch',
            'scopeType'          => 'branch',
            'scopeId'            => (int) $branchId,
            'existingBranchCount'=> 1,
            'mfProducts'         => $mfProducts,
            'branchStaffTitles'  => $branchStaffTitles,
            'loanOfficerTitles'  => $loanOfficerTitles,
            'savedRows'          => $savedRows,
            'savedManpower'      => $savedManpowerRaw,
            'savedLoanOfficers'  => $savedLOfficersRaw,
            'branchExpenses'     => $branchExpenses,
            'branchExpenseCategories' => $branchExpenseCategories,
            'savedGlobalRates'   => $savedGlobalRates,
            'savedResults'       => [],
            'gaMarginMf'         => self::bankMargins($ga) ?: array_fill(0, $totalMonths, 3),
            'totalMonths'        => $totalMonths,
        ]);
    }

    // ══════════════════════════════════════════════════════════════════════════
    //  G — NEW BRANCHES PAGE
    // ══════════════════════════════════════════════════════════════════════════

    public function newBranchesIndex($companyId, $studyId)
    {
        [$company, $study] = $this->resolveStudy($companyId, $studyId);

        $revenueStreams  = json_decode($study->products ?? '[]', true) ?? [];
        $sectionStatuses = StudySectionStatus::forStudy((int) $studyId);
        $totalMonths     = StudyPeriod::months($study);   // to December of the last year (round 3, as Vero)

        $branchStaffTitles = $this->getBranchStaffTitles($companyId);
        $loanOfficerTitles = $this->getLoanOfficerTitles($companyId);

        $newBranchConfig = DB::table('microfinance_new_branch_configs')
            ->where('study_id', $studyId)
            ->where('scope_type', 'all_branches')
            ->first();

        // Parse branch_openings array (new field)
        $savedNewBranchConfig = null;
        if ($newBranchConfig) {
            $savedNewBranchConfig = (array) $newBranchConfig;
            $savedNewBranchConfig['branch_openings']         = json_decode($newBranchConfig->branch_openings ?? '[]', true) ?? [];
            $savedNewBranchConfig['manpower_hiring']         = json_decode($newBranchConfig->manpower_hiring ?? '[]', true) ?? [];
            $savedNewBranchConfig['new_loan_officers_hiring']= json_decode($newBranchConfig->new_loan_officers_hiring ?? '[]', true) ?? [];
            $savedNewBranchConfig['new_loan_officers_cases'] = json_decode($newBranchConfig->new_loan_officers_cases ?? '[]', true) ?? [];
            $savedNewBranchConfig['branch_expenses']         = json_decode($newBranchConfig->branch_expenses ?? '[]', true) ?? [];
            $savedNewBranchConfig['product_mix_config']      = json_decode($newBranchConfig->product_mix_config ?? '[]', true) ?? [];
        }

        $mfProductsNb = DB::table('microfinance_products')
            ->where('company_id', $companyId)
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->get(['id', 'name'])->toArray();

        // ── Saved results — new branches only ────────────────────────────────
        $savedNbResults = DB::table('microfinance_projection_results')
            ->where('study_id', $studyId)
            ->where('source', 'new_branches')
            ->orderBy('month_index')
            ->get()
            ->map(fn($r) => (array) $r)
            ->toArray();

        return Inertia::render('FinancialStudies/Sales/MicrofinanceNewBranches', [
            'company'              => $company,
            'study'                => $study,
            'revenueStreams'       => $revenueStreams,
            'sectionStatuses'      => $sectionStatuses,
            'branchStaffTitles'    => $branchStaffTitles,
            'loanOfficerTitles'    => $loanOfficerTitles,
            'mfProducts'           => $mfProductsNb,
            'savedNewBranchConfig' => $savedNewBranchConfig,
            'totalMonths'          => $totalMonths,
            'branchExpenseCategories' => $this->getBranchExpenseCategories($companyId),
            'savedResults'         => $savedNbResults,
        ]);
    }

    public function newBranchesSave(Request $request, $companyId, $studyId)
    {
        [$company, $study] = $this->resolveStudy($companyId, $studyId);

        $nb = $request->input('new_branch', []);

        // No branch opens, nobody is hired and nothing is lent before the operation start (round 2, as Vero's new
        // branches page, which shows the operation months only). The page locks those months.
        OperationStart::rejectDateBefore($study, (array) ($nb['branch_openings'] ?? []), 'start_date', 'branch opening', 'new_branch.branch_openings');
        OperationStart::rejectBefore($study, (array) ($nb['new_loan_officers_hiring'] ?? []), 'hiring_by_month', 'loan officers hired', 'new_branch.new_loan_officers_hiring');
        OperationStart::rejectBefore($study, (array) ($nb['new_loan_officers_cases'] ?? []), 'cases_by_month', 'cases per officer', 'new_branch.new_loan_officers_cases');
        OperationStart::rejectBefore($study, (array) ($nb['manpower_hiring'] ?? []), 'hiring_by_month', 'staff hired', 'new_branch.manpower_hiring');

        DB::table('microfinance_new_branch_configs')
            ->updateOrInsert(
                ['study_id' => $studyId, 'scope_type' => 'all_branches'],
                [
                    'branch_openings'         => json_encode($nb['branch_openings'] ?? []),
                    'manpower_hiring'         => json_encode($nb['manpower_hiring'] ?? []),
                    'new_loan_officers_hiring'=> json_encode($nb['new_loan_officers_hiring'] ?? []),
                    'new_loan_officers_cases' => json_encode($nb['new_loan_officers_cases'] ?? []),
                    'branch_expenses'         => json_encode($nb['branch_expenses'] ?? []),
                    'product_mix_config'      => json_encode($nb['product_mix_config'] ?? []),
                    'updated_at'              => now(),
                    'created_at'              => now(),
                ]
            );

        StudySectionStatus::markSaved($studyId, 'micro_finance');

        return back()->with('flash', ['type' => 'success', 'message' => 'New branches data saved.']);
    }

    // ══════════════════════════════════════════════════════════════════════════
    //  G2 — NEW BRANCHES CALCULATE
    //  POST /microfinance/new-branches/calculate
    // ══════════════════════════════════════════════════════════════════════════

    public function newBranchesCalculate($companyId, $studyId, bool $returnResponse = true)
    {
        [$company, $study] = $this->resolveStudy($companyId, $studyId);

        $totalMonths  = StudyPeriod::months($study);   // to December of the last year (round 3, as Vero)
        $ga           = $this->getGA($study);
        $cbeRates     = $this->buildCbeRates($ga, $totalMonths);
        $studyStart   = Carbon::parse($study->study_start_date ?? now()->startOfYear());

        $config = DB::table('microfinance_projection_configs')
            ->where('study_id', $studyId)->first();

        $adminFeePct = json_decode($config->admin_fee_monthly ?? '[]', true) ?? array_fill(0, $totalMonths, 1);
        $eclRatePct  = json_decode($config->ecl_rate_monthly ?? '[]', true)  ?? array_fill(0, $totalMonths, 1);

        // ── Accumulator ───────────────────────────────────────────────────────
        // Use a loop (not array_fill) to avoid PHP shared-reference bug with array values.
        $acc = [];
        for ($i = 0; $i < $totalMonths; $i++) {
            $acc[$i] = [
                'new_disbursements'     => 0.0,
                'new_disbursements_oda' => 0.0,
                'outstanding_portfolio' => 0.0,
                'interest_income'       => 0.0,
                'setup_fee_income'      => 0.0,
                'admin_fee_income'      => 0.0,
                'bank_funding_cost'     => 0.0,
                'bank_principal_repaid' => 0.0,
                'new_disbursements_bank' => 0.0,
                'oda_funding_cost'      => 0.0,
                'equity_funding_cost'   => 0.0,
                'ecl_provision'         => 0.0,
                'principal_collected'   => 0.0,
                'active_contracts'      => 0,
                'new_contracts'         => 0,
                'new_contracts_by_product' => [],   // [product name => new contracts], for "cost per contract" expenses
                'manpower_cost'         => 0.0,
                'manpower_cc_breakdown' => [],
            ];
        }

        // ── Funding rates ─────────────────────────────────────────────────────
        $fundingConfig = DB::table('microfinance_funding_configs')
            ->where('study_id', $studyId)->first();

        $odaRate    = $this->odaRatesFromGA($ga, $totalMonths);   // CBE + ODA margin (General Assumptions)
        $odaDebtPct = $fundingConfig ? json_decode($fundingConfig->oda_oda_pct   ?? '[]', true) : array_fill(0, $totalMonths, 80);
        $mtlDebtPct = $fundingConfig ? json_decode($fundingConfig->mtl_loans_pct ?? '[]', true) : array_fill(0, $totalMonths, 80);

        // ── New branch config ─────────────────────────────────────────────────
        $newBranchCfg = DB::table('microfinance_new_branch_configs')
            ->where('study_id', $studyId)
            ->where('scope_type', 'all_branches')
            ->first();

        if ($newBranchCfg) {
            // Build monthly loan count from new branch loan officers
            $nbLOHiring = json_decode($newBranchCfg->new_loan_officers_hiring ?? '[]', true) ?? [];
            $nbLOCases  = json_decode($newBranchCfg->new_loan_officers_cases  ?? '[]', true) ?? [];

            $nbMonthlyTotalLoans = array_fill(0, $totalMonths, 0);
            $operationStart      = OperationStart::index($study);
            foreach ($nbLOHiring as $idx => $loEntry) {
                $initialCount = (int)($loEntry['initial_count'] ?? 0);
                $hiring       = $loEntry['hiring_by_month'] ?? [];
                $casesEntry   = $nbLOCases[$idx] ?? [];
                $cases        = $casesEntry['cases_by_month'] ?? [];
                $cumCount     = $initialCount;
                for ($mi = 0; $mi < $totalMonths; $mi++) {
                    // before the operation start nobody is hired and nothing is lent (round 2): a value stored there is ignored
                    if ($mi < $operationStart) continue;
                    $cumCount += (int)($hiring[$mi] ?? 0);
                    $nbMonthlyTotalLoans[$mi] += $cumCount * (int)($cases[$mi] ?? 0);
                }
            }

            $nbProductMix = json_decode($newBranchCfg->product_mix_config ?? '[]', true) ?? [];

            foreach ($nbProductMix as $nbRow) {
                $tenor      = (int)($nbRow['tenor_months'] ?? 12);
                // no grace on a microfinance loan (phase 4): a grace saved before is not read
                $earlyCount = (int)($nbRow['early_payment_installments_count'] ?? 0);
                $fundedBy   = $nbRow['funded_by'] ?? 'by_odas';
                $avgAmtsNb  = $nbRow['avg_amount_monthly'] ?? array_fill(0, $totalMonths, (float)($nbRow['avg_loan_amount'] ?? 0));
                $mixRates   = $nbRow['product_mix_monthly']   ?? array_fill(0, $totalMonths, 0);
                $flatRates  = $nbRow['flat_rate_monthly']     ?? array_fill(0, $totalMonths, 30);
                $nbSetupFeeRate = $nbRow['setup_fee_rate_monthly']     ?? array_fill(0, $totalMonths, 1);
                $nbSetupFeeDuration = $nbRow['setup_fee_duration_monthly'] ?? array_fill(0, $totalMonths, 12);

                for ($disbMi = 0; $disbMi < $totalMonths; $disbMi++) {
                    $mixPct       = (float)($mixRates[$disbMi] ?? 0) / 100;
                    $productLoans = self::productLoans($nbMonthlyTotalLoans[$disbMi], $mixPct);
                    if ($productLoans <= 0) continue;
                    $avgLoan = (float)($avgAmtsNb[$disbMi] ?? 0);
                    if ($avgLoan <= 0) continue;

                    $totalDisbAmt     = $productLoans * $avgLoan;
                    $numLoans         = $productLoans;

                    $debtPct          = ($fundedBy === 'by_odas')
                        ? (float)($odaDebtPct[$disbMi] ?? 80) / 100
                        : (float)($mtlDebtPct[$disbMi] ?? 80) / 100;
                    $fundingPrincipal = $totalDisbAmt * $debtPct;

                    $flatPct          = (float)($flatRates[$disbMi] ?? 30);
                    $disbDate         = $studyStart->copy()->addMonths($disbMi)->startOfMonth();
                    $bankMargin       = (float)(self::bankMargins($ga)[$disbMi] ?? 3) / 100;
                    $bankCorridorChanges = $this->buildBankCorridorChanges($cbeRates, $bankMargin, $studyStart, $disbMi);

                    // Client schedule: the flat rate all-in with the setup fee, as Vero (MicrofinanceLoanSchedule)
                    $clientSchedule = MicrofinanceLoanSchedule::client(
                        $totalDisbAmt, $flatPct, (float)($nbSetupFeeRate[$disbMi] ?? 1),
                        (int) round((float)($nbSetupFeeDuration[$disbMi] ?? 12)), $tenor, $disbDate
                    );

                    // Funding schedule
                    $bankSchedule = [];
                    $odaSchedule  = [];
                    if ($fundedBy === 'by_bank' || $fundedBy === 'by_mtl') {
                        $bankAnnualRate = $cbeRates[$disbMi] + $bankMargin;
                        try {
                            $bankResult = LoanEngine::generate([
                                'principal'            => $fundingPrincipal,
                                'annual_rate'          => $bankAnnualRate,
                                'term_months'          => $tenor,
                                'disbursement_date'    => $disbDate->format('Y-m-d'),
                                'schedule_type'        => 'normal',
                                'payment_timing'       => 'end',
                                'installment_interval' => 'monthly',
                                'step_pct'             => 0,
                                'step_interval'        => 'annual',
                                'corridor_changes'     => $bankCorridorChanges,
                            ]);
                            $bankSchedule = $bankResult['schedule'] ?? [];
                        } catch (\Exception $e) { $bankSchedule = []; }
                    } elseif ($fundedBy === 'by_odas') {
                        $odaAnnualRate = (float)($odaRate[$disbMi] ?? 5) / 100;
                        try {
                            $odaResult = LoanEngine::generate([
                                'principal'            => $fundingPrincipal,
                                'annual_rate'          => $odaAnnualRate,
                                'term_months'          => $tenor,
                                'disbursement_date'    => $disbDate->format('Y-m-d'),
                                'schedule_type'        => 'normal',
                                'payment_timing'       => 'end',
                                'installment_interval' => 'monthly',
                                'step_pct'             => 0,
                                'step_interval'        => 'annual',
                                'corridor_changes'     => [],
                            ]);
                            $odaSchedule = $odaResult['schedule'] ?? [];
                        } catch (\Exception $e) { $odaSchedule = []; }
                    }

                    // Spread into accumulators
                    $acc[$disbMi]['admin_fee_income']      += $totalDisbAmt * ((float)($adminFeePct[$disbMi] ?? 1) / 100);
                    $acc[$disbMi]['outstanding_portfolio'] += $totalDisbAmt;

                    $paymentRows = array_values(array_filter($clientSchedule, fn($r) => ($r['row_type'] ?? '') !== 'disbursement'));

                    $adjustedPayments = [];
                    if ($earlyCount > 0 && count($paymentRows) > 0) {
                        $earlyInterest = 0.0; $earlyPrincipal = 0.0; $earlyInstallment = 0.0;
                        $earlyOpening  = (float)($paymentRows[0]['opening_balance'] ?? 0);
                        $bundleCount   = min($earlyCount, count($paymentRows));
                        for ($ei = 0; $ei < $bundleCount; $ei++) {
                            $earlyInterest    += (float)($paymentRows[$ei]['interest'] ?? $paymentRows[$ei]['interest_payment'] ?? 0);
                            $earlyPrincipal   += (float)($paymentRows[$ei]['principal'] ?? 0);
                            $earlyInstallment += (float)($paymentRows[$ei]['installment'] ?? 0);
                        }
                        $earlyClosing = (float)($paymentRows[$bundleCount - 1]['closing_balance'] ?? 0);
                        $adjustedPayments[] = ['_mi' => $disbMi, 'opening_balance' => $earlyOpening, 'closing_balance' => $earlyClosing, 'interest' => $earlyInterest, 'principal' => $earlyPrincipal, 'row_type' => 'payment'];
                        for ($ri = $bundleCount; $ri < count($paymentRows); $ri++) {
                            $origRow  = $paymentRows[$ri];
                            $origDate = Carbon::parse($origRow['period_end'] ?? $origRow['date'] ?? null);
                            if (!$origDate) continue;
                            $origMi = (int) $studyStart->copy()->diffInMonths($origDate->startOfMonth());
                            $adjustedPayments[] = array_merge($origRow, ['_mi' => $origMi - $bundleCount]);   // fix H3, as above
                        }
                    } else {
                        foreach ($paymentRows as $pr) {
                            $origDate = Carbon::parse($pr['period_end'] ?? $pr['date'] ?? null);
                            if (!$origDate) continue;
                            $origMi = (int) $studyStart->copy()->diffInMonths($origDate->startOfMonth());
                            $adjustedPayments[] = array_merge($pr, ['_mi' => $origMi]);
                        }
                    }

                    foreach ($adjustedPayments as $ap) {
                        $mi = $ap['_mi'];
                        if ($mi < 0 || $mi >= $totalMonths) continue;
                        if ($mi !== $disbMi) {
                            $acc[$mi]['outstanding_portfolio'] += (float)($ap['closing_balance'] ?? 0);
                        } else {
                            // installments paid in advance: the portfolio drops by their principal (fix H3, as above)
                            $acc[$mi]['outstanding_portfolio'] -= (float)($ap['principal'] ?? 0);
                        }
                        $acc[$mi]['interest_income']     += (float)($ap['interest'] ?? $ap['interest_payment'] ?? 0);
                        $acc[$mi]['principal_collected'] += (float)($ap['principal'] ?? 0);
                        $acc[$mi]['active_contracts']    += (int)$numLoans;
                    }

                    // Setup fee — once, at disbursement (the second charge after the duration is gone — fix H2)
                    $nbSfRate = (float)($nbSetupFeeRate[$disbMi] ?? 1) / 100;
                    $acc[$disbMi]['setup_fee_income'] += $totalDisbAmt * $nbSfRate;

                    $acc[$disbMi]['new_disbursements'] += $totalDisbAmt;
                    $acc[$disbMi]['new_contracts']     += $numLoans;
                    $productName = (string) ($nbRow['product_name'] ?? '');
                    $acc[$disbMi]['new_contracts_by_product'][$productName] = ($acc[$disbMi]['new_contracts_by_product'][$productName] ?? 0) + $numLoans;

                    if ($fundedBy === 'by_odas') {
                        $acc[$disbMi]['new_disbursements_oda'] += $fundingPrincipal;
                    }

                    foreach ($bankSchedule as $brow) {
                        if (($brow['row_type'] ?? '') === 'disbursement') continue;
                        $rowDate = Carbon::parse($brow['period_end'] ?? $brow['date'] ?? null);
                        if (!$rowDate) continue;
                        $mi = (int) $studyStart->copy()->diffInMonths($rowDate->startOfMonth());
                        if ($mi < 0 || $mi >= $totalMonths) continue;
                        $acc[$mi]['bank_funding_cost'] += (float)($brow['interest'] ?? $brow['interest_payment'] ?? 0);
                        // the principal repaid to the bank comes from the bank loan schedule itself
                        $acc[$mi]['bank_principal_repaid'] += (float)($brow['principal'] ?? 0);
                    }
                    if ($fundedBy === 'by_bank' || $fundedBy === 'by_mtl') {
                        $acc[$disbMi]['new_disbursements_bank'] += $fundingPrincipal;
                    }

                    foreach ($odaSchedule as $orow) {
                        if (($orow['row_type'] ?? '') === 'disbursement') continue;
                        $rowDate = Carbon::parse($orow['period_end'] ?? $orow['date'] ?? null);
                        if (!$rowDate) continue;
                        $mi = (int) $studyStart->copy()->diffInMonths($rowDate->startOfMonth());
                        if ($mi < 0 || $mi >= $totalMonths) continue;
                        $acc[$mi]['oda_funding_cost'] += (float)($orow['interest'] ?? $orow['interest_payment'] ?? 0);
                    }
                }
            }

            // Manpower cost — new branch staff
            $grossMultiplier = $this->branchSalaryGrossMultiplier($ga);
            $titleCcMap = DB::table('manpower_titles')
                ->where('company_id', $companyId)
                ->where('is_branch_title', true)
                ->pluck('cost_center', 'title_name')
                ->toArray();
            $mfCcKey = fn(string $cc): string => 'manpower_cc_' . strtolower(preg_replace('/[^a-zA-Z0-9]+/', '_', trim($cc)));

            $nbManpower    = json_decode($newBranchCfg->manpower_hiring ?? '[]', true) ?? [];
            $nbLOForSalary = json_decode($newBranchCfg->new_loan_officers_hiring ?? '[]', true) ?? [];
            foreach (array_merge($nbManpower, $nbLOForSalary) as $pos) {
                $netSalary    = (float)($pos['net_salary'] ?? 0);
                $initialCount = (int)($pos['initial_count'] ?? 0);
                $hiring       = $pos['hiring_by_month'] ?? [];
                if ($netSalary <= 0) continue;
                $cc      = $titleCcMap[$pos['title'] ?? $pos['position'] ?? ''] ?? 'admin_general';
                $ccBrKey = $mfCcKey($cc);
                $cumCount = $initialCount;
                for ($mi = 0; $mi < $totalMonths; $mi++) {
                    // a hire stored before the operation start is ignored (round 2)
                    $cumCount += $mi < $operationStart ? 0 : (int)($hiring[$mi] ?? 0);
                    if ($cumCount > 0) {
                        $gross = $cumCount * $netSalary * $grossMultiplier;
                        $acc[$mi]['manpower_cost']                   += $gross;
                        $acc[$mi]['manpower_cc_breakdown'][$ccBrKey]  = ($acc[$mi]['manpower_cc_breakdown'][$ccBrKey] ?? 0) + $gross;
                    }
                }
            }
        }

        // ── Second pass: ECL, Equity Cost ────────────────────────────────────
        $eclBalance = 0.0;
        for ($mi = 0; $mi < $totalMonths; $mi++) {
            $outstanding = $acc[$mi]['outstanding_portfolio'];
            $newEclBalance = $outstanding * ((float)($eclRatePct[$mi] ?? 1) / 100);
            $acc[$mi]['ecl_provision'] = $newEclBalance - $eclBalance;
            $eclBalance = $newEclBalance;

            $eqRate = (float)(($ga['margin_micro_finance'][$mi] ?? 22)) / 100 / 12;
            $acc[$mi]['equity_funding_cost'] = $outstanding * 0.2 * $eqRate;
        }

        // ── Persist new branch expense results ──────────────────────────────────
        $miToYm = [];
        for ($mi = 0; $mi < $totalMonths; $mi++) {
            $miToYm[$mi] = $studyStart->copy()->addMonths($mi)->format('Y-m');
        }
        $studyStartYm = $miToYm[0];
        $studyEndYm   = $miToYm[$totalMonths - 1];
        $expenseResultsToInsert = [];
        $expKeyOffset = 1000; // offset to avoid collision with existing-branch keys (which start at 0)

        if ($newBranchCfg) {
            $nbExpenses = json_decode($newBranchCfg->branch_expenses ?? '[]', true) ?? [];
            foreach ($nbExpenses as $exp) {
                $monthlyAmt = (float)($exp['monthly_amount'] ?? 0);
                $label      = trim(($exp['expense_category'] ?? '') . ' — ' . ($exp['expense_name'] ?? ''));
                if (!$label) $label = 'New Branch Expense';
                $expKey     = "mf_nb_expense_{$expKeyOffset}";
                $startYm    = isset($exp['start_date']) ? substr($exp['start_date'], 0, 7) : $studyStartYm;
                $endYm      = isset($exp['end_date'])   ? substr($exp['end_date'],   0, 7) : $studyEndYm;

                $policy   = [];
                $rawTerms = $exp['payment_terms'] ?? 'Cash';
                if ($rawTerms && $rawTerms !== 'Cash') {
                    try { $policy = json_decode($rawTerms, true) ?? []; } catch (\Exception $e) {}
                }
                $preset   = $policy['preset']   ?? 'cash';
                $tranches = $policy['tranches'] ?? [['pct' => 100, 'days' => 0]];

                $plByMonth = array_fill(0, $totalMonths, 0.0);
                for ($mi = 0; $mi < $totalMonths; $mi++) {
                    $ym = $miToYm[$mi];
                    if ($ym >= $startYm && $ym <= $endYm && $monthlyAmt > 0) {
                        $plByMonth[$mi] = $monthlyAmt;
                    }
                }

                [$cfByMonth, $bsDebtorDelta, $bsCreditorDelta] = $this->applyExpensePaymentPolicy(
                    $plByMonth, $preset, $tranches, $totalMonths
                );

                for ($mi = 0; $mi < $totalMonths; $mi++) {
                    if ($plByMonth[$mi] == 0 && $cfByMonth[$mi] == 0 && $bsDebtorDelta[$mi] == 0 && $bsCreditorDelta[$mi] == 0) continue;
                    $expenseResultsToInsert[] = [
                        'study_id'          => $studyId,
                        'month_index'       => $mi,
                        'expense_key'       => $expKey,
                        'label'             => $label,
                        'pl_amount'         => round($plByMonth[$mi], 4),
                        'cf_amount'         => round($cfByMonth[$mi], 4),
                        'bs_debtor_delta'   => round($bsDebtorDelta[$mi], 4),
                        'bs_creditor_delta' => round($bsCreditorDelta[$mi], 4),
                        'created_at'        => now(),
                        'updated_at'        => now(),
                    ];
                }
                $expKeyOffset++;
            }
        }

        // ── Persist results — new_branches source ─────────────────────────────
        DB::table('microfinance_projection_results')
            ->where('study_id', $studyId)
            ->where('source', 'new_branches')
            ->delete();

        foreach ($acc as $mi => $data) {
            DB::table('microfinance_projection_results')->insert([
                'study_id'              => $studyId,
                'source'                => 'new_branches',
                'month_index'           => $mi,
                'new_disbursements'     => $data['new_disbursements'],
                'new_disbursements_oda' => $data['new_disbursements_oda'],
                'outstanding_portfolio' => $data['outstanding_portfolio'],
                'interest_income'       => $data['interest_income'],
                'setup_fee_income'      => $data['setup_fee_income'],
                'admin_fee_income'      => $data['admin_fee_income'],
                'ecl_provision'         => $data['ecl_provision'] ?? 0,
                'bank_funding_cost'     => $data['bank_funding_cost'],
                'bank_principal_repaid' => round($data['bank_principal_repaid'], 4),
                'new_disbursements_bank' => round($data['new_disbursements_bank'], 4),
                'oda_funding_cost'      => $data['oda_funding_cost'],
                'equity_funding_cost'   => $data['equity_funding_cost'],
                'principal_collected'   => $data['principal_collected'],
                'active_contracts'      => $data['active_contracts'],
                'new_contracts'         => $data['new_contracts'],
                'new_contracts_by_product' => json_encode($data['new_contracts_by_product'] ?? []),
                'manpower_cost'         => $data['manpower_cost'],
                'manpower_cc_breakdown' => json_encode($data['manpower_cc_breakdown'] ?? []),
                'created_at'            => now(),
                'updated_at'            => now(),
            ]);
        }

        // Persist new branch expense results (replace existing nb keys only)
        DB::table('microfinance_branch_expense_results')
            ->where('study_id', $studyId)
            ->where('expense_key', 'like', 'mf_nb_expense_%')
            ->delete();

        foreach (array_chunk($expenseResultsToInsert, 500) as $chunk) {
            DB::table('microfinance_branch_expense_results')->insert($chunk);
        }

        if ($returnResponse) {
            StudySectionStatus::markCalculated($studyId, 'micro_finance_new_branches');
            SecuritizationCalculator::recalculateForStudy((int) $studyId, 'micro_finance');
            return back()->with('flash', ['type' => 'success', 'message' => 'New branches calculation completed.']);
        }
    }

    // ══════════════════════════════════════════════════════════════════════════
    //  H — PORTFOLIO FUNDING PAGE
    // ══════════════════════════════════════════════════════════════════════════

    public function fundingIndex($companyId, $studyId)
    {
        [$company, $study] = $this->resolveStudy($companyId, $studyId);

        $revenueStreams  = json_decode($study->products ?? '[]', true) ?? [];
        $sectionStatuses = StudySectionStatus::forStudy((int) $studyId);
        $totalMonths     = StudyPeriod::months($study);   // to December of the last year (round 3, as Vero)
        $ga              = $this->getGA($study);

        $fundingConfig = DB::table('microfinance_funding_configs')
            ->where('study_id', $studyId)->first();

        $savedFunding = null;
        if ($fundingConfig) {
            $savedFunding = [
                'oda_equity_pct'  => json_decode($fundingConfig->oda_equity_pct ?? 'null', true),
                'oda_oda_pct'     => json_decode($fundingConfig->oda_oda_pct ?? 'null', true),
                'oda_rate'        => $this->odaRatesFromGA($ga, $totalMonths),   // derived from the General Assumptions, not the saved value
                'mtl_equity_pct'  => json_decode($fundingConfig->mtl_equity_pct ?? 'null', true),
                'mtl_loans_pct'   => json_decode($fundingConfig->mtl_loans_pct ?? 'null', true),
                'mtl_loans_rate'  => json_decode($fundingConfig->mtl_loans_rate ?? 'null', true),
            ];
        }

        // Aggregate total monthly disbursements from existing + new branches
        $aggregated = DB::table('microfinance_projection_results')
            ->where('study_id', $studyId)
            ->orderBy('month_index')
            ->pluck('new_disbursements', 'month_index')
            ->toArray();

        $aggregatedDisbursements = array_map(fn($mi) => $aggregated[$mi] ?? 0, range(0, $totalMonths - 1));

        // ── Split disbursements by funding type (ODA vs MTL/Bank) ─────────────
        // Read existing-branch product rows to determine funded_by per product
        $existingConfig = DB::table('microfinance_projection_configs')
            ->where('study_id', $studyId)->first();

        $odaDisbursements  = array_fill(0, $totalMonths, 0.0);
        $mtlDisbursements  = array_fill(0, $totalMonths, 0.0);

        if ($existingConfig) {
            // Build monthly total loan count from existing branches
            $loanOfficers      = json_decode($existingConfig->loan_officers_hiring ?? '[]', true) ?? [];
            $monthlyTotalLoans = array_fill(0, $totalMonths, 0);
            foreach ($loanOfficers as $lo) {
                $initialCount = (int)($lo['initial_count'] ?? 0);
                $hiring       = $lo['hiring'] ?? [];
                $cases        = $lo['cases'] ?? [];
                $cumCount     = $initialCount;
                for ($mi = 0; $mi < $totalMonths; $mi++) {
                    $cumCount += (int)($hiring[$mi] ?? 0);
                    $monthlyTotalLoans[$mi] += $cumCount * (int)($cases[$mi] ?? 0);
                }
            }

            $existingRows = DB::table('microfinance_projection_rows')
                ->where('study_id', $studyId)
                ->orderBy('row_order')
                ->get();

            foreach ($existingRows as $row) {
                $mixRates = json_decode($row->product_mix_monthly ?? '[]', true) ?? [];
                $avgAmts  = json_decode($row->avg_amount_monthly ?? '[]', true) ?? [];
                $fundedBy = $row->funded_by;

                for ($mi = 0; $mi < $totalMonths; $mi++) {
                    $mixPct       = (float)($mixRates[$mi] ?? 0) / 100;
                    $productLoans = self::productLoans($monthlyTotalLoans[$mi], $mixPct);
                    if ($productLoans <= 0) continue;
                    $avgLoan     = (float)($avgAmts[$mi] ?? 0);
                    if ($avgLoan <= 0) continue;
                    $disbAmt     = $productLoans * $avgLoan;

                    if ($fundedBy === 'by_odas') {
                        $odaDisbursements[$mi] += $disbAmt;
                    } else {
                        $mtlDisbursements[$mi] += $disbAmt;
                    }
                }
            }
        }

        // Read new-branch product rows and their monthly disbursement amounts
        $newBranchConfig = DB::table('microfinance_new_branch_configs')
            ->where('study_id', $studyId)->first();

        if ($newBranchConfig) {
            $newBranchRows = json_decode($newBranchConfig->product_mix_config ?? '[]', true) ?? [];

            foreach ($newBranchRows as $nbRow) {
                $fundedBy    = $nbRow['funded_by'] ?? 'by_odas';
                $avgAmounts  = $nbRow['avg_amount_monthly'] ?? [];

                // New branches: disbursement = num_loans × avg_amount per month
                // num_loans comes from branch hiring × cases, already aggregated in projection_rows
                // We approximate using the monthly_disbursements if stored, or use avg_amount × branch loan count.
                // The most reliable source: the projection_results already include new branch disbursements
                // in the totals. To split them, we use the product mix % from the nb config.
                $mixRates = $nbRow['product_mix_monthly'] ?? [];

                // Build new-branch loan count similarly
                $nbHiringData = json_decode($newBranchConfig->hiring_data ?? '[]', true) ?? [];
                $nbMonthlyLoans = array_fill(0, $totalMonths, 0);
                foreach ($nbHiringData as $lo) {
                    $initialCount = (int)($lo['initial_count'] ?? 0);
                    $hiring       = $lo['hiring'] ?? [];
                    $cases        = $lo['cases'] ?? [];
                    $cumCount     = $initialCount;
                    for ($mi = 0; $mi < $totalMonths; $mi++) {
                        $cumCount += (int)($hiring[$mi] ?? 0);
                        $nbMonthlyLoans[$mi] += $cumCount * (int)($cases[$mi] ?? 0);
                    }
                }

                for ($mi = 0; $mi < $totalMonths; $mi++) {
                    $mixPct       = (float)($mixRates[$mi] ?? 0) / 100;
                    $productLoans = self::productLoans($nbMonthlyLoans[$mi], $mixPct);
                    if ($productLoans <= 0) continue;
                    $avgLoan = (float)($avgAmounts[$mi] ?? 25000);
                    if ($avgLoan <= 0) $avgLoan = 25000;
                    $disbAmt = $productLoans * $avgLoan;

                    if ($fundedBy === 'by_odas') {
                        $odaDisbursements[$mi] += $disbAmt;
                    } else {
                        $mtlDisbursements[$mi] += $disbAmt;
                    }
                }
            }
        }

        $savedResults = DB::table('microfinance_projection_results')
            ->where('study_id', $studyId)
            ->orderBy('month_index')
            ->get()->map(fn($r) => (array) $r)->toArray();

        return Inertia::render('FinancialStudies/Sales/MicrofinanceFunding', [
            'company'                 => $company,
            'study'                   => $study,
            'revenueStreams'          => $revenueStreams,
            'sectionStatuses'         => $sectionStatuses,
            'savedFunding'            => $savedFunding,
            'savedResults'            => $savedResults,
            'gaMarginMf'              => self::bankMargins($ga) ?: array_fill(0, $totalMonths, 3),
            'gaOdaRate'               => $this->odaRatesFromGA($ga, $totalMonths),   // Net CBE + ODA margin, per month
            'aggregatedDisbursements' => $aggregatedDisbursements,
            'odaDisbursements'        => $odaDisbursements,
            'mtlDisbursements'        => $mtlDisbursements,
            'totalMonths'             => $totalMonths,
        ]);
    }

    public function fundingSave(Request $request, $companyId, $studyId)
    {
        [$company, $study] = $this->resolveStudy($companyId, $studyId);
        $totalMonths = StudyPeriod::months($study);   // to December of the last year (round 3, as Vero)
        $f = $request->input('funding', []);

        DB::table('microfinance_funding_configs')
            ->updateOrInsert(
                ['study_id' => $studyId],
                [
                    'oda_equity_pct' => json_encode($f['oda_equity_pct'] ?? array_fill(0, $totalMonths, 20)),
                    'oda_oda_pct'    => json_encode($f['oda_oda_pct']    ?? array_fill(0, $totalMonths, 80)),
                    'oda_rate'       => json_encode($f['oda_rate']        ?? array_fill(0, $totalMonths, 5)),
                    'mtl_equity_pct' => json_encode($f['mtl_equity_pct'] ?? array_fill(0, $totalMonths, 20)),
                    'mtl_loans_pct'  => json_encode($f['mtl_loans_pct']  ?? array_fill(0, $totalMonths, 80)),
                    'mtl_loans_rate' => json_encode($f['mtl_loans_rate'] ?? array_fill(0, $totalMonths, 22)),
                    'updated_at'     => now(),
                    'created_at'     => now(),
                ]
            );

        StudySectionStatus::markSaved($studyId, 'micro_finance');

        return back()->with('flash', ['type' => 'success', 'message' => 'Funding structure saved.']);
    }

    public function fundingCalculate(Request $request, $companyId, $studyId)
    {
        // Run existing branches calculation (writes source='existing') — no HTTP response
        $this->calculate($companyId, $studyId, false);

        // Run new branches calculation (writes source='new_branches') — no HTTP response
        $this->newBranchesCalculate($companyId, $studyId, false);

        // Financial Results aggregator reads ALL rows with no source filter.
        // existing + new_branches rows sum to the correct combined total.
        StudySectionStatus::markCalculated($studyId, 'micro_finance');
        SecuritizationCalculator::recalculateForStudy((int) $studyId, 'micro_finance');

        return back()->with('flash', ['type' => 'success', 'message' => 'Microfinance portfolio funding calculated.']);
    }

   
// ══════════════════════════════════════════════════════════════════════════
//  I — LOAN REPORT (JSON API)
//  GET /companies/{company}/financial-studies/{study}/sales/microfinance/funding/report
// ══════════════════════════════════════════════════════════════════════════

public function fundingLoanReport($companyId, $studyId)
{
    [$company, $study] = $this->resolveStudy($companyId, $studyId);

    $totalMonths  = StudyPeriod::months($study);   // to December of the last year (round 3, as Vero)
    $ga           = $this->getGA($study);
    $studyStart   = Carbon::parse($study->study_start_date ?? now()->startOfYear());
    $cbeRates     = $this->buildCbeRates($ga, $totalMonths);

    $fundingConfig = DB::table('microfinance_funding_configs')
        ->where('study_id', $studyId)
        ->first();

    $odaRate = $this->odaRatesFromGA($ga, $totalMonths);   // CBE + ODA margin (General Assumptions)
    $odaDebtPct = $fundingConfig ? json_decode($fundingConfig->oda_oda_pct   ?? '[]', true) : array_fill(0, $totalMonths, 80);
    $mtlDebtPct = $fundingConfig ? json_decode($fundingConfig->mtl_loans_pct ?? '[]', true) : array_fill(0, $totalMonths, 80);

    // Load all product rows across all scopes
    $rows = DB::table('microfinance_projection_rows')
        ->where('study_id', $studyId)
        ->orderBy('row_order')
        ->get();

    // Load config for loan officer data
    $config = DB::table('microfinance_projection_configs')
        ->where('study_id', $studyId)
        ->first();

    // Build monthly total loans (loan officers × cases) — same as calculate()
    $monthlyTotalLoans = array_fill(0, $totalMonths, 0);

    $loOfficers = $config ? json_decode($config->loan_officers_hiring ?? '[]', true) : [];
    foreach ($loOfficers as $lo) {
        $hiring   = $lo['hiring'] ?? [];
        $initCount = (int)($lo['initial_count'] ?? 0);
        $cases    = $lo['cases'] ?? [];
        $cumCount = $initCount;
        for ($mi = 0; $mi < $totalMonths; $mi++) {
            $cumCount += (int)($hiring[$mi] ?? 0);
            $monthlyTotalLoans[$mi] += $cumCount * (int)($cases[$mi] ?? 0);
        }
    }

    // Also include new branch loan officers if present
    $newBranchConfig = DB::table('microfinance_new_branch_configs')
        ->where('study_id', $studyId)
        ->where('scope_type', 'all_branches')
        ->first();

    if ($newBranchConfig) {
        $nbLo = json_decode($newBranchConfig->new_loan_officers_hiring ?? '[]', true);
        $nbCases = json_decode($newBranchConfig->new_loan_officers_cases ?? '[]', true);
        $branchOpenings = json_decode($newBranchConfig->branch_openings ?? '[]', true);

        // Accumulate new branch loan officers per month
        foreach ($nbLo as $loKey => $hiringArr) {
            $cumNb = 0;
            for ($mi = 0; $mi < $totalMonths; $mi++) {
                $cumNb += (int)($hiringArr[$mi] ?? 0);
                $monthlyTotalLoans[$mi] += $cumNb * (int)(($nbCases[$loKey][$mi] ?? 0));
            }
        }
    }

    $loans = [];

    foreach ($rows as $row) {
        $flatRates  = json_decode($row->flat_rate_monthly, true) ?? [];
        $mixRates   = json_decode($row->product_mix_monthly ?? '[]', true) ?? [];
        $avgAmts    = json_decode($row->avg_amount_monthly, true) ?? [];
        $tenor      = (int) $row->tenor_months;
        // no grace on a microfinance loan (phase 4); the setup fee is part of the flat rate (MicrofinanceLoanSchedule)
        $setupFeeRates     = json_decode($row->setup_fee_rate_monthly ?? 'null', true) ?? [];
        $setupFeeDurations = json_decode($row->setup_fee_duration_monthly ?? 'null', true) ?? [];
        $earlyCount = (int)($row->early_payment_installments_count ?? 0);
        $fundedBy   = $row->funded_by;

        for ($disbMi = 0; $disbMi < $totalMonths; $disbMi++) {
            $mixPct       = (float)($mixRates[$disbMi] ?? 0) / 100;
            $totalLoans   = $monthlyTotalLoans[$disbMi];
            $productLoans = self::productLoans($totalLoans, $mixPct);
            if ($productLoans <= 0) continue;

            $avgLoan     = (float)($avgAmts[$disbMi] ?? 25000);
            if ($avgLoan <= 0) $avgLoan = 25000;

            $totalDisbAmt     = $productLoans * $avgLoan;
            $debtPct          = ($fundedBy === 'by_odas')
                ? (float)($odaDebtPct[$disbMi] ?? 80) / 100
                : (float)($mtlDebtPct[$disbMi] ?? 80) / 100;
            $fundingPrincipal = $totalDisbAmt * $debtPct;

            $flatPct          = (float)($flatRates[$disbMi] ?? 30);

            $disbDate = $studyStart->copy()->addMonths($disbMi)->startOfMonth();

            // Bank margin as fraction
            $bankMargin = (float)(self::bankMargins($ga)[$disbMi] ?? 3) / 100;
            $bankCorridorChanges = $this->buildBankCorridorChanges($cbeRates, $bankMargin, $studyStart, $disbMi);

            // Client loan — apply early-payment bundling to match calculate() logic
            $clientSchedule = [];
            $clientSummary  = ['total_interest' => 0, 'total_paid' => 0];
            $rawSchedule    = MicrofinanceLoanSchedule::client($totalDisbAmt, $flatPct, (float)($setupFeeRates[$disbMi] ?? 1), (int) round((float)($setupFeeDurations[$disbMi] ?? 12)), $tenor, $disbDate);
            $clientSchedule = $this->applyEarlyPaymentToSchedule($rawSchedule, $earlyCount);
            foreach ($clientSchedule as $p) {
                if (($p['row_type'] ?? '') === 'disbursement') continue;
                $clientSummary['total_interest'] += (float)($p['interest'] ?? $p['interest_payment'] ?? 0);
                $clientSummary['total_paid']     += (float)($p['installment'] ?? 0);
            }
            $clientRatePct = round((float) ($rawSchedule[0]['annual_rate'] ?? 0) * 100, 4);   // the rate of the first month

            // Funding loan (bank or ODA) — annual_rate as decimal fraction
            $fundingSchedule = [];
            $fundingSummary  = ['total_interest' => 0, 'total_paid' => 0];
            $fundingRatePct  = 0; // stored as % for display label only

            if ($fundedBy === 'by_bank' || $fundedBy === 'by_mtl') {
                // $cbeRates[$disbMi] and $bankMargin are already fractions
                $bankAnnualRate = $cbeRates[$disbMi] + $bankMargin;
                $fundingRatePct = round($bankAnnualRate * 100, 4); // for display
                try {
                    $br = LoanEngine::generate([
                        'principal'            => $fundingPrincipal,
                        'annual_rate'          => $bankAnnualRate,  // decimal fraction e.g. 0.25
                        'term_months'          => $tenor,
                        'disbursement_date'    => $disbDate->format('Y-m-d'),
                        'schedule_type'        => 'normal',
                        'payment_timing'       => 'end',
                        'installment_interval' => 'monthly',
                        'step_pct'             => 0,
                        'step_interval'        => 'annual',
                        'corridor_changes'     => $bankCorridorChanges,
                    ]);
                    $fundingSchedule = $br['schedule'] ?? [];
                    foreach ($fundingSchedule as $p) {
                        if (($p['row_type'] ?? '') === 'disbursement') continue;
                        $fundingSummary['total_interest'] += (float)($p['interest'] ?? $p['interest_payment'] ?? 0);
                        $fundingSummary['total_paid']     += (float)($p['installment'] ?? 0);
                    }
                } catch (\Exception $e) {}
            } elseif ($fundedBy === 'by_odas') {
                // odaRate stored as percentage — convert to fraction for LoanEngine
                $odaAnnualRate  = (float)($odaRate[$disbMi] ?? 5) / 100;
                $fundingRatePct = (float)($odaRate[$disbMi] ?? 5); // for display
                try {
                    $or = LoanEngine::generate([
                        'principal'            => $fundingPrincipal,  // debt-funded portion only
                        'annual_rate'          => $odaAnnualRate,     // decimal fraction e.g. 0.05
                        'term_months'          => $tenor,
                        'disbursement_date'    => $disbDate->format('Y-m-d'),
                        'schedule_type'        => 'normal',
                        'payment_timing'       => 'end',
                        'installment_interval' => 'monthly',
                        'step_pct'             => 0,
                        'step_interval'        => 'annual',
                        'corridor_changes'     => [],
                    ]);
                    $fundingSchedule = $or['schedule'] ?? [];
                    foreach ($fundingSchedule as $p) {
                        if (($p['row_type'] ?? '') === 'disbursement') continue;
                        $fundingSummary['total_interest'] += (float)($p['interest'] ?? $p['interest_payment'] ?? 0);
                        $fundingSummary['total_paid']     += (float)($p['installment'] ?? 0);
                    }
                } catch (\Exception $e) {}
            }

            $loans[] = [
                'product_name'      => $row->product_name,
                'disb_month_label'  => $disbDate->format('M Y'),
                'funded_by'         => $fundedBy,
                'tenor_months'      => $tenor,
                'early_count'       => $earlyCount,
                'num_loans'         => (int) $productLoans,
                'flat_rate_pct'     => $flatPct,
                'client_principal'  => $totalDisbAmt,
                'client_rate_pct'   => $clientRatePct,  // display as % e.g. 49.75
                'client_schedule'   => $clientSchedule,
                'client_summary'    => $clientSummary,
                'funding_principal' => $fundingPrincipal,            // debt-funded portion only
                'funding_rate_pct'  => $fundingRatePct,              // already % for display
                'funding_schedule'  => $fundingSchedule,
                'funding_summary'   => $fundingSummary,
            ];
        }
    }

    return response()->json(['loans' => $loans]);
}

// ══════════════════════════════════════════════════════════════════════════
//  J — LOAN REPORT EXCEL EXPORT
//  GET /companies/{company}/financial-studies/{study}/sales/microfinance/funding/report/export
// ══════════════════════════════════════════════════════════════════════════

public function fundingLoanReportExport($companyId, $studyId)
{
    $reportResponse = $this->fundingLoanReport($companyId, $studyId);
    $data           = json_decode($reportResponse->getContent(), true);
    $loans          = $data['loans'] ?? [];

    if (empty($loans)) {
        abort(404, 'No loan data to export.');
    }

    $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
    $spreadsheet->removeSheetByIndex(0);

    $navy   = 'FF0B1120';
    $blue   = 'FF1E3A5F';
    $green  = 'FF0D2010';
    $amber  = 'FF3A2A05';
    $white  = 'FFE2E8F0';
    $cyan   = 'FF93C5FD';
    $teal   = 'FF6EE7B7';
    $yellow = 'FFFBBF24';

    foreach ($loans as $li => $loan) {
        $sheetName = substr(
            ($loan['product_name'] ?? 'Loan') . ' ' . ($loan['disb_month_label'] ?? ''),
            0, 31
        );
        $sheet = new \PhpOffice\PhpSpreadsheet\Worksheet\Worksheet($spreadsheet, $sheetName);
        $spreadsheet->addSheet($sheet);

        $styleTitle = [
            'font'      => ['bold' => true, 'color' => ['argb' => 'FFFFFFFF'], 'size' => 11],
            'fill'      => ['fillType' => 'solid', 'startColor' => ['argb' => $navy]],
        ];
        $styleHeader = [
            'font'      => ['bold' => true, 'color' => ['argb' => $cyan]],
            'fill'      => ['fillType' => 'solid', 'startColor' => ['argb' => '0C1A2E']],
            'alignment' => ['horizontal' => 'center'],
        ];

        // Title row
        $sheet->mergeCells('A1:M1');
        $sheet->setCellValue('A1', 'Microfinance Loan Report — ' . ($loan['product_name'] ?? '') . ' — ' . ($loan['disb_month_label'] ?? ''));
        $sheet->getStyle('A1')->applyFromArray($styleTitle);
        $sheet->getRowDimension(1)->setRowHeight(22);

        // Summary info
        $sheet->setCellValue('A3', 'Product');
        $sheet->setCellValue('B3', $loan['product_name']);
        $sheet->setCellValue('A4', 'Disbursement Month');
        $sheet->setCellValue('B4', $loan['disb_month_label']);
        $sheet->setCellValue('A5', 'Funded By');
        $sheet->setCellValue('B5', $loan['funded_by'] === 'by_odas' ? 'ODA' : 'Bank MTL');
        $sheet->setCellValue('A6', 'Tenor (months)');
        $sheet->setCellValue('B6', $loan['tenor_months']);
        $sheet->setCellValue('A7', 'Number of Loans');
        $sheet->setCellValue('B7', $loan['num_loans']);
        $sheet->setCellValue('D3', 'Client Principal (EGP)');
        $sheet->setCellValue('E3', $loan['client_principal']);
        $sheet->setCellValue('D4', 'Client Rate (Decreasing %)');
        $sheet->setCellValue('E4', $loan['client_rate_pct']);
        $sheet->setCellValue('D5', 'Flat Rate (%)');
        $sheet->setCellValue('E5', $loan['flat_rate_pct']);
        $sheet->setCellValue('D6', 'Total Client Interest');
        $sheet->setCellValue('E6', $loan['client_summary']['total_interest']);
        $sheet->setCellValue('G3', 'Funding Principal (EGP)');
        $sheet->setCellValue('H3', $loan['funding_principal']);
        $sheet->setCellValue('G4', 'Funding Rate (%)');
        $sheet->setCellValue('H4', $loan['funding_rate_pct']);
        $sheet->setCellValue('G5', 'Total Funding Interest');
        $sheet->setCellValue('H5', $loan['funding_summary']['total_interest']);

        // Schedule header row
        $row = 10;
        $headers = [
            'A' => 'Period', 'B' => 'Date', 'C' => 'Opening Balance',
            'D' => 'Interest', 'E' => 'Installment', 'F' => 'Closing Balance',
            'G' => '',
            'H' => 'Period', 'I' => 'Date', 'J' => 'Opening Balance',
            'K' => 'Funding Interest', 'L' => 'Installment', 'M' => 'Closing Balance',
        ];
        foreach ($headers as $col => $header) {
            $sheet->setCellValue($col . $row, $header);
            if ($header !== '') {
                $sheet->getStyle($col . $row)->applyFromArray($styleHeader);
            }
        }

        // Section labels above headers
        $sheet->mergeCells('A9:F9');
        $sheet->setCellValue('A9', '📋 CLIENT LOAN');
        $sheet->getStyle('A9')->getFont()->setBold(true)->getColor()->setARGB($cyan);
        $sheet->getStyle('A9')->getFill()->setFillType('solid')->getStartColor()->setARGB($blue);

        $sheet->mergeCells('H9:M9');
        $lbl = $loan['funded_by'] === 'by_odas' ? '🌍 ODA LOAN' : '🏦 BANK MTL LOAN';
        $sheet->setCellValue('H9', $lbl);
        $fundingBg = $loan['funded_by'] === 'by_odas' ? $amber : $green;
        $fundingFg = $loan['funded_by'] === 'by_odas' ? $yellow : $teal;
        $sheet->getStyle('H9')->getFont()->setBold(true)->getColor()->setARGB($fundingFg);
        $sheet->getStyle('H9')->getFill()->setFillType('solid')->getStartColor()->setARGB($fundingBg);

        // Schedule rows
        $maxLen = max(count($loan['client_schedule'] ?? []), count($loan['funding_schedule'] ?? []));
        for ($si = 0; $si < $maxLen; $si++) {
            $row++;
            $cs = ($loan['client_schedule'] ?? [])[$si] ?? null;
            $fs = ($loan['funding_schedule'] ?? [])[$si] ?? null;

            $isDisb  = ($cs['row_type'] ?? $fs['row_type'] ?? '') === 'disbursement';
            $isGrace = ($cs['row_type'] ?? $fs['row_type'] ?? '') === 'grace';
            $bgArgb  = $isDisb ? 'FF0A1F0A' : ($isGrace ? 'FF1A180A' : ($si % 2 === 0 ? 'FF0B1323' : 'FF08101C'));

            if ($cs) {
                $sheet->setCellValue('A' . $row, $cs['period'] ?? 'D');
                $sheet->setCellValue('B' . $row, substr($cs['date'] ?? $cs['period_end'] ?? '', 0, 7));
                $sheet->setCellValue('C' . $row, $cs['opening_balance'] ?? 0);
                $sheet->setCellValue('D' . $row, $cs['interest'] ?? $cs['interest_payment'] ?? 0);
                $sheet->setCellValue('E' . $row, $cs['installment'] ?? 0);
                $sheet->setCellValue('F' . $row, $cs['closing_balance'] ?? 0);
                $sheet->getStyle('A' . $row . ':F' . $row)->getFill()->setFillType('solid')->getStartColor()->setARGB($bgArgb);
                $sheet->getStyle('C' . $row . ':F' . $row)->getNumberFormat()->setFormatCode('#,##0');
            }
            if ($fs) {
                $sheet->setCellValue('H' . $row, $fs['period'] ?? 'D');
                $sheet->setCellValue('I' . $row, substr($fs['date'] ?? $fs['period_end'] ?? '', 0, 7));
                $sheet->setCellValue('J' . $row, $fs['opening_balance'] ?? 0);
                $sheet->setCellValue('K' . $row, $fs['interest'] ?? $fs['interest_payment'] ?? 0);
                $sheet->setCellValue('L' . $row, $fs['installment'] ?? 0);
                $sheet->setCellValue('M' . $row, $fs['closing_balance'] ?? 0);
                $sheet->getStyle('H' . $row . ':M' . $row)->getFill()->setFillType('solid')->getStartColor()->setARGB($bgArgb);
                $sheet->getStyle('J' . $row . ':M' . $row)->getNumberFormat()->setFormatCode('#,##0');
            }

            // White text for all data rows
            $sheet->getStyle('A' . $row . ':F' . $row)->getFont()->getColor()->setARGB($white);
            $sheet->getStyle('H' . $row . ':M' . $row)->getFont()->getColor()->setARGB($white);
        }

        // Column widths
        foreach (['A' => 8, 'B' => 12, 'C' => 16, 'D' => 16, 'E' => 16, 'F' => 16,
                  'G' => 3, 'H' => 8, 'I' => 12, 'J' => 16, 'K' => 16, 'L' => 16, 'M' => 16] as $col => $width) {
            $sheet->getColumnDimension($col)->setWidth($width);
        }

        // Dark background for entire used range
        $sheet->getStyle('A1:M' . ($row + 1))->getFill()->setFillType('solid')->getStartColor()->setARGB($navy);
        $sheet->getStyle('A1:M' . ($row + 1))->getFont()->getColor()->setARGB($white);
    }

    $writer   = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);
    $filename = 'microfinance_loan_report_' . $studyId . '.xlsx';

    return response()->streamDownload(function () use ($writer) {
        $writer->save('php://output');
    }, $filename, [
        'Content-Type'  => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'Cache-Control' => 'max-age=0',
    ]);
}

// ══════════════════════════════════════════════════════════════════════════
//  K — EXISTING BRANCHES LOAN REPORT (JSON)
//  GET /companies/{company}/financial-studies/{study}/sales/microfinance/report
// ══════════════════════════════════════════════════════════════════════════

public function loanReport($companyId, $studyId)
{
    [$company, $study] = $this->resolveStudy($companyId, $studyId);

    $totalMonths = StudyPeriod::months($study);   // to December of the last year (round 3, as Vero)
    $ga          = $this->getGA($study);
    $cbeRates    = $this->buildCbeRates($ga, $totalMonths);
    $studyStart  = Carbon::parse($study->study_start_date ?? now()->startOfYear());

    $config = DB::table('microfinance_projection_configs')
        ->where('study_id', $studyId)->first();

    $fundingConfig = DB::table('microfinance_funding_configs')
        ->where('study_id', $studyId)->first();

    $odaRate    = $this->odaRatesFromGA($ga, $totalMonths);   // CBE + ODA margin (General Assumptions)
    $odaDebtPct = $fundingConfig ? json_decode($fundingConfig->oda_oda_pct   ?? '[]', true) : array_fill(0, $totalMonths, 80);
    $mtlDebtPct = $fundingConfig ? json_decode($fundingConfig->mtl_loans_pct ?? '[]', true) : array_fill(0, $totalMonths, 80);

    $loanOfficers = $config ? json_decode($config->loan_officers_hiring ?? '[]', true) : [];

    // Monthly total loan count across all officer types
    $monthlyTotalLoans = array_fill(0, $totalMonths, 0);
    foreach ($loanOfficers as $lo) {
        $initialCount = (int)($lo['initial_count'] ?? 0);
        $hiring = $lo['hiring'] ?? [];
        $cases  = $lo['cases']  ?? [];
        $cumCount = $initialCount;
        for ($mi = 0; $mi < $totalMonths; $mi++) {
            $cumCount += (int)($hiring[$mi] ?? 0);
            $monthlyTotalLoans[$mi] += $cumCount * (int)($cases[$mi] ?? 0);
        }
    }

    $rows = DB::table('microfinance_projection_rows')
        ->where('study_id', $studyId)
        ->where('scope_type', 'all_branches')
        ->orderBy('row_order')
        ->get();

    $loans = [];

    foreach ($rows as $row) {
        $flatRates  = json_decode($row->flat_rate_monthly, true) ?? [];
        $mixRates   = json_decode($row->product_mix_monthly ?? '[]', true) ?? [];
        $avgAmts    = json_decode($row->avg_amount_monthly, true) ?? [];
        $tenor      = (int) $row->tenor_months;
        // no grace on a microfinance loan (phase 4); the setup fee is part of the flat rate (MicrofinanceLoanSchedule)
        $setupFeeRates     = json_decode($row->setup_fee_rate_monthly ?? 'null', true) ?? [];
        $setupFeeDurations = json_decode($row->setup_fee_duration_monthly ?? 'null', true) ?? [];
        $earlyCount = (int)($row->early_payment_installments_count ?? 0);
        $fundedBy   = $row->funded_by;

        for ($disbMi = 0; $disbMi < $totalMonths; $disbMi++) {
            $mixPct       = (float)($mixRates[$disbMi] ?? 0) / 100;
            $totalLoans   = $monthlyTotalLoans[$disbMi];
            $productLoans = self::productLoans($totalLoans, $mixPct);
            if ($productLoans <= 0) continue;

            $avgLoan      = (float)($avgAmts[$disbMi] ?? 25000);
            if ($avgLoan <= 0) $avgLoan = 25000;

            $totalDisbAmt = $productLoans * $avgLoan;
            $flatPct      = (float)($flatRates[$disbMi] ?? 30);

            $disbDate   = $studyStart->copy()->addMonths($disbMi)->startOfMonth();
            $bankMargin = (float)(self::bankMargins($ga)[$disbMi] ?? 3) / 100;
            $bankCorridorChanges = $this->buildBankCorridorChanges($cbeRates, $bankMargin, $studyStart, $disbMi);

            $debtPct = ($fundedBy === 'by_odas')
                ? (float)($odaDebtPct[$disbMi] ?? 80) / 100
                : (float)($mtlDebtPct[$disbMi] ?? 80) / 100;
            $fundingPrincipal = $totalDisbAmt * $debtPct;

            // Client schedule — apply early-payment bundling to match calculate() logic
            $clientSchedule = [];
            $clientSummary  = ['total_interest' => 0, 'total_paid' => 0, 'total_principal' => 0];
            $rawSchedule    = MicrofinanceLoanSchedule::client($totalDisbAmt, $flatPct, (float)($setupFeeRates[$disbMi] ?? 1), (int) round((float)($setupFeeDurations[$disbMi] ?? 12)), $tenor, $disbDate);
            $clientSchedule = $this->applyEarlyPaymentToSchedule($rawSchedule, $earlyCount);
            $clientSummary  = MicrofinanceLoanSchedule::summary($rawSchedule);
            $clientRatePct = round((float) ($rawSchedule[0]['annual_rate'] ?? 0) * 100, 4);   // the rate of the first month

            // Funding schedule — bank is NOT affected by early payment
            $fundingSchedule = [];
            $fundingSummary  = ['total_interest' => 0, 'total_paid' => 0];
            $fundingRatePct  = 0;

            if ($fundedBy === 'by_bank' || $fundedBy === 'by_mtl') {
                $bankAnnualRate = $cbeRates[$disbMi] + $bankMargin;
                $fundingRatePct = round($bankAnnualRate * 100, 4);
                try {
                    $bankResult      = LoanEngine::generate([
                        'principal'            => $fundingPrincipal,
                        'annual_rate'          => $bankAnnualRate,
                        'term_months'          => $tenor,
                        'disbursement_date'    => $disbDate->format('Y-m-d'),
                        'schedule_type'        => 'normal',
                        'payment_timing'       => 'end',
                        'installment_interval' => 'monthly',
                        'step_pct'             => 0,
                        'step_interval'        => 'annual',
                        'corridor_changes'     => $bankCorridorChanges,
                    ]);
                    $fundingSchedule = $bankResult['schedule'] ?? [];
                    $fundingSummary  = $bankResult['summary'] ?? $fundingSummary;
                } catch (\Exception $e) {}
            } elseif ($fundedBy === 'by_odas') {
                $odaAnnualRate   = (float)($odaRate[$disbMi] ?? 5) / 100;
                $fundingRatePct  = round($odaAnnualRate * 100, 4);
                try {
                    $odaResult       = LoanEngine::generate([
                        'principal'            => $fundingPrincipal,
                        'annual_rate'          => $odaAnnualRate,
                        'term_months'          => $tenor,
                        'disbursement_date'    => $disbDate->format('Y-m-d'),
                        'schedule_type'        => 'normal',
                        'payment_timing'       => 'end',
                        'installment_interval' => 'monthly',
                        'step_pct'             => 0,
                        'step_interval'        => 'annual',
                        'corridor_changes'     => [],
                    ]);
                    $fundingSchedule = $odaResult['schedule'] ?? [];
                    $fundingSummary  = $odaResult['summary'] ?? $fundingSummary;
                } catch (\Exception $e) {}
            }

            $loans[] = [
                'product_name'      => $row->product_name,
                'disb_month_label'  => $disbDate->format('M Y'),
                'funded_by'         => $fundedBy,
                'tenor_months'      => $tenor,
                'early_count'       => $earlyCount,
                'num_loans'         => (int) $productLoans,
                'avg_loan_amount'   => $avgLoan,
                'flat_rate_pct'     => $flatPct,
                'client_principal'  => $totalDisbAmt,
                'client_rate_pct'   => $clientRatePct,
                'debt_pct'          => round($debtPct * 100, 1),
                'funding_principal' => $fundingPrincipal,
                'funding_rate_pct'  => $fundingRatePct,
                'client_schedule'   => $clientSchedule,
                'client_summary'    => $clientSummary,
                'funding_schedule'  => $fundingSchedule,
                'funding_summary'   => $fundingSummary,
            ];
        }
    }

    return response()->json(['loans' => $loans]);
}

// ══════════════════════════════════════════════════════════════════════════
//  L — EXISTING BRANCHES LOAN REPORT EXCEL EXPORT
//  GET /companies/{company}/financial-studies/{study}/sales/microfinance/report/export
// ══════════════════════════════════════════════════════════════════════════

public function loanReportExport($companyId, $studyId)
{
    $reportResponse = $this->loanReport($companyId, $studyId);
    $data           = json_decode($reportResponse->getContent(), true);
    $loans          = $data['loans'] ?? [];

    if (empty($loans)) {
        abort(404, 'No loan data to export.');
    }

    $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
    $spreadsheet->removeSheetByIndex(0);

    $navy   = 'FF0B1120';
    $blue   = 'FF1E3A5F';
    $green  = 'FF0D2010';
    $amber  = 'FF3A2A05';
    $white  = 'FFE2E8F0';
    $cyan   = 'FF93C5FD';
    $teal   = 'FF6EE7B7';
    $yellow = 'FFFBBF24';

    foreach ($loans as $li => $loan) {
        $sheetName = substr(
            ($loan['product_name'] ?? 'Loan') . ' ' . ($loan['disb_month_label'] ?? ''),
            0, 31
        );
        $sheet = new \PhpOffice\PhpSpreadsheet\Worksheet\Worksheet($spreadsheet, $sheetName);
        $spreadsheet->addSheet($sheet);

        $styleTitle  = ['font' => ['bold' => true, 'color' => ['argb' => 'FFFFFFFF'], 'size' => 11], 'fill' => ['fillType' => 'solid', 'startColor' => ['argb' => $navy]]];
        $styleHeader = ['font' => ['bold' => true, 'color' => ['argb' => $cyan]], 'fill' => ['fillType' => 'solid', 'startColor' => ['argb' => '0C1A2E']], 'alignment' => ['horizontal' => 'center']];

        $sheet->mergeCells('A1:M1');
        $sheet->setCellValue('A1', 'Microfinance Loan Report — ' . ($loan['product_name'] ?? '') . ' — ' . ($loan['disb_month_label'] ?? ''));
        $sheet->getStyle('A1')->applyFromArray($styleTitle);
        $sheet->getRowDimension(1)->setRowHeight(22);

        $sheet->setCellValue('A3', 'Product');          $sheet->setCellValue('B3', $loan['product_name']);
        $sheet->setCellValue('A4', 'Disbursement Month'); $sheet->setCellValue('B4', $loan['disb_month_label']);
        $sheet->setCellValue('A5', 'Funded By');         $sheet->setCellValue('B5', $loan['funded_by'] === 'by_odas' ? 'ODA' : 'Bank MTL');
        $sheet->setCellValue('A6', 'Tenor (months)');    $sheet->setCellValue('B6', $loan['tenor_months']);
        $sheet->setCellValue('A7', 'Number of Loans');   $sheet->setCellValue('B7', $loan['num_loans']);
        $sheet->setCellValue('A8', 'Avg Loan Amount');   $sheet->setCellValue('B8', $loan['avg_loan_amount']);
        $sheet->setCellValue('D3', 'Total Disbursement (EGP)'); $sheet->setCellValue('E3', $loan['client_principal']);
        $sheet->setCellValue('D4', 'Flat Rate (%)');     $sheet->setCellValue('E4', $loan['flat_rate_pct']);
        $sheet->setCellValue('D5', 'Decreasing Rate (%)'); $sheet->setCellValue('E5', $loan['client_rate_pct']);
        $sheet->setCellValue('D6', 'Total Client Interest'); $sheet->setCellValue('E6', $loan['client_summary']['total_interest'] ?? 0);
        $sheet->setCellValue('G3', 'Funding Principal (EGP)'); $sheet->setCellValue('H3', $loan['funding_principal']);
        $sheet->setCellValue('G4', 'Funding Rate (%)');  $sheet->setCellValue('H4', $loan['funding_rate_pct']);
        $sheet->setCellValue('G5', 'Debt %');            $sheet->setCellValue('H5', $loan['debt_pct']);
        $sheet->setCellValue('G6', 'Total Funding Interest'); $sheet->setCellValue('H6', $loan['funding_summary']['total_interest'] ?? 0);

        $row = 10;
        $headers = ['A' => 'Period', 'B' => 'Date', 'C' => 'Opening Bal', 'D' => 'Interest', 'E' => 'Principal', 'F' => 'Installment', 'G' => 'Closing Bal', 'H' => '', 'I' => 'Period', 'J' => 'Date', 'K' => 'Opening Bal', 'L' => 'Funding Interest', 'M' => 'Installment'];
        foreach ($headers as $col => $header) {
            $sheet->setCellValue($col . $row, $header);
            if ($header !== '') $sheet->getStyle($col . $row)->applyFromArray($styleHeader);
        }

        $sheet->mergeCells('A9:G9');
        $sheet->setCellValue('A9', '📋 CLIENT LOAN');
        $sheet->getStyle('A9')->getFont()->setBold(true)->getColor()->setARGB($cyan);
        $sheet->getStyle('A9')->getFill()->setFillType('solid')->getStartColor()->setARGB($blue);

        $sheet->mergeCells('I9:M9');
        $lbl = $loan['funded_by'] === 'by_odas' ? '🌍 ODA LOAN' : '🏦 BANK MTL LOAN';
        $sheet->setCellValue('I9', $lbl);
        $fundingBg = $loan['funded_by'] === 'by_odas' ? $amber : $green;
        $fundingFg = $loan['funded_by'] === 'by_odas' ? $yellow : $teal;
        $sheet->getStyle('I9')->getFont()->setBold(true)->getColor()->setARGB($fundingFg);
        $sheet->getStyle('I9')->getFill()->setFillType('solid')->getStartColor()->setARGB($fundingBg);

        $maxLen = max(count($loan['client_schedule'] ?? []), count($loan['funding_schedule'] ?? []));
        for ($si = 0; $si < $maxLen; $si++) {
            $row++;
            $cs = ($loan['client_schedule'] ?? [])[$si] ?? null;
            $fs = ($loan['funding_schedule'] ?? [])[$si] ?? null;
            $isDisb  = ($cs['row_type'] ?? $fs['row_type'] ?? '') === 'disbursement';
            $bgArgb  = $isDisb ? 'FF0A1F0A' : ($si % 2 === 0 ? 'FF0B1323' : 'FF08101C');

            if ($cs) {
                $sheet->setCellValue('A' . $row, $cs['period'] ?? 'D');
                $sheet->setCellValue('B' . $row, substr($cs['date'] ?? $cs['period_end'] ?? '', 0, 7));
                $sheet->setCellValue('C' . $row, $cs['opening_balance'] ?? 0);
                $sheet->setCellValue('D' . $row, $cs['interest'] ?? $cs['interest_payment'] ?? 0);
                $sheet->setCellValue('E' . $row, $cs['principal'] ?? 0);
                $sheet->setCellValue('F' . $row, $cs['installment'] ?? 0);
                $sheet->setCellValue('G' . $row, $cs['closing_balance'] ?? 0);
                $sheet->getStyle('A' . $row . ':G' . $row)->getFill()->setFillType('solid')->getStartColor()->setARGB($bgArgb);
                $sheet->getStyle('C' . $row . ':G' . $row)->getNumberFormat()->setFormatCode('#,##0');
            }
            if ($fs) {
                $sheet->setCellValue('I' . $row, $fs['period'] ?? 'D');
                $sheet->setCellValue('J' . $row, substr($fs['date'] ?? $fs['period_end'] ?? '', 0, 7));
                $sheet->setCellValue('K' . $row, $fs['opening_balance'] ?? 0);
                $sheet->setCellValue('L' . $row, $fs['interest'] ?? $fs['interest_payment'] ?? 0);
                $sheet->setCellValue('M' . $row, $fs['installment'] ?? 0);
                $sheet->getStyle('I' . $row . ':M' . $row)->getFill()->setFillType('solid')->getStartColor()->setARGB($bgArgb);
                $sheet->getStyle('K' . $row . ':M' . $row)->getNumberFormat()->setFormatCode('#,##0');
            }
            $sheet->getStyle('A' . $row . ':G' . $row)->getFont()->getColor()->setARGB($white);
            $sheet->getStyle('I' . $row . ':M' . $row)->getFont()->getColor()->setARGB($white);
        }

        foreach (['A' => 8, 'B' => 12, 'C' => 16, 'D' => 16, 'E' => 16, 'F' => 16, 'G' => 16, 'H' => 3, 'I' => 8, 'J' => 12, 'K' => 16, 'L' => 16, 'M' => 16] as $col => $width) {
            $sheet->getColumnDimension($col)->setWidth($width);
        }

        $sheet->getStyle('A1:M' . ($row + 1))->getFill()->setFillType('solid')->getStartColor()->setARGB($navy);
        $sheet->getStyle('A1:M' . ($row + 1))->getFont()->getColor()->setARGB($white);
    }

    $writer   = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);
    $filename = 'microfinance_existing_loan_report_' . $studyId . '.xlsx';

    return response()->streamDownload(function () use ($writer) {
        $writer->save('php://output');
    }, $filename, [
        'Content-Type'  => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'Cache-Control' => 'max-age=0',
    ]);
}

// ══════════════════════════════════════════════════════════════════════════
//  M — NEW BRANCHES LOAN REPORT (JSON API)
//  GET /companies/{company}/financial-studies/{study}/sales/microfinance/new-branches/report
// ══════════════════════════════════════════════════════════════════════════

public function newBranchesLoanReport($companyId, $studyId)
{
    [$company, $study] = $this->resolveStudy($companyId, $studyId);

    $totalMonths = StudyPeriod::months($study);   // to December of the last year (round 3, as Vero)
    $ga          = $this->getGA($study);
    $cbeRates    = $this->buildCbeRates($ga, $totalMonths);
    $studyStart  = Carbon::parse($study->study_start_date ?? now()->startOfYear());

    $newBranchConfig = DB::table('microfinance_new_branch_configs')
        ->where('study_id', $studyId)
        ->where('scope_type', 'all_branches')
        ->first();

    if (!$newBranchConfig) {
        return response()->json(['loans' => []]);
    }

    $fundingConfig = DB::table('microfinance_funding_configs')
        ->where('study_id', $studyId)->first();

    $odaRate    = $this->odaRatesFromGA($ga, $totalMonths);   // CBE + ODA margin (General Assumptions)
    $odaDebtPct = $fundingConfig ? json_decode($fundingConfig->oda_oda_pct   ?? '[]', true) : array_fill(0, $totalMonths, 80);
    $mtlDebtPct = $fundingConfig ? json_decode($fundingConfig->mtl_loans_pct ?? '[]', true) : array_fill(0, $totalMonths, 80);

    // Monthly total loan count from NB loan officers
    $nbLOHiring = json_decode($newBranchConfig->new_loan_officers_hiring ?? '[]', true) ?? [];
    $nbLOCases  = json_decode($newBranchConfig->new_loan_officers_cases  ?? '[]', true) ?? [];

    $monthlyTotalLoans = array_fill(0, $totalMonths, 0);
    foreach ($nbLOHiring as $idx => $loEntry) {
        $initialCount = (int)($loEntry['initial_count'] ?? 0);
        $hiring       = $loEntry['hiring_by_month'] ?? [];
        $casesEntry   = $nbLOCases[$idx] ?? [];
        $cases        = $casesEntry['cases_by_month'] ?? [];
        $cumCount     = $initialCount;
        for ($mi = 0; $mi < $totalMonths; $mi++) {
            $cumCount += (int)($hiring[$mi] ?? 0);
            $monthlyTotalLoans[$mi] += $cumCount * (int)($cases[$mi] ?? 0);
        }
    }

    $productMixConfig = json_decode($newBranchConfig->product_mix_config ?? '[]', true) ?? [];
    $loans = [];

    foreach ($productMixConfig as $row) {
        $tenor      = (int)($row['tenor_months'] ?? 12);
        // no grace on a microfinance loan (phase 4); the setup fee is part of the flat rate (MicrofinanceLoanSchedule)
        $setupFeeRates     = $row['setup_fee_rate_monthly'] ?? [];
        $setupFeeDurations = $row['setup_fee_duration_monthly'] ?? [];
        $earlyCount = (int)($row['early_payment_installments_count'] ?? 0);
        $fundedBy   = $row['funded_by'] ?? 'by_odas';
        $avgLoan    = (float)($row['avg_loan_amount'] ?? 25000);
        $mixRates   = $row['product_mix_monthly'] ?? array_fill(0, $totalMonths, 0);
        $flatRates  = $row['flat_rate_monthly']   ?? array_fill(0, $totalMonths, 30);

        for ($disbMi = 0; $disbMi < $totalMonths; $disbMi++) {
            $mixPct       = (float)($mixRates[$disbMi] ?? 0) / 100;
            $productLoans = self::productLoans($monthlyTotalLoans[$disbMi], $mixPct);
            if ($productLoans <= 0) continue;
            if ($avgLoan <= 0) $avgLoan = 25000;

            $totalDisbAmt     = $productLoans * $avgLoan;
            $flatPct          = (float)($flatRates[$disbMi] ?? 30);
            $disbDate         = $studyStart->copy()->addMonths($disbMi)->startOfMonth();
            $bankMargin       = (float)(self::bankMargins($ga)[$disbMi] ?? 3) / 100;
            $bankCorridorChanges = $this->buildBankCorridorChanges($cbeRates, $bankMargin, $studyStart, $disbMi);

            $debtPct          = ($fundedBy === 'by_odas')
                ? (float)($odaDebtPct[$disbMi] ?? 80) / 100
                : (float)($mtlDebtPct[$disbMi] ?? 80) / 100;
            $fundingPrincipal = $totalDisbAmt * $debtPct;

            // Client schedule — apply early-payment bundling to match calculate() logic
            $clientSchedule = []; $clientSummary = ['total_interest' => 0, 'total_paid' => 0];
            $rawSchedule    = MicrofinanceLoanSchedule::client($totalDisbAmt, $flatPct, (float)($setupFeeRates[$disbMi] ?? 1), (int) round((float)($setupFeeDurations[$disbMi] ?? 12)), $tenor, $disbDate);
            $clientSchedule = $this->applyEarlyPaymentToSchedule($rawSchedule, $earlyCount);
            $clientSummary  = MicrofinanceLoanSchedule::summary($rawSchedule);
            $clientRatePct = round((float) ($rawSchedule[0]['annual_rate'] ?? 0) * 100, 4);   // the rate of the first month

            // Funding schedule — bank is NOT affected by early payment
            $fundingSchedule = []; $fundingSummary = ['total_interest' => 0, 'total_paid' => 0]; $fundingRatePct = 0;
            if ($fundedBy === 'by_bank' || $fundedBy === 'by_mtl') {
                $bankAnnualRate = $cbeRates[$disbMi] + $bankMargin;
                $fundingRatePct = round($bankAnnualRate * 100, 4);
                try {
                    $br = LoanEngine::generate(['principal' => $fundingPrincipal, 'annual_rate' => $bankAnnualRate, 'term_months' => $tenor, 'disbursement_date' => $disbDate->format('Y-m-d'), 'schedule_type' => 'normal', 'payment_timing' => 'end', 'installment_interval' => 'monthly', 'step_pct' => 0, 'step_interval' => 'annual', 'corridor_changes' => $bankCorridorChanges]);
                    $fundingSchedule = $br['schedule'] ?? []; $fundingSummary = $br['summary'] ?? $fundingSummary;
                } catch (\Exception $e) {}
            } elseif ($fundedBy === 'by_odas') {
                $odaAnnualRate  = (float)($odaRate[$disbMi] ?? 5) / 100;
                $fundingRatePct = round($odaAnnualRate * 100, 4);
                try {
                    $or = LoanEngine::generate(['principal' => $fundingPrincipal, 'annual_rate' => $odaAnnualRate, 'term_months' => $tenor, 'disbursement_date' => $disbDate->format('Y-m-d'), 'schedule_type' => 'normal', 'payment_timing' => 'end', 'installment_interval' => 'monthly', 'step_pct' => 0, 'step_interval' => 'annual', 'corridor_changes' => []]);
                    $fundingSchedule = $or['schedule'] ?? []; $fundingSummary = $or['summary'] ?? $fundingSummary;
                } catch (\Exception $e) {}
            }

            $loans[] = ['product_name' => $row['product_name'] ?? 'Product', 'disb_month_label' => $disbDate->format('M Y'), 'funded_by' => $fundedBy, 'tenor_months' => $tenor, 'grace_months' => 0, 'early_count' => $earlyCount, 'num_loans' => (int) $productLoans, 'avg_loan_amount' => $avgLoan, 'flat_rate_pct' => $flatPct, 'client_principal' => $totalDisbAmt, 'client_rate_pct' => $clientRatePct, 'debt_pct' => round($debtPct * 100, 1), 'funding_principal' => $fundingPrincipal, 'funding_rate_pct' => $fundingRatePct, 'client_schedule' => $clientSchedule, 'client_summary' => $clientSummary, 'funding_schedule' => $fundingSchedule, 'funding_summary' => $fundingSummary];
        }
    }

    return response()->json(['loans' => $loans]);
}

// ══════════════════════════════════════════════════════════════════════════
//  N — NEW BRANCHES LOAN REPORT EXCEL EXPORT
//  GET /companies/{company}/financial-studies/{study}/sales/microfinance/new-branches/report/export
// ══════════════════════════════════════════════════════════════════════════

public function newBranchesLoanReportExport($companyId, $studyId)
{
    $reportResponse = $this->newBranchesLoanReport($companyId, $studyId);
    $data           = json_decode($reportResponse->getContent(), true);
    $loans          = $data['loans'] ?? [];
    if (empty($loans)) abort(404, 'No loan data to export.');

    $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
    $spreadsheet->removeSheetByIndex(0);
    $navy = 'FF0B1120'; $blue = 'FF1E3A5F'; $green = 'FF0D2010'; $amber = 'FF3A2A05';
    $white = 'FFE2E8F0'; $cyan = 'FF93C5FD'; $teal = 'FF6EE7B7'; $yellow = 'FFFBBF24';

    foreach ($loans as $loan) {
        $sheetName = substr(($loan['product_name'] ?? 'Loan') . ' ' . ($loan['disb_month_label'] ?? ''), 0, 31);
        $sheet = new \PhpOffice\PhpSpreadsheet\Worksheet\Worksheet($spreadsheet, $sheetName);
        $spreadsheet->addSheet($sheet);
        $styleTitle  = ['font' => ['bold' => true, 'color' => ['argb' => 'FFFFFFFF'], 'size' => 11], 'fill' => ['fillType' => 'solid', 'startColor' => ['argb' => $navy]]];
        $styleHeader = ['font' => ['bold' => true, 'color' => ['argb' => $cyan]], 'fill' => ['fillType' => 'solid', 'startColor' => ['argb' => '0C1A2E']], 'alignment' => ['horizontal' => 'center']];

        $sheet->mergeCells('A1:M1');
        $sheet->setCellValue('A1', 'Microfinance New Branches Loan Report — ' . ($loan['product_name'] ?? '') . ' — ' . ($loan['disb_month_label'] ?? ''));
        $sheet->getStyle('A1')->applyFromArray($styleTitle);
        $sheet->getRowDimension(1)->setRowHeight(22);

        $sheet->setCellValue('A3','Product');             $sheet->setCellValue('B3',$loan['product_name']);
        $sheet->setCellValue('A4','Disbursement Month');  $sheet->setCellValue('B4',$loan['disb_month_label']);
        $sheet->setCellValue('A5','Funded By');           $sheet->setCellValue('B5',$loan['funded_by']==='by_odas'?'ODA':'Bank MTL');
        $sheet->setCellValue('A6','Tenor (months)');      $sheet->setCellValue('B6',$loan['tenor_months']);
        $sheet->setCellValue('A7','Number of Loans');     $sheet->setCellValue('B7',$loan['num_loans']);
        $sheet->setCellValue('A8','Avg Loan Amount');     $sheet->setCellValue('B8',$loan['avg_loan_amount']);
        $sheet->setCellValue('D3','Total Disbursement');  $sheet->setCellValue('E3',$loan['client_principal']);
        $sheet->setCellValue('D4','Flat Rate (%)');       $sheet->setCellValue('E4',$loan['flat_rate_pct']);
        $sheet->setCellValue('D5','Decreasing Rate (%)'); $sheet->setCellValue('E5',$loan['client_rate_pct']);
        $sheet->setCellValue('D6','Total Client Interest');$sheet->setCellValue('E6',$loan['client_summary']['total_interest']??0);
        $sheet->setCellValue('G3','Funding Principal');   $sheet->setCellValue('H3',$loan['funding_principal']);
        $sheet->setCellValue('G4','Funding Rate (%)');    $sheet->setCellValue('H4',$loan['funding_rate_pct']);
        $sheet->setCellValue('G5','Debt %');              $sheet->setCellValue('H5',$loan['debt_pct']);
        $sheet->setCellValue('G6','Total Funding Interest');$sheet->setCellValue('H6',$loan['funding_summary']['total_interest']??0);

        $row = 10;
        foreach (['A'=>'Period','B'=>'Date','C'=>'Opening Bal','D'=>'Interest','E'=>'Principal','F'=>'Installment','G'=>'Closing Bal','H'=>'','I'=>'Period','J'=>'Date','K'=>'Opening Bal','L'=>'Funding Interest','M'=>'Installment'] as $col=>$hdr) {
            $sheet->setCellValue($col.$row,$hdr);
            if ($hdr!=='') $sheet->getStyle($col.$row)->applyFromArray($styleHeader);
        }
        $sheet->mergeCells('A9:G9'); $sheet->setCellValue('A9','📋 CLIENT LOAN');
        $sheet->getStyle('A9')->getFont()->setBold(true)->getColor()->setARGB($cyan);
        $sheet->getStyle('A9')->getFill()->setFillType('solid')->getStartColor()->setARGB($blue);
        $sheet->mergeCells('I9:M9');
        $sheet->setCellValue('I9',$loan['funded_by']==='by_odas'?'🌍 ODA LOAN':'🏦 BANK MTL LOAN');
        $fg=$loan['funded_by']==='by_odas'?$yellow:$teal; $bg=$loan['funded_by']==='by_odas'?$amber:$green;
        $sheet->getStyle('I9')->getFont()->setBold(true)->getColor()->setARGB($fg);
        $sheet->getStyle('I9')->getFill()->setFillType('solid')->getStartColor()->setARGB($bg);

        $maxLen = max(count($loan['client_schedule']??[]),count($loan['funding_schedule']??[]));
        for ($si=0;$si<$maxLen;$si++) {
            $row++; $cs=($loan['client_schedule']??[])[$si]??null; $fs=($loan['funding_schedule']??[])[$si]??null;
            $isDisb=($cs['row_type']??$fs['row_type']??'')==='disbursement';
            $bg=$isDisb?'FF0A1F0A':($si%2===0?'FF0B1323':'FF08101C');
            if ($cs) { $sheet->setCellValue('A'.$row,$cs['period']??'D'); $sheet->setCellValue('B'.$row,substr($cs['date']??$cs['period_end']??'',0,7)); $sheet->setCellValue('C'.$row,$cs['opening_balance']??0); $sheet->setCellValue('D'.$row,$cs['interest']??$cs['interest_payment']??0); $sheet->setCellValue('E'.$row,$cs['principal']??0); $sheet->setCellValue('F'.$row,$cs['installment']??0); $sheet->setCellValue('G'.$row,$cs['closing_balance']??0); $sheet->getStyle('A'.$row.':G'.$row)->getFill()->setFillType('solid')->getStartColor()->setARGB($bg); $sheet->getStyle('C'.$row.':G'.$row)->getNumberFormat()->setFormatCode('#,##0'); }
            if ($fs) { $sheet->setCellValue('I'.$row,$fs['period']??'D'); $sheet->setCellValue('J'.$row,substr($fs['date']??$fs['period_end']??'',0,7)); $sheet->setCellValue('K'.$row,$fs['opening_balance']??0); $sheet->setCellValue('L'.$row,$fs['interest']??$fs['interest_payment']??0); $sheet->setCellValue('M'.$row,$fs['installment']??0); $sheet->getStyle('I'.$row.':M'.$row)->getFill()->setFillType('solid')->getStartColor()->setARGB($bg); $sheet->getStyle('K'.$row.':M'.$row)->getNumberFormat()->setFormatCode('#,##0'); }
            $sheet->getStyle('A'.$row.':G'.$row)->getFont()->getColor()->setARGB($white);
            $sheet->getStyle('I'.$row.':M'.$row)->getFont()->getColor()->setARGB($white);
        }
        foreach (['A'=>8,'B'=>12,'C'=>16,'D'=>16,'E'=>16,'F'=>16,'G'=>16,'H'=>3,'I'=>8,'J'=>12,'K'=>16,'L'=>16,'M'=>16] as $col=>$w) $sheet->getColumnDimension($col)->setWidth($w);
        $sheet->getStyle('A1:M'.($row+1))->getFill()->setFillType('solid')->getStartColor()->setARGB($navy);
        $sheet->getStyle('A1:M'.($row+1))->getFont()->getColor()->setARGB($white);
    }

    $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);
    $filename = 'microfinance_new_branches_loan_report_'.$studyId.'.xlsx';
    return response()->streamDownload(function () use ($writer) {
        $writer->save('php://output');
    }, $filename, [
        'Content-Type'  => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'Cache-Control' => 'max-age=0',
    ]);
}


}