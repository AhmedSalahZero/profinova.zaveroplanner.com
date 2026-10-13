<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('consumer_finance_projection_results', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('study_id');
            $table->integer('month');          // 0-based month index
            $table->date('date');              // first day of month

            $table->decimal('new_disbursements',    18, 2)->default(0);
            $table->decimal('outstanding_portfolio',18, 2)->default(0);
            $table->decimal('principal_collected',  18, 2)->default(0);
            $table->decimal('interest_income',      18, 2)->default(0);
            $table->decimal('admin_fee_income',     18, 2)->default(0);
            $table->decimal('ecl_provision',        18, 2)->default(0);
            $table->decimal('bank_funding_cost',    18, 2)->default(0);
            $table->decimal('oda_funding_cost',     18, 2)->default(0);
            $table->decimal('equity_funding_cost',  18, 2)->default(0);
            $table->integer('active_contracts')->default(0);

            $table->timestamps();

            $table->index('study_id');
            $table->index(['study_id', 'month']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('consumer_finance_projection_results');
    }
};