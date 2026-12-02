<?php

namespace Tests\Feature\Migrations;

use App\Models\Company;
use App\Models\ExpenseCategory;
use App\Models\ExpenseItem;
use App\Models\FixedAssetSetting;
use App\Models\ManpowerDepartment;
use App\Models\ManpowerTitle;
use App\Models\MicrofinanceProduct;
use App\Models\User;
use App\Services\FinancialResults\FinancialResultsAggregator;
use App\Support\StudyPeriod;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Group;
use RuntimeException;
use Tests\Concerns\ActsOnStudies;
use Tests\Concerns\BuildsCompany;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  FinVero NBFS — building 17 Vero studies in company 1 "Misr Finance"
//  Location: tests/Feature/Migrations/ImportVeroStudiesIntoMisrFinanceTest.php
//
//  Rule (the user's decision, 2026-12-02): on deploy, the migration builds the 15 Vero studies of November 2026 (14 of
//  Vero company 140, study 150 "Test" of Vero company 144) and Vero 140 "Maak Outlook" and 154 "test ali" again in
//  company 1 "Misr Finance", which has its own studies, users and settings (production: 3 studies, 17 titles, …). The
//  company's settings and studies stay as they are: Vero's settings are added, one with the same name and values is
//  used. Every line of the 17 studies equals Vero's every month. It stops without changing anything when company 1 is
//  not "Misr Finance", a name is taken, a department is named the same with other values, or there is no super admin.
// ══════════════════════════════════════════════════════════════════
class ImportVeroStudiesIntoMisrFinanceTest extends TestCase
{
    use ActsOnStudies;
    use BuildsCompany;

    private const MIGRATION = 'migrations/2026_12_02_000001_import_vero_studies_into_misr_finance.php';

    /** Vero study id => [reference folder, FinVero name] */
    private const STUDIES = [
        149 => ['vero_reference_2026_12_01', 'Maak scenario 6 250M MAR 2026'],
        150 => ['vero_reference_2026_12_01', 'Test'],
        151 => ['vero_reference_2026_12_01', 'Maak scenario 7 200M MAR 2026'],
        155 => ['vero_reference_2026_12_01', 'Maak Scenario 8 150M'],
        157 => ['vero_reference_2026_12_01', 'Maak Scenario 5  100M'],
        160 => ['vero_reference_2026_12_01', 'Maak Scenario 4 50m'],
        163 => ['vero_reference_2026_12_01', 'Scenario 6 250M with Sec'],
        165 => ['vero_reference_2026_12_01', 'Scenario 7 200 M'],
        167 => ['vero_reference_2026_12_01', 'Maak Scenario 1  no capital'],
        168 => ['vero_reference_2026_12_01', 'no capital SEC'],
        169 => ['vero_reference_2026_12_01', '50M capital Increase'],
        172 => ['vero_reference_2026_12_01', 'Scenario 9 100 M'],
        173 => ['vero_reference_2026_12_01', 'Scenario 5 150m'],
        174 => ['vero_reference_2026_12_01', 'Scenario 7 200 M without Subordinated Loan'],
        175 => ['vero_reference_2026_12_01', 'Scenario 5 150m Without Subordinated Loan'],
        140 => ['vero_reference_2026_11_16', 'Maak Outlook'],
        154 => ['vero_reference_2026_11_16', 'test ali'],
    ];

    private const SETTING_TABLES = ['manpower_titles', 'manpower_departments', 'expense_items', 'expense_categories',
        'fixed_asset_settings', 'microfinance_products'];

    private function migration(): Migration
    {
        return require database_path(self::MIGRATION);
    }

