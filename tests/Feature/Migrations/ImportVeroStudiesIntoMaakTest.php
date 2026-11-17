<?php

namespace Tests\Feature\Migrations;

use App\Models\Company;
use App\Models\ManpowerTitle;
use App\Models\MicrofinanceProduct;
use App\Models\User;
use App\Services\FinancialResults\FinancialResultsAggregator;
use App\Support\StudyPeriod;
use Database\Seeders\Support\VeroNonBanking\VeroFixture;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\Concerns\ActsOnStudies;
use Tests\Concerns\BuildsCompany;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  FinVero NBFS — moving Vero studies 140 and 154 into "MAAK MicroFinance"
//  Location: tests/Feature/Migrations/ImportVeroStudiesIntoMaakTest.php
//
//  Rule (the user's decision, 2026-11-17): on deploy, the migration builds Vero 140 "Maak Outlook" (2026, 1 year,
//  495,000,000 lent) and Vero 154 "test ali" (2027, 3 years, 8,366,800,000 lent, 200,000,000 equity in March 2027)
//  in the existing, empty company "MAAK  MicroFinance" through FinVero's own pages, as the first super admin. Every
//  line of their income statement, balance sheet and cash flow equals Vero's every month. It adds no user, changes no
//  other company, and stops without changing anything when the company is missing (production only), not empty, or
//  there is no super admin.
// ══════════════════════════════════════════════════════════════════
class ImportVeroStudiesIntoMaakTest extends TestCase
{
    use ActsOnStudies;
    use BuildsCompany;

    private const MIGRATION = 'migrations/2026_11_17_000001_import_vero_studies_140_and_154_into_maak.php';

    private const FIXTURES = 'seeders/data/vero_import_2026_11_16';

    private const REFERENCES = 'tests/Fixtures/vero_reference_2026_11_16';

    /** Company-scoped tables the import writes to. */
    private const COMPANY_TABLES = ['financial_studies', 'manpower_titles', 'manpower_departments', 'expense_items',
        'expense_categories', 'fixed_asset_settings', 'microfinance_products'];

    private function migration(): Migration
    {
        return require database_path(self::MIGRATION);
    }

    private function maak(): Company
    {
        return $this->makeCompany(['name' => 'MAAK  MicroFinance', 'product_types' => ['micro_finance']]);
    }

    /** Every row the import could touch, for one company. @return array<string, list<array>> */
    private function rowsOf(Company $company): array
    {
        $rows = ['companies' => [(array) DB::table('companies')->find($company->id)]];
        foreach (self::COMPANY_TABLES as $table) {
            $rows[$table] = DB::table($table)->where('company_id', $company->id)->orderBy('id')->get()->map(fn ($r) => (array) $r)->all();
        }

        return $rows;
    }

    /** @return array<int, object> Vero study id => imported FinVero study */
    private function importedStudies(Company $company): array
    {
        return [
            140 => DB::table('financial_studies')->where('company_id', $company->id)->where('name', 'Maak Outlook')->sole(),
            154 => DB::table('financial_studies')->where('company_id', $company->id)->where('name', 'test ali')->sole(),
        ];
    }

    /** Financial Results of a study, as the results page builds them. */
    private function statements(object $study): array
    {
        return FinancialResultsAggregator::build((int) $study->id, StudyPeriod::monthKeys($study), $study,
            json_decode($study->general_assumptions ?? '{}', true) ?? [], json_decode($study->products ?? '[]', true) ?? []);
    }

    private function assertNothingImported(): void
    {
        $this->assertSame(0, DB::table('financial_studies')->whereIn('name', ['Maak Outlook', 'test ali'])->count());
    }

