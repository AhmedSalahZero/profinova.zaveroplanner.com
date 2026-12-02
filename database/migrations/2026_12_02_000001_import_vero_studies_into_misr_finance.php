<?php

use App\Models\Company;
use App\Models\User;
use Database\Seeders\Support\VeroNonBanking\ControllerDriver;
use Database\Seeders\Support\VeroNonBanking\VeroFixture;
use Database\Seeders\Support\VeroNonBanking\VeroToFinVeroMapper;
use Database\Seeders\VeroNonBankingStudiesSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

// Builds 17 Vero Analysis non-banking studies in FinVero's company 1 "Misr Finance" (the user's decision, 2026-12-02):
//  • the 15 studies created in Vero in November 2026 (database/seeders/data/vero_2026_11, Vero production dump of
//    2026-12-01): 14 of Vero company 140 and study 150 "Test" of Vero company 144;
//  • Vero 140 "Maak Outlook" and 154 "test ali" again, from the same inputs the 2026-11-17 migration built them from in
//    "MAAK MicroFinance" (database/seeders/data/vero_import_2026_11_16). The MAAK copies stay.
// Each page is saved and calculated through FinVero's own controller actions, as VeroNonBankingStudiesSeeder builds them
// (no calculated figure is copied from Vero), by the first active super admin (no user is added).
// The company keeps its studies, users and settings: Vero's settings are added next to its own, and one with the same
// name and values is used (VeroNonBankingStudiesSeeder::addCompanySettings). It stops without changing anything when:
// the company is not "Misr Finance", one of the 17 names is already a study of the company, a department or title name is
// already used with other values, there is no active super admin, or a page refuses its data or a check fails (one
// transaction). Without company 1 it does nothing, except in production where it stops (it must not be marked as run).
// down() leaves the studies: their users may have changed them since.
return new class extends Migration
{
    public const COMPANY_ID = 1;

    /** compared lower-case with repeated spaces collapsed */
    public const COMPANY_NAME = 'misr finance';

    /** fixture folder (under database/) => Vero study ids, in the order they are built */
    public const STUDIES = [
        'seeders/data/vero_2026_11' => [149, 151, 155, 157, 160, 163, 165, 167, 168, 169, 172, 173, 174, 175, 150],
        'seeders/data/vero_import_2026_11_16' => [140, 154],
    ];

    public function up(): void
    {
        $company = $this->company();
        if ($company === null) {
            return;
        }
        if ((string) getenv('VERO_FIXTURES_DIR') !== '') {
            // the comparison gate's setting renames the studies and turns the checks into warnings
            throw new RuntimeException('Unset VERO_FIXTURES_DIR before running this migration.');
        }

        // fixture folder => Vero company id => [masters, fixtures]
        $groups = [];
        $names = [];
        foreach (self::STUDIES as $folder => $veroStudyIds) {
            $directory = database_path($folder);
            $masters = VeroFixture::masters($directory);
            foreach ($veroStudyIds as $veroStudyId) {
                $fixture = VeroFixture::study($veroStudyId, $directory);
                $veroCompanyId = (int) $fixture['studies']['company_id'];
                $groups[$folder][$veroCompanyId]['masters'] ??= $masters['companies'][(string) $veroCompanyId]
                    ?? throw new RuntimeException("The Vero settings of company {$veroCompanyId} are missing in {$folder}.");
                $groups[$folder][$veroCompanyId]['fixtures'][$veroStudyId] = $fixture;
                $names[] = VeroToFinVeroMapper::seededName($fixture['studies']);
            }
        }
        $this->assertNamesAreFree($company, $names);
        $actor = $this->superAdmin();

        $builder = new VeroNonBankingStudiesSeeder;
        $driver = new ControllerDriver($actor);

        try {
            DB::transaction(function () use ($company, $groups, $builder, $driver) {
                foreach ($groups as $byVeroCompany) {
                    foreach ($byVeroCompany as ['masters' => $companyMasters, 'fixtures' => $fixtures]) {
                        $ids = $builder->addCompanySettings($company, $companyMasters, array_values($fixtures));

                        foreach ($fixtures as $fixture) {
                            $mapper = new VeroToFinVeroMapper($fixture, $companyMasters, $ids);
                            // the study form only offers the company's products: add the study's, keep the company's own
                            $streams = (array) ($company->product_types ?? []);
                            $company->forceFill(['product_types' => array_values(array_unique(array_merge($streams, $mapper->revenueStreams())))])->save();

                            $studyId = $builder->seedStudy($company, $driver, $mapper);
                            $builder->verify($studyId, $mapper);
                        }
                    }
                }
            });
        } finally {
            Auth::forgetGuards();   // the controllers ran as the super admin: no one stays signed in after
        }
    }

    public function down(): void
    {
        // the imported studies are left in place (see above)
    }

    private function company(): ?Company
    {
        $company = Company::query()->find(self::COMPANY_ID);
        if ($company === null) {
            if (app()->environment('production')) {
                throw new RuntimeException('Company 1 "Misr Finance" is missing: the Vero studies cannot be imported.');
            }

            return null;
        }
        $name = mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', (string) $company->name)));
        if ($name !== self::COMPANY_NAME) {
            throw new RuntimeException(sprintf('Company 1 is "%s", not "Misr Finance": the Vero studies were not imported.', $company->name));
        }

        return $company;
    }

    /** @param list<string> $names */
    private function assertNamesAreFree(Company $company, array $names): void
    {
        $normal = fn (string $n) => mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', $n)));
        $wanted = array_map($normal, $names);
        $taken = DB::table('financial_studies')->where('company_id', $company->id)->pluck('name')
            ->filter(fn ($n) => in_array($normal((string) $n), $wanted, true))->values()->all();

        if ($taken !== []) {
            throw new RuntimeException(sprintf('Company %d "%s" already has a study named %s: the Vero studies were not imported and nothing was changed.',
                $company->id, $company->name, implode(', ', array_map(fn ($n) => '"'.$n.'"', $taken))));
        }
    }

    private function superAdmin(): User
    {
        return User::query()->where('is_super_admin', true)->where('is_active', true)->orderBy('id')->first()
            ?? throw new RuntimeException('No active super admin to create the imported Vero studies.');
    }
};
