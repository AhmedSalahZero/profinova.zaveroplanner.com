<?php

namespace App\Http\Controllers;

use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use App\Models\Company;
use App\Services\StudySectionStatus;

class DashboardController extends Controller
{
    public function index(Request $request)
    {
        $user    = auth()->user();
        $company = $this->resolveCompany($request, $user);

        $props = [
            'companies'      => $user->is_super_admin
                ? Company::whereNull('deleted_at')->orderBy('name')
                    ->get(['id', 'name', 'is_active', 'legal_structure'])->toArray()
                : [],
            'currentCompany' => $company
                ? ['id' => $company->id, 'name' => $company->name, 'currency' => $company->currency ?? 'EGP']
                : null,
        ];

        if (!$company) {
            return Inertia::render('Dashboard/Index', array_merge($props, [
                'performance'         => null,
                'annualPlan'          => null,
                'financialStatements' => [],
                'kpiCards'            => [],
                'dateTo'              => null,
                'dateFrom'            => null,
            ]));
        }

        $cId = $company->id;

        // ── Resolve as-of date ────────────────────────────────────────────
        // Priority: 1) user-supplied ?date_to  2) latest date found in data
        $userDateTo = $request->filled('date_to')
            ? Carbon::parse($request->date_to)->endOfMonth()
            : null;

        $asOf = $userDateTo ?? $this->resolveLatestDataDate($cId);

        // If still null (no data at all) fall back to today
        if (!$asOf) {
            $asOf = Carbon::now()->endOfMonth();
        }

        // year-to-date from start: user can supply date_from, else Jan 1 of $asOf year
        $dateFrom = $request->filled('date_from')
            ? Carbon::parse($request->date_from)->startOfMonth()
            : $asOf->copy()->startOfYear();

        return Inertia::render('Dashboard/Index', array_merge($props, [
            'performance'         => $this->buildPerformance($cId, $asOf, $dateFrom),
            'annualPlan'          => $this->buildAnnualPlan($cId),
            'financialStatements' => $this->buildLastStatements($cId),
            'kpiCards'            => $this->buildKpiCards($cId, $asOf),
            // Passed back to Vue so the date picker shows the active selection
            'dateTo'   => $asOf->format('Y-m-d'),
            'dateFrom' => $dateFrom->format('Y-m-d'),
        ]));
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Scan all three data sources and return the latest date found across them.
    // ─────────────────────────────────────────────────────────────────────────
    private function resolveLatestDataDate(int $cId): ?Carbon
    {
        $dates = [];

        try {
            $d = DB::table('sales_data')
                ->join('sales_uploads', 'sales_uploads.id', '=', 'sales_data.upload_id')
                ->where('sales_uploads.company_id', $cId)
                ->max('sales_data.loan_disbursement_date');
            if ($d) $dates[] = $d;
        } catch (\Throwable $e) {}

        try {
            $d = DB::table('revenues_data')->where('company_id', $cId)->max('date');
            if ($d) $dates[] = $d;
        } catch (\Throwable $e) {}

        try {
            $d = DB::table('expense_data')->where('company_id', $cId)->max('date');
            if ($d) $dates[] = $d;
        } catch (\Throwable $e) {}

        if (empty($dates)) return null;

        return Carbon::parse(max($dates))->endOfMonth();
    }

    // ─────────────────────────────────────────────────────────────────────────
    // PERFORMANCE  ($asOf = end of selected month, $ytdFrom = Jan 1 of that year)
    // ─────────────────────────────────────────────────────────────────────────
    private function buildPerformance(int $cId, Carbon $asOf, Carbon $ytdFrom): array
    {
        $currFrom = $asOf->copy()->startOfMonth()->format('Y-m-d');
        $currTo   = $asOf->copy()->endOfMonth()->format('Y-m-d');
        $prevFrom = $asOf->copy()->subMonth()->startOfMonth()->format('Y-m-d');
        $prevTo   = $asOf->copy()->subMonth()->endOfMonth()->format('Y-m-d');
        $l3From   = $asOf->copy()->subMonths(2)->startOfMonth()->format('Y-m-d');
        $ytdF     = $ytdFrom->copy()->startOfMonth()->format('Y-m-d');
        $ytdT     = $currTo;

        return [
            'sales'         => $this->buildSalesPerf($cId, $currFrom, $currTo, $l3From, $ytdF, $ytdT, $prevFrom, $prevTo),
            'revenues'      => $this->buildRevenuesPerf($cId, $currFrom, $currTo, $l3From, $ytdF, $ytdT, $prevFrom, $prevTo),
            'expenses'      => $this->buildExpensesPerf($cId, $currFrom, $currTo, $l3From, $ytdF, $ytdT, $prevFrom, $prevTo),
            'profitability' => $this->buildProfitabilityPerf($cId, $currFrom, $currTo, $ytdF, $ytdT),
            'as_of_label'   => $asOf->format('F Y'),
        ];
    }

    // ── SALES ─────────────────────────────────────────────────────────────────
    // No direct company_id on sales_data — joins through sales_uploads
    private function buildSalesPerf(int $cId, $cf, $ct, $l3f, $ytdf, $ytdt, $pf, $pt): array
    {
        $hasData = DB::table('sales_data')
            ->join('sales_uploads', 'sales_uploads.id', '=', 'sales_data.upload_id')
            ->where('sales_uploads.company_id', $cId)
            ->exists();
        if (!$hasData) return $this->emptyPerf();

        $base = fn() => DB::table('sales_data')
            ->join('sales_uploads', 'sales_uploads.id', '=', 'sales_data.upload_id')
            ->where('sales_uploads.company_id', $cId);

        $curr = (float) $base()->whereBetween('sales_data.loan_disbursement_date', [$cf,   $ct  ])->sum('sales_data.loan_amount');
        $prev = (float) $base()->whereBetween('sales_data.loan_disbursement_date', [$pf,   $pt  ])->sum('sales_data.loan_amount');
        $l3   = (float) $base()->whereBetween('sales_data.loan_disbursement_date', [$l3f,  $ct  ])->sum('sales_data.loan_amount');
        $ytd  = (float) $base()->whereBetween('sales_data.loan_disbursement_date', [$ytdf, $ytdt])->sum('sales_data.loan_amount');

        $monthly = $base()
            ->whereBetween('sales_data.loan_disbursement_date', [$l3f, $ct])
            ->selectRaw("DATE_FORMAT(sales_data.loan_disbursement_date,'%b %Y') as label,
                         DATE_FORMAT(sales_data.loan_disbursement_date,'%Y%m')+0 as sk,
                         SUM(sales_data.loan_amount) as value")
            ->groupBy('label', 'sk')->orderBy('sk')
            ->pluck('value', 'label')->toArray();

        return [
            'current'  => $curr,
            'prev'     => $prev,
            'mom_pct'  => $prev > 0 ? round(($curr - $prev) / $prev * 100, 1) : null,
            'l3'       => $l3,
            'ytd'      => $ytd,
            'monthly'  => $monthly,
            'has_data' => true,
        ];
    }

    // ── REVENUES ──────────────────────────────────────────────────────────────
    private function buildRevenuesPerf(int $cId, $cf, $ct, $l3f, $ytdf, $ytdt, $pf, $pt): array
    {
        if (!DB::table('revenues_data')->where('company_id', $cId)->exists()) {
            return $this->emptyPerf();
        }

        $sumExpr = "SUM(COALESCE(interest_revenues_amount,0)
                      + COALESCE(admin_fees_revenues_amount,0)
                      + COALESCE(corridor_change_amount,0)
                      + COALESCE(other_revenues_amount,0))";

        $base = fn() => DB::table('revenues_data')->where('company_id', $cId);

        $curr = (float) $base()->whereBetween('date', [$cf,   $ct  ])->selectRaw("$sumExpr as v")->value('v');
        $prev = (float) $base()->whereBetween('date', [$pf,   $pt  ])->selectRaw("$sumExpr as v")->value('v');
        $l3   = (float) $base()->whereBetween('date', [$l3f,  $ct  ])->selectRaw("$sumExpr as v")->value('v');
        $ytd  = (float) $base()->whereBetween('date', [$ytdf, $ytdt])->selectRaw("$sumExpr as v")->value('v');

        $monthly = $base()
            ->whereBetween('date', [$l3f, $ct])
            ->selectRaw("DATE_FORMAT(date,'%b %Y') as label, DATE_FORMAT(date,'%Y%m')+0 as sk, $sumExpr as value")
            ->groupBy('label', 'sk')->orderBy('sk')
            ->pluck('value', 'label')->toArray();

        return [
            'current'  => $curr,
            'prev'     => $prev,
            'mom_pct'  => $prev > 0 ? round(($curr - $prev) / $prev * 100, 1) : null,
            'l3'       => $l3,
            'ytd'      => $ytd,
            'monthly'  => $monthly,
            'has_data' => true,
        ];
    }

    // ── EXPENSES ──────────────────────────────────────────────────────────────
    private function buildExpensesPerf(int $cId, $cf, $ct, $l3f, $ytdf, $ytdt, $pf, $pt): array
    {
        if (!DB::table('expense_data')->where('company_id', $cId)->exists()) {
            return $this->emptyPerf();
        }

        $base = fn() => DB::table('expense_data')->where('company_id', $cId);

        $curr = (float) $base()->whereBetween('date', [$cf,   $ct  ])->sum('expense_amount');
        $prev = (float) $base()->whereBetween('date', [$pf,   $pt  ])->sum('expense_amount');
        $l3   = (float) $base()->whereBetween('date', [$l3f,  $ct  ])->sum('expense_amount');
        $ytd  = (float) $base()->whereBetween('date', [$ytdf, $ytdt])->sum('expense_amount');

        $monthly = $base()
            ->whereBetween('date', [$l3f, $ct])
            ->selectRaw("DATE_FORMAT(date,'%b %Y') as label, DATE_FORMAT(date,'%Y%m')+0 as sk, SUM(expense_amount) as value")
            ->groupBy('label', 'sk')->orderBy('sk')
            ->pluck('value', 'label')->toArray();

        return [
            'current'  => $curr,
            'prev'     => $prev,
            'mom_pct'  => $prev > 0 ? round(($curr - $prev) / $prev * 100, 1) : null,
            'l3'       => $l3,
            'ytd'      => $ytd,
            'monthly'  => $monthly,
            'has_data' => true,
        ];
    }

    // ── PROFITABILITY — Net Profit = Revenues − Expenses (same sources as sibling cards) ──
    // Falls back to financial_statements only if neither revenues nor expenses data exists.
    private function buildProfitabilityPerf(int $cId, $cf, $ct, $ytdf, $ytdt): array
    {
        $hasRevenues = DB::table('revenues_data')->where('company_id', $cId)->exists();
        $hasExpenses = DB::table('expense_data')->where('company_id', $cId)->exists();

        if (!$hasRevenues && !$hasExpenses) {
            return $this->emptyPerf();
        }

        $revExpr = "SUM(COALESCE(interest_revenues_amount,0)
                      + COALESCE(admin_fees_revenues_amount,0)
                      + COALESCE(corridor_change_amount,0)
                      + COALESCE(other_revenues_amount,0))";

        // Helper: revenue for a date range
        $rev = function ($from, $to) use ($cId, $revExpr): float {
            if (!DB::table('revenues_data')->where('company_id', $cId)->exists()) return 0.0;
            return (float) DB::table('revenues_data')
                ->where('company_id', $cId)
                ->whereBetween('date', [$from, $to])
                ->selectRaw("$revExpr as v")->value('v');
        };

        // Helper: expenses for a date range
        $exp = function ($from, $to) use ($cId): float {
            if (!DB::table('expense_data')->where('company_id', $cId)->exists()) return 0.0;
            return (float) DB::table('expense_data')
                ->where('company_id', $cId)
                ->whereBetween('date', [$from, $to])
                ->sum('expense_amount');
        };

        $pf   = Carbon::parse($cf)->subMonth()->startOfMonth()->format('Y-m-d');
        $pt   = Carbon::parse($cf)->subMonth()->endOfMonth()->format('Y-m-d');
        $l3f  = Carbon::parse($ct)->subMonths(2)->startOfMonth()->format('Y-m-d');

        $curr = $rev($cf, $ct) - $exp($cf, $ct);
        $prev = $rev($pf, $pt) - $exp($pf, $pt);
        $l3   = $rev($l3f, $ct) - $exp($l3f, $ct);
        $ytd  = $rev($ytdf, $ytdt) - $exp($ytdf, $ytdt);

        // Mini bar chart — last 3 months
        $monthly = [];
        for ($i = 2; $i >= 0; $i--) {
            $mStart = Carbon::parse($ct)->subMonths($i)->startOfMonth()->format('Y-m-d');
            $mEnd   = Carbon::parse($ct)->subMonths($i)->endOfMonth()->format('Y-m-d');
            $label  = Carbon::parse($mEnd)->format('M Y');
            $monthly[$label] = $rev($mStart, $mEnd) - $exp($mStart, $mEnd);
        }

        return [
            'current'  => $curr,
            'prev'     => $prev,
            'ebitda'   => null,
            'mom_pct'  => $prev != 0 ? round(($curr - $prev) / abs($prev) * 100, 1) : null,
            'l3'       => $l3,
            'ytd'      => $ytd,
            'monthly'  => $monthly,
            'has_data' => true,
        ];
    }

