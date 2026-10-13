<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement("ALTER TABLE company_branches ADD COLUMN start_date DATE NULL AFTER location");
    }

    public function down(): void
    {
        DB::statement("ALTER TABLE company_branches DROP COLUMN start_date");
    }
};