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
        Schema::table('direct_factoring_projection_results', function (Blueprint $table) {
    $table->decimal('face_value_collected', 18, 2)->default(0)->after('outstanding_portfolio');
});
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('direct_factoring_projection_results', function (Blueprint $table) {
            //
        });
    }
};
