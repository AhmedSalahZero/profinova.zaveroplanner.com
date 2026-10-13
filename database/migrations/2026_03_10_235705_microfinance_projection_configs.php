<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * microfinance_projection_configs
 *
 * One row per study. Stores the top-level planning mode and global rates
 * (admin fee, ECL, funding structure) that apply to the whole MF book.
 *
 * planning_mode : 'all_branches' | 'by_branch' | 'by_category'
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('microfinance_projection_configs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('study_id')->unique();
            $table->string('planning_mode')->default('all_branches');   // all_branches | by_branch | by_category

            // ── Existing branches count (only for all_branches mode) ──────────
            $table->integer('existing_branches_count')->default(0);

            // ── Global rates — monthly JSON arrays (length = duration_years×12) ─
            $table->json('admin_fee_monthly')->nullable();   // % pa
            $table->json('ecl_rate_monthly')->nullable();    // % pa
            $table->json('setup_fee_rate_monthly')->nullable();  // % of loan amount
            $table->json('setup_fee_duration_monthly')->nullable(); // months

            // ── Funding structure — monthly JSON arrays ───────────────────────
            $table->json('funding_equity_pct')->nullable();
            $table->json('funding_loans_pct')->nullable();
            $table->json('funding_oda_pct')->nullable();
            $table->json('funding_loans_rate')->nullable();  // bank MTL rate % pa
            $table->json('funding_oda_rate')->nullable();    // ODA rate % pa

            $table->timestamps();

            $table->foreign('study_id')->references('id')->on('financial_studies')->onDelete('cascade');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('microfinance_projection_configs');
    }
};