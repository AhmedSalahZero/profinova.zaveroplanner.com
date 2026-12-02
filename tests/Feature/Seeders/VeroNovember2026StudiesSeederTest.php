<?php

namespace Tests\Feature\Seeders;

use App\Models\Company;
use App\Models\User;
use App\Services\FinancialResults\FinancialResultsAggregator;
use App\Support\StudyPeriod;
use Carbon\Carbon;
use Database\Seeders\Support\VeroNonBanking\VeroFixture;
use Database\Seeders\VeroNonBankingStudiesSeeder;
use Database\Seeders\VeroNovember2026StudiesSeeder;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Group;
use RuntimeException;
use Tests\Concerns\ActsOnStudies;
use Tests\Concerns\BuildsCompany;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  FinVero NBFS — seeding the Vero Analysis studies of November 2026
//  Location: tests/Feature/Seeders/VeroNovember2026StudiesSeederTest.php
//
//  Rule: every Vero study created in November 2026 that FinVero does not
//  have yet is rebuilt in companies of its own; the companies, settings
//  and manager of the first seeder stay as they are; a re-run leaves
//  nothing behind; it never runs on a live server.
//
//  Slow:  php artisan test --group=seeders
// ══════════════════════════════════════════════════════════════════
#[Group('seeders')]
class VeroNovember2026StudiesSeederTest extends TestCase
{
    use ActsOnStudies;
    use BuildsCompany;

    private const SETTINGS = ['manpower_titles', 'manpower_departments', 'expense_items', 'expense_categories', 'fixed_asset_settings', 'microfinance_products'];

    protected function tearDown(): void
    {
        putenv('VERO_FIXTURES_DIR');
        parent::tearDown();
    }

    private function seedNovember(): VeroNovember2026StudiesSeeder
    {
        $seeder = app(VeroNovember2026StudiesSeeder::class);
        $seeder->run();

        return $seeder;
    }

    private function company(int $veroCompanyId): Company
    {
        return Company::where('notes', VeroNovember2026StudiesSeeder::MARKER." vero_company_id={$veroCompanyId}")->firstOrFail();
    }

    private function fixture(int $veroStudyId): array
    {
        return VeroFixture::study($veroStudyId, database_path('seeders/data/vero_2026_11'));
    }

    public function test_it_builds_every_november_study_with_its_vero_amounts_and_the_results_page_opens(): void
    {
        $seeder = $this->seedNovember();

        $this->assertSame([149, 150, 151, 155, 157, 160, 163, 165, 167, 168, 169, 172, 173, 174, 175], VeroNovember2026StudiesSeeder::VERO_STUDIES);
        $seeded = array_keys($seeder->seededStudies);
        sort($seeded);
        $this->assertSame(VeroNovember2026StudiesSeeder::VERO_STUDIES, $seeded);
        $this->assertSame('Misr Finance For Financial Service — Nov 2026 (Vero 140)', $this->company(140)->name);
        $this->assertSame('ProFinova — Nov 2026 (Vero 144)', $this->company(144)->name);

        foreach ($seeder->seededStudies as $veroStudyId => $studyId) {
            $fixture = $this->fixture($veroStudyId);
            $company = $this->company((int) $fixture['studies']['company_id']);
            $study = DB::table('financial_studies')->find($studyId);

            $this->assertSame([$company->id, $fixture['studies']['name'], (int) $fixture['studies']['duration_in_years']],
                [(int) $study->company_id, $study->name, (int) $study->duration_years], "study {$veroStudyId}");
            $this->assertEqualsWithDelta($fixture['expected']['microfinance_disbursements'],
                (float) DB::table('microfinance_projection_results')->where('study_id', $studyId)->sum('new_disbursements'), 1, "study {$veroStudyId} disbursements");

            // every sale of a portfolio (disbursement month + sale month) is there, with a result
            $sales = fn (iterable $pairs) => collect($pairs)->sort()->values()->all();
            $start = Carbon::parse($fixture['studies']['study_start_date']);
            $this->assertSame(
                $sales(array_map(fn (array $s) => $start->copy()->addMonths((int) $s['disbursement_date'])->format('Y-m').' '.$start->copy()->addMonths((int) $s['securitization_date'])->format('Y-m'), $fixture['securitizations'] ?? [])),
                $sales(DB::table('securitization_configs')->where('study_id', $studyId)->get()->map(fn ($c) => substr($c->disbursement_date, 0, 7).' '.substr($c->securitization_date, 0, 7))),
                "study {$veroStudyId} securitizations");
            $this->assertSame(count($fixture['securitizations'] ?? []), DB::table('securitization_results')->where('study_id', $studyId)->count(), "study {$veroStudyId} securitization results");

            $months = StudyPeriod::monthKeys($study);
            $monthly = FinancialResultsAggregator::build($studyId, $months, $study, json_decode($study->general_assumptions, true) ?? [], json_decode($study->products, true) ?? []);
            $this->assertLessThan(1.0, max(array_map(fn (string $ym) => abs((float) $monthly[$ym]['bs_check']), $months)), "study {$veroStudyId} balance sheet");

            $manager = User::where('company_id', $company->id)->where('role', 'manager')->firstOrFail();
            $response = $this->actingAs($manager)->get("/companies/{$company->id}/financial-studies/{$studyId}/results")->assertOk();
            $this->assertSame('FinancialStudies/FinancialResults', $this->pageName($response));
            $this->assertCount(count($months), $this->props($response)['studyMonths']);
        }
    }

