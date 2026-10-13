<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('study_variance_notes', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('study_id');
            $table->string('month', 7);          // 'YYYY-MM'
            $table->string('line_key', 80);      // e.g. 'net_profit', 'total_revenue'
            $table->text('variance_comment')->nullable();
            $table->text('action_to_take')->nullable();
            $table->enum('priority', ['low', 'medium', 'high'])->default('medium');
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();

            $table->unique(['study_id', 'month', 'line_key']);
            $table->index('study_id');
            $table->foreign('study_id')->references('id')->on('financial_studies')->onDelete('cascade');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('study_variance_notes');
    }
};