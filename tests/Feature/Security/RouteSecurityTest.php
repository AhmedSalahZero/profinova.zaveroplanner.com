<?php

namespace Tests\Feature\Security;

use Illuminate\Routing\Route as LaravelRoute;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\Group;
use Tests\Feature\Security\Support\Finding;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  FinVero NBFS — SECURITY AUDIT: the map of every URL
//  Location: tests/Feature/Security/RouteSecurityTest.php
//
//  Lists every address the application answers to and asks, for each:
//  who can reach it, can it change data on a plain link click, and is the
//  company number protected? Makes NO web requests.
// ══════════════════════════════════════════════════════════════════
#[Group('security')]
class RouteSecurityTest extends TestCase
{
    /** Addresses a signed-out visitor may open: the login family and the welcome page. */
    private const OPEN_URIS = [
        '/', 'login', 'forgot-password', 'reset-password/{token}', 'reset-password', 'up',
    ];

    /** Words that mean "this changes or destroys data". */
    private const DESTRUCTIVE = '/(?<![a-z])(delete|destroy|remove|truncate|wipe|purge|reset|calculate|save|store|toggle|set-active)(?![a-z])/i';

    /** GET routes with a destructive-sounding word that were reviewed: name => why. */
    private const REVIEWED_GET = [
        'password.reset' => 'sign-in page where a person chooses a new password; protected by a one-time token',
    ];

    public function test_every_route_requires_a_signed_in_user_except_the_login_family(): void
    {
        $open = [];

        foreach ($this->all() as $route) {
            if (in_array(ltrim($route->uri(), '/') ?: '/', self::OPEN_URIS, true)) {
                continue;
            }
            if (! $this->requiresLogin($route)) {
                $open[] = $this->describe($route);
            }
        }

        $this->assertSame([], $open, Finding::message(
            'SEC-AUTH', 'CRITICAL', 'Routes that can be used without signing in', $open,
            'A stranger on the internet can call them directly.',
            "Put each inside Route::middleware(['auth', ...])->group(...)."
        ));
    }

    public function test_every_page_that_holds_data_needs_a_verified_email_and_an_active_subscription(): void
    {
        $weak = [];

        foreach ($this->all() as $route) {
            $uri = ltrim($route->uri(), '/');
            if (! str_starts_with($uri, 'companies') && ! str_starts_with($uri, 'users') && ! in_array($uri, ['dashboard'], true)) {
                continue;
            }
            $mw = $this->middlewareOf($route);
            foreach (['verified', 'subscription.active'] as $needed) {
                if (! in_array($needed, $mw, true)) {
                    $weak[] = $this->describe($route)."  missing {$needed}";
                }
            }
        }

        $this->assertSame([], $weak, Finding::message(
            'SEC-VERIFIED', 'HIGH', 'Data pages that skip email verification or the subscription check', $weak,
            'A self-registered account that never confirmed its email, or a company whose subscription ended, could still open the page.',
            "Keep the routes inside Route::middleware(['auth', 'verified', 'subscription.active'])."
        ));
    }

    public function test_every_address_holding_a_company_number_is_checked_for_membership(): void
    {
        $weak = [];

        foreach ($this->all() as $route) {
            if (! in_array('company', $route->parameterNames(), true)) {
                continue;
            }
            $mw = $this->middlewareOf($route);
            $isSuperAdminOnly = in_array('super.admin', $mw, true);
            if (! in_array('company.access', $mw, true) && ! $isSuperAdminOnly) {
                $weak[] = $this->describe($route);
            }
        }

        $this->assertSame([], $weak, Finding::message(
            'SEC-TENANT', 'CRITICAL', 'A {company} address that nothing checks (any user could open any company)', $weak,
            'Changing the number in the address would show another customer\'s data.',
            "Add 'company.access' (or 'super.admin' for platform-owner pages)."
        ));
    }

    public function test_every_company_address_applies_the_role_and_module_rules(): void
    {
        $weak = [];

        foreach ($this->all() as $route) {
            if (! in_array('company', $route->parameterNames(), true) || in_array('super.admin', $this->middlewareOf($route), true)) {
                continue;
            }
            $mw = $this->middlewareOf($route);
            foreach (['role.permissions', 'module.enabled'] as $needed) {
                if (! in_array($needed, $mw, true)) {
                    $weak[] = $this->describe($route)."  missing {$needed}";
                }
            }
        }

        // The company page itself (GET /companies/{company}) is a read-only profile and is allowed to skip both.
        $weak = array_values(array_filter($weak, fn ($w) => ! str_contains($w, '[companies.show]')));

        $this->assertSame([], $weak, Finding::message(
            'SEC-ROLE', 'HIGH', 'Company routes outside the role / module rules', $weak,
            'A viewer could save or delete, or a company could use a module it did not buy.',
            "Keep the route inside the companies/{company} group that carries role.permissions and module.enabled."
        ));
    }

