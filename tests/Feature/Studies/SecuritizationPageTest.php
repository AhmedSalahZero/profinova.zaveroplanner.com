<?php

namespace Tests\Feature\Studies;

use Illuminate\Support\Facades\DB;
use Tests\Concerns\ActsOnStudies;
use Tests\Concerns\BuildsCompany;
use Tests\Concerns\BuildsStreamPages;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  FinVero NBFS — The Securitization page (open, Save, Calculate)
//  Location: tests/Feature/Studies/SecuritizationPageTest.php
//
//  The calculation itself is proven in tests/Feature/Securitization. Here we prove the PAGE:
//   • It opens and offers only the streams that are switched on AND can be securitized
//   • Save keeps only eligible streams, replaces the old entries and marks the section saved
//   • Calculate without saved entries is refused; with entries it stores a result per entry
//   • The result figures reach the page (NPV, gain / loss, settlement and securitization expense)
// ══════════════════════════════════════════════════════════════════
class SecuritizationPageTest extends TestCase
{
    use ActsOnStudies;
    use BuildsCompany;
    use BuildsStreamPages;

    private function entry(array $o = []): array
    {
        return array_merge([
            'revenue_stream'            => 'leasing',
            'disbursement_date'         => '2026-01',
            'securitization_date'       => '2026-04-01',
            'annual_discount_rate'      => 10,
            'collection_revenue_rate'   => 1,
            'mtl_early_settlement_rate' => 2,
            'securitization_expense'    => 5000,
        ], $o);
    }

    /** A study with Leasing and Securitization switched on and one Leasing row calculated. */
    private function withLeasing(array $products = ['leasing', 'securitization']): array
    {
        [$company, $user, $study, $url] = $this->streamSetup('leasing', 'sales/leasing', [
            'products'            => $products,
            'general_assumptions' => ['cbe_corridor' => array_fill(0, 24, 20), 'cbe_changes' => array_fill(0, 24, 0), 'margin_leasing' => array_fill(0, 24, 2)],
        ]);
        $this->actingAs($user)->post($url, ['rows' => [$this->leasingRow()]])->assertRedirect();
        $this->actingAs($user)->post($url . '/calculate')->assertRedirect();

        return [$company, $user, $study, $this->studyUrl($company, $study->id, 'sales/securitization')];
    }

    public function test_the_page_opens_with_the_eligible_streams_that_are_switched_on(): void
    {
        [, $user, , $url] = $this->withLeasing(['leasing', 'direct_factoring', 'securitization']);

        $response = $this->actingAs($user)->get($url)->assertOk();
        $props    = $this->props($response);

        $this->assertSame('FinancialStudies/Sales/SecuritizationProjection', $this->pageName($response));
        $this->assertSame(['leasing'], $props['eligibleStreams'], 'Direct Factoring cannot be securitized');
        $this->assertSame([], $props['configs']);
    }

    public function test_saving_keeps_the_entries_and_marks_the_section_saved(): void
    {
        [, $user, $study, $url] = $this->withLeasing();

        $this->actingAs($user)->post($url, ['rows' => [$this->entry()]])->assertRedirect();

        $row = DB::table('securitization_configs')->where('study_id', $study->id)->first();
        $this->assertNotNull($row);
        $this->assertSame('leasing', $row->revenue_stream);
        $this->assertEqualsWithDelta(10, (float) $row->annual_discount_rate, 0.0001);
        $this->assertEqualsWithDelta(5000, (float) $row->securitization_expense, 0.0001);
        $this->assertTrue($this->sectionFlags($study->id, 'securitization')['is_saved']);
        $this->assertFalse($this->sectionFlags($study->id, 'securitization')['is_calculated']);
    }

    public function test_an_entry_of_a_stream_that_cannot_be_securitized_is_dropped(): void
    {
        [, $user, $study, $url] = $this->withLeasing();

        $this->actingAs($user)->post($url, ['rows' => [$this->entry(['revenue_stream' => 'direct_factoring']), $this->entry()]])->assertRedirect();

        $this->assertSame(['leasing'], DB::table('securitization_configs')->where('study_id', $study->id)->pluck('revenue_stream')->all());
    }

    public function test_saving_again_replaces_the_old_entries(): void
    {
        [, $user, $study, $url] = $this->withLeasing();
        $this->actingAs($user)->post($url, ['rows' => [$this->entry(), $this->entry(['securitization_date' => '2026-06-01'])]]);
        $this->assertSame(2, DB::table('securitization_configs')->where('study_id', $study->id)->count());

        $this->actingAs($user)->post($url, ['rows' => [$this->entry(['securitization_date' => '2026-05-01'])]]);

        $this->assertSame(['2026-05-01'], DB::table('securitization_configs')->where('study_id', $study->id)->pluck('securitization_date')->map(fn ($d) => substr($d, 0, 10))->all());
    }

    public function test_calculate_without_saved_entries_is_refused(): void
    {
        [, $user, $study, $url] = $this->withLeasing();

        $this->actingAs($user)->post($url . '/calculate')->assertSessionHasErrors('error');

        $this->assertSame(0, DB::table('securitization_results')->where('study_id', $study->id)->count());
    }

    public function test_calculate_stores_one_result_per_entry_with_sensible_figures(): void
    {
        [, $user, $study, $url] = $this->withLeasing();
        $this->actingAs($user)->post($url, ['rows' => [$this->entry()]]);

        $this->actingAs($user)->post($url . '/calculate')->assertRedirect();

        $results = DB::table('securitization_results')->where('study_id', $study->id)->get();
        $this->assertCount(1, $results);
        $r = $results->first();
        $this->assertEqualsWithDelta(1000000, (float) $r->disbursement_amount, 0.01, 'the whole January cohort');
        $this->assertGreaterThan(0, (float) $r->net_present_value);
        $this->assertGreaterThan(0, (float) $r->schedule_amounts);
        $this->assertEqualsWithDelta(5000, (float) $r->securitization_expense, 0.01);
        $this->assertEqualsWithDelta(
            (float) $r->net_present_value - ((float) $r->schedule_amounts - (float) $r->interest_in_schedule),
            (float) $r->profit_or_loss,
            0.05,
            'gain / loss = NPV − principal in the schedule'
        );
        $this->assertTrue($this->sectionFlags($study->id, 'securitization')['is_calculated']);
    }

    public function test_the_page_shows_the_saved_entries_and_their_results(): void
    {
        [, $user, $study, $url] = $this->withLeasing();
        $this->actingAs($user)->post($url, ['rows' => [$this->entry()]]);
        $this->actingAs($user)->post($url . '/calculate');

        $props = $this->props($this->actingAs($user)->get($url)->assertOk());

        $this->assertCount(1, $props['configs']);
        $this->assertCount(1, $props['results']);
        $result = array_values($props['results'])[0];
        $this->assertEqualsWithDelta(1000000, $result['disbursement_amount'], 0.01);
    }

    public function test_a_viewer_cannot_save_and_another_company_cannot_open_the_page(): void
    {
        [$company, , $study, $url] = $this->withLeasing();

        $this->actingAs($this->makeUser('viewer', $company))->post($url, ['rows' => [$this->entry()]]);
        $this->assertSame(0, DB::table('securitization_configs')->where('study_id', $study->id)->count());

        $stranger = $this->makeUser('manager', $this->makeCompany());
        $this->assertContains($this->actingAs($stranger)->get($url)->getStatusCode(), [302, 403, 404]);
    }
}
