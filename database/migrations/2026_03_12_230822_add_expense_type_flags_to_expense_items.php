<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('expense_items', function (Blueprint $table) {
            $table->boolean('is_employee_expense')->default(false)->after('coa_code');
            $table->boolean('is_branch_expense')->default(false)->after('is_employee_expense');
        });
    }

    public function down(): void
    {
        Schema::table('expense_items', function (Blueprint $table) {
            $table->dropColumn(['is_employee_expense', 'is_branch_expense']);
        });
    }
};