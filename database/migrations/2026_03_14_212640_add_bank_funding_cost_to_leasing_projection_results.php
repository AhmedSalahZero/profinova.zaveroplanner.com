<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
       Schema::table('leasing_projection_results', function (Blueprint $table) {
    $table->decimal('bank_funding_cost', 18, 4)->default(0)->after('ecl_provision');
});
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('leasing_projection_results', function (Blueprint $table) {
            //
        });
    }
};
