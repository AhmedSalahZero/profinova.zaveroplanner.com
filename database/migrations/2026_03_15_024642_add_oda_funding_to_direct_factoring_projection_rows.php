<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('direct_factoring_projection_rows', function (Blueprint $table) {
            $table->json('funding_oda_pct')->nullable()->after('funding_loans_rate');
            $table->json('funding_oda_rate')->nullable()->after('funding_oda_pct');
        });
    }

    public function down(): void
    {
        Schema::table('direct_factoring_projection_rows', function (Blueprint $table) {
            $table->dropColumn(['funding_oda_pct', 'funding_oda_rate']);
        });
    }
};