<?php

namespace App\Http\Controllers;

use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use App\Services\StudySectionStatus;
use App\Services\FinancialResults\FinancialResultsAggregator;
use App\Services\FinancialResults\FinancialResultsExporter;

/**
 * FinancialResultsController
 *
 * Handles ALL routes under:
 *   /companies/{company}/financial-studies/{study}/results
 *   /companies/{company}/financial-studies/{study}/actuals
 *   /companies/{company}/financial-studies/{study}/variance
 *
 * This controller is intentionally thin — it only:
 *   1. Loads the study row + auth guard
 *   2. Delegates aggregation to FinancialResultsAggregator
 *   3. Delegates Excel export to FinancialResultsExporter
 *   4. Returns Inertia responses or JSON
 *
 * DO NOT add computation logic here.
 * To fix a number bug → edit the relevant service class:
 *   - FinancialResultsAggregator  (stream data, manpower, totals)
 *   - ExpensesAggregator          (expenses P&L + cash flow)
 *   - DepreciationAggregator      (FA depreciation + debt schedule)
 *   - BalanceSheetBuilder         (all bs_* keys)
 *   - CashFlowBuilder             (all cf_* keys, ODA Statement)
 *   - FinancialResultsExporter    (Excel sheets only)
 */
class FinancialResultsController extends Controller
{
    // ─────────────────────────────────────────────────────────────────────
    //  GET  /companies/{company}/financial-studies/{study}/results
    // ─────────────────────────────────────────────────────────────────────
    public function index(int $companyId, int $studyId)
    {
        [$company, $study] = $this->loadStudy($companyId, $studyId);

        $streams         = $this->decodeJson($study->products, []);
        $ga              = $this->decodeJson($study->general_assumptions, []);
        $sectionStatuses = StudySectionStatus::forStudy((int) $study->id);
        $studyMonths     = $this->buildStudyMonths($study);

        $monthly = FinancialResultsAggregator::build($studyId, $studyMonths, $study, $ga, $streams);

        $expenseLines      = $monthly['__expense_lines']       ?? [];
        $manpowerDeptLines = $monthly['__manpower_dept_lines'] ?? [];
        unset($monthly['__expense_lines'], $monthly['__manpower_dept_lines']);

        return Inertia::render('FinancialStudies/FinancialResults', [
            'company'                => ['id' => $company->id, 'name' => $company->name],
            'study'                  => $this->studyPayload($study),
            'revenueStreams'         => $streams,
            'sectionStatuses'        => $sectionStatuses,
            'studyMonths'            => $studyMonths,
            'monthly'                => $monthly,
            'kpis'                   => $this->computeKpis($monthly, $study),
            'actuals'                => $this->loadActuals($studyId),
            'varianceNotes'          => $this->loadVarianceNotes($studyId),
            'expenseLines'           => $expenseLines,
            'manpowerDeptLines'      => $manpowerDeptLines,
            'extraEquityInjections'  => $this->loadExtraEquityInjections($study),
        ]);
    }

    // ─────────────────────────────────────────────────────────────────────
    //  GET  .../actuals  — Enter Actuals page
    // ─────────────────────────────────────────────────────────────────────
    public function actualsPage(int $companyId, int $studyId)
    {
        [$company, $study] = $this->loadStudy($companyId, $studyId);

        $streams         = $this->decodeJson($study->products, []);
        $ga              = $this->decodeJson($study->general_assumptions, []);
        $sectionStatuses = StudySectionStatus::forStudy((int) $study->id);
        $studyMonths     = $this->buildStudyMonths($study);

        $monthly = FinancialResultsAggregator::build($studyId, $studyMonths, $study, $ga, $streams);
        unset($monthly['__expense_lines'], $monthly['__manpower_dept_lines']);

        return Inertia::render('FinancialStudies/EnterActuals', [
            'company'         => ['id' => $company->id, 'name' => $company->name],
            'study'           => $this->studyPayload($study, minimal: true),
            'revenueStreams'  => $streams,
            'sectionStatuses' => $sectionStatuses,
            'studyMonths'    => $studyMonths,
            'monthly'        => $monthly,
            'actuals'        => $this->loadActuals($studyId),
        ]);
    }

    // ─────────────────────────────────────────────────────────────────────
    //  GET  .../variance  — Variance page
    // ─────────────────────────────────────────────────────────────────────
    public function variancePage(int $companyId, int $studyId)
    {
        [$company, $study] = $this->loadStudy($companyId, $studyId);

        $streams         = $this->decodeJson($study->products, []);
        $ga              = $this->decodeJson($study->general_assumptions, []);
        $sectionStatuses = StudySectionStatus::forStudy((int) $study->id);
        $studyMonths     = $this->buildStudyMonths($study);

        $monthly = FinancialResultsAggregator::build($studyId, $studyMonths, $study, $ga, $streams);
        unset($monthly['__expense_lines'], $monthly['__manpower_dept_lines']);

        return Inertia::render('FinancialStudies/VariancePage', [
            'company'         => ['id' => $company->id, 'name' => $company->name],
            'study'           => $this->studyPayload($study, minimal: true),
            'revenueStreams'  => $streams,
            'sectionStatuses' => $sectionStatuses,
            'studyMonths'    => $studyMonths,
            'monthly'        => $monthly,
            'actuals'        => $this->loadActuals($studyId),
            'varianceNotes'  => $this->loadVarianceNotes($studyId),
        ]);
    }

