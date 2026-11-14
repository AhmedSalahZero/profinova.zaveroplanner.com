<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Inertia\Inertia;
use App\Models\Company;
use App\Models\ExpenseUpload;
use App\Models\ExpenseData;
use App\Models\RevenuesData;
use App\Imports\ExpenseDataImport;
use App\Exports\ExpenseTemplateExport;
use Illuminate\Support\Facades\Auth;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;

class ExpenseAnalysisController extends Controller
{
    // ─────────────────────────────────────────────────────────────────────────
    // UPLOAD PAGE
    // ─────────────────────────────────────────────────────────────────────────

    public function uploadPage(Company $company)
    {
        $uploads = ExpenseUpload::where('company_id', $company->id)
            ->orderByDesc('created_at')->get()
            ->map(fn($u) => [
                'id'            => $u->id,
                'period_from'   => $u->period_from?->format('Y-m-d'),
                'period_to'     => $u->period_to?->format('Y-m-d'),
                'date_format'   => $u->date_format,
                'row_count'     => $u->row_count,
                'status'        => $u->status,
                'error_message' => $u->error_message,
                'created_at'    => $u->created_at?->format('Y-m-d H:i'),
            ]);

        return Inertia::render('ExpenseAnalysis/Upload', [
            'company' => ['id' => $company->id, 'name' => $company->name],
            'uploads' => $uploads,
        ]);
    }

    // ─────────────────────────────────────────────────────────────────────────
    // PROCESS UPLOAD
    // ─────────────────────────────────────────────────────────────────────────

    public function processUpload(Request $request, Company $company)
    {
        $request->validate([
            'file'        => ['required', 'file', 'mimes:xlsx,xls,csv', 'max:51200'],
            'period_from' => ['required', 'date'],
            'period_to'   => ['required', 'date', 'after_or_equal:period_from'],
            'date_format' => ['required', 'in:DD/MM/YYYY,MM/DD/YYYY,YYYY/MM/DD,DD-MM-YYYY,MM-DD-YYYY,YYYY-MM-DD'],
        ]);

        $path   = $request->file('file')->store('expense-uploads', 'local');
        $upload = ExpenseUpload::create([
            'company_id'  => $company->id,
            'uploaded_by' => Auth::id(),
            'file_path'   => $path,
            'period_from' => $request->period_from,
            'period_to'   => $request->period_to,
            'date_format' => $request->date_format,
            'row_count'   => 0,
            'status'      => 'processing',
        ]);

        \Illuminate\Support\Facades\Bus::dispatch(new \App\Jobs\ProcessExpenseUpload($upload->id));

        return redirect()->route('company.expenses.index', ['company' => $company->id])
                         ->with('flash', ['success' => 'File uploaded successfully!']);
    }

    // ─────────────────────────────────────────────────────────────────────────
    // DELETE UPLOAD
    // ─────────────────────────────────────────────────────────────────────────

    public function deleteUpload(Company $company, $uploadId)
    {
        $upload = ExpenseUpload::where('company_id', $company->id)->findOrFail($uploadId);
        ExpenseData::where('company_id', $company->id)->where('upload_id', $uploadId)->delete();
        $upload->delete();
        return response()->json(['success' => true]);
    }

    // ─────────────────────────────────────────────────────────────────────────
    // DOWNLOAD TEMPLATE
    // ─────────────────────────────────────────────────────────────────────────

    public function downloadTemplate(Company $company)
    {
        return Excel::download(new ExpenseTemplateExport(), 'Expense_Template.xlsx');
    }

    // ─────────────────────────────────────────────────────────────────────────
    // DASHBOARD PAGE
    // ─────────────────────────────────────────────────────────────────────────

    public function dashboardPage(Company $company)
    {
        $hasData = ExpenseData::where('company_id', $company->id)->exists();
        if (!$hasData) return redirect()->route('company.expenses.index', ['company' => $company->id]);

        $maxDate     = ExpenseData::where('company_id', $company->id)->max('date');
        $minDate     = ExpenseData::where('company_id', $company->id)->min('date');
        $defaultFrom = date('Y', strtotime($maxDate)) . '-01-01';

        return Inertia::render('ExpenseAnalysis/Dashboard', [
            'company'     => ['id' => $company->id, 'name' => $company->name],
            'defaultFrom' => $defaultFrom,
            'defaultTo'   => $maxDate,
            'minDate'     => $minDate,
            'maxDate'     => $maxDate,
        ]);
    }

    // ─────────────────────────────────────────────────────────────────────────
    // DASHBOARD DATA (AJAX — called by Dashboard.vue)
    // ─────────────────────────────────────────────────────────────────────────

