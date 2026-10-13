<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement("ALTER TABLE financial_studies ADD COLUMN study_type VARCHAR(20) NOT NULL DEFAULT 'annual' AFTER name");
    }

    public function down(): void
    {
        DB::statement("ALTER TABLE financial_studies DROP COLUMN study_type");
    }
};