<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Services\CompanySubscriptionService;
use Illuminate\Http\Request;
use Inertia\Inertia;

class CompanyController extends Controller
{
    /**
     * NOT NULL columns the form may send empty ("— Select Month —", "— Select —", a cleared Country field): empty takes
     * the column's own default. fiscal_year_start is the enum '01' … '12', written as its month number (1 = '01').
     */
    private const EMPTY_SETTING_DEFAULTS = [
        'fiscal_year_start' => 1,
        'currency'          => 'EGP',
        'country'           => 'Egypt',
    ];

    // ── Index — List all companies ──────────────────────────────────────────────
    public function index()
    {
        $subscriptionService = app(CompanySubscriptionService::class);

        $companies = Company::withCount('users')
            ->with('parent:id,name')
            ->orderBy('name')
            ->get()
            ->map(function (Company $company) use ($subscriptionService) {
                $status = $subscriptionService->status($company);

                return [
                    ...$company->toArray(),
                    ...$status,
                ];
            });

        return Inertia::render('Companies/Index', [
            'companies' => $companies,
            'warningDays' => (int) config('subscription.warning_days'),
            'displayDaysPerMonth' => (int) config('subscription.display_days_per_month'),
        ]);
    }

    // ── Create form ─────────────────────────────────────────────────────────────
    public function create()
    {
        $parents = Company::orderBy('name')->get(['id', 'name']);

        return Inertia::render('Companies/Create', [
            'parents'        => $parents,
            'productTypes'   => $this->productTypeOptions(),
            'featureOptions' => $this->featureOptions(),
        ]);
    }

    // ── Store ───────────────────────────────────────────────────────────────────
    public function store(Request $request)
    {
        $data = $request->validate([
            'name'                => 'required|string|max:255',
            'trade_name'          => 'nullable|string|max:255',
            'legal_structure'     => 'nullable|string|max:100',
            'product_types'       => 'nullable|array',
            'product_types.*'     => 'string',
            'enabled_features'    => 'nullable|array',
            'enabled_features.*'  => 'string',
            'fiscal_year_start'   => 'nullable|integer|min:1|max:12',
            'currency'            => 'nullable|string|max:10',
            'country'             => 'nullable|string|max:100',
            'city'                => 'nullable|string|max:100',
            'phone'               => 'nullable|string|max:50',
            'email'               => 'nullable|email|max:255',
            'website'             => 'nullable|url|max:255',
            'established_year'    => 'nullable|integer|min:1900|max:2100',
            'parent_id'           => 'nullable|exists:companies,id',
            'notes'               => 'nullable|string',
            'is_active'           => 'boolean',
            'subscription_start_date' => 'nullable|date|required_with:subscription_duration_months',
            'subscription_duration_months' => [
                'nullable',
                'integer',
                'required_with:subscription_start_date',
                'min:' . (int) config('subscription.min_duration_months'),
                'max:' . (int) config('subscription.max_duration_months'),
            ],
        ]);

        $data['product_types']    = $data['product_types']    ?? [];
        $data['enabled_features'] = $data['enabled_features'] ?? $this->allFeatureKeys();
        $data['is_active']        = $data['is_active']        ?? true;
        $data = $this->applyEmptySettingDefaults($data);
        $data = $this->applySubscriptionPayload($data);

        Company::create($data);

        return redirect()->route('companies.index')
            ->with('success', 'Company created successfully.');
    }

    // ── Show ────────────────────────────────────────────────────────────────────
    public function show(Company $company)
    {
        $company->load([
            'parent:id,name',
            'subsidiaries:id,name,legal_structure,is_active',
            'users:id,name,email,job_title,is_active,company_id',
        ]);

        return Inertia::render('Companies/Show', [
            'company' => $company,
        ]);
    }

    // ── Edit form ───────────────────────────────────────────────────────────────
    public function edit(Company $company)
    {
        $parents = Company::where('id', '!=', $company->id)
            ->orderBy('name')
            ->get(['id', 'name']);

        return Inertia::render('Companies/Edit', [
            'company'        => $company,
            'parents'        => $parents,
            'productTypes'   => $this->productTypeOptions(),
            'featureOptions' => $this->featureOptions(),
        ]);
    }