    public function dashboardData(Request $request, Company $company)
    {
        try {
        $from = $request->date_from ?? date('Y-01-01');
        $to   = $request->date_to   ?? date('Y-m-d');
        $cid  = $company->id;

        $totalExpense  = ExpenseData::where('company_id', $cid)->whereBetween('date', [$from, $to])->sum('expense_amount');
        $totalRevenue  = RevenuesData::where('company_id', $cid)->whereBetween('date', [$from, $to])->selectRaw('SUM(COALESCE(interest_revenues_amount,0) + COALESCE(admin_fees_revenues_amount,0) + COALESCE(corridor_change_amount,0) + COALESCE(other_revenues_amount,0)) as total')->value('total') ?? 0;
        $categoryCount = ExpenseData::where('company_id', $cid)->whereBetween('date', [$from, $to])->whereNotNull('expense_category')->distinct('expense_category')->count();
        $itemCount     = ExpenseData::where('company_id', $cid)->whereBetween('date', [$from, $to])->whereNotNull('expense_name')->distinct('expense_name')->count();
        $avgMonthly    = ExpenseData::where('company_id', $cid)->whereBetween('date', [$from, $to])
            ->selectRaw("DATE_FORMAT(date, '%Y-%m') as month, SUM(expense_amount) as total")
            ->groupBy('month')->get()->avg('total');

        // Category Breakdown
        $categoryBreakdown = ExpenseData::where('company_id', $cid)->whereBetween('date', [$from, $to])
            ->whereNotNull('expense_category')->groupBy('expense_category')
            ->selectRaw('expense_category, SUM(expense_amount) as total')
            ->orderByRaw('SUM(expense_amount) DESC')->get()
            ->map(fn($r) => [
                'category' => $r->expense_category,
                'total'    => (float) $r->total,
                'pct'      => $totalExpense > 0 ? round($r->total / $totalExpense * 100, 1) : 0,
            ]);

        // Monthly trend
        $monthlyRows    = ExpenseData::where('company_id', $cid)->whereBetween('date', [$from, $to])
            ->selectRaw("DATE_FORMAT(date, '%Y-%m') as month, SUM(expense_amount) as total")
            ->groupBy('month')->orderBy('month')->get();

        $monthlyRevenue = RevenuesData::where('company_id', $cid)->whereBetween('date', [$from, $to])
            ->selectRaw("DATE_FORMAT(date, '%Y-%m') as month, SUM(COALESCE(interest_revenues_amount,0) + COALESCE(admin_fees_revenues_amount,0) + COALESCE(corridor_change_amount,0) + COALESCE(other_revenues_amount,0)) as rev_total")
            ->groupBy('month')->pluck('rev_total', 'month');

        $trendData = $monthlyRows->map(function ($r, $i) use ($monthlyRows, $monthlyRevenue) {
            $expense = (float) $r->total;
            $rev     = (float) ($monthlyRevenue[$r->month] ?? 0);
            $prev    = $i > 0 ? (float) $monthlyRows[$i - 1]->total : null;
            $gr      = ($prev !== null && $prev > 0) ? round(($expense - $prev) / $prev * 100, 1) : null;
            return [
                'period'      => $r->month,
                'value'       => $expense,
                'growth_rate' => $gr,
                'revenue_pct' => $rev > 0 ? round($expense / $rev * 100, 1) : 0,
            ];
        });

        // Top 10 items
        $topItems = ExpenseData::where('company_id', $cid)->whereBetween('date', [$from, $to])
            ->whereNotNull('expense_name')->groupBy('expense_category', 'expense_name')
            ->selectRaw('expense_category, expense_name, SUM(expense_amount) as total')
            ->orderByRaw('SUM(expense_amount) DESC')->limit(10)->get()
            ->map(fn($r) => [
                'category' => $r->expense_category,
                'item'     => $r->expense_name,
                'total'    => (float) $r->total,
                'pct'      => $totalExpense > 0 ? round($r->total / $totalExpense * 100, 1) : 0,
            ]);

        // Stats per category (min/avg/max — per row, not per monthly aggregate)
        $statsPerCategory = ExpenseData::where('company_id', $cid)->whereBetween('date', [$from, $to])
            ->whereNotNull('expense_category')
            ->selectRaw("expense_category, MIN(expense_amount) as min_val, AVG(expense_amount) as avg_val, MAX(expense_amount) as max_val, SUM(expense_amount) as total")
            ->groupBy('expense_category')->orderByRaw('SUM(expense_amount) DESC')->get()
            ->map(fn($r) => [
                'category' => $r->expense_category,
                'min'      => round((float) $r->min_val, 2),
                'avg'      => round((float) $r->avg_val, 2),
                'max'      => round((float) $r->max_val, 2),
                'total'    => round((float) $r->total, 2),
            ]);

        return response()->json([
            'kpis' => [
                'total_expense'  => (float) $totalExpense,
                'total_revenue'  => (float) $totalRevenue,
                'expense_to_rev' => $totalRevenue > 0 ? round($totalExpense / $totalRevenue * 100, 1) : 0,
                'category_count' => $categoryCount,
                'item_count'     => $itemCount,
                'avg_monthly'    => round((float) $avgMonthly, 2),
            ],
            'category_breakdown' => $categoryBreakdown,
            'monthly_trend'      => $trendData,
            'top_items'          => $topItems,
            'stats_per_category' => $statsPerCategory,
        ]);
        } catch (\Exception $e) {
            return response()->json(
                config('app.debug')
                    ? ['error' => $e->getMessage(), 'file' => basename($e->getFile()), 'line' => $e->getLine()]
                    : ['error' => 'The dashboard could not be produced.'],
                500
            );
        }
    }

    // ─────────────────────────────────────────────────────────────────────────
    // AUTO INSIGHTS (AJAX — called by Dashboard.vue)
    // ─────────────────────────────────────────────────────────────────────────

    public function insights(Request $request, Company $company)
    {
        $from = $request->date_from;
        $to   = $request->date_to;
        return response()->json(['insights' => $this->buildInsights($company->id, $from, $to)]);
    }

    // ─────────────────────────────────────────────────────────────────────────
    // REPORTS PAGE
    // ─────────────────────────────────────────────────────────────────────────

    public function reportsPage(Company $company)
    {
        $hasData = ExpenseData::where('company_id', $company->id)->exists();
        if (!$hasData) return redirect()->route('company.expenses.index', ['company' => $company->id]);

        $minDate    = ExpenseData::where('company_id', $company->id)->min('date');
        $maxDate    = ExpenseData::where('company_id', $company->id)->max('date');
        $categories = ExpenseData::where('company_id', $company->id)
            ->whereNotNull('expense_category')->distinct()->pluck('expense_category')->sort()->values();

        return Inertia::render('ExpenseAnalysis/Reports', [
            'company'    => ['id' => $company->id, 'name' => $company->name],
            'minDate'    => $minDate,
            'maxDate'    => $maxDate,
            'categories' => $categories,
        ]);
    }

    // ─────────────────────────────────────────────────────────────────────────
    // RUN REPORT (AJAX — called by Reports.vue via POST /reports/run)
    // ─────────────────────────────────────────────────────────────────────────

