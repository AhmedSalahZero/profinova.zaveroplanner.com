<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('study_actual_results', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('study_id');
            $table->string('month', 7);          // 'YYYY-MM'
            $table->string('line_key', 80);      // e.g. 'total_revenue', 'interest_income', 'net_profit'
            $table->decimal('actual_value', 20, 2)->default(0);
            $table->text('notes')->nullable();
            $table->unsignedBigInteger('entered_by')->nullable();
            $table->timestamps();

            $table->unique(['study_id', 'month', 'line_key']);
            $table->index('study_id');
            $table->foreign('study_id')->references('id')->on('financial_studies')->onDelete('cascade');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('study_actual_results');
    }
};