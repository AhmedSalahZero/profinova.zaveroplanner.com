<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Sukuk (round 3, the review of the Sukuk page with the user's decisions): what the statements need from the page's
// Calculate, besides the face-value figures the page shows.
//  • Bought: the cash paid (face × purchase price), the amortised cost held at the end of each month, the bank's share
//    of the price (a loan drawn with the purchase and repaid at maturity) and the ODA's share (drawn on the study's ODA).
//  • Issued: the liability at amortised cost (the face value less the discount not yet amortised).
// NULL = calculated before this change: the statements keep the old rule until Calculate is pressed again.
return new class extends Migration
{
    private const BOUGHT = ['cash_paid', 'carrying_value', 'bank_loan_drawn', 'bank_principal_repaid', 'oda_drawn'];

    public function up(): void
    {
        Schema::table('sukuk_projection_results', function (Blueprint $table) {
            foreach (self::BOUGHT as $column) {
                if (! Schema::hasColumn('sukuk_projection_results', $column)) {
                    $table->decimal($column, 20, 4)->nullable();
                }
            }
        });
        if (! Schema::hasColumn('sukuk_issuance_projection_results', 'carrying_liability')) {
            Schema::table('sukuk_issuance_projection_results', function (Blueprint $table) {
                $table->decimal('carrying_liability', 20, 4)->nullable()->after('outstanding_liability');
            });
        }
    }

    public function down(): void
    {
        Schema::table('sukuk_projection_results', function (Blueprint $table) {
            $table->dropColumn(array_values(array_filter(self::BOUGHT, fn ($c) => Schema::hasColumn('sukuk_projection_results', $c))));
        });
        if (Schema::hasColumn('sukuk_issuance_projection_results', 'carrying_liability')) {
            Schema::table('sukuk_issuance_projection_results', function (Blueprint $table) {
                $table->dropColumn('carrying_liability');
            });
        }
    }
};
