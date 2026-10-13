<?php
// FILE 2: database/migrations/2026_03_12_000002_create_sukuk_projection_results_table.php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sukuk_projection_results', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('study_id')->index();
            $table->date('month');

            // ── BALANCE SHEET items ──────────────────────────────────────────
            $table->decimal('new_investments',       16, 2)->default(0);
            // Cash outflow when Sukuk is purchased → moves to B/S Asset

            $table->decimal('outstanding_portfolio', 16, 2)->default(0);
            // Face value of Sukuk held at end of month → B/S Asset (amortised cost)

            $table->decimal('accrued_distribution',  16, 2)->default(0);
            // Distribution earned but not yet received → B/S Asset (receivable)
            // Positive = accumulating | Negative value in a month = payment received (release)

            // ── INCOME STATEMENT items ───────────────────────────────────────
            $table->decimal('distribution_income',   16, 2)->default(0);
            // Face × rate × days/360 — core revenue line
            // For Ijara: this is the "rental income equivalent"
            // For Murabaha/Musharaka: this is "profit share / markup income"

            $table->decimal('premium_amortisation',  16, 2)->default(0);
            // Straight-line amortisation of premium (negative) or discount (positive)
            // This adjusts the effective yield on the P&L

            $table->decimal('ecl_provision',         16, 2)->default(0);
            $table->decimal('custody_fee_cost',      16, 2)->default(0);
            // Custody/management fee paid to custodian bank — % pa on outstanding portfolio / 12
            // IFRS 9 — delta of ECL stock (positive = charge, negative = release)

            $table->decimal('bank_funding_cost',     16, 2)->default(0);
            // Interest on bank loans used to fund Sukuk purchases → P&L expense

            $table->decimal('oda_funding_cost',      16, 2)->default(0);
            // Interest on ODA/dev-finance loans → P&L expense

            $table->decimal('net_investment_income', 16, 2)->default(0);
            // distribution_income + premium_amortisation - ecl_provision
            //   - custody_fee_cost - bank_funding_cost - oda_funding_cost
            // This is the bottom-line P&L contribution from Sukuk

            // ── CASH FLOW items ───────────────────────────────────────────────
            $table->decimal('cash_received',         16, 2)->default(0);
            // Actual distribution cash received in this month
            // At payment dates → equals the accrued amount released

            $table->decimal('principal_matured',     16, 2)->default(0);
            // Sukuk principal returned at maturity → CF Investing Inflow

            // ── Portfolio metrics ────────────────────────────────────────────
            $table->integer('active_tranches')->default(0);

            $table->timestamps();

            $table->unique(['study_id', 'month']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sukuk_projection_results');
    }
};