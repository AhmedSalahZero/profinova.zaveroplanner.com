<?php

namespace Tests\Feature\Studies;

use Tests\Concerns\ActsOnStudies;
use Tests\Concerns\BuildsCompany;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  FinVero NBFS — The "Sales" step address of a study
//  Location: tests/Feature/Studies/SalesStepRedirectTest.php
//
//  The old single Sales page and the COGS page were removed. The address
//  /financial-studies/{study}/sales stays, because the study card's "Continue"
//  button uses it: it must send the user to the FIRST sales page of the study
//  (the first stream the study has switched on, Leasing if none).
// ══════════════════════════════════════════════════════════════════
class SalesStepRedirectTest extends TestCase
{
    use ActsOnStudies;
    use BuildsCompany;

    private function goesTo(array $products, string $stream): void
    {
        $company = $this->makeCompany();
        $user    = $this->makeUser('manager', $company);
        $study   = $this->makeStudy($company, ['products' => $products]);

        $this->actingAs($user)
            ->get($this->studyUrl($company, $study->id, 'sales'))
            ->assertRedirect($this->studyUrl($company, $study->id, "sales/{$stream}"));
    }

    public function test_a_study_with_leasing_goes_to_leasing(): void
    {
        $this->goesTo(['leasing', 'ijara_mortgage'], 'leasing');
    }

    public function test_a_study_without_leasing_goes_to_its_first_stream(): void
    {
        $this->goesTo(['consumer_finance'], 'consumer-finance');
        $this->goesTo(['sukuk'], 'sukuk');
        $this->goesTo(['micro_finance'], 'microfinance');
    }

    public function test_a_study_with_no_streams_defaults_to_leasing(): void
    {
        $this->goesTo([], 'leasing');
    }

    public function test_securitization_is_never_the_first_stop(): void
    {
        $this->goesTo(['securitization', 'direct_factoring'], 'direct-factoring');
    }

    public function test_another_companys_study_is_not_found(): void
    {
        $mine  = $this->makeCompany();
        $other = $this->makeCompany();
        $user  = $this->makeUser('manager', $mine);
        $study = $this->makeStudy($other, ['products' => ['leasing']]);

        $this->actingAs($user)->get($this->studyUrl($mine, $study->id, 'sales'))->assertNotFound();
    }

    public function test_the_removed_cogs_and_old_sales_save_addresses_are_gone(): void
    {
        $company = $this->makeCompany();
        $user    = $this->makeUser('manager', $company);
        $study   = $this->makeStudy($company, ['products' => ['leasing']]);

        $this->actingAs($user)->get($this->studyUrl($company, $study->id, 'cogs'))->assertNotFound();
        $this->actingAs($user)->post($this->studyUrl($company, $study->id, 'cogs'), [])->assertStatus(404);
        $this->actingAs($user)->post($this->studyUrl($company, $study->id, 'sales'), [])->assertStatus(405);
    }

    public function test_general_assumptions_save_and_next_still_reaches_the_first_stream(): void
    {
        $company = $this->makeCompany();
        $user    = $this->makeUser('manager', $company);
        $study   = $this->makeStudy($company, ['products' => ['consumer_finance']]);

        // Not an Inertia request here, so the "hard redirect" is an ordinary redirect.
        $this->actingAs($user)->post(
            $this->studyUrl($company, $study->id, 'general-assumptions'),
            ['assumptions' => ['cbe_corridor' => array_fill(0, 12, 25)], 'submit_button' => 'next']
        )->assertRedirect($this->studyUrl($company, $study->id, 'sales/consumer-finance'));
    }
}
