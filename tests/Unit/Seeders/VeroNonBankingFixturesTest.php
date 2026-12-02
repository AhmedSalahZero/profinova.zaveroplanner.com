<?php

namespace Tests\Unit\Seeders;

use Database\Seeders\Support\VeroNonBanking\VeroFixture;
use Database\Seeders\VeroNonBankingStudiesSeeder;
use Database\Seeders\VeroNovember2026StudiesSeeder;
use PHPUnit\Framework\TestCase;

// ══════════════════════════════════════════════════════════════════
//  FinVero NBFS — the frozen Vero Analysis study files
//  Location: tests/Unit/Seeders/VeroNonBankingFixturesTest.php
//
//  Rule: the files keep only what a user typed into Vero (no results
//  Vero calculated), say where they came from, and carry exactly the
//  company settings the studies of each company refer to.
// ══════════════════════════════════════════════════════════════════
class VeroNonBankingFixturesTest extends TestCase
{
    /** Vero tables that hold results, never inputs. */
    private const OUTPUT_TABLES = [
        'income_statement_reports', 'income_statements', 'balance_sheets', 'cashflow_statement_reports',
        'cash_in_out_statements', 'loan_schedule_payments', 'revenue_contracts', 'fixed_asset_statements',
        'securitization_loan_schedules', 'fixed_assets_loan_schedule_payments', 'sensitivity_loan_schedule_payments',
    ];

    /** Vero columns that hold calculated schedules. */
    private const OUTPUT_COLUMNS = [
        'statement', 'payment_amounts', 'collection_statements', 'withhold_statements', 'salary_expenses',
        'salary_payments', 'tax_and_social_insurance_statement', 'depreciation_statement', 'ffe_payment',
        'monthly_admin_fees_amounts', 'monthly_ecl_values', 'interest_revenue', 'bank_interest_expense',
    ];