    // ─────────────────────────────────────────────────────────────────────────
    // ANNUAL PLAN & VARIANCE
    // ─────────────────────────────────────────────────────────────────────────
    private function buildAnnualPlan(int $cId): ?array
    {
        $study = DB::table('financial_studies')
            ->where('company_id', $cId)
            ->where('is_dashboard_study', true)
            ->first();

        if (!$study) return null;

        // ── Build budget totals by summing directly from projection_results tables ──
        // calculated_summary stores per-stream snapshots, NOT full P&L totals —
        // so we read the source tables the same way FinancialResultsAggregator does.
        $sid = $study->id;

        // Standard loan streams — all share the same result schema
        $loanStreamTables = [
            'leasing_projection_results',
            'ijara_projection_results',
            'direct_factoring_projection_results',
            'reverse_factoring_projection_results',
            'portfolio_mortgage_projection_results',
            'consumer_finance_projection_results',
            'sukuk_projection_results',
        ];

        $budgetRevenue     = 0.0;
        $budgetEcl         = 0.0;
        $budgetFundingCost = 0.0;

        foreach ($loanStreamTables as $table) {
            try {
                $r = DB::table($table)
                    ->where('study_id', $sid)
                    ->selectRaw('
                        SUM(COALESCE(accrued_revenue,0))    as rev,
                        SUM(COALESCE(admin_fee_income,0))   as admin,
                        SUM(COALESCE(ecl_provision,0))      as ecl,
                        SUM(COALESCE(bank_funding_cost,0))  as fund
                    ')->first();
                if ($r) {
                    $budgetRevenue     += (float)$r->rev + (float)$r->admin;
                    $budgetEcl         += (float)$r->ecl;
                    $budgetFundingCost += (float)$r->fund;
                }
            } catch (\Throwable $e) {}
        }

        // Microfinance — uses month_index schema
        try {
            $mf = DB::table('microfinance_projection_results')
                ->where('study_id', $sid)
                ->selectRaw('
                    SUM(COALESCE(accrued_revenue,0))    as rev,
                    SUM(COALESCE(setup_fee_income,0))   as setup,
                    SUM(COALESCE(admin_fee_income,0))   as admin,
                    SUM(COALESCE(ecl_provision,0))      as ecl,
                    SUM(COALESCE(bank_funding_cost,0))  as fund,
                    SUM(COALESCE(oda_funding_cost,0))   as oda
                ')->first();
            if ($mf) {
                $budgetRevenue     += (float)$mf->rev + (float)$mf->setup + (float)$mf->admin;
                $budgetEcl         += (float)$mf->ecl;
                $budgetFundingCost += (float)$mf->fund + (float)$mf->oda;
            }
        } catch (\Throwable $e) {}

        // Securitization — collection revenue + gain/loss
        try {
            $sec = DB::table('securitization_results')
                ->where('study_id', $sid)
                ->selectRaw('
                    SUM(COALESCE(collection_revenue_total,0)) as coll,
                    SUM(COALESCE(profit_or_loss,0))           as pnl
                ')->first();
            if ($sec) {
                $budgetRevenue += (float)$sec->coll + (float)$sec->pnl;
            }
        } catch (\Throwable $e) {}

        // ── Now read manpower + expenses from study JSON for gross profit / EBITDA ──
        // We use pre-aggregated totals stored by FinancialResultsController in
        // study_section_statuses.calculated_summary for manpower / expenses sections.
        $manpowerBudget = 0.0;
        try {
            $mpStatus = DB::table('study_section_statuses')
                ->where('study_id', $sid)->where('section', 'manpower')
                ->value('calculated_summary');
            if ($mpStatus) {
                $mpSum = json_decode($mpStatus, true);
                $manpowerBudget = (float)($mpSum['total_cost'] ?? 0);
            }
            // Add branch manpower from microfinance results
            $mfMp = DB::table('microfinance_projection_results')
                ->where('study_id', $sid)
                ->sum('manpower_cost');
            $manpowerBudget += (float)$mfMp;
        } catch (\Throwable $e) {}

        // Expenses total — sum all expense CF keys from the expenses section summary
        $expensesBudget = 0.0;
        try {
            // The most reliable source: sum all expense items from expenses_data JSON
            $expData = json_decode($study->expenses_data ?? '{}', true) ?? [];
            foreach ($expData as $tab => $items) {
                if (!is_array($items)) continue;
                foreach ($items as $exp) {
                    if (isset($exp['annual_amount'])) {
                        $expensesBudget += (float)$exp['annual_amount'];
                    } elseif (isset($exp['monthly_amount'])) {
                        $expensesBudget += (float)$exp['monthly_amount'] * 12;
                    }
                }
            }
        } catch (\Throwable $e) {}

        // Depreciation — from fixed_assets_data JSON totals
        $depreciationBudget = 0.0;
        try {
            $faData = json_decode($study->fixed_assets_data ?? '{}', true) ?? [];
            // Opening FA depreciation
            $faItems = $faData['opening_fa'] ?? [];
            if (is_array($faItems)) {
                foreach ($faItems as $item) {
                    $depreciationBudget += (float)($item['monthly_depreciation'] ?? 0) * 12;
                }
            }
        } catch (\Throwable $e) {}

        // ── Derive P&L totals ──────────────────────────────────────────────────
        // Gross Profit = Revenue − ECL − Funding Cost
        // EBITDA       = Gross Profit − Manpower − Expenses
        // Net Profit   ≈ EBITDA − Depreciation  (tax excluded for simplicity)
        $budgetGrossProfit = $budgetRevenue - $budgetEcl - $budgetFundingCost;
        $budgetEbitda      = $budgetGrossProfit - $manpowerBudget - $expensesBudget;
        $budgetNetProfit   = $budgetEbitda - $depreciationBudget;

        // ── Actuals: YTD sum of entered actuals per line key ──────────────────
        $actuals = DB::table('study_actual_results')
            ->where('study_id', $sid)
            ->get(['line_key', 'month', 'actual_value']);

        $varRows = [
            ['key' => 'total_revenue',     'label' => 'Total Revenue', 'color' => 'blue',    'budget' => $budgetRevenue],
            ['key' => 'gross_profit',      'label' => 'Gross Profit',  'color' => 'cyan',    'budget' => $budgetGrossProfit],
            ['key' => 'ebitda',            'label' => 'EBITDA',        'color' => 'violet',  'budget' => $budgetEbitda],
            ['key' => 'net_profit',        'label' => 'Net Profit',    'color' => 'emerald', 'budget' => $budgetNetProfit],
            ['key' => 'ecl_provision',     'label' => 'ECL Provision', 'color' => 'amber',   'budget' => $budgetEcl],
            ['key' => 'bank_funding_cost', 'label' => 'Funding Cost',  'color' => 'rose',    'budget' => $budgetFundingCost],
        ];

        $rows = [];
        foreach ($varRows as $vr) {
            $budget = (float)$vr['budget'];
            $actual = (float)$actuals->where('line_key', $vr['key'])->sum('actual_value');
            $var    = $actual - $budget;
            $varPct = $budget != 0 ? round($var / abs($budget) * 100, 1) : null;

            $rows[] = [
                'key'     => $vr['key'],
                'label'   => $vr['label'],
                'color'   => $vr['color'],
                'budget'  => $budget,
                'actual'  => $actual,
                'var'     => $var,
                'var_pct' => $varPct,
            ];
        }

        return [
            'study_id'   => $study->id,
            'study_name' => $study->study_name ?? 'Active Plan',
            'study_type' => $study->study_type,
            'rows'       => $rows,
        ];
    }

    // ─────────────────────────────────────────────────────────────────────────
    // FINANCIAL STATEMENTS — last 3
    // ─────────────────────────────────────────────────────────────────────────
    private function buildLastStatements(int $cId): array
    {
        $stmts = DB::table('financial_statements')
            ->where('company_id', $cId)
            ->orderByDesc('period_from')
            ->limit(3)
            ->get(['id', 'period_from', 'period_to', 'status']);

        if ($stmts->isEmpty()) return [];

        $stmtIds = $stmts->pluck('id');

        $totals = DB::table('fs_line_items as li')
            ->join('fs_sections as s', 's.id', '=', 'li.fs_section_id')
            ->whereIn('s.financial_statement_id', $stmtIds)
            ->whereIn('s.section_key', ['sales_revenue', 'net_profit', 'total_assets', 'total_equity', 'ebitda'])
            ->selectRaw('s.financial_statement_id, s.section_key, SUM(COALESCE(li.amount, 0)) as val')
            ->groupBy('s.financial_statement_id', 's.section_key')
            ->get()
            ->groupBy('financial_statement_id');

        $ratios = DB::table('fs_ratios')
            ->whereIn('financial_statement_id', $stmtIds)
            ->whereIn('ratio_key', ['net_margin_pct', 'roe', 'cost_income_ratio', 'nim'])
            ->get()
            ->groupBy('financial_statement_id');

        return $stmts->map(function ($s) use ($totals, $ratios) {
            $t = $totals->get($s->id, collect());
            $r = $ratios->get($s->id, collect());

            return [
                'id'           => $s->id,
                'period_from'  => $s->period_from,
                'period_to'    => $s->period_to,
                'label'        => Carbon::parse($s->period_from)->format('M Y'),
                'status'       => $s->status,
                'revenue'      => (float)($t->firstWhere('section_key', 'sales_revenue')?->val ?? 0),
                'net_profit'   => (float)($t->firstWhere('section_key', 'net_profit')?->val ?? 0),
                'total_assets' => (float)($t->firstWhere('section_key', 'total_assets')?->val ?? 0),
                'total_equity' => (float)($t->firstWhere('section_key', 'total_equity')?->val ?? 0),
                'ebitda'       => (float)($t->firstWhere('section_key', 'ebitda')?->val ?? 0),
                'net_margin'   => (float)($r->firstWhere('ratio_key', 'net_margin_pct')?->ratio_value ?? 0),
                'roe'          => (float)($r->firstWhere('ratio_key', 'roe')?->ratio_value ?? 0),
                'nim'          => (float)($r->firstWhere('ratio_key', 'nim')?->ratio_value ?? 0),
                'cost_income'  => (float)($r->firstWhere('ratio_key', 'cost_income_ratio')?->ratio_value ?? 0),
            ];
        })->values()->toArray();
    }

    // ─────────────────────────────────────────────────────────────────────────
    // KPI CARDS — period = $asOf month
    // ─────────────────────────────────────────────────────────────────────────
    private function buildKpiCards(int $cId, Carbon $asOf): array
    {
        $hiddenIds = DB::table('kpi_company_preferences')
            ->where('company_id', $cId)
            ->where('is_hidden', true)
            ->pluck('kpi_definition_id')
            ->toArray();

        $defs = DB::table('kpi_definitions')
            ->where('is_active', true)
            ->where(function ($q) use ($cId) {
                $q->whereNull('company_id')->orWhere('company_id', $cId);
            })
            ->whereNotIn('id', $hiddenIds)
            ->orderBy('category')->orderBy('id')
            ->limit(12)
            ->get(['id', 'name', 'category', 'unit', 'higher_is_better']);

        if ($defs->isEmpty()) return [];

        $periodLabel = $asOf->format('Y-m');

        $trackings = DB::table('kpi_trackings')
            ->where('company_id', $cId)
            ->where('period_type', 'monthly')
            ->where('period_label', $periodLabel)
            ->whereIn('kpi_definition_id', $defs->pluck('id'))
            ->get()->keyBy('kpi_definition_id');

        $last4 = collect();
        for ($i = 3; $i >= 0; $i--) {
            $last4->push($asOf->copy()->subMonths($i)->format('Y-m'));
        }

        $trends = DB::table('kpi_trackings')
            ->where('company_id', $cId)
            ->where('period_type', 'monthly')
            ->whereIn('period_label', $last4)
            ->whereIn('kpi_definition_id', $defs->pluck('id'))
            ->get()->groupBy('kpi_definition_id');

        return $defs->map(function ($def) use ($trackings, $trends, $last4) {
            $t         = $trackings->get($def->id);
            $trendVals = $last4->map(function ($p) use ($trends, $def) {
                return (float)($trends->get($def->id)?->firstWhere('period_label', $p)?->actual ?? 0);
            })->toArray();

            return [
                'id'               => $def->id,
                'name'             => $def->name,
                'category'         => $def->category,
                'unit'             => $def->unit,
                'higher_is_better' => $def->higher_is_better,
                'actual'           => $t?->actual,
                'target'           => $t?->target,
                'variance_pct'     => $t?->variance_percent,
                'status'           => $t?->status ?? 'no_data',
                'trend'            => $trendVals,
            ];
        })->values()->toArray();
    }

    // ─────────────────────────────────────────────────────────────────────────
    // HELPERS
    // ─────────────────────────────────────────────────────────────────────────
    private function resolveCompany(Request $request, $user): ?Company
    {
        if ($user->is_super_admin && $request->filled('company_id')) {
            return Company::find($request->company_id);
        }
        if ($user->company_id) {
            return Company::find($user->company_id);
        }
        return null;
    }

    private function emptyPerf(): array
    {
        return [
            'current'  => 0,
            'prev'     => 0,
            'mom_pct'  => null,
            'l3'       => 0,
            'ytd'      => 0,
            'monthly'  => [],
            'has_data' => false,
        ];
    }
}