<?php

namespace Tests\Feature\Security;

use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Group;
use Tests\Concerns\BuildsCompany;
use Tests\Feature\Security\Support\AttacksFinVero;
use Tests\Feature\Security\Support\Finding;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  FinVero NBFS — SECURITY ATTACK: my company's address, their record
//  Location: tests/Feature/Security/ForeignRecordsInFormsSecurityTest.php
//
//  The company number in the address is MINE (it passes the membership
//  check), but the {study} or {note} number belongs to company B.
//  This is the classic "insecure direct object reference": the controller
//  must look the record up inside MY company, not by its number alone.
//
//  Every route with a {study} is called in every verb. B's study must
//  never be shown (no 200) and never be changed (fingerprint unchanged).
// ══════════════════════════════════════════════════════════════════
#[Group('security')]
class ForeignRecordsInFormsSecurityTest extends TestCase
{
    use AttacksFinVero;
    use BuildsCompany;

    /** Routes that take a study number but read and write nothing of it (pure calculators): name => why. */
    private const REVIEWED_NO_STUDY_DATA = [
        'company.financial-studies.sales-projection.microfinance.flat-to-decreasing' => 'converts a rate typed in the request; touches no study',
    ];

    public function test_b_study_is_never_shown_or_changed_through_my_own_company_address(): void
    {
        $a = $this->makeCompany();
        $b = $this->makeCompany();
        $attacker = $this->makeUser('company_admin', $a);
        $studyOfB = $this->makeStudy($b, ['name' => 'B-SECRET-STUDY-NAME']);

        $before = $this->studyFingerprint($studyOfB->id);
        $shown = [];
        $count = 0;

        foreach ($this->companyRoutes() as $route) {
            if (! in_array('study', $route->parameterNames(), true)) {
                continue;
            }
            if (isset(self::REVIEWED_NO_STUDY_DATA[(string) $route->getName()])) {
                continue;
            }
            $address = $this->addressFor($route, $a->id, $studyOfB->id);

            foreach ($this->verbsOf($route) as $verb) {
                $count++;
                $response = $this->fire($attacker, $verb, $address);
                $status = $response->getStatusCode();

                if ($status === 200 || str_contains((string) $response->getContent(), 'B-SECRET-STUDY-NAME')) {
                    $shown[] = "{$verb} {$address}  [{$route->getName()}]  -> HTTP {$status}";
                }
            }
        }

        $this->assertGreaterThan(50, $count, 'Expected many study routes; the route table looks wrong.');

        $this->assertSame([], $shown, Finding::message(
            'SEC-IDOR-STUDY', 'CRITICAL', 'A study of another company was served through my own company\'s address', $shown,
            'Anyone could read (or overwrite) another customer\'s financial study by changing one number.',
            'Load the study with ->where(\'company_id\', $companyId) before using it.'
        ));

        $this->assertSame($before, $this->studyFingerprint($studyOfB->id), Finding::message(
            'SEC-IDOR-STUDY-WRITE', 'CRITICAL', 'B\'s study data changed after an attack from company A', ['fingerprint differs'],
            'A write reached another customer\'s study.', 'Scope the lookup to the company.'
        ));
    }

    public function test_the_same_study_number_with_my_own_study_is_not_confused(): void
    {
        // Positive control: my own study opens, so the test above is not passing just because every study page fails.
        $a = $this->makeCompany();
        $admin = $this->makeUser('company_admin', $a);
        $mine = $this->makeStudy($a);

        $status = $this->fire($admin, 'GET', "/companies/{$a->id}/financial-studies/{$mine->id}/general-assumptions")->getStatusCode();

        $this->assertSame(200, $status);
    }

    public function test_a_note_of_another_company_can_not_be_changed_or_deleted_through_my_address(): void
    {
        $a = $this->makeCompany();
        $b = $this->makeCompany();
        $attacker = $this->makeUser('company_admin', $a);
        $victim = $this->makeUser('company_admin', $b);

        foreach (['sales_dashboard_notes', 'revenues_dashboard_notes'] as $table) {
            if (! \Illuminate\Support\Facades\Schema::hasTable($table)) {
                continue;
            }
            $id = DB::table($table)->insertGetId([
                'company_id' => $b->id, 'date_from' => '2026-01-01', 'date_to' => '2026-12-31',
                'note' => 'ORIGINAL', 'created_by' => $victim->id, 'created_at' => now(), 'updated_at' => now(),
            ]);
            $prefix = $table === 'sales_dashboard_notes' ? 'sales' : 'revenues';

            $this->fire($attacker, 'PUT', "/companies/{$a->id}/{$prefix}/notes/{$id}", ['note' => 'DEFACED']);
            $this->fire($attacker, 'DELETE', "/companies/{$a->id}/{$prefix}/notes/{$id}");

            $row = DB::table($table)->where('id', $id)->first();
            $this->assertNotNull($row, "{$table}: another company's note was deleted");
            $this->assertSame('ORIGINAL', $row->note, "{$table}: another company's note was rewritten");
        }
    }

    public function test_a_colleague_can_not_rewrite_my_note(): void
    {
        $company = $this->makeCompany();
        $author = $this->makeUser('analyst', $company);
        $colleague = $this->makeUser('analyst', $company);

        $id = DB::table('sales_dashboard_notes')->insertGetId([
            'company_id' => $company->id, 'date_from' => '2026-01-01', 'date_to' => '2026-12-31',
            'note' => 'MINE', 'created_by' => $author->id, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->fire($colleague, 'PUT', "/companies/{$company->id}/sales/notes/{$id}", ['note' => 'CHANGED']);
        $this->fire($colleague, 'DELETE', "/companies/{$company->id}/sales/notes/{$id}");

        $this->assertSame('MINE', DB::table('sales_dashboard_notes')->where('id', $id)->value('note'));
    }
}
