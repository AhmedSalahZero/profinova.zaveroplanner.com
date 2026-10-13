<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('direct_factoring_projection_results', function (Blueprint $table) {
            // Separates ODA facility interest from Bank Bridge interest.
            // bank_interest_expense = bridge rows interest only.
            // oda_interest_expense  = ODA facility rows interest only.
            $table->decimal('oda_interest_expense',     18, 4)->default(0)->after('bank_interest_expense');
            // Disbursement splits for ODA balance sheet tracking.
            $table->decimal('new_disbursements_bridge', 18, 4)->default(0)->after('oda_interest_expense');
            $table->decimal('new_disbursements_oda',    18, 4)->default(0)->after('new_disbursements_bridge');
        });
    }

    public function down(): void
    {
        Schema::table('direct_factoring_projection_results', function (Blueprint $table) {
            $table->dropColumn([
                'oda_interest_expense',
                'new_disbursements_bridge',
                'new_disbursements_oda',
            ]);
        });
    }
};