<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ijara_projection_rows', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('study_id')->index();
            $table->integer('row_order')->default(0);

            // Section 1 — Row Config
            $table->string('property_type')->default('Residential');   // free text
            $table->string('loan_nature')->default('fixed_at_end');    // fixed_at_end | fixed_at_beginning | variable | bullet
            $table->string('loan_type')->default('normal');            // normal | step_up | step_down | grace_no_cap | grace_cap | step_up_grace | step_down_grace
            $table->string('installment_interval')->default('monthly'); // monthly | quarterly | semi_annual
            $table->integer('tenor_months')->default(120);
            $table->integer('grace_months')->default(0);
            $table->decimal('spread_rate', 8, 4)->default(2);          // client spread over CBE
            $table->string('installment_interval_step')->default('annual'); // annual | semi_annual
            $table->decimal('step_pct', 8, 4)->default(0);

            // Section 2 — Monthly disbursement amounts (flat array, length = duration_years × 12)
            $table->json('portfolio_by_year')->nullable();              // flat monthly array

            // Section 3 — Admin fee & ECL (monthly % arrays)
            $table->json('admin_fee_monthly')->nullable();
            $table->json('ecl_rate_monthly')->nullable();

            // Section 4 — Funding Structure (4 arrays, all monthly %)
            $table->json('funding_equity_pct')->nullable();             // % of portfolio funded by equity
            $table->json('funding_equity_rate')->nullable();            // cost of equity %
            $table->json('funding_loans_pct')->nullable();              // % funded by debt
            $table->json('funding_loans_rate')->nullable();             // cost of debt % (Ijara Bank MTL rate)

            $table->boolean('is_calculated')->default(false);
            $table->timestamps();
        });

        Schema::create('ijara_projection_results', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('study_id')->index();
            $table->date('month');
            $table->decimal('interest_income', 20, 4)->default(0);
            $table->decimal('admin_fee_income', 20, 4)->default(0);
            $table->decimal('principal_collected', 20, 4)->default(0);
            $table->decimal('outstanding_portfolio', 20, 4)->default(0);
            $table->decimal('new_disbursements', 20, 4)->default(0);
            $table->decimal('ecl_provision', 20, 4)->default(0);
            $table->integer('active_contracts')->default(0);
            // Funding cost — unique to Ijara (and future streams)
            $table->decimal('equity_funding_cost', 20, 4)->default(0);
            $table->decimal('debt_funding_cost', 20, 4)->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ijara_projection_results');
        Schema::dropIfExists('ijara_projection_rows');
    }
};