<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * microfinance_projection_results
 *
 * One row per calendar month per study.
 * Stores aggregated outputs from the MF calculation engine.
 */
return new class extends Migration
{
    public function up(): void
    {
        // ── Results ───────────────────────────────────────────────────────────
        Schema::create('microfinance_projection_results', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('study_id');
            $table->integer('month_index');             // 0-based month offset from study start

            // Revenue
            $table->decimal('new_disbursements',    20, 4)->default(0);
            $table->decimal('outstanding_portfolio', 20, 4)->default(0);
            $table->decimal('interest_income',       20, 4)->default(0);
            $table->decimal('setup_fee_income',      20, 4)->default(0);
            $table->decimal('admin_fee_income',      20, 4)->default(0);
            $table->decimal('ecl_provision',         20, 4)->default(0);

            // Funding cost
            $table->decimal('bank_funding_cost',     20, 4)->default(0);
            $table->decimal('oda_funding_cost',      20, 4)->default(0);
            $table->decimal('equity_funding_cost',   20, 4)->default(0);

            // Cash flow
            $table->decimal('principal_collected',   20, 4)->default(0);
            $table->integer('active_contracts')->default(0);
            $table->integer('new_contracts')->default(0);

            $table->timestamps();

            $table->foreign('study_id')->references('id')->on('financial_studies')->onDelete('cascade');
            $table->unique(['study_id', 'month_index']);
        });

        // ── New branches configuration (one row per batch) ────────────────────
        Schema::create('microfinance_new_branch_configs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('study_id');
            $table->string('scope_type')->default('all_branches'); // all_branches | branch | category

            // Batch definition
            $table->integer('new_branches_count')->default(0);
            $table->string('start_date')->nullable();            // YYYY-MM-01
            $table->string('operation_date')->nullable();        // date branches start generating revenue

            // Manpower — JSON arrays indexed by month-offset from branch start
            $table->json('manpower_hiring')->nullable();          // [{position, salary, hiring_by_month:[]}]

            // Right-of-use rent
            $table->decimal('rou_amount',           20, 4)->default(0);
            $table->integer('rou_duration_months')->default(12);
            $table->decimal('rou_annual_increase_pct', 10, 4)->default(0);
            $table->decimal('rou_discount_rate_pct',   10, 4)->default(0);

            // New branch expenses (same structure as existing branch expenses)
            $table->json('branch_expenses')->nullable();          // [{category, name, start_date, monthly_amount, end_date, payment_terms, vat_rate, withhold_rate}]

            // New loan officer hiring & cases (separate from general manpower)
            $table->json('new_loan_officers_hiring')->nullable(); // [{position, initial_count, hiring_by_month:[]}]
            $table->json('new_loan_officers_cases')->nullable();  // [{position, cases_by_month:[]}]

            $table->integer('row_order')->default(0);
            $table->timestamps();

            $table->foreign('study_id')->references('id')->on('financial_studies')->onDelete('cascade');
        });

        // ── Existing branch expenses ──────────────────────────────────────────
        Schema::create('microfinance_branch_expenses', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('study_id');
            $table->string('scope_type')->default('all_branches');
            $table->string('expense_category');
            $table->string('expense_name');
            $table->string('start_date')->nullable();
            $table->string('end_date')->nullable();
            $table->decimal('monthly_amount', 20, 4)->default(0);
            $table->string('payment_terms')->default('Cash');
            $table->decimal('vat_rate',      10, 4)->default(0);
            $table->decimal('withhold_rate', 10, 4)->default(0);
            $table->integer('row_order')->default(0);
            $table->timestamps();

            $table->foreign('study_id')->references('id')->on('financial_studies')->onDelete('cascade');
        });

        // ── Branch planning status (by_branch mode) ───────────────────────────
        Schema::create('microfinance_branch_planning_statuses', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('study_id');
            $table->unsignedBigInteger('branch_id');
            $table->boolean('is_saved')->default(false);
            $table->boolean('is_calculated')->default(false);
            $table->boolean('needs_recalculation')->default(false);
            $table->timestamp('last_saved_at')->nullable();
            $table->timestamp('last_calculated_at')->nullable();
            $table->timestamps();

            $table->foreign('study_id')->references('id')->on('financial_studies')->onDelete('cascade');
            $table->unique(['study_id', 'branch_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('microfinance_branch_planning_statuses');
        Schema::dropIfExists('microfinance_branch_expenses');
        Schema::dropIfExists('microfinance_new_branch_configs');
        Schema::dropIfExists('microfinance_projection_results');
    }
};