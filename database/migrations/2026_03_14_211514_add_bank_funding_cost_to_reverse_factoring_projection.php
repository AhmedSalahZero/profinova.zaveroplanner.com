<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reverse_factoring_projection_results', function (Blueprint $table) {
            $table->decimal('bank_funding_cost', 18, 2)->default(0)->after('ecl_provision');
        });
    }

    public function down(): void
    {
        Schema::table('reverse_factoring_projection_results', function (Blueprint $table) {
            $table->dropColumn('bank_funding_cost');
        });
    }
};