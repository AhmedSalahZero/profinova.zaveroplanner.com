<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Microfinance: the new contracts of each month by product ({"Micro Loan": 40}), so a "cost per contract" expense
// applied to some products counts only theirs (the Expenses page offers microfinance products by name).
// NULL = calculated before this change: the month's total is used, as one "all products" figure.
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('microfinance_projection_results', 'new_contracts_by_product')) {
            Schema::table('microfinance_projection_results', function (Blueprint $table) {
                $table->json('new_contracts_by_product')->nullable()->after('new_contracts');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('microfinance_projection_results', 'new_contracts_by_product')) {
            Schema::table('microfinance_projection_results', function (Blueprint $table) {
                $table->dropColumn('new_contracts_by_product');
            });
        }
    }
};
