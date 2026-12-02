<?php

namespace Database\Seeders;

use App\Support\StudyPeriod;
use App\Http\Controllers\DirectFactoringController;
use App\Http\Controllers\FinancialResultsController;
use App\Http\Controllers\FinancialStudyController;
use App\Http\Controllers\IjaraProjectionController;
use App\Http\Controllers\LeasingProjectionController;
use App\Http\Controllers\ManpowerProjectionController;
use App\Http\Controllers\MicrofinanceProjectionController;
use App\Http\Controllers\OpeningBalanceController;
use App\Http\Controllers\PortfolioMortgageController;
use App\Http\Controllers\ReverseFactoringProjectionController;
use App\Http\Controllers\SecuritizationController;
use App\Models\Company;
use App\Models\ExpenseCategory;
use App\Models\ExpenseItem;
use App\Models\FixedAssetSetting;
use App\Models\ManpowerDepartment;
use App\Models\ManpowerTitle;
use App\Models\MicrofinanceProduct;
use App\Models\User;
use App\Services\FinancialResults\FinancialResultsAggregator;
use Database\Seeders\Support\VeroNonBanking\ControllerDriver;
use Database\Seeders\Support\VeroNonBanking\VeroFixture;
use Database\Seeders\Support\VeroNonBanking\VeroToFinVeroMapper;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Recreates four real Vero Analysis non-banking studies in FinVero, to compare the two systems' statements.
 *
 *   php artisan db:seed --class=VeroNonBankingStudiesSeeder
 *
 *   Vero 140 "Maak Outlook"                          → company "Misr Finance For Financial Service (Vero 140)"
 *   Vero 149 "Maak scenario 1 board no capital …"    → same company
 *   Vero 85  "Misr Finance 5 Yrs 2026_2030"          → company "Vero Company 31 (deleted in Vero)"
 *   Vero 127 "MIHC Final"                            → same company
 *
 * The inputs come from frozen fixtures (database/seeders/data/vero_nonbanking, exported once from the production
 * dump of 2026-11-14). Every section is saved and calculated through FinVero's own controller actions, as a manager
 * of the seeded company, so the study is exactly what FinVero builds from the same inputs.
 *
 * - Local / testing only. Not called by DatabaseSeeder.
 * - Safe to re-run: the seeded companies are found by a marker in their notes; their studies and settings are
 *   rebuilt inside one transaction (any failed check rolls everything back).
 * - The managers' password comes from VERO_SEED_MANAGER_PASSWORD, otherwise a random one that is not shown:
 *   look at the studies as the super admin.
 */
class VeroNonBankingStudiesSeeder extends Seeder
{
    /** Vero study ids (fixture files study_{id}.json). */
    public const VERO_STUDIES = [140, 85, 149, 127];

    public const MARKER = 'seed:vero-nonbanking';

    /** Study-scoped tables FinancialStudyController::destroy() does not clear. */
    private const DESTROY_LEFTOVERS = [
        'microfinance_new_branch_configs',
        'microfinance_branch_expense_results',
        'microfinance_branch_planning_statuses',
        'sukuk_issuance_projection_rows',
        'sukuk_issuance_projection_results',
    ];

    /** expected-total key (fixture) => [result table, column]. */
    private const RESULT_CHECKS = [
        'leasing_disbursements' => ['leasing_projection_results', 'new_disbursements'],
        'direct_factoring_face_value' => ['direct_factoring_projection_results', 'new_face_value'],
        'reverse_factoring_disbursements' => ['reverse_factoring_projection_results', 'new_disbursements'],
        'ijara_disbursements' => ['ijara_projection_results', 'new_disbursements'],
        'portfolio_mortgage_face_value' => ['portfolio_mortgage_projection_results', 'new_face_value'],
        'microfinance_disbursements' => ['microfinance_projection_results', 'new_disbursements'],
    ];

    /** Which Vero studies run() seeds (all by default; tests may narrow it). @var list<int> */
    public array $studies = self::VERO_STUDIES;

