<?php

namespace App\Http\Controllers;

use App\Support\StudyPeriod;
use App\Services\FinancialStudies\GeneralAssumptionsTimeline;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use App\Services\StudySectionStatus;
use App\Models\ExpenseCategory;
use App\Models\LeasingProduct;
use App\Models\ConsumerFinanceProduct;
use App\Models\MicrofinanceProduct;
use App\Support\SalaryGrossUp;

class FinancialStudyController extends Controller
{
    // ─────────────────────────────────────────────
    //  INDEX  — list all studies for a company
    // ─────────────────────────────────────────────
    public function index($companyId)
    {
        $company = DB::table('companies')->where('id', $companyId)->firstOrFail();

        $studies = DB::table('financial_studies as fs')
            ->where('fs.company_id', $companyId)
            ->leftJoin('users as cu', 'cu.id', '=', 'fs.created_by')
            ->leftJoin('users as uu', 'uu.id', '=', 'fs.updated_by')
            ->orderByDesc('fs.created_at')
            ->select('fs.*', 'cu.name as created_by_name', 'uu.name as updated_by_name')
            ->get()
            ->map(function ($s) {
                // Decode revenue_streams from products JSON column
                $revenueStreams = json_decode($s->products ?? '[]', true) ?? [];
                return [
                    'id'                 => $s->id,
                    'name'               => $s->name,
                    'study_type'         => $s->study_type ?? 'annual',
                    'study_currency'     => $s->study_currency,
                    'study_start_date'   => $s->study_start_date,
                    'study_end_date'     => $s->study_end_date,
                    'duration_years'     => $s->duration_years,
                    'revenue_streams'    => $revenueStreams,
                    'created_at'         => $s->created_at,
                    'updated_at'         => $s->updated_at,
                    'created_by_name'    => $s->created_by_name,
                    'updated_by_name'    => $s->updated_by_name,
                    'has_projection'     => !empty($s->projections)       && $s->projections       !== '{}' && $s->projections       !== '[]',
                    'has_manpower'       => !empty($s->manpower_data)     && $s->manpower_data     !== '[]',
                    'has_expenses'       => !empty($s->expenses_data)     && $s->expenses_data     !== '[]',
                    'has_fixed_assets'   => !empty($s->fixed_assets_data) && $s->fixed_assets_data !== '[]',
                    'has_opening_balance'=> !empty($s->opening_balance)   && $s->opening_balance   !== 'null',
                    'has_results'        => DB::table('leasing_projection_results')->where('study_id', $s->id)->exists()
                                         || DB::table('ijara_projection_results')->where('study_id', $s->id)->exists()
                                         || DB::table('direct_factoring_projection_results')->where('study_id', $s->id)->exists()
                                         || DB::table('reverse_factoring_projection_results')->where('study_id', $s->id)->exists()
                                         || DB::table('portfolio_mortgage_projection_results')->where('study_id', $s->id)->exists()
                                         || DB::table('consumer_finance_projection_results')->where('study_id', $s->id)->exists()
                                         || DB::table('sukuk_projection_results')->where('study_id', $s->id)->exists()
                                         || DB::table('microfinance_projection_results')->where('study_id', $s->id)->exists()
                                         || DB::table('manpower_projection_results')->where('study_id', $s->id)->exists(),
                    'is_dashboard_study' => (bool) ($s->is_dashboard_study ?? false),
                ];
            });

        // ── Readiness check ───────────────────────────────────────────────────
        $productTypes = json_decode($company->product_types ?? '[]', true) ?? [];

        $readiness = [
            // General — required for ALL studies
            'has_manpower'     => DB::table('manpower_departments')->where('company_id', $companyId)->exists(),
            'has_expenses'     => DB::table('expense_categories')->where('company_id', $companyId)->exists(),
            'has_fixed_assets' => DB::table('fixed_asset_settings')->where('company_id', $companyId)->exists(),

            // Microfinance — only relevant if company has micro_finance product type
            'has_microfinance'   => in_array('micro_finance', $productTypes),
            'has_micro_products' => DB::table('microfinance_products')->where('company_id', $companyId)->exists(),
            'has_micro_branches' => DB::table('company_branches')->where('company_id', $companyId)->exists(),

            // Consumer Finance — only relevant if company has consumer_finance product type
            'has_consumer_finance'  => in_array('consumer_finance', $productTypes),
            'has_consumer_products' => DB::table('consumer_finance_products')->where('company_id', $companyId)->exists(),
        ];

        return Inertia::render('FinancialStudies/Index', [
            'company' => [
                'id'   => $company->id,
                'name' => $company->name,
            ],
            'studies'   => $studies,
            'readiness' => $readiness,
        ]);
    }

    // ─────────────────────────────────────────────
    //  CREATE  — show blank form
    // ─────────────────────────────────────────────
  
    public function create(Request $request, $companyId)
{
    $company = DB::table('companies')->where('id', $companyId)->firstOrFail();

    // Accept ?type=annual or ?type=multiyear from the Index modal
    $studyType = in_array($request->query('type'), ['annual', 'multiyear'])
        ? $request->query('type')
        : 'annual';

    // Load ALL branches for this company — Vue will filter by start_date in the browser
    $branches = DB::table('company_branches')
        ->where('company_id', $companyId)
        ->orderBy('branch_name')
        ->get(['id', 'branch_name', 'start_date'])
        ->map(fn($b) => [
            'id'         => $b->id,
            'name'       => $b->branch_name,
            'start_date' => $b->start_date,
        ])
        ->values()
        ->toArray();

    return Inertia::render('FinancialStudies/Create', [
        'company'    => ['id' => $company->id, 'name' => $company->name],
        'study'      => null,
        'study_type' => $studyType,
        'branches'   => $branches,
        'currencies' => $this->currencies(),
    ]);
}

    // ─────────────────────────────────────────────
    //  STORE  — save new study (Step 1 only)
    // ─────────────────────────────────────────────
    public function store(Request $request, $companyId)
{
    $durationYears = (int) $request->duration_years;

    $rules = [
        'name'                   => 'required|string|max:255',
        'study_currency'         => 'required|string|in:EGP,USD,EUR,GBP,SAR,AED',
        'start_date'             => 'required|string',
        'duration_years'         => 'required|integer|min:1|max:20',
        'corporate_tax_rate'     => 'required|numeric|min:0|max:100',
        'salary_tax_rate'        => 'required|numeric|min:0|max:100',
        'social_insurance_rate'  => 'required|numeric|min:0|max:100',
        'revenue_streams'        => 'required|array|min:1',
        'revenue_streams.*'      => 'string|in:leasing,direct_factoring,reverse_factoring,ijara_mortgage,portfolio_mortgage,consumer_finance,sukuk,securitization,micro_finance',
        'intro_paragraph'        => 'nullable|string',
        'micro_mode'             => 'nullable|string|in:all_branches,by_branch,by_category',
        'micro_branches'         => 'nullable|array',
        'micro_branches.*'       => 'integer',
    ];

    // Valuation fields — only required when duration > 2 years
    if ($durationYears > 2) {
        $rules['revenues_multiplier']        = 'required|numeric|min:0';
        $rules['revenues_multiplier_weight'] = 'required|numeric|min:0|max:100';
        $rules['ebitda_multiplier']          = 'required|numeric|min:0';
        $rules['ebitda_multiplier_weight']   = 'required|numeric|min:0|max:100';
        $rules['equity_multiplier']          = 'required|numeric|min:0';
        $rules['equity_multiplier_weight']   = 'required|numeric|min:0|max:100';
        $rules['cost_of_equity_pct']         = 'required|numeric|min:0|max:100';
        $rules['perpetual_growth_rate_pct']  = 'required|numeric|min:0|max:20';
    }

    $request->validate($rules);

    // The gross salary is net ÷ (1 − salary tax − social insurance) (SalaryGrossUp): the two must stay below 100%.
    if ($salaryRatesMessage = SalaryGrossUp::invalidRatesMessage($request->salary_tax_rate, $request->social_insurance_rate)) {
        return back()->withErrors(['social_insurance_rate' => $salaryRatesMessage])->withInput();
    }

    // Validate weights sum to 100 (only when duration > 2)
    if ($durationYears > 2) {
        $totalWeight = (float)$request->revenues_multiplier_weight
                     + (float)$request->ebitda_multiplier_weight
                     + (float)$request->equity_multiplier_weight;
        if (abs($totalWeight - 100) > 0.01) {
            return back()->withErrors([
                'revenues_multiplier_weight' => 'The three multiplier weights must sum to 100%.',
                'ebitda_multiplier_weight'   => 'The three multiplier weights must sum to 100%.',
                'equity_multiplier_weight'   => 'The three multiplier weights must sum to 100%.',
            ])->withInput();
        }
    }

    // Validate micro_branches required when mode = by_branch and micro_finance selected
    if (
        in_array('micro_finance', $request->revenue_streams ?? []) &&
        $request->micro_mode === 'by_branch' &&
        empty($request->micro_branches)
    ) {
        return back()->withErrors([
            'micro_branches' => 'Please select at least one branch for the By Branch projection mode.',
        ])->withInput();
    }

    // Parse start date "YYYY-MM" → first day of month
    [$year, $month] = explode('-', $request->start_date);
    $startDate = "{$year}-{$month}-01";

    // Calculate end date (last day of final month)
    $endDate = StudyPeriod::endDateFor($startDate, $durationYears);   // December of the last year (round 3, as Vero)

    [$operationStart, $operationError] = $this->operationStart($request, $startDate, $endDate);
    if ($operationError) {
        return back()->withErrors(['operation_start_date' => $operationError])->withInput();
    }

    // Build general_assumptions JSON
    $assumptions = [
        'intro_paragraph'            => \App\Support\SafeHtml::clean($request->intro_paragraph),
        'salary_tax_rate'            => (float) $request->salary_tax_rate,
        'social_insurance_rate'      => (float) $request->social_insurance_rate,
        'micro_mode'                 => $request->micro_mode ?? 'all_branches',
        'micro_branches'             => $request->micro_branches ?? [],
    ];

    if ($durationYears > 2) {
        $assumptions['revenues_multiplier']        = (float) $request->revenues_multiplier;
        $assumptions['revenues_multiplier_weight'] = (float) $request->revenues_multiplier_weight;
        $assumptions['ebitda_multiplier']          = (float) $request->ebitda_multiplier;
        $assumptions['ebitda_multiplier_weight']   = (float) $request->ebitda_multiplier_weight;
        $assumptions['equity_multiplier']          = (float) $request->equity_multiplier;
        $assumptions['equity_multiplier_weight']   = (float) $request->equity_multiplier_weight;
        $assumptions['cost_of_equity_pct']         = (float) $request->cost_of_equity_pct;
        // Also store in JSON so Financial Results reads consistently from one place
        $assumptions['perpetual_growth_rate_pct']  = (float) $request->perpetual_growth_rate_pct;
    }

    $id = DB::table('financial_studies')->insertGetId([
        'company_id'                     => $companyId,
        'name'                           => $request->name,
        'study_type'                     => $request->study_type ?? 'annual',
        'study_currency'                 => $request->study_currency,
        'study_start_date'               => $startDate,
        'study_end_date'                 => $endDate,
        'operation_start_date'           => $operationStart,
        'duration_years'                 => $durationYears,
        'corporate_tax_rate'             => $request->corporate_tax_rate,
        'perpetual_growth_rate_pct'      => $durationYears > 2 ? $request->perpetual_growth_rate_pct : null,
        'required_investment_return_pct' => $durationYears > 2 ? $request->cost_of_equity_pct : null,
        'general_assumptions'            => json_encode($assumptions),
        'products'                       => json_encode($request->revenue_streams),
        'projections'                    => null,
        'created_by'                     => auth()->id(),
        'updated_by'                     => auth()->id(),
        'created_at'                     => now(),
        'updated_at'                     => now(),
    ]);

    if ($request->submit_button === 'next') {
        return redirect()
            ->route('company.financial-studies.general-assumptions', ['company' => $companyId, 'study' => $id])
            ->with('success', 'Study created! Now configure the general assumptions.');
    }

    return redirect()
        ->route('company.financial-studies.index', ['company' => $companyId])
        ->with('success', "Study \"{$request->name}\" saved successfully.");
}

