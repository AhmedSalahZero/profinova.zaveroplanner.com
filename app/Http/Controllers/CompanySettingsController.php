<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\LeasingProduct;
use App\Models\ConsumerFinanceProduct;
use App\Models\MicrofinanceProduct;
use App\Models\ManpowerDepartment;
use App\Models\ManpowerTitle;
use App\Models\ExpenseCategory;
use App\Models\ExpenseItem;
use App\Models\FixedAssetSetting;
use App\Models\CompanyBranch;
use App\Models\BranchCategoryHistory;
use App\Models\CustomerCreditSetting;
use App\Models\CustomerCreditKpiSetting;
use Illuminate\Http\Request;
use Inertia\Inertia;

class CompanySettingsController extends Controller
{
    // ═══════════════════════════════════════════════════════════════════
    // MAIN PAGE — load all settings for a company
    // ═══════════════════════════════════════════════════════════════════
    public function index(Company $company)
    {
        $this->authorizeCompany($company);

        return Inertia::render('CompanySettings/Index', [
            'company'             => $company,
            'leasingProducts'     => LeasingProduct::where('company_id', $company->id)->orderBy('sort_order')->orderBy('id')->get(),
            'consumerProducts'    => ConsumerFinanceProduct::where('company_id', $company->id)->orderBy('sort_order')->orderBy('id')->get(),
            'microfinanceProducts'=> MicrofinanceProduct::where('company_id', $company->id)->orderBy('sort_order')->orderBy('id')->get(),
            'departments'         => ManpowerDepartment::where('company_id', $company->id)->with('titles')->orderBy('sort_order')->orderBy('id')->get(),
            'branchTitles'        => ManpowerTitle::where('company_id', $company->id)->where('is_branch_title', true)->orderBy('sort_order')->get(),
            'expenseCategories'   => ExpenseCategory::where('company_id', $company->id)->with('items')->orderBy('sort_order')->orderBy('id')->get(),
            'fixedAssets'         => FixedAssetSetting::where('company_id', $company->id)->orderBy('sort_order')->orderBy('id')->get(),
            'branches'            => CompanyBranch::where('company_id', $company->id)->with('categoryHistory')->orderBy('sort_order')->orderBy('id')->get(),
            'costCenters'         => $this->costCenters(),
            'defaultLeasingProducts' => $this->defaultLeasingProducts(),
            'customerCreditWeights'  => CustomerCreditSetting::where('company_id', $company->id)
                ->get()
                ->groupBy('product_type'),
            'customerCreditKpis'     => CustomerCreditKpiSetting::where('company_id', $company->id)
                ->orderBy('sort_order')
                ->get(),
        ]);
    }

    // ─── SEED DEFAULTS ────────────────────────────────────────────────
    // Seeds the FRA-defined leasing product list.
    // Always seeds regardless of product_types — user can delete unwanted items.
    // Safe to run multiple times — skips if already seeded.
    public function seedDefaults(Company $company)
    {
        $this->authorizeCompany($company);

        $seeded = 0;

        // ── Leasing Products (FRA list) ───────────────────────────────
        if (LeasingProduct::where('company_id', $company->id)->count() === 0) {
            foreach ($this->defaultLeasingProducts() as $i => $name) {
                LeasingProduct::create([
                    'company_id'  => $company->id,
                    'name'        => $name,
                    'is_default'  => true,
                    'is_active'   => true,
                    'sort_order'  => $i,
                ]);
            }
            $seeded++;
        }

        $message = $seeded > 0
            ? 'FRA default leasing products seeded successfully.'
            : 'Leasing products already exist — nothing was added.';

        return back()->with('success', $message);
    }

    // ═══════════════════════════════════════════════════════════════════
    // LEASING PRODUCTS
    // ═══════════════════════════════════════════════════════════════════
    public function storeLeasingProduct(Request $request, Company $company)
    {
        $this->authorizeCompany($company);
        $data = $request->validate(['name' => 'required|string|max:255']);

        $product = LeasingProduct::create([
            'company_id' => $company->id,
            'name'       => $data['name'],
            'sort_order' => LeasingProduct::where('company_id', $company->id)->max('sort_order') + 1,
        ]);

        return back()->with('success', 'Leasing product added.');
    }

    public function updateLeasingProduct(Request $request, Company $company, LeasingProduct $product)
    {
        $this->authorizeCompany($company);
        $data = $request->validate([
            'name'      => 'required|string|max:255',
            'is_active' => 'boolean',
        ]);
        $product->update($data);
        return back()->with('success', 'Leasing product updated.');
    }

    public function destroyLeasingProduct(Company $company, LeasingProduct $product)
    {
        $this->authorizeCompany($company);
        $product->delete();
        return back()->with('success', 'Leasing product removed.');
    }

