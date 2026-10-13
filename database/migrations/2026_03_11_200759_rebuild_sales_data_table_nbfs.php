<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('sales_data');

        Schema::create('sales_data', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('upload_id')->constrained('sales_uploads')->cascadeOnDelete();

            // Loan & Portfolio Identifiers
            $table->string('nbfs_revenue_stream')->nullable();   // Leasing / Factoring / etc.
            $table->string('branch')->nullable();
            $table->string('zone')->nullable();
            $table->string('governorate')->nullable();
            $table->string('city')->nullable();
            $table->string('product_category')->nullable();
            $table->string('product_sub_category')->nullable();
            $table->string('product')->nullable();
            $table->string('ab_segment')->nullable();            // A/B classification

            // Loan Details
            $table->date('loan_disbursement_date')->nullable();
            $table->string('sales_rep')->nullable();
            $table->string('approver')->nullable();
            $table->string('customer_name')->nullable();
            $table->string('gender')->nullable();
            $table->unsignedSmallInteger('age')->nullable();
            $table->string('age_range')->nullable();             // e.g. "25–34"
            $table->string('business_sector')->nullable();
            $table->string('business_sub_sector')->nullable();
            $table->string('activity')->nullable();

            // Loan Structure
            $table->unsignedSmallInteger('loan_duration')->nullable();         // months
            $table->unsignedSmallInteger('grace_period')->nullable();          // months
            $table->unsignedSmallInteger('installment_count')->nullable();
            $table->string('installment_interval')->nullable();                // monthly / quarterly / semi-annual
            $table->unsignedSmallInteger('early_installment_count')->nullable();

            // Financials
            $table->decimal('flat_interest_rate', 8, 4)->nullable();           // % pa
            $table->decimal('loan_and_interest', 18, 2)->nullable();           // principal + total interest
            $table->decimal('loan_amount', 18, 2)->nullable();
            $table->decimal('interest_amount', 18, 2)->nullable();
            $table->decimal('installment_amount', 18, 2)->nullable();
            $table->string('delay_type')->nullable();                          // Performing / Non-Performing
            $table->decimal('admin_fees', 18, 2)->nullable();

            $table->timestamps();

            // Indexes for common filter/group-by queries
            $table->index(['company_id', 'loan_disbursement_date']);
            $table->index(['company_id', 'nbfs_revenue_stream']);
            $table->index(['company_id', 'branch']);
            $table->index(['company_id', 'delay_type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sales_data');
    }
};