    /**
     * Company 1 as production has it (copy of 2026-12-02): its departments, titles (HQ and branch), expense categories
     * and items, fixed assets and microfinance products, three managers and a study.
     */
    private function misrFinance(string $name = 'Misr Finance'): Company
    {
        $company = new Company(['name' => $name, 'currency' => 'EGP', 'is_active' => true,
            'product_types' => ['leasing', 'direct_factoring', 'reverse_factoring', 'micro_finance', 'portfolio_mortgage', 'ijara_mortgage', 'consumer_finance', 'sukuk', 'securitization']]);
        $company->forceFill(['id' => 1])->save();
        $cid = $company->id;

        $depts = [];
        foreach ([['Credit Department', 'cost_of_service'], ['Risk Department', 'cost_of_service'], ['Finance Department', 'admin_general'], ['HR & Admin', 'admin_general']] as $i => [$n, $cc]) {
            $depts[$n] = ManpowerDepartment::create(['company_id' => $cid, 'department_name' => $n, 'cost_center' => $cc, 'sort_order' => $i])->id;
        }
        $titles = [
            ['Credit Manager', 'cost_of_service', false, 'Credit Department'], ['Credit Officer', 'cost_of_service', false, 'Credit Department'],
            ['Risk Manager', 'cost_of_service', false, 'Risk Department'], ['Risk Officer', 'cost_of_service', false, 'Risk Department'],
            ['CFO', 'admin_general', false, 'Finance Department'], ['Accountant', 'admin_general', false, 'Finance Department'],
            ['HR Manager', 'admin_general', false, 'HR & Admin'], ['Admin Officer', 'admin_general', false, 'HR & Admin'],
            ['Branch Manager', 'admin_general', true, null], ['Senior Credit Officer', 'cost_of_service', true, null],
            ['Junior Credit Officer', 'cost_of_service', true, null], ['Admin Officer', 'admin_general', true, null],
        ];
        foreach ($titles as $i => [$n, $cc, $branch, $dept]) {
            ManpowerTitle::create(['company_id' => $cid, 'title_name' => $n, 'cost_center' => $cc, 'is_branch_title' => $branch,
                'manpower_department_id' => $dept ? $depts[$dept] : null, 'sort_order' => $i]);
        }
        $cats = [];
        foreach ([['Cost Of Service', 'cost_of_service'], ['Marketing Expenses', 'sales_marketing'], ['General Expenses', 'admin_general']] as $i => [$n, $cc]) {
            $cats[$n] = ExpenseCategory::create(['company_id' => $cid, 'category_name' => $n, 'cost_center' => $cc, 'sort_order' => $i])->id;
        }
        foreach ([['FRA Charges', 'Cost Of Service', false, false], ['Office Rent', 'General Expenses', false, false],
            ['Utilities Expenses', 'General Expenses', false, true], ['Medical Insurance', 'General Expenses', true, false]] as $i => [$n, $cat, $emp, $branch]) {
            ExpenseItem::create(['company_id' => $cid, 'expense_category_id' => $cats[$cat], 'item_name' => $n, 'is_active' => true,
                'is_employee_expense' => $emp, 'is_branch_expense' => $branch, 'sort_order' => $i]);
        }
        foreach ([['ERP', false, false], ['Vehicle', false, true], ['Computers', true, true]] as $i => [$n, $emp, $branch]) {
            FixedAssetSetting::create(['company_id' => $cid, 'asset_name' => $n, 'asset_type' => 'general', 'is_employee_asset' => $emp,
                'is_branch_asset' => $branch, 'is_active' => true, 'sort_order' => $i]);
        }
        foreach (['تمويل متناهي الصغر', 'تمويل مواشي'] as $i => $n) {
            MicrofinanceProduct::create(['company_id' => $cid, 'name' => $n, 'is_default' => false, 'is_active' => true, 'sort_order' => $i]);
        }
        foreach (range(1, 3) as $ignored) {
            $this->makeUser('manager', $company);
        }

        return $company;
    }

    /** @return array<string, list<array>> */
    private function settingsOf(Company $company): array
    {
        $rows = [];
        foreach (self::SETTING_TABLES as $table) {
            $rows[$table] = DB::table($table)->where('company_id', $company->id)->orderBy('id')->get()->map(fn ($r) => (array) $r)->all();
        }

        return $rows;
    }

    /** Financial Results of a study, as the results page builds them. */
    private function statements(object $study): array
    {
        return FinancialResultsAggregator::build((int) $study->id, StudyPeriod::monthKeys($study), $study,
            json_decode($study->general_assumptions ?? '{}', true) ?? [], json_decode($study->products ?? '[]', true) ?? []);
    }

    private function assertNothingImported(): void
    {
        $this->assertSame(0, DB::table('financial_studies')->whereIn('name', array_column(self::STUDIES, 1))->count());
    }

    private function named(string $table, string $column, string $name, Company $company): int
    {
        return DB::table($table)->where('company_id', $company->id)->get()->filter(fn ($r) => $r->{$column} === $name)->count();
    }

