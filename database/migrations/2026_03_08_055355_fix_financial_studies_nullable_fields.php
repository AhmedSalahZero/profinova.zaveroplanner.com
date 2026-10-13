<?php

use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        // Allow perpetual_growth_rate_pct and required_investment_return_pct to be NULL
        // (they are only set when duration_years > 2; Annual Plans leave them empty)
        DB::statement('ALTER TABLE financial_studies MODIFY COLUMN perpetual_growth_rate_pct DECIMAL(8,4) NULL DEFAULT NULL');
        DB::statement('ALTER TABLE financial_studies MODIFY COLUMN required_investment_return_pct DECIMAL(8,4) NULL DEFAULT NULL');
    }

    public function down(): void
    {
        // Revert — set a safe default of 0
        DB::statement('UPDATE financial_studies SET perpetual_growth_rate_pct = 0 WHERE perpetual_growth_rate_pct IS NULL');
        DB::statement('UPDATE financial_studies SET required_investment_return_pct = 0 WHERE required_investment_return_pct IS NULL');
        DB::statement('ALTER TABLE financial_studies MODIFY COLUMN perpetual_growth_rate_pct DECIMAL(8,4) NOT NULL DEFAULT 0');
        DB::statement('ALTER TABLE financial_studies MODIFY COLUMN required_investment_return_pct DECIMAL(8,4) NOT NULL DEFAULT 0');
    }
};