<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('consumer_finance_projection_rows', function (Blueprint $table) {
            // 'by_odas' = funded by ODAs, 'by_bank' = funded by bank MTLs
            $table->string('funded_by', 20)->default('by_bank')->after('grace_months');
        });
    }

    public function down(): void
    {
        Schema::table('consumer_finance_projection_rows', function (Blueprint $table) {
            $table->dropColumn('funded_by');
        });
    }
};