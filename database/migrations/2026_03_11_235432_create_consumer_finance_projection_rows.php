<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('consumer_finance_projection_rows', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('study_id');
            $table->unsignedBigInteger('product_id')->nullable();   // FK to consumer_finance_products
            $table->string('product_name');
            $table->decimal('flat_interest_rate', 8, 4)->default(30);   // flat % pa entered by user
            $table->integer('tenor_months')->default(24);
            $table->integer('grace_months')->default(0);
            $table->integer('row_order')->default(0);

            // Monthly arrays (stored as JSON, length = duration_years * 12)
            $table->json('portfolio_by_year')->nullable();    // flat monthly disbursements EGP
            $table->json('admin_fee_monthly')->nullable();    // % pa
            $table->json('ecl_rate_monthly')->nullable();     // % pa

            // Funding structure (shared across all rows, stored on each row for simplicity)
            $table->json('funding_equity_pct')->nullable();   // % equity
            $table->json('funding_loans_pct')->nullable();    // % bank MTL
            $table->json('funding_loans_rate')->nullable();   // bank MTL rate % pa
            $table->json('funding_oda_pct')->nullable();      // % ODA
            $table->json('funding_oda_rate')->nullable();     // ODA rate % pa

            $table->timestamps();

            $table->index('study_id');
            $table->index(['study_id', 'product_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('consumer_finance_projection_rows');
    }
};