    // ─────────────────────────────────────────────────────────────────────
    //  POST  .../results/actuals  — save one actual line/month
    // ─────────────────────────────────────────────────────────────────────
    public function saveActuals(Request $request, int $companyId, int $studyId)
    {
        $this->loadStudy($companyId, $studyId);

        $data = $request->validate([
            'actuals'          => 'required|array',
            'actuals.*.month'  => 'required|string|size:7',
            'actuals.*.key'    => 'required|string|max:80',
            'actuals.*.value'  => 'required|numeric',
            'actuals.*.notes'  => 'nullable|string|max:500',
        ]);

        foreach ($data['actuals'] as $row) {
            DB::table('study_actual_results')->upsert(
                [
                    'study_id'     => $studyId,
                    'month'        => $row['month'],
                    'line_key'     => $row['key'],
                    'actual_value' => $row['value'],
                    'notes'        => $row['notes'] ?? null,
                    'entered_by'   => auth()->id(),
                    'created_at'   => now(),
                    'updated_at'   => now(),
                ],
                ['study_id', 'month', 'line_key'],
                ['actual_value', 'notes', 'entered_by', 'updated_at']
            );
        }

        return response()->json(['success' => true]);
    }

    // ─────────────────────────────────────────────────────────────────────
    //  POST  .../results/extra-equity  — save extra equity injections grid
    //
    //  Payload: { "injections": { "2026-01": 500000, "2026-02": 0, ... } }
    //  Stored as JSON on financial_studies.extra_equity_injections
    // ─────────────────────────────────────────────────────────────────────
    public function saveExtraEquity(Request $request, int $companyId, int $studyId)
    {
        [$company, $study] = $this->loadStudy($companyId, $studyId);

        $data = $request->validate([
            'injections'   => 'required|array',
            'injections.*' => 'nullable|numeric|min:0',
        ]);

        // Keep only months with a positive value to avoid bloating the JSON
        $clean = [];
        foreach ($data['injections'] as $ym => $amount) {
            $val = (float) $amount;
            if ($val > 0) {
                $clean[$ym] = $val;
            }
        }

        DB::table('financial_studies')
            ->where('id', $studyId)
            ->update([
                'extra_equity_injections' => json_encode($clean),
                'updated_at'              => now(),
            ]);

        return redirect()->route('company.financial-studies.results', [
            'company' => $companyId,
            'study'   => $studyId,
        ]);
    }

    // ─────────────────────────────────────────────────────────────────────
    //  POST  .../results/variance-notes  — save one variance note
    // ─────────────────────────────────────────────────────────────────────
    public function saveVarianceNote(Request $request, int $companyId, int $studyId)
    {
        $this->loadStudy($companyId, $studyId);

        $data = $request->validate([
            'month'            => 'required|string|size:7',
            'line_key'         => 'required|string|max:80',
            'variance_comment' => 'nullable|string|max:2000',
            'action_to_take'   => 'nullable|string|max:2000',
            'priority'         => 'required|in:low,medium,high',
        ]);

        DB::table('study_variance_notes')->upsert(
            [
                'study_id'         => $studyId,
                'month'            => $data['month'],
                'line_key'         => $data['line_key'],
                'variance_comment' => $data['variance_comment'] ?? null,
                'action_to_take'   => $data['action_to_take']   ?? null,
                'priority'         => $data['priority'],
                'created_by'       => auth()->id(),
                'created_at'       => now(),
                'updated_at'       => now(),
            ],
            ['study_id', 'month', 'line_key'],
            ['variance_comment', 'action_to_take', 'priority', 'created_by', 'updated_at']
        );

        return response()->json(['success' => true]);
    }

    // ─────────────────────────────────────────────────────────────────────
    //  GET  .../results/export  — Excel download
    // ─────────────────────────────────────────────────────────────────────
    public function export(Request $request, int $companyId, int $studyId)
    {
        [$company, $study] = $this->loadStudy($companyId, $studyId);

        $streams     = $this->decodeJson($study->products, []);
        $ga          = $this->decodeJson($study->general_assumptions, []);
        $studyMonths = $this->buildStudyMonths($study);
        $actuals     = $this->loadActuals($studyId);

        $monthly = FinancialResultsAggregator::build($studyId, $studyMonths, $study, $ga, $streams);

        $expenseLines      = $monthly['__expense_lines']       ?? [];
        $manpowerDeptLines = $monthly['__manpower_dept_lines'] ?? [];
        unset($monthly['__expense_lines'], $monthly['__manpower_dept_lines']);

        $content  = FinancialResultsExporter::export(
            $monthly, $studyMonths, $study, $actuals, $expenseLines, $manpowerDeptLines
        );

        $fileName = preg_replace('/[^a-zA-Z0-9_\-]/', '_', $company->name . '_' . $study->name) . '_Results.xlsx';

        return response($content, 200, [
            'Content-Type'        => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="' . $fileName . '"',
        ]);
    }

