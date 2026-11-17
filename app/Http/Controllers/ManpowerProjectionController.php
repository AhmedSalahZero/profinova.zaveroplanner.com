<?php

namespace App\Http\Controllers;

use App\Support\StudyPeriod;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Carbon\Carbon;
use App\Services\StudySectionStatus;
use App\Support\SalaryGrossUp;
use App\Support\OperationStart;
use App\Services\FinancialResults\ManpowerHeadcount;

class ManpowerProjectionController extends Controller
{
    // ─────────────────────────────────────────────────────────────────────
    //  INDEX — render the Manpower Projection page
    // ─────────────────────────────────────────────────────────────────────
    public function index($companyId, $studyId)
    {
        $company = DB::table('companies')->where('id', $companyId)->firstOrFail();
        $study   = DB::table('financial_studies')
            ->where('id', $studyId)
            ->where('company_id', $companyId)
            ->firstOrFail();

        // General assumptions — for salary_tax_rate and social_insurance_rate defaults
        $ga = json_decode($study->general_assumptions ?? '{}', true) ?? [];
        $defaultTaxRate = (float) ($ga['salary_tax_rate'] ?? 0);
        $defaultSocInsRate = (float) ($ga['social_insurance_rate'] ?? 0);

        // ── Company Settings: departments + titles (non-branch only) ──────
        $departments = DB::table('manpower_departments')
            ->where('company_id', $companyId)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        $deptTitles = DB::table('manpower_titles')
            ->where('company_id', $companyId)
            ->where('is_branch_title', false)   // ← Only HQ / department titles
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->groupBy('manpower_department_id');

        // Build dept+titles structure for the Vue
        $departmentData = $departments->map(function ($dept) use ($deptTitles, $defaultTaxRate, $defaultSocInsRate) {
            $titles = $deptTitles->get($dept->id, collect())->map(function ($t) use ($defaultTaxRate, $defaultSocInsRate) {
                return [
                    'title_id'   => $t->id,
                    'title_name' => $t->title_name,
                    'dept_id'    => $t->manpower_department_id,
                    // defaults — will be overridden by saved rows
                    'default_tax_rate'    => $defaultTaxRate,
                    'default_soc_ins_rate'=> $defaultSocInsRate,
                ];
            })->values()->toArray();

            return [
                'id'            => $dept->id,
                'name'          => $dept->department_name,
                'cost_center'   => $dept->cost_center ?? '',
                'titles'        => $titles,
            ];
        })->values()->toArray();

        // ── Saved projection rows for this study ──────────────────────────
        $savedRows = DB::table('manpower_projection_rows')
            ->where('study_id', $studyId)
            ->orderBy('row_order')
            ->orderBy('id')
            ->get()
            ->map(function ($r) {
                return [
                    'id'                  => $r->id,
                    'manpower_title_id'   => $r->manpower_title_id,
                    'manpower_dept_id'    => $r->manpower_department_id,
                    'title_name'          => $r->title_name,
                    'department_name'     => $r->department_name,
                    'net_salary'          => (float) $r->net_salary,
                    'salary_taxes_pct'    => (float) $r->salary_taxes_pct,
                    'social_insurance_pct'=> (float) $r->social_insurance_pct,
                    'annual_increase_pct' => (float) $r->annual_increase_pct,
                    'y1_count'            => json_decode($r->y1_count ?? '[]', true) ?? [],
                    'y2_count'            => json_decode($r->y2_count ?? '[]', true) ?? [],
                    'annual_count'        => json_decode($r->annual_count ?? '[]', true) ?? [],
                    'existing_count'      => $r->existing_count === null ? null : (int) $r->existing_count,
                ];
            })->toArray();

        // ── Saved results ─────────────────────────────────────────────────
        $savedResults = DB::table('manpower_projection_results')
            ->where('study_id', $studyId)
            ->orderBy('month_index')
            ->get()
            ->map(function ($r) {
                return [
                    'month'                  => $r->month,
                    'month_index'            => $r->month_index,
                    'gross_salary_cost'      => (float) $r->gross_salary_cost,
                    'net_salary_cost'        => (float) $r->net_salary_cost,
                    'salary_taxes_expense'   => (float) $r->salary_taxes_expense,
                    'social_ins_expense'     => (float) $r->social_ins_expense,
                    'salary_taxes_payable'   => (float) $r->salary_taxes_payable,
                    'social_ins_payable'     => (float) $r->social_ins_payable,
                    'department_breakdown'   => json_decode($r->department_breakdown ?? '{}', true) ?? [],
                ];
            })->toArray();

        $products = json_decode($study->products ?? '[]', true) ?? [];
        $writeups = json_decode($study->writeups ?? '{}', true) ?? [];

        return Inertia::render('FinancialStudies/ManpowerProjection', [
            'company'           => ['id' => $company->id, 'name' => $company->name],
            'study'             => [
                'id'             => $study->id,
                'operation_start_index' => OperationStart::index($study),   // the page locks the months before it (round 2)
                'total_months' => StudyPeriod::months($study),   // to December of the last year (round 3, as Vero)
                'name'           => $study->name,
                'duration_years' => (int) $study->duration_years,
                'study_currency' => $study->study_currency,
                'start_date'     => $study->study_start_date
                    ? substr($study->study_start_date, 0, 7) : '',
            ],
            'departmentData'     => $departmentData,
            'savedRows'          => $savedRows,
            'savedResults'       => $savedResults,
            'defaultTaxRate'     => $defaultTaxRate,
            'defaultSocInsRate'  => $defaultSocInsRate,
            'revenueStreams'     => $products,
            'sectionStatuses'   => StudySectionStatus::forStudy((int) $studyId),
            'writeupText'       => $writeups['manpower'] ?? '',
        ]);
    }

