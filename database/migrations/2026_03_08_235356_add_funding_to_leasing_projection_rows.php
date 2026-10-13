<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// FILE: database/migrations/2026_03_09_000010_add_funding_to_leasing_projection_rows.php
//
// Run: php artisan migrate
//
// This adds two JSON columns to leasing_projection_rows:
//   funding_equity_pct — monthly array of equity % (e.g. [20, 20, 20, ...])
//   funding_loans_pct  — monthly array of bank loan % (e.g. [80, 80, 80, ...])
//
// These are needed so the Loan Report can look up each month's bank loan % 
// when generating back-to-back bank loan schedules.

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('leasing_projection_rows', function (Blueprint $table) {
            // Only add if not already present (safe to run twice)
            if (!Schema::hasColumn('leasing_projection_rows', 'funding_equity_pct')) {
                $table->json('funding_equity_pct')->nullable()->after('ecl_rate_monthly');
            }
            if (!Schema::hasColumn('leasing_projection_rows', 'funding_loans_pct')) {
                $table->json('funding_loans_pct')->nullable()->after('funding_equity_pct');
            }
        });
    }

    public function down(): void
    {
        Schema::table('leasing_projection_rows', function (Blueprint $table) {
            $table->dropColumn(['funding_equity_pct', 'funding_loans_pct']);
        });
    }
};