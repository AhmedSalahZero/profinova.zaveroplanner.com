<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Adds kpi_company_preferences — one row per (company, kpi_definition).
 *
 * This is the ONLY place where a company's "is this KPI hidden?" state lives.
 * The global kpi_definitions rows are NEVER modified by the toggle action.
 * That way Company A disabling "NIM" has zero effect on Company B.
 *
 * Rule:
 *   - No row            → KPI is active for this company  (default ON)
 *   - Row with is_hidden = true  → KPI is hidden for this company
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('kpi_company_preferences', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id');
            $table->unsignedBigInteger('kpi_definition_id');
            $table->boolean('is_hidden')->default(false);
            $table->timestamps();

            $table->unique(['company_id', 'kpi_definition_id']);
            $table->foreign('company_id')->references('id')->on('companies')->onDelete('cascade');
            $table->foreign('kpi_definition_id')->references('id')->on('kpi_definitions')->onDelete('cascade');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('kpi_company_preferences');
    }
};