    // ─────────────────────────────────────────────────────────────────────
    //  SAVE — persist projection rows
    // ─────────────────────────────────────────────────────────────────────
    public function save(Request $request, $companyId, $studyId)
    {
        $study = DB::table('financial_studies')
            ->where('id', $studyId)
            ->where('company_id', $companyId)
            ->firstOrFail();

        $rows = $request->input('rows', []);

        // The gross salary is net ÷ (1 − tax − social insurance), so the two rates must leave something to divide by.
        foreach ($rows as $row) {
            if ($message = SalaryGrossUp::invalidRatesMessage($row['salary_taxes_pct'] ?? 0, $row['social_insurance_pct'] ?? 0, $row['title_name'] ?? '')) {
                return response()->json(['success' => false, 'message' => $message], 422);
            }
        }

        // The staff already employed at the start are part of the first month's headcount (phase 6)
        foreach ($rows as $row) {
            $existing = $row['existing_count'] ?? null;
            if ($existing === null || $existing === '') {
                continue;
            }
            if (! is_numeric($existing) || (int) $existing < 0 || (int) $existing != $existing || (int) $existing > (int) (($row['y1_count'] ?? [])[0] ?? 0)) {
                return response()->json(['success' => false, 'message' => sprintf(
                    '%s: the staff already employed at the start must be a whole number from 0 to the first month\'s headcount.', $row['title_name'] ?? 'A title')], 422);
            }
        }

        // Nobody is hired and nobody leaves before the operation start (round 2, as Vero's manpower page, which shows the
        // operation months only): those months keep the first month's headcount, and they all count as employed at the
        // start. The page locks those months; this is the server's check.
        if ($message = $this->headcountBeforeOperationMessage($study, $rows)) {
            return response()->json(['success' => false, 'message' => $message], 422);
        }

        // Delete existing rows and re-insert (clean replace)
        DB::table('manpower_projection_rows')
            ->where('study_id', $studyId)
            ->delete();

        foreach ($rows as $i => $row) {
            DB::table('manpower_projection_rows')->insert([
                'study_id'               => $studyId,
                'company_id'             => $companyId,
                'manpower_title_id'      => $row['manpower_title_id'] ?? null,
                'title_name'             => $row['title_name'] ?? '',
                'department_name'        => $row['department_name'] ?? '',
                'manpower_department_id' => $row['manpower_dept_id'] ?? null,
                'net_salary'             => (float) ($row['net_salary'] ?? 0),
                'salary_taxes_pct'       => (float) ($row['salary_taxes_pct'] ?? 0),
                'social_insurance_pct'   => (float) ($row['social_insurance_pct'] ?? 0),
                'annual_increase_pct'    => (float) ($row['annual_increase_pct'] ?? 0),
                'y1_count'               => json_encode($row['y1_count'] ?? []),
                'y2_count'               => json_encode($row['y2_count'] ?? []),
                'annual_count'           => json_encode($row['annual_count'] ?? []),
                'existing_count'         => ($row['existing_count'] ?? null) === null || $row['existing_count'] === '' ? null : (int) $row['existing_count'],
                'row_order'              => $i,
                'created_at'             => now(),
                'updated_at'             => now(),
            ]);
        }

        // Mark section as saved (not yet calculated)
        StudySectionStatus::markSaved($studyId, 'manpower');

        return response()->json(['success' => true]);
    }

