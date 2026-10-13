<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// ═══════════════════════════════════════════════════════════
//  Migration 1 — leasing_projection_rows
//  Stores each loan product row configured for a study
// ═══════════════════════════════════════════════════════════
return new class extends Migration
{
    public function up(): void
    {
        // ── leasing_projection_rows ────────────────────────────────────────────
        if (!Schema::hasTable('leasing_projection_rows')) {
            Schema::create('leasing_projection_rows', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('study_id')->index();

                // Loan parameters
                $table->string('investing_category')->default('Real Estate');
                $table->string('loan_nature')->default('Fixed annuity');
                $table->string('loan_type')->default('Normal');
                $table->unsignedSmallInteger('tenor_months')->default(60);
                $table->unsignedSmallInteger('grace_months')->default(0);
                $table->decimal('spread_rate', 8, 4)->default(2.0);         // % e.g. 2.0
                $table->string('installment_interval')->default('monthly');   // monthly|quarterly|semi_annual
                $table->string('schedule_type')->default('normal');           // normal|step_up|step_down|…
                $table->decimal('step_pct', 8, 4)->default(0);               // % e.g. 5.0
                $table->string('step_interval')->default('annual');           // semi_annual|annual
                $table->string('payment_timing')->default('end');             // end|begin
                $table->decimal('admin_fee_rate', 8, 4)->default(1.0);       // % pa
                $table->decimal('ecl_rate', 8, 4)->default(1.0);             // % pa

                // Monthly disbursement amounts — JSON array (length = duration_years * 12)
                $table->json('portfolio_by_month')->nullable();

                $table->unsignedSmallInteger('sort_order')->default(0);
                $table->timestamps();

                $table->foreign('study_id')
                      ->references('id')
                      ->on('financial_studies')
                      ->onDelete('cascade');
            });
        }

        // ── leasing_projection_results ─────────────────────────────────────────
        if (!Schema::hasTable('leasing_projection_results')) {
            Schema::create('leasing_projection_results', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('study_id')->index();

                $table->unsignedSmallInteger('month_index');   // 0-based month offset from study start
                $table->string('month_label');                  // e.g. "Jan 2026"

                // Aggregated monthly figures (EGP)
                $table->decimal('opening_portfolio',  20, 4)->default(0);
                $table->decimal('closing_portfolio',  20, 4)->default(0);
                $table->decimal('new_disbursements',  20, 4)->default(0);
                $table->decimal('interest_income',    20, 4)->default(0);
                $table->decimal('principal_received', 20, 4)->default(0);
                $table->decimal('admin_fee_income',   20, 4)->default(0);
                $table->decimal('ecl_charge',         20, 4)->default(0);

                $table->timestamps();

                $table->unique(['study_id', 'month_index']);

                $table->foreign('study_id')
                      ->references('id')
                      ->on('financial_studies')
                      ->onDelete('cascade');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('leasing_projection_results');
        Schema::dropIfExists('leasing_projection_rows');
    }
};