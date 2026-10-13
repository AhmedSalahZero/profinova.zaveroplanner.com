<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // ── 1. LEASING PRODUCTS ───────────────────────────────────────────────
        Schema::create('leasing_products', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('name');           // e.g. "Real Estate"
            $table->boolean('is_default')->default(false); // FRA predefined
            $table->boolean('is_active')->default(true);
            $table->integer('sort_order')->default(0);
            $table->timestamps();
        });

        // ── 2. CONSUMER FINANCE PRODUCTS ─────────────────────────────────────
        Schema::create('consumer_finance_products', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->boolean('is_default')->default(false);
            $table->boolean('is_active')->default(true);
            $table->integer('sort_order')->default(0);
            $table->timestamps();
        });

        // ── 3. MICROFINANCE PRODUCTS ──────────────────────────────────────────
        Schema::create('microfinance_products', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->boolean('is_default')->default(false);
            $table->boolean('is_active')->default(true);
            $table->integer('sort_order')->default(0);
            $table->timestamps();
        });

        // ── 4. MANPOWER DEPARTMENTS (HQ) ─────────────────────────────────────
        Schema::create('manpower_departments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('department_name');
            // Cost center: cost_of_service | opex | sales_marketing | admin_general
            $table->string('cost_center');
            $table->integer('sort_order')->default(0);
            $table->timestamps();
        });

        // ── 5. MANPOWER TITLES (under a department) ──────────────────────────
        Schema::create('manpower_titles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('manpower_department_id')->nullable()->constrained('manpower_departments')->nullOnDelete();
            // null department_id = Branch Title
            $table->string('title_name');
            $table->string('cost_center');    // inherited from dept or set for branch
            $table->boolean('is_branch_title')->default(false);
            $table->integer('sort_order')->default(0);
            $table->timestamps();
        });

        // ── 6. EXPENSE CATEGORIES ─────────────────────────────────────────────
        Schema::create('expense_categories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('category_name');
            $table->string('cost_center');   // cost_of_service | opex | sales_marketing | admin_general
            $table->integer('sort_order')->default(0);
            $table->timestamps();
        });

        // ── 7. EXPENSE ITEMS (under a category) ──────────────────────────────
        Schema::create('expense_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('expense_category_id')->constrained()->cascadeOnDelete();
            $table->string('item_name');
            $table->string('coa_code')->nullable();  // Chart of Account code
            $table->boolean('is_active')->default(true);
            $table->integer('sort_order')->default(0);
            $table->timestamps();
        });

        // ── 8. FIXED ASSETS SETTINGS ──────────────────────────────────────────
        // asset_type: general | employee | branch
        Schema::create('fixed_asset_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('asset_name');
            $table->string('asset_type')->default('general'); // general | employee | branch
            $table->boolean('is_active')->default(true);
            $table->integer('sort_order')->default(0);
            $table->timestamps();
        });

        // ── 9. BRANCHES ───────────────────────────────────────────────────────
        Schema::create('company_branches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('branch_name');
            $table->string('location')->nullable();
            $table->string('category')->default('A');   // A, B, C, D...
            $table->boolean('is_active')->default(true);
            $table->integer('sort_order')->default(0);
            $table->timestamps();
        });

        // ── 10. BRANCH CATEGORY HISTORY (dated changes) ───────────────────────
        Schema::create('branch_category_history', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_branch_id')->constrained()->cascadeOnDelete();
            $table->string('category');
            $table->date('effective_from');
            $table->string('changed_by')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('branch_category_history');
        Schema::dropIfExists('company_branches');
        Schema::dropIfExists('fixed_asset_settings');
        Schema::dropIfExists('expense_items');
        Schema::dropIfExists('expense_categories');
        Schema::dropIfExists('manpower_titles');
        Schema::dropIfExists('manpower_departments');
        Schema::dropIfExists('microfinance_products');
        Schema::dropIfExists('consumer_finance_products');
        Schema::dropIfExists('leasing_products');
    }
};