<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('portfolio_mortgage_projection_results', function (Blueprint $table) {
            // Face value collected at check maturity — cash received from client (CF inflow)
            $table->decimal('principal_collected', 20, 2)->default(0)->after('active_contracts');
            // Net disbursement × funding_loans_pct — bank principal repaid at maturity (CF outflow)
            $table->decimal('bank_principal_repaid', 20, 2)->default(0)->after('principal_collected');
        });
    }

    public function down(): void
    {
        Schema::table('portfolio_mortgage_projection_results', function (Blueprint $table) {
            $table->dropColumn(['principal_collected', 'bank_principal_repaid']);
        });
    }
};