    /**
     * Before the operation start every month must keep the first month's headcount, and the staff employed at the start
     * (when entered) must be that whole headcount. Example: operation from September 2026 and 5 managers in January →
     * February to August must be 5 and "employed at start" 5; a sixth manager is hired from September at the earliest.
     */
    private function headcountBeforeOperationMessage(object $study, array $rows): ?string
    {
        $operationStart = OperationStart::index($study);
        if ($operationStart === 0) {
            return null;
        }
        $start = OperationStart::label($study, $operationStart);
        foreach ($rows as $row) {
            $title = $row['title_name'] ?? 'A title';
            $y1 = (array) ($row['y1_count'] ?? []);
            $y2 = (array) ($row['y2_count'] ?? []);
            $annual = (array) ($row['annual_count'] ?? []);
            $first = (int) ($y1[0] ?? 0);
            for ($mi = 1; $mi < $operationStart; $mi++) {
                $yearIndex = intdiv($mi, 12);
                // a year-3+ headcount covers its whole year: it is only checked when that year ends before the operation start
                if ($yearIndex >= 2 && ($yearIndex + 1) * 12 > $operationStart) {
                    break;
                }
                if (ManpowerHeadcount::countAt($y1, $y2, $annual, $mi) !== $first) {
                    return sprintf('%s: the operation starts in %s, so nobody is hired or leaves before it; the headcount of %s must be %d, as in the first month.',
                        $title, $start, OperationStart::label($study, $mi), $first);
                }
            }
            $existing = $row['existing_count'] ?? null;
            if ($existing !== null && $existing !== '' && (int) $existing !== $first) {
                return sprintf('%s: the operation starts in %s, so nobody is hired before it; the staff employed at the start must be the whole first month (%d).',
                    $title, $start, $first);
            }
        }

        return null;
    }