    /** @var array<int, int> Vero study id => FinVero study id (filled by run()) */
    public array $seededStudies = [];

    /** Where the frozen study files are (null: VeroFixture's own folder). */
    protected function fixturesDirectory(): ?string
    {
        return null;
    }

    protected function companyName(int $veroCompanyId, ?string $veroCompanyName): string
    {
        return $veroCompanyName
            ? "{$veroCompanyName} (Vero {$veroCompanyId})"
            : "Vero Company {$veroCompanyId} (deleted in Vero)";
    }

    protected function managerEmail(int $veroCompanyId): string
    {
        return "vero{$veroCompanyId}.manager@finvero.local";
    }

    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException(class_basename(static::class).' only runs in the local or testing environment (APP_ENV is '.app()->environment().').');
        }

        $masters = VeroFixture::masters($this->fixturesDirectory());

        // The comparison gate (round 2) seeds every production study: the fixtures of VERO_FIXTURES_DIR, or the ones
        // listed in VERO_SEED_STUDIES (process environment); by default the four reference studies of the repository.
        $available = getenv('VERO_FIXTURES_DIR') ? VeroFixture::studyIds() : static::VERO_STUDIES;
        if ((string) getenv('VERO_SEED_STUDIES') !== '') {
            $this->studies = array_map('intval', explode(',', (string) getenv('VERO_SEED_STUDIES')));
        } elseif (getenv('VERO_FIXTURES_DIR')) {
            $this->studies = $available;
        }
        foreach ($this->studies as $veroStudyId) {
            if (! in_array($veroStudyId, $available, true)) {
                throw new RuntimeException("Vero study {$veroStudyId} has no fixture.");
            }
        }
        // A company's settings (titles, expense items, products…) are rebuilt from scratch, so every fixture study of
        // that company is seeded again with them: a study seeded earlier would otherwise point at deleted settings.
        $byCompany = [];
        foreach ($available as $veroStudyId) {
            $fixture = VeroFixture::study($veroStudyId, $this->fixturesDirectory());
            $byCompany[(int) $fixture['studies']['company_id']][$veroStudyId] = $fixture;
        }
        $byCompany = array_filter($byCompany, fn (array $fixtures) => array_intersect(array_keys($fixtures), $this->studies) !== []);

        DB::transaction(function () use ($masters, $byCompany) {
            foreach ($byCompany as $veroCompanyId => $fixtures) {
                $companyMasters = $masters['companies'][(string) $veroCompanyId]
                    ?? throw new RuntimeException("masters.json has no company {$veroCompanyId}.");

                $company = $this->company($veroCompanyId, $companyMasters);
                $driver = new ControllerDriver($this->manager($company, $veroCompanyId));

                foreach ($fixtures as $fixture) {
                    $this->deleteStudies($company, VeroToFinVeroMapper::seededName($fixture['studies']));
                }
                $ids = $this->rebuildCompanySettings($company, $companyMasters, array_values($fixtures));

                $streams = [];
                foreach ($fixtures as $veroStudyId => $fixture) {
                    $mapper = new VeroToFinVeroMapper($fixture, $companyMasters, $ids);
                    $streams = array_values(array_unique(array_merge($streams, $mapper->revenueStreams())));
                    $company->forceFill(['product_types' => $streams])->save();

                    // the comparison gate (every production study, round 2) lists a study the seeder cannot copy and goes on
                    // with the next; each study is then in its own savepoint. The four reference studies stop at an error.
                    if (getenv('VERO_FIXTURES_DIR')) {
                        try {
                            $studyId = DB::transaction(function () use ($company, $driver, $mapper) {
                                $studyId = $this->seedStudy($company, $driver, $mapper);
                                $this->verify($studyId, $mapper);

                                return $studyId;
                            });
                        } catch (\Throwable $e) {
                            $this->command?->error(sprintf('Vero study %d NOT SEEDED: %s', $veroStudyId, $e->getMessage()));

                            continue;
                        }
                    } else {
                        $studyId = $this->seedStudy($company, $driver, $mapper);
                        $this->verify($studyId, $mapper);
                    }
                    $this->seededStudies[$veroStudyId] = $studyId;

                    $this->command?->info(sprintf('Vero study %d → FinVero study %d "%s" (company %d "%s")',
                        $veroStudyId, $studyId, $mapper->studyName(), $company->id, $company->name));
                    foreach ($mapper->approximations() as $a) {
                        $this->command?->line("    {$a['code']}: {$a['message']}");
                    }
                }
            }
        });
    }

    // ──────────────────────────────────────────────────────────────────────────────────────────────────────────

    private function company(int $veroCompanyId, array $companyMasters): Company
    {
        $marker = static::MARKER." vero_company_id={$veroCompanyId}";
        $name = $this->companyName($veroCompanyId, $companyMasters['vero_company_name'] ?? null);

        $company = Company::withTrashed()->where('notes', $marker)->first() ?? new Company();
        if ($company->trashed()) {
            $company->restore();
        }
        $company->fill([
            'name' => $name,
            'currency' => 'EGP',
            'notes' => $marker,
            'is_active' => true,
            'enabled_features' => null,
        ])->save();

        return $company;
    }

    private function manager(Company $company, int $veroCompanyId): User
    {
        $user = User::query()->firstOrNew(['email' => $this->managerEmail($veroCompanyId)]);
        $user->fill([
            'name' => "Vero {$veroCompanyId} Manager",
            'company_id' => $company->id,
            'role' => 'manager',
            'is_super_admin' => false,
            'is_active' => true,
        ]);
        $password = env('VERO_SEED_MANAGER_PASSWORD');
        if (! $user->exists || $password) {
            $user->password = $password ?: Str::password(32);  // hashed by the User model cast
        }
        $user->forceFill(['email_verified_at' => $user->email_verified_at ?? now()])->save();

        return $user;
    }

    /** Removes earlier copies of the study (FinVero's own delete action + the tables it leaves behind). */
    private function deleteStudies(Company $company, string $name): void
    {
        $ids = DB::table('financial_studies')->where('company_id', $company->id)->where('name', $name)->pluck('id');
        foreach ($ids as $id) {
            app(FinancialStudyController::class)->destroy($company->id, (int) $id);
            foreach (self::DESTROY_LEFTOVERS as $table) {
                DB::table($table)->where('study_id', $id)->delete();
            }
        }
    }

    /**
     * Company settings the study pages pick from, rebuilt from Vero's master data.
     *
     * @param  list<array>  $fixtures  every fixture study of the company
     * @return array{titles: array<int,int>, departments: array<int,int>, expense_items: array<int,int>, expense_categories: array<string,int>}
     */
    public function rebuildCompanySettings(Company $company, array $m, array $fixtures): array
    {
        $cid = $company->id;
        $ids = ['titles' => [], 'departments' => [], 'expense_items' => [], 'expense_categories' => []];

        ManpowerTitle::where('company_id', $cid)->delete();
        ManpowerDepartment::where('company_id', $cid)->delete();
        ExpenseItem::where('company_id', $cid)->delete();
        ExpenseCategory::where('company_id', $cid)->delete();
        FixedAssetSetting::where('company_id', $cid)->delete();
        MicrofinanceProduct::where('company_id', $cid)->delete();

        $costCentre = fn (?string $veroType) => VeroToFinVeroMapper::COST_CENTRES[$veroType] ?? 'admin_general';

        $positionsByDept = [];
        foreach ($m['positions'] ?? [] as $p) {
            $positionsByDept[(int) $p['department_id']][] = $p;
        }
        foreach (array_values($m['departments'] ?? []) as $i => $d) {
            // FinVero places HQ salaries by department: every Vero position of these departments shares one category.
            $types = array_unique(array_map(fn ($p) => $p['expense_type'], $positionsByDept[(int) $d['id']] ?? []));
            $dept = ManpowerDepartment::create([
                'company_id' => $cid,
                'department_name' => $d['name'],
                'cost_center' => $costCentre(count($types) === 1 ? reset($types) : null),
                'sort_order' => $i,
            ]);
            $ids['departments'][(int) $d['id']] = $dept->id;
        }
        $deptType = array_column($m['departments'] ?? [], 'type', 'id');
        foreach (array_values($m['positions'] ?? []) as $i => $p) {
            $title = ManpowerTitle::create([
                'company_id' => $cid,
                'manpower_department_id' => $ids['departments'][(int) $p['department_id']] ?? null,
                'title_name' => $p['name'],
                'cost_center' => $costCentre($p['expense_type']),
                'is_branch_title' => ($deptType[$p['department_id']] ?? '') === 'microfinance',
                'sort_order' => $i,
            ]);
            $ids['titles'][(int) $p['id']] = $title->id;
        }

        $categories = array_column($m['expense_names'] ?? [], 'expense_type');
        foreach ($fixtures as $fixture) {
            $categories = array_merge($categories, array_column($fixture['expenses'] ?? [], 'expense_category'));
        }
        $categories = array_unique($categories);
        foreach (array_values(array_filter($categories)) as $i => $type) {
            $category = ExpenseCategory::create([
                'company_id' => $cid,
                'category_name' => VeroToFinVeroMapper::EXPENSE_CATEGORY_NAMES[$type] ?? Str::headline($type),
                'cost_center' => $costCentre($type),
                'sort_order' => $i,
            ]);
            $ids['expense_categories'][$type] = $category->id;
        }
        foreach (array_values($m['expense_names'] ?? []) as $i => $n) {
            $item = ExpenseItem::create([
                'company_id' => $cid,
                'expense_category_id' => $ids['expense_categories'][$n['expense_type']] ?? reset($ids['expense_categories']),
                'item_name' => $n['name'],
                'is_active' => true,
                'is_employee_expense' => (bool) $n['is_employee_expense'],
                'is_branch_expense' => (bool) $n['is_branch_expense'],
                'sort_order' => $i,
            ]);
            $ids['expense_items'][(int) $n['id']] = $item->id;
        }

        foreach (array_values($m['fixed_asset_names'] ?? []) as $i => $a) {
            FixedAssetSetting::create([
                'company_id' => $cid,
                'asset_name' => $a['name'],
                'asset_type' => 'general',
                'is_employee_asset' => (bool) $a['is_employee_asset'],
                'is_branch_asset' => (bool) $a['is_branch_asset'],
                'is_active' => true,
                'sort_order' => $i,
            ]);
        }
        foreach (array_values($m['microfinance_products'] ?? []) as $i => $p) {
            $title = $p['title'];
            MicrofinanceProduct::create([
                'company_id' => $cid,
                'name' => is_array($title) ? ($title['en'] ?? reset($title)) : $title,
                'is_default' => false,
                'is_active' => true,
                'sort_order' => $i,
            ]);
        }

        return $ids;
    }

    /**
     * The same settings as rebuildCompanySettings(), ADDED to a company that has its own settings and studies: nothing is
     * deleted or changed. A setting of the company with the same name (exactly, after trimming) and the same values that
     * change the figures is used; otherwise one is created after the company's own. A department or title whose name the
     * company already uses with other values stops it (RuntimeException, nothing written by this method is kept by a
     * caller's transaction): the salary pages and Financial Results find them by name, so a second one would move the
     * salaries of the company's own studies.
     *
     * @param  list<array>  $fixtures  the fixture studies that use these settings
     * @return array{titles: array<int,int>, departments: array<int,int>, expense_items: array<int,int>, expense_categories: array<string,int>}
     */
    public function addCompanySettings(Company $company, array $m, array $fixtures): array
    {
        $cid = $company->id;
        $ids = ['titles' => [], 'departments' => [], 'expense_items' => [], 'expense_categories' => []];
        $costCentre = fn (?string $veroType) => VeroToFinVeroMapper::COST_CENTRES[$veroType] ?? 'admin_general';

        $positionsByDept = [];
        foreach ($m['positions'] ?? [] as $p) {
            $positionsByDept[(int) $p['department_id']][] = $p;
        }
        foreach ($m['departments'] ?? [] as $d) {
            $types = array_unique(array_map(fn ($p) => $p['expense_type'], $positionsByDept[(int) $d['id']] ?? []));
            $ids['departments'][(int) $d['id']] = $this->settingId(ManpowerDepartment::class, $cid, 'department_name', $d['name'], [
                'cost_center' => $costCentre(count($types) === 1 ? reset($types) : null),
            ], []);
        }
        $deptType = array_column($m['departments'] ?? [], 'type', 'id');
        foreach ($m['positions'] ?? [] as $p) {
            $isBranch = ($deptType[$p['department_id']] ?? '') === 'microfinance';
            // HQ and branch titles are separate lists (a company may have "Admin Officer" in both)
            $ids['titles'][(int) $p['id']] = $this->settingId(ManpowerTitle::class, $cid, 'title_name', $p['name'], [
                'manpower_department_id' => $ids['departments'][(int) $p['department_id']] ?? null,
                'cost_center' => $costCentre($p['expense_type']),
            ], ['is_branch_title' => $isBranch]);
        }

        $categories = array_column($m['expense_names'] ?? [], 'expense_type');
        foreach ($fixtures as $fixture) {
            $categories = array_merge($categories, array_column($fixture['expenses'] ?? [], 'expense_category'));
        }
        foreach (array_values(array_filter(array_unique($categories))) as $type) {
            $ids['expense_categories'][$type] = $this->settingId(ExpenseCategory::class, $cid, 'category_name',
                VeroToFinVeroMapper::EXPENSE_CATEGORY_NAMES[$type] ?? Str::headline($type), ['cost_center' => $costCentre($type)], [], false);
        }
        foreach ($m['expense_names'] ?? [] as $n) {
            $ids['expense_items'][(int) $n['id']] = $this->settingId(ExpenseItem::class, $cid, 'item_name', $n['name'], [
                'expense_category_id' => $ids['expense_categories'][$n['expense_type']] ?? reset($ids['expense_categories']),
                'is_employee_expense' => (bool) $n['is_employee_expense'],
                'is_branch_expense' => (bool) $n['is_branch_expense'],
            ], [], false, ['is_active' => true]);
        }

        foreach ($m['fixed_asset_names'] ?? [] as $a) {
            $this->settingId(FixedAssetSetting::class, $cid, 'asset_name', $a['name'], [
                'asset_type' => 'general',
                'is_employee_asset' => (bool) $a['is_employee_asset'],
                'is_branch_asset' => (bool) $a['is_branch_asset'],
            ], [], false, ['is_active' => true]);
        }
        foreach ($m['microfinance_products'] ?? [] as $p) {
            $title = $p['title'];
            $this->settingId(MicrofinanceProduct::class, $cid, 'name', is_array($title) ? ($title['en'] ?? reset($title)) : $title,
                [], [], false, ['is_default' => false, 'is_active' => true]);
        }

        return $ids;
    }

    /**
     * The id of the company's setting with this exact name (trimmed) and these values, created after the company's own when there
     * is none.
     *
     * @param  class-string<\Illuminate\Database\Eloquent\Model>  $model
     * @param  array<string, mixed>  $values  values that change the figures: they must be the same to use a setting
     * @param  array<string, mixed>  $scope  the list the name is looked for in (e.g. branch titles only)
     * @param  bool  $uniqueName  true: a setting with this name and other values stops the import
     * @param  array<string, mixed>  $extra  written on a new setting only
     */
    private function settingId(string $model, int $companyId, string $nameColumn, string $name, array $values, array $scope,
        bool $uniqueName = true, array $extra = []): int
    {
        $sameName = $model::query()->where('company_id', $companyId)->where($scope)->get()
            ->filter(fn ($s) => trim((string) $s->{$nameColumn}) === trim($name));   // exact: the database compares without case

        foreach ($sameName as $setting) {
            $same = true;
            foreach ($values as $column => $value) {
                $current = $setting->{$column};
                $same = $same && (is_bool($value) ? (bool) $current === $value : (string) $current === (string) $value);
            }
            if ($same) {
                return (int) $setting->id;
            }
        }
        if ($uniqueName && $sameName->isNotEmpty()) {
            throw new RuntimeException(sprintf('Company %d already has the %s "%s" with other values (%s): the Vero studies were not imported.',
                $companyId, class_basename($model), $name, json_encode($values)));
        }

        $sortOrder = (int) $model::query()->where('company_id', $companyId)->max('sort_order') + 1;

        return (int) $model::create(['company_id' => $companyId, $nameColumn => $name, 'sort_order' => $sortOrder] + $scope + $values + $extra)->id;
    }

    /** Saves and calculates every section through FinVero's own actions. Returns the FinVero study id. */
    public function seedStudy(Company $company, ControllerDriver $driver, VeroToFinVeroMapper $mapper): int
    {
        $cid = $company->id;
        $base = "/companies/{$cid}/financial-studies";

        $form = $mapper->studyForm();
        $driver->post(FinancialStudyController::class, 'store', $base, ['companyId' => $cid], $form);
        $studyId = (int) DB::table('financial_studies')->where('company_id', $cid)->where('name', $form['name'])->max('id');
        if ($studyId === 0) {
            throw new RuntimeException("FinVero did not create the study \"{$form['name']}\".");
        }

        $url = "{$base}/{$studyId}";
        $p = ['companyId' => $cid, 'studyId' => $studyId];
        $streams = $mapper->revenueStreams();

        $driver->post(FinancialStudyController::class, 'saveGeneralAssumptionsStep', "{$url}/general-assumptions", $p,
            ['assumptions' => $mapper->generalAssumptions(), 'submit_button' => 'save']);

        $streamPages = [
            'leasing' => [LeasingProjectionController::class, 'sales/leasing', fn () => $mapper->leasingRows()],
            'direct_factoring' => [DirectFactoringController::class, 'sales/direct-factoring', fn () => $mapper->directFactoringRows()],
            'reverse_factoring' => [ReverseFactoringProjectionController::class, 'sales/reverse-factoring', fn () => $mapper->reverseFactoringRows()],
            'ijara_mortgage' => [IjaraProjectionController::class, 'sales/ijara-mortgage', fn () => $mapper->ijaraRows()],
            'portfolio_mortgage' => [PortfolioMortgageController::class, 'sales/portfolio-mortgage', fn () => $mapper->portfolioMortgageRows()],
        ];
        foreach ($streamPages as $stream => [$controller, $path, $rows]) {
            if (! in_array($stream, $streams, true)) {
                continue;
            }
            $streamRows = $rows();
            $driver->post($controller, 'save', "{$url}/{$path}", $p, ['rows' => $streamRows]);
            // a stream whose Vero rows lend nothing has no FinVero row (noteZeroRow), and the page cannot calculate
            // without one (study 82: one leasing row with 0 every month): nothing to calculate, as in Vero
            if ($streamRows !== []) {
                $driver->post($controller, 'calculate', "{$url}/{$path}/calculate", $p);
            }
        }

        if (in_array('micro_finance', $streams, true)) {
            $driver->post(MicrofinanceProjectionController::class, 'save', "{$url}/sales/microfinance/save", $p, $mapper->microfinanceSave());
            if ($newBranches = $mapper->microfinanceNewBranches()) {
                // round 2: the new branches (their openings, officers and products); fundingCalculate calculates them too
                $driver->post(MicrofinanceProjectionController::class, 'newBranchesSave', "{$url}/sales/microfinance/new-branches/save", $p, ['new_branch' => $newBranches]);
            }
            $driver->post(MicrofinanceProjectionController::class, 'fundingSave', "{$url}/sales/microfinance/funding/save", $p, $mapper->microfinanceFunding());
            $driver->post(MicrofinanceProjectionController::class, 'fundingCalculate', "{$url}/sales/microfinance/funding/calculate", $p);
        }
        if ($securitizations = $mapper->securitizationRows()) {
            // round 2: the portfolios Vero sells, once the streams they sell from are calculated
            $driver->post(SecuritizationController::class, 'save', "{$url}/securitization", $p, ['rows' => $securitizations]);
            $driver->post(SecuritizationController::class, 'calculate', "{$url}/securitization/calculate", $p);
        }

        if ($rows = $mapper->manpowerRows()) {
            $driver->post(ManpowerProjectionController::class, 'save', "{$url}/manpower", $p, ['rows' => $rows]);
            $driver->post(ManpowerProjectionController::class, 'calculate', "{$url}/manpower/calculate", $p);
        }

        if ($expenses = $mapper->expensesData()) {
            $driver->post(FinancialStudyController::class, 'saveExpensesStep', "{$url}/expenses", $p,
                ['expenses_data' => $expenses, 'submit_button' => 'save']);
        }

        if ($assets = $mapper->fixedAssetsGeneral()) {
            $driver->post(FinancialStudyController::class, 'fixedAssetsGeneralSave', "{$url}/fixed-assets/general/save", $p, ['fixed_assets_data' => $assets]);
            $driver->post(FinancialStudyController::class, 'fixedAssetsGeneralCalculate', "{$url}/fixed-assets/general/calculate", $p);
        }
        if ($assets = $mapper->perEmployeeAssets()) {
            $driver->post(FinancialStudyController::class, 'fixedAssetsPerEmployeeSave', "{$url}/fixed-assets/per-employee/save", $p, ['assets_data' => $assets]);
            $driver->post(FinancialStudyController::class, 'fixedAssetsPerEmployeeCalculate', "{$url}/fixed-assets/per-employee/calculate", $p);
        }

        if ($opening = $mapper->openingBalance()) {
            $driver->post(OpeningBalanceController::class, 'store', "{$url}/opening-balance", $p, $opening);
        }

        if ($injections = $mapper->extraEquity()) {
            $driver->post(FinancialResultsController::class, 'saveExtraEquity', "{$url}/results/extra-equity", $p, ['injections' => $injections]);
        }

        return $studyId;
    }

    /** Checks the calculated results carry exactly the Vero inputs, and that Financial Results can be built. */
    public function verify(int $studyId, VeroToFinVeroMapper $mapper): void
    {
        foreach (self::RESULT_CHECKS as $key => [$table, $column]) {
            $expected = $mapper->expectedTotals()[$key] ?? null;
            if ($expected === null) {
                continue;
            }
            $actual = (float) DB::table($table)->where('study_id', $studyId)->sum($column);
            if (abs($actual - (float) $expected) > 1) {
                $message = sprintf('Seeded study %d: %s.%s totals %.2f, the Vero inputs total %.2f.', $studyId, $table, $column, $actual, $expected);
                // the comparison gate (every production study, round 2) compares with Vero recalculated, not with the
                // totals Vero stored (they can be stale): there the check only warns
                if (getenv('VERO_FIXTURES_DIR')) {
                    $this->command?->warn('    CHECK: '.$message);

                    continue;
                }
                throw new RuntimeException($message);
            }
        }

        $study = DB::table('financial_studies')->find($studyId);
        $months = StudyPeriod::monthKeys($study);   // to December of the last year, as Vero's (round 3)
        $monthly = FinancialResultsAggregator::build(
            $studyId,
            $months,
            $study,
            json_decode($study->general_assumptions ?? '{}', true) ?? [],
            json_decode($study->products ?? '[]', true) ?? [],
        );

        $worst = 0.0;
        foreach ($months as $ym) {
            $worst = max($worst, abs((float) ($monthly[$ym]['bs_check'] ?? 0)));
        }
        $this->command?->line(sprintf('    Financial Results built for %d months; largest balance-sheet check difference: %s', count($months), number_format($worst, 2)));
    }
}
