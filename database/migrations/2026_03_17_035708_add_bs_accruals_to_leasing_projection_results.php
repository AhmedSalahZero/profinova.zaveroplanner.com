<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('leasing_projection_results', function (Blueprint $table) {
            // Running BS balance of unearned client interest at end of each month.
            // Computed by LeasingProjectionController Pass 4.
            // Formula: prev + accrued_revenue(slice) - interest_income(cash collected)
            $table->decimal('bs_accrued_revenue', 18, 2)->default(0)->after('accrued_revenue');

            // Running BS balance of unpaid bank interest at end of each month.
            // Formula: prev + accrued_expense(slice) - bank_funding_cost(cash paid)
            $table->decimal('bs_accrued_expense', 18, 2)->default(0)->after('accrued_expense');
        });
    }

    public function down(): void
    {
        Schema::table('leasing_projection_results', function (Blueprint $table) {
            $table->dropColumn(['bs_accrued_revenue', 'bs_accrued_expense']);
        });
    }
};