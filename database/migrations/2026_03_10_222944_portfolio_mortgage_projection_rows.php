<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('portfolio_mortgage_projection_rows', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('study_id')->index();

            // Section 1 — Portfolio config
            $table->string('portfolio_name')->default('Portfolio');
            $table->decimal('total_face_value', 20, 2)->default(0);
            $table->unsignedInteger('tenor_months')->default(60);       // how many checks (months)
            $table->decimal('spread_rate', 8, 4)->default(2.0);         // % pa above CBE
            $table->unsignedInteger('purchase_month')->default(0);       // 0-based study month index

            // Section 3 — Global rates (JSON arrays, length = totalMonths)
            $table->json('admin_fee_monthly')->nullable();               // % pa, monthly grid
            $table->json('ecl_rate_monthly')->nullable();                // % pa, monthly grid

            // Section 4 — Funding structure (JSON arrays, length = totalMonths)
            $table->json('funding_equity_pct')->nullable();              // e.g. [20,20,…]
            $table->json('funding_loans_pct')->nullable();               // e.g. [80,80,…]
            $table->json('funding_loans_rate')->nullable();              // % pa from GA

            $table->boolean('is_calculated')->default(false);
            $table->unsignedInteger('row_order')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('portfolio_mortgage_projection_rows');
    }
};