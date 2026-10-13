<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('securitization_results', function (Blueprint $table) {
            // Exact per-month P&L + B/S figures for the securitized cohort.
            // JSON keyed by YYYY-MM, each entry has:
            //   interest_income, accrued_revenue, principal_collected,
            //   outstanding, bank_funding_cost, new_disbursements
            // The aggregator subtracts these exact values from the stream's monthly
            // totals — no ratio approximation needed.
            $table->json('cohort_monthly_data')->nullable()->after('collection_revenue_monthly');
        });
    }

    public function down(): void
    {
        Schema::table('securitization_results', function (Blueprint $table) {
            $table->dropColumn('cohort_monthly_data');
        });
    }
};