<?php

namespace Database\Seeders\Support\VeroNonBanking;

use RuntimeException;

/**
 * Loads the frozen copies of Vero Analysis non-banking studies kept in database/seeders/data/vero_nonbanking/.
 *
 * The JSON files hold only the INPUTS a user typed into Vero (no calculated statements), exported once from the
 * production dump `veroanalysisb_non_banking_services_2026-11-14.sql` (see `_meta` inside each file).
 */
final class VeroFixture
{
    public const SCHEMA_VERSION = 1;

    public static function directory(?string $directory = null): string
    {
        // a caller may name its own frozen copies (the 2026-11-17 import migration reads data/vero_import_2026_11_16)
        if ($directory !== null) {
            return rtrim($directory, DIRECTORY_SEPARATOR);
        }
        // the comparison gate seeds every production study (round 2) from fixtures kept outside the repository, named by
        // the process environment (not .env): VERO_FIXTURES_DIR=/path php artisan db:seed --class=…
        $directory = (string) getenv('VERO_FIXTURES_DIR');

        return $directory !== '' ? rtrim($directory, DIRECTORY_SEPARATOR) : dirname(__DIR__, 2).DIRECTORY_SEPARATOR.'data'.DIRECTORY_SEPARATOR.'vero_nonbanking';
    }

    /** @return list<int> the Vero study ids with a fixture in directory() */
    public static function studyIds(?string $directory = null): array
    {
        $ids = array_map(fn (string $path) => (int) preg_replace('/\D/', '', basename($path)), glob(self::directory($directory).DIRECTORY_SEPARATOR.'study_*.json') ?: []);
        sort($ids);

        return $ids;
    }

    /** @return array<string, mixed> */
    public static function study(int $veroStudyId, ?string $directory = null): array
    {
        $data = self::read("study_{$veroStudyId}.json", $directory);

        if ((int) ($data['_meta']['vero_study_id'] ?? 0) !== $veroStudyId) {
            throw new RuntimeException("Fixture study_{$veroStudyId}.json describes another study.");
        }
        if (! isset($data['studies']['company_id'])) {
            throw new RuntimeException("Fixture study_{$veroStudyId}.json has no study row.");
        }

        return $data;
    }

    /** @return array<string, mixed> */
    public static function masters(?string $directory = null): array
    {
        return self::read('masters.json', $directory);
    }

    /** @return array<string, mixed> */
    private static function read(string $file, ?string $directory = null): array
    {
        $path = self::directory($directory).DIRECTORY_SEPARATOR.$file;
        if (! is_file($path)) {
            throw new RuntimeException("Vero fixture not found: {$path}");
        }

        $data = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
        if (! is_array($data) || (int) ($data['_meta']['schema_version'] ?? 0) !== self::SCHEMA_VERSION) {
            throw new RuntimeException("Vero fixture {$file} has an unsupported schema_version (expected ".self::SCHEMA_VERSION.').');
        }

        return $data;
    }
}
