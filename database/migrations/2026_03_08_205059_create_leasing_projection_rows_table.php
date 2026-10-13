<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * FinVero NBFS — Leasing Projection Rows
 *
 * Each row = one lease contract configuration defined by the user
 * in the Leasing Revenue Stream section of the study.
 *
 * The PHP LoanEngine will use these rows to:
 *   1. Generate a full amortisation schedule per row.
 *   2. Aggregate monthly interest income + principal collections
 *      across all rows into the leasing_projection_results table.
 *
 * Column notes:
 *   investing_category  — 'real_estate' | 'commercial_molds' | 'urban' | etc.
 *   loan_nature         — 'fixed_at_end' | 'fixed_at_beginning' | 'variable'
 *   loan_type           — 'normal' | 'step_up' | 'step_down' |
 *                         'grace_no_cap' | 'grace_cap' |
 *                         'step_up_grace' | 'step_down_grace'
 *   installment_interval— 'monthly' | 'quarterly' | 'semi_annual'
 *   step_interval       — 'semi_annual' | 'annual'  (only for step types)
 *   spread_rate         — the lending margin in % (added to CBE corridor)
 *   disbursement_month  — YYYY-MM of first disbursement within study period
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('leasing_projection_rows', function (Blueprint $table) {
            $table->id();

            $table->unsignedBigInteger('study_id');
            $table->foreign('study_id')
                  ->references('id')->on('financial_studies')
                  ->onDelete('cascade');

            // Row ordering — preserves the order user entered the rows
            $table->unsignedSmallInteger('row_order')->default(0);

            // ── Loan Parameters ──────────────────────────────────
            $table->string('investing_category', 80)->nullable();
            $table->string('loan_nature', 30)->default('fixed_at_end');
                // 'fixed_at_end' = END timing
                // 'fixed_at_beginning' = BEGIN timing

            $table->string('loan_type', 30)->default('normal');
                // maps to LoanEngine::schedule_type

            $table->string('installment_interval', 20)->default('monthly');

            $table->unsignedSmallInteger('tenor_months')->default(60);
            $table->unsignedSmallInteger('grace_months')->default(0);

            $table->decimal('spread_rate', 8, 4)->default(0);
                // lending margin % — added to CBE corridor from GeneralAssumptions

            $table->string('disbursement_month', 7)->nullable();
                // YYYY-MM  e.g. "2026-01"
                // null = beginning of study

            $table->string('installment_interval_step', 20)->default('annual');
                // 'semi_annual' | 'annual'  — only used for step types

            $table->decimal('step_pct', 8, 4)->default(0);
                // e.g. 5.00 means 5% step

            // ── Portfolio Size (one value per study year, JSON array) ─
            // e.g. [100000000, 120000000, 150000000]  — in study currency
            $table->text('portfolio_by_year')->nullable();
                // JSON: array of floats, length = study duration_years

            // ── Admin Fee (from GeneralAssumptions, stored per row for audit) ─
            // Stored as JSON monthly array (copied at calculation time)
            $table->text('admin_fee_monthly')->nullable();

            // ── ECL Rate (from GeneralAssumptions) ───────────────────
            $table->text('ecl_rate_monthly')->nullable();

            // ── Calculated output flag ────────────────────────────────
            $table->boolean('is_calculated')->default(false);

            $table->timestamps();

            $table->index(['study_id', 'row_order']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('leasing_projection_rows');
    }
};