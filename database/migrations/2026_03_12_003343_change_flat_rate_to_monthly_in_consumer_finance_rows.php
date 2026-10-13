<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('consumer_finance_projection_rows', function (Blueprint $table) {
            // Drop the old scalar column and add a JSON column for monthly rates
            $table->dropColumn('flat_interest_rate');
        });

        Schema::table('consumer_finance_projection_rows', function (Blueprint $table) {
            $table->json('flat_rate_monthly')->nullable()->after('grace_months');
        });
    }

    public function down(): void
    {
        Schema::table('consumer_finance_projection_rows', function (Blueprint $table) {
            $table->dropColumn('flat_rate_monthly');
        });

        Schema::table('consumer_finance_projection_rows', function (Blueprint $table) {
            $table->decimal('flat_interest_rate', 8, 4)->default(30)->after('grace_months');
        });
    }
};