    public function runReport(Request $request, Company $company)
    {
        $request->validate([
            'report_type' => ['required', 'in:category_breakdown,subcategory_breakdown,item_breakdown,trend,min_avg_max,period_comparison'],
            'date_from'   => ['required', 'date'],
            'date_to'     => ['required', 'date'],
            'period'      => ['nullable', 'in:monthly,quarterly,semi_annually,annually'],
            'category'    => ['nullable', 'string', 'max:255'],
            'compare_from' => ['nullable', 'date'],
            'compare_to'   => ['nullable', 'date'],
        ]);

        try {
            $cid  = $company->id;
            $from = $request->date_from;
            $to   = $request->date_to;
            $type = $request->report_type;

            $totalExpense = ExpenseData::where('company_id', $cid)->whereBetween('date', [$from, $to])->sum('expense_amount');

            // RevenuesData may not have data — handle gracefully
            try {
                $totalRevenue = RevenuesData::where('company_id', $cid)->whereBetween('date', [$from, $to])->selectRaw('SUM(COALESCE(interest_revenues_amount,0) + COALESCE(admin_fees_revenues_amount,0) + COALESCE(corridor_change_amount,0) + COALESCE(other_revenues_amount,0)) as total')->value('total') ?? 0;
            } catch (\Exception $e) {
                $totalRevenue = 0;
            }

            $result = match($type) {
                'category_breakdown'    => $this->categoryBreakdown($cid, $from, $to, $totalExpense, $totalRevenue),
                'subcategory_breakdown' => $this->subcategoryBreakdown($cid, $from, $to, $totalExpense, $totalRevenue),
                'item_breakdown'        => $this->itemBreakdown($cid, $from, $to, $totalExpense, $totalRevenue, $request->category),
                'trend'                 => $this->trendReport($cid, $from, $to, $request->category, $request->period ?? 'monthly'),
                'min_avg_max'           => $this->minAvgMaxReport($cid, $from, $to, $request->category),
                'period_comparison'     => $this->periodComparison($cid, $request),
                default                 => [],
            };

            return response()->json([
                'result'        => $result,
                'total_expense' => $totalExpense,
                'total_revenue' => $totalRevenue,
            ]);

        } catch (\Exception $e) {
            // Return the real error so you can see what's failing
            return response()->json(
                config('app.debug')
                    ? ['error' => $e->getMessage(), 'file' => basename($e->getFile()), 'line' => $e->getLine()]
                    : ['error' => 'The report could not be produced.'],
                500
            );
        }
    }

    // ─────────────────────────────────────────────────────────────────────────
    // EXPORT REPORT (called by Reports.vue via GET /export-report)
    // ─────────────────────────────────────────────────────────────────────────

    public function exportReport(Request $request, Company $company)
    {
        $request->validate([
            'report_type'  => ['required'],
            'date_from'    => ['required', 'date'],
            'date_to'      => ['required', 'date'],
            'compare_from' => ['required_if:report_type,period_comparison', 'nullable', 'date'],
            'compare_to'   => ['required_if:report_type,period_comparison', 'nullable', 'date'],
        ]);

        $cid  = $company->id;
        $from = $request->date_from;
        $to   = $request->date_to;
        $type = $request->report_type;

        // Period Comparison: built directly with PhpSpreadsheet (ExpenseReportExport has no case for it)
        if ($type === 'period_comparison') {
            return $this->exportPeriodComparison($request, $company);
        }

        // All other report types: delegate to ExpenseReportExport
        $totalExpense = ExpenseData::where('company_id', $cid)->whereBetween('date', [$from, $to])->sum('expense_amount');
        $totalRevenue = RevenuesData::where('company_id', $cid)->whereBetween('date', [$from, $to])
            ->selectRaw('SUM(COALESCE(interest_revenues_amount,0) + COALESCE(admin_fees_revenues_amount,0) + COALESCE(corridor_change_amount,0) + COALESCE(other_revenues_amount,0)) as total')
            ->value('total') ?? 0;

        $data = match($type) {
            'category_breakdown'    => $this->categoryBreakdown($cid, $from, $to, $totalExpense, $totalRevenue),
            'subcategory_breakdown' => $this->subcategoryBreakdown($cid, $from, $to, $totalExpense, $totalRevenue),
            'item_breakdown'        => $this->itemBreakdown($cid, $from, $to, $totalExpense, $totalRevenue, $request->category),
            'trend'                 => $this->trendReport($cid, $from, $to, $request->category, $request->period ?? 'monthly'),
            'min_avg_max'           => $this->minAvgMaxReport($cid, $from, $to, $request->category),
            default                 => [],
        };

        $export   = new \App\Exports\ExpenseReportExport($company->name, $type, $from, $to, $data, $totalExpense, $totalRevenue);
        $filename = $company->name . '_Expense_' . $type . '_' . $from . '_' . $to . '.xlsx';

        return Excel::download($export, $filename);
    }

    // -------------------------------------------------------------------------
    // PERIOD COMPARISON EXCEL — built directly, bypasses ExpenseReportExport
    // -------------------------------------------------------------------------

