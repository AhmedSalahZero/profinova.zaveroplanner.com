<?php

namespace Tests\Feature\Security\Support;

use App\Models\FinancialStudy;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route as RouteFacade;
use Illuminate\Support\Facades\Schema;

/**
 * Shared machinery for the security tests that ATTACK the running application.
 * Used together with Tests\Concerns\BuildsCompany inside a test class that extends Tests\TestCase
 * (so everything runs in the finvero_nbfs_test database and is wiped after each test).
 */
trait AttacksFinVero
{
    /** Never fired: logging out ends the test session itself. */
    protected const NEVER_CALL = '#^logout$#';

    /** A number no record has: a route parameter that resolves to nothing. */
    protected const NOTHING = 999999;

    /** @return list<Route> every route that carries a company number in its address */
    protected function companyRoutes(): array
    {
        return collect(RouteFacade::getRoutes()->getRoutes())
            ->filter(fn (Route $r) => in_array('company', $r->parameterNames(), true))
            ->filter(fn (Route $r) => ! preg_match(self::NEVER_CALL, (string) $r->getName()))
            ->values()->all();
    }

    /** @return list<string> */
    protected function verbsOf(Route $route): array
    {
        return array_values(array_diff($route->methods(), ['HEAD', 'OPTIONS']));
    }

    /** The address with every {parameter} replaced: company/study as given, anything else = nothing. */
    protected function addressFor(Route $route, int $companyId, ?int $studyId = null): string
    {
        $uri = $route->uri();

        foreach ($route->parameterNames() as $name) {
            $value = match ($name) {
                'company' => $companyId,
                'study'   => $studyId ?? self::NOTHING,
                default   => self::NOTHING,
            };
            $uri = preg_replace('/\{'.$name.'\??\}/', (string) $value, $uri);
        }

        return '/'.ltrim($uri, '/');
    }

    /** Sends the request as JSON so errors come back as status codes, not redirects. */
    protected function fire($user, string $verb, string $address, array $data = [])
    {
        $test = $user ? $this->actingAs($user) : $this;

        return $test->json($verb, $address, $data);
    }

    protected function isWriteVerb(string $verb): bool
    {
        return in_array($verb, ['POST', 'PUT', 'PATCH', 'DELETE'], true);
    }

    /**
     * A fingerprint of everything stored for one study (every table that has a study column).
     * Equal before and after an attack = the attack changed nothing.
     */
    protected function studyFingerprint(int $studyId): string
    {
        $parts = [];

        foreach (Schema::getTableListing() as $table) {
            $table = preg_replace('/^.*\./', '', $table);
            foreach (['financial_study_id', 'study_id'] as $column) {
                if (Schema::hasColumn($table, $column)) {
                    $rows = DB::table($table)->where($column, $studyId)->orderBy('id')->get()
                        ->map(fn ($r) => collect((array) $r)->except(['updated_at'])->all())->all();
                    $parts[$table.'.'.$column] = $rows;
                }
            }
        }

        $parts['financial_studies'] = collect((array) DB::table('financial_studies')->where('id', $studyId)->first())->except(['updated_at'])->all();

        return md5(json_encode($parts));
    }

    protected function studyOf($company): FinancialStudy
    {
        return $this->makeStudy($company);
    }
}
