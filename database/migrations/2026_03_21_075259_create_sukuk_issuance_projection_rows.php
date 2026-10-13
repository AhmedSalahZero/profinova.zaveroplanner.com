<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sukuk_issuance_projection_rows', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('study_id');
            $table->integer('row_order')->default(0);

            // Tranche identity
            $table->string('tranche_name')->default('Unnamed Tranche');
            $table->string('sukuk_structure')->default('ijara'); // ijara|murabaha|musharaka|wakala

            // Rate configuration
            $table->string('rate_type')->default('fixed');       // fixed | variable
            $table->decimal('distribution_rate', 8, 4)->default(12);   // used when fixed (% pa)
            $table->decimal('margin_over_cbe', 8, 4)->default(2);      // used when variable (overrides GA)

            // Structure
            $table->string('repayment_type')->default('bullet'); // bullet | amortising
            $table->integer('tenor_months')->default(60);
            $table->string('distribution_frequency')->default('semi_annual');
            // monthly | quarterly | semi_annual | annual | at_maturity

            // Pricing
            $table->decimal('issue_price_pct', 8, 4)->default(100);    // 100 = at par
            $table->decimal('issuance_cost', 18, 2)->default(0);       // one-time EGP cost

            // Investor / credit
            $table->string('investor_rating')->default('investment_grade');
            // sovereign | investment_grade | speculative
            $table->string('currency')->default('EGP');

            // Use of proceeds
            $table->string('funding_use')->default('lending_portfolio');
            // lending_portfolio | general_cash

            // Monthly face value issued — JSON array, one entry per study month
            $table->longText('monthly_amounts');

            $table->boolean('is_calculated')->default(false);
            $table->timestamps();

            $table->foreign('study_id')->references('id')->on('financial_studies')->onDelete('cascade');
            $table->index(['study_id', 'row_order']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sukuk_issuance_projection_rows');
    }
};