    public function test_each_study_file_says_where_it_came_from(): void
    {
        foreach (VeroNonBankingStudiesSeeder::VERO_STUDIES as $id) {
            $meta = VeroFixture::study($id)['_meta'];

            $this->assertSame($id, $meta['vero_study_id']);
            $this->assertSame(VeroFixture::SCHEMA_VERSION, $meta['schema_version']);
            $this->assertSame('veroanalysisb_non_banking_services_2026-11-14.sql', $meta['source_dump']);
            $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $meta['source_dump_sha256']);
            $this->assertMatchesRegularExpression('/^[0-9a-f]{40}$/', $meta['vero_git_sha']);
        }
    }

    public function test_the_files_hold_inputs_only(): void
    {
        foreach (VeroNonBankingStudiesSeeder::VERO_STUDIES as $id) {
            $fixture = VeroFixture::study($id);
            foreach (self::OUTPUT_TABLES as $table) {
                $this->assertArrayNotHasKey($table, $fixture, "study {$id} must not carry Vero results ({$table})");
            }
            foreach ($fixture as $table => $rows) {
                if (! is_array($rows) || in_array($table, ['_meta', 'expected', 'studies'], true)) {
                    continue;
                }
                foreach (array_is_list($rows) ? $rows : [$rows] as $row) {
                    foreach (self::OUTPUT_COLUMNS as $column) {
                        $this->assertArrayNotHasKey($column, (array) $row, "study {$id} {$table} must not carry {$column}");
                    }
                }
            }
        }
    }

    public function test_the_company_settings_are_exactly_the_ones_the_studies_use(): void
    {
        $masters = VeroFixture::masters()['companies'];

        // Several studies can share a company (Vero company 140 has studies 140, 149 and 127): the company file
        // holds exactly what all of them refer to, nothing more.
        $usedByCompany = [];
        foreach (VeroNonBankingStudiesSeeder::VERO_STUDIES as $id) {
            $fixture = VeroFixture::study($id);
            $cid = (string) $fixture['studies']['company_id'];
            $usedByCompany[$cid]['positions'] = array_merge($usedByCompany[$cid]['positions'] ?? [], array_column($fixture['manpowers'] ?? [], 'position_id'));
            $usedByCompany[$cid]['expense_names'] = array_merge($usedByCompany[$cid]['expense_names'] ?? [], array_column($fixture['expenses'] ?? [], 'expense_name_id'));
        }
        $this->assertSame([140, 31], array_keys($usedByCompany));   // PHP turns numeric keys into integers

        foreach ($usedByCompany as $cid => $used) {
            $company = $masters[(string) $cid];
            foreach (['positions', 'expense_names'] as $key) {
                $ids = array_column($company[$key], 'id');
                sort($ids);
                $want = array_values(array_unique(array_map('intval', $used[$key])));
                sort($want);
                $this->assertSame($want, $ids, "company {$cid} {$key}");
            }
            foreach ($company['positions'] as $p) {
                $this->assertContains($p['department_id'], array_column($company['departments'], 'id'), "department of position {$p['id']}");
            }
        }
    }

    public function test_the_expected_totals_match_the_rows_they_summarise(): void
    {
        $sum = fn (array $rows, string $col) => array_sum(array_map(fn ($r) => array_sum(array_map('floatval', (array) $r[$col])), $rows));

        $f85 = VeroFixture::study(85);
        $this->assertEqualsWithDelta($f85['expected']['leasing_disbursements'], $sum($f85['leasing_revenue_stream_breakdowns'], 'loan_amounts'), 0.01);
        $this->assertEqualsWithDelta($f85['expected']['direct_factoring_face_value'], $sum($f85['direct_factoring_breakdowns'], 'loan_amounts'), 0.01);
        $this->assertEqualsWithDelta($f85['expected']['reverse_factoring_disbursements'], $sum($f85['reverse_factoring_breakdowns'], 'loan_amounts'), 0.01);
        $this->assertEqualsWithDelta($f85['expected']['ijara_disbursements'], $sum($f85['ijara_mortgage_breakdowns'], 'loan_amounts'), 0.01);
        $this->assertSame(500_000_000, (int) $f85['expected']['manual_equity_injection']);
        $this->assertSame(495_000_000, (int) VeroFixture::study(140)['expected']['microfinance_disbursements']);

        $f127 = VeroFixture::study(127);
        $this->assertEqualsWithDelta($f127['expected']['leasing_disbursements'], $sum($f127['leasing_revenue_stream_breakdowns'], 'loan_amounts'), 0.01);
        $this->assertSame([2_000_000_000, 2_800_000_000, 2_400_000_000], [
            (int) $f127['expected']['leasing_disbursements'],
            (int) $f127['expected']['reverse_factoring_disbursements'],
            (int) $f127['expected']['ijara_disbursements'],
        ]);
        $this->assertSame(2_626_000_000, (int) VeroFixture::study(149)['expected']['microfinance_disbursements']);
    }

    public function test_the_expected_totals_count_only_the_months_of_the_study(): void
    {
        // Vero runs one-year studies on 24 months internally: study 127's leasing schedule holds 24 months
        // (3.6 billion), but the study and its statements are 12 months (2.0 billion).
        $f127 = VeroFixture::study(127);
        $schedule = $f127['leasing_revenue_stream_breakdowns'][0]['monthly_loan_amounts'];

        $this->assertSame(24, $f127['_meta']['vero_internal_months']);
        $this->assertCount(24, $schedule);
        $this->assertEqualsWithDelta(3_600_000_020, array_sum(array_map('floatval', $schedule)), 0.01);
        $this->assertEqualsWithDelta(2_000_000_000, array_sum(array_map('floatval', array_slice($schedule, 0, 12))), 0.01);
        $this->assertEqualsWithDelta(2_000_000_000, $f127['expected']['leasing_disbursements'], 0.01);
    }

    public function test_company_31_is_marked_as_missing_from_vero(): void
    {
        $company = VeroFixture::masters()['companies']['31'];

        $this->assertNull($company['vero_company_name']);
        $this->assertStringContainsString('no longer exists', $company['vero_company_note']);
        $this->assertSame('Misr Finance For Financial Service', VeroFixture::masters()['companies']['140']['vero_company_name']);
    }

    public function test_the_november_2026_files_hold_the_inputs_of_every_study_and_say_where_they_came_from(): void
    {
        $directory = dirname(__DIR__, 3).'/database/seeders/data/vero_2026_11';
        $this->assertSame(VeroNovember2026StudiesSeeder::VERO_STUDIES, VeroFixture::studyIds($directory));

        $masters = VeroFixture::masters($directory)['companies'];
        $this->assertSame([140, 144], array_keys($masters));
        foreach (VeroNovember2026StudiesSeeder::VERO_STUDIES as $id) {
            $fixture = VeroFixture::study($id, $directory);
            $this->assertSame('veroanalysisb_non_banking_services_2026-12-01.sql', $fixture['_meta']['source_dump']);
            $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $fixture['_meta']['source_dump_sha256']);
            foreach (self::OUTPUT_TABLES as $table) {
                $this->assertArrayNotHasKey($table, $fixture, "study {$id} must not carry Vero results ({$table})");
            }
            $company = $masters[(string) $fixture['studies']['company_id']];
            foreach (['manpowers' => ['position_id', 'positions'], 'expenses' => ['expense_name_id', 'expense_names']] as $table => [$column, $list]) {
                foreach ($fixture[$table] ?? [] as $row) {
                    $this->assertContains((int) $row[$column], array_map('intval', array_column($company[$list], 'id')), "study {$id} {$table}");
                }
            }
        }
    }
}
