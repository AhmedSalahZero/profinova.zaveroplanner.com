<?php

namespace Tests\Feature\Studies;

use Illuminate\Support\Facades\DB;
use Tests\Concerns\ActsOnStudies;
use Tests\Concerns\BuildsCompany;
use Tests\Concerns\BuildsStreamPages;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  FinVero NBFS — Microfinance funding page: the ODA lending rate
//  Location: tests/Feature/Studies/MicrofinanceFundingOdaRateTest.php
//
//  Rule (General Assumptions): ODA interest = Net CBE corridor % + "ODAs Banks Lending Margin Rate %".
//  The rate is DERIVED, never typed: the page must show it and an old saved 5 % must not survive.
//  Example: CBE 22 % + ODA margin 2.75 % = 24.75 % a year.
// ══════════════════════════════════════════════════════════════════
class MicrofinanceFundingOdaRateTest extends TestCase
{
    use ActsOnStudies;
    use BuildsCompany;
    use BuildsStreamPages;

    private function fundingPage(array $assumptions): array
    {
        [, $user, , $url] = $this->streamSetup('micro_finance', 'sales/microfinance/funding', [
            'general_assumptions' => array_merge([
                'cbe_corridor' => array_fill(0, 24, 22),
                'cbe_changes'  => array_fill(0, 24, 0),
                'odas_margin'  => array_fill(0, 24, 2.75),
            ], $assumptions),
        ]);

        return [$user, $url];
    }

    public function test_the_page_shows_the_oda_rate_as_net_cbe_plus_the_oda_margin(): void
    {
        [$user, $url] = $this->fundingPage([]);

        $response = $this->actingAs($user)->get($url)->assertOk();
        $props    = $this->props($response);

        $this->assertSame('FinancialStudies/Sales/MicrofinanceFunding', $this->pageName($response));
        $this->assertEqualsWithDelta(24.75, $props['gaOdaRate'][0], 0.0001);
        $this->assertEqualsWithDelta(24.75, $props['gaOdaRate'][23], 0.0001);
        $this->assertCount(24, $props['gaOdaRate']);
    }

    public function test_the_oda_rate_follows_a_cbe_change(): void
    {
        $changes = array_fill(0, 24, 0);
        for ($i = 6; $i < 24; $i++) {
            $changes[$i] = 1;                                                  // CBE +1 % from July 2026
        }
        [$user, $url] = $this->fundingPage(['cbe_changes' => $changes]);

        $rates = $this->props($this->actingAs($user)->get($url))['gaOdaRate'];

        $this->assertEqualsWithDelta(24.75, $rates[5], 0.0001);
        $this->assertEqualsWithDelta(25.75, $rates[6], 0.0001);
    }

    public function test_the_oda_margin_of_the_general_assumptions_is_the_one_used(): void
    {
        [$user, $url] = $this->fundingPage(['odas_margin' => array_fill(0, 24, 4)]);

        $this->assertEqualsWithDelta(26.0, $this->props($this->actingAs($user)->get($url))['gaOdaRate'][0], 0.0001);
    }

    public function test_an_old_saved_flat_rate_of_five_percent_is_not_shown_any_more(): void
    {
        [$user, $url] = $this->fundingPage([]);
        $studyId = (int) DB::table('financial_studies')->orderByDesc('id')->value('id');
        $this->actingAs($user)->post($url . '/save', ['funding' => ['oda_rate' => array_fill(0, 24, 5)]])->assertRedirect();   // as saved before the fix
        $this->assertNotNull(DB::table('microfinance_funding_configs')->where('study_id', $studyId)->first());

        $saved = $this->props($this->actingAs($user)->get($url))['savedFunding'];

        $this->assertEqualsWithDelta(24.75, $saved['oda_rate'][0], 0.0001);
    }
}