    public function test_the_first_seeder_keeps_its_company_settings_studies_and_manager(): void
    {
        $first = app(VeroNonBankingStudiesSeeder::class);
        $first->studies = [140];
        $first->run();
        $company = Company::where('notes', VeroNonBankingStudiesSeeder::MARKER.' vero_company_id=140')->firstOrFail();
        $state = fn () => [
            'studies' => DB::table('financial_studies')->where('company_id', $company->id)->orderBy('id')->pluck('updated_at', 'id')->all(),
            'manager' => User::where('email', 'vero140.manager@finvero.local')->value('company_id'),
            'name' => $company->fresh()->name,
        ] + array_combine(self::SETTINGS, array_map(fn (string $t) => DB::table($t)->where('company_id', $company->id)->orderBy('id')->pluck('id')->all(), self::SETTINGS));
        $before = $state();
        $this->assertNotEmpty($before['expense_items']);

        $this->seedNovember();

        $this->assertSame($before, $state());
        $this->assertNotSame($company->id, $this->company(140)->id);
    }

    public function test_running_it_again_rebuilds_the_same_studies_and_leaves_nothing_behind(): void
    {
        $counts = fn () => array_map(fn (string $t) => DB::table($t)->count(), array_merge(self::SETTINGS, ['companies', 'users', 'financial_studies',
            'microfinance_projection_rows', 'microfinance_projection_results', 'securitization_configs', 'securitization_results',
            'manpower_projection_rows', 'study_opening_balances', 'study_section_statuses']));
        $this->seedNovember();
        $first = $counts();

        $this->seedNovember();

        $this->assertSame($first, $counts());
    }

    public function test_it_refuses_to_run_outside_local_and_testing(): void
    {
        $this->app['env'] = 'production';
        try {
            $this->seedNovember();
            $this->fail('The seeder must refuse to run in production.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('only runs in the local or testing environment', $e->getMessage());
        } finally {
            $this->app['env'] = 'testing';
        }
        $this->assertSame(0, Company::where('notes', 'like', VeroNovember2026StudiesSeeder::MARKER.'%')->count());
    }

    public function test_it_refuses_the_comparison_gates_fixture_setting(): void
    {
        putenv('VERO_FIXTURES_DIR='.database_path('seeders/data/vero_nonbanking'));

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('VERO_FIXTURES_DIR');
        $this->seedNovember();
    }
}
