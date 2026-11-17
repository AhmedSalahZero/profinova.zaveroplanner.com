<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 6: how many of a title's first-month headcount were already employed when the study starts. A per-employee
 * asset is bought for each new hire only (Vero's rule — Vero keeps the same figure, manpowers.existing_count); the
 * staff already there have theirs. Empty (null) = the company's own rule: everyone of the first month is a hire for a
 * new company, nobody for an existing one. Added only (nullable): existing rows keep working.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('manpower_projection_rows') && ! Schema::hasColumn('manpower_projection_rows', 'existing_count')) {
            Schema::table('manpower_projection_rows', function (Blueprint $table) {
                $table->unsignedInteger('existing_count')->nullable()->after('annual_count');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('manpower_projection_rows') && Schema::hasColumn('manpower_projection_rows', 'existing_count')) {
            Schema::table('manpower_projection_rows', function (Blueprint $table) {
                $table->dropColumn('existing_count');
            });
        }
    }
};
