<?php

namespace Tests\Feature\Seeders;

use App\Models\Company;
use App\Models\ExpenseItem;
use App\Models\FixedAssetSetting;
use App\Models\ManpowerDepartment;
use App\Models\ManpowerTitle;
use App\Models\MicrofinanceProduct;
use App\Models\User;
use App\Services\FinancialResults\FinancialResultsAggregator;
use Carbon\Carbon;
use Database\Seeders\Support\VeroNonBanking\VeroFixture;
use Database\Seeders\VeroNonBankingStudiesSeeder;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Group;
use RuntimeException;
use Tests\Concerns\ActsOnStudies;
use Tests\Concerns\BuildsCompany;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  FinVero NBFS — seeding the two Vero Analysis studies
//  Location: tests/Feature/Seeders/VeroNonBankingStudiesSeederTest.php
//
//  Rule: the seeder rebuilds Vero studies 140, 149, 127 (one company) and
//  85 through FinVero's own screens' save + calculate actions; every Vero
//  amount reaches the results, Financial Results opens, a re-run leaves
//  nothing behind, and it never runs on a live server.
//
//  Slow (it saves and calculates a 60-month, five-stream study):
//      php artisan test --group=seeders
// ══════════════════════════════════════════════════════════════════
#[Group('seeders')]
class VeroNonBankingStudiesSeederTest extends TestCase
{
    use ActsOnStudies;
    use BuildsCompany;

    /** Study-scoped tables (column holding the study id). */
    private const STUDY_TABLES = [
        'leasing_projection_rows' => 'study_id', 'leasing_projection_results' => 'study_id',
        'direct_factoring_projection_rows' => 'study_id', 'direct_factoring_projection_results' => 'study_id',
        'reverse_factoring_projection_rows' => 'study_id', 'reverse_factoring_projection_results' => 'study_id',
        'ijara_projection_rows' => 'study_id', 'ijara_projection_results' => 'study_id',
        'portfolio_mortgage_projection_rows' => 'study_id', 'portfolio_mortgage_projection_results' => 'study_id',
        'microfinance_projection_configs' => 'study_id', 'microfinance_projection_rows' => 'study_id',
        'microfinance_projection_results' => 'study_id', 'microfinance_funding_configs' => 'study_id',
        'microfinance_new_branch_configs' => 'study_id', 'microfinance_branch_expenses' => 'study_id',
        'microfinance_branch_expense_results' => 'study_id', 'microfinance_branch_planning_statuses' => 'study_id',
        'manpower_projection_rows' => 'study_id', 'manpower_projection_results' => 'study_id',
        'securitization_configs' => 'study_id', 'securitization_results' => 'study_id',
        'study_section_statuses' => 'study_id', 'study_opening_balances' => 'financial_study_id',
    ];

    private function seedVero(array $studies = VeroNonBankingStudiesSeeder::VERO_STUDIES): VeroNonBankingStudiesSeeder
    {
        $seeder = app(VeroNonBankingStudiesSeeder::class);
        $seeder->studies = $studies;
        $seeder->run();

        return $seeder;
    }

    private function seededCompany(int $veroCompanyId): Company
    {
        return Company::where('notes', VeroNonBankingStudiesSeeder::MARKER." vero_company_id={$veroCompanyId}")->firstOrFail();
    }

    private function manager(int $veroCompanyId): User
    {
        return User::where('email', "vero{$veroCompanyId}.manager@finvero.local")->firstOrFail();
    }

    /** @return array<string,int> */
    private function counts(): array
    {
        $counts = [
            'companies' => Company::withTrashed()->count(),
            'users' => User::count(),
            'financial_studies' => DB::table('financial_studies')->count(),
            'manpower_titles' => ManpowerTitle::count(),
            'manpower_departments' => ManpowerDepartment::count(),
            'expense_items' => ExpenseItem::count(),
            'fixed_asset_settings' => FixedAssetSetting::count(),
            'microfinance_products' => MicrofinanceProduct::count(),
        ];
        foreach (array_keys(self::STUDY_TABLES) as $table) {
            $counts[$table] = DB::table($table)->count();
        }

        return $counts;
    }

    private function largestBalanceSheetDifference(int $studyId): float
    {
        $study = DB::table('financial_studies')->find($studyId);
        $months = [];
        $current = Carbon::parse($study->study_start_date)->startOfMonth();
        for ($i = 0; $i < (int) $study->duration_years * 12; $i++, $current->addMonth()) {
            $months[] = $current->format('Y-m');
        }
        $monthly = FinancialResultsAggregator::build($studyId, $months, $study,
            json_decode($study->general_assumptions, true) ?? [], json_decode($study->products, true) ?? []);

        return max(array_map(fn (string $ym) => abs((float) ($monthly[$ym]['bs_check'] ?? 0)), $months));
    }