    // ═══════════════════════════════════════════════════════════════════
    // CONSUMER FINANCE PRODUCTS
    // ═══════════════════════════════════════════════════════════════════
    public function storeConsumerProduct(Request $request, Company $company)
    {
        $this->authorizeCompany($company);
        $data = $request->validate(['name' => 'required|string|max:255']);
        ConsumerFinanceProduct::create(['company_id' => $company->id, 'name' => $data['name']]);
        return back()->with('success', 'Consumer finance product added.');
    }

    public function updateConsumerProduct(Request $request, Company $company, ConsumerFinanceProduct $product)
    {
        $this->authorizeCompany($company);
        $data = $request->validate(['name' => 'required|string|max:255', 'is_active' => 'boolean']);
        $product->update($data);
        return back()->with('success', 'Consumer finance product updated.');
    }

    public function destroyConsumerProduct(Company $company, ConsumerFinanceProduct $product)
    {
        $this->authorizeCompany($company);
        $product->delete();
        return back()->with('success', 'Consumer finance product removed.');
    }

    // ═══════════════════════════════════════════════════════════════════
    // MICROFINANCE PRODUCTS
    // ═══════════════════════════════════════════════════════════════════
    public function storeMicrofinanceProduct(Request $request, Company $company)
    {
        $this->authorizeCompany($company);
        $data = $request->validate(['name' => 'required|string|max:255']);
        MicrofinanceProduct::create(['company_id' => $company->id, 'name' => $data['name']]);
        return back()->with('success', 'Microfinance product added.');
    }

    public function updateMicrofinanceProduct(Request $request, Company $company, MicrofinanceProduct $product)
    {
        $this->authorizeCompany($company);
        $data = $request->validate(['name' => 'required|string|max:255', 'is_active' => 'boolean']);
        $product->update($data);
        return back()->with('success', 'Microfinance product updated.');
    }

    public function destroyMicrofinanceProduct(Company $company, MicrofinanceProduct $product)
    {
        $this->authorizeCompany($company);
        $product->delete();
        return back()->with('success', 'Microfinance product removed.');
    }

    // ═══════════════════════════════════════════════════════════════════
    // MANPOWER — DEPARTMENTS
    // ═══════════════════════════════════════════════════════════════════
    public function storeDepartment(Request $request, Company $company)
    {
        $this->authorizeCompany($company);
        $data = $request->validate([
            'department_name' => 'required|string|max:255',
            'cost_center'     => 'required|in:cost_of_service,opex,sales_marketing,admin_general',
        ]);
        ManpowerDepartment::create(['company_id' => $company->id] + $data);
        return back()->with('success', 'Department added.');
    }

    public function updateDepartment(Request $request, Company $company, ManpowerDepartment $department)
    {
        $this->authorizeCompany($company);
        $data = $request->validate([
            'department_name' => 'required|string|max:255',
            'cost_center'     => 'required|in:cost_of_service,opex,sales_marketing,admin_general',
        ]);
        $department->update($data);
        return back()->with('success', 'Department updated.');
    }

    public function destroyDepartment(Company $company, ManpowerDepartment $department)
    {
        $this->authorizeCompany($company);
        $department->delete(); // titles cascade
        return back()->with('success', 'Department removed.');
    }

    // ═══════════════════════════════════════════════════════════════════
    // MANPOWER — TITLES
    // ═══════════════════════════════════════════════════════════════════
    public function storeTitle(Request $request, Company $company)
    {
        $this->authorizeCompany($company);
        $data = $request->validate([
            'title_name'              => 'required|string|max:255',
            'cost_center'             => 'required|in:cost_of_service,opex,sales_marketing,admin_general',
            'manpower_department_id'  => 'nullable|exists:manpower_departments,id',
            'is_branch_title'         => 'boolean',
        ]);
        ManpowerTitle::create(['company_id' => $company->id] + $data);
        return back()->with('success', 'Title added.');
    }

    public function updateTitle(Request $request, Company $company, ManpowerTitle $title)
    {
        $this->authorizeCompany($company);
        $data = $request->validate([
            'title_name'  => 'required|string|max:255',
            'cost_center' => 'required|in:cost_of_service,opex,sales_marketing,admin_general',
        ]);
        $title->update($data);
        return back()->with('success', 'Title updated.');
    }

    public function destroyTitle(Company $company, ManpowerTitle $title)
    {
        $this->authorizeCompany($company);
        $title->delete();
        return back()->with('success', 'Title removed.');
    }

