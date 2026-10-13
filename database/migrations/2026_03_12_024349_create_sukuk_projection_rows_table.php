<?php
// FILE 1: database/migrations/2026_03_12_000001_create_sukuk_projection_rows_table.php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sukuk_projection_rows', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('study_id')->index();

            // Row identity
            $table->integer('row_order')->default(0);
            $table->string('issuer_name')->default('Unnamed Tranche');

            // Sukuk configuration
            $table->string('sukuk_structure')->default('ijara');
            // ijara | murabaha | musharaka | mudaraba | wakala

            $table->decimal('distribution_rate', 8, 4)->default(12);
            // Annual distribution/profit rate in %

            $table->integer('tenor_months')->default(60);

            $table->string('distribution_frequency')->default('semi_annual');
            // monthly | quarterly | semi_annual | annual | at_maturity

            $table->decimal('purchase_price_pct', 8, 4)->default(100);
            // e.g. 102 means bought at 2% premium, 98 means 2% discount

            $table->string('issuer_rating')->default('sovereign');
            // sovereign | aaa | aa | a | bbb | unrated

            $table->string('currency', 10)->default('EGP');

            // Monthly arrays (JSON, length = duration_years × 12)
            $table->json('monthly_amounts');
            // New face value purchased each month

            $table->json('ecl_rate_monthly');
            // ECL % per month — global for the Sukuk book

            $table->json('custody_fee_monthly');
            // Custody / Management Fee % pa — paid to custodian/trustee bank (global for book)

            // Funding structure (global, stored per row for consistency with other streams)
            $table->json('funding_equity_pct');
            $table->json('funding_bank_pct');
            $table->json('funding_oda_pct');
            $table->json('funding_bank_rate');
            $table->json('funding_oda_rate');

            $table->boolean('is_calculated')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sukuk_projection_rows');
    }
};