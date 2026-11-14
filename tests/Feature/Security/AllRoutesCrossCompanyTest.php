<?php

namespace Tests\Feature\Security;

use PHPUnit\Framework\Attributes\Group;
use Tests\Concerns\BuildsCompany;
use Tests\Feature\Security\Support\AttacksFinVero;
use Tests\Feature\Security\Support\Finding;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  FinVero NBFS — SECURITY ATTACK: a user of company A opens company B
//  Location: tests/Feature/Security/AllRoutesCrossCompanyTest.php
//
//  Takes EVERY address that carries a company number, in EVERY verb the
//  route accepts, puts company B's number in it and calls it as the best-
//  placed user of company A (a Company Admin). The only acceptable answers
//  are "403 forbidden" or "404 not found". A page, a redirect, a validation
//  message or a crash would mean the server looked at B's data before
//  checking who is asking.
//
//  Needs the _test database. Nothing is kept after the test.
// ══════════════════════════════════════════════════════════════════
#[Group('security')]
class AllRoutesCrossCompanyTest extends TestCase
{
    use AttacksFinVero;
    use BuildsCompany;

    public function test_a_company_admin_of_a_can_not_reach_anything_of_b(): void
    {
        $a = $this->makeCompany();
        $b = $this->makeCompany();
        $attacker = $this->makeUser('company_admin', $a);
        $studyOfB = $this->makeStudy($b);

        $leaks = [];
        $count = 0;

        foreach ($this->companyRoutes() as $route) {
            $address = $this->addressFor($route, $b->id, $studyOfB->id);

            foreach ($this->verbsOf($route) as $verb) {
                $count++;
                $status = $this->fire($attacker, $verb, $address)->getStatusCode();

                if (! in_array($status, [403, 404], true)) {
                    $leaks[] = "{$verb} {$address}  [{$route->getName()}]  -> HTTP {$status}";
                }
            }
        }

        $this->assertGreaterThan(200, $count, 'Expected hundreds of company routes; the route table looks wrong.');
        $this->assertSame([], $leaks, Finding::message(
            'SEC-TENANT-ALL', 'CRITICAL', 'A user of one company got a real answer from another company\'s address', $leaks,
            'This is the breach every multi-company platform must prevent: reading or changing another customer\'s data by editing the number in the address.',
            "Make sure the route sits in the companies/{company} group with 'company.access'."
        ));
    }

    public function test_the_same_attack_from_a_viewer_also_fails(): void
    {
        $a = $this->makeCompany();
        $b = $this->makeCompany();
        $viewer = $this->makeUser('viewer', $a);

        $leaks = [];

        foreach ($this->companyRoutes() as $route) {
            $address = $this->addressFor($route, $b->id);

            foreach ($this->verbsOf($route) as $verb) {
                $status = $this->fire($viewer, $verb, $address)->getStatusCode();

                if (! in_array($status, [403, 404], true)) {
                    $leaks[] = "viewer of A: {$verb} {$address} -> HTTP {$status}";
                }
            }
        }

        $this->assertSame([], $leaks, Finding::message(
            'SEC-TENANT-ALL2', 'CRITICAL', 'A viewer got through to another company\'s address', $leaks,
            'Same breach as above from a weaker account.', 'Check the middleware on the route.'
        ));
    }

    /** Its own test: once a test has called actingAs(), the user stays signed in for the rest of that test. */
    public function test_a_signed_out_visitor_gets_nothing_from_any_company_address(): void
    {
        $b = $this->makeCompany();

        $leaks = [];

        foreach ($this->companyRoutes() as $route) {
            $address = $this->addressFor($route, $b->id);

            foreach ($this->verbsOf($route) as $verb) {
                $status = $this->fire(null, $verb, $address)->getStatusCode();

                if (! in_array($status, [401, 302, 419], true)) {
                    $leaks[] = "signed out: {$verb} {$address} -> HTTP {$status}";
                }
            }
        }

        $this->assertSame([], $leaks, Finding::message(
            'SEC-TENANT-GUEST', 'CRITICAL', 'A signed-out visitor got an answer from a company address', $leaks,
            'A stranger could read or change company data.', "Put the route inside the 'auth' group."
        ));
    }

    public function test_own_company_pages_do_open_for_the_owner_so_the_attack_test_is_not_vacuous(): void
    {
        $a = $this->makeCompany();
        $owner = $this->makeUser('company_admin', $a);
        $opened = 0;

        foreach ($this->companyRoutes() as $route) {
            if (! in_array('GET', $route->methods(), true) || $route->parameterNames() !== ['company']) {
                continue;
            }
            $status = $this->fire($owner, 'GET', $this->addressFor($route, $a->id))->getStatusCode();
            if ($status === 200) {
                $opened++;
            }
        }

        $this->assertGreaterThan(5, $opened, 'The owner of a company could open almost nothing: the cross-company test above would then prove nothing.');
    }

    public function test_the_super_admin_can_open_any_company(): void
    {
        $b = $this->makeCompany();
        $super = $this->makeSuperAdmin();

        $this->fire($super, 'GET', '/companies/'.$b->id)->assertOk();
    }

    public function test_a_deactivated_user_is_locked_out_of_their_own_company(): void
    {
        $a = $this->makeCompany();
        $user = $this->makeUser('company_admin', $a, ['is_active' => false]);

        $status = $this->fire($user, 'GET', '/companies/'.$a->id)->getStatusCode();

        $this->assertContains($status, [302, 401, 403], 'A deactivated user must not open pages (HTTP '.$status.').');
    }
}
