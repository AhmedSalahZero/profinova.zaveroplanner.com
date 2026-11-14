<?php

namespace App\Providers;

use Illuminate\Support\Facades\Vite;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Vite::prefetch(concurrency: 3);

        // Excel files: text that starts with = + - @ is written as text, never run as a formula.
        if (class_exists(\PhpOffice\PhpSpreadsheet\Cell\Cell::class) && method_exists(\PhpOffice\PhpSpreadsheet\Cell\Cell::class, 'setValueBinder')) {
            \PhpOffice\PhpSpreadsheet\Cell\Cell::setValueBinder(new \App\Support\SafeSpreadsheetBinder());
        }
    }
}
