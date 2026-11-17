<?php

namespace Tests\Unit\Seeders;

use Database\Seeders\Support\VeroNonBanking\VeroFixture;
use PHPUnit\Framework\TestCase;

// ══════════════════════════════════════════════════════════════════
//  FinVero NBFS — the frozen Vero studies the 2026-11-17 migration imports
//  Location: tests/Unit/Seeders/VeroImportFixturesTest.php
//
//  Rule: database/seeders/data/vero_import_2026_11_16 holds Vero 140 "Maak Outlook" and Vero 154 "test ali" as a
//  user typed them into Vero (no results Vero calculated), says which production copy they came from (2026-11-16),
//  and carries exactly the settings of Vero company 140 the two studies refer to.
// ══════════════════════════════════════════════════════════════════
class VeroImportFixturesTest extends TestCase
{
    private const STUDIES = [140, 154];

    /** Vero tables and columns that hold results, never inputs (as VeroNonBankingFixturesTest). */
    private const OUTPUT_TABLES = [
        'income_statement_reports', 'income_statements', 'balance_sheets', 'cashflow_statement_reports',
        'cash_in_out_statements', 'loan_schedule_payments', 'revenue_contracts', 'fixed_asset_statements',
        'securitization_loan_schedules', 'fixed_assets_loan_schedule_payments', 'sensitivity_loan_schedule_payments',
    ];

    private const OUTPUT_COLUMNS = [
        'statement', 'payment_amounts', 'collection_statements', 'withhold_statements', 'salary_expenses',
        'salary_payments', 'tax_and_social_insurance_statement', 'depreciation_statement', 'ffe_payment',
        'monthly_admin_fees_amounts', 'monthly_ecl_values', 'interest_revenue', 'bank_interest_expense',
    ];

    private function directory(): string
    {
        return dirname(__DIR__, 3).'/database/seeders/data/vero_import_2026_11_16';
    }

    public function test_the_folder_holds_exactly_the_two_studies(): void
    {
        $this->assertSame(self::STUDIES, VeroFixture::studyIds($this->directory()));
    }

    public function test_each_file_says_where_it_came_from(): void
    {
        $masters = VeroFixture::masters($this->directory())['_meta'];
        foreach (self::STUDIES as $id) {
            $meta = VeroFixture::study($id, $this->directory())['_meta'];

            $this->assertSame($id, $meta['vero_study_id']);
            $this->assertSame(140, $meta['vero_company_id']);
            $this->assertSame(VeroFixture::SCHEMA_VERSION, $meta['schema_version']);
            $this->assertSame('veroanalysisb_non_banking_services_2026-11-16.sql', $meta['source_dump']);
            $this->assertSame($masters['source_dump_sha256'], $meta['source_dump_sha256']);
            $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $meta['source_dump_sha256']);
            $this->assertMatchesRegularExpression('/^[0-9a-f]{40}$/', $meta['vero_git_sha']);
        }
    }

    public function test_the_files_hold_inputs_only(): void
    {
        foreach (self::STUDIES as $id) {
            $fixture = VeroFixture::study($id, $this->directory());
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

    public function test_they_are_the_two_maak_microfinance_studies(): void
    {
        $s140 = VeroFixture::study(140, $this->directory());
        $s154 = VeroFixture::study(154, $this->directory());

        $this->assertSame(['Maak Outlook', '2026-01-01', 1], [$s140['studies']['name'], $s140['studies']['study_start_date'], (int) $s140['studies']['duration_in_years']]);
        $this->assertSame(['test ali', '2027-01-01', 3], [$s154['studies']['name'], $s154['studies']['study_start_date'], (int) $s154['studies']['duration_in_years']]);
        foreach ([$s140, $s154] as $fixture) {
            $this->assertSame(1, (int) $fixture['studies']['has_micro_finance']);
            foreach (['has_leasing', 'has_direct_factoring', 'has_reverse_factoring', 'has_ijara_mortgage', 'has_portfolio_mortgage', 'has_consumer_finance', 'has_securitization'] as $flag) {
                $this->assertSame(0, (int) $fixture['studies'][$flag], $flag);
            }
        }
        $this->assertSame(495_000_000, (int) $s140['expected']['microfinance_disbursements']);
        $this->assertSame(8_366_800_000, (int) $s154['expected']['microfinance_disbursements']);
        $this->assertSame(200_000_000, (int) $s154['expected']['manual_equity_injection']);
    }

    public function test_the_company_settings_are_exactly_the_ones_the_studies_use(): void
    {
        $masters = VeroFixture::masters($this->directory())['companies'];
        $this->assertSame(['140'], array_map('strval', array_keys($masters)));
        $company = $masters['140'];
        $this->assertSame('Misr Finance For Financial Service', $company['vero_company_name']);

        $used = ['positions' => [], 'expense_names' => [], 'fixed_asset_names' => []];
        foreach (self::STUDIES as $id) {
            $fixture = VeroFixture::study($id, $this->directory());
            $used['positions'] = array_merge($used['positions'], array_column($fixture['manpowers'] ?? [], 'position_id'));
            $used['expense_names'] = array_merge($used['expense_names'], array_column($fixture['expenses'] ?? [], 'expense_name_id'));
            // Vero keeps name_id 0 for an asset with no name (study 154: a new-branch row of cost 0, and a
            // per-employee asset for no position, which Vero does not buy)
            $used['fixed_asset_names'] = array_merge($used['fixed_asset_names'],
                array_filter(array_column($fixture['fixed_assets'] ?? [], 'name_id'), fn ($v) => (int) $v !== 0),
                array_column($fixture['fixed_asset_opening_balances'] ?? [], 'name_id'));
        }
        foreach ($used as $key => $ids) {
            $have = array_map('intval', array_column($company[$key], 'id'));
            sort($have);
            $want = array_values(array_unique(array_map('intval', $ids)));
            sort($want);
            $this->assertSame($want, $have, "company 140 {$key}");
        }
        foreach ($company['positions'] as $p) {
            $this->assertContains($p['department_id'], array_column($company['departments'], 'id'), "department of position {$p['id']}");
        }
    }
}