    // ─────────────────────────────────────────────────────────────────────
    //  CALCULATE — build monthly cost schedule + payable accruals
    // ─────────────────────────────────────────────────────────────────────
    public function calculate(Request $request, $companyId, $studyId)
    {
        $study = DB::table('financial_studies')
            ->where('id', $studyId)
            ->where('company_id', $companyId)
            ->firstOrFail();

        $rows = DB::table('manpower_projection_rows')
            ->where('study_id', $studyId)
            ->orderBy('row_order')
            ->orderBy('id')
            ->get();

        if ($rows->isEmpty()) {
            return response()->json(['success' => false, 'message' => 'No rows to calculate.'], 422);
        }
        foreach ($rows as $row) {
            if ($message = SalaryGrossUp::invalidRatesMessage($row->salary_taxes_pct, $row->social_insurance_pct, $row->title_name ?? '')) {
                return response()->json(['success' => false, 'message' => $message], 422);
            }
        }

        // ── Study timeline ────────────────────────────────────────────────
        $durationYears = (int) $study->duration_years;
        $totalMonths   = StudyPeriod::months($study);   // to December of the last year (round 3, as Vero)
        $startDate     = Carbon::parse($study->study_start_date)->startOfMonth();
        $operationStart = OperationStart::index($study);

        // ── Build flat monthly schedule per row ───────────────────────────
        // For each row, expand headcount to a flat $totalMonths array
        // Apply annual salary increase at the start of each new year

        $monthlyGross    = array_fill(0, $totalMonths, 0.0);
        $monthlyNet      = array_fill(0, $totalMonths, 0.0);
        $monthlyTaxExp   = array_fill(0, $totalMonths, 0.0);
        $monthlySocExp   = array_fill(0, $totalMonths, 0.0);
        $deptBreakdown   = []; // dept_name => [gross[], net[], taxes[], soc_ins[]]

        foreach ($rows as $row) {
            $netSalary      = (float) $row->net_salary;
            $taxPct         = (float) $row->salary_taxes_pct / 100;
            $socInsPct      = (float) $row->social_insurance_pct / 100;
            $annualIncrPct  = (float) $row->annual_increase_pct / 100;
            $grossMultiplier = SalaryGrossUp::multiplier((float) $row->salary_taxes_pct, (float) $row->social_insurance_pct);
            $y1Count        = json_decode($row->y1_count  ?? '[]', true) ?? [];
            $y2Count        = json_decode($row->y2_count  ?? '[]', true) ?? [];
            $annualCount    = json_decode($row->annual_count ?? '[]', true) ?? [];
            $deptName       = $row->department_name;

            // Ensure dept breakdown array exists
            if (!isset($deptBreakdown[$deptName])) {
                $deptBreakdown[$deptName] = [
                    'gross'    => array_fill(0, $totalMonths, 0.0),
                    'net'      => array_fill(0, $totalMonths, 0.0),
                    'taxes'    => array_fill(0, $totalMonths, 0.0),
                    'soc_ins'  => array_fill(0, $totalMonths, 0.0),
                ];
            }

            for ($m = 0; $m < $totalMonths; $m++) {
                $yearIndex = (int) floor($m / 12); // 0-based year

                // Headcount for this month (before the operation start, the staff at the start: ManpowerHeadcount::countAt)
                $count = ManpowerHeadcount::countAt($y1Count, $y2Count, $annualCount, $m, $operationStart);

                if ($count <= 0) continue;

                // Apply annual salary increase: salary grows at end of each full year
                // Year 0: base salary, Year 1: × (1 + increase), Year 2: × (1 + increase)^2, etc.
                $salaryThisYear = $netSalary * pow(1 + $annualIncrPct, $yearIndex);

                // Gross-up (SalaryGrossUp): tax and social insurance are deducted from the gross, the employee gets the net.
                $netCost    = $salaryThisYear * $count;
                $grossCost  = $netCost * $grossMultiplier;
                $taxCost    = $grossCost * $taxPct;
                $socInsCost = $grossCost * $socInsPct;

                $monthlyGross[$m]  += $grossCost;
                $monthlyNet[$m]    += $netCost;
                $monthlyTaxExp[$m] += $taxCost;
                $monthlySocExp[$m] += $socInsCost;

                $deptBreakdown[$deptName]['gross'][$m]   += $grossCost;
                $deptBreakdown[$deptName]['net'][$m]     += $netCost;
                $deptBreakdown[$deptName]['taxes'][$m]   += $taxCost;
                $deptBreakdown[$deptName]['soc_ins'][$m] += $socInsCost;
            }
        }

        // ── Write results ─────────────────────────────────────────────────
        DB::table('manpower_projection_results')
            ->where('study_id', $studyId)
            ->delete();

        $results = [];
        for ($m = 0; $m < $totalMonths; $m++) {
            $monthDate = $startDate->copy()->addMonths($m);

            // Salary taxes payable (B/S):
            //   This month's tax charge is PAID next month → payable balance = this month's tax expense
            //   (The prior month's payable gets cleared when paid — we track the end-of-month B/S balance)
            $taxesPayable = $monthlyTaxExp[$m];
            $socInsPayable= $monthlySocExp[$m];

            // Dept breakdown — convert arrays to monthly sums for this month
            $deptMonth = [];
            foreach ($deptBreakdown as $dName => $cols) {
                $deptMonth[$dName] = [
                    'gross'   => round($cols['gross'][$m], 2),
                    'net'     => round($cols['net'][$m], 2),
                    'taxes'   => round($cols['taxes'][$m], 2),
                    'soc_ins' => round($cols['soc_ins'][$m], 2),
                ];
            }

            $results[] = [
                'study_id'               => $studyId,
                'month'                  => $monthDate->format('Y-m-d'),
                'month_index'            => $m + 1,
                'gross_salary_cost'      => round($monthlyGross[$m], 2),
                'net_salary_cost'        => round($monthlyNet[$m], 2),
                'salary_taxes_expense'   => round($monthlyTaxExp[$m], 2),
                'social_ins_expense'     => round($monthlySocExp[$m], 2),
                'salary_taxes_payable'   => round($taxesPayable, 2),
                'social_ins_payable'     => round($socInsPayable, 2),
                'department_breakdown'   => json_encode($deptMonth),
                'created_at'             => now(),
                'updated_at'             => now(),
            ];
        }

        DB::table('manpower_projection_results')->insert($results);

        // Mark section as calculated
        StudySectionStatus::markCalculated($studyId, 'manpower');

        // Return results for immediate display
        $returnResults = array_map(function ($r) {
            return [
                'month'                  => substr($r['month'], 0, 7),
                'month_index'            => $r['month_index'],
                'gross_salary_cost'      => $r['gross_salary_cost'],
                'net_salary_cost'        => $r['net_salary_cost'],
                'salary_taxes_expense'   => $r['salary_taxes_expense'],
                'social_ins_expense'     => $r['social_ins_expense'],
                'salary_taxes_payable'   => $r['salary_taxes_payable'],
                'social_ins_payable'     => $r['social_ins_payable'],
                'department_breakdown'   => json_decode($r['department_breakdown'], true) ?? [],
            ];
        }, $results);

        return response()->json([
            'success' => true,
            'results' => $returnResults,
        ]);
    }
}