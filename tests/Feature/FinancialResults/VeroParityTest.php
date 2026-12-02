<?php

namespace Tests\Feature\FinancialResults;

use App\Services\FinancialResults\FinancialResultsAggregator;
use Carbon\Carbon;
use Database\Seeders\VeroNonBankingStudiesSeeder;
use Database\Seeders\VeroNovember2026StudiesSeeder;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  FinVero NBFS — the statements of the four Vero reference studies, line by line, month by month (phase 8)
//  Location: tests/Feature/FinancialResults/VeroParityTest.php
//
//  The seeder rebuilds Vero studies 140, 85, 149 and 127 through FinVero's own pages; every line of the income
//  statement, the balance sheet, the cash flow and the ODA statement must equal Vero's (the fixed Vero code on the
//  production copy of 14 November 2026: tests/Fixtures/vero_reference/, written by the comparison's
//  tools/export_reference.py) to 1 EGP a month. A balance built from many loans may differ by one more piaster per
//  loan (FinVero rounds every loan row to the piaster, Vero does not — the user's decision): study 85's ijara
//  portfolio (120 loans) and its totals (1,030 loans).
//
//  Slow (it seeds and calculates the four studies):  php artisan test --group=parity
// ══════════════════════════════════════════════════════════════════
#[Group('parity')]
class VeroParityTest extends TestCase
{
    public function test_every_line_of_the_four_reference_studies_matches_vero_every_month(): void
    {
        $seeder = app(VeroNonBankingStudiesSeeder::class);
        $seeder->studies = [140, 85, 149, 127];
        $seeder->run();

        $this->assertSame([], $this->differences($seeder, $seeder->studies, 'vero_reference'));
    }

    // The 15 November 2026 studies (production copy of 1 December 2026). Eight of them sell microfinance loans with an
    // installment paid in advance (163, 165, 168, 169, 172 to 175).
    public function test_every_line_of_the_november_2026_studies_matches_vero_every_month(): void
    {
        $seeder = app(VeroNovember2026StudiesSeeder::class);
        $seeder->run();

        $this->assertSame([], $this->differences($seeder, [149, 150, 151, 155, 157, 160, 163, 165, 167, 168, 169, 172, 173, 174, 175], 'vero_reference_2026_12_01'));
    }

    /**
     * @param  list<int>  $studies
     * @return list<string>
     */
    private function differences(VeroNonBankingStudiesSeeder $seeder, array $studies, string $folder): array
    {
        $differences = [];
        foreach ($studies as $veroStudyId) {
            $reference = json_decode((string) file_get_contents(base_path("tests/Fixtures/{$folder}/study_{$veroStudyId}.json")), true, 512, JSON_THROW_ON_ERROR);
            $m = $this->statements((int) $seeder->seededStudies[$veroStudyId]);
            $this->assertSame($reference['months'], array_values(array_filter(array_keys($m), fn ($k) => preg_match('/^\d{4}-\d{2}$/', (string) $k))), "study {$veroStudyId}: months");

            foreach ($reference['lines'] as $line) {
                $tolerance = $this->tolerance($reference, $line['line']);
                foreach ($reference['months'] as $i => $month) {
                    $finvero = 0.0;
                    foreach ($line['finvero'] as [$sign, $key]) {
                        $value = $m[$month][$key] ?? 0;
                        $finvero += $sign * (is_numeric($value) ? (float) $value : 0.0);
                    }
                    if (abs($finvero - $line['vero'][$i]) > $tolerance) {
                        $differences[] = sprintf('study %d %s — %s %s: FinVero %s, Vero %s', $veroStudyId, $line['statement'], $line['line'], $month,
                            number_format($finvero, 2), number_format($line['vero'][$i], 2));
                        break;   // the first month of a line is enough
                    }
                }
            }
        }

        return $differences;
    }

    /** FinancialResultsController::buildStudyMonths and the engine, as the results page runs them */
    private function statements(int $studyId): array
    {
        $study = DB::table('financial_studies')->find($studyId);
        $months = [];
        $current = Carbon::parse($study->study_start_date)->startOfMonth();
        for ($i = 0; $i < (int) $study->duration_years * 12; $i++) {
            $months[] = $current->format('Y-m');
            $current->addMonth();
        }

        return FinancialResultsAggregator::build((int) $study->id, $months, $study,
            json_decode($study->general_assumptions ?? '{}', true) ?? [], json_decode($study->products ?? '[]', true) ?? []);
    }

    private function tolerance(array $reference, string $line): float
    {
        foreach ($reference['loan_rounding_tolerances'] as $rule) {
            if ((isset($rule['line']) && $rule['line'] === $line) || (isset($rule['line_regex']) && preg_match('/'.str_replace('/', '\/', $rule['line_regex']).'/', $line))) {
                return $reference['tolerance'] + 0.01 * $rule['loans'];
            }
        }

        return (float) $reference['tolerance'];
    }
}
