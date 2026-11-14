<?php

namespace Tests\Feature\Security;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Tests\Concerns\BuildsCompany;
use Tests\Feature\Security\Support\AttacksFinVero;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  FinVero NBFS — SECURITY ATTACK: what a visitor types or uploads
//  Location: tests/Feature/Security/InputHandlingSecurityTest.php
//
//  SQL injection through the report builders, script planted in a note,
//  disguised file uploads, security headers on real responses.
// ══════════════════════════════════════════════════════════════════
#[Group('security')]
class InputHandlingSecurityTest extends TestCase
{
    use AttacksFinVero;
    use BuildsCompany;

    public static function injectionStrings(): array
    {
        return [
            'quote or 1=1'     => ["x' OR '1'='1"],
            'comment'          => ['loan_amount; --'],
            'drop table'       => ['x; DROP TABLE users; --'],
            'union select'     => ['x UNION SELECT password FROM users'],
            'sleep'            => ["x' AND SLEEP(5) -- "],
            'backtick'         => ['`id`'],
            'parenthesis'      => ['SUM(1)); DELETE FROM users; --'],
        ];
    }

    /* ── SQL injection ────────────────────────────────────────────── */

    #[DataProvider('injectionStrings')]
    public function test_sales_report_refuses_an_injected_column_or_metric_name(string $payload): void
    {
        $company = $this->makeCompany();
        $user = $this->makeUser('analyst', $company);
        $usersBefore = DB::table('users')->count();

        foreach (['dimension1', 'dimension2', 'metric'] as $field) {
            $response = $this->fire($user, 'POST', "/companies/{$company->id}/sales/reports", [
                'report_type' => 'single_dimension', 'date_from' => '2026-01-01', 'date_to' => '2026-12-31',
                'dimension1' => 'branch', 'metric' => 'loan_amount', $field => $payload,
            ]);

            $this->assertSame(422, $response->getStatusCode(), "{$field} = {$payload} was not refused (HTTP {$response->getStatusCode()})");
        }

        $this->assertSame($usersBefore, DB::table('users')->count());
        $this->assertTrue(\Illuminate\Support\Facades\Schema::hasTable('users'));
    }

    #[DataProvider('injectionStrings')]
    public function test_revenues_report_refuses_an_injected_name(string $payload): void
    {
        $company = $this->makeCompany();
        $user = $this->makeUser('analyst', $company);

        $response = $this->fire($user, 'POST', "/companies/{$company->id}/revenues/reports", [
            'report_type' => 'single_dimension', 'date_from' => '2026-01-01', 'date_to' => '2026-12-31',
            'dimension1' => $payload, 'dimension2' => $payload, 'metric' => $payload,
        ]);

        $this->assertContains($response->getStatusCode(), [422, 400], "Injected name not refused (HTTP {$response->getStatusCode()})");
        $this->assertTrue(\Illuminate\Support\Facades\Schema::hasTable('users'));
    }

    public function test_dashboard_filters_with_injection_text_never_reach_the_database_as_sql(): void
    {
        $company = $this->makeCompany();
        $user = $this->makeUser('analyst', $company);

        foreach (['sales/data', 'revenues/data', 'expenses/dashboard-data'] as $page) {
            $response = $this->fire($user, 'GET', "/companies/{$company->id}/{$page}", [
                'date_from' => "2026-01-01' OR '1'='1", 'date_to' => '2026-12-31; DROP TABLE users', 'group_by' => 'x; --',
            ]);

            $this->assertNotSame(500, $response->getStatusCode(), "{$page} crashed on injection text");
        }

        $this->assertTrue(\Illuminate\Support\Facades\Schema::hasTable('users'));
    }

    /* ── stored XSS ───────────────────────────────────────────────── */

    public function test_a_script_planted_in_a_sales_or_revenues_note_is_cleaned_before_it_is_stored(): void
    {
        $company = $this->makeCompany();
        $user = $this->makeUser('analyst', $company);
        $evil = '<p onclick="steal()">Hello</p><script>alert(1)</script><img src=x onerror=alert(2)><a href="javascript:alert(3)">link</a><b>kept</b>';

        foreach (['sales' => 'sales_dashboard_notes', 'revenues' => 'revenues_dashboard_notes'] as $prefix => $table) {
            $this->fire($user, 'POST', "/companies/{$company->id}/{$prefix}/notes", [
                'date_from' => '2026-01-01', 'date_to' => '2026-12-31', 'note' => $evil,
            ])->assertSuccessful();

            $stored = (string) DB::table($table)->where('company_id', $company->id)->value('note');

            foreach (['<script', 'onerror', 'onclick', 'javascript:', 'alert('] as $bad) {
                $this->assertStringNotContainsString($bad, strtolower($stored), "{$table} kept '{$bad}': {$stored}");
            }
            $this->assertStringContainsString('<b>kept</b>', $stored, "{$table}: normal formatting was lost");
            $this->assertStringContainsString('Hello', $stored);
        }
    }

