<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ijara_projection_results', function (Blueprint $table) {
            // Running BS balance of unearned client interest at end of each month.
            // Computed by IjaraProjectionController (per-loan tracking, summed per month).
            // Formula: prev + accrued_revenue(slice) - interest_income(cash collected)
            $table->decimal('bs_accrued_revenue', 20, 4)->default(0)->after('accrued_revenue');

            // Running BS balance of unpaid bank (debt) interest at end of each month.
            // Formula: prev + accrued_expense(slice) - debt_funding_cost(cash paid)
            $table->decimal('bs_accrued_expense', 20, 4)->default(0)->after('accrued_expense');
        });
    }

    public function down(): void
    {
        Schema::table('ijara_projection_results', function (Blueprint $table) {
            $table->dropColumn(['bs_accrued_revenue', 'bs_accrued_expense']);
        });
    }
};