<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Direct Factoring and Consumer Finance: the part of each month's disbursements lent by the bank, written by the page's
// Calculate. Only the bank-funded rows borrow from the bank (Bridge rows, products funded By MTLs); the ODA-funded rows
// draw on the ODA instead. Same column and rule as microfinance (2026_11_13_000006).
// NULL = calculated before this change (the statements keep the old rule until Calculate is pressed again).
return new class extends Migration
{
    private const TABLES = ['direct_factoring_projection_results', 'consumer_finance_projection_results'];

    public function up(): void
    {
        foreach (self::TABLES as $table) {
            if (! Schema::hasColumn($table, 'new_disbursements_bank')) {
                Schema::table($table, function (Blueprint $t) {
                    $t->decimal('new_disbursements_bank', 20, 4)->nullable()->after('new_disbursements');
                });
            }
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $table) {
            if (Schema::hasColumn($table, 'new_disbursements_bank')) {
                Schema::table($table, function (Blueprint $t) {
                    $t->dropColumn('new_disbursements_bank');
                });
            }
        }
    }
};
