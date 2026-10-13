<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('direct_factoring_projection_rows', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('study_id');
            $table->integer('row_order')->default(0);

            // Row identity
            $table->string('investing_category');          // client / category name
            $table->string('funding_mode')->default('bridge'); // 'bridge' | 'overdraft'

            // Invoice config
            $table->integer('invoice_tenor_days')->default(90);  // 15–360 days
            $table->decimal('spread_rate', 8, 4)->default(0);    // client discount spread over CBE (%)
            $table->decimal('ecl_rate', 8, 4)->default(1);       // ECL % (single value, applied monthly)

            // Monthly face value amounts — flat array length = duration_years × 12
            $table->json('face_value_monthly')->nullable();       // face value entered by user

            // Monthly % grids
            $table->json('admin_fee_monthly')->nullable();        // admin fee % per study month
            $table->json('ecl_rate_monthly')->nullable();         // ECL rate % per study month

            // Funding structure — monthly arrays
            $table->json('funding_equity_pct')->nullable();       // equity % per study month
            $table->json('funding_loans_pct')->nullable();        // loans % per study month
            $table->json('funding_loans_rate')->nullable();       // bank lending rate % per study month

            $table->boolean('is_calculated')->default(false);
            $table->timestamps();

            $table->foreign('study_id')->references('id')->on('financial_studies')->onDelete('cascade');
            $table->index('study_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('direct_factoring_projection_rows');
    }
};