    // ─────────────────────────────────────────────
    //  EDIT  — show form with existing data
    // ─────────────────────────────────────────────
    public function edit($companyId, $studyId)
{
    $company = DB::table('companies')->where('id', $companyId)->firstOrFail();
    $study   = DB::table('financial_studies')
        ->where('id', $studyId)
        ->where('company_id', $companyId)
        ->firstOrFail();

    $branches = DB::table('company_branches')
        ->where('company_id', $companyId)
        ->orderBy('branch_name')
        ->get(['id', 'branch_name', 'start_date'])
        ->map(fn($b) => [
            'id'         => $b->id,
            'name'       => $b->branch_name,   // normalise to 'name' for Vue
            'start_date' => $b->start_date,
        ])
        ->values()
        ->toArray();

    return Inertia::render('FinancialStudies/Create', [
        'company'    => ['id' => $company->id, 'name' => $company->name],
        'study'      => [
            'id'                           => $study->id,
            'name'                         => $study->name,
            'study_type'                   => $study->study_type ?? 'annual',   // ← FIX: was missing, caused duration to always show as 1 year
            'study_currency'               => $study->study_currency,
            'study_start_date'             => $study->study_start_date,
            'operation_start_date'         => $study->operation_start_date,
            'duration_years'               => $study->duration_years,
            'corporate_tax_rate'           => $study->corporate_tax_rate,
            'perpetual_growth_rate_pct'    => $study->perpetual_growth_rate_pct,
            'general_assumptions'          => $study->general_assumptions,
            'products'                     => $study->products, // stores revenue_streams array as JSON
        ],
        'branches'        => $branches,
        'currencies'      => $this->currencies(),
        'sectionStatuses' => StudySectionStatus::forStudy((int) $studyId),
        'revenueStreams'   => json_decode($study->products ?? '[]', true) ?? [],
    ]);
}



    /**
     * The month the business starts operating (phase 6, as Vero's study): "YYYY-MM" inside the study, saved as the
     * first of the month; empty = the study start (null). Before it there is no minimum cash to hold (no overdraft is
     * drawn for it) and an asset bought before it depreciates from it.
     *
     * @return array{0: ?string, 1: ?string} [the date to save, or an error message]
     */
    private function operationStart(Request $request, string $startDate, string $endDate): array
    {
        $value = trim((string) $request->input('operation_start_date', ''));
        if ($value === '') {
            return [null, null];
        }
        if (! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $value)) {
            return [null, 'The operation start must be a month (YYYY-MM).'];
        }
        $date = "{$value}-01";
        if ($date < $startDate || $date > $endDate) {
            return [null, 'The operation start must be a month of the study.'];
        }

