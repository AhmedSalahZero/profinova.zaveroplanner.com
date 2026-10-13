<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('revenues_data', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id');
            $table->unsignedBigInteger('upload_id');

            // ── Dimension fields ────────────────────────────────────────────
            $table->date('date')->nullable();
            $table->string('revenue_stream', 255)->nullable();
            $table->string('product_category', 255)->nullable();
            $table->string('product_sub_category', 255)->nullable();
            $table->string('product', 255)->nullable();
            $table->string('lending_tenor', 100)->nullable();
            $table->string('installment_interval', 100)->nullable();
            $table->string('customer_name', 255)->nullable();
            $table->string('business_sector', 255)->nullable();

            // ── Metric fields ───────────────────────────────────────────────
            $table->decimal('interest_revenues_amount', 18, 4)->nullable();
            $table->decimal('admin_fees_revenues_amount', 18, 4)->nullable();
            $table->decimal('corridor_change_amount', 18, 4)->nullable();
            $table->decimal('other_revenues_amount', 18, 4)->nullable();

            $table->timestamps();

            $table->index(['company_id', 'date']);
            $table->index(['company_id', 'upload_id']);
            $table->foreign('company_id')->references('id')->on('companies')->onDelete('cascade');
            $table->foreign('upload_id')->references('id')->on('revenues_uploads')->onDelete('cascade');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('revenues_data');
    }
};