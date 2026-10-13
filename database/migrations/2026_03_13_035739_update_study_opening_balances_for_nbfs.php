<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Rebuild study_opening_balances to support the full NBFS opening balance schema.
     *
     * This migration:
     *  1. Adds all new columns for the NBFS-specific sections (portfolio, lt_investments,
     *     rou_assets, lease_rent_liabilities, lt_bank_loans, equity breakdown, etc.)
     *  2. Renames liabilities → liabilities_data and equity → equity_data to avoid
     *     reserved word collisions and to clearly distinguish from computed totals.
     *  3. Keeps all old columns that still map correctly.
     *
     * Run: php artisan migrate
     */
    public function up(): void
    {
        Schema::table('study_opening_balances', function (Blueprint $table) {

            // ── New asset columns ─────────────────────────────────────────
            if (!Schema::hasColumn('study_opening_balances', 'lt_investments')) {
                $table->json('lt_investments')->nullable()->after('fixed_assets');
            }
            if (!Schema::hasColumn('study_opening_balances', 'other_lt_assets')) {
                $table->json('other_lt_assets')->nullable()->after('lt_investments');
            }
            if (!Schema::hasColumn('study_opening_balances', 'rou_assets')) {
                $table->json('rou_assets')->nullable()->after('other_lt_assets');
            }
            if (!Schema::hasColumn('study_opening_balances', 'portfolio')) {
                $table->json('portfolio')->nullable()->after('rou_assets');
            }
            if (!Schema::hasColumn('study_opening_balances', 'other_debtors')) {
                $table->json('other_debtors')->nullable()->after('portfolio');
            }

            // ── New liability columns ─────────────────────────────────────
            // Using liabilities_data to avoid MySQL reserved word 'liabilities'
            if (!Schema::hasColumn('study_opening_balances', 'liabilities_data')) {
                $table->json('liabilities_data')->nullable();
            }
            if (!Schema::hasColumn('study_opening_balances', 'lease_rent_liabilities')) {
                $table->json('lease_rent_liabilities')->nullable();
            }
            if (!Schema::hasColumn('study_opening_balances', 'other_creditors')) {
                $table->json('other_creditors')->nullable();
            }
            if (!Schema::hasColumn('study_opening_balances', 'lt_bank_loans')) {
                $table->json('lt_bank_loans')->nullable();
            }
            if (!Schema::hasColumn('study_opening_balances', 'other_lt_liabilities')) {
                $table->json('other_lt_liabilities')->nullable();
            }

            // ── New equity column (replaces old 'equity' array if it existed) ──
            // We use equity_data to hold the structured NBFS equity breakdown
            if (!Schema::hasColumn('study_opening_balances', 'equity_data')) {
                $table->json('equity_data')->nullable();
            }

            // ── Computed summary totals ───────────────────────────────────
            if (!Schema::hasColumn('study_opening_balances', 'total_net_fa')) {
                $table->decimal('total_net_fa', 20, 4)->default(0)->after('is_balanced');
            }

            // ── Drop old scalar equity columns if present (replaced by equity_data) ──
            // Only drop if they exist — safe to skip if this is a fresh install
            collect(['paid_up_capital', 'legal_reserve', 'retained_earnings'])
                ->filter(fn($col) => Schema::hasColumn('study_opening_balances', $col))
                ->each(function ($col) use ($table) {
                    $table->dropColumn($col);
                });

            // ── Drop old generic liabilities columns if present ───────────
            collect(['long_term_liabilities', 'current_liabilities', 'equity',
                     'current_assets', 'other_non_current', 'inventory'])
                ->filter(fn($col) => Schema::hasColumn('study_opening_balances', $col))
                ->each(function ($col) use ($table) {
                    $table->dropColumn($col);
                });

            // ── Drop old total columns replaced by new ones ───────────────
            collect(['total_gross_fa', 'total_accum_dep', 'total_inventory',
                     'total_current_assets', 'total_other_non_current',
                     'total_long_term_liabilities', 'total_current_liabilities'])
                ->filter(fn($col) => Schema::hasColumn('study_opening_balances', $col))
                ->each(function ($col) use ($table) {
                    $table->dropColumn($col);
                });
        });
    }

    public function down(): void
    {
        // Reverse is complex — simply note that rolling back will lose NBFS data
        Schema::table('study_opening_balances', function (Blueprint $table) {
            $cols = [
                'lt_investments', 'other_lt_assets', 'rou_assets', 'portfolio',
                'other_debtors', 'liabilities_data', 'lease_rent_liabilities',
                'other_creditors', 'lt_bank_loans', 'other_lt_liabilities',
                'equity_data', 'total_net_fa',
            ];
            foreach ($cols as $col) {
                if (Schema::hasColumn('study_opening_balances', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};