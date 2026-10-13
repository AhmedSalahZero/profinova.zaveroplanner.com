<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Migration: ODA Statement Support
 *
 * 1. Add new_disbursements_oda to consumer_finance_projection_results
 * 2. Add new_disbursements_oda to microfinance_projection_results
 * 3. Add extra_equity_injections JSON column to financial_studies
 *    (stores per-month user-entered equity injection amounts)
 */
return new class extends Migration
{
    public function up(): void
    {
        // ── 1. Consumer Finance results ──────────────────────────────────
        if (Schema::hasTable('consumer_finance_projection_results')) {
            Schema::table('consumer_finance_projection_results', function (Blueprint $table) {
                if (!Schema::hasColumn('consumer_finance_projection_results', 'new_disbursements_oda')) {
                    $table->decimal('new_disbursements_oda', 18, 2)->default(0)->after('new_disbursements');
                }
            });
        }

        // ── 2. Microfinance results ──────────────────────────────────────
        if (Schema::hasTable('microfinance_projection_results')) {
            Schema::table('microfinance_projection_results', function (Blueprint $table) {
                if (!Schema::hasColumn('microfinance_projection_results', 'new_disbursements_oda')) {
                    $table->decimal('new_disbursements_oda', 18, 2)->default(0)->after('new_disbursements');
                }
            });
        }

        // ── 3. Financial Studies — extra equity injections ───────────────
        // Stores JSON: { "YYYY-MM": amount, "YYYY-MM": amount, ... }
        if (Schema::hasTable('financial_studies')) {
            Schema::table('financial_studies', function (Blueprint $table) {
                if (!Schema::hasColumn('financial_studies', 'extra_equity_injections')) {
                    $table->json('extra_equity_injections')->nullable()->after('expenses_data');
                }
            });
        }
    }

    public function down(): void
    {
        Schema::table('consumer_finance_projection_results', function (Blueprint $table) {
            $table->dropColumn('new_disbursements_oda');
        });

        Schema::table('microfinance_projection_results', function (Blueprint $table) {
            $table->dropColumn('new_disbursements_oda');
        });

        Schema::table('financial_studies', function (Blueprint $table) {
            $table->dropColumn('extra_equity_injections');
        });
    }
};