<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales_uploads', function (Blueprint $table) {
            // VARCHAR was too short to store long MySQL error strings.
            // TEXT holds up to 65,535 bytes — more than enough for any error message.
            $table->text('error_message')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('sales_uploads', function (Blueprint $table) {
            $table->string('error_message')->nullable()->change();
        });
    }
};