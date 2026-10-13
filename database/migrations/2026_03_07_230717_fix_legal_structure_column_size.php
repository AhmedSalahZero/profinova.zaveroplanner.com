<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // Fix legal_structure size using raw SQL — no doctrine/dbal needed
        DB::statement('ALTER TABLE companies MODIFY COLUMN legal_structure VARCHAR(255) NULL');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE companies MODIFY COLUMN legal_structure VARCHAR(100) NULL');
    }
};