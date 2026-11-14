<?php

namespace Tests\Feature\Security;

use PHPUnit\Framework\Attributes\Group;
use Tests\Feature\Security\Support\Finding;
use Tests\Feature\Security\Support\StaticSecurityTestCase;

// ══════════════════════════════════════════════════════════════════
//  FinVero NBFS — SECURITY AUDIT: configuration and hardening
//  Location: tests/Feature/Security/ConfigurationSecurityTest.php
//
//  Reads the configuration FILES (what a fresh install does), not your
//  machine's .env. What the live server's .env says is a deployment check:
//  see the checklist in tests/Feature/Security/README.md.
// ══════════════════════════════════════════════════════════════════
#[Group('security')]
class ConfigurationSecurityTest extends StaticSecurityTestCase
{
    private const DEVELOPER_ONLY_PACKAGES = [
        'barryvdh/laravel-debugbar', 'spatie/laravel-ignition', 'barryvdh/laravel-ide-helper',
        'beyondcode/laravel-query-detector', 'laravel/sail', 'nunomaduro/collision', 'laravel/telescope',
    ];

    public function test_debug_mode_is_off_unless_explicitly_switched_on(): void
    {
        $this->assertMatchesRegularExpression(
            '/[\'"]debug[\'"]\s*=>\s*\(bool\)\s*env\(\s*[\'"]APP_DEBUG[\'"]\s*,\s*false\s*\)/',
            $this->read('config/app.php'),
            Finding::message('SEC-CFG-DEBUG', 'HIGH', 'Debug mode is on by default', ["config/app.php: 'debug' must default to false"],
                'In debug mode every error page prints file paths, SQL and environment values to whoever triggers the error.',
                "Use 'debug' => (bool) env('APP_DEBUG', false), and make sure the live server's .env says APP_DEBUG=false.")
        );
    }

    public function test_session_cookie_is_protected(): void
    {
        $session = $this->read('config/session.php');

        $this->assertMatchesRegularExpression('/[\'"]http_only[\'"]\s*=>\s*env\([^,]+,\s*true\s*\)/', $session,
            Finding::message('SEC-CFG-COOKIE', 'MEDIUM', 'The session cookie can be read by page scripts', ['config/session.php http_only'],
                'A script injected into a page could steal the cookie and sign in as the user.', "Keep 'http_only' => env('SESSION_HTTP_ONLY', true)."));

        $this->assertMatchesRegularExpression('/[\'"]same_site[\'"]\s*=>\s*env\([^,]+,\s*[\'"](lax|strict)[\'"]\s*\)/', $session,
            Finding::message('SEC-CFG-SAMESITE', 'MEDIUM', 'The session cookie is sent with cross-site requests', ['config/session.php same_site'],
                'Another website could trigger actions in a signed-in user\'s account (CSRF).', "Use 'lax' or 'strict'."));
    }

    public function test_sessions_expire_in_a_reasonable_time(): void
    {
        preg_match('/[\'"]lifetime[\'"]\s*=>\s*\(int\)\s*env\(\s*[\'"]SESSION_LIFETIME[\'"]\s*,\s*(\d+)\s*\)/', $this->read('config/session.php'), $m);

        $this->assertNotEmpty($m, 'config/session.php lifetime changed shape; update this test.');
        $this->assertLessThanOrEqual(480, (int) $m[1], Finding::message(
            'SEC-CFG-LIFETIME', 'LOW', 'Sessions stay open for more than 8 hours of inactivity', ["config/session.php lifetime = {$m[1]}"],
            'A forgotten signed-in computer stays usable.', 'Use 120 minutes or less for a finance platform.'));
    }

    public function test_the_session_is_not_kept_in_a_plain_file_or_the_cookie(): void
    {
        $this->assertMatchesRegularExpression('/[\'"]driver[\'"]\s*=>\s*env\(\s*[\'"]SESSION_DRIVER[\'"]\s*,\s*[\'"](database|redis|file)[\'"]/', $this->read('config/session.php'));
    }

    public function test_passwords_are_hashed_with_a_slow_algorithm(): void
    {
        $env = $this->read('.env.example');

        $this->assertMatchesRegularExpression('/^BCRYPT_ROUNDS=(\d+)/m', $env);
        preg_match('/^BCRYPT_ROUNDS=(\d+)/m', $env, $m);
        $this->assertGreaterThan(9, (int) $m[1], Finding::message(
            'SEC-CFG-HASH', 'MEDIUM', 'Bcrypt cost is too low', [".env.example BCRYPT_ROUNDS={$m[1]}"],
            'Cheap hashing lets a stolen database be cracked quickly.', 'Use 12.'));
    }

