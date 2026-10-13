<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('companies', function (Blueprint $table) {
            $table->id();
            
            // Identity
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('logo')->nullable();
            $table->text('description')->nullable();
            
            // Parent/Subsidiary relationship
            $table->foreignId('parent_id')
                  ->nullable()
                  ->constrained('companies')
                  ->nullOnDelete();
            
            // NBFS Product Types (multi-select stored as JSON)
            $table->json('product_types')->nullable();
            // Values: leasing, direct_factoring, reverse_factoring,
            //         ijara_mortgage, portfolio_mortgage, micro_finance,
            //         consumer_finance, sukuk, securitization
            
            // Company Details
            $table->enum('legal_structure', [
                'S.A.E',           // Joint Stock Company
                'LLC',             // Limited Liability
                'Branch',          // Branch of foreign company
                'Holding',         // Holding Company
                'Other'
            ])->nullable();
            
            $table->date('established_date')->nullable();
            $table->string('registration_number')->nullable();
            $table->string('tax_id')->nullable();
            $table->string('address')->nullable();
            $table->string('city')->nullable();
            $table->string('country')->default('Egypt');
            $table->string('phone')->nullable();
            $table->string('email')->nullable();
            $table->string('website')->nullable();
            
            // Financial Settings
            $table->string('currency')->default('EGP');
            $table->enum('fiscal_year_start', [
                '01', '02', '03', '04', '05', '06',
                '07', '08', '09', '10', '11', '12'
            ])->default('01'); // Month number fiscal year starts
            
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('companies');
    }
};