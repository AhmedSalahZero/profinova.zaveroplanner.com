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

// Moves two Vero Analysis non-banking studies into FinVero's existing "MAAK MicroFinance" company (the user's
// decision, 2026-11-17):
//  • Vero 140 "Maak Outlook" (2026, 1 year) and Vero 154 "test ali" (2027, 3 years), both microfinance studies of Vero
//    company 140;
//  • their inputs are the frozen copies of database/seeders/data/vero_import_2026_11_16 (production dump of
//    2026-11-16, see `_meta` in each file). Each page is saved and calculated through FinVero's own controller actions,
//    exactly as VeroNonBankingStudiesSeeder builds them (no calculated figure is copied from Vero);
//  • the company's settings (titles, departments, expense items, fixed assets, microfinance products) are created from
//    Vero's, so the company must still be empty: the migration stops, without changing anything, when it already has a
//    study or a setting;
//  • the studies are created by the first active super admin (no user is added);
//  • everything runs in one transaction: a page that refuses its data, or a disbursement total that is not Vero's,
//    leaves the database as it was and the migration pending.
// Without that company the migration does nothing, except in production where it stops (it must not be marked as run).
// down() leaves the studies: they may have been changed by their users since.
return new class extends Migration
{
    /** Vero study ids, in the order they are built. */
    public const VERO_STUDIES = [140, 154];

    /** FinVero company name, compared lower-case with repeated spaces collapsed (production: "MAAK  MicroFinance"). */
    public const COMPANY_NAME = 'maak microfinance';

    public const FIXTURES = 'seeders/data/vero_import_2026_11_16';

    /** Company settings the import creates: they must not exist yet (table => what the error calls them). */
    private const COMPANY_SETTINGS = [
        'manpower_titles' => 'manpower titles',
        'manpower_departments' => 'manpower departments',
        'expense_items' => 'expense items',
        'expense_categories' => 'expense categories',
        'fixed_asset_settings' => 'fixed asset settings',
        'microfinance_products' => 'microfinance products',
    ];

    public function up(): void
    {
        $company = $this->company();
        if ($company === null) {
            return;
        }
        $this->assertCompanyIsEmpty($company);
        if ((string) getenv('VERO_FIXTURES_DIR') !== '') {
            // the comparison gate's setting renames the studies and turns the checks into warnings
            throw new RuntimeException('Unset VERO_FIXTURES_DIR before running this migration.');
        }
        $actor = $this->superAdmin();

        $directory = database_path(self::FIXTURES);
        $fixtures = [];
        foreach (self::VERO_STUDIES as $veroStudyId) {
            $fixtures[$veroStudyId] = VeroFixture::study($veroStudyId, $directory);
        }
        $veroCompanyIds = array_values(array_unique(array_map(fn (array $f) => (int) $f['studies']['company_id'], $fixtures)));
        if (count($veroCompanyIds) !== 1) {
            throw new RuntimeException('The Vero studies to import belong to more than one Vero company.');
        }
        $companyMasters = VeroFixture::masters($directory)['companies'][(string) $veroCompanyIds[0]]
            ?? throw new RuntimeException("The Vero settings of company {$veroCompanyIds[0]} are missing.");

        $builder = new VeroNonBankingStudiesSeeder;
        $driver = new ControllerDriver($actor);

        try {
            DB::transaction(function () use ($company, $companyMasters, $fixtures, $builder, $driver) {
                $ids = $builder->rebuildCompanySettings($company, $companyMasters, array_values($fixtures));

                $streams = (array) ($company->product_types ?? []);
                foreach ($fixtures as $fixture) {
                    $mapper = new VeroToFinVeroMapper($fixture, $companyMasters, $ids);
                    // the study form only offers the company's products: add the study's, keep the company's own
                    $streams = array_values(array_unique(array_merge($streams, $mapper->revenueStreams())));
                    $company->forceFill(['product_types' => $streams])->save();

                    $studyId = $builder->seedStudy($company, $driver, $mapper);
                    $builder->verify($studyId, $mapper);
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
        $matches = Company::query()->get()
            ->filter(fn (Company $c) => mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', (string) $c->name))) === self::COMPANY_NAME)
            ->values();

        if ($matches->count() > 1) {
            throw new RuntimeException('More than one company is named "MAAK MicroFinance" (ids '.$matches->pluck('id')->implode(', ').').');
        }
        if ($matches->isEmpty() && app()->environment('production')) {
            throw new RuntimeException('No company named "MAAK MicroFinance": the Vero studies 140 and 154 cannot be imported.');
        }

        return $matches->first();
    }

    private function assertCompanyIsEmpty(Company $company): void
    {
        $found = [];
        $studies = DB::table('financial_studies')->where('company_id', $company->id)->count();
        if ($studies > 0) {
            $found[] = "{$studies} studies";
        }
        foreach (self::COMPANY_SETTINGS as $table => $label) {
            $count = DB::table($table)->where('company_id', $company->id)->count();
            if ($count > 0) {
                $found[] = "{$count} {$label}";
            }
        }

        if ($found !== []) {
            throw new RuntimeException(sprintf('Company %d "%s" is not empty (%s): the Vero studies 140 and 154 were not imported and nothing was changed.',
                $company->id, $company->name, implode(', ', $found)));
        }
    }

    private function superAdmin(): User
    {
        return User::query()->where('is_super_admin', true)->where('is_active', true)->orderBy('id')->first()
            ?? throw new RuntimeException('No active super admin to create the imported Vero studies.');
    }
};