    private function exportPeriodComparison(Request $request, Company $company)
    {
        $cid  = $company->id;
        $data = $this->periodComparison($cid, $request);
        $rows = $data['rows'] ?? [];

        $p1From = $data['period1']['from'] ?? $request->date_from;
        $p1To   = $data['period1']['to']   ?? $request->date_to;
        $p2From = $data['period2']['from'] ?? $request->compare_from;
        $p2To   = $data['period2']['to']   ?? $request->compare_to;

        $compareByMap = [
            'category'     => 'Expense Category',
            'sub_category' => 'Sub-Category',
            'item'         => 'Expense Item',
        ];
        $dimLabel = $compareByMap[$request->compare_by ?? 'category'] ?? 'Expense Category';

        $spreadsheet = new Spreadsheet();
        $sheet       = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Period Comparison');

        $headerStyle = [
            'font'      => ['bold' => true, 'color' => ['rgb' => 'FFFFFF'], 'size' => 10],
            'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '1e3a5f']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
            'borders'   => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => '2d5a9e']]],
        ];
        $totalStyle = [
            'font'      => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '0f2040']],
            'borders'   => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => '2d5a9e']]],
        ];
        $altStyle = [
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'f8fafc']],
        ];
        $numFmt = '#,##0.00';

        // Title
        $sheet->setCellValue('A1', $company->name . ' — Expense Period Comparison');
        $sheet->setCellValue('A2', 'Period 1: ' . $p1From . ' to ' . $p1To . '   |   Period 2: ' . $p2From . ' to ' . $p2To);
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(13)->getColor()->setRGB('1e3a5f');
        $sheet->getStyle('A2')->getFont()->setSize(10)->getColor()->setRGB('6b7280');
        $sheet->mergeCells('A1:D1');
        $sheet->mergeCells('A2:D2');

        // Headers
        $row = 4;
        $sheet->fromArray([
            $dimLabel,
            'Period 1 (' . $p1From . ' to ' . $p1To . ')',
            'Period 2 (' . $p2From . ' to ' . $p2To . ')',
            'Change %',
        ], null, "A{$row}");
        $sheet->getStyle("A{$row}:D{$row}")->applyFromArray($headerStyle);
        $sheet->getStyle("B{$row}:D{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
        $row++;

        // Data rows
        $totalP1 = 0;
        $totalP2 = 0;
        foreach ($rows as $i => $r) {
            $v1 = (float) ($r['period1'] ?? 0);
            $v2 = (float) ($r['period2'] ?? 0);
            $ch = isset($r['change']) && $r['change'] !== null ? ($r['change'] . '%') : 'N/A';

            $sheet->setCellValue("A{$row}", $r['label'] ?? '');
            $sheet->setCellValue("B{$row}", $v1);
            $sheet->setCellValue("C{$row}", $v2);
            $sheet->setCellValue("D{$row}", $ch);
            $sheet->getStyle("B{$row}:C{$row}")->getNumberFormat()->setFormatCode($numFmt);
            $sheet->getStyle("B{$row}:D{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);

            if ($i % 2 === 1) {
                $sheet->getStyle("A{$row}:D{$row}")->applyFromArray($altStyle);
            }

            $totalP1 += $v1;
            $totalP2 += $v2;
            $row++;
        }

        // Total row
        $totalChange = $totalP1 > 0 ? round(($totalP2 - $totalP1) / $totalP1 * 100, 2) . '%' : 'N/A';
        $sheet->fromArray(['Total', $totalP1, $totalP2, $totalChange], null, "A{$row}");
        $sheet->getStyle("A{$row}:D{$row}")->applyFromArray($totalStyle);
        $sheet->getStyle("B{$row}:C{$row}")->getNumberFormat()->setFormatCode($numFmt);
        $sheet->getStyle("B{$row}:D{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);

        // Column widths
        $sheet->getColumnDimension('A')->setWidth(35);
        $sheet->getColumnDimension('B')->setWidth(30);
        $sheet->getColumnDimension('C')->setWidth(30);
        $sheet->getColumnDimension('D')->setWidth(14);

        $writer   = new Xlsx($spreadsheet);
        $filename = $company->name . '_Expense_Period_Comparison_' . $p1From . '_vs_' . $p2From . '.xlsx';

        return response()->streamDownload(function () use ($writer) {
            $writer->save('php://output');
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'max-age=0',
        ]);
    }

    // ─────────────────────────────────────────────────────────────────────────
    // BREAKEVEN PAGE
    // ─────────────────────────────────────────────────────────────────────────

    public function breakevenPage(Company $company)
    {
        $hasExpense = ExpenseData::where('company_id', $company->id)->exists();
        if (!$hasExpense) return redirect()->route('company.expenses.index', ['company' => $company->id]);

        $maxDate     = ExpenseData::where('company_id', $company->id)->max('date');
        $minDate     = ExpenseData::where('company_id', $company->id)->min('date');
        $defaultFrom = date('Y', strtotime($maxDate)) . '-01-01';

        return Inertia::render('ExpenseAnalysis/Breakeven', [
            'company'     => ['id' => $company->id, 'name' => $company->name],
            'defaultFrom' => $defaultFrom,
            'defaultTo'   => $maxDate,
            'minDate'     => $minDate,
            'maxDate'     => $maxDate,
            'hasRevenues' => RevenuesData::where('company_id', $company->id)->exists(),
        ]);
    }

    // ─────────────────────────────────────────────────────────────────────────
    // BREAKEVEN CALCULATE (AJAX)
    //
    // HOW IT WORKS — Pearson Correlation Coefficient:
    //   For each expense item we collect monthly pairs: (expense_amount, revenue)
    //   We compute r = Pearson(expense, revenue) across all months.
    //
    //   r >= 0.65  → expense MOVES with revenue  → VARIABLE cost
    //   r <  0.65  → expense is INDEPENDENT       → FIXED cost
    //
    // Then:
    //   CM Ratio        = (Revenue - Variable Costs) / Revenue
    //   Breakeven       = Fixed Costs / CM Ratio
    //   Safety Margin   = Actual Revenue - Breakeven Revenue
    // ─────────────────────────────────────────────────────────────────────────

    public function breakevenCalculate(Request $request, Company $company)
    {
        $request->validate([
            'date_from' => ['required', 'date'],
            'date_to'   => ['required', 'date'],
        ]);

        $from = $request->date_from;
        $to   = $request->date_to;
        $cid  = $company->id;

        $revenueByMonth = RevenuesData::where('company_id', $cid)
            ->whereBetween('date', [$from, $to])
            ->selectRaw("DATE_FORMAT(date, '%Y-%m') as month, SUM(COALESCE(interest_revenues_amount,0) + COALESCE(admin_fees_revenues_amount,0) + COALESCE(corridor_change_amount,0) + COALESCE(other_revenues_amount,0)) as rev")
            ->groupBy('month')->pluck('rev', 'month')
            ->map(fn($v) => (float) $v)->toArray();

        $monthly = ExpenseData::where('company_id', $cid)
            ->whereBetween('date', [$from, $to])->whereNotNull('expense_name')
            ->selectRaw("expense_category, expense_name, DATE_FORMAT(date, '%Y-%m') as month, SUM(expense_amount) as total")
            ->groupBy('expense_category', 'expense_name', 'month')->get();

        $grouped = $monthly->groupBy(fn($r) => $r->expense_category . '|||' . $r->expense_name);

        $items         = [];
        $fixedTotal    = 0;
        $variableTotal = 0;

        foreach ($grouped as $key => $rows) {
            [$cat, $item] = explode('|||', $key);

            $expenseVec = [];
            $revenueVec = [];
            foreach ($rows as $r) {
                if (isset($revenueByMonth[$r->month])) {
                    $expenseVec[] = (float) $r->total;
                    $revenueVec[] = $revenueByMonth[$r->month];
                }
            }

            $correlation = $this->pearsonCorrelation($expenseVec, $revenueVec);
            $itemTotal   = $rows->sum(fn($r) => (float) $r->total);
            $nature      = ($correlation !== null && $correlation >= 0.65) ? 'variable' : 'fixed';

            if ($nature === 'variable') {
                $variableTotal += $itemTotal;
            } else {
                $fixedTotal += $itemTotal;
            }

            $items[] = [
                'category'    => $cat,
                'item'        => $item,
                'total'       => round($itemTotal, 2),
                'correlation' => $correlation !== null ? round($correlation, 3) : null,
                'nature'      => $nature,
            ];
        }

        usort($items, fn($a, $b) => $a['category'] <=> $b['category'] ?: $b['total'] <=> $a['total']);

        $totalRevenue    = array_sum($revenueByMonth);
        $totalExpense    = $fixedTotal + $variableTotal;
        $cmRatio         = $totalRevenue > 0 ? ($totalRevenue - $variableTotal) / $totalRevenue : null;
        $breakevenRev    = ($cmRatio !== null && $cmRatio > 0) ? $fixedTotal / $cmRatio : null;
        $breakevenPct    = ($breakevenRev !== null && $totalRevenue > 0) ? round($breakevenRev / $totalRevenue * 100, 1) : null;
        $safetyMargin    = $breakevenRev !== null ? $totalRevenue - $breakevenRev : null;
        $safetyMarginPct = ($safetyMargin !== null && $totalRevenue > 0) ? round($safetyMargin / $totalRevenue * 100, 1) : null;

        return response()->json([
            'items'             => $items,
            'fixed_total'       => round($fixedTotal, 2),
            'variable_total'    => round($variableTotal, 2),
            'total_expense'     => round($totalExpense, 2),
            'total_revenue'     => round($totalRevenue, 2),
            'cm_ratio'          => $cmRatio !== null ? round($cmRatio * 100, 2) : null,
            'breakeven_revenue' => $breakevenRev !== null ? round($breakevenRev, 2) : null,
            'breakeven_pct'     => $breakevenPct,
            'safety_margin'     => $safetyMargin !== null ? round($safetyMargin, 2) : null,
            'safety_margin_pct' => $safetyMarginPct,
        ]);
    }

    // ─────────────────────────────────────────────────────────────────────────
    // NOTES — Save / Get / Update / Delete
    // ─────────────────────────────────────────────────────────────────────────

    public function saveNote(Request $request, Company $company)
    {
        $request->validate([
            'date_from' => ['required', 'date'],
            'date_to'   => ['required', 'date'],
            'note'      => ['required', 'string', 'max:50000'],
        ]);

        \Illuminate\Support\Facades\DB::table('expense_dashboard_notes')->insert([
            'company_id' => $company->id,
            'date_from'  => $request->date_from,
            'date_to'    => $request->date_to,
            'note'       => \App\Support\SafeHtml::clean($request->note),
            'created_by' => Auth::id(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return response()->json(['success' => true]);
    }

    public function getNotes(Request $request, Company $company)
    {
        $notes = \Illuminate\Support\Facades\DB::table('expense_dashboard_notes')
            ->where('expense_dashboard_notes.company_id', $company->id)
            ->where('expense_dashboard_notes.date_from', $request->date_from)
            ->where('expense_dashboard_notes.date_to',   $request->date_to)
            ->join('users', 'users.id', '=', 'expense_dashboard_notes.created_by')
            ->select('expense_dashboard_notes.*', 'users.name as author')
            ->orderByDesc('expense_dashboard_notes.updated_at')->get();

        return response()->json(['notes' => $notes]);
    }

    public function updateNote(Request $request, Company $company, $noteId)
    {
        $request->validate(['note' => ['required', 'string', 'max:50000']]);
        \Illuminate\Support\Facades\DB::table('expense_dashboard_notes')
            ->where('id', $noteId)->where('company_id', $company->id)->where('created_by', Auth::id())
            ->update(['note' => \App\Support\SafeHtml::clean($request->note), 'updated_at' => now()]);
        return response()->json(['success' => true]);
    }

    public function deleteNote(Company $company, $noteId)
    {
        \Illuminate\Support\Facades\DB::table('expense_dashboard_notes')
            ->where('id', $noteId)->where('company_id', $company->id)->where('created_by', Auth::id())
            ->delete();
        return response()->json(['success' => true]);
    }

    // =========================================================================
    // PRIVATE HELPERS
    // =========================================================================

    private function categoryBreakdown($cid, $from, $to, $te, $tr): array
    {
        return ExpenseData::where('company_id', $cid)->whereBetween('date', [$from, $to])
            ->whereNotNull('expense_category')->groupBy('expense_category')
            ->selectRaw('expense_category, SUM(expense_amount) as total')
            ->orderByRaw('SUM(expense_amount) DESC')->get()
            ->map(fn($r) => [
                'category'       => $r->expense_category,
                'total'          => (float) $r->total,
                'pct_of_expense' => $te > 0 ? round($r->total / $te * 100, 2) : 0,
                'pct_of_revenue' => $tr > 0 ? round($r->total / $tr * 100, 2) : 0,
            ])->toArray();
    }

    private function subcategoryBreakdown($cid, $from, $to, $te, $tr): array
    {
        return ExpenseData::where('company_id', $cid)->whereBetween('date', [$from, $to])
            ->whereNotNull('expense_sub_category')->groupBy('expense_category', 'expense_sub_category')
            ->selectRaw('expense_category, expense_sub_category, SUM(expense_amount) as total')
            ->orderBy('expense_category')->orderByRaw('SUM(expense_amount) DESC')->get()
            ->map(fn($r) => [
                'category'       => $r->expense_category,
                'sub_category'   => $r->expense_sub_category,
                'total'          => (float) $r->total,
                'pct_of_expense' => $te > 0 ? round($r->total / $te * 100, 2) : 0,
                'pct_of_revenue' => $tr > 0 ? round($r->total / $tr * 100, 2) : 0,
            ])->toArray();
    }

    private function itemBreakdown($cid, $from, $to, $te, $tr, $category = null): array
    {
        $query = ExpenseData::where('company_id', $cid)->whereBetween('date', [$from, $to])->whereNotNull('expense_name');
        if ($category) $query->where('expense_category', $category);

        return $query->groupBy('expense_category', 'expense_name')
            ->selectRaw('expense_category, expense_name, SUM(expense_amount) as total')
            ->orderBy('expense_category')->orderByRaw('SUM(expense_amount) DESC')->get()
            ->map(fn($r) => [
                'category'       => $r->expense_category,
                'item'           => $r->expense_name,
                'total'          => (float) $r->total,
                'pct_of_expense' => $te > 0 ? round($r->total / $te * 100, 2) : 0,
                'pct_of_revenue' => $tr > 0 ? round($r->total / $tr * 100, 2) : 0,
            ])->toArray();
    }

    private function trendReport($cid, $from, $to, $category = null, $period = 'monthly'): array
    {
        // Vue expects:
        //   result.months  → array of period labels (column headers)
        //   result.rows    → array of category rows, each with:
        //     cat.category, cat.total, cat.months = { 'Jan 2024': 1000, ... }
        //     cat.items    → array of item rows, each with:
        //       item.item, item.total, item.months = { 'Jan 2024': 500, ... }

        $query = ExpenseData::where('company_id', $cid)->whereBetween('date', [$from, $to]);
        if ($category) $query->where('expense_category', $category);

        [$labelExpr, $sortExpr] = $this->getPeriodExpressions($period);

        $rows = $query
            ->selectRaw("expense_category, expense_name, $labelExpr as period_label, $sortExpr as sort_key, SUM(expense_amount) as total")
            ->groupBy('expense_category', 'expense_name', 'period_label', 'sort_key')
            ->orderBy('expense_category')->orderBy('expense_name')->orderBy('sort_key')->get();

        // Collect ordered month labels
        $months = $rows->sortBy('sort_key')->pluck('period_label')->unique()->values()->toArray();

        // Build tree: category → items
        $tree = [];
        foreach ($rows as $r) {
            $cat  = $r->expense_category ?? 'Uncategorized';
            $item = $r->expense_name     ?? 'Unnamed';

            if (!isset($tree[$cat])) {
                $tree[$cat] = [
                    'category' => $cat,
                    'total'    => 0,
                    'months'   => array_fill_keys($months, 0), // { 'Jan 2024': 0, ... }
                    'items'    => [],
                ];
            }
            if (!isset($tree[$cat]['items'][$item])) {
                $tree[$cat]['items'][$item] = [
                    'item'   => $item,
                    'total'  => 0,
                    'months' => array_fill_keys($months, 0),
                ];
            }

            $val = (float) $r->total;
            $tree[$cat]['items'][$item]['months'][$r->period_label]  = $val;
            $tree[$cat]['items'][$item]['total']                     += $val;
            $tree[$cat]['months'][$r->period_label]                  = ($tree[$cat]['months'][$r->period_label] ?? 0) + $val;
            $tree[$cat]['total']                                     += $val;
        }

        // Convert items sub-arrays to indexed arrays
        foreach ($tree as &$cat) {
            $cat['items'] = array_values($cat['items']);
        }

        return [
            'months' => $months,           // Vue uses result.months
            'rows'   => array_values($tree), // Vue uses result.rows → cat.months[m], cat.items
        ];
    }

    private function periodComparison($cid, $request): array
    {
        // Vue sends compare_by (not dimension)
        $dim    = $request->compare_by ?? $request->dimension ?? 'category';
        $colMap = ['category' => 'expense_category', 'sub_category' => 'expense_sub_category', 'item' => 'expense_name'];
        $col    = $colMap[$dim] ?? 'expense_category';

        $p1 = ExpenseData::where('company_id', $cid)
            ->whereBetween('date', [$request->date_from, $request->date_to])
            ->whereNotNull($col)->where($col, '!=', '')
            ->selectRaw("`$col` as label, SUM(expense_amount) as value")
            ->groupBy($col)->get()->keyBy('label');

        $p2 = ExpenseData::where('company_id', $cid)
            ->whereBetween('date', [$request->compare_from, $request->compare_to])
            ->whereNotNull($col)->where($col, '!=', '')
            ->selectRaw("`$col` as label, SUM(expense_amount) as value")
            ->groupBy($col)->get()->keyBy('label');

        $allLabels = $p1->keys()->merge($p2->keys())->unique()->values();

        $rows = $allLabels->map(function ($label) use ($p1, $p2) {
            $v1 = (float) ($p1[$label]->value ?? 0);
            $v2 = (float) ($p2[$label]->value ?? 0);
            return [
                'label'   => $label,
                'period1' => $v1,
                'period2' => $v2,
                'change'  => $v1 > 0 ? round(($v2 - $v1) / $v1 * 100, 2) : null,
            ];
        })->sortByDesc('period1')->values();

        return [
            'type'    => 'period_comparison',
            'period1' => ['from' => $request->date_from,    'to' => $request->date_to],
            'period2' => ['from' => $request->compare_from, 'to' => $request->compare_to],
            'rows'    => $rows,
        ];
    }

    private function minAvgMaxReport($cid, $from, $to, $category = null): array
    {
        $query = ExpenseData::where('company_id', $cid)->whereBetween('date', [$from, $to]);
        if ($category) $query->where('expense_category', $category);

        $monthly = $query->clone()
            ->selectRaw("expense_category, expense_name, DATE_FORMAT(date, '%Y-%m') as month, SUM(expense_amount) as monthly_total")
            ->groupBy('expense_category', 'expense_name', 'month')->get();

        $grouped = $monthly->groupBy(fn($r) => $r->expense_category . '|||' . $r->expense_name);
        $results = [];

        foreach ($grouped as $key => $rows) {
            [$cat, $item] = explode('|||', $key);
            $values = $rows->pluck('monthly_total')->map(fn($v) => (float) $v)->sort()->values();
            $avg    = $values->avg();
            $std    = $this->stdDev($values->toArray());

            $outlierMonths = $rows->filter(fn($r) =>
                (float) $r->monthly_total > $avg + 1.5 * $std ||
                (float) $r->monthly_total < $avg - 1.5 * $std
            )->map(fn($r) => ['month' => $r->month, 'value' => (float) $r->monthly_total])
             ->values()->toArray();

            $results[] = [
                'category'       => $cat,
                'item'           => $item,
                'months_count'   => $values->count(),
                'min'            => round($values->min(), 2),
                'avg'            => round($avg, 2),
                'max'            => round($values->max(), 2),
                'std_dev'        => round($std, 2),
                'outlier_count'  => count($outlierMonths),
                'outlier_months' => $outlierMonths,
            ];
        }

        usort($results, fn($a, $b) => $a['category'] <=> $b['category'] ?: $b['avg'] <=> $a['avg']);
        return $results;
    }

    private function buildInsights($cid, $from, $to): array
    {
        $insights = [];

        $totalExpense = (float) ExpenseData::where('company_id', $cid)->whereBetween('date', [$from, $to])->sum('expense_amount');
        $totalRevenue = (float) (RevenuesData::where('company_id', $cid)->whereBetween('date', [$from, $to])->selectRaw('SUM(COALESCE(interest_revenues_amount,0) + COALESCE(admin_fees_revenues_amount,0) + COALESCE(corridor_change_amount,0) + COALESCE(other_revenues_amount,0)) as total')->value('total') ?? 0);

        $monthlyRows = ExpenseData::where('company_id', $cid)
            ->whereBetween('date', [$from, $to])
            ->selectRaw("DATE_FORMAT(`date`,'%Y-%b') as period, DATE_FORMAT(`date`,'%Y%m')+0 as sort_key, SUM(expense_amount) as value")
            ->groupBy('period', 'sort_key')->orderBy('sort_key')->get();

        if ($monthlyRows->count() >= 2) {
            $values     = $monthlyRows->pluck('value')->map(fn($v) => (float) $v);
            $last       = $values->last();
            $prev       = $values->slice(-2, 1)->first();
            $mom        = $prev > 0 ? round(($last - $prev) / $prev * 100, 1) : 0;
            $lastPeriod = $monthlyRows->last()->period;

            if ($mom >= 20) {
                $insights[] = ['type' => 'danger',   'icon' => '🚨', 'title' => 'Sharp Expense Spike',  'body' => "{$lastPeriod} expenses jumped {$mom}% vs previous month — investigate immediately."];
            } elseif ($mom >= 10) {
                $insights[] = ['type' => 'warning',  'icon' => '⚠️', 'title' => 'Rising Expenses',      'body' => "{$lastPeriod} expenses rose {$mom}% month-over-month — monitor closely."];
            } elseif ($mom <= -10) {
                $insights[] = ['type' => 'positive', 'icon' => '✅', 'title' => 'Expense Reduction',    'body' => "{$lastPeriod} expenses dropped {$mom}% vs previous month — cost control working."];
            }

            $max    = $values->max();
            $min    = $values->min();
            $spread = $max > 0 ? round(($max - $min) / $max * 100, 1) : 0;
            if ($spread > 50) {
                $bestPeriod = $monthlyRows->firstWhere('value', $min)?->period;
                $insights[] = ['type' => 'warning', 'icon' => '📊', 'title' => 'High Expense Volatility', 'body' => "Expenses fluctuated {$spread}% between highest and lowest months. Lowest month: {$bestPeriod}."];
            }
        }

        if ($totalRevenue > 0) {
            $ratio = round($totalExpense / $totalRevenue * 100, 1);
            if ($ratio >= 90) {
                $insights[] = ['type' => 'danger',   'icon' => '🚨', 'title' => 'Critical Expense Ratio',        'body' => "Expenses are {$ratio}% of revenue — dangerously high. Profitability is at serious risk."];
            } elseif ($ratio >= 70) {
                $insights[] = ['type' => 'warning',  'icon' => '⚠️', 'title' => 'High Expense-to-Revenue Ratio', 'body' => "Expenses are {$ratio}% of revenue — limited room for profit. Target below 70%."];
            } elseif ($ratio <= 50) {
                $insights[] = ['type' => 'positive', 'icon' => '💚', 'title' => 'Healthy Expense Ratio',         'body' => "Expenses are only {$ratio}% of revenue — strong operational efficiency."];
            }
        }

        $topCategory = ExpenseData::where('company_id', $cid)->whereBetween('date', [$from, $to])
            ->whereNotNull('expense_category')
            ->selectRaw('expense_category, SUM(expense_amount) as total')
            ->groupBy('expense_category')->orderByDesc('total')->first();

        if ($topCategory && $totalExpense > 0) {
            $pct = round($topCategory->total / $totalExpense * 100, 1);
            if ($pct >= 50) {
                $insights[] = ['type' => 'danger',  'icon' => '⚡', 'title' => 'Expense Concentration Risk', 'body' => "{$topCategory->expense_category} accounts for {$pct}% of total expenses."];
            } elseif ($pct >= 35) {
                $insights[] = ['type' => 'warning', 'icon' => '🎯', 'title' => 'Dominant Expense Category',  'body' => "{$topCategory->expense_category} represents {$pct}% of total spend. Consider reviewing."];
            }
        }

        if ($monthlyRows->count() >= 2) {
            $periods = $monthlyRows->pluck('period')->toArray();
            $last2   = array_slice($periods, -2);
            if (count($last2) === 2) {
                $catGrowth = ExpenseData::where('company_id', $cid)
                    ->whereIn(\Illuminate\Support\Facades\DB::raw("DATE_FORMAT(`date`,'%Y-%b')"), $last2)
                    ->whereNotNull('expense_category')
                    ->selectRaw("expense_category, DATE_FORMAT(`date`,'%Y-%b') as period, SUM(expense_amount) as total")
                    ->groupBy('expense_category', 'period')->get()->groupBy('expense_category');

                $biggestGrowth = null;
                $biggestPct    = 0;
                foreach ($catGrowth as $cat => $rows) {
                    $prevVal = (float) ($rows->firstWhere('period', $last2[0])?->total ?? 0);
                    $currVal = (float) ($rows->firstWhere('period', $last2[1])?->total ?? 0);
                    if ($prevVal > 0) {
                        $gr = ($currVal - $prevVal) / $prevVal * 100;
                        if ($gr > $biggestPct) { $biggestPct = $gr; $biggestGrowth = $cat; }
                    }
                }
                if ($biggestGrowth && $biggestPct >= 25) {
                    $insights[] = ['type' => 'warning', 'icon' => '📈', 'title' => 'Fastest Growing Expense', 'body' => "{$biggestGrowth} grew " . round($biggestPct, 1) . "% last month — fastest growing category."];
                }
            }
        }

        if ($totalRevenue > 0 && $monthlyRows->count() > 0) {
            $revByMonth = RevenuesData::where('company_id', $cid)->whereBetween('date', [$from, $to])
                ->selectRaw("DATE_FORMAT(`date`,'%Y-%b') as period, SUM(COALESCE(interest_revenues_amount,0) + COALESCE(admin_fees_revenues_amount,0) + COALESCE(corridor_change_amount,0) + COALESCE(other_revenues_amount,0)) as rev")
                ->groupBy('period')->pluck('rev', 'period');

            $lossMonths = [];
            foreach ($monthlyRows as $row) {
                $rev = (float) ($revByMonth[$row->period] ?? 0);
                if ($rev > 0 && (float) $row->value > $rev) {
                    $lossMonths[] = $row->period;
                }
            }
            if (count($lossMonths) > 0) {
                $insights[] = ['type' => 'danger', 'icon' => '🔴', 'title' => 'Operating Losses Detected', 'body' => count($lossMonths) . " month(s) had expenses exceeding revenue: " . implode(', ', $lossMonths) . "."];
            }
        }

        if ($monthlyRows->count() >= 3) {
            $values     = $monthlyRows->pluck('value')->map(fn($v) => (float) $v);
            $avg        = $values->average();
            $lastVal    = $values->last();
            $lastPeriod = $monthlyRows->last()->period;
            if ($lastVal > $avg * 1.3) {
                $insights[] = ['type' => 'warning',  'icon' => '📉', 'title' => 'Above-Average Recent Spending', 'body' => "{$lastPeriod} was " . round(($lastVal / $avg - 1) * 100, 1) . "% above monthly average — review for unusual items."];
            } elseif ($lastVal < $avg * 0.75) {
                $insights[] = ['type' => 'positive', 'icon' => '⭐', 'title' => 'Below-Average Recent Spending', 'body' => "{$lastPeriod} was " . round((1 - $lastVal / $avg) * 100, 1) . "% below monthly average — good cost discipline."];
            }
        }

        return $insights;
    }

    private function getPeriodExpressions(string $period): array
    {
        return match($period) {
            'monthly'       => ["DATE_FORMAT(`date`, '%Y-%b')", "DATE_FORMAT(`date`, '%Y%m') + 0"],
            'quarterly'     => ["CONCAT(YEAR(`date`), '-Q', QUARTER(`date`))", "YEAR(`date`) * 10 + QUARTER(`date`)"],
            'semi_annually' => ["CONCAT(YEAR(`date`), '-H', IF(MONTH(`date`) <= 6, 1, 2))", "YEAR(`date`) * 10 + IF(MONTH(`date`) <= 6, 1, 2)"],
            'annually'      => ["DATE_FORMAT(`date`, '%Y')", "YEAR(`date`)"],
            default         => ["DATE_FORMAT(`date`, '%Y-%b')", "DATE_FORMAT(`date`, '%Y%m') + 0"],
        };
    }

    private function stdDev(array $values): float
    {
        $count = count($values);
        if ($count < 2) return 0;
        $mean     = array_sum($values) / $count;
        $variance = array_sum(array_map(fn($v) => pow($v - $mean, 2), $values)) / ($count - 1);
        return sqrt($variance);
    }

    private function pearsonCorrelation(array $x, array $y): ?float
    {
        $n = count($x);
        if ($n < 3 || count($y) !== $n) return null;

        $meanX = array_sum($x) / $n;
        $meanY = array_sum($y) / $n;
        $num   = 0; $denX = 0; $denY = 0;

        for ($i = 0; $i < $n; $i++) {
            $dx    = $x[$i] - $meanX;
            $dy    = $y[$i] - $meanY;
            $num  += $dx * $dy;
            $denX += $dx * $dx;
            $denY += $dy * $dy;
        }

        $den = sqrt($denX * $denY);
        return $den > 0 ? $num / $den : null;
    }
}