<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // Only meaningful when role = 'company_admin'.
            // NULL = no limit set (super admin did not restrict this admin).
            $table->unsignedInteger('max_users')->nullable()->after('is_active')
                  ->comment('Max users this company_admin is allowed to create. NULL = unlimited.');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('max_users');
        });
    }
};