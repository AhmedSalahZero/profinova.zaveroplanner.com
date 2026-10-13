<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Add accrued_revenue and accrued_expense to leasing and ijara projection results.
 *
 * WHY:
 *   When installment_interval is quarterly or semi_annual, the LoanEngine produces
 *   'accrual' rows between payment dates. The interest earned in those accrual months
 *   is a Balance Sheet asset (Accrued Revenue) until the cash is collected on the
 *   payment date. Similarly, bank funding interest that is not paid monthly accumulates
 *   as a Balance Sheet liability (Accrued Expense / Accrued Bank Interest Payable).
 *
 *   Both columns default to 0.00 so all existing rows are unaffected.
 *   The controllers write the correct split during their Calculate pass once these
 *   columns exist.
 */
return new class extends Migration
{
    public function up(): void
    {
        // ── Leasing ───────────────────────────────────────────────────────────
        Schema::table('leasing_projection_results', function (Blueprint $table) {
            $table->decimal('accrued_revenue', 18, 2)->default(0)->after('interest_income')
                  ->comment('Interest earned on accrual rows (non-monthly schedules) — BS asset');
            $table->decimal('accrued_expense', 18, 2)->default(0)->after('bank_funding_cost')
                  ->comment('Bank interest accrued but not yet paid (non-monthly funding) — BS liability');
        });

        // ── Ijara Mortgage ────────────────────────────────────────────────────
        Schema::table('ijara_projection_results', function (Blueprint $table) {
            $table->decimal('accrued_revenue', 20, 4)->default(0)->after('interest_income')
                  ->comment('Interest earned on accrual rows (non-monthly schedules) — BS asset');
            $table->decimal('accrued_expense', 20, 4)->default(0)->after('debt_funding_cost')
                  ->comment('Bank interest accrued but not yet paid (non-monthly funding) — BS liability');
        });
    }

    public function down(): void
    {
        Schema::table('leasing_projection_results', function (Blueprint $table) {
            $table->dropColumn(['accrued_revenue', 'accrued_expense']);
        });

        Schema::table('ijara_projection_results', function (Blueprint $table) {
            $table->dropColumn(['accrued_revenue', 'accrued_expense']);
        });
    }
};