    public function test_editing_a_note_cleans_it_too(): void
    {
        $company = $this->makeCompany();
        $user = $this->makeUser('analyst', $company);
        $id = DB::table('sales_dashboard_notes')->insertGetId([
            'company_id' => $company->id, 'date_from' => '2026-01-01', 'date_to' => '2026-12-31',
            'note' => 'first', 'created_by' => $user->id, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->fire($user, 'PUT', "/companies/{$company->id}/sales/notes/{$id}", ['note' => '<img src=x onerror=alert(1)>edited'])->assertSuccessful();

        $stored = strtolower((string) DB::table('sales_dashboard_notes')->where('id', $id)->value('note'));
        $this->assertStringNotContainsString('onerror', $stored);
        $this->assertStringContainsString('edited', $stored);
    }

    public function test_an_enormous_note_is_refused(): void
    {
        $company = $this->makeCompany();
        $user = $this->makeUser('analyst', $company);

        $this->fire($user, 'POST', "/companies/{$company->id}/sales/notes", [
            'date_from' => '2026-01-01', 'date_to' => '2026-12-31', 'note' => str_repeat('A', 60000),
        ])->assertStatus(422);
    }

    /* ── uploads ──────────────────────────────────────────────────── */

    public static function disguisedFiles(): array
    {
        return [
            'php script'        => ['shell.php', 'text/x-php'],
            'html page'         => ['page.html', 'text/html'],
            'svg with script'   => ['logo.svg', 'image/svg+xml'],
            'windows program'   => ['setup.exe', 'application/octet-stream'],
        ];
    }

    #[DataProvider('disguisedFiles')]
    public function test_spreadsheet_uploads_refuse_anything_that_is_not_a_spreadsheet(string $name, string $mime): void
    {
        Storage::fake('local');
        $company = $this->makeCompany();
        $user = $this->makeUser('analyst', $company);
        $body = '<?php system($_GET["c"]); ?>';

        foreach (['sales/upload', 'revenues/upload', 'expenses/upload'] as $page) {
            $file = UploadedFile::fake()->createWithContent($name, $body);
            $response = $this->actingAs($user)->post("/companies/{$company->id}/{$page}", [
                'file' => $file, 'period_from' => '2026-01-01', 'period_to' => '2026-12-31', 'date_format' => 'YYYY-MM-DD',
            ], ['Accept' => 'application/json']);

            $this->assertSame(422, $response->getStatusCode(), "{$page} accepted {$name} (HTTP {$response->getStatusCode()})");
        }

        $this->assertSame([], Storage::disk('local')->allFiles(), 'A refused file was still stored.');
    }

    public function test_a_viewer_can_not_upload_at_all(): void
    {
        Storage::fake('local');
        $company = $this->makeCompany();
        $viewer = $this->makeUser('viewer', $company);

        $response = $this->actingAs($viewer)->post("/companies/{$company->id}/sales/upload", [
            'file' => UploadedFile::fake()->create('sales.xlsx', 10),
        ], ['Accept' => 'application/json']);

        $this->assertSame(403, $response->getStatusCode());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_an_oversize_upload_is_refused(): void
    {
        Storage::fake('local');
        $company = $this->makeCompany();
        $user = $this->makeUser('analyst', $company);

        $response = $this->actingAs($user)->post("/companies/{$company->id}/expenses/upload", [
            'file' => UploadedFile::fake()->create('big.xlsx', 60000),
            'period_from' => '2026-01-01', 'period_to' => '2026-12-31', 'date_format' => 'YYYY-MM-DD',
        ], ['Accept' => 'application/json']);

        $this->assertSame(422, $response->getStatusCode());
    }

    /* ── headers on a real response ───────────────────────────────── */

    public function test_every_page_carries_the_browser_protection_headers(): void
    {
        $company = $this->makeCompany();
        $user = $this->makeUser('analyst', $company);

        foreach (['/dashboard', "/companies/{$company->id}/financial-studies", '/login'] as $address) {
            $response = $user ? $this->actingAs($user)->get($address) : $this->get($address);

            $response->assertHeader('X-Content-Type-Options', 'nosniff');
            $response->assertHeader('X-Frame-Options', 'SAMEORIGIN');
            $response->assertHeader('Referrer-Policy');
            $response->assertHeader('Permissions-Policy');
        }
    }

    public function test_https_responses_tell_the_browser_to_insist_on_https(): void
    {
        $response = $this->get('https://localhost/login');

        $response->assertHeader('Strict-Transport-Security');
    }
}
