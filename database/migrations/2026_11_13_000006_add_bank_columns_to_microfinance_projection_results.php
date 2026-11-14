<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Microfinance: the principal repaid to the bank and the part of the disbursement funded by the bank now come
// from the bank loan itself (CBE + margin), not from a percentage of the client's figures.
// NULL = calculated before this change (the old rule is kept until Calculate is pressed again).
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('microfinance_projection_results', function (Blueprint $table) {
            $table->decimal('bank_principal_repaid', 20, 4)->nullable()->after('bank_funding_cost');
            $table->decimal('new_disbursements_bank', 20, 4)->nullable()->after('bank_principal_repaid');
        });
    }

    public function down(): void
    {
        Schema::table('microfinance_projection_results', function (Blueprint $table) {
            $table->dropColumn(['bank_principal_repaid', 'new_disbursements_bank']);
        });
    }
};