    // ═══════════════════════════════════════════════════════════════════
    // EXPENSE CATEGORIES
    // ═══════════════════════════════════════════════════════════════════
    public function storeExpenseCategory(Request $request, Company $company)
    {
        $this->authorizeCompany($company);
        $data = $request->validate([
            'category_name' => 'required|string|max:255',
            'cost_center'   => 'required|in:cost_of_service,opex,sales_marketing,admin_general',
        ]);
        ExpenseCategory::create(['company_id' => $company->id] + $data);
        return back()->with('success', 'Expense category added.');
    }

    public function updateExpenseCategory(Request $request, Company $company, ExpenseCategory $category)
    {
        $this->authorizeCompany($company);
        $data = $request->validate([
            'category_name' => 'required|string|max:255',
            'cost_center'   => 'required|in:cost_of_service,opex,sales_marketing,admin_general',
        ]);
        $category->update($data);
        return back()->with('success', 'Expense category updated.');
    }

    public function destroyExpenseCategory(Company $company, ExpenseCategory $category)
    {
        $this->authorizeCompany($company);
        $category->delete(); // items cascade
        return back()->with('success', 'Expense category removed.');
    }

    // ═══════════════════════════════════════════════════════════════════
    // EXPENSE ITEMS
    // ═══════════════════════════════════════════════════════════════════
    public function storeExpenseItem(Request $request, Company $company, ExpenseCategory $category)
    {
        $this->authorizeCompany($company);
        $data = $request->validate([
            'item_name'           => 'required|string|max:255',
            'coa_code'            => 'nullable|string|max:100',
            'is_employee_expense' => 'boolean',
            'is_branch_expense'   => 'boolean',
        ]);
        ExpenseItem::create([
            'company_id'          => $company->id,
            'expense_category_id' => $category->id,
            'is_employee_expense' => $data['is_employee_expense'] ?? false,
            'is_branch_expense'   => $data['is_branch_expense']   ?? false,
        ] + $data);
        return back()->with('success', 'Expense item added.');
    }

    public function updateExpenseItem(Request $request, Company $company, ExpenseItem $item)
    {
        $this->authorizeCompany($company);
        $data = $request->validate([
            'item_name'           => 'required|string|max:255',
            'coa_code'            => 'nullable|string|max:100',
            'is_active'           => 'boolean',
            'is_employee_expense' => 'boolean',
            'is_branch_expense'   => 'boolean',
        ]);
        $item->update($data);
        return back()->with('success', 'Expense item updated.');
    }

    public function destroyExpenseItem(Company $company, ExpenseItem $item)
    {
        $this->authorizeCompany($company);
        $item->delete();
        return back()->with('success', 'Expense item removed.');
    }

       
    // ═══════════════════════════════════════════════════════════════════
// FIXED ASSETS
// ═══════════════════════════════════════════════════════════════════
public function storeFixedAsset(Request $request, Company $company)
{
    $this->authorizeCompany($company);
    $data = $request->validate([
        'asset_name'        => 'required|string|max:255',
        'is_employee_asset' => 'boolean',
        'is_branch_asset'   => 'boolean',
    ]);
    FixedAssetSetting::create([
        'company_id'        => $company->id,
        'asset_name'        => $data['asset_name'],
        'asset_type'        => 'general',
        'is_employee_asset' => $data['is_employee_asset'] ?? false,
        'is_branch_asset'   => $data['is_branch_asset']   ?? false,
    ]);
    return back()->with('success', 'Fixed asset added.');
}

public function updateFixedAsset(Request $request, Company $company, FixedAssetSetting $asset)
{
    $this->authorizeCompany($company);
    $data = $request->validate([
        'asset_name'        => 'required|string|max:255',
        'is_employee_asset' => 'boolean',
        'is_branch_asset'   => 'boolean',
        'is_active'         => 'boolean',
    ]);
    $asset->update($data);
    return back()->with('success', 'Fixed asset updated.');
}

public function destroyFixedAsset(Company $company, FixedAssetSetting $asset)
{
    $this->authorizeCompany($company);
    $asset->delete();
    return back()->with('success', 'Fixed asset removed.');
}
 
        // ═══════════════════════════════════════════════════════════════════
    // MICROFINANCE BRANCHES
    // ═══════════════════════════════════════════════════════════════════
    public function storeBranch(Request $request, Company $company)
    {
        $this->authorizeCompany($company);
        $data = $request->validate([
            'branch_name' => 'required|string|max:255',
            'location'    => 'nullable|string|max:255',
            'category'    => 'required|string|max:10',
            'start_date'  => 'required|date',
        ]);

        $branch = CompanyBranch::create(['company_id' => $company->id] + $data);

        // Record initial category
        BranchCategoryHistory::create([
            'company_branch_id' => $branch->id,
            'category'          => $branch->category,
            'effective_from'    => $branch->start_date,
            'changed_by'        => auth()->user()->name,
        ]);

        return back()->with('success', 'Microfinance branch added.');
    }

