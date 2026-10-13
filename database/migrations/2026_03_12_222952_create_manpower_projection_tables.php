<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One row per title per study — stores headcount grid + salary inputs
        Schema::create('manpower_projection_rows', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('study_id');
            $table->unsignedBigInteger('company_id');
            $table->unsignedBigInteger('manpower_title_id')->nullable(); // link to settings title
            $table->string('title_name');                                 // snapshot of title name
            $table->string('department_name');                            // snapshot of dept name
            $table->unsignedBigInteger('manpower_department_id')->nullable();
            $table->decimal('net_salary', 14, 2)->default(0);
            $table->decimal('salary_taxes_pct', 8, 4)->default(0);       // pre-filled from GA, editable
            $table->decimal('social_insurance_pct', 8, 4)->default(0);   // pre-filled from GA, editable
            $table->decimal('annual_increase_pct', 8, 4)->default(0);
            $table->json('y1_count')->nullable();                         // array[12] — monthly headcount Y1
            $table->json('y2_count')->nullable();                         // array[12] — monthly headcount Y2
            $table->json('annual_count')->nullable();                     // array[N] — annual headcount Y3+
            $table->integer('row_order')->default(0);
            $table->timestamps();

            $table->index('study_id');
            $table->index('company_id');
        });

        // One result row per study-month — stores calculated salary costs & accruals
        Schema::create('manpower_projection_results', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('study_id');
            $table->date('month');                    // first day of the month
            $table->integer('month_index');           // 1-based

            // Totals across ALL positions (HQ departments + microfinance branches combined view)
            $table->decimal('gross_salary_cost', 18, 2)->default(0);      // net + taxes + social ins
            $table->decimal('net_salary_cost', 18, 2)->default(0);        // net only
            $table->decimal('salary_taxes_expense', 18, 2)->default(0);   // P&L charge this month
            $table->decimal('social_ins_expense', 18, 2)->default(0);     // P&L charge this month

            // Balance sheet payables (lag 1 month)
            $table->decimal('salary_taxes_payable', 18, 2)->default(0);   // B/S — paid next month
            $table->decimal('social_ins_payable', 18, 2)->default(0);     // B/S — paid next month

            // Department breakdown (JSON: {dept_name: {gross, net, taxes, social_ins}})
            $table->json('department_breakdown')->nullable();

            $table->timestamps();

            $table->unique(['study_id', 'month_index']);
            $table->index('study_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('manpower_projection_results');
        Schema::dropIfExists('manpower_projection_rows');
    }
};