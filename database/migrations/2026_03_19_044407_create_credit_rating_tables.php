<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Master session — one per "Run & Save"
        Schema::create('credit_rating_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('created_by')->constrained('users')->cascadeOnDelete();
            $table->string('session_name');                        // analyst-given name e.g. "Q1 2025 Actual"
            $table->enum('model_type', ['ifrs9', 'npl']);          // which model was used
            $table->string('overall_rating', 5);                   // e.g. AAA, BBB, D
            $table->decimal('overall_ecl', 8, 4);                  // weighted blended ECL %
            $table->decimal('total_portfolio', 20, 4)->default(0); // sum of all stream balances
            $table->timestamps();
        });

        // One row per stream per session
        Schema::create('credit_rating_stream_results', function (Blueprint $table) {
            $table->id();
            $table->foreignId('session_id')
                  ->constrained('credit_rating_sessions')
                  ->cascadeOnDelete();
            $table->string('stream_key');          // e.g. leasing, microfinance, sukuk
            $table->string('stream_label');        // display name e.g. "Leasing"
            $table->json('inputs');                // all raw inputs the analyst entered
            $table->decimal('portfolio_balance', 20, 4)->default(0);
            $table->decimal('weighted_ecl', 8, 4)->default(0);     // blended ECL %
            $table->string('rating', 5);                           // AAA → D
            $table->decimal('suggested_ecl_min', 8, 4)->default(0);
            $table->decimal('suggested_ecl_max', 8, 4)->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('credit_rating_stream_results');
        Schema::dropIfExists('credit_rating_sessions');
    }
};