    public function test_it_builds_the_17_studies_in_company_1_and_keeps_what_the_company_has(): void
    {
        $admin = $this->makeSuperAdmin();
        $company = $this->misrFinance();
        $own = $this->makeStudy($company, ['name' => 'budget 2026']);
        $maak = $this->makeCompany(['name' => 'MAAK  MicroFinance']);
        $settingsBefore = $this->settingsOf($company);
        $ownBefore = $this->statements(DB::table('financial_studies')->find($own->id));
        $usersBefore = DB::table('users')->orderBy('id')->get()->map(fn ($r) => (array) $r)->all();

        $this->migration()->up();

        // the 17 studies, created by the super admin, every one calculated
        $studies = DB::table('financial_studies')->where('company_id', $company->id)->where('id', '!=', $own->id)->get();
        $this->assertEqualsCanonicalizing(array_column(self::STUDIES, 1), $studies->pluck('name')->all());
        foreach ($studies as $s) {
            $this->assertSame([$admin->id, $admin->id], [(int) $s->created_by, (int) $s->updated_by], "{$s->name}: created by the super admin");
        }

        // the company's own settings, study, users and products stay; nothing in MAAK
        $after = $this->settingsOf($company);
        foreach ($settingsBefore as $table => $rows) {
            $this->assertEquals($rows, array_slice($after[$table], 0, count($rows)), "{$table}: the company's own rows are unchanged");
        }
        // the company's own study: the same figures; only the salary line of the departments with the same cost centre
        // lists Vero's "HR" too (the line is built from every department of the company)
        $ownAfter = $this->statements(DB::table('financial_studies')->find($own->id));
        $this->assertSame('Finance Department / HR & Admin / HR', collect($ownAfter['__manpower_dept_lines'])->firstWhere('key', 'manpower_cc_admin_general')['dept_name']);
        unset($ownBefore['__manpower_dept_lines'], $ownAfter['__manpower_dept_lines']);
        $this->assertEquals($ownBefore, $ownAfter, 'the company\'s own study is unchanged');
        $this->assertEquals($usersBefore, DB::table('users')->orderBy('id')->get()->map(fn ($r) => (array) $r)->all());
        $this->assertSame(9, count($company->fresh()->product_types), 'the company keeps its products');
        $this->assertSame(0, DB::table('financial_studies')->where('company_id', $maak->id)->count());
        $this->assertNull(Auth::user());

        // a setting with the same name and values is used, one with other values is added once
        $this->assertSame(1, $this->named('expense_categories', 'category_name', 'Cost Of Service', $company), 'Cost Of Service is used');
        $this->assertSame(2, $this->named('fixed_asset_settings', 'asset_name', 'Vehicle', $company), 'the branch Vehicle and Vero\'s general one');
        $this->assertSame(2, $this->named('expense_items', 'item_name', 'Office Rent', $company), 'the company\'s and Vero\'s (another category)');
        // Vero 140 has two TAKAFUL Contribution items with other values, in both folders: two, not four
        $this->assertSame(2, $this->named('expense_items', 'item_name', 'TAKAFUL Contribution', $company));
        $this->assertSame(1, $this->named('manpower_departments', 'department_name', 'HR', $company));
        $this->assertSame(1, $this->named('microfinance_products', 'name', 'Micro 5000', $company));
    }

    #[Group('parity')]
    public function test_every_line_of_the_17_studies_matches_vero_every_month_in_company_1(): void
    {
        $this->makeSuperAdmin();
        $company = $this->misrFinance();

        $this->migration()->up();

        $differences = [];
        foreach (self::STUDIES as $vero => [$folder, $name]) {
            $study = DB::table('financial_studies')->where('company_id', $company->id)->where('name', $name)->sole();
            $reference = json_decode((string) file_get_contents(base_path("tests/Fixtures/{$folder}/study_{$vero}.json")), true, 512, JSON_THROW_ON_ERROR);
            $m = $this->statements($study);
            $this->assertSame($reference['months'], StudyPeriod::monthKeys($study), "study {$vero}: months");

            foreach ($reference['lines'] as $line) {
                $tolerance = $this->tolerance($reference, $line['line']);
                foreach ($reference['months'] as $i => $month) {
                    $finvero = 0.0;
                    foreach ($line['finvero'] as [$sign, $key]) {
                        $value = $m[$month][$key] ?? 0;
                        $finvero += $sign * (is_numeric($value) ? (float) $value : 0.0);
                    }
                    if (abs($finvero - $line['vero'][$i]) > $tolerance) {
                        $differences[] = sprintf('study %d %s — %s %s: FinVero %s, Vero %s', $vero, $line['statement'], $line['line'], $month,
                            number_format($finvero, 2), number_format($line['vero'][$i], 2));
                        break;
                    }
                }
            }
        }

        $this->assertSame([], $differences);
    }