    public function test_it_builds_both_vero_studies_in_the_maak_company_as_the_super_admin(): void
    {
        $admin = $this->makeSuperAdmin();
        $other = $this->makeCompany(['name' => 'Misr Finance']);
        $this->makeUser('manager', $other);
        $this->makeStudy($other, ['name' => 'budget 2026']);
        ManpowerTitle::create(['company_id' => $other->id, 'title_name' => 'Loan Officer', 'cost_center' => 'admin_general', 'sort_order' => 0]);
        $maak = $this->maak();
        $otherBefore = $this->rowsOf($other);
        $usersBefore = DB::table('users')->orderBy('id')->get()->map(fn ($r) => (array) $r)->all();

        $this->migration()->up();

        $studies = $this->importedStudies($maak);
        $this->assertSame(2, DB::table('financial_studies')->where('company_id', $maak->id)->count());
        foreach ([140 => ['2026-01-01', 1, '2026-12-31'], 154 => ['2027-01-01', 3, '2029-12-31']] as $vero => [$start, $years, $end]) {
            $s = $studies[$vero];
            $this->assertSame([$start, $years, $end], [$s->study_start_date, (int) $s->duration_years, $s->study_end_date], "study {$vero} period");
            $this->assertSame(['micro_finance'], json_decode($s->products, true), "study {$vero} products");
            $this->assertSame([$admin->id, $admin->id], [(int) $s->created_by, (int) $s->updated_by], "study {$vero} created by the super admin");
            $this->assertTrue((bool) DB::table('study_section_statuses')->where('study_id', $s->id)->where('section', 'micro_finance')->value('is_calculated'), "study {$vero} microfinance calculated");
            $this->assertTrue((bool) DB::table('study_opening_balances')->where('financial_study_id', $s->id)->value('is_balanced'), "study {$vero} opening balance");

            // every amount Vero lends is lent
            $expected = VeroFixture::study($vero, database_path(self::FIXTURES))['expected']['microfinance_disbursements'];
            $this->assertEqualsWithDelta($expected, (float) DB::table('microfinance_projection_results')->where('study_id', $s->id)->sum('new_disbursements'), 1, "study {$vero} disbursements");
        }
        $this->assertEqualsWithDelta(495_000_000, (float) DB::table('microfinance_projection_results')->where('study_id', $studies[140]->id)->sum('new_disbursements'), 1);
        $this->assertEqualsWithDelta(8_366_800_000, (float) DB::table('microfinance_projection_results')->where('study_id', $studies[154]->id)->sum('new_disbursements'), 1);
        $this->assertEquals(['2027-03' => 200_000_000], json_decode($studies[154]->extra_equity_injections, true));

        // the company's settings come from Vero; its products are kept
        $this->assertSame([1, 1, 12, 3, 6, 9], array_map(fn (string $t) => DB::table($t)->where('company_id', $maak->id)->count(),
            ['manpower_titles', 'manpower_departments', 'expense_items', 'expense_categories', 'fixed_asset_settings', 'microfinance_products']));
        $this->assertSame(['micro_finance'], $maak->fresh()->product_types);

        // no user added or changed, the other company untouched, no one left signed in
        $this->assertEquals($usersBefore, DB::table('users')->orderBy('id')->get()->map(fn ($r) => (array) $r)->all());
        $this->assertEquals($otherBefore, $this->rowsOf($other));
        $this->assertNull(Auth::user());

        // the super admin opens Financial Results of both
        foreach ([140 => 12, 154 => 36] as $vero => $months) {
            $response = $this->actingAs($admin)->get("/companies/{$maak->id}/financial-studies/{$studies[$vero]->id}/results");
            $response->assertOk();
            $this->assertSame('FinancialStudies/FinancialResults', $this->pageName($response));
            $this->assertCount($months, $this->props($response)['studyMonths']);
        }
    }

