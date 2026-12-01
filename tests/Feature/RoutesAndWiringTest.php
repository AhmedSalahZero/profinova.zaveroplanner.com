<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  FinVero NBFS — Routes and wiring
//  Location: tests/Feature/RoutesAndWiringTest.php
//  Every web address in routes/web.php must point to a real controller
//  method, and the route names the project rules rely on must exist.
// ══════════════════════════════════════════════════════════════════
class RoutesAndWiringTest extends TestCase
{
    private function names(): array
    {
        return collect(Route::getRoutes()->getRoutes())->map->getName()->filter()->values()->all();
    }

    public function test_every_route_points_to_a_real_controller_method(): void
    {
        $broken = [];
        foreach (Route::getRoutes()->getRoutes() as $route) {
            $action = $route->getActionName();
            if ($action === 'Closure' || ! str_starts_with($action, 'App\\Http\\Controllers\\')) {
                continue;
            }
            [$class, $method] = array_pad(explode('@', $action), 2, '__invoke');
            if (! class_exists($class) || ! method_exists($class, $method)) {
                $broken[] = $route->uri() . ' → ' . $action;
            }
        }

        $this->assertSame([], $broken, "Routes pointing to missing code:\n" . implode("\n", $broken));
    }

    public function test_every_page_a_controller_renders_has_a_vue_file(): void
    {
        $missing = [];
        $found   = 0;
        foreach (\Illuminate\Support\Facades\File::allFiles(app_path()) as $file) {
            preg_match_all("/(?:Inertia::render|inertia)\\(\\s*'([^']+)'/", $file->getContents(), $m);
            foreach ($m[1] as $page) {
                $found++;
                if (! is_file(resource_path("js/Pages/{$page}.vue"))) {
                    $missing[] = $file->getRelativePathname().' → '.$page;
                }
            }
        }

        $this->assertGreaterThan(50, $found);
        $this->assertSame([], $missing, "Pages with no Vue file:\n".implode("\n", $missing));
    }

    public function test_the_app_has_a_healthy_number_of_routes(): void
    {
        $this->assertGreaterThan(150, count(Route::getRoutes()->getRoutes()));
    }

    public function test_revenues_routes_are_always_company_scoped(): void
    {
        $bare = array_filter($this->names(), fn ($n) => str_starts_with($n, 'revenues.'));
        $this->assertSame([], array_values($bare), 'Use company.revenues.* — never bare revenues.*');
        $this->assertContains('company.revenues.index', $this->names());
    }

    public function test_credit_rating_routes_exist(): void
    {
        foreach (['index', 'calculate', 'save', 'destroy', 'export'] as $name) {
            $this->assertContains("company.credit-rating.{$name}", $this->names());
        }
    }

    public function test_study_wizard_routes_exist(): void
    {
        $names = $this->names();
        foreach (['index', 'create', 'store', 'general-assumptions', 'manpower', 'expenses', 'fixed-assets', 'results', 'valuation'] as $name) {
            $this->assertContains("company.financial-studies.{$name}", $names);
        }
    }

    public function test_removed_legacy_pages_have_no_routes(): void
    {
        $names = $this->names();
        foreach (['cogs', 'save-cogs', 'save-sales'] as $name) {
            $this->assertNotContains("company.financial-studies.{$name}", $names);
        }
        // The Sales step address stays: it redirects to the first stream page.
        $this->assertContains('company.financial-studies.sales', $names);
    }

    public function test_sukuk_issuance_routes_exist(): void
    {
        $names = $this->names();
        foreach (['sukuk.save-issuance', 'sukuk.calculate-issuance', 'sukuk.issuance-report', 'sukuk.issuance-export'] as $suffix) {
            $this->assertTrue(
                count(array_filter($names, fn ($n) => str_ends_with($n, $suffix))) >= 1,
                "No route ending with {$suffix}"
            );
        }
    }

    public function test_standalone_tools_exist(): void
    {
        $names = $this->names();
        foreach (['loan-engine.', 'discount-calculator.', 'product-mix.'] as $prefix) {
            $this->assertTrue(
                count(array_filter($names, fn ($n) => str_contains($n, $prefix))) >= 1,
                "No route containing {$prefix}"
            );
        }
    }

    public function test_guests_are_sent_to_login(): void
    {
        $this->get('/dashboard')->assertRedirect(route('login'));
    }

    public function test_the_disks_of_the_uploads_are_out_of_reach_of_the_web(): void
    {
        foreach (['local', 'private'] as $disk) {
            $this->assertSame(storage_path('app/private'), config("filesystems.disks.{$disk}.root"), "{$disk}: outside the public folder");
            $this->assertArrayNotHasKey('url', config("filesystems.disks.{$disk}"), "{$disk}: no public address");
            $this->assertNotSame('public', config("filesystems.disks.{$disk}.visibility"), "{$disk}: a served file needs a signed address");
        }
        $this->assertNotContains(storage_path('app/private'), array_values(config('filesystems.links')), 'no public link leads to the folder');
    }
}
