<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sukuk_issuance_projection_results', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('study_id');
            $table->date('month');                // YYYY-MM-01 — matches other stream result tables

            // ── Cash Flow — Financing Section ────────────────────────────────
            $table->decimal('proceeds_received',      16, 2)->default(0); // CF inflow: cash raised from issuance
            $table->decimal('distribution_paid',      16, 2)->default(0); // CF outflow: cash paid to investors
            $table->decimal('principal_repaid',       16, 2)->default(0); // CF outflow: principal returned
            $table->decimal('issuance_cost_cash',     16, 2)->default(0); // CF outflow: one-time issuance cost

            // ── Balance Sheet — Liabilities ───────────────────────────────────
            $table->decimal('new_issuances',          16, 2)->default(0); // face value issued this month
            $table->decimal('outstanding_liability',  16, 2)->default(0); // total Sukuk on B/S liability side
            $table->decimal('accrued_distribution',   16, 2)->default(0); // unpaid distribution accrual (B/S liability)

            // ── Income Statement (P&L) ────────────────────────────────────────
            $table->decimal('distribution_cost',      16, 2)->default(0); // periodic distribution expense
            $table->decimal('prem_disc_amortisation', 16, 2)->default(0); // straight-line premium/discount
            $table->decimal('issuance_cost_expense',  16, 2)->default(0); // one-time cost expensed in issuance month
            $table->decimal('net_financing_cost',     16, 2)->default(0); // distribution_cost + prem_disc + issuance_cost

            // ── Metadata ──────────────────────────────────────────────────────
            $table->integer('active_tranches')->default(0);

            $table->timestamps();

            $table->foreign('study_id')->references('id')->on('financial_studies')->onDelete('cascade');
            $table->index(['study_id', 'month']);
            $table->unique(['study_id', 'month']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sukuk_issuance_projection_results');
    }
};