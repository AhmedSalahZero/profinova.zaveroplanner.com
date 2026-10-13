<?php
// FILE 1: database/migrations/2026_03_11_000001_create_microfinance_funding_configs_table.php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // ── microfinance_funding_configs ──────────────────────────────────────
        // Stores the Portfolio Funding Structure (separate page)
        Schema::create('microfinance_funding_configs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('study_id');
            // ODA-funded products
            $table->json('oda_equity_pct')->nullable();  // monthly equity % for ODA book
            $table->json('oda_oda_pct')->nullable();     // monthly ODA % for ODA book
            $table->json('oda_rate')->nullable();        // monthly ODA lending rate %
            // MTL/Bank-funded products
            $table->json('mtl_equity_pct')->nullable();  // monthly equity % for MTL book
            $table->json('mtl_loans_pct')->nullable();   // monthly bank debt %
            $table->json('mtl_loans_rate')->nullable();  // monthly bank MTL lending rate %
            $table->timestamps();

            $table->foreign('study_id')->references('id')->on('financial_studies')->onDelete('cascade');
            $table->unique('study_id');
        });

        // ── Add branch_openings column to microfinance_new_branch_configs ──────
        // Replaces the old single new_branches_count / start_date / operation_date
        // with a JSON array of multiple branch opening batches.
        Schema::table('microfinance_new_branch_configs', function (Blueprint $table) {
            // Only add if not already present
            if (!Schema::hasColumn('microfinance_new_branch_configs', 'branch_openings')) {
                $table->json('branch_openings')->nullable()->after('scope_type');
            }
        });

        // ── Add manpower columns to microfinance_projection_configs ──────────
        // Store manpower & loan officer data as JSON in the config
        Schema::table('microfinance_projection_configs', function (Blueprint $table) {
            if (!Schema::hasColumn('microfinance_projection_configs', 'manpower_hiring')) {
                $table->json('manpower_hiring')->nullable()->after('existing_branches_count');
            }
            if (!Schema::hasColumn('microfinance_projection_configs', 'loan_officers_hiring')) {
                $table->json('loan_officers_hiring')->nullable()->after('manpower_hiring');
            }
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('microfinance_funding_configs');

        Schema::table('microfinance_new_branch_configs', function (Blueprint $table) {
            $table->dropColumn('branch_openings');
        });

        Schema::table('microfinance_projection_configs', function (Blueprint $table) {
            $table->dropColumn(['manpower_hiring', 'loan_officers_hiring']);
        });
    }
};