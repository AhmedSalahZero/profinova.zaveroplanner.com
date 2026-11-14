<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Consumer Finance: the principal repaid to the bank now comes from the bank loan schedule itself
// (CBE + bank margin), exactly like Leasing and Ijara. NULL = calculated before this change.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('consumer_finance_projection_results', function (Blueprint $table) {
            $table->decimal('bank_principal_repaid', 18, 2)->nullable()->after('bank_funding_cost');
        });
    }

    public function down(): void
    {
        Schema::table('consumer_finance_projection_results', function (Blueprint $table) {
            $table->dropColumn('bank_principal_repaid');
        });
    }
};
