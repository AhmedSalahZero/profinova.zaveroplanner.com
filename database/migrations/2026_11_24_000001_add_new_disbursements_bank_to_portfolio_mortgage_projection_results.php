<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Portfolio Mortgage: what the bank lent with each purchase (the bank loan's opening balance), written by the page's
// Calculate. The cash flow read it from the rows as they are now (what was paid × the bank share), while the balance sheet
// carries the loan the last Calculate made, so a bank share changed and saved without Calculate put the balance sheet out.
// Same column and rule as Direct Factoring and Consumer Finance (2026_11_15_000001).
// NULL = calculated before this change (the statements keep the old rule until Calculate is pressed again).
return new class extends Migration
{
    private const TABLE = 'portfolio_mortgage_projection_results';

    public function up(): void
    {
        if (! Schema::hasColumn(self::TABLE, 'new_disbursements_bank')) {
            Schema::table(self::TABLE, function (Blueprint $t) {
                $t->decimal('new_disbursements_bank', 20, 4)->nullable()->after('new_disbursements');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn(self::TABLE, 'new_disbursements_bank')) {
            Schema::table(self::TABLE, function (Blueprint $t) {
                $t->dropColumn('new_disbursements_bank');
            });
        }
    }
};
