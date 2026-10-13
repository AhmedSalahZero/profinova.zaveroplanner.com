<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table) {

            // ── Fix legal_structure column size ───────────────────────────────
            // Was varchar(100) — some values like "S.A.E. (Joint Stock)" need more
            $table->string('legal_structure', 255)->nullable()->change();

            // ── Add any missing columns safely ────────────────────────────────
            if (!Schema::hasColumn('companies', 'trade_name')) {
                $table->string('trade_name', 255)->nullable()->after('name');
            }
            if (!Schema::hasColumn('companies', 'country')) {
                $table->string('country', 100)->nullable();
            }
            if (!Schema::hasColumn('companies', 'city')) {
                $table->string('city', 100)->nullable();
            }
            if (!Schema::hasColumn('companies', 'phone')) {
                $table->string('phone', 50)->nullable();
            }
            if (!Schema::hasColumn('companies', 'email')) {
                $table->string('email', 255)->nullable();
            }
            if (!Schema::hasColumn('companies', 'website')) {
                $table->string('website', 255)->nullable();
            }
            if (!Schema::hasColumn('companies', 'established_year')) {
                $table->integer('established_year')->nullable();
            }
            if (!Schema::hasColumn('companies', 'notes')) {
                $table->text('notes')->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->string('legal_structure', 100)->nullable()->change();
        });
    }
};