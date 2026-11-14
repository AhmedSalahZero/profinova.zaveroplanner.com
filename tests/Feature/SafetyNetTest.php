<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  FinVero NBFS — Safety net
//  Location: tests/Feature/SafetyNetTest.php
//  Proves the tests run on the separate test database and that all
//  your migrations build a complete database from zero.
// ══════════════════════════════════════════════════════════════════
class SafetyNetTest extends TestCase
{
    public function test_tests_run_on_the_separate_mysql_test_database(): void
    {
        $this->assertSame('mysql', DB::connection()->getDriverName());
        $this->assertSame('finvero_nbfs_test', DB::connection()->getDatabaseName());
    }

    public function test_the_real_database_name_is_never_used(): void
    {
        $this->assertNotSame('finvero_nbfs', DB::connection()->getDatabaseName());
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName());
    }

    public function test_migrations_build_the_core_tables_from_zero(): void
    {
        foreach (['users', 'companies', 'financial_studies', 'study_section_statuses'] as $table) {
            $this->assertTrue(Schema::hasTable($table), "Table {$table} is missing after migrating");
        }
    }

    public function test_the_app_runs_in_testing_mode_with_safe_drivers(): void
    {
        $this->assertSame('testing', app()->environment());
        $this->assertSame('array', config('cache.default'));
        $this->assertSame('sync', config('queue.default'));
        $this->assertSame('array', config('session.driver'));
    }
}
