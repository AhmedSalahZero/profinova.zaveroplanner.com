<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
  public function up(): void
{
    if (!Schema::hasTable('microfinance_branch_planning_statuses')) {
        Schema::create('microfinance_branch_planning_statuses', function (Blueprint $table) {
            // ... leave everything inside exactly as it is ...
        });
    }
}
};