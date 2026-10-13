<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('direct_factoring_projection_results', function (Blueprint $table) {
            $table->decimal('bank_principal_repaid', 20, 2)->default(0)->after('bank_interest_expense');
        });
    }

    public function down(): void
    {
        Schema::table('direct_factoring_projection_results', function (Blueprint $table) {
            $table->dropColumn('bank_principal_repaid');
        });
    }
};