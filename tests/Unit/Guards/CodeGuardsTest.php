<?php

namespace Tests\Unit\Guards;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

// ══════════════════════════════════════════════════════════════════
//  FinVero NBFS — Code guards
//  Location: tests/Unit/Guards/CodeGuardsTest.php
//
//  Small checks that read the project files (no database needed) and
//  fail loudly if a mistake we already fixed once comes back:
//   1. The three results screens must show the same Profit Distribution rows.
//   2. No Excel colour line may chain a style call after setRGB()
//      (this crashed the Financial Statements template download).
//   3. Securitization must subtract the cohort's accrued REVENUE from
//      accrued revenue (not the accrued expense key by mistake).
//   4. The Securitization page controller stays thin: all the maths lives in
//      SecuritizationCalculator (the old unused copy was removed).
//   5. The Profitability "manual-input" route stays wired to its controller.
// ══════════════════════════════════════════════════════════════════
class CodeGuardsTest extends TestCase
{
    private function read(string $relative): string
    {
        $path = dirname(__DIR__, 3) . '/' . $relative;
        $this->assertFileExists($path, "Expected file {$relative} was not found");

        return (string) file_get_contents($path);
    }

    /** @return array<string, array{0: string}> */
    public static function resultsScreens(): array
    {
        return [
            'Financial Results page' => ['resources/js/Pages/FinancialStudies/FinancialResults.vue'],
            'Enter Actuals page'     => ['resources/js/Pages/FinancialStudies/EnterActuals.vue'],
            'Variance page'          => ['resources/js/Pages/FinancialStudies/VariancePage.vue'],
        ];
    }

    #[DataProvider('resultsScreens')]
    public function test_every_results_screen_shows_the_four_profit_distribution_payables(string $file): void
    {
        $source = $this->read($file);

        foreach ([
            'bs_employee_profit_share_payable',
            'bs_shareholders_first_div_payable',
            'bs_board_profit_share_payable',
            'bs_shareholders_div_payable',
        ] as $key) {
            $this->assertStringContainsString("'{$key}'", $source, "{$file} is missing the balance sheet row {$key}");
        }
    }

    #[DataProvider('resultsScreens')]
    public function test_every_results_screen_shows_the_four_profit_distribution_payments(string $file): void
    {
        $source = $this->read($file);

        foreach ([
            'cf_employee_profit_share_paid',
            'cf_shareholders_first_div_paid',
            'cf_board_profit_share_paid',
            'cf_shareholders_div_paid',
        ] as $key) {
            $this->assertStringContainsString("'{$key}'", $source, "{$file} is missing the cash flow row {$key}");
        }
    }

    public function test_the_balance_sheet_builder_produces_the_keys_the_screens_show(): void
    {
        $builder = $this->read('app/Services/FinancialResults/BalanceSheetBuilder.php');
        $cash    = $this->read('app/Services/FinancialResults/CashFlowBuilder.php');

        foreach (['bs_employee_profit_share_payable', 'bs_shareholders_first_div_payable',
                  'bs_board_profit_share_payable', 'bs_shareholders_div_payable'] as $key) {
            $this->assertStringContainsString($key, $builder, "BalanceSheetBuilder no longer writes {$key}");
        }
        foreach (['cf_employee_profit_share_paid', 'cf_shareholders_first_div_paid',
                  'cf_board_profit_share_paid', 'cf_shareholders_div_paid'] as $key) {
            $this->assertStringContainsString($key, $cash, "CashFlowBuilder no longer writes {$key}");
        }
    }

    public function test_no_excel_colour_line_chains_another_style_after_set_rgb(): void
    {
        $offenders = [];
        $iterator  = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator(dirname(__DIR__, 3) . '/app', \FilesystemIterator::SKIP_DOTS)
        );

