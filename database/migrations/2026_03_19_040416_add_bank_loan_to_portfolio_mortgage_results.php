<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('portfolio_mortgage_projection_results', function (Blueprint $table) {
            // Full P+I monthly installment paid to bank (CF outflow)
            $table->decimal('bank_installment', 20, 2)->default(0)->after('bank_interest_expense');
            // Outstanding bank loan closing balance each month (BS liability)
            $table->decimal('bank_loan_closing', 20, 2)->default(0)->after('bank_installment');
        });
    }

    public function down(): void
    {
        Schema::table('portfolio_mortgage_projection_results', function (Blueprint $table) {
            $table->dropColumn(['bank_installment', 'bank_loan_closing']);
        });
    }
};