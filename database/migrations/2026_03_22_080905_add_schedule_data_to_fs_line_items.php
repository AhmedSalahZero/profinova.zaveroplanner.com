<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('fs_line_items', function (Blueprint $table) {
            // Stores schedule arrays (settlement, principal, interest, dividends, installment)
            // as a JSON object. e.g. {"principal_schedule":[{"month":"2025-01","amount":5000}], ...}
            $table->json('schedule_data')->nullable()->after('sort_order');
        });
    }

    public function down(): void
    {
        Schema::table('fs_line_items', function (Blueprint $table) {
            $table->dropColumn('schedule_data');
        });
    }
};