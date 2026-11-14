<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  FinVero NBFS — Database structure
//  Location: tests/Feature/DatabaseStructureTest.php
//  Locks the table and column names the calculations depend on
//  (the "Known Gotchas" in the project file). If someone renames a
//  column by mistake, this fails first and says exactly which one.
// ══════════════════════════════════════════════════════════════════
class DatabaseStructureTest extends TestCase
{
    private function assertColumns(string $table, array $columns): void
    {
        $this->assertTrue(Schema::hasTable($table), "Table {$table} does not exist");
        foreach ($columns as $column) {
            $this->assertTrue(Schema::hasColumn($table, $column), "{$table}.{$column} does not exist");
        }
    }

    private function assertNoColumns(string $table, array $columns): void
    {
        foreach ($columns as $column) {
            $this->assertFalse(Schema::hasColumn($table, $column), "{$table}.{$column} should NOT exist");
        }
    }

    public function test_every_projection_table_exists(): void
    {
        foreach ([
            'leasing', 'ijara', 'direct_factoring', 'reverse_factoring', 'portfolio_mortgage',
            'consumer_finance', 'sukuk', 'microfinance', 'sukuk_issuance',
        ] as $stream) {
            $this->assertTrue(Schema::hasTable("{$stream}_projection_rows"), "{$stream}_projection_rows is missing");
            $this->assertTrue(Schema::hasTable("{$stream}_projection_results"), "{$stream}_projection_results is missing");
        }
    }

    public function test_users_and_companies(): void
    {
        $this->assertColumns('users', ['company_id', 'is_super_admin', 'role', 'is_active', 'theme', 'max_users']);
        $this->assertColumns('companies', [
            'parent_id', 'product_types', 'enabled_features', 'deleted_at',
            'subscription_start_date', 'subscription_duration_months', 'subscription_end_date',
        ]);
    }

    public function test_financial_studies_has_no_soft_deletes(): void
    {
        $this->assertColumns('financial_studies', [
            'company_id', 'study_type', 'products', 'expenses_data', 'fixed_assets_data',
            'general_assumptions', 'is_dashboard_study', 'corporate_tax_rate',
        ]);
        $this->assertNoColumns('financial_studies', ['deleted_at']);
    }

    public function test_section_status_tracking(): void
    {
        $this->assertColumns('study_section_statuses', [
            'study_id', 'section', 'is_saved', 'is_calculated', 'needs_recalculation', 'calculated_summary',
        ]);
        $this->assertNoColumns('study_section_statuses', ['summary']);
    }

    public function test_company_settings_column_names(): void
    {
        $this->assertColumns('expense_categories', ['category_name', 'cost_center']);
        $this->assertNoColumns('expense_categories', ['name']);
        $this->assertColumns('expense_items', ['item_name']);
        $this->assertNoColumns('expense_items', ['name']);
        $this->assertColumns('manpower_titles', ['title_name', 'manpower_department_id', 'is_branch_title']);
        $this->assertColumns('fixed_asset_settings', ['asset_name', 'asset_type', 'is_employee_asset', 'is_branch_asset']);
    }

    public function test_actuals_and_variance_use_line_key_and_month(): void
    {
        $this->assertColumns('study_actual_results', ['study_id', 'line_key', 'month']);
        $this->assertNoColumns('study_actual_results', ['row_key', 'month_index']);
        $this->assertColumns('study_variance_notes', ['study_id', 'line_key', 'month']);
    }

    public function test_microfinance_tables(): void
    {
        $this->assertColumns('microfinance_projection_results', ['study_id', 'month_index', 'manpower_cost', 'source']);
        $this->assertColumns('microfinance_branch_expenses', ['expense_category', 'expense_name']);
        $this->assertNoColumns('microfinance_branch_expenses', ['expense_category_id', 'expense_item_id']);
        $this->assertColumns('microfinance_new_branch_configs', ['branch_openings', 'product_mix_config']);
        $this->assertTrue(Schema::hasTable('microfinance_branch_expense_results'));
    }

    public function test_stream_results_keep_balance_sheet_accruals(): void
    {
        foreach (['leasing', 'ijara', 'direct_factoring', 'reverse_factoring'] as $stream) {
            $this->assertColumns("{$stream}_projection_results", ['bs_accrued_revenue', 'bs_accrued_expense']);
        }

        // Portfolio Mortgage: the discount fee is deferred revenue, so only the bank accrual is stored here
        $this->assertColumns('portfolio_mortgage_projection_results', ['bs_accrued_expense']);
    }

    public function test_sukuk_issuance_results_hold_cash_flow_items(): void
    {
        $this->assertColumns('sukuk_issuance_projection_results', ['distribution_paid']);
    }

    public function test_securitization_tables(): void
    {
        $this->assertColumns('securitization_configs', ['study_id']);
        $this->assertColumns('securitization_results', ['cohort_monthly_data']);
    }

    public function test_credit_rating_tables(): void
    {
        foreach ([
            'credit_rating_sessions', 'credit_rating_stream_results', 'customer_credit_sessions',
            'customer_credit_criterion_scores', 'customer_credit_kpi_checks', 'customer_credit_settings',
            'kpi_company_preferences',
        ] as $table) {
            $this->assertTrue(Schema::hasTable($table), "Table {$table} is missing");
        }
        $this->assertColumns('kpi_company_preferences', ['company_id', 'kpi_definition_id', 'is_hidden']);
    }

    public function test_financial_statements_and_sales_data(): void
    {
        $this->assertColumns('financial_statements', ['status']);
        $this->assertNoColumns('financial_statements', ['name', 'deleted_at']);
        $this->assertColumns('sales_data', ['upload_id', 'loan_disbursement_date']);
        $this->assertNoColumns('sales_data', ['date']);
    }
}
