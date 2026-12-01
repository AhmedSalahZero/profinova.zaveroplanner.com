<?php

namespace Tests\Feature\Migrations;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  FinVero NBFS — what the bank lent with each Portfolio Mortgage purchase
//  Location: tests/Feature/Migrations/PortfolioMortgageBankLentColumnTest.php
//
//  The migration adds new_disbursements_bank to portfolio_mortgage_projection_results, as 2026_11_15_000001 added it
//  for Direct Factoring and Consumer Finance. It only adds a column: the rows calculated before keep NULL (the old rule
//  until Calculate is pressed again, tests/Feature/FinancialResults/PortfolioMortgageStatementsTest.php).
// ══════════════════════════════════════════════════════════════════
class PortfolioMortgageBankLentColumnTest extends TestCase
{
    private const MIGRATION = 'migrations/2026_11_24_000001_add_new_disbursements_bank_to_portfolio_mortgage_projection_results.php';

    private function column(): ?object
    {
        return DB::selectOne(
            'select is_nullable as nullable, data_type as type, numeric_precision as digits, numeric_scale as decimals
               from information_schema.columns
              where table_schema = database() and table_name = ? and column_name = ?',
            ['portfolio_mortgage_projection_results', 'new_disbursements_bank']
        );
    }

    // The schema change ends the test's transaction (MySQL commits it), so the next test starts on a fresh database
    // (RefreshDatabase sees it); the test only touches the schema.
    public function test_it_adds_a_nullable_decimal_and_down_removes_it(): void
    {
        $column = $this->column();
        $this->assertNotNull($column, 'added by the migrations');
        $this->assertSame(['YES', 'decimal', 20, 4], [$column->nullable, $column->type, (int) $column->digits, (int) $column->decimals]);

        $migration = require database_path(self::MIGRATION);
        $migration->up();   // already there: nothing changes
        $this->assertNotNull($this->column());

        $migration->down();
        $this->assertNull($this->column());

        $migration->up();
        $this->assertNotNull($this->column());
    }
}