    public function test_secret_files_are_kept_out_of_the_repository(): void
    {
        $ignore = $this->read('.gitignore');

        foreach (['.env', '/vendor', '/storage/*.key'] as $entry) {
            $this->assertMatchesRegularExpression('/^'.preg_quote($entry, '/').'\s*$/m', $ignore,
                Finding::message('SEC-CFG-GITIGNORE', 'HIGH', "{$entry} is not in .gitignore", ['.gitignore'],
                    'The .env file holds the database password and the application key.', "Add '{$entry}' to .gitignore."));
        }
    }

    public function test_no_real_secrets_in_env_example(): void
    {
        $env = $this->read('.env.example');

        $this->assertDoesNotMatchRegularExpression('/^APP_KEY=base64:/m', $env, 'APP_KEY in .env.example must be empty.');
        $this->assertDoesNotMatchRegularExpression('/^DB_PASSWORD=\S+/m', $env, 'DB_PASSWORD in .env.example must be empty or commented out.');
        $this->assertDoesNotMatchRegularExpression('/^MAIL_PASSWORD=(?!null\s*$)\S+/m', $env, 'MAIL_PASSWORD in .env.example must be empty.');
    }

    public function test_developer_only_packages_are_not_installed_for_production(): void
    {
        $composer = json_decode($this->read('composer.json'), true);
        $require = array_keys($composer['require'] ?? []);
        $found = array_values(array_intersect(self::DEVELOPER_ONLY_PACKAGES, $require));

        $this->assertSame([], $found, Finding::message(
            'SEC-CFG-DEVPKG', 'HIGH', 'Developer tools are in "require" (they are installed on the live server)', $found,
            'Debug bars and error pages expose code and data on a production site.', 'Move them to "require-dev".'));
    }

    public function test_the_security_headers_middleware_exists_and_is_registered(): void
    {
        $middleware = $this->read('app/Http/Middleware/SecurityHeaders.php');

        foreach (['X-Content-Type-Options', 'X-Frame-Options', 'Referrer-Policy', 'Strict-Transport-Security'] as $header) {
            $this->assertStringContainsString($header, $middleware,
                Finding::message('SEC-CFG-HEADERS', 'MEDIUM', "{$header} is not sent", ['app/Http/Middleware/SecurityHeaders.php'],
                    'Browser protections against click-jacking, content sniffing and downgrade attacks are off.', 'Add the header.'));
        }

        $this->assertStringContainsString('SecurityHeaders::class', $this->read('bootstrap/app.php'),
            Finding::message('SEC-CFG-HEADERS', 'MEDIUM', 'SecurityHeaders is not registered', ['bootstrap/app.php'],
                'The middleware exists but never runs.', 'Add it to $middleware->web(append: [...]).'));
    }

    public function test_csrf_protection_is_not_switched_off(): void
    {
        $evidence = [];
        foreach (['bootstrap/app.php', 'app/Http/Middleware'] as $path) {
            $files = is_dir($this->root.'/'.$path) ? $this->scan->files($path, 'php') : [$this->root.'/'.$path];
            foreach ($files as $file) {
                if (preg_match('/validateCsrfTokens\s*\(\s*except|VerifyCsrfToken|withoutMiddleware[^;]*Csrf/i', (string) file_get_contents($file))) {
                    $evidence[] = $this->scan->relative($file);
                }
            }
        }
        $routes = $this->read('routes/web.php').$this->read('routes/auth.php');
        if (preg_match('/withoutMiddleware[^;]*(Csrf|VerifyCsrfToken)/i', $routes)) {
            $evidence[] = 'routes: withoutMiddleware(Csrf)';
        }

        $this->assertSame([], $evidence, Finding::message(
            'SEC-CFG-CSRF', 'HIGH', 'Cross-site request protection is relaxed', $evidence,
            'Another website could make a signed-in user\'s browser save or delete data.', 'Remove the exception.'));
    }

    public function test_the_application_key_is_not_in_the_code(): void
    {
        $this->assertDoesNotMatchRegularExpression('/base64:[A-Za-z0-9+\/]{40,}={0,2}/', $this->read('config/app.php'));
    }
}
