<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('kpi_definitions', function (Blueprint $table) {
            // Drop old InvestaWatch column if it exists
            if (Schema::hasColumn('kpi_definitions', 'organization_id')) {
                $table->dropColumn('organization_id');
            }

            // Add FinVero column (nullable = global system KPIs have null)
            if (!Schema::hasColumn('kpi_definitions', 'company_id')) {
                $table->unsignedBigInteger('company_id')->nullable()->after('id');
            }
        });

        // Also fix kpi_trackings table if it has organization_id
        if (Schema::hasColumn('kpi_trackings', 'organization_id')) {
            Schema::table('kpi_trackings', function (Blueprint $table) {
                $table->dropColumn('organization_id');
            });
        }
    }

    public function down(): void
    {
        Schema::table('kpi_definitions', function (Blueprint $table) {
            $table->dropColumn('company_id');
            $table->unsignedBigInteger('organization_id')->nullable()->after('id');
        });
    }
};