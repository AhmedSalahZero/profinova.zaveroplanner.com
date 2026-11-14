<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Inertia\Inertia;
use App\Models\RevenuesFieldMapping;
use App\Models\RevenuesUpload;
use App\Models\RevenuesData;
use App\Models\Company;
use Illuminate\Support\Facades\Auth;
use Maatwebsite\Excel\Facades\Excel;
use App\Exports\RevenuesTemplateExport;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;

class RevenuesAnalysisController extends Controller
{
    // ── Field definitions ──────────────────────────────────────────────────
    public const FIELDS = [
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

    // The 4 summable numeric columns
    private const METRIC_FIELDS = [
        'interest_revenues_amount',
        'admin_fees_revenues_amount',
        'corridor_change_amount',
        'other_revenues_amount',
    ];

    // Fields that cannot be used as group-by dimensions
    private const NON_DIMENSION_FIELDS = [
        'date',
        'interest_revenues_amount',
        'admin_fees_revenues_amount',
        'corridor_change_amount',
        'other_revenues_amount',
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

    private function getActiveMetricFields(int $companyId): array
    {
        $active = $this->getActiveFields($companyId);
        return array_values(array_filter($active, fn($k) => in_array($k, self::METRIC_FIELDS)));
    }

    private function getPeriodExpressions(string $period): array
    {
        return match ($period) {
            'monthly'       => ["DATE_FORMAT(`date`, '%Y-%b')",                    "DATE_FORMAT(`date`, '%Y%m') + 0"],
            'quarterly'     => ["CONCAT(YEAR(`date`), '-Q', QUARTER(`date`))",     "YEAR(`date`) * 10 + QUARTER(`date`)"],
            'semi_annually' => ["CONCAT(YEAR(`date`), '-H', IF(MONTH(`date`) <= 6, 1, 2))", "YEAR(`date`) * 10 + IF(MONTH(`date`) <= 6, 1, 2)"],
            'annually'      => ["DATE_FORMAT(`date`, '%Y')",                       "YEAR(`date`)"],
            default         => ["DATE_FORMAT(`date`, '%Y-%b')",                    "DATE_FORMAT(`date`, '%Y%m') + 0"],
        };
    }

    // ── Field Mapping ──────────────────────────────────────────────────────

    public function fieldMapping(int $companyId)
    {
        $company = Company::findOrFail($companyId);
        $saved   = RevenuesFieldMapping::where('company_id', $companyId)
            ->pluck('is_active', 'field_key')
            ->toArray();

        $fields = collect(self::FIELDS)->map(function ($label, $key) use ($saved) {
            return [
                'key'       => $key,
                'label'     => $label,
                'is_active' => isset($saved[$key]) ? (bool) $saved[$key] : true,
            ];
        })->values();

        return Inertia::render('Revenues/FieldMapping', [
            'company' => ['id' => $company->id, 'name' => $company->name],
            'fields'  => $fields,
        ]);
    }

    public function saveFieldMapping(Request $request, int $companyId)
    {
        $request->validate([
            'fields'          => ['required', 'array'],
            'fields.*.key'    => ['required', 'string'],
            'fields.*.active' => ['required', 'boolean'],
        ]);

        foreach ($request->fields as $item) {
            RevenuesFieldMapping::updateOrCreate(
                ['company_id' => $companyId, 'field_key' => $item['key']],
                [
                    'is_active'  => $item['active'],
                    'sort_order' => array_search($item['key'], array_keys(self::FIELDS)),
                ]
            );
        }

        return back()->with('flash', ['success' => 'Field mapping saved successfully.']);
    }

    // ── Download Template ──────────────────────────────────────────────────

    public function downloadTemplate(int $companyId)
    {
        $activeFields = $this->getActiveFields($companyId);
        $headers      = array_map(fn($key) => self::FIELDS[$key] ?? $key, $activeFields);
        return Excel::download(new RevenuesTemplateExport($headers), 'revenues_template.xlsx');
    }

    // ── Upload Page ────────────────────────────────────────────────────────

    public function uploadPage(int $companyId)
    {
        $company = Company::findOrFail($companyId);
        $uploads = RevenuesUpload::where('company_id', $companyId)
            ->with('uploadedBy')
            ->orderByDesc('created_at')
            ->take(10)
            ->get()
            ->map(fn($u) => [
                'id'          => $u->id,
                'period_from' => $u->period_from?->format('Y-m-d'),
                'period_to'   => $u->period_to?->format('Y-m-d'),
                'date_format' => $u->date_format,
                'row_count'   => $u->row_count,
                'status'      => $u->status,
                'uploaded_by' => $u->uploadedBy?->name,
                'created_at'  => $u->created_at?->format('Y-m-d H:i'),
            ]);

        return Inertia::render('Revenues/Upload', [
            'company' => ['id' => $company->id, 'name' => $company->name],
            'uploads' => $uploads,
        ]);
    }

    // ── Process Upload ─────────────────────────────────────────────────────

    public function processUpload(Request $request, int $companyId)
    {
        $request->validate([
            'file'        => ['required', 'file', 'mimes:xlsx,xls', 'max:51200'],
            'period_from' => ['required', 'date'],
            'period_to'   => ['required', 'date', 'after_or_equal:period_from'],
            'date_format' => ['required', 'in:DD/MM/YYYY,MM/DD/YYYY,YYYY/MM/DD,DD-MM-YYYY,MM-DD-YYYY,YYYY-MM-DD'],
        ]);

        $path   = $request->file('file')->store('revenues-uploads', 'local');
        $upload = RevenuesUpload::create([
            'company_id'        => $companyId,
            'file_path'         => $path,
            'original_filename' => $request->file('file')->getClientOriginalName(),
            'period_from'       => $request->period_from,
            'period_to'         => $request->period_to,
            'date_format'       => $request->date_format,
            'status'            => 'processing',
            'uploaded_by'       => Auth::id(),
        ]);

        dispatch(new \App\Jobs\ProcessRevenuesUpload($upload->id));

        return back()->with('flash', [
            'success' => 'File received — processing in the background. Refresh in a moment to see the status.',
        ]);
    }

    public function deleteUpload(Company $company, int $upload)
    {
        $record = RevenuesUpload::where('company_id', $company->id)->findOrFail($upload);
        RevenuesData::where('company_id', $company->id)->where('upload_id', $upload)->delete();
        $record->delete();
        return response()->json(['success' => true]);
    }

    // ── Reports Page ───────────────────────────────────────────────────────

    public function reportsPage(int $companyId)
    {
        $company = Company::findOrFail($companyId);
        $hasData = RevenuesData::where('company_id', $companyId)->exists();

        $activeKeys      = $this->getActiveFields($companyId);
        $activeFields    = array_intersect_key(self::FIELDS, array_flip($activeKeys));

        $dimensionKeys   = $this->getActiveDimensionFields($companyId);
        $dimensionFields = array_intersect_key(self::FIELDS, array_flip($dimensionKeys));

        $metricKeys   = $this->getActiveMetricFields($companyId);
        $metricFields = array_intersect_key(self::FIELDS, array_flip($metricKeys));

        if (empty($metricFields)) {
            $metricFields = ['interest_revenues_amount' => 'Interest Revenues Amount'];
        }

        return Inertia::render('Revenues/Reports', [
            'company'         => ['id' => $company->id, 'name' => $company->name],
            'hasData'         => $hasData,
            'fields'          => $activeFields,
            'dimensionFields' => $dimensionFields,
            'metricFields'    => $metricFields,
            'reportTypes'     => $this->getReportTypes(),
        ]);
    }

    // ── Run Report ─────────────────────────────────────────────────────────

    public function runReport(Request $request, int $companyId)
    {
        $request->validate([
            'report_type' => ['required', 'string'],
            'date_from'   => ['required', 'date'],
            'date_to'     => ['required', 'date'],
            'period'      => ['nullable', 'in:monthly,quarterly,semi_annually,annually'],
            'dimension1'  => ['nullable', 'string', \Illuminate\Validation\Rule::in(array_keys(self::FIELDS))],
            'dimension2'  => ['nullable', 'string', \Illuminate\Validation\Rule::in(array_keys(self::FIELDS))],
            'metric'      => ['nullable', 'string', \Illuminate\Validation\Rule::in(self::METRIC_FIELDS)],
            'top_n'       => ['nullable', 'integer', 'min:1', 'max:500'],
            'compare_from' => ['nullable', 'date'],
            'compare_to'   => ['nullable', 'date'],
        ]);

        $query = RevenuesData::where('company_id', $companyId)
            ->whereBetween('date', [$request->date_from, $request->date_to]);

        $result = match ($request->report_type) {
            'single_dimension'  => $this->runSingleDimension($query, $request),
            'matrix'            => $this->runMatrix($query, $request),
            'period_comparison' => $this->runPeriodComparison($companyId, $request),
            'trend'             => $this->runTrend($query, $request),
            'two_factors_trend' => $this->runTwoFactorsTrend($query, $request),
            default             => ['error' => 'Unknown report type'],
        };

        return response()->json($result);
    }

    // ── Export Report ──────────────────────────────────────────────────────

    public function exportReport(Request $request, int $companyId)
    {
        $request->validate([
            'report_type' => ['required', 'string'],
            'date_from'   => ['required', 'date'],
            'date_to'     => ['required', 'date'],
            'period'      => ['nullable', 'in:monthly,quarterly,semi_annually,annually'],
            'dimension1'  => ['nullable', 'string', \Illuminate\Validation\Rule::in(array_keys(self::FIELDS))],
            'dimension2'  => ['nullable', 'string', \Illuminate\Validation\Rule::in(array_keys(self::FIELDS))],
            'metric'      => ['nullable', 'string', \Illuminate\Validation\Rule::in(self::METRIC_FIELDS)],
            'top_n'       => ['nullable', 'integer', 'min:1', 'max:500'],
        ]);

        $company = Company::findOrFail($companyId);

        $query = RevenuesData::where('company_id', $companyId)
            ->whereBetween('date', [$request->date_from, $request->date_to]);

        $result = match ($request->report_type) {
            'single_dimension'  => $this->runSingleDimension($query, $request),
            'matrix'            => $this->runMatrix($query, $request),
            'period_comparison' => $this->runPeriodComparison($companyId, $request),
            'trend'             => $this->runTrend($query, $request),
            'two_factors_trend' => $this->runTwoFactorsTrend($query, $request),
            default             => [],
        };

        $spreadsheet = new Spreadsheet();
        $sheet       = $spreadsheet->getActiveSheet();

        $headerStyle = [
            'font'      => ['bold' => true, 'color' => ['rgb' => 'FFFFFF'], 'size' => 10],
            'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '1e3a5f']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
            'borders'   => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => '2d5a9e']]],
        ];
        $totalStyle = [
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '0f2040']],
        ];
        $altStyle = ['fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'f8fafc']]];
        $numFmt   = '#,##0.00';

        $metricLabel = self::FIELDS[$request->metric ?? 'interest_revenues_amount'] ?? 'Amount';
        $reportTypes = $this->getReportTypes();
        $reportLabel = collect($reportTypes)->firstWhere('key', $request->report_type)['label'] ?? $request->report_type;

        $sheet->setCellValue('A1', $company->name . ' — Revenues Analysis — ' . $reportLabel);
        $sheet->setCellValue('A2', 'Period: ' . $request->date_from . ' to ' . $request->date_to);
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(13)->getColor()->setRGB('1e3a5f');
        $sheet->getStyle('A2')->getFont()->setSize(10)->getColor()->setRGB('6b7280');
        $sheet->mergeCells('A1:F1');
        $sheet->mergeCells('A2:F2');

        $row = 4;

        if (($result['type'] ?? '') === 'single_dimension') {
            $dimLabel = self::FIELDS[$result['dimension']] ?? $result['dimension'];
            $sheet->fromArray([$dimLabel, $metricLabel, 'Records', '% Share'], null, "A$row");
            $sheet->getStyle("A$row:D$row")->applyFromArray($headerStyle);
            $row++;
            $rows  = collect($result['rows']);
            $total = $rows->sum(fn($r) => floatval($r['value'] ?? 0));
            foreach ($rows as $i => $r) {
                $share = $total > 0 ? round(floatval($r['value']) / $total * 100, 2) : 0;
                $sheet->fromArray([$r['label'], floatval($r['value']), intval($r['transactions']), $share . '%'], null, "A$row");
                $sheet->getStyle("B$row")->getNumberFormat()->setFormatCode($numFmt);
                if ($i % 2 === 1) $sheet->getStyle("A$row:D$row")->applyFromArray($altStyle);
                $row++;
            }
            $sheet->fromArray(['Total', $total, $rows->sum(fn($r) => intval($r['transactions'])), '100%'], null, "A$row");
            $sheet->getStyle("A$row:D$row")->applyFromArray($totalStyle);
            foreach (['A', 'B', 'C', 'D'] as $col) $sheet->getColumnDimension($col)->setAutoSize(true);

        } elseif (($result['type'] ?? '') === 'trend') {
            $sheet->fromArray(['Period', $metricLabel, 'vs Previous %'], null, "A$row");
            $sheet->getStyle("A$row:C$row")->applyFromArray($headerStyle);
            $row++;
            $rows = $result['rows'];
            foreach ($rows as $i => $r) {
                $prev = $i > 0 ? floatval($rows[$i - 1]['value']) : null;
                $gr   = ($prev && $prev > 0) ? round((floatval($r['value']) - $prev) / $prev * 100, 2) : null;
                $sheet->fromArray([$r['period'], floatval($r['value']), $gr !== null ? $gr . '%' : '—'], null, "A$row");
                $sheet->getStyle("B$row")->getNumberFormat()->setFormatCode($numFmt);
                if ($i % 2 === 1) $sheet->getStyle("A$row:C$row")->applyFromArray($altStyle);
                $row++;
            }
            foreach (['A', 'B', 'C'] as $col) $sheet->getColumnDimension($col)->setAutoSize(true);

        } elseif (($result['type'] ?? '') === 'matrix') {
            $headers = array_merge([self::FIELDS[$result['dim1']] ?? $result['dim1']], $result['columns']->toArray(), ['Total']);
            $sheet->fromArray($headers, null, "A$row");
            $lastCol = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex(count($headers));
            $sheet->getStyle("A$row:{$lastCol}$row")->applyFromArray($headerStyle);
            $row++;
            foreach ($result['rows'] as $i => $r) {
                $rowData  = [$r['label']];
                $rowTotal = 0;
                foreach ($result['columns'] as $col) {
                    $v = $r[$col] ?? 0;
                    $rowData[]  = $v;
                    $rowTotal  += $v;
                }
                $rowData[] = $rowTotal;
                $sheet->fromArray($rowData, null, "A$row");
                if ($i % 2 === 1) $sheet->getStyle("A$row:{$lastCol}$row")->applyFromArray($altStyle);
                $row++;
            }
            for ($ci = 1; $ci <= count($headers); $ci++) $sheet->getColumnDimensionByColumn($ci)->setAutoSize(true);

        } elseif (($result['type'] ?? '') === 'period_comparison') {
            $sheet->fromArray(['Label', 'Period 1', 'Period 2', 'Change %'], null, "A$row");
            $sheet->getStyle("A$row:D$row")->applyFromArray($headerStyle);
            $row++;
            foreach ($result['rows'] as $i => $r) {
                $change = $r['change'] !== null ? $r['change'] . '%' : '—';
                $sheet->fromArray([$r['label'], floatval($r['period1']), floatval($r['period2']), $change], null, "A$row");
                $sheet->getStyle("B$row:C$row")->getNumberFormat()->setFormatCode($numFmt);
                if ($i % 2 === 1) $sheet->getStyle("A$row:D$row")->applyFromArray($altStyle);
                $row++;
            }
            foreach (['A', 'B', 'C', 'D'] as $col) $sheet->getColumnDimension($col)->setAutoSize(true);
        }

        $sheet->setTitle(substr($reportLabel, 0, 31));
        $writer   = new Xlsx($spreadsheet);
        $filename = $company->name . '_Revenues_' . $reportLabel . '_' . $request->date_from . '_' . $request->date_to . '.xlsx';

        return response()->streamDownload(function () use ($writer) {
            $writer->save('php://output');
        }, $filename, [
            'Content-Type'  => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'max-age=0',
        ]);
    }

    // ── Report Engines ─────────────────────────────────────────────────────

    private function runSingleDimension($query, Request $request): array
    {
        $dimension = $request->dimension1 ?? 'revenue_stream';
        $metric    = $request->metric    ?? 'interest_revenues_amount';
        $topN      = $request->top_n     ?? 50;

        $rows = $query->whereNotNull($dimension)->where($dimension, '!=', '')
            ->selectRaw("`$dimension` as label, SUM(`$metric`) as value, COUNT(*) as transactions")
            ->groupBy($dimension)->orderByDesc('value')->limit($topN)->get();

        return ['type' => 'single_dimension', 'dimension' => $dimension, 'metric' => $metric, 'rows' => $rows];
    }

    private function runMatrix($query, Request $request): array
    {
        $dim1   = $request->dimension1 ?? 'revenue_stream';
        $dim2   = $request->dimension2 ?? 'product_category';
        $metric = $request->metric     ?? 'interest_revenues_amount';

        $rows = $query->whereNotNull($dim1)->whereNotNull($dim2)
            ->where($dim1, '!=', '')->where($dim2, '!=', '')
            ->selectRaw("`$dim1` as dim1, `$dim2` as dim2, SUM(`$metric`) as value")
            ->groupBy($dim1, $dim2)->orderBy($dim1)->orderBy($dim2)->get();

        $dim1Values = $rows->pluck('dim1')->unique()->values();
        $dim2Values = $rows->pluck('dim2')->unique()->sort()->values();

        $matrix = [];
        foreach ($dim1Values as $d1) {
            $row = ['label' => $d1];
            foreach ($dim2Values as $d2) {
                $found    = $rows->first(fn($r) => $r->dim1 === $d1 && $r->dim2 === $d2);
                $row[$d2] = $found ? (float) $found->value : 0;
            }
            $matrix[] = $row;
        }

        return ['type' => 'matrix', 'dim1' => $dim1, 'dim2' => $dim2, 'metric' => $metric, 'columns' => $dim2Values, 'rows' => $matrix];
    }

    private function runPeriodComparison(int $companyId, Request $request): array
    {
        $metric = $request->metric     ?? 'interest_revenues_amount';
        $dim    = $request->dimension1 ?? 'revenue_stream';

        $period1 = RevenuesData::where('company_id', $companyId)
            ->whereBetween('date', [$request->date_from, $request->date_to])
            ->whereNotNull($dim)->where($dim, '!=', '')
            ->selectRaw("`$dim` as label, SUM(`$metric`) as value")
            ->groupBy($dim)->get()->keyBy('label');

        $period2 = RevenuesData::where('company_id', $companyId)
            ->whereBetween('date', [$request->compare_from, $request->compare_to])
            ->whereNotNull($dim)->where($dim, '!=', '')
            ->selectRaw("`$dim` as label, SUM(`$metric`) as value")
            ->groupBy($dim)->get()->keyBy('label');

        $allLabels = $period1->keys()->merge($period2->keys())->unique()->values();

        $rows = $allLabels->map(function ($label) use ($period1, $period2) {
            $v1 = (float) ($period1[$label]->value ?? 0);
            $v2 = (float) ($period2[$label]->value ?? 0);
            return [
                'label'   => $label,
                'period1' => $v1,
                'period2' => $v2,
                'change'  => $v1 > 0 ? round(($v2 - $v1) / $v1 * 100, 2) : null,
            ];
        });

        return [
            'type'    => 'period_comparison',
            'period1' => ['from' => $request->date_from,    'to' => $request->date_to],
            'period2' => ['from' => $request->compare_from, 'to' => $request->compare_to],
            'metric'  => $metric,
            'rows'    => $rows,
        ];
    }

    private function runTrend($query, Request $request): array
    {
        $metric = $request->metric ?? 'interest_revenues_amount';
        $period = $request->period ?? 'monthly';
        [$labelExpr, $sortExpr] = $this->getPeriodExpressions($period);

        $rows = $query
            ->selectRaw("$labelExpr as period_label, $sortExpr as sort_key, SUM(`$metric`) as value")
            ->groupBy('period_label', 'sort_key')->orderBy('sort_key')->get()
            ->map(fn($r) => ['period' => $r->period_label, 'value' => (float) $r->value])
            ->values()->toArray();

        return ['type' => 'trend', 'metric' => $metric, 'period' => $period, 'rows' => $rows];
    }

    private function runTwoFactorsTrend($query, Request $request): array
    {
        $dim1   = $request->dimension1 ?? 'revenue_stream';
        $dim2   = $request->dimension2 ?? 'product_category';
        $metric = $request->metric     ?? 'interest_revenues_amount';
        $period = $request->period     ?? 'monthly';

        [$labelExpr, $sortExpr] = $this->getPeriodExpressions($period);

        $data = $query
            ->whereNotNull($dim1)->where($dim1, '!=', '')
            ->whereNotNull($dim2)->where($dim2, '!=', '')
            ->selectRaw("`$dim1` as dim1, `$dim2` as dim2, $labelExpr as period_label, $sortExpr as sort_key, SUM(`$metric`) as value")
            ->groupBy('dim1', 'dim2', 'period_label', 'sort_key')
            ->orderBy('dim1')->orderBy('dim2')->orderBy('sort_key')->get();

        $periods = $data->sortBy('sort_key')->pluck('period_label')->unique()->values();

        $grouped = [];
        foreach ($data as $row) {
            $grouped[$row->dim1][$row->dim2][$row->period_label] = (float) $row->value;
        }

        $resultRows = [];
        foreach ($grouped as $d1 => $dim2Groups) {
            $subRows = [];
            foreach ($dim2Groups as $d2 => $periodData) {
                $cells = [];
                $prev  = null;
                foreach ($periods as $p) {
                    $val       = $periodData[$p] ?? 0;
                    $gr        = ($prev !== null && $prev > 0) ? round(($val - $prev) / $prev * 100, 1) : 0;
                    $cells[$p] = ['value' => $val, 'gr' => $gr];
                    $prev      = $val;
                }
                $subRows[] = ['label' => $d2, 'cells' => $cells, 'total' => array_sum(array_column($cells, 'value'))];
            }

            $parentCells = [];
            $prev = null;
            foreach ($periods as $p) {
                $val             = collect($dim2Groups)->sum(fn($d) => $d[$p] ?? 0);
                $gr              = ($prev !== null && $prev > 0) ? round(($val - $prev) / $prev * 100, 1) : 0;
                $parentCells[$p] = ['value' => $val, 'gr' => $gr];
                $prev            = $val;
            }

            $resultRows[] = [
                'label'    => $d1,
                'cells'    => $parentCells,
                'total'    => array_sum(array_column($parentCells, 'value')),
                'children' => $subRows,
            ];
        }

        return ['type' => 'two_factors_trend', 'dim1' => $dim1, 'dim2' => $dim2, 'metric' => $metric, 'period' => $period, 'periods' => $periods, 'rows' => $resultRows];
    }

    private function getReportTypes(): array
    {
        return [
            ['key' => 'single_dimension',  'label' => 'Single Dimension',  'description' => 'Revenue amount by one dimension e.g. Revenue Stream, Product Category'],
            ['key' => 'matrix',            'label' => 'Matrix (2D)',        'description' => 'Two dimensions cross-tabulated e.g. Revenue Stream × Product'],
            ['key' => 'period_comparison', 'label' => 'Period Comparison',  'description' => 'Compare two date ranges side by side'],
            ['key' => 'trend',             'label' => 'Trend Over Time',    'description' => 'Monthly, quarterly or annual revenue trend'],
            ['key' => 'two_factors_trend', 'label' => 'Two Factors Trend',  'description' => 'e.g. Revenue Stream vs Product trend with GR% per period'],
        ];
    }
}