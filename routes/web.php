<?php

use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\CompanyController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\UserTaskController;
use App\Http\Controllers\StatisticaController;
use App\Http\Controllers\FinancialStudyController;
use App\Http\Controllers\OpeningBalanceController;
use App\Http\Controllers\SalesAnalysisController;
use App\Http\Controllers\SalesDashboardController;
use App\Http\Controllers\ExpenseAnalysisController;
use App\Http\Controllers\ProfitabilityController;
use App\Http\Controllers\FinancialStatementController;
use App\Http\Controllers\KpiController;
use App\Http\Controllers\ProjectController;
use App\Http\Controllers\CompanySettingsController;
use App\Http\Controllers\LoanEngineController;
use App\Http\Controllers\LeasingProjectionController;
use App\Http\Controllers\IjaraProjectionController;
use App\Http\Controllers\ReverseFactoringProjectionController;
use App\Http\Controllers\DirectFactoringController;
use App\Http\Controllers\PortfolioMortgageController;
use App\Http\Controllers\MicrofinanceProjectionController;
use App\Http\Controllers\ConsumerFinanceProjectionController;
use App\Http\Controllers\SukukProjectionController;
use App\Http\Controllers\SecuritizationController;
use App\Http\Controllers\ManpowerProjectionController;
use App\Http\Controllers\FinancialResultsController;
use App\Http\Controllers\DiscountCalculatorController;
use App\Http\Controllers\ProductMixController;
use App\Http\Controllers\RevenuesAnalysisController;
use App\Http\Controllers\RevenuesDashboardController;
use App\Http\Controllers\CreditRatingController;
use App\Http\Controllers\CustomerCreditRatingController;
use App\Http\Controllers\ValuationController;
use App\Http\Controllers\CompanySubscriptionStatusController;


// ══════════════════════════════════════════════════════
// PUBLIC — Welcome / Login redirect
// ══════════════════════════════════════════════════════
Route::get('/', function () {
    if (auth()->check()) {
        return redirect()->route('dashboard');
    }
    return redirect()->route('login');
});

