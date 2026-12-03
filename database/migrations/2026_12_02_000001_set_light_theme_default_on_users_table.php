<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Light is now the default theme of the app.
     *
     * - New users get 'light' instead of 'dark'.
     * - Every existing account still holds the old column default ('dark'); nothing ever saved a real
     *   choice in this column, so it is reset to 'light' to match.
     * - A user who picked dark with the sun/moon button keeps it: that choice lives in the browser
     *   (fv_theme), and this migration does not touch it.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('theme')->default('light')->change();
        });

        DB::table('users')->where('theme', 'dark')->update(['theme' => 'light']);
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('theme')->default('dark')->change();
        });
    }
};
