<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('microfinance_projection_results', function (Blueprint $table) {
            // Monthly gross salary cost — branch staff (existing + new branches combined)
            $table->decimal('manpower_cost', 20, 4)->default(0)->after('new_contracts');
        });
    }

    public function down(): void
    {
        Schema::table('microfinance_projection_results', function (Blueprint $table) {
            $table->dropColumn('manpower_cost');
        });
    }
};