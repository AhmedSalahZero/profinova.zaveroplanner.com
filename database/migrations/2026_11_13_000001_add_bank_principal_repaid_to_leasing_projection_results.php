<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Leasing now stores the bank principal repaid each month, taken from the bank loan schedule
 * (the same schedule that gives the bank interest). The column is NULL on studies that were
 * calculated before this change; Financial Results then keeps using the old rule
 * (client principal × bank funding %) for them until the Leasing page is calculated again.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('leasing_projection_results', function (Blueprint $table) {
            $table->decimal('bank_principal_repaid', 18, 2)->nullable()->after('bs_accrued_expense');
        });
    }

    public function down(): void
    {
        Schema::table('leasing_projection_results', function (Blueprint $table) {
            $table->dropColumn('bank_principal_repaid');
        });
    }
};
