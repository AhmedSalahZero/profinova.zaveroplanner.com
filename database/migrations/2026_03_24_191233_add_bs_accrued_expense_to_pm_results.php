<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('portfolio_mortgage_projection_results', function (Blueprint $table) {
            // Running BS liability for accrued (corridor-change) bank expense.
            // Mirrors the pattern used by leasing / ijara / reverse_factoring.
            // Computed in PortfolioMortgageController::calculate() and read by
            // FinancialResultsAggregator to populate bs_accrued_expense on the monthly array.
            $table->decimal('bs_accrued_expense', 20, 2)->default(0)->after('bank_loan_closing');
        });
    }

    public function down(): void
    {
        Schema::table('portfolio_mortgage_projection_results', function (Blueprint $table) {
            $table->dropColumn('bs_accrued_expense');
        });
    }
};