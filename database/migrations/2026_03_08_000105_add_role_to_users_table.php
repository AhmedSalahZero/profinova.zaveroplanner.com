<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // Role within their company
            // company_admin = full access + user management (max 3 per company)
            // manager       = full access, no user management
            // analyst       = read + write data, no delete/settings
            // viewer        = read-only results
            $table->enum('role', ['company_admin', 'manager', 'analyst', 'viewer'])
                  ->nullable()
                  ->after('is_super_admin');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('role');
        });
    }
};