    public function test_pages_opened_by_a_plain_link_never_change_or_delete_data(): void
    {
        $risky = [];

        foreach ($this->all() as $route) {
            if (! in_array('GET', $route->methods(), true)) {
                continue;
            }
            $name = (string) $route->getName();
            if (isset(self::REVIEWED_GET[$name])) {
                continue;
            }
            $action = $route->getActionMethod();
            if (preg_match(self::DESTRUCTIVE, $route->uri().' '.$action)) {
                $risky[] = $this->describe($route)."  -> {$action}";
            }
        }

        $this->assertSame([], $risky, Finding::message(
            'SEC-GET', 'HIGH', 'A GET route whose name says it changes or deletes data', $risky,
            'A link or an <img src> on any website could trigger it in a signed-in user\'s browser (a GET is not protected by the CSRF token).',
            'Make it POST / PUT / DELETE, or add it to REVIEWED_GET with the reason once reviewed.'
        ));
    }

    public function test_every_module_prefix_the_gate_knows_matches_a_real_route(): void
    {
        $gate = (string) file_get_contents(base_path('app/Http/Middleware/EnsureModuleEnabled.php'));
        preg_match_all("/'((?:company\.|loan-engine|discount-calculator|product-mix)[a-z\-\.]*)'\s*=>/", $gate, $m);

        $names = array_map(fn ($r) => (string) $r->getName(), $this->all());
        $dead = [];
        foreach ($m[1] as $prefix) {
            if (! collect($names)->contains(fn ($n) => str_starts_with($n, $prefix))) {
                $dead[] = $prefix;
            }
        }

        $this->assertNotEmpty($m[1], 'EnsureModuleEnabled changed shape; update this test.');
        $this->assertSame([], $dead, Finding::message(
            'SEC-MODULE', 'MEDIUM', 'The module gate lists a route prefix that no longer exists (the module is then not gated)', $dead,
            'A renamed route silently escapes the "Platform Features" switch.', 'Update MODULE_OF_ROUTE.'
        ));
    }

    public function test_company_route_names_belong_to_a_gated_module_or_a_reviewed_open_area(): void
    {
        $gate = (string) file_get_contents(base_path('app/Http/Middleware/EnsureModuleEnabled.php'));
        preg_match_all("/'((?:company\.)[a-z\-\.]*)'\s*=>/", $gate, $m);
        $gated = $m[1];

        // Areas every company may use whatever its switches say (reviewed).
        $alwaysOn = ['company.settings.', 'company.show'];
        $loose = [];

        foreach ($this->all() as $route) {
            $name = (string) $route->getName();
            if (! str_starts_with($name, 'company.')) {
                continue;
            }
            $ok = collect(array_merge($gated, $alwaysOn))->contains(fn ($p) => str_starts_with($name, $p));
            if (! $ok) {
                $loose[] = $this->describe($route);
            }
        }

        $this->assertSame([], $loose, Finding::message(
            'SEC-MODULE-GAP', 'MEDIUM', 'Company routes that no module switch controls', $loose,
            'A company that has this feature switched off could still open it by typing the address.',
            'Add the route-name prefix to MODULE_OF_ROUTE (or to alwaysOn here, if it should always be available).'
        ));
    }

    public function test_there_is_no_public_sign_up(): void
    {
        // FinVero is not open to the public: the super admin creates companies and company admins,
        // and company admins create their own users. A sign-up route would let a stranger make an account.
        $this->assertFalse(Route::has('register'), Finding::message(
            'SEC-SIGNUP', 'MEDIUM', 'A public registration route exists', ['route: register'],
            'Anyone on the internet could create an account on a private platform.', 'Remove the register routes from routes/auth.php.'
        ));

        foreach ($this->all() as $route) {
            $this->assertStringNotContainsString('register', $route->uri(), 'Unexpected sign-up address: /'.$route->uri());
        }
    }

    /* ── helpers ──────────────────────────────────────────────────── */

    /** @return list<LaravelRoute> */
    private function all(): array
    {
        return collect(Route::getRoutes()->getRoutes())
            ->filter(function (LaravelRoute $r) {
                $uses = $r->getAction('uses');
                if ($uses instanceof \Closure) {
                    $file = (new \ReflectionFunction($uses))->getFileName();

                    return $file && str_starts_with(str_replace('\\', '/', $file), str_replace('\\', '/', base_path('routes')));
                }
                $class = $r->getControllerClass();

                return $class && str_starts_with($class, 'App\\');
            })->values()->all();
    }

    /** @return list<string> */
    private function middlewareOf(LaravelRoute $route): array
    {
        return array_values(array_filter($route->gatherMiddleware(), 'is_string'));
    }

    private function requiresLogin(LaravelRoute $route): bool
    {
        foreach ($this->middlewareOf($route) as $mw) {
            if ($mw === 'auth' || str_starts_with($mw, 'auth:') || str_ends_with($mw, '\\Authenticate')) {
                return true;
            }
        }

        return false;
    }

    private function describe(LaravelRoute $route): string
    {
        return implode('|', array_diff($route->methods(), ['HEAD'])).' /'.ltrim($route->uri(), '/').'  ['.($route->getName() ?: 'unnamed').']';
    }
}
