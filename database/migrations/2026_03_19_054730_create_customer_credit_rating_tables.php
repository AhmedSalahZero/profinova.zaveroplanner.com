<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // ── Master session ────────────────────────────────────────────────
        Schema::create('customer_credit_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('session_name');
            $table->string('product_type');          // e.g. leasing, microfinance ...
            $table->decimal('overall_score', 6, 2)->default(0);
            $table->string('overall_grade', 10)->default('');  // AAA, AA, A, BBB ...
            $table->string('recommendation')->default('');      // Approve / Conditional / Reject
            $table->integer('red_flags_count')->default(0);
            $table->timestamps();
        });

        // ── Per-criterion scores ──────────────────────────────────────────
        Schema::create('customer_credit_criterion_scores', function (Blueprint $table) {
            $table->id();
            $table->foreignId('session_id')
                  ->constrained('customer_credit_sessions')
                  ->cascadeOnDelete();
            $table->string('criterion_key');   // e.g. repayment_history
            $table->string('layer');           // universal | product
            $table->integer('score');          // 1-5
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        // ── KPI policy check results ──────────────────────────────────────
        Schema::create('customer_credit_kpi_checks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('session_id')
                  ->constrained('customer_credit_sessions')
                  ->cascadeOnDelete();
            $table->string('kpi_key');
            $table->decimal('threshold_value', 18, 4);   // value used in this session
            $table->string('threshold_operator', 10);    // gte | lte
            $table->decimal('actual_value', 18, 4)->nullable();
            $table->boolean('passed')->default(false);
            $table->boolean('threshold_overridden')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_credit_kpi_checks');
        Schema::dropIfExists('customer_credit_criterion_scores');
        Schema::dropIfExists('customer_credit_sessions');
    }
};