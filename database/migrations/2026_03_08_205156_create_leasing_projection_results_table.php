<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * FinVero NBFS — Leasing Projection Results
 *
 * Stores the month-by-month aggregated output AFTER the PHP
 * LoanEngine has processed all leasing_projection_rows for a study.
 *
 * One row per calendar month of the study.
 * Financial Results simply reads this table — no re-calculation needed.
 *
 * Amount columns are stored in the study currency (EGP / USD etc.).
 * All monetary values stored as DECIMAL(18,2).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('leasing_projection_results', function (Blueprint $table) {
            $table->id();

            $table->unsignedBigInteger('study_id');
            $table->foreign('study_id')
                  ->references('id')->on('financial_studies')
                  ->onDelete('cascade');

            // Calendar month this row represents  (YYYY-MM-01 stored as DATE)
            $table->date('month');

            // ── Revenue lines ────────────────────────────────────
            $table->decimal('interest_income', 18, 2)->default(0);
                // Total interest collected from all active leases this month

            $table->decimal('admin_fee_income', 18, 2)->default(0);
                // Administration fees (% of outstanding portfolio)

            // ── Balance sheet items ───────────────────────────────
            $table->decimal('principal_collected', 18, 2)->default(0);
                // Principal repaid across all leases this month

            $table->decimal('outstanding_portfolio', 18, 2)->default(0);
                // Closing balance of all active leases

            $table->decimal('new_disbursements', 18, 2)->default(0);
                // New portfolio added this month

            // ── Provisions ───────────────────────────────────────
            $table->decimal('ecl_provision', 18, 2)->default(0);
                // ECL provision charge this month = portfolio × ECL rate

            // ── Totals / Aggregation metadata ────────────────────
            $table->unsignedSmallInteger('active_contracts')->default(0);
                // Number of loan rows contributing to this month

            $table->timestamps();

            // One row per study + month
            $table->unique(['study_id', 'month']);
            $table->index('study_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('leasing_projection_results');
    }
};