    // ═════════════════════════════════════════════════════════════════════
    //  PRIVATE HELPERS
    // ═════════════════════════════════════════════════════════════════════

    private function loadStudy(int $companyId, int $studyId): array
    {
        $company = DB::table('companies')->where('id', $companyId)->firstOrFail();
        $study   = DB::table('financial_studies')
            ->where('id', $studyId)
            ->where('company_id', $companyId)
            ->firstOrFail();

        return [$company, $study];
    }

    private function buildStudyMonths(object $study): array
    {
        $months = [];
        if (!$study->study_start_date) return $months;
        $durationYears = (int) ($study->duration_years ?? 3);
        $totalMonths   = $durationYears * 12;
        $current       = Carbon::parse($study->study_start_date)->startOfMonth();
        for ($i = 0; $i < $totalMonths; $i++) {
            $months[] = $current->format('Y-m');
            $current->addMonth();
        }
        return $months;
    }

    private function studyPayload(object $study, bool $minimal = false): array
    {
        $payload = [
            'id'             => $study->id,
            'name'           => $study->name,
            'study_currency' => $study->study_currency,
            'duration_years' => (int) $study->duration_years,
        ];

        if (!$minimal) {
            $payload['study_type']         = $study->study_type     ?? 'annual';
            $payload['start_date']         = $study->study_start_date;
            $payload['corporate_tax_rate'] = (float) ($study->corporate_tax_rate ?? 22.5);
        }

        return $payload;
    }

    private function computeKpis(array $monthly, object $study): array
    {
        $totalRevenue   = array_sum(array_column($monthly, 'total_revenue'));
        $totalNetProfit = 0;
        $totalFunding   = array_sum(array_column($monthly, 'bank_funding_cost'))
                        + array_sum(array_column($monthly, 'oda_funding_cost'));
        $totalECL       = array_sum(array_column($monthly, 'ecl_provision'));
        $totalOpex      = array_sum(array_column($monthly, 'total_opex'));
        $totalGross     = array_sum(array_column($monthly, 'gross_profit'));
        $totalEbitda    = array_sum(array_column($monthly, 'ebitda'));
        $totalTax       = array_sum(array_column($monthly, 'income_tax'));
        $totalDep       = array_sum(array_column($monthly, 'total_depreciation'));

        foreach ($monthly as $row) {
            $totalNetProfit += ($row['net_profit'] ?? 0);
        }

        $lastMonth     = end($monthly);
        $peakPortfolio = max(array_column($monthly, 'outstanding_portfolio'));

        return [
            'total_revenue'      => round($totalRevenue),
            'total_net_profit'   => round($totalNetProfit),
            'total_funding_cost' => round($totalFunding),
            'total_ecl'          => round($totalECL),
            'total_gross_profit' => round($totalGross),
            'total_ebitda'       => round($totalEbitda),
            'total_depreciation' => round($totalDep),
            'total_tax'          => round($totalTax),
            'peak_portfolio'     => round($peakPortfolio),
            'gross_margin_pct'   => $totalRevenue > 0 ? round($totalGross    / $totalRevenue * 100, 1) : 0,
            'ebitda_margin_pct'  => $totalRevenue > 0 ? round($totalEbitda   / $totalRevenue * 100, 1) : 0,
            'net_margin_pct'     => $totalRevenue > 0 ? round($totalNetProfit / $totalRevenue * 100, 1) : 0,
            'roe'                => ($lastMonth['bs_total_equity'] ?? 0) > 0
                ? round($totalNetProfit / $lastMonth['bs_total_equity'] * 100, 1) : 0,
            'roa'                => ($lastMonth['bs_total_assets'] ?? 0) > 0
                ? round($totalNetProfit / $lastMonth['bs_total_assets'] * 100, 1) : 0,
        ];
    }

    private function loadActuals(int $studyId): array
    {
        $rows   = DB::table('study_actual_results')
            ->where('study_id', $studyId)
            ->get(['month', 'line_key', 'actual_value', 'notes']);
        $result = [];
        foreach ($rows as $row) {
            $result[$row->month][$row->line_key] = [
                'value' => (float) $row->actual_value,
                'notes' => $row->notes,
            ];
        }
        return $result;
    }

    private function loadVarianceNotes(int $studyId): array
    {
        $rows   = DB::table('study_variance_notes')
            ->where('study_id', $studyId)
            ->get(['month', 'line_key', 'variance_comment', 'action_to_take', 'priority']);
        $result = [];
        foreach ($rows as $row) {
            $result[$row->month][$row->line_key] = [
                'variance_comment' => $row->variance_comment,
                'action_to_take'   => $row->action_to_take,
                'priority'         => $row->priority,
            ];
        }
        return $result;
    }

    /**
     * Load extra equity injections from the study JSON column.
     * Returns: { "YYYY-MM": amount, ... }
     */
    private function loadExtraEquityInjections(object $study): array
    {
        return $this->decodeJson($study->extra_equity_injections ?? null, []);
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