    public function test_it_builds_both_vero_studies_with_every_vero_amount_in_the_results_and_the_page_opens(): void
    {
        $seeder = $this->seedVero();
        $c140 = $this->seededCompany(140);
        $c31 = $this->seededCompany(31);

        $this->assertSame('Misr Finance For Financial Service (Vero 140)', $c140->name);
        $this->assertSame('Vero Company 31 (deleted in Vero)', $c31->name);
        foreach ([140 => $c140, 31 => $c31] as $veroCompanyId => $company) {
            $manager = $this->manager($veroCompanyId);
            $this->assertSame([$company->id, 'manager', false, true], [(int) $manager->company_id, $manager->role, (bool) $manager->is_super_admin, (bool) $manager->is_active]);
            $this->assertNotNull($manager->email_verified_at);
        }

        $s140 = DB::table('financial_studies')->find($seeder->seededStudies[140]);
        $s85 = DB::table('financial_studies')->find($seeder->seededStudies[85]);
        $this->assertSame([$c140->id, $c31->id], [(int) $s140->company_id, (int) $s85->company_id]);
        $this->assertSame(['micro_finance'], json_decode($s140->products, true));
        $this->assertSame(['leasing', 'direct_factoring', 'reverse_factoring', 'ijara_mortgage', 'portfolio_mortgage'], json_decode($s85->products, true));
        $this->assertSame(['2026-01-01', 1, '2026-01-01', 5], [$s140->study_start_date, (int) $s140->duration_years, $s85->study_start_date, (int) $s85->duration_years]);

        $this->assertSame(9, MicrofinanceProduct::where('company_id', $c140->id)->count());
        $this->assertSame([22, 7, 21, 3], [
            ManpowerTitle::where('company_id', $c31->id)->count(), ManpowerDepartment::where('company_id', $c31->id)->count(),
            ExpenseItem::where('company_id', $c31->id)->count(), FixedAssetSetting::where('company_id', $c31->id)->count(),
        ]);

        $e85 = VeroFixture::study(85)['expected'];
        $sum = fn (string $table, string $column, int $studyId) => (float) DB::table($table)->where('study_id', $studyId)->sum($column);
        $this->assertEqualsWithDelta($e85['leasing_disbursements'], $sum('leasing_projection_results', 'new_disbursements', $s85->id), 1);
        $this->assertEqualsWithDelta($e85['direct_factoring_face_value'], $sum('direct_factoring_projection_results', 'new_face_value', $s85->id), 1);
        $this->assertEqualsWithDelta($e85['reverse_factoring_disbursements'], $sum('reverse_factoring_projection_results', 'new_disbursements', $s85->id), 1);
        $this->assertEqualsWithDelta($e85['ijara_disbursements'], $sum('ijara_projection_results', 'new_disbursements', $s85->id), 1);
        $this->assertEqualsWithDelta($e85['portfolio_mortgage_face_value'], $sum('portfolio_mortgage_projection_results', 'new_face_value', $s85->id), 1);
        $this->assertEqualsWithDelta(495_000_000, $sum('microfinance_projection_results', 'new_disbursements', $s140->id), 1);
        $this->assertSame(60, DB::table('leasing_projection_results')->where('study_id', $s85->id)->count());

        foreach (['leasing', 'direct_factoring', 'reverse_factoring', 'ijara_mortgage', 'portfolio_mortgage', 'manpower'] as $section) {
            $this->assertTrue((bool) DB::table('study_section_statuses')->where('study_id', $s85->id)->where('section', $section)->value('is_calculated'), "{$section} calculated");
        }
        $this->assertTrue((bool) DB::table('study_section_statuses')->where('study_id', $s140->id)->where('section', 'micro_finance')->value('is_calculated'));

        $this->assertTrue((bool) DB::table('study_opening_balances')->where('financial_study_id', $s140->id)->value('is_balanced'));
        $this->assertEquals(['2026-01' => 250_000_000, '2026-07' => 250_000_000], json_decode($s85->extra_equity_injections, true));
        $this->assertCount(21, json_decode($s85->expenses_data, true));
        $this->assertSame(22, DB::table('manpower_projection_rows')->where('study_id', $s85->id)->count());

        // The managers can open Financial Results of their seeded study.
        foreach ([140 => [140, 12], 85 => [31, 60]] as $veroStudyId => [$veroCompanyId, $months]) {
            $manager = $this->manager($veroCompanyId);
            $response = $this->actingAs($manager)->get("/companies/{$manager->company_id}/financial-studies/{$seeder->seededStudies[$veroStudyId]}/results");

            $response->assertOk();
            $this->assertSame('FinancialStudies/FinancialResults', $this->pageName($response));
            $this->assertCount($months, $this->props($response)['studyMonths']);
        }
    }

