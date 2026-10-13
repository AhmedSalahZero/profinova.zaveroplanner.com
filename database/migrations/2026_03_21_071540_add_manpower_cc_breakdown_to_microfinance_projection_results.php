<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('microfinance_projection_results', function (Blueprint $table) {
            // Per-cost-center gross salary breakdown JSON.
            // Keys: manpower_cc_{cc_key} — e.g. manpower_cc_cost_of_service, manpower_cc_admin_general.
            // Written by MicrofinanceProjectionController::calculate().
            // Read by FinancialResultsAggregator to distribute MF branch salaries
            // into the correct income statement cost-center lines.
            $table->json('manpower_cc_breakdown')->nullable()->after('manpower_cost');
        });
    }

    public function down(): void
    {
        Schema::table('microfinance_projection_results', function (Blueprint $table) {
            $table->dropColumn('manpower_cc_breakdown');
        });
    }
};