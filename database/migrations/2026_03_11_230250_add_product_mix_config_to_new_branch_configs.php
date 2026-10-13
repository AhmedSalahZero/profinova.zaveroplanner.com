<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('microfinance_new_branch_configs', function (Blueprint $table) {
            $table->longText('product_mix_config')->nullable()->after('branch_expenses');
        });
    }

    public function down(): void
    {
        Schema::table('microfinance_new_branch_configs', function (Blueprint $table) {
            $table->dropColumn('product_mix_config');
        });
    }
};