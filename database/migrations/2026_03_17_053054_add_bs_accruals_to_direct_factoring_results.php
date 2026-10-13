<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('direct_factoring_projection_results', function (Blueprint $table) {
    $table->decimal('bs_accrued_revenue', 18, 4)->default(0)->after('bank_principal_repaid');
    $table->decimal('bs_accrued_expense', 18, 4)->default(0)->after('bs_accrued_revenue');
});
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('direct_factoring_results', function (Blueprint $table) {
            //
        });
    }
};
