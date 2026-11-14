<?php

namespace Tests\Feature\Studies;

use Illuminate\Support\Facades\DB;
use Tests\Concerns\ActsOnStudies;
use Tests\Concerns\BuildsCompany;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  FinVero NBFS — General Assumptions step
//  Location: tests/Feature/Studies/GeneralAssumptionsTest.php
//  The assumptions saved here (CBE rate, margins, ECL …) feed every projection page.
// ══════════════════════════════════════════════════════════════════
class GeneralAssumptionsTest extends TestCase
{
    use ActsOnStudies;
    use BuildsCompany;

    private function setup2(): array
    {
        $company = $this->makeCompany();
        $user    = $this->makeUser('manager', $company);
        $study   = $this->makeStudy($company, ['general_assumptions' => ['salary_tax_rate' => 10, 'social_insurance_rate' => 11]]);

        return [$company, $user, $study, $this->studyUrl($company, $study->id, 'general-assumptions')];
    }

    private function saved(int $studyId): array
    {
        return json_decode(DB::table('financial_studies')->where('id', $studyId)->value('general_assumptions'), true);
    }

    public function test_the_page_opens(): void
    {
        [, $user, , $url] = $this->setup2();

        $response = $this->actingAs($user)->get($url)->assertOk();

        $this->assertSame('FinancialStudies/GeneralAssumptions', $this->pageName($response));
    }

    public function test_saving_adds_the_new_values_and_keeps_the_existing_ones(): void
    {
        [, $user, $study, $url] = $this->setup2();

        $this->actingAs($user)->post($url, ['assumptions' => ['cbe_corridor' => array_fill(0, 24, 25)]]);

        $saved = $this->saved($study->id);
        $this->assertSame(array_fill(0, 24, 25), $saved['cbe_corridor']);
        $this->assertEquals(10, $saved['salary_tax_rate']);                            // set when the study was created: still there
        $this->assertEquals(11, $saved['social_insurance_rate']);
    }

    public function test_saving_marks_the_step_as_complete(): void
    {
        [, $user, $study, $url] = $this->setup2();

        $this->actingAs($user)->post($url, ['assumptions' => ['margin_leasing' => array_fill(0, 24, 3)]]);

        $this->assertTrue($this->saved($study->id)['general_assumptions_complete']);
    }

    public function test_saving_the_same_value_again_replaces_it(): void
    {
        [, $user, $study, $url] = $this->setup2();

        $this->actingAs($user)->post($url, ['assumptions' => ['margin_leasing' => array_fill(0, 24, 3)]]);
        $this->actingAs($user)->post($url, ['assumptions' => ['margin_leasing' => array_fill(0, 24, 4)]]);

        $this->assertSame(array_fill(0, 24, 4), $this->saved($study->id)['margin_leasing']);
    }

    public function test_the_write_up_is_stored_apart_from_the_numbers(): void
    {
        [, $user, $study, $url] = $this->setup2();

        $this->actingAs($user)->post($url, ['assumptions' => ['writeup' => ['text' => '  CBE assumed flat.  ', 'lang' => 'en']]]);

        $this->assertArrayNotHasKey('writeup', $this->saved($study->id));
        $writeups = json_decode(DB::table('financial_studies')->where('id', $study->id)->value('writeups'), true);
        $this->assertSame('CBE assumed flat.', $writeups['general_assumptions']['text']);
        $this->assertSame('en', $writeups['general_assumptions']['lang']);
    }

    public function test_the_assumptions_of_one_study_do_not_touch_another_study(): void
    {
        [$company, $user, $study, $url] = $this->setup2();
        $other = $this->makeStudy($company, ['general_assumptions' => ['margin_leasing' => array_fill(0, 12, 9)]]);

        $this->actingAs($user)->post($url, ['assumptions' => ['margin_leasing' => array_fill(0, 24, 3)]]);

        $this->assertSame(array_fill(0, 12, 9), $this->saved($other->id)['margin_leasing']);
    }

    public function test_a_study_of_another_company_cannot_be_saved_through_this_companys_address(): void
    {
        [$company, $user, , ] = $this->setup2();
        $foreign = $this->makeStudy($this->makeCompany());

        $response = $this->actingAs($user)->post($this->studyUrl($company, $foreign->id, 'general-assumptions'), ['assumptions' => ['x' => 1]]);

        $response->assertNotFound();
        $this->assertArrayNotHasKey('x', $this->saved($foreign->id));
    }
}
