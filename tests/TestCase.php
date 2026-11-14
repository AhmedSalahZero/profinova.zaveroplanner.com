<?php

namespace Tests;

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;

// ══════════════════════════════════════════════════════════════════
//  FinVero NBFS — Base test case
//  Location: tests/TestCase.php
//
//  Every automated test extends this. Run them all with:
//      php artisan test
//
//  SAFETY: the tests build and wipe their own MySQL database. This file
//  refuses to start unless the database name ends with "_test", so your
//  real data (finvero_nbfs) can never be erased by a test run.
//
//  withoutVite() → tests check the server, not the built screens
// ══════════════════════════════════════════════════════════════════

abstract class TestCase extends BaseTestCase
{
    use RefreshDatabase;

    /** Runs BEFORE the database is wiped, so a wrong setup stops here. */
    public function createApplication(): Application
    {
        $app = parent::createApplication();

        $connection = $app['config']->get('database.default');
        $database   = (string) $app['config']->get("database.connections.{$connection}.database");

        if (! str_ends_with($database, '_test')) {
            throw new RuntimeException(
                "STOPPED FOR SAFETY: tests would run on database '{$database}'. "
                . "The test database name must end with '_test' (expected: finvero_nbfs_test). "
                . 'Check phpunit.xml and run: php artisan config:clear'
            );
        }

        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }
}
