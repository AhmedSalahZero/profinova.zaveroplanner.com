<?php

namespace Tests\Concerns;

use App\Services\FinancialResults\FinancialResultsAggregator;
use Illuminate\Support\Facades\DB;

// ══════════════════════════════════════════════════════════════════
//  FinVero NBFS — shared helpers for the Financial Results tests
//  Location: tests/Concerns/BuildsFinancialResults.php
//
//  scenario([...]) builds a small study in the test database, runs the
//  REAL Financial Results engine on it (the same call the Results page
//  makes) and returns the monthly figures: [ '2026-01' => [ keys… ], … ].
//
//  Options (all optional):
//    years       study length in years                         (default 1)
//    tax         corporate tax rate, %                         (default 22.5)
//    ga          general assumptions (rates, reserves…)        (merged over the defaults below)
//    streams     active streams, e.g. ['leasing']              (default none)
//    expenses    list of expense definitions                   (default none)
//    assets      new fixed assets (General tab)                (default none)
//    opening     opening balance: cash, equity, fixed_assets, portfolio, liabilities, rou_assets
//    results     rows for stream result tables: ['leasing_projection_results' => [ … ]]
//
//  Defaults: no interest on surplus cash (so a test sees only what it
//  sets up), legal reserve 5 % (no cap), no profit distribution — under the keys the General Assumptions
//  page saves ("reserve", "profit_*"; fix K).
// ══════════════════════════════════════════════════════════════════
trait BuildsFinancialResults
{
    /** @return list<string> e.g. ['2026-01', '2026-02', …] */
    protected function months(int $count = 12, string $start = '2026-01'): array
    {
        $months = [];
        [$year, $month] = array_map('intval', explode('-', $start));
        for ($i = 0; $i < $count; $i++) {
            $months[] = sprintf('%04d-%02d', $year + intdiv($month - 1 + $i, 12), (($month - 1 + $i) % 12) + 1);
        }

        return $months;
    }

    /** Fixed monthly list helper, e.g. each(0.0, 12). */
    protected function each(float|int $value, int $count = 12): array
    {
        return array_fill(0, $count, $value);
    }

    /** @return array<string, array<string,mixed>> month → all figures of the engine */
    protected function scenario(array $o = []): array
    {
        $years  = $o['years'] ?? 1;
        $count  = $years * 12;
        $months = $this->months($count);

        $companyId = $o['company_id'] ?? DB::table('companies')->insertGetId(['name' => 'FR Test Co ' . uniqid()]);

        $ga = array_merge([
            'credit_interest'   => $this->each(0, $count),   // no interest on surplus cash
            'reserve'           => ['legal_reserve_rate' => 5],
            'cbe_changes'       => $this->each(0, $count),
        ], $o['ga'] ?? []);

        $studyId = DB::table('financial_studies')->insertGetId([
            'company_id'          => $companyId,
            'name'                => 'FR Test Study',
            'study_start_date'    => '2026-01-01',
            'duration_years'      => $years,
            'corporate_tax_rate'  => $o['tax'] ?? 22.5,
            'general_assumptions' => json_encode($ga),
            'products'            => json_encode($o['streams'] ?? []),
            'expenses_data'       => json_encode($o['expenses'] ?? []),
            'fixed_assets_data'   => json_encode($o['assets'] ?? []),
        ] + (isset($o['per_employee_assets']) ? ['per_employee_assets_data' => json_encode($o['per_employee_assets'])] : [])
          + (isset($o['operation_start']) ? ['operation_start_date' => $o['operation_start'] . '-01'] : []));

        $opening = $o['opening'] ?? [];
        if ($opening) {
            DB::table('study_opening_balances')->insert([
                'financial_study_id' => $studyId,
                'cash_bank'          => $opening['cash'] ?? 0,
                'equity_data'        => json_encode($opening['equity'] ?? []),
                'fixed_assets'       => json_encode($opening['fixed_assets'] ?? []),
                'portfolio'          => json_encode($opening['portfolio'] ?? []),
                'liabilities_data'   => json_encode($opening['liabilities'] ?? []),
            ] + (isset($opening['rou_assets']) ? ['rou_assets' => json_encode($opening['rou_assets'])] : []));
        }

        foreach ($o['results'] ?? [] as $table => $rows) {
            foreach ($rows as $row) {
                DB::table($table)->insert(['study_id' => $studyId] + $row);
            }
        }

        $study = DB::table('financial_studies')->find($studyId);

        return FinancialResultsAggregator::build($studyId, $months, $study, $ga, $o['streams'] ?? []);
    }

    /** One value from one month. */
    protected function at(array $m, string $month, string $key): float
    {
        return (float) ($m[$month][$key] ?? 0);
    }

    /** A key over every month, as a list. */
    protected function series(array $m, string $key): array
    {
        $out = [];
        foreach ($m as $month => $row) {
            if (is_array($row) && preg_match('/^\d{4}-\d{2}$/', (string) $month)) {
                $out[$month] = (float) ($row[$key] ?? 0);
            }
        }

        return $out;
    }

    /** Money is compared to the cent. */
    protected function assertMoney(float $expected, float $actual, string $message = '', float $delta = 0.011): void
    {
        $this->assertEqualsWithDelta($expected, $actual, $delta, $message);
    }

    /** The balance sheet must balance in every single month. */
    protected function assertBalanced(array $m, string $message = ''): void
    {
        foreach ($this->series($m, 'bs_check') as $month => $check) {
            $this->assertEqualsWithDelta(0.0, $check, 0.05, trim("{$message} balance sheet check in {$month}"));
        }
    }
}
