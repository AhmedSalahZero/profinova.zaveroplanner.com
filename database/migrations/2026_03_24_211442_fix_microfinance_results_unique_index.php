<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('microfinance_projection_results', function (Blueprint $table) {
            // Drop the old unique index that only covers (study_id, month_index)
            $table->dropUnique('microfinance_projection_results_study_id_month_index_unique');

            // Add new unique index that includes source so existing + new_branches
            // can both have the same month_index for the same study
            $table->unique(['study_id', 'source', 'month_index'], 'mf_results_study_source_month_unique');
        });
    }

    public function down(): void
    {
        Schema::table('microfinance_projection_results', function (Blueprint $table) {
            $table->dropUnique('mf_results_study_source_month_unique');
            $table->unique(['study_id', 'month_index'], 'microfinance_projection_results_study_id_month_index_unique');
        });
    }
};