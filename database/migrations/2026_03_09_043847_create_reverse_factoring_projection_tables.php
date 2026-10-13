<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // ── Reverse Factoring Projection Rows ──────────────────────────────────
        // Re-uses the same schema shape as leasing/ijara rows.
        // Column semantics for Reverse Factoring:
        //   investing_category → client_name / product name
        //   tenor_months       → invoice tenor in DAYS (stored as integer, just named tenor_months)
        //   spread_rate        → annual rate % (Net CBE + RF margin, editable override)
        //   step_pct           → admin fee % on invoice value
        //   portfolio_by_year  → flat monthly array of invoice volumes (EGP)
        //   admin_fee_monthly  → monthly admin fee % array
        //   ecl_rate_monthly   → monthly ECL provision % array
        //   funding_equity_pct → monthly equity funding % array
        //   funding_loans_pct  → monthly debt funding % array
        //   funding_loans_rate → monthly bank MTL lending rate % array
        Schema::create('reverse_factoring_projection_rows', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('study_id');
            $table->integer('row_order')->default(0);

            // Row identity
            $table->string('investing_category')->nullable();   // client/product name

            // Invoice parameters
            $table->integer('tenor_months')->default(30);       // invoice tenor in DAYS
            $table->decimal('spread_rate', 8, 4)->default(0);  // full annual rate %
            $table->decimal('step_pct', 8, 4)->default(0.5);   // admin fee %

            // Required columns (not meaningfully used for RF but kept for schema consistency)
            $table->string('loan_nature')->default('variable');
            $table->string('loan_type')->default('normal');
            $table->string('installment_interval')->default('monthly');
            $table->integer('grace_months')->default(0);
            $table->string('installment_interval_step')->default('annual');
            $table->string('disbursement_month')->nullable();

            // JSON arrays — indexed by study month (0-based)
            $table->json('portfolio_by_year')->nullable();
            $table->json('admin_fee_monthly')->nullable();
            $table->json('ecl_rate_monthly')->nullable();
            $table->json('funding_equity_pct')->nullable();
            $table->json('funding_loans_pct')->nullable();
            $table->json('funding_loans_rate')->nullable();

            $table->boolean('is_calculated')->default(false);
            $table->timestamps();

            $table->foreign('study_id')->references('id')->on('financial_studies')->onDelete('cascade');
            $table->index('study_id');
        });

        // ── Reverse Factoring Projection Results ───────────────────────────────
        // Monthly aggregated results after calculation.
        // interest_income = discount fee income (re-labelled in Vue as "Discount Fee Income")
        // new_disbursements = invoice volume purchased that month
        // outstanding_portfolio = invoice receivables on balance sheet
        Schema::create('reverse_factoring_projection_results', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('study_id');
            $table->date('month');

            $table->decimal('interest_income',       18, 2)->default(0);   // discount fee
            $table->decimal('admin_fee_income',      18, 2)->default(0);
            $table->decimal('principal_collected',   18, 2)->default(0);   // 0 for RF
            $table->decimal('outstanding_portfolio', 18, 2)->default(0);
            $table->decimal('new_disbursements',     18, 2)->default(0);   // invoice volume
            $table->decimal('ecl_provision',         18, 2)->default(0);
            $table->integer('active_contracts')->default(0);
            $table->timestamps();

            $table->foreign('study_id')->references('id')->on('financial_studies')->onDelete('cascade');
            $table->index(['study_id', 'month']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reverse_factoring_projection_results');
        Schema::dropIfExists('reverse_factoring_projection_rows');
    }
};