<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('financial_studies', function (Blueprint $table) {
            if (!Schema::hasColumn('financial_studies', 'per_employee_assets_data')) {
                $table->json('per_employee_assets_data')->nullable()->after('fixed_assets_data');
            }
            if (!Schema::hasColumn('financial_studies', 'new_branch_assets_data')) {
                $table->json('new_branch_assets_data')->nullable()->after('per_employee_assets_data');
            }
        });
    }

    public function down(): void
    {
        Schema::table('financial_studies', function (Blueprint $table) {
            $table->dropColumnIfExists('per_employee_assets_data');
            $table->dropColumnIfExists('new_branch_assets_data');
        });
    }
};