    // ── Update ──────────────────────────────────────────────────────────────────
    public function update(Request $request, Company $company)
    {
        $data = $request->validate([
            'name'                => 'required|string|max:255',
            'trade_name'          => 'nullable|string|max:255',
            'legal_structure'     => 'nullable|string|max:100',
            'product_types'       => 'nullable|array',
            'product_types.*'     => 'string',
            'enabled_features'    => 'nullable|array',
            'enabled_features.*'  => 'string',
            'fiscal_year_start'   => 'nullable|integer|min:1|max:12',
            'currency'            => 'nullable|string|max:10',
            'country'             => 'nullable|string|max:100',
            'city'                => 'nullable|string|max:100',
            'phone'               => 'nullable|string|max:50',
            'email'               => 'nullable|email|max:255',
            'website'             => 'nullable|url|max:255',
            'established_year'    => 'nullable|integer|min:1900|max:2100',
            'parent_id'           => 'nullable|exists:companies,id',
            'notes'               => 'nullable|string',
            'is_active'           => 'boolean',
            'subscription_start_date' => 'nullable|date|required_with:subscription_duration_months',
            'subscription_duration_months' => [
                'nullable',
                'integer',
                'required_with:subscription_start_date',
                'min:' . (int) config('subscription.min_duration_months'),
                'max:' . (int) config('subscription.max_duration_months'),
            ],
        ]);

        $data['product_types']    = $data['product_types']    ?? [];
        $data['enabled_features'] = $data['enabled_features'] ?? $this->allFeatureKeys();
        $data = $this->applyEmptySettingDefaults($data);
        $data = $this->applySubscriptionPayload($data);

        $company->update($data);

        return redirect()->route('companies.index')
            ->with('success', 'Company updated successfully.');
    }

    // ── Destroy ─────────────────────────────────────────────────────────────────
    public function destroy(Company $company)
    {
        if ($company->users()->count() > 0) {
            return back()->with('error', 'Cannot delete a company that has users assigned to it.');
        }

        $company->delete();

        return redirect()->route('companies.index')
            ->with('success', 'Company deleted.');
    }

    // ── Helpers ─────────────────────────────────────────────────────────────────
    private function productTypeOptions(): array
    {
        return [
            ['value' => 'leasing',            'label' => 'Leasing'],
            ['value' => 'direct_factoring',    'label' => 'Direct Factoring'],
            ['value' => 'reverse_factoring',   'label' => 'Reverse Factoring'],
            ['value' => 'ijara_mortgage',      'label' => 'Ijara Mortgage'],
            ['value' => 'portfolio_mortgage',  'label' => 'Portfolio Mortgage'],
            ['value' => 'micro_finance',       'label' => 'Micro Finance'],
            ['value' => 'consumer_finance',    'label' => 'Consumer Finance'],
            ['value' => 'sukuk',               'label' => 'Sukuk'],
            ['value' => 'securitization',      'label' => 'Securitization'],
        ];
    }

    private function featureOptions(): array
    {
        return [
            // Analysis group
            ['value' => 'sales_analysis',     'label' => 'Sales Analysis',               'group' => 'Analysis'],
            ['value' => 'revenues_analysis',   'label' => 'Revenues Analysis',            'group' => 'Analysis'],
            ['value' => 'expenses_analysis',   'label' => 'Expenses Analysis / Profitability', 'group' => 'Analysis'],
            ['value' => 'financial_statements','label' => 'Financial Statements / KPIs',  'group' => 'Analysis'],
            // Planning group
            ['value' => 'financial_studies',   'label' => 'Financial Studies',            'group' => 'Planning'],
            ['value' => 'projects_tasks',      'label' => 'Projects & Tasks',             'group' => 'Planning'],
            ['value' => 'statistica',          'label' => 'Statistica',                   'group' => 'Planning'],
            // Tools group
            ['value' => 'loan_calculator',     'label' => 'Loan Calculator',              'group' => 'Tools'],
            ['value' => 'discount_calculator', 'label' => 'Discount Calculator',          'group' => 'Tools'],
            ['value' => 'product_mix',         'label' => 'Best Product Mix',             'group' => 'Tools'],
            ['value' => 'credit_rating',       'label' => 'Portfolio Credit Rating',      'group' => 'Tools'],
            ['value' => 'customer_credit',     'label' => 'Customer Credit Rating',       'group' => 'Tools'],
            // Settings is always visible — not listed here
        ];
    }

    private function allFeatureKeys(): array
    {
        return array_column($this->featureOptions(), 'value');
    }

    /** A setting the request sent empty takes its column's default; one it did not send is left as it is. */
    private function applyEmptySettingDefaults(array $data): array
    {
        foreach (self::EMPTY_SETTING_DEFAULTS as $column => $default) {
            if (array_key_exists($column, $data) && ($data[$column] === null || $data[$column] === '')) {
                $data[$column] = $default;
            }
        }

        return $data;
    }

    private function applySubscriptionPayload(array $data): array
    {
        $startDate = $data['subscription_start_date'] ?? null;
        $duration = $data['subscription_duration_months'] ?? null;

        if (!$startDate || !$duration) {
            $data['subscription_start_date'] = null;
            $data['subscription_duration_months'] = null;
            $data['subscription_end_date'] = null;

            return $data;
        }

        $service = app(CompanySubscriptionService::class);
        $endDate = $service->calculateEndDate($startDate, (int) $duration);

        $data['subscription_end_date'] = $endDate->toDateString();

        return $data;
    }
}