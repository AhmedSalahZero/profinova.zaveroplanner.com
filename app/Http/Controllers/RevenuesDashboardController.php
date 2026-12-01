<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Inertia\Inertia;
use App\Models\RevenuesData;
use App\Models\RevenuesFieldMapping;
use App\Models\Company;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class RevenuesDashboardController extends Controller
{
    // All 13 revenues fields
    private const FIELDS = [
        'date'                       => 'Date',
        'revenue_stream'             => 'Revenue Stream',
        'product_category'           => 'Product Category',
        'product_sub_category'       => 'Product Sub-Category',
        'product'                    => 'Product',
        'lending_tenor'              => 'Lending Tenor',
        'installment_interval'       => 'Installment Interval',
        'customer_name'              => 'Customer Name',
        'business_sector'            => 'Business Sector',
        'interest_revenues_amount'   => 'Interest Revenues Amount',
        'admin_fees_revenues_amount' => 'Admin Fees Revenues Amount',
        'corridor_change_amount'     => 'Corridor Change Extra Gain / (Loss) Amount',
        'other_revenues_amount'      => 'Other Revenues Amount',
    ];

    private const NON_DIMENSION_FIELDS = [
        'date',
        'interest_revenues_amount',
        'admin_fees_revenues_amount',
        'corridor_change_amount',
        'other_revenues_amount',
    ];

    // Fields used for Top Performers cards
    private const ACHIEVER_FIELDS = [
        'revenue_stream',
        'product_category',
        'product',
        'customer_name',
        'business_sector',
        'lending_tenor',
        'installment_interval',
    ];

    // ── Helpers ────────────────────────────────────────────────────────────

    private function getActiveFields(int $companyId): array
    {
        $active = RevenuesFieldMapping::where('company_id', $companyId)
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->pluck('field_key')
            ->toArray();

        return empty($active) ? array_keys(self::FIELDS) : $active;
    }

    private function getActiveDimensionFields(int $companyId): array
    {
        $active = $this->getActiveFields($companyId);
        return array_values(array_filter($active, fn($k) => !in_array($k, self::NON_DIMENSION_FIELDS)));
    }

    // ── Dashboard Page ─────────────────────────────────────────────────────

    public function dashboardPage(int $companyId)
    {
        $company = Company::findOrFail($companyId);
        $hasData = RevenuesData::where('company_id', $companyId)->exists();

        if (!$hasData) {
            session()->reflash();   // a message that brought the user here is for the page they end on

            return redirect()->route('company.revenues.field-mappings', ['company' => $companyId]);
        }

        $dimensionKeys   = $this->getActiveDimensionFields($companyId);
        $dimensionFields = array_intersect_key(self::FIELDS, array_flip($dimensionKeys));

        // Find the most recent month that actually has data.
        // $dateTo = end of that month.
        // $dateFrom = Jan 1 of the same year as $dateTo (never earlier than first data month).
        $lastDataMonth = RevenuesData::where('company_id', $companyId)
            ->selectRaw("DATE_FORMAT(`date`, '%Y-%m') as ym")
            ->groupBy('ym')
            ->orderByRaw("MIN(`date`) DESC")
            ->limit(1)
            ->value('ym');  // e.g. "2025-01"

        $firstDataMonth = RevenuesData::where('company_id', $companyId)
            ->selectRaw("DATE_FORMAT(MIN(`date`), '%Y-%m') as ym")
            ->value('ym');  // e.g. "2023-01"

        // Default dateTo = end of last data month
        $dateTo = $lastDataMonth
            ? Carbon::parse($lastDataMonth . '-01')->endOfMonth()->format('Y-m-d')
            : Carbon::now()->endOfMonth()->format('Y-m-d');

        // Default dateFrom = Jan 1 of the same year as dateTo
        // e.g. data ends Dec 2024 => 2024-01-01 | data ends Mar 2025 => 2025-01-01
        // Clamp to first data month if that is later.
        $startOfEndYear = Carbon::parse($dateTo)->startOfYear()->format('Y-m-d');
        $firstDate      = $firstDataMonth
            ? Carbon::parse($firstDataMonth . '-01')->format('Y-m-d')
            : $startOfEndYear;

        $dateFrom = $startOfEndYear < $firstDate ? $firstDate : $startOfEndYear;

        return Inertia::render('Revenues/Dashboard', [
            'company'         => ['id' => $company->id, 'name' => $company->name],
            'defaultDateFrom' => $dateFrom,
            'defaultDateTo'   => $dateTo,
            'dimensionFields' => $dimensionFields,
        ]);
    }

    // ── Dashboard Data API ─────────────────────────────────────────────────

    public function dashboardData(Request $request, int $companyId)
    {
        $request->validate([
            'date_from' => ['required', 'date'],
            'date_to'   => ['required', 'date'],
        ]);

        $dateFrom = $request->date_from;
        $dateTo   = $request->date_to;

        return response()->json([
            'kpis'          => $this->buildKpis($companyId, $dateFrom, $dateTo),
            'monthly_trend' => $this->buildMonthlyTrend($companyId, $dateFrom, $dateTo),
            'breakdowns'    => $this->buildBreakdowns($companyId, $dateFrom, $dateTo),
            'top_achievers' => $this->buildTopAchievers($companyId, $dateFrom, $dateTo),
            'insights'      => $this->buildInsights($companyId, $dateFrom, $dateTo),
        ]);
    }

    // ── KPI Cards ──────────────────────────────────────────────────────────

    private function buildKpis(int $companyId, string $dateFrom, string $dateTo): array
    {
        $from = Carbon::parse($dateFrom);
        $to   = Carbon::parse($dateTo);

        $periodQuery = RevenuesData::where('company_id', $companyId)
            ->whereBetween('date', [$dateFrom, $dateTo]);

        // Four revenue totals for the period
        $totalInterest   = (float)(clone $periodQuery)->sum('interest_revenues_amount');
        $totalAdminFees  = (float)(clone $periodQuery)->sum('admin_fees_revenues_amount');
        $totalCorridor   = (float)(clone $periodQuery)->sum('corridor_change_amount');
        $totalOther      = (float)(clone $periodQuery)->sum('other_revenues_amount');
        $totalRevenues   = $totalInterest + $totalAdminFees + $totalCorridor + $totalOther;
        $totalRecords    = (clone $periodQuery)->count();

        // Anchor period KPIs to the actual last date that has data within the selected range.
        // This prevents all period cards showing 0 when the user's date range extends
        // beyond the last uploaded data month (e.g. range Jan–Dec but data only in Jan).
        $actualMaxDate = (clone $periodQuery)->max('date');
        $anchor = $actualMaxDate ? Carbon::parse($actualMaxDate) : $to->copy();

        // Last month in range — uses actual last data month as anchor
        $lastMonthStart = $anchor->copy()->startOfMonth();
        $prevMonthStart = $lastMonthStart->copy()->subMonth();

        $currentMonthValue = (float) RevenuesData::where('company_id', $companyId)
            ->whereBetween('date', [$lastMonthStart->format('Y-m-d'), $lastMonthStart->copy()->endOfMonth()->format('Y-m-d')])
            ->selectRaw('SUM(COALESCE(interest_revenues_amount,0) + COALESCE(admin_fees_revenues_amount,0) + COALESCE(corridor_change_amount,0) + COALESCE(other_revenues_amount,0)) as total')
            ->value('total');

        $lastMonthValue = (float) RevenuesData::where('company_id', $companyId)
            ->whereBetween('date', [
                $prevMonthStart->format('Y-m-d'),
                $prevMonthStart->copy()->endOfMonth()->format('Y-m-d'),
            ])
            ->selectRaw('SUM(COALESCE(interest_revenues_amount,0) + COALESCE(admin_fees_revenues_amount,0) + COALESCE(corridor_change_amount,0) + COALESCE(other_revenues_amount,0)) as total')
            ->value('total');

        $currentMonthGr    = $lastMonthValue > 0 ? round(($currentMonthValue - $lastMonthValue) / $lastMonthValue * 100, 1) : null;   // nothing to compare with
        $currentMonthLabel = $lastMonthStart->format('M Y');

        // Last 3 months — anchored to actual last data month
        $last3To   = $anchor->copy()->endOfMonth();
        $last3From = $anchor->copy()->subMonths(2)->startOfMonth();
        if ($last3From->lt($from)) $last3From = $from->copy();

        $prior3To   = $last3From->copy()->subDay()->endOfMonth();
        $prior3From = $prior3To->copy()->subMonths(2)->startOfMonth();

        $last3Value = (float) RevenuesData::where('company_id', $companyId)
            ->whereBetween('date', [$last3From->format('Y-m-d'), $last3To->format('Y-m-d')])
            ->selectRaw('SUM(COALESCE(interest_revenues_amount,0) + COALESCE(admin_fees_revenues_amount,0) + COALESCE(corridor_change_amount,0) + COALESCE(other_revenues_amount,0)) as total')
            ->value('total');

        $prior3Value = (float) RevenuesData::where('company_id', $companyId)
            ->whereBetween('date', [$prior3From->format('Y-m-d'), $prior3To->format('Y-m-d')])
            ->selectRaw('SUM(COALESCE(interest_revenues_amount,0) + COALESCE(admin_fees_revenues_amount,0) + COALESCE(corridor_change_amount,0) + COALESCE(other_revenues_amount,0)) as total')
            ->value('total');

        $last3Gr = $prior3Value > 0 ? round(($last3Value - $prior3Value) / $prior3Value * 100, 1) : null;

        // YTD — anchored to actual last data month's year
        $ytdFrom = Carbon::create($anchor->year, 1, 1)->format('Y-m-d');
        if ($from->gt(Carbon::parse($ytdFrom))) $ytdFrom = $dateFrom;

        $ytd = (float) RevenuesData::where('company_id', $companyId)
            ->whereBetween('date', [$ytdFrom, $last3To->format('Y-m-d')])
            ->selectRaw('SUM(COALESCE(interest_revenues_amount,0) + COALESCE(admin_fees_revenues_amount,0) + COALESCE(corridor_change_amount,0) + COALESCE(other_revenues_amount,0)) as total')
            ->value('total');

        $ytdStart   = Carbon::parse($ytdFrom);
        $ytdMonths  = max(1, ($last3To->year - $ytdStart->year) * 12 + ($last3To->month - $ytdStart->month) + 1);   // whole calendar months
        $avgMonthly = $ytd / $ytdMonths;

        // Best / worst month
        $monthlyRows = RevenuesData::where('company_id', $companyId)
            ->whereBetween('date', [$dateFrom, $dateTo])
            ->selectRaw("DATE_FORMAT(`date`,'%Y-%b') as period, SUM(COALESCE(interest_revenues_amount,0) + COALESCE(admin_fees_revenues_amount,0) + COALESCE(corridor_change_amount,0) + COALESCE(other_revenues_amount,0)) as value")
            ->groupBy('period')->orderByDesc('value')->get();

        $bestMonth  = $monthlyRows->first();
        $worstMonth = $monthlyRows->last();

        // Unique customers & revenue streams
        $activeCustomers = (clone $periodQuery)->whereNotNull('customer_name')
            ->distinct('customer_name')->count('customer_name');

        $activeStreams = (clone $periodQuery)->whereNotNull('revenue_stream')
            ->distinct('revenue_stream')->count('revenue_stream');

        return [
            // Breakdown by revenue type
            'total_interest'         => $totalInterest,
            'total_admin_fees'       => $totalAdminFees,
            'total_corridor'         => $totalCorridor,
            'total_other'            => $totalOther,
            'total_revenues'         => $totalRevenues,
            'total_records'          => $totalRecords,
            // Month KPIs
            'current_month'          => $currentMonthValue,
            'current_month_gr'       => $currentMonthGr,
            'current_month_label'    => $currentMonthLabel,
            'last_3_months'          => $last3Value,
            'last_3_months_gr'       => $last3Gr,
            'last_3_label'           => $last3From->format('M Y') . ' → ' . $last3To->format('M Y'),
            'ytd'                    => $ytd,
            'ytd_label'              => Carbon::parse($ytdFrom)->format('M Y') . ' → ' . $last3To->format('M Y'),
            'avg_monthly'            => round($avgMonthly, 2),
            // Other counts
            'active_customers'       => $activeCustomers,
            'active_streams'         => $activeStreams,
            'best_month_label'       => $bestMonth?->period,
            'best_month_value'       => (float) ($bestMonth?->value ?? 0),
            'worst_month_label'      => $worstMonth?->period,
            'worst_month_value'      => (float) ($worstMonth?->value ?? 0),
        ];
    }

    // ── Monthly Trend ──────────────────────────────────────────────────────

    private function buildMonthlyTrend(int $companyId, string $dateFrom, string $dateTo): array
    {
        $rows = RevenuesData::where('company_id', $companyId)
            ->whereBetween('date', [$dateFrom, $dateTo])
            ->selectRaw("
                DATE_FORMAT(`date`,'%Y-%b') as period,
                DATE_FORMAT(`date`,'%Y%m')+0 as sort_key,
                SUM(interest_revenues_amount)   as interest,
                SUM(admin_fees_revenues_amount) as admin_fees,
                SUM(corridor_change_amount)     as corridor,
                SUM(other_revenues_amount)      as other,
                SUM(COALESCE(interest_revenues_amount,0) + COALESCE(admin_fees_revenues_amount,0) + COALESCE(corridor_change_amount,0) + COALESCE(other_revenues_amount,0)) as total
            ")
            ->groupBy('period', 'sort_key')
            ->orderBy('sort_key')
            ->get();

        return $rows->map(fn($r) => [
            'period'    => $r->period,
            'total'     => (float) $r->total,
            'interest'  => (float) $r->interest,
            'admin_fees'=> (float) $r->admin_fees,
            'corridor'  => (float) $r->corridor,
            'other'     => (float) $r->other,
        ])->values()->toArray();
    }

    // ── Breakdowns ─────────────────────────────────────────────────────────

    private function buildBreakdowns(int $companyId, string $dateFrom, string $dateTo): array
    {
        $dimFields = $this->getActiveDimensionFields($companyId);

        // Skip very granular fields from breakdown cards
        $excludeFromBreakdown = ['customer_name', 'product'];
        $dimFields = array_values(array_filter($dimFields, fn($f) => !in_array($f, $excludeFromBreakdown)));

        $breakdowns = [];
        foreach ($dimFields as $field) {
            $label = self::FIELDS[$field] ?? $field;

            $rows = RevenuesData::where('company_id', $companyId)
                ->whereBetween('date', [$dateFrom, $dateTo])
                ->whereNotNull($field)->where($field, '!=', '')
                ->selectRaw("`$field` as label, SUM(COALESCE(interest_revenues_amount,0) + COALESCE(admin_fees_revenues_amount,0) + COALESCE(corridor_change_amount,0) + COALESCE(other_revenues_amount,0)) as value")
                ->groupBy($field)->orderByDesc('value')->limit(15)->get();

            $total = $rows->sum('value');
            $accum = 0;
            $rowsData = $rows->map(function ($r) use ($total, &$accum) {
                $pct   = $total > 0 ? round($r->value / $total * 100, 1) : 0;
                $accum += $pct;
                return [
                    'label' => $r->label,
                    'value' => (float) $r->value,
                    'pct'   => $pct,
                    'accum' => round($accum, 1),
                ];
            })->values()->toArray();

            if (empty($rowsData)) continue;

            $breakdowns[] = [
                'field' => $field,
                'label' => $label,
                'rows'  => $rowsData,
            ];
        }

        return $breakdowns;
    }

    // ── Top Achievers ──────────────────────────────────────────────────────

    private function buildTopAchievers(int $companyId, string $dateFrom, string $dateTo): array
    {
        $activeFields   = $this->getActiveFields($companyId);
        $achieverFields = array_intersect(self::ACHIEVER_FIELDS, $activeFields);

        $achievers = [];
        foreach ($achieverFields as $field) {
            $label = self::FIELDS[$field] ?? $field;

            $rows = RevenuesData::where('company_id', $companyId)
                ->whereBetween('date', [$dateFrom, $dateTo])
                ->whereNotNull($field)->where($field, '!=', '')
                ->selectRaw("`$field` as label, SUM(COALESCE(interest_revenues_amount,0) + COALESCE(admin_fees_revenues_amount,0) + COALESCE(corridor_change_amount,0) + COALESCE(other_revenues_amount,0)) as value")
                ->groupBy($field)->orderByDesc('value')->get();

            if ($rows->isEmpty()) continue;

            $top   = $rows->first();
            $total = $rows->sum('value');

            $achievers[] = [
                'field'       => $field,
                'label'       => $label,
                'top_label'   => $top->label,
                'top_value'   => (float) $top->value,
                'total_items' => $rows->count(),
                'total_sales' => (float) $total,
            ];
        }

        return $achievers;
    }

    // ── Auto Insights ──────────────────────────────────────────────────────

    private function buildInsights(int $companyId, string $dateFrom, string $dateTo): array
    {
        $insights = [];

        $monthlyRows = RevenuesData::where('company_id', $companyId)
            ->whereBetween('date', [$dateFrom, $dateTo])
            ->selectRaw("
                DATE_FORMAT(`date`,'%Y-%b') as period,
                DATE_FORMAT(`date`,'%Y%m')+0 as sort_key,
                SUM(COALESCE(interest_revenues_amount,0) + COALESCE(admin_fees_revenues_amount,0) + COALESCE(corridor_change_amount,0) + COALESCE(other_revenues_amount,0)) as value
            ")
            ->groupBy('period', 'sort_key')->orderBy('sort_key')->get();

        if ($monthlyRows->count() >= 2) {
            $values     = $monthlyRows->pluck('value')->map(fn($v) => (float) $v);
            $last       = $values->last();
            $prev       = $values->slice(-2, 1)->first();
            $mom        = $prev > 0 ? round(($last - $prev) / $prev * 100, 1) : 0;
            $lastPeriod = $monthlyRows->last()->period;

            if ($mom >= 20) {
                $insights[] = ['type' => 'positive', 'icon' => '🚀', 'title' => 'Strong Revenue Growth', 'body' => "$lastPeriod showed {$mom}% growth vs previous month — excellent momentum."];
            } elseif ($mom >= 5) {
                $insights[] = ['type' => 'positive', 'icon' => '📈', 'title' => 'Positive Revenue Momentum', 'body' => "$lastPeriod grew {$mom}% month-over-month — steady upward trend."];
            } elseif ($mom <= -20) {
                $insights[] = ['type' => 'danger', 'icon' => '🚨', 'title' => 'Sharp Revenue Drop', 'body' => "$lastPeriod dropped {$mom}% vs previous month — requires immediate attention."];
            } elseif ($mom <= -5) {
                $insights[] = ['type' => 'warning', 'icon' => '⚠️', 'title' => 'Declining Revenue Trend', 'body' => "$lastPeriod declined {$mom}% month-over-month — monitor closely."];
            }

            // Volatility
            $max = $values->max();
            $min = $values->min();
            if ($max > 0 && $min >= 0) {
                $spread = round(($max - $min) / $max * 100, 1);
                if ($spread > 60) {
                    $bestPeriod = $monthlyRows->firstWhere('value', $max)?->period;
                    $insights[] = ['type' => 'warning', 'icon' => '📊', 'title' => 'High Revenue Volatility', 'body' => "Revenues fluctuated {$spread}% between best and worst months. Best: $bestPeriod. Consider reviewing disbursement pipeline consistency."];
                }
            }
        }

        // Concentration insights for key dimension fields
        $checkFields = array_intersect(
            $this->getActiveDimensionFields($companyId),
            ['revenue_stream', 'customer_name', 'product_category']
        );

        $totalValue = RevenuesData::where('company_id', $companyId)
            ->whereBetween('date', [$dateFrom, $dateTo])
            ->selectRaw('SUM(COALESCE(interest_revenues_amount,0) + COALESCE(admin_fees_revenues_amount,0) + COALESCE(corridor_change_amount,0) + COALESCE(other_revenues_amount,0)) as total')
            ->value('total');

        foreach ($checkFields as $field) {
            $topRow = RevenuesData::where('company_id', $companyId)
                ->whereBetween('date', [$dateFrom, $dateTo])
                ->whereNotNull($field)->where($field, '!=', '')
                ->selectRaw("`$field` as label, SUM(COALESCE(interest_revenues_amount,0) + COALESCE(admin_fees_revenues_amount,0) + COALESCE(corridor_change_amount,0) + COALESCE(other_revenues_amount,0)) as value")
                ->groupBy($field)->orderByDesc('value')->first();

            if ($topRow && $totalValue > 0) {
                $pct        = round($topRow->value / $totalValue * 100, 1);
                $fieldLabel = self::FIELDS[$field] ?? $field;
                if ($pct >= 50) {
                    $insights[] = ['type' => 'danger', 'icon' => '⚡', 'title' => "High Concentration — {$fieldLabel}", 'body' => "{$topRow->label} accounts for {$pct}% of total revenues. Consider diversifying your {$fieldLabel} mix."];
                } elseif ($pct >= 35) {
                    $insights[] = ['type' => 'warning', 'icon' => '🎯', 'title' => "Concentration Watch — {$fieldLabel}", 'body' => "{$topRow->label} represents {$pct}% of revenues. Monitor {$fieldLabel} concentration risk."];
                }
            }
        }

        // Above / below average recent performance
        if ($totalValue > 0 && $monthlyRows->count() > 0) {
            $avgMonthly = $totalValue / $monthlyRows->count();
            $lastVal    = (float) ($monthlyRows->last()?->value ?? 0);
            if ($lastVal > $avgMonthly * 1.3) {
                $insights[] = ['type' => 'positive', 'icon' => '⭐', 'title' => 'Above-Average Recent Revenues', 'body' => 'Last month was ' . round(($lastVal / $avgMonthly - 1) * 100, 1) . '% above the period monthly average — strong revenue finish.'];
            } elseif ($lastVal < $avgMonthly * 0.7) {
                $insights[] = ['type' => 'warning', 'icon' => '📉', 'title' => 'Below-Average Recent Revenues', 'body' => 'Last month was ' . round((1 - $lastVal / $avgMonthly) * 100, 1) . '% below the period monthly average — needs attention.'];
            }
        }

        return $insights;
    }

    // ── Takeaway Popup ─────────────────────────────────────────────────────

    public function takeaway(Request $request, int $companyId)
    {
        $request->validate([
            'field'          => ['required', 'string', \Illuminate\Validation\Rule::in(array_diff(array_keys(self::FIELDS), self::NON_DIMENSION_FIELDS))],
            'date_from'      => ['required', 'date'],
            'date_to'        => ['required', 'date'],
            'selected_value' => ['nullable', 'string'],
        ]);

        $field         = $request->field;
        $dateFrom      = $request->date_from;
        $dateTo        = $request->date_to;
        $selectedValue = $request->selected_value;
        $activeFields  = $this->getActiveFields($companyId);

        $rankingRows = RevenuesData::where('company_id', $companyId)
            ->whereBetween('date', [$dateFrom, $dateTo])
            ->whereNotNull($field)->where($field, '!=', '')
            ->selectRaw("`$field` as label, SUM(COALESCE(interest_revenues_amount,0) + COALESCE(admin_fees_revenues_amount,0) + COALESCE(corridor_change_amount,0) + COALESCE(other_revenues_amount,0)) as value")
            ->groupBy($field)->orderByDesc('value')->get();

        $totalAll = $rankingRows->sum('value');

        $ranking = $rankingRows->map(fn($r) => [
            'label' => $r->label,
            'value' => (float) $r->value,
            'pct'   => $totalAll > 0 ? round($r->value / $totalAll * 100, 1) : 0,
        ])->values()->toArray();

        $statLabel = $selectedValue ?? ($rankingRows->first()?->label ?? '');

        $statQuery = RevenuesData::where('company_id', $companyId)
            ->whereBetween('date', [$dateFrom, $dateTo])
            ->where($field, $statLabel);

        $itemValue = (float)(clone $statQuery)
            ->selectRaw('SUM(COALESCE(interest_revenues_amount,0) + COALESCE(admin_fees_revenues_amount,0) + COALESCE(corridor_change_amount,0) + COALESCE(other_revenues_amount,0)) as total')
            ->value('total');

        $stats = [
            ['label' => 'Total Revenues',  'value' => number_format($itemValue, 0, '.', ',')],
            ['label' => '% of Total',      'value' => $totalAll > 0 ? round($itemValue / $totalAll * 100, 1) . '%' : '—'],
            ['label' => 'Interest Amount', 'value' => number_format((float)(clone $statQuery)->sum('interest_revenues_amount'), 0, '.', ',')],
            ['label' => 'Admin Fees',      'value' => number_format((float)(clone $statQuery)->sum('admin_fees_revenues_amount'), 0, '.', ',')],
            ['label' => 'Corridor Change', 'value' => number_format((float)(clone $statQuery)->sum('corridor_change_amount'), 0, '.', ',')],
            ['label' => 'Other Revenues',  'value' => number_format((float)(clone $statQuery)->sum('other_revenues_amount'), 0, '.', ',')],
        ];

        if (in_array('customer_name', $activeFields) && $field !== 'customer_name') {
            $stats[] = [
                'label' => 'Customers',
                'value' => (clone $statQuery)->whereNotNull('customer_name')->distinct('customer_name')->count('customer_name'),
            ];
        }

        return response()->json([
            'ranking'        => $ranking,
            'stats'          => $stats,
            'selected_value' => $statLabel,
        ]);
    }

    // ── Notes ──────────────────────────────────────────────────────────────

    public function saveNote(Request $request, int $companyId)
    {
        $request->validate([
            'date_from' => ['required', 'date'],
            'date_to'   => ['required', 'date'],
            'note'      => ['required', 'string', 'max:50000'],
        ]);

        DB::table('revenues_dashboard_notes')->updateOrInsert(
            [
                'company_id' => $companyId,
                'date_from'  => $request->date_from,
                'date_to'    => $request->date_to,
                'created_by' => Auth::id(),
            ],
            [
                'note'       => \App\Support\SafeHtml::clean($request->note),
                'updated_at' => now(),
                'created_at' => now(),
            ]
        );

        return response()->json(['success' => true]);
    }

    public function getNotes(Request $request, int $companyId)
    {
        $request->validate([
            'date_from' => ['required', 'date'],
            'date_to'   => ['required', 'date'],
        ]);

        $notes = DB::table('revenues_dashboard_notes')
            ->where('revenues_dashboard_notes.company_id', $companyId)
            ->where('revenues_dashboard_notes.date_from', $request->date_from)
            ->where('revenues_dashboard_notes.date_to', $request->date_to)
            ->join('users', 'users.id', '=', 'revenues_dashboard_notes.created_by')
            ->select('revenues_dashboard_notes.*', 'users.name as author')
            ->orderByDesc('revenues_dashboard_notes.updated_at')
            ->get();

        return response()->json(['notes' => $notes]);
    }

    public function updateNote(Request $request, int $companyId, int $noteId)
    {
        $request->validate(['note' => ['required', 'string', 'max:50000']]);

        DB::table('revenues_dashboard_notes')
            ->where('id', $noteId)
            ->where('company_id', $companyId)
            ->where('created_by', Auth::id())
            ->update(['note' => \App\Support\SafeHtml::clean($request->note), 'updated_at' => now()]);

        return response()->json(['success' => true]);
    }

    public function deleteNote(int $companyId, int $noteId)
    {
        DB::table('revenues_dashboard_notes')
            ->where('id', $noteId)
            ->where('company_id', $companyId)
            ->where('created_by', Auth::id())
            ->delete();

        return response()->json(['success' => true]);
    }
}