    private function tolerance(array $reference, string $line): float
    {
        foreach ($reference['loan_rounding_tolerances'] ?? [] as $rule) {
            if ((isset($rule['line']) && $rule['line'] === $line) || (isset($rule['line_regex']) && preg_match('/'.str_replace('/', '\/', $rule['line_regex']).'/', $line))) {
                return $reference['tolerance'] + 0.01 * $rule['loans'];
            }
        }

        return (float) $reference['tolerance'];
    }

    public function test_it_stops_and_changes_nothing_when_a_name_is_already_a_study_of_the_company(): void
    {
        $this->makeSuperAdmin();
        $company = $this->misrFinance();
        $this->makeStudy($company, ['name' => 'test ']);   // compared without case and spaces, as the database does
        $before = $this->settingsOf($company);

        try {
            $this->migration()->up();
            $this->fail('The migration must stop when a name is taken.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('already has a study named "test "', $e->getMessage());
        }

        $this->assertEquals($before, $this->settingsOf($company));
        $this->assertSame(1, DB::table('financial_studies')->where('company_id', $company->id)->count());
    }

    // the salary pages and Financial Results find a department by its name: a second "HR" would move the company's salaries
    public function test_it_stops_and_changes_nothing_when_a_department_has_the_name_with_other_values(): void
    {
        $this->makeSuperAdmin();
        $company = $this->misrFinance();
        ManpowerDepartment::create(['company_id' => $company->id, 'department_name' => 'HR', 'cost_center' => 'cost_of_service', 'sort_order' => 9]);
        $before = $this->settingsOf($company);

        try {
            $this->migration()->up();
            $this->fail('The migration must stop on a department named the same with other values.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('already has the ManpowerDepartment "HR" with other values', $e->getMessage());
        }

        $this->assertEquals($before, $this->settingsOf($company));
        $this->assertNothingImported();
    }

    public function test_it_stops_when_company_1_is_another_company(): void
    {
        $this->makeSuperAdmin();
        $company = $this->misrFinance('Other Finance');
        $before = $this->settingsOf($company);

        try {
            $this->migration()->up();
            $this->fail('The migration must stop when company 1 is not Misr Finance.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('Company 1 is "Other Finance", not "Misr Finance"', $e->getMessage());
        }

        $this->assertEquals($before, $this->settingsOf($company));
        $this->assertNothingImported();
    }

    public function test_without_company_1_it_does_nothing_outside_production(): void
    {
        $this->makeSuperAdmin();
        $other = $this->makeCompany(['name' => 'Misr Finance']);
        $this->assertNotSame(1, $other->id);

        $this->migration()->up();

        $this->assertNothingImported();
    }

    public function test_without_company_1_it_stops_in_production(): void
    {
        $this->makeSuperAdmin();
        $this->app['env'] = 'production';
        try {
            $this->migration()->up();
            $this->fail('The migration must stop in production when company 1 is missing.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('Company 1 "Misr Finance" is missing', $e->getMessage());
        } finally {
            $this->app['env'] = 'testing';
        }

        $this->assertNothingImported();
    }

    public function test_it_stops_without_an_active_super_admin(): void
    {
        $this->makeSuperAdmin(['is_active' => false]);
        $company = $this->misrFinance();
        $before = $this->settingsOf($company);
        $usersBefore = User::count();

        try {
            $this->migration()->up();
            $this->fail('The migration must stop without an active super admin.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('No active super admin', $e->getMessage());
        }

        $this->assertSame($usersBefore, User::count());
        $this->assertEquals($before, $this->settingsOf($company));
        $this->assertNothingImported();
    }

    public function test_it_stops_while_the_comparison_setting_is_on(): void
    {
        $this->makeSuperAdmin();
        $this->misrFinance();
        putenv('VERO_FIXTURES_DIR=/tmp/elsewhere');
        try {
            $this->migration()->up();
            $this->fail('The migration must stop while VERO_FIXTURES_DIR is set.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('Unset VERO_FIXTURES_DIR', $e->getMessage());
        } finally {
            putenv('VERO_FIXTURES_DIR');
        }

        $this->assertNothingImported();
    }

    public function test_down_leaves_the_imported_studies(): void
    {
        $this->makeSuperAdmin();
        $company = $this->misrFinance();
        $migration = $this->migration();
        $migration->up();

        $migration->down();

        $this->assertSame(17, DB::table('financial_studies')->where('company_id', $company->id)->count());
    }
}
