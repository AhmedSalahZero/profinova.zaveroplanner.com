<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('revenues_uploads', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id');
            $table->string('file_path');
            $table->string('original_filename');
            $table->date('period_from');
            $table->date('period_to');
            $table->string('date_format', 20)->default('DD/MM/YYYY');
            $table->enum('status', ['processing', 'done', 'failed'])->default('processing');
            $table->unsignedInteger('row_count')->default(0);
            $table->unsignedBigInteger('uploaded_by')->nullable();
            $table->timestamps();

            $table->foreign('company_id')->references('id')->on('companies')->onDelete('cascade');
            $table->foreign('uploaded_by')->references('id')->on('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('revenues_uploads');
    }
};