        return [$date === $startDate ? null : $date, null];
    }

    // ─────────────────────────────────────────────
    //  UPDATE
    // ─────────────────────────────────────────────
    public function update(Request $request, $companyId, $studyId)
{
    // Same logic as store — re-validate and update the row
    $durationYears = (int) $request->duration_years;

    $rules = [
        'name'                   => 'required|string|max:255',
        'study_currency'         => 'required|string|in:EGP,USD,EUR,GBP,SAR,AED',
        'start_date'             => 'required|string',
        'duration_years'         => 'required|integer|min:1|max:20',
        'corporate_tax_rate'     => 'required|numeric|min:0|max:100',
        'salary_tax_rate'        => 'required|numeric|min:0|max:100',
        'social_insurance_rate'  => 'required|numeric|min:0|max:100',
        'revenue_streams'        => 'required|array|min:1',
        'revenue_streams.*'      => 'string|in:leasing,direct_factoring,reverse_factoring,ijara_mortgage,portfolio_mortgage,consumer_finance,sukuk,securitization,micro_finance',
        'intro_paragraph'        => 'nullable|string',
        'micro_mode'             => 'nullable|string|in:all_branches,by_branch,by_category',
        'micro_branches'         => 'nullable|array',
        'micro_branches.*'       => 'integer',
    ];

    if ($durationYears > 2) {
        $rules['revenues_multiplier']        = 'required|numeric|min:0';
        $rules['revenues_multiplier_weight'] = 'required|numeric|min:0|max:100';
        $rules['ebitda_multiplier']          = 'required|numeric|min:0';
        $rules['ebitda_multiplier_weight']   = 'required|numeric|min:0|max:100';
        $rules['equity_multiplier']          = 'required|numeric|min:0';
        $rules['equity_multiplier_weight']   = 'required|numeric|min:0|max:100';
        $rules['cost_of_equity_pct']         = 'required|numeric|min:0|max:100';
        $rules['perpetual_growth_rate_pct']  = 'required|numeric|min:0|max:20';
    }

    $request->validate($rules);

    // The gross salary is net ÷ (1 − salary tax − social insurance) (SalaryGrossUp): the two must stay below 100%.
    if ($salaryRatesMessage = SalaryGrossUp::invalidRatesMessage($request->salary_tax_rate, $request->social_insurance_rate)) {
        return back()->withErrors(['social_insurance_rate' => $salaryRatesMessage])->withInput();
    }

    if ($durationYears > 2) {
        $totalWeight = (float)$request->revenues_multiplier_weight
                     + (float)$request->ebitda_multiplier_weight
                     + (float)$request->equity_multiplier_weight;
        if (abs($totalWeight - 100) > 0.01) {
            return back()->withErrors([
                'revenues_multiplier_weight' => 'The three multiplier weights must sum to 100%.',
                'ebitda_multiplier_weight'   => 'The three multiplier weights must sum to 100%.',
                'equity_multiplier_weight'   => 'The three multiplier weights must sum to 100%.',
            ])->withInput();
        }
    }

    if (
        in_array('micro_finance', $request->revenue_streams ?? []) &&
        $request->micro_mode === 'by_branch' &&
        empty($request->micro_branches)
    ) {
        return back()->withErrors([
            'micro_branches' => 'Please select at least one branch for the By Branch projection mode.',
        ])->withInput();
    }

    [$year, $month] = explode('-', $request->start_date);
    $startDate = "{$year}-{$month}-01";
    $endDate   = StudyPeriod::endDateFor($startDate, $durationYears);   // December of the last year (round 3, as Vero)

    [$operationStart, $operationError] = $this->operationStart($request, $startDate, $endDate);
    if ($operationError) {
        return back()->withErrors(['operation_start_date' => $operationError])->withInput();
    }

    // Preserve reserve, CBE arrays, and all other keys saved by saveGeneralAssumptionsStep.
    // Using array_merge so editing the Study Setup form never wipes GA page data.
    $current = DB::table('financial_studies')->where('id', $studyId)->where('company_id', $companyId)
        ->first(['general_assumptions', 'study_start_date', 'duration_years']);
    $datesChanged = $current && (substr((string) $current->study_start_date, 0, 7) !== substr($startDate, 0, 7)
        || (int) $current->duration_years !== $durationYears);
    $existingGA = json_decode($current->general_assumptions ?? '{}', true) ?? [];
    // A new start date or duration: the market rates stay on their calendar months and every GA array fits the new
    // length (otherwise the GA page showed the standard values and the next Save replaced the saved ones).
    if ($current && $current->study_start_date) {
        $existingGA = GeneralAssumptionsTimeline::reshape($existingGA, $current->study_start_date, $startDate, $durationYears);
    }

    $assumptions = array_merge($existingGA, [
        'intro_paragraph'       => \App\Support\SafeHtml::clean($request->intro_paragraph),
        'salary_tax_rate'       => (float) $request->salary_tax_rate,
        'social_insurance_rate' => (float) $request->social_insurance_rate,
        'micro_mode'            => $request->micro_mode ?? 'all_branches',
        'micro_branches'        => $request->micro_branches ?? [],
    ]);

    if ($durationYears > 2) {
        // Write / overwrite all valuation multiplier keys
        $assumptions['revenues_multiplier']        = (float) $request->revenues_multiplier;
        $assumptions['revenues_multiplier_weight'] = (float) $request->revenues_multiplier_weight;
        $assumptions['ebitda_multiplier']          = (float) $request->ebitda_multiplier;
        $assumptions['ebitda_multiplier_weight']   = (float) $request->ebitda_multiplier_weight;
        $assumptions['equity_multiplier']          = (float) $request->equity_multiplier;
        $assumptions['equity_multiplier_weight']   = (float) $request->equity_multiplier_weight;
        $assumptions['cost_of_equity_pct']         = (float) $request->cost_of_equity_pct;
        $assumptions['perpetual_growth_rate_pct']  = (float) $request->perpetual_growth_rate_pct;
    } else {
        // Duration reduced to <= 2 years — purge stale multiplier keys that may have
        // survived via array_merge from the existing GA blob. Leaving them would cause
        // Financial Results to incorrectly attempt a valuation section.
        unset(
            $assumptions['revenues_multiplier'],
            $assumptions['revenues_multiplier_weight'],
            $assumptions['ebitda_multiplier'],
            $assumptions['ebitda_multiplier_weight'],
            $assumptions['equity_multiplier'],
            $assumptions['equity_multiplier_weight'],
            $assumptions['cost_of_equity_pct'],
            $assumptions['perpetual_growth_rate_pct']
        );
    }

    DB::table('financial_studies')
        ->where('id', $studyId)
        ->where('company_id', $companyId)
        ->update([
            'name'                           => $request->name,
            'study_currency'                 => $request->study_currency,
            'study_start_date'               => $startDate,
            'study_end_date'                 => $endDate,
            'operation_start_date'           => $operationStart,
            'duration_years'                 => $durationYears,
            'corporate_tax_rate'             => $request->corporate_tax_rate,
            // Dedicated columns also cleared when <= 2 years
            'perpetual_growth_rate_pct'      => $durationYears > 2 ? $request->perpetual_growth_rate_pct : null,
            'required_investment_return_pct' => $durationYears > 2 ? $request->cost_of_equity_pct : null,
            'general_assumptions'            => json_encode($assumptions),
            'products'                       => json_encode($request->revenue_streams),
            'updated_at'                     => now(),
        ]);

    if ($datesChanged) {
        // every calculated section was built on the old months
        StudySectionStatus::flagDependentsOfGA((int) $studyId);
    }

    if ($request->submit_button === 'next') {
        return redirect()
            ->route('company.financial-studies.general-assumptions', ['company' => $companyId, 'study' => $studyId])
            ->with('success', 'Study updated! Proceeding to general assumptions.');
    }

    return redirect()
        ->route('company.financial-studies.index', ['company' => $companyId])
        ->with('success', "Study \"{$request->name}\" updated successfully.");
}

    // ─────────────────────────────────────────────
    //  DESTROY
    // ─────────────────────────────────────────────
    public function destroy($companyId, $studyId)
    {
        // Verify the study belongs to this company before deleting anything
        $study = DB::table('financial_studies')
            ->where('id', $studyId)
            ->where('company_id', $companyId)
            ->firstOrFail();

        DB::transaction(function () use ($studyId) {

            // ── Stream projection rows ────────────────────────────────────
            DB::table('leasing_projection_rows')               ->where('study_id', $studyId)->delete();
            DB::table('ijara_projection_rows')                 ->where('study_id', $studyId)->delete();
            DB::table('direct_factoring_projection_rows')      ->where('study_id', $studyId)->delete();
            DB::table('reverse_factoring_projection_rows')     ->where('study_id', $studyId)->delete();
            DB::table('portfolio_mortgage_projection_rows')    ->where('study_id', $studyId)->delete();
            DB::table('consumer_finance_projection_rows')      ->where('study_id', $studyId)->delete();
            DB::table('sukuk_projection_rows')                 ->where('study_id', $studyId)->delete();
            DB::table('sukuk_issuance_projection_rows')        ->where('study_id', $studyId)->delete();
            DB::table('microfinance_projection_rows')          ->where('study_id', $studyId)->delete();

            // ── Stream projection results ─────────────────────────────────
            DB::table('leasing_projection_results')            ->where('study_id', $studyId)->delete();
            DB::table('ijara_projection_results')              ->where('study_id', $studyId)->delete();
            DB::table('direct_factoring_projection_results')   ->where('study_id', $studyId)->delete();
            DB::table('reverse_factoring_projection_results')  ->where('study_id', $studyId)->delete();
            DB::table('portfolio_mortgage_projection_results') ->where('study_id', $studyId)->delete();
            DB::table('consumer_finance_projection_results')   ->where('study_id', $studyId)->delete();
            DB::table('sukuk_projection_results')              ->where('study_id', $studyId)->delete();
            DB::table('sukuk_issuance_projection_results')     ->where('study_id', $studyId)->delete();
            DB::table('microfinance_projection_results')       ->where('study_id', $studyId)->delete();

            // ── Microfinance extras ───────────────────────────────────────
            // (the new-branch configs, branch statuses and branch expense results used to be left behind — fix O;
            // the last one has no foreign key to cascade from)
            DB::table('microfinance_projection_configs')       ->where('study_id', $studyId)->delete();
            DB::table('microfinance_funding_configs')          ->where('study_id', $studyId)->delete();
            DB::table('microfinance_branch_expenses')          ->where('study_id', $studyId)->delete();
            DB::table('microfinance_branch_expense_results')   ->where('study_id', $studyId)->delete();
            DB::table('microfinance_new_branch_configs')       ->where('study_id', $studyId)->delete();
            DB::table('microfinance_branch_planning_statuses') ->where('study_id', $studyId)->delete();

            // ── Securitization ────────────────────────────────────────────
            DB::table('securitization_configs')                ->where('study_id', $studyId)->delete();
            DB::table('securitization_results')                ->where('study_id', $studyId)->delete();

            // ── Manpower ──────────────────────────────────────────────────
            DB::table('manpower_projection_rows')              ->where('study_id', $studyId)->delete();
            DB::table('manpower_projection_results')           ->where('study_id', $studyId)->delete();

            // ── Opening balance ───────────────────────────────────────────
            DB::table('study_opening_balances')                ->where('financial_study_id', $studyId)->delete();

            // ── Section statuses ──────────────────────────────────────────
            DB::table('study_section_statuses')                ->where('study_id', $studyId)->delete();

            // ── Actual results & variance notes ───────────────────────────
            DB::table('study_actual_results')                  ->where('study_id', $studyId)->delete();
            DB::table('study_variance_notes')                  ->where('study_id', $studyId)->delete();

            // ── Master record — last ──────────────────────────────────────
            DB::table('financial_studies')                     ->where('id', $studyId)->delete();
        });

        return redirect()->route('company.financial-studies.index', ['company' => $companyId])
            ->with('success', 'Study deleted.');
    }

  
//  ADD THIS METHOD to FinancialStudyController.php
//  (paste anywhere inside the class body, e.g. after destroy())
// ─────────────────────────────────────────────────────────────────
 
/**
 * POST /companies/{company}/financial-studies/{study}/set-active
 *
 * Sets a single study as the "dashboard study" for the company.
 * Clears the flag on all other studies first (only one can be active).
 * Also expose `is_dashboard_study` in the index() map() — see note below.
 */
