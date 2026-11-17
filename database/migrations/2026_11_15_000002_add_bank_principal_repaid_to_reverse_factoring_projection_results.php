<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Reverse Factoring: the principal repaid to the bank now comes from the bank loan's own schedule, as for leasing,
// ijara and consumer finance (2026_11_13_000001 / 000003 / 000005), not from the client's principal × the bank share.
// NULL = calculated before this change (the old rule is kept until Calculate is pressed again).
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('reverse_factoring_projection_results', 'bank_principal_repaid')) {
            Schema::table('reverse_factoring_projection_results', function (Blueprint $table) {
                $table->decimal('bank_principal_repaid', 20, 4)->nullable()->after('bank_funding_cost');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('reverse_factoring_projection_results', 'bank_principal_repaid')) {
            Schema::table('reverse_factoring_projection_results', function (Blueprint $table) {
                $table->dropColumn('bank_principal_repaid');
            });
        }
    }
};