    public function test_running_it_again_rebuilds_the_same_studies_and_leaves_nothing_behind(): void
    {
        $this->seedVero();
        $first = $this->counts();

        $this->seedVero();

        $this->assertSame($first, $this->counts());
        $studyIds = DB::table('financial_studies')->pluck('id')->all();
        foreach (self::STUDY_TABLES as $table => $column) {
            $this->assertSame(0, DB::table($table)->whereNotIn($column, $studyIds)->count(), "{$table} rows of deleted studies");
        }
    }

    public function test_the_three_studies_of_company_140_share_its_settings_and_carry_every_vero_amount(): void
    {
        $seeder = $this->seedVero();
        $company = $this->seededCompany(140);

        $ids = [140 => $seeder->seededStudies[140], 149 => $seeder->seededStudies[149], 127 => $seeder->seededStudies[127]];
        foreach ($ids as $veroStudyId => $studyId) {
            $this->assertSame($company->id, (int) DB::table('financial_studies')->where('id', $studyId)->value('company_id'), "study {$veroStudyId}");
        }

        $sum = fn (string $table, string $column, int $studyId) => (float) DB::table($table)->where('study_id', $studyId)->sum($column);
        $this->assertEqualsWithDelta(2_626_000_000, $sum('microfinance_projection_results', 'new_disbursements', $ids[149]), 1);
        $this->assertEqualsWithDelta(2_000_000_000, $sum('leasing_projection_results', 'new_disbursements', $ids[127]), 1);
        $this->assertEqualsWithDelta(2_800_000_000, $sum('reverse_factoring_projection_results', 'new_disbursements', $ids[127]), 1);
        $this->assertEqualsWithDelta(2_400_000_000, $sum('ijara_projection_results', 'new_disbursements', $ids[127]), 1);

        // The company settings are rebuilt once for the three studies: every study points at settings that exist.
        $titleIds = ManpowerTitle::where('company_id', $company->id)->pluck('id')->all();
        $itemIds = ExpenseItem::where('company_id', $company->id)->pluck('id')->all();
        $categoryIds = DB::table('expense_categories')->where('company_id', $company->id)->pluck('id')->all();
        $references = 0;
        foreach ($ids as $veroStudyId => $studyId) {
            foreach (DB::table('manpower_projection_rows')->where('study_id', $studyId)->get() as $row) {
                $this->assertContains((int) $row->manpower_title_id, $titleIds, "study {$veroStudyId} manpower title");
                $references++;
            }
            foreach (json_decode((string) DB::table('financial_studies')->where('id', $studyId)->value('expenses_data'), true) ?? [] as $expense) {
                $this->assertContains((int) $expense['expense_item_id'], $itemIds, "study {$veroStudyId} expense item");
                $this->assertContains((int) $expense['expense_category_id'], $categoryIds, "study {$veroStudyId} expense category");
                $references++;
            }
        }
        $this->assertGreaterThan(50, $references);
        $this->assertEqualsWithDelta(495_000_000, $sum('microfinance_projection_results', 'new_disbursements', $ids[140]), 1);

        foreach ($ids as $veroStudyId => $studyId) {
            $this->actingAs($this->manager(140))
                ->get("/companies/{$company->id}/financial-studies/{$studyId}/results")
                ->assertOk();
        }
    }

    public function test_the_finvero_balance_sheet_of_each_seeded_study_balances(): void
    {
        $seeder = $this->seedVero();

        $this->assertLessThan(1.0, $this->largestBalanceSheetDifference($seeder->seededStudies[140]), 'study 140 (microfinance + opening balances)');
        $this->assertLessThan(1.0, $this->largestBalanceSheetDifference($seeder->seededStudies[127]), 'study 127 (leasing, RF, ijara + opening balances)');
        // Both used to be known issues found comparing with Vero, now fixed: study 85's portfolio-mortgage corridor
        // gain had no balance-sheet asset (fix D1), and study 149's early microfinance installment left the portfolio
        // of the disbursement month at the full amount lent (fix H3).
        $this->assertLessThan(1.0, $this->largestBalanceSheetDifference($seeder->seededStudies[85]), 'study 85 (five streams, corridor changes)');
        $this->assertLessThan(1.0, $this->largestBalanceSheetDifference($seeder->seededStudies[149]), 'study 149 (microfinance with early installments + opening balances)');
    }

    public function test_it_refuses_to_run_outside_local_and_testing(): void
    {
        $this->app['env'] = 'production';
        try {
            $this->seedVero([140]);
            $this->fail('The seeder must refuse to run in production.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('only runs in the local or testing environment', $e->getMessage());
        } finally {
            $this->app['env'] = 'testing';
        }

        $this->assertSame(0, Company::withTrashed()->where('notes', 'like', VeroNonBankingStudiesSeeder::MARKER.'%')->count());
        $this->assertSame(0, User::where('email', 'like', 'vero%@finvero.local')->count());
    }
}
