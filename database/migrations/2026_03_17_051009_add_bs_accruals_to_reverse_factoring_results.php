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
        Schema::table('reverse_factoring_projection_results', function (Blueprint $table) {
    $table->decimal('bs_accrued_revenue', 18, 4)->default(0)->after('accrued_revenue');
    $table->decimal('bs_accrued_expense', 18, 4)->default(0)->after('accrued_expense');
});
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('reverse_factoring_results', function (Blueprint $table) {
            //
        });
    }
};
