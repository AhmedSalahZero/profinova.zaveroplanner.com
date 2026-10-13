<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            // Add missing columns if they don't exist
            if (!Schema::hasColumn('companies', 'trade_name')) {
                $table->string('trade_name')->nullable()->after('name');
            }
            if (!Schema::hasColumn('companies', 'country')) {
                $table->string('country')->nullable()->after('currency');
            }
            if (!Schema::hasColumn('companies', 'city')) {
                $table->string('city')->nullable()->after('country');
            }
            if (!Schema::hasColumn('companies', 'phone')) {
                $table->string('phone')->nullable()->after('city');
            }
            if (!Schema::hasColumn('companies', 'email')) {
                $table->string('email')->nullable()->after('phone');
            }
            if (!Schema::hasColumn('companies', 'website')) {
                $table->string('website')->nullable()->after('email');
            }
            if (!Schema::hasColumn('companies', 'established_year')) {
                $table->integer('established_year')->nullable()->after('website');
            }
            if (!Schema::hasColumn('companies', 'notes')) {
                $table->text('notes')->nullable()->after('established_year');
            }
        });
    }

    public function down(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->dropColumn([
                'trade_name', 'country', 'city', 'phone',
                'email', 'website', 'established_year', 'notes',
            ]);
        });
    }
};