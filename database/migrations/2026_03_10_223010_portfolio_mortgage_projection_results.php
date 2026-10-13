<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('portfolio_mortgage_projection_results', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('study_id')->index();
            $table->date('month');                                            // 'Y-m-01'

            // ── P&L Revenue ───────────────────────────────────────────────────
            $table->decimal('new_face_value',          20, 2)->default(0);   // checks purchased this month
            $table->decimal('new_disbursements',       20, 2)->default(0);   // net cash paid out
            $table->decimal('outstanding_portfolio',   20, 2)->default(0);   // face value of open checks
            $table->decimal('discount_fee_recognised', 20, 2)->default(0);   // P&L: deferred rev amortised
            $table->decimal('admin_fee_income',        20, 2)->default(0);
            $table->decimal('ecl_provision',           20, 2)->default(0);

            // ── CBE corridor adjustment rows ──────────────────────────────────
            // positive → corridor up → accrued revenue (current asset, B/S)
            // negative → corridor down → accrued expense (current liability, B/S)
            $table->decimal('accrued_revenue',         20, 2)->default(0);
            $table->decimal('accrued_expense',         20, 2)->default(0);

            // ── Deferred revenue balance (B/S liability) ─────────────────────
            $table->decimal('deferred_revenue',        20, 2)->default(0);

            // ── Funding costs ─────────────────────────────────────────────────
            $table->decimal('bank_interest_expense',   20, 2)->default(0);

            // ── Counts ────────────────────────────────────────────────────────
            $table->unsignedInteger('active_contracts')->default(0);          // open checks this month

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('portfolio_mortgage_projection_results');
    }
};