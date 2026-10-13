<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('direct_factoring_projection_results', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('study_id');
            $table->date('month');                               // first day of the month

            // Volume
            $table->decimal('new_face_value', 18, 2)->default(0);        // total face value purchased
            $table->decimal('new_disbursements', 18, 2)->default(0);     // net amount disbursed = face / (1 + r×d/360)
            $table->decimal('outstanding_portfolio', 18, 2)->default(0); // sum of open invoice face values

            // P&L
            $table->decimal('discount_fee_recognised', 18, 2)->default(0); // deferred revenue unwinding into P&L
            $table->decimal('corridor_adjustment', 18, 2)->default(0);     // same-month settlement on corridor change (+/-)
            $table->decimal('admin_fee_income', 18, 2)->default(0);
            $table->decimal('ecl_provision', 18, 2)->default(0);

            // Balance sheet
            $table->decimal('deferred_revenue', 18, 2)->default(0);       // closing balance of deferred revenue liability
            $table->decimal('bank_interest_expense', 18, 2)->default(0);  // interest paid on bank funding

            // Operational
            $table->integer('active_contracts')->default(0);

            $table->timestamps();

            $table->foreign('study_id')->references('id')->on('financial_studies')->onDelete('cascade');
            $table->index(['study_id', 'month']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('direct_factoring_projection_results');
    }
};