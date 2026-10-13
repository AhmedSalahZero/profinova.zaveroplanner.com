<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // Add 3 boolean flags — replace the single asset_type column
        DB::statement("ALTER TABLE fixed_asset_settings ADD COLUMN is_employee_asset TINYINT(1) NOT NULL DEFAULT 0 AFTER asset_type");
        DB::statement("ALTER TABLE fixed_asset_settings ADD COLUMN is_branch_asset TINYINT(1) NOT NULL DEFAULT 0 AFTER is_employee_asset");

        // Migrate existing data — map old values to new flags
        DB::statement("UPDATE fixed_asset_settings SET is_employee_asset = 1 WHERE asset_type = 'employee'");
        DB::statement("UPDATE fixed_asset_settings SET is_branch_asset = 1 WHERE asset_type = 'branch'");
    }

    public function down(): void
    {
        DB::statement("ALTER TABLE fixed_asset_settings DROP COLUMN is_employee_asset");
        DB::statement("ALTER TABLE fixed_asset_settings DROP COLUMN is_branch_asset");
    }
};