        foreach ($iterator as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }
            // A colour object only has setRGB / setARGB. Anything chained after it
            // (setBold, setItalic ...) belongs to the Font object and crashes.
            if (preg_match('/->getColor\(\)->setA?RGB\([^)]*\)->set(?!A?RGB)\w+/', (string) file_get_contents($file->getPathname()))) {
                $offenders[] = str_replace('\\', '/', substr($file->getPathname(), strlen(dirname(__DIR__, 3)) + 1));
            }
        }

        $this->assertSame([], $offenders, 'These files chain a Font style after setRGB(): ' . implode(', ', $offenders));
    }

    public function test_securitization_removes_accrued_revenue_using_the_accrued_revenue_key(): void
    {
        $source = $this->read('app/Services/FinancialResults/FinancialResultsAggregator.php');

        $this->assertSame(1, preg_match(
            '/\$m\[\$ym\]\[\'bs_accrued_revenue\'\]\s*=\s*max\(0\.0,(.*?);/s',
            $source,
            $match
        ), 'The accrued revenue subtraction block was not found in FinancialResultsAggregator');

        $this->assertStringContainsString("\$cohortData[\$ym]['bs_accrued_revenue']", $match[1]);
        $this->assertStringNotContainsString("bs_accrued_expense", $match[1]);
    }

    public function test_the_securitization_page_controller_does_no_maths_of_its_own(): void
    {
        $source = $this->read('app/Http/Controllers/SecuritizationController.php');

        // The calculation belongs to the shared service only.
        $this->assertStringNotContainsString('LoanEngine', $source, 'Loan maths must not return to SecuritizationController');
        $this->assertStringNotContainsString('calculateOneConfig', $source, 'The old duplicate engine must not come back');
        $this->assertStringContainsString('SecuritizationCalculator::recalculateForStudy', $source);
    }

    public function test_the_securitization_service_still_owns_the_calculation(): void
    {
        $service = $this->read('app/Services/SecuritizationCalculator.php');

        $this->assertStringContainsString('function recalculateForStudy', $service);
        $this->assertStringContainsString('function calculateOneConfig', $service);
    }

    public function test_the_profitability_manual_input_route_is_wired(): void
    {
        $routes     = $this->read('routes/web.php');
        $controller = $this->read('app/Http/Controllers/ProfitabilityController.php');

        $line = '';
        foreach (preg_split('/\R/', $routes) as $candidate) {
            if (str_contains($candidate, "'/manual-input'")) {
                $line = $candidate;
                break;
            }
        }

        $this->assertNotSame('', $line, 'The manual-input route line is missing from routes/web.php');
        $this->assertStringContainsString('Route::post', $line);
        $this->assertStringContainsString('ProfitabilityController::class', $line);
        $this->assertStringContainsString("'saveManualInput'", $line);
        $this->assertStringContainsString("->name('manual-input')", $line);
        $this->assertStringContainsString('function saveManualInput', $controller);
    }

    // 6. Round 3 (the user's decision, as Vero): a study ends in December of its last year. Its months are counted in one
    //    place, App\Support\StudyPeriod (and studyCalendar.js on the pages); a page or a calculation that counts
    //    duration_years × 12 again would cut a study that does not start in January short (a July study of 1 year has
    //    18 months, not 12). Dead code is left out: StudyResultsEngine.js (nothing imports it) and SalesProjection.vue
    //    (never rendered).
    public function test_nothing_counts_a_study_as_years_times_twelve_months_any_more(): void
    {
        $root = dirname(__DIR__, 3);
        $found = [];
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root.'/app', \FilesystemIterator::SKIP_DOTS));
        $paths = [];
        foreach ($files as $file) {
            $paths[] = $file->getPathname();
        }
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root.'/resources/js/Pages', \FilesystemIterator::SKIP_DOTS)) as $file) {
            $paths[] = $file->getPathname();
        }
        foreach ($paths as $path) {
            if (! preg_match('/\.(php|vue|js)$/', $path) || str_ends_with($path, 'SalesProjection.vue') || str_ends_with($path, 'StudyPeriod.php')) {
                continue;
            }
            foreach (file($path) as $n => $line) {
                if (preg_match('/^\s*(\/\/|\*|#)/', $line)) {
                    continue;
                }
                if (preg_match('/duration_?[yY](ea)?rs?\b[^;\n]{0,30}\*\s*12\b|\b12\s*\*\s*[^;\n]{0,20}duration_?[yY](ea)?rs?\b|\$duration(Yrs|Years)\s*\*\s*12\b/', $line)) {
                    $found[] = substr($path, strlen($root) + 1).':'.($n + 1);
                }
            }
        }

        $this->assertSame([], $found, 'Count the months with App\Support\StudyPeriod (or studyTotalMonths on a page)');
    }
}
