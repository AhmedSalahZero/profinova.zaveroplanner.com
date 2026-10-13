<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reverse_factoring_projection_results', function (Blueprint $table) {
            // Add accrued_revenue column after interest_income
            // This stores interest EARNED but not yet COLLECTED
            // (applies to Quarterly and Semi-annual interest payment structures)
            $table->decimal('accrued_revenue', 18, 2)->default(0)->after('interest_income');
        });
    }

    public function down(): void
    {
        Schema::table('reverse_factoring_projection_results', function (Blueprint $table) {
            $table->dropColumn('accrued_revenue');
        });
    }
};