// ══════════════════════════════════════════════════════
// AUTHENTICATED ROUTES
// ══════════════════════════════════════════════════════
Route::middleware(['auth', 'verified', 'subscription.active'])->group(function () {

    // ── Dashboard ──────────────────────────────────────
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

    // ── Profile ────────────────────────────────────────
    Route::prefix('profile')->name('profile.')->group(function () {
        Route::get('/',    [ProfileController::class, 'edit'])->name('edit');
        Route::patch('/',  [ProfileController::class, 'update'])->name('update');
        Route::delete('/', [ProfileController::class, 'destroy'])->name('destroy');
    });

    // ── Theme Toggle ───────────────────────────────────
    Route::post('/theme', function () {
        $theme = request('theme', 'dark');
        auth()->user()->update(['theme' => $theme]);
        return response()->json(['theme' => $theme]);
    })->name('theme.toggle');

    Route::get('/subscription/status', CompanySubscriptionStatusController::class)
        ->name('subscription.status');

    // ══════════════════════════════════════════════════════
    // SUPER ADMIN — Company Management
    // ══════════════════════════════════════════════════════
    Route::prefix('companies')->name('companies.')->group(function () {
        // Everything here is the super admin's…
        Route::middleware('super.admin')->group(function () {
            Route::get('/',                [CompanyController::class, 'index'])->name('index');
            Route::get('/create',          [CompanyController::class, 'create'])->name('create');
            Route::post('/',               [CompanyController::class, 'store'])->name('store');
            Route::get('/{company}/edit',  [CompanyController::class, 'edit'])->name('edit');
            Route::put('/{company}',       [CompanyController::class, 'update'])->name('update');
            Route::delete('/{company}',    [CompanyController::class, 'destroy'])->name('destroy');
        });

        // …except opening a company page, which the members of that company may do (declared after /create on purpose).
        Route::get('/{company}',       [CompanyController::class, 'show'])->middleware('company.access')->name('show');
    });

    // ══════════════════════════════════════════════════════
    // SUPER ADMIN — User Management
    // ══════════════════════════════════════════════════════
    Route::prefix('users')->name('users.')->group(function () {
        Route::get('/',               [UserController::class, 'index'])->name('index');
        Route::get('/create',         [UserController::class, 'create'])->name('create');
        Route::post('/',              [UserController::class, 'store'])->name('store');
        Route::get('/{user}/edit',    [UserController::class, 'edit'])->name('edit');
        Route::put('/{user}',         [UserController::class, 'update'])->name('update');
        Route::delete('/{user}',      [UserController::class, 'destroy'])->name('destroy');
        Route::patch('/{user}/toggle-active', [UserController::class, 'toggleActive'])->name('toggle-active');
    });

    // ══════════════════════════════════════════════════════
    // COMPANY-SCOPED ROUTES
    // ══════════════════════════════════════════════════════
    Route::prefix('companies/{company}')->name('company.')->middleware(['company.access', 'module.enabled', 'role.permissions'])->group(function () {

        // ── Financial Studies ──────────────────────────
        Route::prefix('financial-studies')->name('financial-studies.')->group(function () {
            Route::get('/api/sales-products',  [FinancialStudyController::class, 'importFromSales'])->name('api.sales-products');
            Route::get('/api/sales-dimension', [FinancialStudyController::class, 'importSalesDimension'])->name('api.sales-dimension');
            Route::get('/api/expense-names',   [FinancialStudyController::class, 'importExpenseNames'])->name('api.expense-names');

            Route::get('/',       [FinancialStudyController::class, 'index'])->name('index');
            Route::get('/create', [FinancialStudyController::class, 'create'])->name('create');
            Route::post('/',      [FinancialStudyController::class, 'store'])->name('store');

            Route::get('/{study}/edit',                  [FinancialStudyController::class, 'edit'])->name('edit');
            Route::put('/{study}',                       [FinancialStudyController::class, 'update'])->name('update');
            Route::delete('/{study}',                    [FinancialStudyController::class, 'destroy'])->name('destroy');
            Route::post('/{study}/set-active',           [FinancialStudyController::class, 'setActiveDashboardStudy'])->name('set-active');
            Route::get('/{study}/general-assumptions',   [FinancialStudyController::class, 'generalAssumptionsStep'])->name('general-assumptions');
            Route::post('/{study}/general-assumptions',  [FinancialStudyController::class, 'saveGeneralAssumptionsStep'])->name('save-general-assumptions');
            Route::get('/{study}/sales',                 [FinancialStudyController::class, 'salesStep'])->name('sales');
            Route::get('/{study}/manpower',              [ManpowerProjectionController::class, 'index'])->name('manpower');
            Route::post('/{study}/manpower',             [ManpowerProjectionController::class, 'save'])->name('save-manpower');
            Route::post('/{study}/manpower/calculate',   [ManpowerProjectionController::class, 'calculate'])->name('manpower.calculate');
            Route::get('/{study}/expenses',              [FinancialStudyController::class, 'expensesStep'])->name('expenses');
            Route::post('/{study}/expenses',             [FinancialStudyController::class, 'saveExpensesStep'])->name('save-expenses');
            Route::get('/{study}/fixed-assets',          [FinancialStudyController::class, 'fixedAssetsStep'])->name('fixed-assets');
            Route::post('/{study}/fixed-assets',         [FinancialStudyController::class, 'saveFixedAssetsStep'])->name('save-fixed-assets');
            Route::get('/{study}/opening-balance',       [OpeningBalanceController::class, 'show'])->name('opening-balance');
            Route::post('/{study}/opening-balance',      [OpeningBalanceController::class, 'store'])->name('save-opening-balance');
            Route::get('/{study}/results',               [FinancialResultsController::class, 'index'])->name('results');
            Route::get('/{study}/results/export',        [FinancialResultsController::class, 'export'])->name('results.export');
            Route::post('/{study}/results/actuals',      [FinancialResultsController::class, 'saveActuals'])->name('results.actuals');
            Route::post('/{study}/results/variance-notes', [FinancialResultsController::class, 'saveVarianceNote'])->name('results.variance-notes');
            Route::get('/{study}/actuals',               [FinancialResultsController::class, 'actualsPage'])->name('actuals');
            Route::get('/{study}/variance',              [FinancialResultsController::class, 'variancePage'])->name('variance');
            Route::post('/{study}/results/extra-equity', [FinancialResultsController::class, 'saveExtraEquity'])->name('results.extra-equity');
            Route::post('/{study}/writeup',              [FinancialStudyController::class, 'saveWriteup'])->name('save-writeup');
            Route::get('/{study}/report',                [FinancialStudyController::class, 'reportPage'])->name('report');
            Route::post('/{study}/copy',                 [FinancialStudyController::class, 'copy'])->name('copy');
            Route::get('/{study}/section-status',        [FinancialStudyController::class, 'sectionStatus'])->name('section-status');
            // ── Valuation ──────────────────────────────────────────────────────
            Route::get('/{study}/valuation', [ValuationController::class, 'index'])->name('valuation');

            // ── Sales Projections ──────────────────────
            Route::prefix('{study}/sales')->name('sales-projection.')->group(function () {

                // ── Leasing ───────────────────────────────────────────────────
                Route::get('/leasing',               [LeasingProjectionController::class, 'index'])->name('leasing');
                Route::post('/leasing',              [LeasingProjectionController::class, 'save'])->name('leasing.save');
                Route::post('/leasing/calculate',    [LeasingProjectionController::class, 'calculate'])->name('leasing.calculate');
                Route::get('/leasing/report',        [LeasingProjectionController::class, 'loanReport'])->name('leasing.report');
                Route::get('/leasing/report/export', [LeasingProjectionController::class, 'loanExport'])->name('leasing.report.export');

                Route::get('/api/disbursements',     [LeasingProjectionController::class, 'disbursementsApi'])->name('api.disbursements');

                // ── Direct Factoring ──────────────────────────────────────────
                Route::get('/direct-factoring',               [DirectFactoringController::class, 'index'])->name('direct-factoring');
                Route::post('/direct-factoring',              [DirectFactoringController::class, 'save'])->name('direct-factoring.save');
                Route::post('/direct-factoring/calculate',    [DirectFactoringController::class, 'calculate'])->name('direct-factoring.calculate');
                Route::get('/direct-factoring/report',        [DirectFactoringController::class, 'loanReport'])->name('direct-factoring.report');
                Route::get('/direct-factoring/report/export', [DirectFactoringController::class, 'loanExport'])->name('direct-factoring.report.export');

                // ── Reverse Factoring ─────────────────────────────────────────
                Route::get('/reverse-factoring',              [ReverseFactoringProjectionController::class, 'index'])->name('reverse-factoring');
                Route::post('/reverse-factoring',             [ReverseFactoringProjectionController::class, 'save'])->name('reverse-factoring.save');
                Route::post('/reverse-factoring/calculate',   [ReverseFactoringProjectionController::class, 'calculate'])->name('reverse-factoring.calculate');
                Route::get('/reverse-factoring/report',       [ReverseFactoringProjectionController::class, 'loanReport'])->name('reverse-factoring.report');
                Route::get('/reverse-factoring/report/export',[ReverseFactoringProjectionController::class, 'loanExport'])->name('reverse-factoring.report.export');

                // ── Ijara Mortgage ────────────────────────────────────────────
                Route::get('/ijara-mortgage',               [IjaraProjectionController::class, 'index'])->name('ijara-mortgage');
                Route::post('/ijara-mortgage',              [IjaraProjectionController::class, 'save'])->name('ijara-mortgage.save');
                Route::post('/ijara-mortgage/calculate',    [IjaraProjectionController::class, 'calculate'])->name('ijara-mortgage.calculate');
                Route::get('/ijara-mortgage/report',        [IjaraProjectionController::class, 'loanReport'])->name('ijara-mortgage.report');
                Route::get('/ijara-mortgage/report/export', [IjaraProjectionController::class, 'loanExport'])->name('ijara-mortgage.report.export');

                // ── Portfolio Mortgage ────────────────────────────────────────
                Route::get('/portfolio-mortgage',            [PortfolioMortgageController::class, 'index'])->name('portfolio-mortgage');
                Route::post('/portfolio-mortgage',           [PortfolioMortgageController::class, 'save'])->name('portfolio-mortgage.save');
                Route::post('/portfolio-mortgage/calculate', [PortfolioMortgageController::class, 'calculate'])->name('portfolio-mortgage.calculate');

                // ── Microfinance ──────────────────────────────────────────────
                Route::get('/microfinance',             [MicrofinanceProjectionController::class, 'index'])->name('microfinance');
                Route::post('/microfinance/save',       [MicrofinanceProjectionController::class, 'save'])->name('microfinance.save');
                Route::post('/microfinance/calculate',  [MicrofinanceProjectionController::class, 'calculate'])->name('microfinance.calculate');
                Route::get('/microfinance/flat-to-decreasing', [MicrofinanceProjectionController::class, 'flatToDecreasingApi'])->name('microfinance.flat-to-decreasing');
                Route::get('/microfinance/branches',    [MicrofinanceProjectionController::class, 'branchPlanningStatus'])->name('microfinance.branch-status');
                Route::get('/microfinance/new-branches',       [MicrofinanceProjectionController::class, 'newBranchesIndex'])->name('microfinance.new-branches');
                Route::post('/microfinance/new-branches/save',      [MicrofinanceProjectionController::class, 'newBranchesSave'])->name('microfinance.new-branches.save');
                Route::post('/microfinance/new-branches/calculate', [MicrofinanceProjectionController::class, 'newBranchesCalculate'])->name('microfinance.new-branches.calculate');
                Route::get('/microfinance/funding',            [MicrofinanceProjectionController::class, 'fundingIndex'])->name('microfinance.funding');
                Route::post('/microfinance/funding/save',      [MicrofinanceProjectionController::class, 'fundingSave'])->name('microfinance.funding.save');
                Route::post('/microfinance/funding/calculate', [MicrofinanceProjectionController::class, 'fundingCalculate'])->name('microfinance.funding.calculate');
                Route::get('/microfinance/funding/report',        [MicrofinanceProjectionController::class, 'fundingLoanReport'])->name('microfinance.funding.report');
                Route::get('/microfinance/funding/report/export', [MicrofinanceProjectionController::class, 'fundingLoanReportExport'])->name('microfinance.funding.report.export');
                Route::get('/microfinance/report',                [MicrofinanceProjectionController::class, 'loanReport'])->name('microfinance.report');
                Route::get('/microfinance/report/export',         [MicrofinanceProjectionController::class, 'loanReportExport'])->name('microfinance.report.export');
                Route::get('/microfinance/new-branches/report',        [MicrofinanceProjectionController::class, 'newBranchesLoanReport'])->name('microfinance.new-branches.report');
                Route::get('/microfinance/new-branches/report/export', [MicrofinanceProjectionController::class, 'newBranchesLoanReportExport'])->name('microfinance.new-branches.report.export');
                Route::get('/microfinance/branches/{branch}',           [MicrofinanceProjectionController::class, 'branchIndex'])->name('microfinance.branch');
                Route::post('/microfinance/branches/{branch}/save',     [MicrofinanceProjectionController::class, 'save'])->name('microfinance.branch.save');
                Route::post('/microfinance/branches/{branch}/calculate',[MicrofinanceProjectionController::class, 'calculate'])->name('microfinance.branch.calculate');

                // ── Securitization ────────────────────────────────────────────
                Route::get('/securitization',            [SecuritizationController::class, 'index'])->name('securitization');
                Route::post('/securitization',           [SecuritizationController::class, 'save'])->name('securitization.save');
                Route::post('/securitization/calculate', [SecuritizationController::class, 'calculate'])->name('securitization.calculate');

                // ── Consumer Finance ──────────────────────────────────────────
                Route::get('/consumer-finance',              [ConsumerFinanceProjectionController::class, 'index'])->name('consumer-finance');
                Route::post('/consumer-finance',             [ConsumerFinanceProjectionController::class, 'save'])->name('consumer-finance.save');
                Route::post('/consumer-finance/calculate',   [ConsumerFinanceProjectionController::class, 'calculate'])->name('consumer-finance.calculate');
                Route::get('/consumer-finance/report',       [ConsumerFinanceProjectionController::class, 'loanReport'])->name('consumer-finance.report');
                Route::get('/consumer-finance/report/export',[ConsumerFinanceProjectionController::class, 'loanReportExport'])->name('consumer-finance.report.export');

                // ── Sukuk ─────────────────────────────────────────────────────
                Route::get('/sukuk',            [SukukProjectionController::class, 'index'])->name('sukuk');
                Route::post('/sukuk',           [SukukProjectionController::class, 'save'])->name('sukuk.save');
                Route::post('/sukuk/calculate', [SukukProjectionController::class, 'calculate'])->name('sukuk.calculate');
                Route::post('/sukuk/save-issuance',
                    [SukukProjectionController::class, 'saveIssuance'])
                    ->name('sukuk.save-issuance');

                Route::post('/sukuk/calculate-issuance',
                    [SukukProjectionController::class, 'calculateIssuance'])
                    ->name('sukuk.calculate-issuance');

                Route::get('/sukuk/issuance-report',
                    [SukukProjectionController::class, 'issuanceReport'])
                    ->name('sukuk.issuance-report');

                Route::get('/sukuk/issuance-report/export',
                    [SukukProjectionController::class, 'issuanceExport'])
                    ->name('sukuk.issuance-export');



            });

            // ── Fixed Assets sub-routes ────────────────
            Route::prefix('{study}/fixed-assets')->name('fixed-assets.')->group(function () {
                Route::get('/general',                [FinancialStudyController::class, 'fixedAssetsGeneralIndex'])->name('general');
                Route::post('/general/save',          [FinancialStudyController::class, 'fixedAssetsGeneralSave'])->name('general.save');
                Route::post('/general/calculate',     [FinancialStudyController::class, 'fixedAssetsGeneralCalculate'])->name('general.calculate');
                Route::get('/per-employee',           [FinancialStudyController::class, 'fixedAssetsPerEmployeeIndex'])->name('per-employee');
                Route::post('/per-employee/save',     [FinancialStudyController::class, 'fixedAssetsPerEmployeeSave'])->name('per-employee.save');
                Route::post('/per-employee/calculate',[FinancialStudyController::class, 'fixedAssetsPerEmployeeCalculate'])->name('per-employee.calculate');
                Route::get('/new-branches',           [FinancialStudyController::class, 'fixedAssetsNewBranchesIndex'])->name('new-branches');
                Route::post('/new-branches/save',     [FinancialStudyController::class, 'fixedAssetsNewBranchesSave'])->name('new-branches.save');
                Route::post('/new-branches/calculate',[FinancialStudyController::class, 'fixedAssetsNewBranchesCalculate'])->name('new-branches.calculate');
            });
        }); // ── END: Financial Studies ──────────────────────────────────────────

        // ── Sales Analysis ─────────────────────────────
        Route::prefix('sales')->name('sales.')->group(function () {
            Route::get('/',              [SalesDashboardController::class, 'dashboardPage'])->name('index');
            Route::get('/data',          [SalesDashboardController::class, 'dashboardData'])->name('data');
            Route::get('/takeaway',      [SalesDashboardController::class, 'takeaway'])->name('takeaway');
            Route::post('/notes',        [SalesDashboardController::class, 'saveNote'])->name('store-note');
            Route::get('/notes',         [SalesDashboardController::class, 'getNotes'])->name('get-notes');
            Route::put('/notes/{noteId}',[SalesDashboardController::class, 'updateNote'])->name('update-note');
            Route::delete('/notes/{noteId}', [SalesDashboardController::class, 'deleteNote'])->name('destroy-note');

            Route::get('/field-mappings',        [SalesAnalysisController::class, 'fieldMapping'])->name('field-mappings');
            Route::post('/field-mappings',       [SalesAnalysisController::class, 'saveFieldMapping'])->name('save-field-mappings');
            Route::get('/upload',                [SalesAnalysisController::class, 'uploadPage'])->name('upload-page');
            Route::post('/upload',               [SalesAnalysisController::class, 'processUpload'])->name('upload');
            Route::delete('/uploads/{upload}',   [SalesAnalysisController::class, 'deleteUpload'])->name('destroy-upload');
            Route::get('/template',              [SalesAnalysisController::class, 'downloadTemplate'])->name('template');
            Route::get('/reports',               [SalesAnalysisController::class, 'reportsPage'])->name('reports');
            Route::post('/reports',              [SalesAnalysisController::class, 'runReport'])->name('store-report');
            Route::get('/reports/export',        [SalesAnalysisController::class, 'exportReport'])->name('export-report');
        });

        // ── Expenses Analysis ──────────────────────────
        Route::prefix('expenses')->name('expenses.')->group(function () {
            // Pages
            Route::get('/',          [ExpenseAnalysisController::class, 'uploadPage'])->name('index');
            Route::get('/dashboard', [ExpenseAnalysisController::class, 'dashboardPage'])->name('dashboard');
            Route::get('/reports',   [ExpenseAnalysisController::class, 'reportsPage'])->name('reports');
            Route::get('/breakeven', [ExpenseAnalysisController::class, 'breakevenPage'])->name('breakeven');

            // Upload
            Route::post('/upload',              [ExpenseAnalysisController::class, 'processUpload'])->name('upload');
            Route::delete('/uploads/{uploadId}',[ExpenseAnalysisController::class, 'deleteUpload'])->name('destroy-upload');
            Route::get('/template',             [ExpenseAnalysisController::class, 'downloadTemplate'])->name('template');

            // AJAX — Dashboard
            Route::get('/dashboard-data',       [ExpenseAnalysisController::class, 'dashboardData'])->name('dashboard-data');
            Route::get('/insights',             [ExpenseAnalysisController::class, 'insights'])->name('insights');

            // AJAX — Reports (Reports.vue calls POST /reports/run and GET /export-report)
            Route::post('/reports/run',         [ExpenseAnalysisController::class, 'runReport'])->name('reports.run');
            Route::get('/export-report',        [ExpenseAnalysisController::class, 'exportReport'])->name('export-report');

            // AJAX — Breakeven
            Route::post('/breakeven/calculate', [ExpenseAnalysisController::class, 'breakevenCalculate'])->name('breakeven.calculate');

            // Notes
            Route::post('/notes',               [ExpenseAnalysisController::class, 'saveNote'])->name('store-note');
            Route::get('/notes',                [ExpenseAnalysisController::class, 'getNotes'])->name('get-notes');
            Route::put('/notes/{noteId}',       [ExpenseAnalysisController::class, 'updateNote'])->name('update-note');
            Route::delete('/notes/{noteId}',    [ExpenseAnalysisController::class, 'deleteNote'])->name('destroy-note');
        });

        // ── Revenues Analysis ──────────────────────────
        Route::prefix('revenues')->name('revenues.')->group(function () {
 
            // ── Dashboard ────────────────────────────────────────────
            Route::get('/',            [RevenuesDashboardController::class, 'dashboardPage'])->name('index');
            Route::get('/data',        [RevenuesDashboardController::class, 'dashboardData'])->name('dashboard-data');
            Route::get('/takeaway',    [RevenuesDashboardController::class, 'takeaway'])->name('takeaway');
 
            // Notes
            Route::post('/notes',                [RevenuesDashboardController::class, 'saveNote'])->name('store-note');
            Route::get('/notes',                 [RevenuesDashboardController::class, 'getNotes'])->name('get-notes');
            Route::put('/notes/{note}',          [RevenuesDashboardController::class, 'updateNote'])->name('update-note');
            Route::delete('/notes/{note}',       [RevenuesDashboardController::class, 'deleteNote'])->name('destroy-note');
 
            // ── Upload & Field Mapping ────────────────────────────────
            Route::get('/field-mappings',        [RevenuesAnalysisController::class, 'fieldMapping'])->name('field-mappings');
            Route::post('/field-mappings',       [RevenuesAnalysisController::class, 'saveFieldMapping'])->name('save-field-mappings');
            Route::get('/download-template',     [RevenuesAnalysisController::class, 'downloadTemplate'])->name('template');
            Route::get('/upload',                [RevenuesAnalysisController::class, 'uploadPage'])->name('upload-page');
            Route::post('/upload',               [RevenuesAnalysisController::class, 'processUpload'])->name('upload');
            Route::delete('/uploads/{upload}',   [RevenuesAnalysisController::class, 'deleteUpload'])->name('destroy-upload');
 
            // ── Reports ───────────────────────────────────────────────
            Route::get('/reports',               [RevenuesAnalysisController::class, 'reportsPage'])->name('reports');
            Route::post('/reports',              [RevenuesAnalysisController::class, 'runReport'])->name('run-report');
            Route::get('/reports/export',        [RevenuesAnalysisController::class, 'exportReport'])->name('export-report');
        });
 
        // ── Profitability Analysis ─────────────────────
        Route::prefix('profitability')->name('profitability.')->group(function () {
            Route::get('/',                  [ProfitabilityController::class, 'dashboardPage'])->name('index');
            Route::get('/mapping',           [ProfitabilityController::class, 'mappingPage'])->name('mapping');
            Route::post('/mapping',          [ProfitabilityController::class, 'saveMappings'])->name('save-mappings');
            Route::post('/manual-input',     [ProfitabilityController::class, 'saveManualInput'])->name('manual-input');
            Route::get('/data',              [ProfitabilityController::class, 'dashboardData'])->name('data');
            Route::get('/insights',          [ProfitabilityController::class, 'insights'])->name('insights');
            Route::post('/notes',            [ProfitabilityController::class, 'saveNote'])->name('store-note');
            Route::get('/notes',             [ProfitabilityController::class, 'getNotes'])->name('get-notes');
            Route::put('/notes/{noteId}',    [ProfitabilityController::class, 'updateNote'])->name('update-note');
            Route::delete('/notes/{noteId}', [ProfitabilityController::class, 'deleteNote'])->name('destroy-note');
        });

             
        // ── Financial Statements ───────────────────────
        Route::prefix('financial-statements')->name('financial-statements.')->group(function () {

            // ⚠️  Static routes MUST come before /{statement} to avoid route conflicts
            Route::get('/upload',            [FinancialStatementController::class, 'uploadPage'])->name('upload');
            Route::post('/upload',           [FinancialStatementController::class, 'processUpload'])->name('process-upload');
            Route::get('/download-template', [FinancialStatementController::class, 'downloadTemplate'])->name('download-template');
            Route::get('/compare',           [FinancialStatementController::class, 'compare'])->name('compare');

            Route::get('/',                  [FinancialStatementController::class, 'index'])->name('index');
            Route::get('/create',            [FinancialStatementController::class, 'create'])->name('create');
            Route::post('/',                 [FinancialStatementController::class, 'store'])->name('store');

            Route::get('/{statement}',       [FinancialStatementController::class, 'show'])->name('show');
            Route::get('/{statement}/edit',  [FinancialStatementController::class, 'edit'])->name('edit');
            Route::put('/{statement}',       [FinancialStatementController::class, 'update'])->name('update');
            Route::delete('/{statement}',    [FinancialStatementController::class, 'destroy'])->name('destroy');
            Route::post('/{statement}/copy', [FinancialStatementController::class, 'copy'])->name('copy');
            Route::get('/{statement}/export',[FinancialStatementController::class, 'export'])->name('export');
        });

        // ── KPIs ───────────────────────────────────────
        Route::prefix('kpis')->name('kpis.')->group(function () {
            Route::get('/',                              [KpiController::class, 'dashboard'])->name('index');
            Route::get('/entry',                         [KpiController::class, 'entryPage'])->name('entry');
            Route::post('/entry',                        [KpiController::class, 'saveEntry'])->name('save-entry');
            Route::get('/library',                       [KpiController::class, 'library'])->name('library');
            Route::post('/library',                      [KpiController::class, 'storeCustom'])->name('store-custom');
            Route::patch('/library/{definition}/toggle', [KpiController::class, 'toggleActive'])->name('toggle-active');
            Route::put('/library/{definition}',          [KpiController::class, 'updateCustom'])->name('update-custom');
            Route::delete('/library/{definition}',       [KpiController::class, 'deleteCustom'])->name('delete-custom');
        });

        // ── Projects & Tasks ───────────────────────────
        Route::prefix('projects')->name('projects.')->group(function () {
            Route::get('/',                                        [ProjectController::class, 'index'])->name('index');
            Route::post('/',                                       [ProjectController::class, 'store'])->name('store');
            Route::post('/cost-rates',                             [ProjectController::class, 'saveCostRates'])->name('cost-rates');
            Route::get('/{project}',                               [ProjectController::class, 'show'])->name('show');
            Route::put('/{project}',                               [ProjectController::class, 'update'])->name('update');
            Route::delete('/{project}',                            [ProjectController::class, 'destroy'])->name('destroy');
            Route::get('/{project}/refresh',                       [ProjectController::class, 'refresh'])->name('refresh');
            Route::post('/{project}/tasks',                        [ProjectController::class, 'storeTask'])->name('store-task');
            Route::put('/{project}/tasks/{task}',                  [ProjectController::class, 'updateTask'])->name('update-task');
            Route::delete('/{project}/tasks/{task}',               [ProjectController::class, 'destroyTask'])->name('destroy-task');
            Route::post('/{project}/tasks/{task}/logs',            [ProjectController::class, 'storeLog'])->name('store-log');
            Route::delete('/{project}/tasks/{task}/logs/{log}',    [ProjectController::class, 'destroyLog'])->name('destroy-log');
            Route::post('/{project}/tasks/reorder',                [ProjectController::class, 'reorderTasks'])->name('reorder-tasks');
            Route::post('/{project}/expenses',                     [ProjectController::class, 'storeExpense'])->name('store-expense');
            Route::delete('/{project}/expenses/{expense}',         [ProjectController::class, 'destroyExpense'])->name('destroy-expense');
        });

        // ── Statistica ─────────────────────────────────
        Route::prefix('statistica')->name('statistica.')->group(function () {
            Route::get('/',                                [StatisticaController::class, 'index'])->name('index');
            Route::post('/',                               [StatisticaController::class, 'store'])->name('store');
            Route::get('/compare',                         [StatisticaController::class, 'compare'])->name('compare');
            Route::get('/multivariate-forecast',           [StatisticaController::class, 'multivariateForcast'])->name('multivariate-forecast');
            Route::get('/template',                        [StatisticaController::class, 'downloadTemplate'])->name('template');
            Route::get('/{seriesId}',                      [StatisticaController::class, 'show'])->name('show');
            Route::put('/{seriesId}',                      [StatisticaController::class, 'update'])->name('update');
            Route::delete('/{seriesId}',                   [StatisticaController::class, 'destroy'])->name('destroy');
            Route::post('/{seriesId}/entries',             [StatisticaController::class, 'storeEntry'])->name('store-entry');
            Route::put('/{seriesId}/entries/{entryId}',    [StatisticaController::class, 'updateEntry'])->name('update-entry');
            Route::post('/{seriesId}/bulk-delete',  [StatisticaController::class, 'bulkDeleteEntries'])->name('bulk-delete-entries');
            Route::delete('/{seriesId}/entries/{entryId}',     [StatisticaController::class, 'destroyEntry'])->name('destroy-entry');      
            Route::post('/{seriesId}/import',              [StatisticaController::class, 'importCsv'])->name('import');
        });

        // ── Company Settings ───────────────────────────
        Route::prefix('settings')->name('settings.')->group(function () {
            Route::get('/',               [CompanySettingsController::class, 'index'])->name('index');
            Route::post('/seed-defaults', [CompanySettingsController::class, 'seedDefaults'])->name('seed-defaults');

            Route::post('/leasing-products',              [CompanySettingsController::class, 'storeLeasingProduct'])->name('leasing.store');
            Route::put('/leasing-products/{product}',     [CompanySettingsController::class, 'updateLeasingProduct'])->name('leasing.update');
            Route::delete('/leasing-products/{product}',  [CompanySettingsController::class, 'destroyLeasingProduct'])->name('leasing.destroy');

            Route::post('/consumer-products',             [CompanySettingsController::class, 'storeConsumerProduct'])->name('consumer.store');
            Route::put('/consumer-products/{product}',    [CompanySettingsController::class, 'updateConsumerProduct'])->name('consumer.update');
            Route::delete('/consumer-products/{product}', [CompanySettingsController::class, 'destroyConsumerProduct'])->name('consumer.destroy');

            Route::post('/microfinance-products',             [CompanySettingsController::class, 'storeMicrofinanceProduct'])->name('microfinance.store');
            Route::put('/microfinance-products/{product}',    [CompanySettingsController::class, 'updateMicrofinanceProduct'])->name('microfinance.update');
            Route::delete('/microfinance-products/{product}', [CompanySettingsController::class, 'destroyMicrofinanceProduct'])->name('microfinance.destroy');

            Route::post('/departments',               [CompanySettingsController::class, 'storeDepartment'])->name('departments.store');
            Route::put('/departments/{department}',   [CompanySettingsController::class, 'updateDepartment'])->name('departments.update');
            Route::delete('/departments/{department}',[CompanySettingsController::class, 'destroyDepartment'])->name('departments.destroy');

            Route::post('/titles',          [CompanySettingsController::class, 'storeTitle'])->name('titles.store');
            Route::put('/titles/{title}',   [CompanySettingsController::class, 'updateTitle'])->name('titles.update');
            Route::delete('/titles/{title}',[CompanySettingsController::class, 'destroyTitle'])->name('titles.destroy');

            Route::post('/expense-categories',                [CompanySettingsController::class, 'storeExpenseCategory'])->name('expense-categories.store');
            Route::put('/expense-categories/{category}',      [CompanySettingsController::class, 'updateExpenseCategory'])->name('expense-categories.update');
            Route::delete('/expense-categories/{category}',   [CompanySettingsController::class, 'destroyExpenseCategory'])->name('expense-categories.destroy');

            Route::post('/expense-categories/{category}/items', [CompanySettingsController::class, 'storeExpenseItem'])->name('expense-items.store');
            Route::put('/expense-items/{item}',                 [CompanySettingsController::class, 'updateExpenseItem'])->name('expense-items.update');
            Route::delete('/expense-items/{item}',              [CompanySettingsController::class, 'destroyExpenseItem'])->name('expense-items.destroy');

            Route::post('/fixed-assets',          [CompanySettingsController::class, 'storeFixedAsset'])->name('fixed-assets.store');
            Route::put('/fixed-assets/{asset}',   [CompanySettingsController::class, 'updateFixedAsset'])->name('fixed-assets.update');
            Route::delete('/fixed-assets/{asset}',[CompanySettingsController::class, 'destroyFixedAsset'])->name('fixed-assets.destroy');

            Route::post('/branches',            [CompanySettingsController::class, 'storeBranch'])->name('branches.store');
            Route::put('/branches/{branch}',    [CompanySettingsController::class, 'updateBranch'])->name('branches.update');
            Route::delete('/branches/{branch}', [CompanySettingsController::class, 'destroyBranch'])->name('branches.destroy');

            Route::post('/customer-credit/weights', [CompanySettingsController::class, 'saveCustomerCreditWeights'])->name('customer-credit.weights');
            Route::post('/customer-credit/kpis',    [CompanySettingsController::class, 'saveCustomerCreditKpis'])->name('customer-credit.kpis');


        });

        // ── Portfolio Credit Rating Tool ───────────────
        Route::prefix('tools/credit-rating')->name('credit-rating.')->group(function () {
            Route::get('/',                 [CreditRatingController::class, 'index'])    ->name('index');
            Route::post('/calculate',       [CreditRatingController::class, 'calculate'])->name('calculate');
            Route::post('/save',            [CreditRatingController::class, 'save'])     ->name('save');
            Route::delete('/{session}',     [CreditRatingController::class, 'destroy'])  ->name('destroy');
            Route::get('/{session}/export', [CreditRatingController::class, 'export'])   ->name('export');
        });

        // ── Customer Credit Rating Tool ────────────────
        Route::prefix('tools/customer-credit')->name('customer-credit.')->group(function () {
            Route::get('/',                    [CustomerCreditRatingController::class, 'index'])         ->name('index');
            Route::post('/calculate',          [CustomerCreditRatingController::class, 'calculateAction'])->name('calculate');
            Route::post('/save',               [CustomerCreditRatingController::class, 'save'])          ->name('save');
            Route::get('/{sessionId}',         [CustomerCreditRatingController::class, 'loadSession'])   ->name('load');
            Route::delete('/{sessionId}',      [CustomerCreditRatingController::class, 'destroy'])       ->name('destroy');
            Route::get('/{sessionId}/export',  [CustomerCreditRatingController::class, 'export'])        ->name('export');
        });


    }); // end company-scoped routes

    // ══════════════════════════════════════════════════════
    // USER TASKS (personal — not company scoped)
    // ══════════════════════════════════════════════════════
    Route::prefix('tasks')->name('tasks.')->group(function () {
        Route::get('/',                [UserTaskController::class, 'index'])->name('index');
        Route::post('/',               [UserTaskController::class, 'store'])->name('store');
        Route::put('/{task}',          [UserTaskController::class, 'update'])->name('update');
        Route::patch('/{task}/status', [UserTaskController::class, 'updateStatus'])->name('status');
        Route::delete('/{task}',       [UserTaskController::class, 'destroy'])->name('destroy');
        Route::get('/badge-count',     [UserTaskController::class, 'badgeCount'])->name('badge');
    });

    // ── Loan Calculator Tool ───────────────────────────
    Route::prefix('loan-engine')->name('loan-engine.')->middleware('module.enabled')->group(function () {
        Route::get('/',           [LoanEngineController::class, 'index'])->name('index');
        Route::post('/calculate', [LoanEngineController::class, 'calculate'])->name('calculate');
        Route::post('/export',    [LoanEngineController::class, 'export'])->name('export');
    });

    // ── Discount Calculator Tool ───────────────────────
    Route::prefix('discount-calculator')->name('discount-calculator.')->middleware('module.enabled')->group(function () {
        Route::get('/',           [DiscountCalculatorController::class, 'index'])->name('index');
        Route::post('/calculate', [DiscountCalculatorController::class, 'calculate'])->name('calculate');
        Route::post('/export',    [DiscountCalculatorController::class, 'export'])->name('export');
    });

    // ── Best Product Mix Tool ──────────────────────────
    Route::prefix('product-mix')->name('product-mix.')->middleware('module.enabled')->group(function () {
        Route::get('/',           [ProductMixController::class, 'index'])->name('index');
        Route::post('/calculate', [ProductMixController::class, 'calculate'])->name('calculate');
        Route::post('/export',    [ProductMixController::class, 'export'])->name('export');
    });

});

require __DIR__.'/auth.php';