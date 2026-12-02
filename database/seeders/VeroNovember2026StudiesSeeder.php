<?php

namespace Database\Seeders;

use RuntimeException;

/**
 * Recreates the Vero Analysis non-banking studies created in November 2026, to compare the two systems' statements.
 *
 *   php artisan db:seed --class=VeroNovember2026StudiesSeeder
 *
 *   Vero company 140 (14 studies) → company "Misr Finance For Financial Service — Nov 2026 (Vero 140)"
 *   Vero company 144 (study 150)  → company "ProFinova — Nov 2026 (Vero 144)"
 *
 * The inputs come from database/seeders/data/vero_2026_11, exported from the production dump of 2026-12-01. Vero 148 is
 * left out: its inputs are the ones compared on 2026-11-16. Vero 152, 153 and 154 were deleted in Vero before the dump.
 *
 * The companies and managers are its own (the company settings are rebuilt on every run, and the studies of the first
 * seeder point at theirs). Like its parent: local / testing only, safe to re-run.
 */
class VeroNovember2026StudiesSeeder extends VeroNonBankingStudiesSeeder
{
    /** Vero study ids (fixture files study_{id}.json). */
    public const VERO_STUDIES = [149, 150, 151, 155, 157, 160, 163, 165, 167, 168, 169, 172, 173, 174, 175];

    public const MARKER = 'seed:vero-november-2026';

    /** @var list<int> */
    public array $studies = self::VERO_STUDIES;

    public function run(): void
    {
        // the comparison gate's setting renames the studies and turns the checks into warnings
        if ((string) getenv('VERO_FIXTURES_DIR') !== '') {
            throw new RuntimeException('Unset VERO_FIXTURES_DIR before running VeroNovember2026StudiesSeeder.');
        }

        parent::run();
    }

    protected function fixturesDirectory(): ?string
    {
        return database_path('seeders/data/vero_2026_11');
    }

    protected function companyName(int $veroCompanyId, ?string $veroCompanyName): string
    {
        return ($veroCompanyName ?? 'Vero Company')." — Nov 2026 (Vero {$veroCompanyId})";
    }

    protected function managerEmail(int $veroCompanyId): string
    {
        return "vero{$veroCompanyId}.nov2026.manager@finvero.local";
    }
}
