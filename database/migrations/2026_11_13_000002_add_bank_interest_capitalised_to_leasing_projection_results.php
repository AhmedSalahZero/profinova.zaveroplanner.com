<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Capitalised grace on a Leasing loan: the bank interest that is NOT paid in cash during the grace
 * period is added to the bank loan balance. This column holds that amount for each month so that
 * Financial Results can grow the bank loan on the balance sheet by exactly that interest.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('leasing_projection_results', function (Blueprint $table) {
            $table->decimal('bank_interest_capitalised', 18, 2)->default(0)->after('bank_principal_repaid');
        });
    }

    public function down(): void
    {
        Schema::table('leasing_projection_results', function (Blueprint $table) {
            $table->dropColumn('bank_interest_capitalised');
        });
    }
};