public function setActiveDashboardStudy($companyId, $studyId)
{
    // Guard: study must belong to this company
    $study = DB::table('financial_studies')
        ->where('id', $studyId)
        ->where('company_id', $companyId)
        ->firstOrFail();
 
    // Clear all — then set the chosen one
    DB::table('financial_studies')
        ->where('company_id', $companyId)
        ->update(['is_dashboard_study' => false]);
 
    DB::table('financial_studies')
        ->where('id', $studyId)
        ->update(['is_dashboard_study' => true]);
 
        return redirect()->back()->with('success', '"' . $study->name . '" is now your active dashboard study.');
}


    // ─────────────────────────────────────────────
    //  GENERAL ASSUMPTIONS STEP — Step 2
    // ─────────────────────────────────────────────
    public function generalAssumptionsStep($companyId, $studyId)
    {
        $company = DB::table('companies')->where('id', $companyId)->firstOrFail();
        $study   = DB::table('financial_studies')
            ->where('id', $studyId)
            ->where('company_id', $companyId)
            ->firstOrFail();

        $assumptions = json_decode($study->general_assumptions ?? '{}', true) ?? [];
        $products    = json_decode($study->products ?? '[]', true) ?? [];

        // Extract writeup from writeups JSON (keyed by step name)
        $writeups    = json_decode($study->writeups ?? '{}', true) ?? [];
        $writeup     = $writeups['general_assumptions'] ?? [];

        return Inertia::render('FinancialStudies/GeneralAssumptions', [
            'company'              => ['id' => $company->id, 'name' => $company->name],
            'study'                => [
                'id'               => $study->id,
                'name'             => $study->name,
                'duration_years'   => (int) $study->duration_years,
                'study_currency'   => $study->study_currency,
                'study_start_date' => $study->study_start_date,
                'study_end_date'   => $study->study_end_date,
                'total_months'     => StudyPeriod::months($study),   // to December of the last year (round 3, as Vero)
                'study_type'       => $study->study_type ?? 'annual',
                'corporate_tax_rate'           => $study->corporate_tax_rate,
                'perpetual_growth_rate_pct'    => $study->perpetual_growth_rate_pct,
                'required_investment_return_pct' => $study->required_investment_return_pct,
            ],
            'products'            => $products,
            'existingAssumptions' => $assumptions,
            'existingWriteup'     => $writeup,
            'currentStep'         => 2,
            'sectionStatuses'     => StudySectionStatus::forStudy((int) $studyId),
            'revenueStreams'       => $products,
        ]);
    }

    public function saveGeneralAssumptionsStep(Request $request, $companyId, $studyId)
    {
        $study = DB::table('financial_studies')
            ->where('id', $studyId)
            ->where('company_id', $companyId)
            ->firstOrFail();

        // ── Validate: monthly and yearly rows hold numbers (the engine reads them as numbers) ───────────
        // Their length is not checked: extra months are never read, and the page fits every row to the study.
        $rules = ['assumptions' => 'nullable|array'];
        foreach (GeneralAssumptionsTimeline::CALENDAR_MONTH_KEYS as $key) {
            $rules["assumptions.{$key}"]   = 'nullable|array';
            $rules["assumptions.{$key}.*"] = 'nullable|numeric';
        }
        foreach (GeneralAssumptionsTimeline::YEAR_KEYS as $key) {
            $rules["assumptions.{$key}"]   = 'nullable|array';
            $rules["assumptions.{$key}.*"] = $key === 'profit_dividend_type' ? 'nullable|string|in:cash,shares,mixed' : 'nullable|numeric';
        }
        $request->validate($rules);

        // ── Save assumptions ──────────────────────────────────────────────────
        $existing = json_decode($study->general_assumptions ?? '{}', true) ?? [];
        $incoming = $request->input('assumptions', []);

        // Extract writeup from the incoming payload before merging
        $writeupData = $incoming['writeup'] ?? null;
        unset($incoming['writeup']);

        $merged = array_merge($existing, $incoming);
        $merged['general_assumptions_complete'] = true;

        // ── Save writeup into the writeups JSON column ────────────────────────
        $writeups = json_decode($study->writeups ?? '{}', true) ?? [];
        if ($writeupData && isset($writeupData['text'])) {
            $writeups['general_assumptions'] = [
                'text'       => trim($writeupData['text'] ?? ''),
                'lang'       => $writeupData['lang'] ?? 'en',
                'updated_at' => now()->toDateTimeString(),
            ];
        }

        DB::table('financial_studies')
            ->where('id', $studyId)
            ->update([
                'general_assumptions' => json_encode($merged),
                'writeups'            => json_encode($writeups),
                'updated_at'          => now(),
            ]);

        // ── Status tracking: mark GA saved & cascade stale flag to all dependents ──
        StudySectionStatus::invalidateDependentsOfGA((int) $studyId);

        if ($request->input('submit_button') === 'next') {
            // Redirect to the first active revenue stream's sales projection page.
            return \Inertia\Inertia::location(
                $this->firstStreamUrl($companyId, $studyId, $study->products ?? '[]')
            );
        }

        return \Inertia\Inertia::location(
            route('company.financial-studies.index', ['company' => $companyId])
        );
    }

    // ─────────────────────────────────────────────
    //  SALES STEP — the "Sales" step of a study is now one page per revenue stream.
    //  The old single Sales page (and the COGS page) were removed; this address
    //  stays so the study card's "Continue" button and old bookmarks still work.
    // ─────────────────────────────────────────────
    public function salesStep($companyId, $studyId)
    {
        $study = DB::table('financial_studies')
            ->where('id', $studyId)
            ->where('company_id', $companyId)
            ->firstOrFail();

        return redirect()->to($this->firstStreamUrl($companyId, $studyId, $study->products ?? '[]'));
    }

    /**
     * Address of the first sales projection page the study should visit:
     * the first stream the study has enabled, defaulting to Leasing.
     *
     * NOTE: consumer_finance and sukuk MUST be in the map - omitting them once made
     * "Save & Next" silently fall through to the 'leasing' default.
     */
    private function firstStreamUrl($companyId, $studyId, $productsJson): string
    {
        $products = is_array($productsJson) ? $productsJson : (json_decode($productsJson ?: '[]', true) ?? []);

        $streamRouteMap = [
            'leasing'            => 'leasing',
            'direct_factoring'   => 'direct-factoring',
            'reverse_factoring'  => 'reverse-factoring',
            'ijara_mortgage'     => 'ijara-mortgage',
            'portfolio_mortgage' => 'portfolio-mortgage',
            'consumer_finance'   => 'consumer-finance',
            'sukuk'              => 'sukuk',
            'micro_finance'      => 'microfinance',
            // securitization is always last - never the first stream to visit
            'securitization'     => 'securitization',
        ];

        $firstStream = 'leasing';
        foreach ($streamRouteMap as $key => $slug) {
            if (in_array($key, $products)) {
                $firstStream = $slug;
                break;
            }
        }

        return route('company.financial-studies.sales-projection.' . $firstStream, [
            'company' => $companyId,
            'study'   => $studyId,
        ]);
    }

    // ─────────────────────────────────────────────
    //  MANPOWER STEP — show Manpower page
    // ─────────────────────────────────────────────
    public function manpowerStep($companyId, $studyId)
    {
        $company = DB::table('companies')->where('id', $companyId)->firstOrFail();
        $study   = DB::table('financial_studies')
            ->where('id', $studyId)
            ->where('company_id', $companyId)
            ->firstOrFail();

        $manpowerData = json_decode($study->manpower_data ?? '[]', true) ?? [];
        $writeups     = json_decode($study->writeups ?? '{}', true) ?? [];
        $products     = json_decode($study->products ?? '[]', true) ?? [];

        return Inertia::render('FinancialStudies/ManpowerStep', [
            'company'      => ['id' => $company->id, 'name' => $company->name],
            'study'        => [
                'id'             => $study->id,
                'name'           => $study->name,
                'duration_years' => (int) $study->duration_years,
                'study_currency' => $study->study_currency,
                'start_date'     => $study->study_start_date
                    ? substr($study->study_start_date, 0, 7)
                    : '',
            ],
            'products'     => $products,
            'manpowerData' => $manpowerData,
            'writeupText'  => $writeups['manpower']['text'] ?? '',
            'sectionStatuses' => StudySectionStatus::forStudy((int) $studyId),
            'revenueStreams'   => $products,
        ]);
    }

    // ─────────────────────────────────────────────
    //  SAVE MANPOWER STEP
    //  FIX: changed 'required|array' → 'nullable|array'
    //  so saving an empty department list does not fail validation
    // ─────────────────────────────────────────────
    public function saveManpowerStep(Request $request, $companyId, $studyId)
    {
        DB::table('financial_studies')
            ->where('id', $studyId)
            ->where('company_id', $companyId)
            ->firstOrFail();

        $request->validate([
            'manpower_data' => 'nullable|array',
            'submit_button' => 'required|string|in:save,next',
        ]);

        DB::table('financial_studies')
            ->where('id', $studyId)
            ->update([
                'manpower_data' => json_encode($request->input('manpower_data', [])),
                'updated_at'    => now(),
            ]);

        if ($request->input('submit_button') === 'next') {
            return response()->json([
                'success'  => true,
                'redirect' => route('company.financial-studies.expenses', ['company' => $companyId, 'study' => $studyId]),
            ]);
        }

        return response()->json([
            'success'  => true,
            'redirect' => null,
        ]);
    }

    // ─────────────────────────────────────────────
    //  EXPENSES STEP — show Expenses page
    // ─────────────────────────────────────────────
    public function expensesStep($companyId, $studyId)
    {
        $company = DB::table('companies')->where('id', $companyId)->firstOrFail();
        $study   = DB::table('financial_studies')
            ->where('id', $studyId)
            ->where('company_id', $companyId)
            ->firstOrFail();
 
        $expensesData   = json_decode($study->expenses_data ?? '[]',  true) ?? [];
        $revenueStreams  = json_decode($study->products       ?? '[]',  true) ?? [];
        $writeups       = json_decode($study->writeups        ?? '{}',  true) ?? [];
 
        // ── Expense categories + items (raw DB — no Eloquent relationship needed) ──
        $rawCats = DB::table('expense_categories')
            ->where('company_id', $company->id)
            ->orderBy('id')
            ->get();

        $rawItems = DB::table('expense_items')
            ->whereIn('expense_category_id', $rawCats->pluck('id'))
            ->orderBy('id')
            ->get();

        // Index by category_id as integer to avoid string/int key mismatch
        $itemsByCat = [];
        foreach ($rawItems as $item) {
            $itemsByCat[(int) $item->expense_category_id][] = $item;
        }

        $expenseCategories = $rawCats->map(fn ($cat) => [
            'id'    => $cat->id,
            'name'  => $cat->category_name,        // column is category_name not name
            'items' => array_map(fn ($item) => [
                'id'                  => $item->id,
                'name'                => $item->item_name,  // column is item_name not name
                'is_employee_expense' => (bool)($item->is_employee_expense ?? false),
                'is_branch_expense'   => (bool)($item->is_branch_expense   ?? false),
            ], $itemsByCat[(int) $cat->id] ?? []),
        ])->values()->toArray();
 
        // ── Products per active stream ────────────────────────────────────────
        //
        // Three categories of stream:
        //
        // A) Settings-based products (Company Settings has a products table):
        //    Leasing, Consumer Finance, Microfinance
        //
        // B) Row-based categories (user names cohorts per study — no settings table):
        //    Direct Factoring  → direct_factoring_projection_rows.investing_category
        //    Reverse Factoring → reverse_factoring_projection_rows.investing_category
        //    Portfolio Mortgage→ portfolio_mortgage_projection_rows.portfolio_name
        //
        // C) No product sub-types (single pool — stream IS the product):
        //    Ijara Mortgage, Securitization
        //    → return empty array; user selects only the stream, no product needed
 
        $streamProducts = [];

        // ── A: Row-based — only products the user actually added in each projection ──
        //
        // Previously this read ALL products from Company Settings, which was wrong.
        // The Expenses page should only offer the specific rows the user configured.

        if (in_array('leasing', $revenueStreams)) {
            $categories = DB::table('leasing_projection_rows')
                ->where('study_id', $studyId)
                ->orderBy('row_order')
                ->pluck('investing_category')
                ->filter()->unique()->values()->toArray();

            $streamProducts['leasing'] = array_map(
                fn($name) => ['id' => null, 'name' => $name],
                $categories
            );
        }

        if (in_array('consumer_finance', $revenueStreams)) {
            // Consumer Finance projection page not yet built — empty until then.
            $streamProducts['consumer_finance'] = [];
        }

        if (in_array('micro_finance', $revenueStreams)) {
            $productNames = DB::table('microfinance_projection_rows')
                ->where('study_id', $studyId)
                ->orderBy('row_order')
                ->pluck('product_name')
                ->filter()->unique()->values()->toArray();

            $streamProducts['micro_finance'] = array_map(
                fn($name) => ['id' => null, 'name' => $name],
                $productNames
            );
        }
 
        // ── B: Row-based categories ───────────────────────────────────────────
 
        if (in_array('direct_factoring', $revenueStreams)) {
            $categories = DB::table('direct_factoring_projection_rows')
                ->where('study_id', $studyId)
                ->orderBy('row_order')
                ->pluck('investing_category')
                ->filter()
                ->unique()
                ->values()
                ->toArray();
 
            $streamProducts['direct_factoring'] = array_map(
                fn($name) => ['id' => null, 'name' => $name],
                $categories
            );
        }
 
        if (in_array('reverse_factoring', $revenueStreams)) {
            $categories = DB::table('reverse_factoring_projection_rows')
                ->where('study_id', $studyId)
                ->orderBy('row_order')
                ->pluck('investing_category')
                ->filter()
                ->unique()
                ->values()
                ->toArray();
 
            $streamProducts['reverse_factoring'] = array_map(
                fn($name) => ['id' => null, 'name' => $name],
                $categories
            );
        }
 
        if (in_array('portfolio_mortgage', $revenueStreams)) {
            // Portfolio Mortgage uses 'portfolio_name' — not 'investing_category'
            $categories = DB::table('portfolio_mortgage_projection_rows')
                ->where('study_id', $studyId)
                ->orderBy('row_order')
                ->pluck('portfolio_name')
                ->filter()
                ->unique()
                ->values()
                ->toArray();

            $streamProducts['portfolio_mortgage'] = array_map(
                fn($name) => ['id' => null, 'name' => $name],
                $categories
            );
        }
 
        // ── C: Single-pool streams — no product sub-type ──────────────────────
        // Ijara Mortgage: one lending pool, stream = product
        if (in_array('ijara_mortgage', $revenueStreams)) {
            $streamProducts['ijara_mortgage'] = [];
        }
 
        // Securitization: overlay on other streams, not a lending product itself
        // → deliberately excluded from streamProducts
 
        // ── Departments + non-branch titles (for Per-Employee expense targeting) ──
        $deptRows = DB::table('manpower_departments')
            ->where('company_id', $company->id)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        $titleRows = DB::table('manpower_titles')
            ->where('company_id', $company->id)
            ->where('is_branch_title', false)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->groupBy('manpower_department_id');

        $departments = $deptRows->map(fn($d) => [
            'id'              => $d->id,
            'department_name' => $d->department_name,
            'titles'          => ($titleRows->get($d->id) ?? collect())->map(fn($t) => [
                'id'         => $t->id,
                'title_name' => $t->title_name,
            ])->values()->toArray(),
        ])->values()->toArray();

        return Inertia::render('FinancialStudies/ExpensesProjection', [
            'company' => ['id' => $company->id, 'name' => $company->name],
            'study'   => [
                'id'             => $study->id,
                'name'           => $study->name,
                'duration_years' => (int) $study->duration_years,
                'study_currency' => $study->study_currency,
                'start_date'     => $study->study_start_date
                    ? substr($study->study_start_date, 0, 7)
                    : '',
                'total_months'   => StudyPeriod::months($study),   // to December of the last year (round 3, as Vero)
            ],
            'expensesData'      => $expensesData,
            'revenueStreams'     => $revenueStreams,
            'streamProducts'    => $streamProducts,
            'expenseCategories' => $expenseCategories,
            'departments'       => $departments,
            'writeupTextSaved'  => $writeups['expenses']['text'] ?? '',
            'sectionStatuses'   => StudySectionStatus::forStudy((int) $studyId),
        ]);
    }

    // ─────────────────────────────────────────────
    //  SAVE EXPENSES STEP
    // ─────────────────────────────────────────────
    public function saveExpensesStep(Request $request, $companyId, $studyId)
    {
        DB::table('financial_studies')
            ->where('id', $studyId)
            ->where('company_id', $companyId)
            ->firstOrFail();

        $request->validate([
            'expenses_data' => 'nullable|array',
            // an expense's VAT and withholding (round 2, 3.3: as Vero); absent on the rows saved before
            'expenses_data.*.vat_rate'          => 'nullable|numeric|min:0|max:100',
            'expenses_data.*.is_deductible'     => 'nullable|boolean',
            'expenses_data.*.withhold_tax_rate' => 'nullable|numeric|min:0|max:100',
            // the increase (round 2, as Vero): every 3 / 6 / 12 months from the start, a rate per study year
            'expenses_data.*.increase_interval' => 'nullable|in:annual,semi_annual,quarterly',
            'expenses_data.*.increase_rates'    => 'nullable|array',
            'expenses_data.*.increase_rates.*'  => 'nullable|numeric|min:-100|max:1000',
            'submit_button' => 'required|string|in:save,next',
        ]);

        DB::table('financial_studies')
            ->where('id', $studyId)
            ->update([
                'expenses_data' => json_encode($request->input('expenses_data', [])),
                'updated_at'    => now(),
            ]);

        StudySectionStatus::markSaved((int) $studyId, 'expenses');

        if ($request->input('submit_button') === 'next') {
            return response()->json([
                'success'  => true,
                'redirect' => route('company.financial-studies.fixed-assets', [
                    'company' => $companyId,
                    'study'   => $studyId,
                ]),
            ]);
        }

        return response()->json([
            'success'  => true,
            'redirect' => null,
        ]);
    }

    // ─────────────────────────────────────────────
    //  FIXED ASSETS STEP — show page
    // ─────────────────────────────────────────────
    public function fixedAssetsStep($companyId, $studyId)
    {
        $company = DB::table('companies')->where('id', $companyId)->firstOrFail();
        $study   = DB::table('financial_studies')
            ->where('id', $studyId)
            ->where('company_id', $companyId)
            ->firstOrFail();

        $fixedAssetsData = json_decode($study->fixed_assets_data ?? '[]', true) ?? [];
        $products        = json_decode($study->products ?? '[]', true) ?? [];
        $writeups        = json_decode($study->writeups ?? '{}', true) ?? [];

        return Inertia::render('FinancialStudies/FixedAssetsStep', [
            'company' => ['id' => $company->id, 'name' => $company->name],
            'study'   => [
                'id'             => $study->id,
                'name'           => $study->name,
                'duration_years' => (int) $study->duration_years,
                'study_currency' => $study->study_currency,
                'start_date'     => $study->study_start_date
                    ? substr($study->study_start_date, 0, 7)
                    : '',
            ],
            'products'        => $products,
            'fixedAssetsData' => $fixedAssetsData,
            'writeupText'     => $writeups['fixed_assets']['text'] ?? '',
            'sectionStatuses' => StudySectionStatus::forStudy((int) $studyId),
            'revenueStreams'   => $products,
        ]);
    }

    // ─────────────────────────────────────────────
    //  SAVE FIXED ASSETS STEP
    // ─────────────────────────────────────────────
    public function saveFixedAssetsStep(Request $request, $companyId, $studyId)
    {
        DB::table('financial_studies')
            ->where('id', $studyId)
            ->where('company_id', $companyId)
            ->firstOrFail();

        $request->validate([
            'fixed_assets_data' => 'nullable|array',
            'submit_button'     => 'required|string|in:save,next',
        ]);

        DB::table('financial_studies')
            ->where('id', $studyId)
            ->update([
                'fixed_assets_data' => json_encode($request->input('fixed_assets_data', [])),
                'updated_at'        => now(),
            ]);

        if ($request->input('submit_button') === 'next') {
            return response()->json([
                'success'  => true,
                'redirect' => route('company.financial-studies.opening-balance', ['company' => $companyId, 'study' => $studyId]),
            ]);
        }

        return response()->json([
            'success'  => true,
            'redirect' => null,
        ]);
    }


    // ─────────────────────────────────────────────
    //  OPENING BALANCE STEP
    // ─────────────────────────────────────────────
    public function openingBalanceStep($companyId, $studyId)
    {
        $company = \DB::table('companies')->where('id', $companyId)->first();
        $study   = \DB::table('financial_studies')->where('id', $studyId)->first();

        if (!$company || !$study) abort(404);

        // ── FIX 1: new_company lives inside financial_studies.general_assumptions JSON
        //    NOT in companies.company_phase column
        $generalAssumptions = json_decode($study->general_assumptions ?? '{}', true) ?? [];
        $isNewCompany = $generalAssumptions['new_company'] ?? true;
        $phase = $isNewCompany ? 'new' : 'existing';

        // ── FIX 2: use the study's own currency, not the company's base_currency
        $studyCurrency = $study->study_currency ?? 'USD';

        // Saved opening balance data (if user already filled this step)
        $savedData = $study->opening_balance
            ? json_decode($study->opening_balance, true)
            : null;

        // For existing companies — try to load the latest balance sheet
        $latestStatement  = null;
        $balanceSheetData = null;

        if ($phase === 'existing') {
            // Get the most recent financial statement for this company
            $latestStatement = \DB::table('financial_statements')
                ->where('company_id', $companyId)
                ->orderBy('period_to', 'desc')
                ->first();

            if ($latestStatement) {
                // Load all balance sheet sections + line items
                $sections = \DB::table('fs_sections')
                    ->where('financial_statement_id', $latestStatement->id)
                    ->where('statement_type', 'balance_sheet')
                    ->orderBy('sort_order')
                    ->get();

                $bsData = [];
                foreach ($sections as $section) {
                    $items = \DB::table('fs_line_items')
                        ->where('fs_section_id', $section->id)
                        ->orderBy('sort_order')
                        ->get()
                        ->map(function ($i) {
                            // Fetch settlement schedule for this line item (if any)
                            $schedule = \DB::table('fs_settlement_schedules')
                                ->where('fs_line_item_id', $i->id)
                                ->orderBy('month')
                                ->get()
                                ->map(fn($s) => [
                                    'month'  => $s->month,
                                    'amount' => (float) $s->amount,
                                    'notes'  => $s->notes ?? null,
                                ])
                                ->toArray();

                            return [
                                'id'       => $i->id,
                                'label'    => $i->label,
                                'amount'   => (float) $i->amount,
                                'schedule' => $schedule,          // monthly settlement rows
                                'scheduled_total' => array_sum(array_column($schedule, 'amount')),
                            ];
                        })
                        ->toArray();

                    $bsData[] = [
                        'section_key' => $section->section_key,
                        'label'       => $section->display_name,
                        'computed'    => (bool) $section->is_computed,
                        'items'       => $items,
                    ];
                }
                $balanceSheetData = $bsData;
            }
        }

        return \Inertia\Inertia::render('FinancialStudies/OpeningBalanceStep', [
            'company'          => [
                'id'            => $company->id,
                'name'          => $company->name,
                'currency'      => $studyCurrency,   // ← FIX 2: study currency
                'company_phase' => $phase,            // ← FIX 1: from general_assumptions
            ],
            'study'            => [
                'id'   => $study->id,
                'name' => $study->name,
            ],
            'latestStatement'  => $latestStatement ? [
                'id'          => $latestStatement->id,
                'period_from' => $latestStatement->period_from,
                'period_to'   => $latestStatement->period_to,
                'notes'       => $latestStatement->notes,
            ] : null,
            'balanceSheetData' => $balanceSheetData,
            'savedData'        => $savedData,
        ]);
    }

    public function saveOpeningBalanceStep(Request $request, $companyId, $studyId)
    {
        $study = \DB::table('financial_studies')->where('id', $studyId)->first();
        if (!$study) abort(404);

        $validated = $request->validate([
            'sections'   => 'nullable|array',
            'source'     => 'nullable|string|in:auto,manual,none',
            'as_of_date' => 'nullable|date',
            'notes'      => 'nullable|string|max:1000',
        ]);

        $data = [
            'source'     => $validated['source']     ?? 'manual',
            'as_of_date' => $validated['as_of_date'] ?? null,
            'notes'      => $validated['notes']       ?? null,
            'sections'   => $validated['sections']   ?? [],
        ];

        \DB::table('financial_studies')
            ->where('id', $studyId)
            ->update([
                'opening_balance' => json_encode($data),
                'updated_at'      => now(),
            ]);

        return response()->json([
            'success'  => true,
            'redirect' => route('company.financial-studies.results', ['company' => $companyId, 'study' => $studyId]),
        ]);
    }
 
   

    // ─────────────────────────────────────────────
    //  RESULTS STEP — show Results page
    // ─────────────────────────────────────────────
    public function resultsStep($companyId, $studyId)
    {
        $company = DB::table('companies')->where('id', $companyId)->firstOrFail();
        $study   = DB::table('financial_studies')
            ->where('id', $studyId)
            ->where('company_id', $companyId)
            ->firstOrFail();

        // Decode all study data blobs
        $products        = json_decode($study->products          ?? '[]',   true) ?? [];
        $projectionsRaw  = json_decode($study->projections       ?? '{}',   true) ?? [];
        $manpowerData    = json_decode($study->manpower_data     ?? '[]',   true) ?? [];
        $expensesData    = json_decode($study->expenses_data     ?? '[]',   true) ?? [];
        $fixedAssetsData = json_decode($study->fixed_assets_data ?? '[]',   true) ?? [];
        $openingBalance  = json_decode($study->opening_balance   ?? 'null', true);

        // Decode general_assumptions for salary/social/multiplier rates
        $generalAssumptions = json_decode($study->general_assumptions ?? '{}', true) ?? [];

        // Normalise projections structure
        $salesData = $projectionsRaw['sales'] ?? [];
        if (isset($salesData['products'])) {
            $projections = $salesData;
        } else {
            $projections = ['products' => []];
        }

        return Inertia::render('FinancialStudies/ResultsStep', [
            'company' => [
                'id'   => $company->id,
                'name' => $company->name,
            ],
            'study' => [
                'id'                             => $study->id,
                'name'                           => $study->name,
                'study_currency'                 => $study->study_currency,
                'duration_years'                 => (int) $study->duration_years,
                'study_start_date'               => $study->study_start_date,
                'study_end_date'                 => $study->study_end_date,
                'corporate_tax_rate'             => (float) ($study->corporate_tax_rate             ?? 0),
                'cost_of_equity_pct'             => (float) ($study->required_investment_return_pct ?? 10),
                'perpetual_growth_rate_pct'      => (float) ($study->perpetual_growth_rate_pct      ?? 3),
                'salary_tax_rate'                => (float) ($generalAssumptions['salary_tax_rate']      ?? 10),
                'social_insurance_rate'          => (float) ($generalAssumptions['social_insurance_rate'] ?? 26),
                'revenues_multiplier'            => $generalAssumptions['revenues_multiplier']        ?? null,
                'revenues_multiplier_weight'     => $generalAssumptions['revenues_multiplier_weight'] ?? null,
                'ebitda_multiplier'              => $generalAssumptions['ebitda_multiplier']          ?? null,
                'ebitda_multiplier_weight'       => $generalAssumptions['ebitda_multiplier_weight']   ?? null,
                'equity_multiplier'              => $generalAssumptions['equity_multiplier']          ?? null,
                'equity_multiplier_weight'       => $generalAssumptions['equity_multiplier_weight']   ?? null,
            ],
            'products'        => $products,   // revenue_streams array e.g. ['leasing','micro_finance']
            'projections'     => $projections,
            'manpowerData'    => $manpowerData,
            'expensesData'    => $expensesData,
            'fixedAssetsData' => $fixedAssetsData,
            'openingBalance'  => $openingBalance,
            'sectionStatuses' => StudySectionStatus::forStudy((int) $studyId),
            'revenueStreams'   => $products,
        ]);
    }


    // ─────────────────────────────────────────────
    //  SAVE WRITE-UP — auto-save per step
    // ─────────────────────────────────────────────
    public function saveWriteup(Request $request, $companyId, $studyId)
    {
        $study = DB::table('financial_studies')
            ->where('id', $studyId)
            ->where('company_id', $companyId)
            ->firstOrFail();

        $request->validate([
            // general_assumptions MUST be in this list — omitting it caused the GA write-up
            // auto-save to return a silent 422 validation error every time.
            'step' => 'required|string|in:general_assumptions,setup,sales,cogs,manpower,expenses,fixed_assets,fixed_assets_general,fixed_assets_per_employee,fixed_assets_new_branches,opening_balance,results',
            'text' => 'nullable|string',
            'lang' => 'nullable|string|in:en,ar',
        ]);

        $writeups = json_decode($study->writeups ?? '{}', true) ?? [];
        $writeups[$request->step] = [
            'text'       => $request->text ?? '',
            'lang'       => $request->lang ?? 'en',
            'updated_at' => now()->toDateTimeString(),
        ];

        DB::table('financial_studies')
            ->where('id', $studyId)
            ->update([
                'writeups'   => json_encode($writeups),
                'updated_at' => now(),
            ]);

        return response()->json(['success' => true]);
    }

    // ─────────────────────────────────────────────
    //  REPORT PAGE — assemble all write-ups
    // ─────────────────────────────────────────────
    public function reportPage($companyId, $studyId)
    {
        $company = DB::table('companies')->where('id', $companyId)->firstOrFail();
        $study   = DB::table('financial_studies')
            ->where('id', $studyId)
            ->where('company_id', $companyId)
            ->firstOrFail();

        $writeups        = json_decode($study->writeups          ?? '{}',   true) ?? [];
        $products        = json_decode($study->products          ?? '[]',   true) ?? [];
        $manpowerData    = json_decode($study->manpower_data     ?? '[]',   true) ?? [];
        $expensesData    = json_decode($study->expenses_data     ?? '[]',   true) ?? [];
        $fixedAssetsData = json_decode($study->fixed_assets_data ?? '[]',   true) ?? [];
        $openingBalance  = json_decode($study->opening_balance   ?? 'null', true);

        $projectionsRaw = json_decode($study->projections ?? '{}', true) ?? [];
        $salesData      = $projectionsRaw['sales'] ?? [];
        $projections    = isset($salesData['products']) ? $salesData : ['products' => []];

        return Inertia::render('FinancialStudies/StudyReport', [
            'company'  => ['id' => $company->id, 'name' => $company->name],
            'study'    => [
                'id'               => $study->id,
                'name'             => $study->name,
                'study_currency'   => $study->study_currency,
                'duration_years'   => (int) $study->duration_years,
                'study_start_date' => $study->study_start_date,
                'study_end_date'   => $study->study_end_date,
            ],
            'writeups'        => $writeups,
            'products'        => $products,   // revenue_streams array
            'manpowerData'    => $manpowerData,
            'expensesData'    => $expensesData,
            'fixedAssetsData' => $fixedAssetsData,
            'openingBalance'  => $openingBalance,
            'projections'     => $projections,
        ]);
    }

    // ─────────────────────────────────────────────
    //  API — import expense names from expense_data
    // ─────────────────────────────────────────────
    public function importExpenseNames($companyId)
    {
        $names = DB::table('expense_data')
            ->join('expense_uploads', 'expense_uploads.id', '=', 'expense_data.upload_id')
            ->where('expense_uploads.company_id', $companyId)
            ->whereNotNull('expense_data.expense_name')
            ->where('expense_data.expense_name', '!=', '')
            ->select('expense_data.expense_name')
            ->distinct()
            ->orderBy('expense_data.expense_name')
            ->pluck('expense_name')
            ->values();

        return response()->json(['names' => $names]);
    }

    // ─────────────────────────────────────────────
    //  API — import products/categories from sales_data
    // ─────────────────────────────────────────────
    public function importFromSales($companyId)
    {
        $cutoff = now()->subMonths(12)->startOfMonth()->format('Y-m-d');

        // product_item — individual products
        $products = DB::table('sales_data')
            ->where('company_id', $companyId)
            ->where('date', '>=', $cutoff)
            ->whereNotNull('product_item')
            ->where('product_item', '!=', '')
            ->distinct()
            ->orderBy('product_item')
            ->pluck('product_item')
            ->values();

        // product_category — grouped categories
        $categories = DB::table('sales_data')
            ->where('company_id', $companyId)
            ->where('date', '>=', $cutoff)
            ->whereNotNull('product_category')
            ->where('product_category', '!=', '')
            ->distinct()
            ->orderBy('product_category')
            ->pluck('product_category')
            ->values();

        return response()->json([
            'products'   => $products,
            'categories' => $categories,
        ]);
    }

    // ─────────────────────────────────────────────
    //  API — import dimension values from sales_data
    // ─────────────────────────────────────────────
    public function importSalesDimension($companyId)
    {
        $column = request()->query('column', '');

        // Whitelist allowed columns to prevent SQL injection
        $allowed = ['sales_channel', 'business_sector', 'customer_name', 'product', 'category'];
        if (!in_array($column, $allowed)) {
            return response()->json(['items' => []]);
        }

        $cutoff = now()->subMonths(12)->startOfMonth()->format('Y-m-d');

        $items = DB::table('sales_data')
            ->join('sales_uploads', 'sales_uploads.id', '=', 'sales_data.upload_id')
            ->where('sales_uploads.company_id', $companyId)
            ->where('sales_data.date', '>=', $cutoff)
            ->whereNotNull("sales_data.{$column}")
            ->where("sales_data.{$column}", '!=', '')
            ->select("sales_data.{$column}")
            ->distinct()
            ->orderBy("sales_data.{$column}")
            ->pluck($column)
            ->values();

        return response()->json(['items' => $items]);
    }

    // ─────────────────────────────────────────────
    //  HELPERS
    // ─────────────────────────────────────────────
    private function currencies(): array
    {
        return [
            'EGP' => 'EGP — Egyptian Pound',
            'USD' => 'USD — US Dollar',
            'EUR' => 'EUR — Euro',
            'GBP' => 'GBP — British Pound',
            'SAR' => 'SAR — Saudi Riyal',
            'AED' => 'AED — UAE Dirham',
        ];
    }

    // ─────────────────────────────────────────────
    //  SECTION STATUS API
    //  Called by StudyNav via GET /{study}/section-status
    //  Returns JSON status dots for all sections
    // ─────────────────────────────────────────────
    public function sectionStatus($companyId, $studyId)
    {
        // Verify the study belongs to this company
        DB::table('financial_studies')
            ->where('id', $studyId)
            ->where('company_id', $companyId)
            ->firstOrFail();

        return response()->json([
            'statuses' => StudySectionStatus::forStudy((int) $studyId),
        ]);
    }

    // ─────────────────────────────────────────────
    //  FIXED ASSETS — GENERAL (sub-page)
    // ─────────────────────────────────────────────
    public function fixedAssetsGeneralIndex($companyId, $studyId)
    {
        $company = DB::table('companies')->where('id', $companyId)->firstOrFail();
        $study   = DB::table('financial_studies')
            ->where('id', $studyId)
            ->where('company_id', $companyId)
            ->firstOrFail();

        $fixedAssetsData = json_decode($study->fixed_assets_data ?? '[]', true) ?? [];
        $products        = json_decode($study->products ?? '[]', true) ?? [];
        $writeups        = json_decode($study->writeups ?? '{}', true) ?? [];

        // ── General fixed assets from Company Settings
        // General = not tagged as employee OR branch asset
        $generalAssetSettings = DB::table('fixed_asset_settings')
            ->where('company_id', $companyId)
            ->where('is_employee_asset', false)
            ->where('is_branch_asset', false)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get(['id', 'asset_name', 'asset_type'])
            ->toArray();

        return Inertia::render('FinancialStudies/FixedAssetsGeneral', [
            'company'              => ['id' => $company->id, 'name' => $company->name],
            'study'                => [
                'id'             => $study->id,
                'name'           => $study->name,
                'duration_years' => (int) $study->duration_years,
                'study_currency' => $study->study_currency,
                'start_date'     => $study->study_start_date ? substr($study->study_start_date, 0, 7) : '',
            ],
            'products'             => $products,
            'fixedAssetsData'      => $fixedAssetsData,
            'writeupText'          => $writeups['fixed_assets_general']['text'] ?? '',
            'sectionStatuses'      => StudySectionStatus::forStudy((int) $studyId),
            'revenueStreams'        => $products,
            'generalAssetSettings' => $generalAssetSettings,
        ]);
    }

    public function fixedAssetsGeneralSave(Request $request, $companyId, $studyId)
    {
        DB::table('financial_studies')
            ->where('id', $studyId)
            ->where('company_id', $companyId)
            ->firstOrFail();

        DB::table('financial_studies')
            ->where('id', $studyId)
            ->update([
                'fixed_assets_data' => json_encode($request->input('fixed_assets_data', [])),
                'updated_at'        => now(),
            ]);

        StudySectionStatus::markSaved((int) $studyId, 'fixed_assets_general');

        return response()->json(['success' => true]);
    }

    public function fixedAssetsGeneralCalculate(Request $request, $companyId, $studyId)
    {
        // Calculation logic will be completed in the Financial Results build session
        // The study must belong to THIS company (otherwise a user could flip another company's section status).
        DB::table('financial_studies')->where('id', $studyId)->where('company_id', $companyId)->firstOrFail();
        StudySectionStatus::markCalculated((int) $studyId, 'fixed_assets_general');
        return response()->json(['success' => true, 'message' => 'Fixed assets (general) calculated.']);
    }

    // ─────────────────────────────────────────────
    //  FIXED ASSETS — PER EMPLOYEE (sub-page)
    // ─────────────────────────────────────────────
    public function fixedAssetsPerEmployeeIndex($companyId, $studyId)
    {
        $company = DB::table('companies')->where('id', $companyId)->firstOrFail();
        $study   = DB::table('financial_studies')
            ->where('id', $studyId)
            ->where('company_id', $companyId)
            ->firstOrFail();

        $products    = json_decode($study->products ?? '[]', true) ?? [];
        $writeups    = json_decode($study->writeups ?? '{}', true) ?? [];
        $savedAssets = json_decode($study->per_employee_assets_data ?? '[]', true) ?? [];

        // ── Employee-tagged assets from Company Settings ──────────────────────
        $employeeAssetSettings = DB::table('fixed_asset_settings')
            ->where('company_id', $companyId)
            ->where('is_employee_asset', true)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get(['id', 'asset_name', 'asset_type'])
            ->toArray();

        // ── Departments (HQ, non-branch) ──────────────────────────────────────
        $deptRows = DB::table('manpower_departments')
            ->where('company_id', $companyId)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get(['id', 'department_name']);

        // ── All non-branch titles with their department link ──────────────────
        $allTitles = DB::table('manpower_titles')
            ->where('company_id', $companyId)
            ->where('is_branch_title', false)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get(['id', 'title_name', 'manpower_department_id'])
            ->toArray();

        $departments = $deptRows->map(fn($d) => [
            'id'   => $d->id,
            'name' => $d->department_name,
        ])->values()->toArray();

        return Inertia::render('FinancialStudies/FixedAssetsPerEmployee', [
            'company'               => ['id' => $company->id, 'name' => $company->name],
            'study'                 => [
                'id'             => $study->id,
                'name'           => $study->name,
                'duration_years' => (int) $study->duration_years,
                'study_currency' => $study->study_currency,
                'start_date'     => $study->study_start_date ? substr($study->study_start_date, 0, 7) : '',
            ],
            'products'              => $products,
            'sectionStatuses'       => StudySectionStatus::forStudy((int) $studyId),
            'revenueStreams'         => $products,
            'employeeAssetSettings' => $employeeAssetSettings,
            'departments'           => $departments,
            'allTitles'             => $allTitles,
            'savedAssets'           => $savedAssets,
            'writeupText'           => $writeups['fixed_assets_per_employee']['text'] ?? '',
        ]);
    }

    public function fixedAssetsPerEmployeeSave(Request $request, $companyId, $studyId)
    {
        DB::table('financial_studies')
            ->where('id', $studyId)
            ->where('company_id', $companyId)
            ->firstOrFail();

        DB::table('financial_studies')
            ->where('id', $studyId)
            ->update([
                'per_employee_assets_data' => json_encode($request->input('assets_data', [])),
                'updated_at'               => now(),
            ]);

        StudySectionStatus::markSaved((int) $studyId, 'fixed_assets_per_employee');
        return response()->json(['success' => true]);
    }

    public function fixedAssetsPerEmployeeCalculate(Request $request, $companyId, $studyId)
    {
        // The study must belong to THIS company (otherwise a user could flip another company's section status).
        DB::table('financial_studies')->where('id', $studyId)->where('company_id', $companyId)->firstOrFail();
        StudySectionStatus::markCalculated((int) $studyId, 'fixed_assets_per_employee');
        return response()->json(['success' => true, 'message' => 'Fixed assets (per employee) calculated.']);
    }

    // ─────────────────────────────────────────────
    //  FIXED ASSETS — NEW BRANCHES (sub-page)
    // ─────────────────────────────────────────────
    public function fixedAssetsNewBranchesIndex($companyId, $studyId)
    {
        $company = DB::table('companies')->where('id', $companyId)->firstOrFail();
        $study   = DB::table('financial_studies')
            ->where('id', $studyId)
            ->where('company_id', $companyId)
            ->firstOrFail();

        $products    = json_decode($study->products ?? '[]', true) ?? [];
        $writeups    = json_decode($study->writeups ?? '{}', true) ?? [];
        $savedAssets = json_decode($study->new_branch_assets_data ?? '[]', true) ?? [];

        // ── Branch-tagged assets from Company Settings ────────────────────────
        $branchAssetSettings = DB::table('fixed_asset_settings')
            ->where('company_id', $companyId)
            ->where('is_branch_asset', true)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get(['id', 'asset_name', 'asset_type'])
            ->toArray();

        // ── Branch opening months from Microfinance New Branch config ─────────
        // branch_openings is a JSON array of 'YYYY-MM' month strings
        $newBranchMonths = [];
        $newBranchConfig = DB::table('microfinance_new_branch_configs')
            ->where('study_id', $studyId)
            ->where('scope_type', 'all_branches')
            ->first();

        if ($newBranchConfig) {
            $rawOpenings = json_decode($newBranchConfig->branch_openings ?? '[]', true) ?? [];
            // Normalise: may be a flat array of YYYY-MM strings, or an array of objects
            // Keep only valid YYYY-MM strings, deduplicate, sort
            $months = [];
            foreach ($rawOpenings as $item) {
                if (is_string($item) && preg_match('/^\d{4}-\d{2}$/', $item)) {
                    // Flat YYYY-MM string
                    $months[] = $item;
                } elseif (is_array($item)) {
                    // MicrofinanceNewBranches.vue saves batch objects with key 'start_date'
                    // Accept start_date first, then legacy fallbacks
                    $mo = $item['start_date'] ?? $item['opening_month'] ?? $item['month'] ?? null;
                    if ($mo && preg_match('/^\d{4}-\d{2}$/', substr($mo, 0, 7))) {
                        $months[] = substr($mo, 0, 7); // normalise to YYYY-MM even if full date stored
                    }
                }
            }
            $months = array_values(array_unique($months));
            sort($months);
            $newBranchMonths = $months;
        }

        return Inertia::render('FinancialStudies/FixedAssetsNewBranches', [
            'company'             => ['id' => $company->id, 'name' => $company->name],
            'study'               => [
                'id'             => $study->id,
                'name'           => $study->name,
                'duration_years' => (int) $study->duration_years,
                'study_currency' => $study->study_currency,
                'start_date'     => $study->study_start_date ? substr($study->study_start_date, 0, 7) : '',
            ],
            'products'            => $products,
            'sectionStatuses'     => StudySectionStatus::forStudy((int) $studyId),
            'revenueStreams'       => $products,
            'branchAssetSettings' => $branchAssetSettings,
            'newBranchMonths'     => $newBranchMonths,
            'savedAssets'         => $savedAssets,
            'writeupText'         => $writeups['fixed_assets_new_branches']['text'] ?? '',
        ]);
    }

    public function fixedAssetsNewBranchesSave(Request $request, $companyId, $studyId)
    {
        DB::table('financial_studies')
            ->where('id', $studyId)
            ->where('company_id', $companyId)
            ->firstOrFail();

        DB::table('financial_studies')
            ->where('id', $studyId)
            ->update([
                'new_branch_assets_data' => json_encode($request->input('assets_data', [])),
                'updated_at'             => now(),
            ]);

        StudySectionStatus::markSaved((int) $studyId, 'fixed_assets_new_branches');
        return response()->json(['success' => true]);
    }

    public function fixedAssetsNewBranchesCalculate(Request $request, $companyId, $studyId)
    {
        // The study must belong to THIS company (otherwise a user could flip another company's section status).
        DB::table('financial_studies')->where('id', $studyId)->where('company_id', $companyId)->firstOrFail();
        StudySectionStatus::markCalculated((int) $studyId, 'fixed_assets_new_branches');
        return response()->json(['success' => true, 'message' => 'Fixed assets (new branches) calculated.']);
    }

    // ─────────────────────────────────────────────
    //  COPY  — duplicate a study as a new scenario
    // ─────────────────────────────────────────────
    public function copy(Request $request, $companyId, $studyId)
    {
        $request->validate(['name' => 'required|string|max:255']);

        $original = DB::table('financial_studies')
            ->where('id', $studyId)
            ->where('company_id', $companyId)
            ->firstOrFail();

        // Everything is copied in one transaction: a failure leaves no half-copied study.
        DB::transaction(function () use ($request, $original, $studyId) {
            // Insert copy — carry all input columns, reset results/audit fields
            $newId = DB::table('financial_studies')->insertGetId([
                'company_id'                     => $original->company_id,
                'name'                           => $request->name,
                'study_type'                     => $original->study_type,
                'study_currency'                 => $original->study_currency,
                'study_start_date'               => $original->study_start_date,
                'study_end_date'                 => $original->study_end_date,
                'operation_start_date'           => $original->operation_start_date,
                'duration_years'                 => $original->duration_years,
                'corporate_tax_rate'             => $original->corporate_tax_rate,
                'perpetual_growth_rate_pct'      => $original->perpetual_growth_rate_pct,
                'required_investment_return_pct' => $original->required_investment_return_pct,
                'general_assumptions'            => $original->general_assumptions,
                'products'                       => $original->products,
                'projections'                    => $original->projections,
                'manpower_data'                  => $original->manpower_data,
                'expenses_data'                  => $original->expenses_data,
                'fixed_assets_data'              => $original->fixed_assets_data,
                // the assets bought for each new employee and the capital entered on the results page are inputs too
                // (they used to be left out of the copy — fix O2)
                'per_employee_assets_data'       => $original->per_employee_assets_data,
                'extra_equity_injections'        => $original->extra_equity_injections,
                'opening_balance'                => $original->opening_balance,
                'new_branch_assets_data'         => $original->new_branch_assets_data,
                // Do NOT copy calculated results
                'writeups'                       => null,
                'created_by'                     => auth()->id(),
                'updated_by'                     => auth()->id(),
                'created_at'                     => now(),
                'updated_at'                     => now(),
            ]);

            // Copy the input rows and settings of every section (not results). The microfinance settings, new branches,
            // branch expenses and statuses, securitization and sukuk issuance used to be left behind (fix O2).
            $inputTables = [
                'leasing_projection_rows',
                'ijara_projection_rows',
                'direct_factoring_projection_rows',
                'reverse_factoring_projection_rows',
                'portfolio_mortgage_projection_rows',
                'consumer_finance_projection_rows',
                'sukuk_projection_rows',
                'sukuk_issuance_projection_rows',
                'microfinance_projection_rows',
                'microfinance_projection_configs',
                'microfinance_funding_configs',
                'microfinance_new_branch_configs',
                'microfinance_branch_expenses',
                'securitization_configs',
                'manpower_projection_rows',
            ];

            foreach ($inputTables as $table) {
                if (!DB::getSchemaBuilder()->hasTable($table)) continue;
                $rows = DB::table($table)->where('study_id', $studyId)->get();
                foreach ($rows as $row) {
                    $data = (array) $row;
                    unset($data['id']);
                    $data['study_id'] = $newId;
                    DB::table($table)->insert($data);
                }
            }

            // Copy section statuses — keep is_saved, reset is_calculated
            $statuses = DB::table('study_section_statuses')->where('study_id', $studyId)->get();
            foreach ($statuses as $status) {
                DB::table('study_section_statuses')->insert([
                    'study_id'            => $newId,
                    'section'             => $status->section,
                    'is_saved'            => $status->is_saved,
                    'is_calculated'       => false,
                    'needs_recalculation' => $status->is_saved ? true : false,
                    'created_at'          => now(),
                    'updated_at'          => now(),
                ]);
            }

            // Copy the microfinance branch statuses the same way — saved stays saved, nothing is calculated yet
            foreach (DB::table('microfinance_branch_planning_statuses')->where('study_id', $studyId)->get() as $status) {
                DB::table('microfinance_branch_planning_statuses')->insert([
                    'study_id'            => $newId,
                    'branch_id'           => $status->branch_id,
                    'is_saved'            => $status->is_saved,
                    'is_calculated'       => false,
                    'needs_recalculation' => (bool) $status->is_saved,
                    'last_saved_at'       => $status->last_saved_at,
                    'created_at'          => now(),
                    'updated_at'          => now(),
                ]);
            }

            // Copy opening balance
            $ob = DB::table('study_opening_balances')->where('financial_study_id', $studyId)->first();
            if ($ob) {
                $obData = (array) $ob;
                unset($obData['id']);
                $obData['financial_study_id'] = $newId;
                $obData['created_at']         = now();
                $obData['updated_at']         = now();
                DB::table('study_opening_balances')->insert($obData);
            }
        });

        return redirect()
            ->route('company.financial-studies.index', $companyId)
            ->with('success', "Study duplicated as \"{$request->name}\" — please re-run calculations.");
    }
}