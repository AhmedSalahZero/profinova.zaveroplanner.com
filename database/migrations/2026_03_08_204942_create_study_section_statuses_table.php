<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * FinVero NBFS — Study Section Statuses
 *
 * Tracks per-section calculation state for each financial study.
 * Every time a section is saved & calculated, a row is upserted here.
 * When General Assumptions are saved, all sections for that study
 * are flagged needs_recalculation = true.
 *
 * Sections tracked:
 *   opening_balance | general_assumptions |
 *   leasing | direct_factoring | reverse_factoring |
 *   ijara_mortgage | portfolio_mortgage | micro_finance | securitization |
 *   manpower | expenses | fixed_assets_general |
 *   fixed_assets_per_employee | fixed_assets_new_branches |
 *   financial_results
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('study_section_statuses', function (Blueprint $table) {
            $table->id();

            $table->unsignedBigInteger('study_id');
            $table->foreign('study_id')
                  ->references('id')->on('financial_studies')
                  ->onDelete('cascade');

            // Which section this row tracks
            $table->string('section', 60);   // e.g. 'leasing', 'manpower', etc.

            // Status flags
            $table->boolean('is_saved')->default(false);
            $table->boolean('is_calculated')->default(false);
            $table->boolean('needs_recalculation')->default(false);

            // Timestamps for dependency tracking
            $table->timestamp('saved_at')->nullable();
            $table->timestamp('calculated_at')->nullable();

            // Quick summary stored after calculation (JSON) — used by Financial Results
            // without re-running heavy calculation
            $table->longText('calculated_summary')->nullable(); // JSON

            // Unique per study + section
            $table->unique(['study_id', 'section']);

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('study_section_statuses');
    }
};