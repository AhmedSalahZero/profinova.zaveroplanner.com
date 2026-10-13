<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // ── Criterion weights per product per company ─────────────────────
        // One row per (company, product_type, criterion_key)
        // weights_data JSON: { weight: 20 }  — percent, all criteria for a product sum to 100
        Schema::create('customer_credit_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('product_type');
            $table->string('criterion_key');
            $table->string('layer');            // universal | product
            $table->decimal('weight', 5, 2);   // percent weight
            $table->timestamps();

            $table->unique(['company_id', 'product_type', 'criterion_key'], 'ccs_company_product_criterion_unique');
        });

        // ── KPI threshold defaults per company ────────────────────────────
        // One row per (company, kpi_key)
        Schema::create('customer_credit_kpi_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('kpi_key');
            $table->string('kpi_label');
            $table->string('threshold_operator', 10);  // gte | lte
            $table->decimal('threshold_value', 18, 4);
            $table->string('unit')->default('');        // ratio | % | x | EGP
            $table->boolean('is_active')->default(true);
            $table->integer('sort_order')->default(0);
            $table->timestamps();

            $table->unique(['company_id', 'kpi_key'], 'ccks_company_kpi_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_credit_kpi_settings');
        Schema::dropIfExists('customer_credit_settings');
    }
};