<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // ── Securitization Configs ─────────────────────────────────────────────
        // One row per securitization entry the user creates in the UI.
        // Deleting a row here is the ONLY thing needed to "undo" securitization —
        // no physical data is ever modified in source stream tables.
        Schema::create('securitization_configs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('study_id');
            $table->foreign('study_id')->references('id')->on('financial_studies')->onDelete('cascade');

            // Which stream to securitize
            $table->string('revenue_stream', 40);
            // 'YYYY-MM' — the disbursement month cohort to securitize
            $table->string('disbursement_date', 7);
            // Date from which remaining installments are discounted
            $table->date('securitization_date');
            // NPV discount rate (annual, decimal-stored e.g. 10.00 means 10%)
            $table->decimal('annual_discount_rate', 8, 4)->default(10.0000);
            // Collection fee % applied to each original installment collected post-securitization
            $table->decimal('collection_revenue_rate', 8, 4)->default(0.0000);
            // Early settlement fee % applied to outstanding bank facilities at securitization date
            $table->decimal('mtl_early_settlement_rate', 8, 4)->default(0.0000);
            // Fixed one-time securitization expense (EGP)
            $table->decimal('securitization_expense', 20, 2)->default(0.00);
            // Display order
            $table->unsignedSmallInteger('row_order')->default(0);

            $table->index('study_id');
            $table->timestamps();
        });

        // ── Securitization Results ─────────────────────────────────────────────
        // Calculated outputs — one row per securitization_config entry.
        // Wiped and rebuilt every time the user hits Calculate.
        Schema::create('securitization_results', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('study_id');
            $table->foreign('study_id')->references('id')->on('financial_studies')->onDelete('cascade');
            $table->unsignedBigInteger('config_id');
            $table->foreign('config_id')->references('id')->on('securitization_configs')->onDelete('cascade');

            // Mirror of config fields for easy display
            $table->string('revenue_stream', 40);
            $table->string('disbursement_date', 7);
            $table->date('securitization_date');

            // Calculated summary columns
            $table->decimal('disbursement_amount', 20, 2)->default(0.00);       // Total loans disbursed in that cohort
            $table->decimal('schedule_amounts', 20, 2)->default(0.00);          // Sum of remaining installments from sec. date
            $table->decimal('net_present_value', 20, 2)->default(0.00);         // NPV of remaining installments
            $table->decimal('interest_in_schedule', 20, 2)->default(0.00);      // Interest portion of remaining schedule
            $table->decimal('profit_or_loss', 20, 2)->default(0.00);            // +gain / -loss
            $table->decimal('collection_revenue_total', 20, 2)->default(0.00);  // Total collection fees earned
            $table->decimal('settlement_expense', 20, 2)->default(0.00);        // MTL early settlement cost
            $table->decimal('securitization_expense', 20, 2)->default(0.00);    // Fixed expense

            // Monthly collection revenue breakdown — JSON array indexed by month (YYYY-MM => amount)
            $table->json('collection_revenue_monthly')->nullable();

            // Outstanding bank facility balance at securitization date (used for settlement calc)
            $table->decimal('bank_facility_balance_at_sec', 20, 2)->default(0.00);

            $table->index('study_id');
            $table->index('config_id');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('securitization_results');
        Schema::dropIfExists('securitization_configs');
    }
};