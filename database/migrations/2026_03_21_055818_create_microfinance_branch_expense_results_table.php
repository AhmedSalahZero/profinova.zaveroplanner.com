<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('microfinance_branch_expense_results', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('study_id');
            $table->integer('month_index');           // 0-based, same as microfinance_projection_results
            $table->string('expense_key');            // e.g. "mf_expense_0", "mf_expense_1" — unique per item
            $table->string('label');                  // display label for Income Statement / CF rows
            $table->decimal('pl_amount',  20, 4)->default(0);   // P&L charge this month
            $table->decimal('cf_amount',  20, 4)->default(0);   // Cash paid this month (positive = outflow)
            $table->decimal('bs_debtor_delta',   20, 4)->default(0);  // Other Debtors delta this month
            $table->decimal('bs_creditor_delta', 20, 4)->default(0);  // Other Creditors delta this month
            $table->timestamps();

            $table->index(['study_id', 'month_index']);
            $table->index(['study_id', 'expense_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('microfinance_branch_expense_results');
    }
};