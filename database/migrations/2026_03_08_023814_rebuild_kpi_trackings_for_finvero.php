<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Drop the old InvestaWatch structure entirely
        Schema::drop('kpi_trackings');

        // Rebuild with FinVero structure
        Schema::create('kpi_trackings', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id');
            $table->unsignedBigInteger('kpi_definition_id');
            $table->string('period_type');        // monthly, quarterly, annual
            $table->string('period_label');       // e.g. 2026-03, 2026-Q1, 2026
            $table->decimal('target', 20, 4)->nullable();
            $table->decimal('actual', 20, 4)->nullable();
            $table->decimal('variance', 20, 4)->nullable();
            $table->decimal('variance_percent', 10, 2)->nullable();
            $table->string('status')->default('no_data'); // on_track, at_risk, off_track, no_data
            $table->text('notes')->nullable();
            $table->boolean('auto_synced')->default(false);
            $table->unsignedBigInteger('entered_by')->nullable();
            $table->timestamps();

            $table->foreign('company_id')->references('id')->on('companies')->onDelete('cascade');
            $table->foreign('kpi_definition_id')->references('id')->on('kpi_definitions')->onDelete('cascade');
            $table->unique(['company_id', 'kpi_definition_id', 'period_type', 'period_label'], 'kpi_tracking_unique');
        });
    }

    public function down(): void
    {
        Schema::drop('kpi_trackings');
    }
};