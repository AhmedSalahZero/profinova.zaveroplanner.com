<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * microfinance_projection_rows
 *
 * One row per product line per planning scope.
 *
 * scope_type  : 'all_branches' | 'branch' | 'category' | 'new_branches'
 * scope_id    : branch_id or category_id (null for all_branches / new_branches)
 * scope_label : human-readable name (product name — Arabic or English)
 *
 * Loan mechanics (always normal schedule, end-of-period):
 *   flat_rate_monthly  — monthly JSON array of flat rates (%) entered by user
 *   tenor_months       — integer
 *   grace_months       — integer (interest-only during grace)
 *   early_payment_installments_count — number of installments pre-paid at disbursement
 *   funded_by          — 'by_odas' | 'by_equity' | 'by_bank' | 'mixed'
 *
 * Portfolio amounts:
 *   portfolio_by_year  — flat monthly JSON array (length = duration_years×12)
 *                        each cell = avg amount per new loan that month × count
 *   avg_amount_monthly — monthly JSON array of average loan amounts
 *   product_mix_monthly — monthly JSON array of product mix % (new disbursements share)
 *
 * Pricing:
 *   flat_rate_monthly  — user-entered flat rate % (monthly JSON array)
 *   setup_fee_rate_monthly   — setup fee % (monthly, can override global)
 *   setup_fee_duration_monthly — setup fee duration months (monthly, can override global)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('microfinance_projection_rows', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('study_id');
            $table->string('scope_type')->default('all_branches');
            $table->unsignedBigInteger('scope_id')->nullable();
            $table->string('scope_label')->nullable();   // branch name / category name
            $table->integer('row_order')->default(0);

            // ── Product definition ────────────────────────────────────────────
            $table->string('product_name');                        // e.g. "تمويل متناهي الصغر"
            $table->integer('tenor_months')->default(12);
            $table->integer('grace_months')->default(0);
            $table->integer('early_payment_installments_count')->default(0);
            $table->string('funded_by')->default('by_odas');       // by_odas | by_equity | by_bank | mixed

            // ── Pricing — flat rate entered by user, monthly JSON arrays ──────
            $table->json('flat_rate_monthly');                     // % flat rate per month

            // ── Portfolio amounts ─────────────────────────────────────────────
            $table->json('portfolio_by_year');                     // flat monthly array, EGP avg disbursement × count
            $table->json('avg_amount_monthly');                    // average loan amount per disbursement
            $table->json('product_mix_monthly');                   // % share of new disbursements

            // ── Setup fee overrides (null = use global config) ────────────────
            $table->json('setup_fee_rate_monthly')->nullable();
            $table->json('setup_fee_duration_monthly')->nullable();

            $table->timestamps();

            $table->foreign('study_id')->references('id')->on('financial_studies')->onDelete('cascade');
            $table->index(['study_id', 'scope_type', 'scope_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('microfinance_projection_rows');
    }
};