    public function test_every_line_of_both_imported_studies_matches_vero_every_month(): void
    {
        $this->makeSuperAdmin();
        $maak = $this->maak();

        $this->migration()->up();

        $differences = [];
        $compared = 0;
        foreach ($this->importedStudies($maak) as $vero => $study) {
            $reference = json_decode((string) file_get_contents(base_path(self::REFERENCES."/study_{$vero}.json")), true, 512, JSON_THROW_ON_ERROR);
            $m = $this->statements($study);
            $this->assertSame($reference['months'], StudyPeriod::monthKeys($study), "study {$vero}: months");
            $this->assertLessThan(1.0, max(array_map(fn (string $ym) => abs((float) ($m[$ym]['bs_check'] ?? 0)), $reference['months'])), "study {$vero}: balance sheet balances");

            foreach ($reference['lines'] as $line) {
                foreach ($reference['months'] as $i => $month) {
                    $finvero = 0.0;
                    foreach ($line['finvero'] as [$sign, $key]) {
                        $value = $m[$month][$key] ?? 0;
                        $finvero += $sign * (is_numeric($value) ? (float) $value : 0.0);
                    }
                    $compared++;
                    if (abs($finvero - $line['vero'][$i]) > $reference['tolerance']) {
                        $differences[] = sprintf('study %d %s — %s %s: FinVero %s, Vero %s', $vero, $line['statement'], $line['line'], $month,
                            number_format($finvero, 2), number_format($line['vero'][$i], 2));
                        break;
                    }
                }
            }
        }

        $this->assertSame([], $differences);
        $this->assertSame(68 * 12 + 76 * 36, $compared, 'every line of the income statement, balance sheet and cash flow, every month');
    }

    public function test_without_a_maak_company_it_does_nothing_outside_production(): void
    {
        $this->makeSuperAdmin();
        $other = $this->makeCompany(['name' => 'Misr Finance']);
        $before = $this->rowsOf($other);

        $this->migration()->up();

        $this->assertNothingImported();
        $this->assertEquals($before, $this->rowsOf($other));
    }

    public function test_without_a_maak_company_it_stops_in_production(): void
    {
        $this->makeSuperAdmin();
        $this->app['env'] = 'production';
        try {
            $this->migration()->up();
            $this->fail('The migration must stop in production when the MAAK company is missing.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('No company named "MAAK MicroFinance"', $e->getMessage());
        } finally {
            $this->app['env'] = 'testing';
        }

        $this->assertNothingImported();
    }

    public function test_it_stops_and_changes_nothing_when_the_maak_company_already_has_a_study(): void
    {
        $this->makeSuperAdmin();
        $maak = $this->maak();
        $this->makeStudy($maak, ['name' => 'Budget 2027']);
        $before = $this->rowsOf($maak);

        try {
            $this->migration()->up();
            $this->fail('The migration must stop when the MAAK company is not empty.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('is not empty (1 studies)', $e->getMessage());
        }

        $this->assertEquals($before, $this->rowsOf($maak));
        $this->assertNothingImported();
    }

    public function test_it_stops_and_changes_nothing_when_the_maak_company_already_has_a_setting(): void
    {
        $this->makeSuperAdmin();
        $maak = $this->maak();
        MicrofinanceProduct::create(['company_id' => $maak->id, 'name' => 'Group lending', 'is_default' => false, 'is_active' => true, 'sort_order' => 0]);
        $before = $this->rowsOf($maak);

        try {
            $this->migration()->up();
            $this->fail('The migration must stop when the MAAK company has its own settings.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('is not empty (1 microfinance products)', $e->getMessage());
        }

        $this->assertEquals($before, $this->rowsOf($maak));
        $this->assertNothingImported();
    }

    public function test_it_stops_without_an_active_super_admin(): void
    {
        $this->makeSuperAdmin(['is_active' => false]);
        $maak = $this->maak();
        $this->makeUser('manager', $maak);
        $usersBefore = User::count();

        try {
            $this->migration()->up();
            $this->fail('The migration must stop without an active super admin.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('No active super admin', $e->getMessage());
        }

        $this->assertSame($usersBefore, User::count());
        $this->assertNothingImported();
        $this->assertSame(0, DB::table('microfinance_products')->where('company_id', $maak->id)->count());
    }

    public function test_it_stops_when_two_companies_carry_the_maak_name(): void
    {
        $this->makeSuperAdmin();
        $this->maak();
        $this->makeCompany(['name' => 'maak microfinance']);

        try {
            $this->migration()->up();
            $this->fail('The migration must stop when the MAAK company is not unique.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('More than one company is named "MAAK MicroFinance"', $e->getMessage());
        }

        $this->assertNothingImported();
    }

    public function test_down_leaves_the_imported_studies(): void
    {
        $this->makeSuperAdmin();
        $maak = $this->maak();
        $migration = $this->migration();
        $migration->up();

        $migration->down();

        $this->assertCount(2, $this->importedStudies($maak));
    }
}
