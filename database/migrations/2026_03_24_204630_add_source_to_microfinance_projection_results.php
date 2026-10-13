<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('microfinance_projection_results', function (Blueprint $table) {
            // 'existing' = existing branches only | 'new_branches' = new branches only
            // Funding page calculate() writes 'combined' (existing + new) for Financial Results
            $table->string('source', 20)->default('existing')->after('study_id');
        });

        // Re-index so queries filtering by (study_id, source) are fast
        Schema::table('microfinance_projection_results', function (Blueprint $table) {
            $table->index(['study_id', 'source'], 'mf_results_study_source_idx');
        });
    }

    public function down(): void
    {
        Schema::table('microfinance_projection_results', function (Blueprint $table) {
            $table->dropIndex('mf_results_study_source_idx');
            $table->dropColumn('source');
        });
    }
};