    public function updateBranch(Request $request, Company $company, CompanyBranch $branch)
    {
        $this->authorizeCompany($company);
        $data = $request->validate([
            'branch_name'    => 'required|string|max:255',
            'location'       => 'nullable|string|max:255',
            'category'       => 'required|string|max:10',
            'start_date'     => 'required|date',
            'effective_from' => 'nullable|date',
            'is_active'      => 'boolean',
        ]);

        // If category changed, record history
        if ($branch->category !== $data['category']) {
            BranchCategoryHistory::create([
                'company_branch_id' => $branch->id,
                'category'          => $data['category'],
                'effective_from'    => $data['effective_from'] ?? now()->toDateString(),
                'changed_by'        => auth()->user()->name,
            ]);
        }

        $branch->update(\Arr::except($data, ['effective_from']));
        return back()->with('success', 'Microfinance branch updated.');
    }

    public function destroyBranch(Company $company, CompanyBranch $branch)
    {
        $this->authorizeCompany($company);
        $branch->delete();
        return back()->with('success', 'Microfinance branch removed.');
    }

    // ═══════════════════════════════════════════════════════════════════
    // HELPERS
    // ═══════════════════════════════════════════════════════════════════
    private function authorizeCompany(Company $company): void
    {
        $user = auth()->user();
        if (!$user->is_super_admin && $user->company_id !== $company->id) {
            abort(403);
        }
    }

    public function costCenters(): array
    {
        return [
            ['value' => 'cost_of_service',  'label' => 'Cost of Service'],
            ['value' => 'opex',             'label' => 'OPEX'],
            ['value' => 'sales_marketing',  'label' => 'Sales & Marketing'],
            ['value' => 'admin_general',    'label' => 'Administration & General'],
        ];
    }

    public function defaultLeasingProducts(): array
    {
        return [
            'Real Estate',
            'Machines & Equipment',
            'Commercial Trucks',
            'Production Lines',
            'Private Cars',
            'Office Equipment',
            'Intangible Assets',
            'Heavy Equipment',
            'Vessels',
            'Airplanes',
            'Others',
        ];
    }

    // ═══════════════════════════════════════════════════════════════════
    // CUSTOMER CREDIT RATING — SCORECARD WEIGHTS
    // ═══════════════════════════════════════════════════════════════════
    public function saveCustomerCreditWeights(Request $request, Company $company)
    {
        $this->authorizeCompany($company);

        $data = $request->validate([
            'product_type'       => 'required|string',
            'weights'            => 'required|array',
            'weights.*.key'      => 'required|string',
            'weights.*.layer'    => 'required|string',
            'weights.*.weight'   => 'required|numeric|min:0|max:100',
        ]);

        foreach ($data['weights'] as $w) {
            CustomerCreditSetting::updateOrCreate(
                [
                    'company_id'    => $company->id,
                    'product_type'  => $data['product_type'],
                    'criterion_key' => $w['key'],
                ],
                [
                    'layer'  => $w['layer'],
                    'weight' => $w['weight'],
                ]
            );
        }

        return back()->with('success', 'Scorecard weights saved.');
    }

    // ═══════════════════════════════════════════════════════════════════
    // CUSTOMER CREDIT RATING — KPI THRESHOLDS
    // ═══════════════════════════════════════════════════════════════════
    public function saveCustomerCreditKpis(Request $request, Company $company)
    {
        $this->authorizeCompany($company);

        $data = $request->validate([
            'kpis'                      => 'required|array',
            'kpis.*.kpi_key'            => 'required|string|max:100',
            'kpis.*.kpi_label'          => 'required|string|max:255',
            'kpis.*.threshold_operator' => 'required|in:gte,lte',
            'kpis.*.threshold_value'    => 'required|numeric',
            'kpis.*.unit'               => 'nullable|string|max:50',
            'kpis.*.is_active'          => 'boolean',
        ]);

        foreach ($data['kpis'] as $i => $kpi) {
            CustomerCreditKpiSetting::updateOrCreate(
                ['company_id' => $company->id, 'kpi_key' => $kpi['kpi_key']],
                [
                    'kpi_label'          => $kpi['kpi_label'],
                    'threshold_operator' => $kpi['threshold_operator'],
                    'threshold_value'    => $kpi['threshold_value'],
                    'unit'               => $kpi['unit'] ?? '',
                    'is_active'          => $kpi['is_active'] ?? true,
                    'sort_order'         => $i,
                ]
            );
        }

        return back()->with('success', 'KPI thresholds saved.');
    }
}