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

    // A row left on "— Select month —" was saved with an empty disbursement month; the calculation stopped on it, and with
    // it the Calculate of the stream sold (the Leasing page's Calculate recalculates the sale). The save refuses it with
    // the row's number and keeps what was saved before. A row of a stream that cannot be securitized is still dropped.
    public function test_an_entry_without_a_disbursement_month_is_refused(): void
    {
        [, $user, $study, $url] = $this->withLeasing();
        $this->actingAs($user)->post($url, ['rows' => [$this->entry()]])->assertRedirect();

        foreach (['', '2026', '2026-13'] as $month) {
            $this->actingAs($user)->post($url, ['rows' => [$this->entry(['securitization_date' => '2026-06-01']), $this->entry(['disbursement_date' => $month])]])
                ->assertSessionHasErrors(['rows.1.disbursement_date' => 'Row 2: choose the disbursement month.']);
        }

        $this->assertSame(['2026-04-01'], DB::table('securitization_configs')->where('study_id', $study->id)->pluck('securitization_date')->map(fn ($d) => substr($d, 0, 10))->all());

        $this->actingAs($user)->post($url, ['rows' => [$this->entry(['revenue_stream' => 'direct_factoring', 'disbursement_date' => '']), $this->entry()]])
            ->assertSessionHasNoErrors();
        $this->assertSame(['leasing'], DB::table('securitization_configs')->where('study_id', $study->id)->pluck('revenue_stream')->all());
    }

    // a row saved before the check with no month sells nothing and no longer stops the calculation: the Leasing page's
    // Calculate and the Securitization page's Calculate both finish, and the other rows are calculated
    public function test_an_entry_saved_before_without_a_month_does_not_stop_the_calculation(): void
    {
        [$company, $user, $study, $url] = $this->withLeasing();
        $this->actingAs($user)->post($url, ['rows' => [$this->entry()]])->assertRedirect();
        DB::table('securitization_configs')->insert(['study_id' => $study->id, 'revenue_stream' => 'leasing', 'disbursement_date' => '',
            'securitization_date' => '2026-06-01', 'annual_discount_rate' => 10, 'row_order' => 1]);   // as the save stored it

        $this->actingAs($user)->post($this->studyUrl($company, $study->id, 'sales/leasing') . '/calculate')->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(['2026-01'], DB::table('securitization_results')->where('study_id', $study->id)->pluck('disbursement_date')->all());
        $this->assertEqualsWithDelta(1000000, (float) DB::table('securitization_results')->where('study_id', $study->id)->value('disbursement_amount'), 0.01);

        $this->actingAs($user)->post($url . '/calculate')->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(['2026-01'], DB::table('securitization_results')->where('study_id', $study->id)->pluck('disbursement_date')->all());
        // the row that cannot be read has no result to wait for: the section is calculated
        $this->assertSame(['is_saved' => true, 'is_calculated' => true, 'needs_recalculation' => false], $this->sectionFlags($study->id, 'securitization'));
    }

    // With an operation start (February 2027), the operation-start check read the month first: '2026-13' stopped the save
    // with an error page (Carbon could not read "2026-13-01") and '2026' got the operation-start message. Both are told to
    // choose the month; a real month before the operation start keeps its own message.
    public function test_with_an_operation_start_a_month_that_cannot_be_read_is_refused_with_its_own_message(): void
    {
        [$company, $user, $study] = $this->streamSetup('leasing', 'sales/leasing', ['products' => ['leasing', 'securitization'], 'operation_start_date' => '2027-02-01']);
        $url = $this->studyUrl($company, $study->id, 'sales/securitization');

        foreach (['2026-13', '2026'] as $month) {
            $this->actingAs($user)->post($url, ['rows' => [$this->entry(['disbursement_date' => $month, 'securitization_date' => '2027-06-01'])]])
                ->assertRedirect()
                ->assertSessionHasErrors(['rows.0.disbursement_date' => 'Row 1: choose the disbursement month.']);
        }
        $this->actingAs($user)->post($url, ['rows' => [$this->entry(['disbursement_date' => '2026-03', 'securitization_date' => '2027-06-01'])]])
            ->assertSessionHasErrors(['rows.0.disbursement_date' => 'Row 1: the operation starts in Feb 2027; the disbursement month cannot be in Mar 2026.']);
        $this->assertSame(0, DB::table('securitization_configs')->where('study_id', $study->id)->count());
    }

    // A row of a stream that cannot be securitized is dropped by the save, but the operation-start check still read its
    // months: '2025-13' stopped the save with an error page, and a month before the operation start refused a row that
    // was never kept. The check reads the rows kept, each with its own number.
    public function test_with_an_operation_start_a_row_that_is_dropped_does_not_stop_the_save(): void
    {
        [$company, $user, $study] = $this->streamSetup('leasing', 'sales/leasing', ['products' => ['leasing', 'securitization'], 'operation_start_date' => '2027-02-01']);
        $url     = $this->studyUrl($company, $study->id, 'sales/securitization');
        $kept    = $this->entry(['disbursement_date' => '2027-03', 'securitization_date' => '2027-06-01']);
        $dropped = fn (array $months) => array_merge($kept, ['revenue_stream' => 'direct_factoring'], $months);

        foreach ([['disbursement_date' => '2025-13'], ['securitization_date' => '2025-13-01'], ['disbursement_date' => '2026-03']] as $months) {
            $this->actingAs($user)->post($url, ['rows' => [$dropped($months), $kept]])->assertRedirect()->assertSessionHasNoErrors();
            $this->assertSame(['leasing'], DB::table('securitization_configs')->where('study_id', $study->id)->pluck('revenue_stream')->all());
        }

        $this->actingAs($user)->post($url, ['rows' => [$dropped(['disbursement_date' => '2025-13']), array_merge($kept, ['disbursement_date' => '2026-03'])]])
            ->assertSessionHasErrors(['rows.1.disbursement_date' => 'Row 2: the operation starts in Feb 2027; the disbursement month cannot be in Mar 2026.']);
    }

    // A month an old save could store ('2026-1': the old calculation read it as January) is not read any more: its old
    // sale goes too. It stayed, so with the Leasing rows removed the statements kept a sale of 1,000,000 that no longer
    // existed (the balance sheet out by 186,296.41, revenue 120,827.74 with no leasing).
    public function test_an_entry_saved_before_with_a_month_that_is_not_read_any_more_loses_its_old_sale(): void
    {
        [$company, $user, $study, $url] = $this->withLeasing();
        $this->actingAs($user)->post($url, ['rows' => [$this->entry()]])->assertRedirect();
        $this->actingAs($user)->post($url . '/calculate')->assertRedirect();
        $this->assertEqualsWithDelta(1000000, (float) DB::table('securitization_results')->where('study_id', $study->id)->value('disbursement_amount'), 0.01);
        DB::table('securitization_configs')->where('study_id', $study->id)->update(['disbursement_date' => '2026-1']);   // as an old save stored it

        $this->actingAs($user)->post($this->studyUrl($company, $study->id, 'sales/leasing'), ['rows' => []])->assertRedirect();

        $this->assertSame(0, DB::table('securitization_results')->where('study_id', $study->id)->count(), 'the old sale of 1,000,000 stayed');
        $monthly = $this->props($this->actingAs($user)->get($this->studyUrl($company, $study->id, 'results'))->assertOk())['monthly'];
        foreach ($monthly as $month => $row) {
            $this->assertEqualsWithDelta(0, $row['total_revenue'], 0.001, "revenue of {$month}");
            $this->assertEqualsWithDelta(0, $row['bs_check'], 0.05, "balance sheet of {$month}");
        }
    }

    // A row left on "— Select month —" for the securitization month was saved as the day of the save (26 November 2026:
    // a sale in November 2026, or before a study that starts in 2028, where the page showed a sale the statements never
    // had). It is refused like a missing disbursement month, and what was saved before stays. A row saved that way keeps
    // its day ('2026-11-26'): the page offers the first of each month only, so it showed the row with no month and sent
    // the old day back with every Save; it is refused too.
    public function test_an_entry_without_a_securitization_month_is_refused(): void
    {
        [, $user, $study, $url] = $this->withLeasing();
        $this->actingAs($user)->post($url, ['rows' => [$this->entry()]])->assertRedirect();

        foreach (['', '2026-04', '2026-13-01', '2026-02-30', 'April', '2026-11-26'] as $date) {
            $this->actingAs($user)->post($url, ['rows' => [$this->entry(['securitization_date' => '2026-06-01']), $this->entry(['securitization_date' => $date])]])
                ->assertSessionHasErrors(['rows.1.securitization_date' => 'Row 2: choose the securitization month.']);
        }

        $this->assertSame(['2026-04-01'], DB::table('securitization_configs')->where('study_id', $study->id)->pluck('securitization_date')->map(fn ($d) => substr($d, 0, 10))->all());
        $this->actingAs($user)->post($url, ['rows' => [$this->entry(['revenue_stream' => 'direct_factoring', 'securitization_date' => '']), $this->entry()]])
            ->assertSessionHasNoErrors();
    }

    // The page's Save removes the results (they go with the entries saved again) and marks the section to recalculate. The
    // Leasing page's Calculate then recalculated the leasing sale only and marked the whole section calculated, while
    // the Ijara sale had no result. The section waits for the Securitization Calculate; a study that sells one stream
    // only is still marked calculated by that stream's Calculate.
    public function test_a_calculate_of_one_stream_does_not_mark_the_section_calculated_while_another_sale_waits(): void
    {
        [$company, $user, $study, $url] = $this->withLeasing(['leasing', 'ijara_mortgage', 'securitization']);
        $ijaraUrl = $this->studyUrl($company, $study->id, 'sales/ijara-mortgage');
        $this->actingAs($user)->post($ijaraUrl, ['rows' => [['property_type' => 'Residential', 'loan_nature' => 'fixed_at_end', 'loan_type' => 'normal',
            'installment_interval' => 'monthly', 'tenor_months' => 24, 'grace_months' => 0, 'spread_rate' => 2, 'monthly_amounts' => [1000000]]]])->assertRedirect();
        $this->actingAs($user)->post($ijaraUrl . '/calculate')->assertRedirect();
        $both = [$this->entry(), $this->entry(['revenue_stream' => 'ijara_mortgage'])];
        $this->actingAs($user)->post($url, ['rows' => $both])->assertRedirect();
        $this->actingAs($user)->post($url . '/calculate')->assertRedirect();
        $this->assertSame(['is_saved' => true, 'is_calculated' => true, 'needs_recalculation' => false], $this->sectionFlags($study->id, 'securitization'));

        $this->actingAs($user)->post($url, ['rows' => $both])->assertRedirect();
        $this->actingAs($user)->post($this->studyUrl($company, $study->id, 'sales/leasing') . '/calculate')->assertRedirect();

        $this->assertSame(['leasing'], DB::table('securitization_results')->where('study_id', $study->id)->pluck('revenue_stream')->all());
        $this->assertTrue($this->sectionFlags($study->id, 'securitization')['needs_recalculation'], 'the Ijara sale is not calculated');

        $this->actingAs($user)->post($url . '/calculate')->assertRedirect();
        $this->assertSame(['is_saved' => true, 'is_calculated' => true, 'needs_recalculation' => false], $this->sectionFlags($study->id, 'securitization'));

        [$company, $user, $one, $oneUrl] = $this->withLeasing();
        $this->actingAs($user)->post($oneUrl, ['rows' => [$this->entry()]])->assertRedirect();
        $this->actingAs($user)->post($this->studyUrl($company, $one->id, 'sales/leasing') . '/calculate')->assertRedirect();
        $this->assertSame(['is_saved' => true, 'is_calculated' => true, 'needs_recalculation' => false], $this->sectionFlags($one->id, 'securitization'));
    }

    // A change of the General Assumptions marks the section to recalculate: every sale keeps its result from the old
    // rates. The Leasing page's Calculate recalculated the leasing sale only and marked the section calculated, while the
    // Ijara sale kept its old figures (NPV 1,041,388.97 at a 20% corridor, the corridor now 25%). With a sale of another
    // stream the section waits for the Securitization Calculate, which recalculates them all; a study that sells one
    // stream only is still marked calculated by that stream's Calculate.
    public function test_after_a_change_of_the_general_assumptions_a_calculate_of_one_stream_leaves_the_section_to_recalculate(): void
    {
        $ga = ['cbe_corridor' => array_fill(0, 24, 20), 'cbe_changes' => array_fill(0, 24, 0), 'margin_leasing' => array_fill(0, 24, 2), 'margin_ijara_mortgage' => array_fill(0, 24, 2)];
        [$company, $user, $study, $leasingUrl] = $this->streamSetup('leasing', 'sales/leasing', ['products' => ['leasing', 'ijara_mortgage', 'securitization'], 'general_assumptions' => $ga]);
        $ijaraUrl = $this->studyUrl($company, $study->id, 'sales/ijara-mortgage');
        $url      = $this->studyUrl($company, $study->id, 'sales/securitization');
        $this->actingAs($user)->post($leasingUrl, ['rows' => [$this->leasingRow()]])->assertRedirect();
        $this->actingAs($user)->post($leasingUrl . '/calculate')->assertRedirect();
        $this->actingAs($user)->post($ijaraUrl, ['rows' => [['property_type' => 'Residential', 'loan_nature' => 'fixed_at_end', 'loan_type' => 'normal',
            'installment_interval' => 'monthly', 'tenor_months' => 24, 'grace_months' => 0, 'spread_rate' => 2, 'monthly_amounts' => [1000000]]]])->assertRedirect();
        $this->actingAs($user)->post($ijaraUrl . '/calculate')->assertRedirect();
        $this->actingAs($user)->post($url, ['rows' => [$this->entry(), $this->entry(['revenue_stream' => 'ijara_mortgage'])]])->assertRedirect();
        $this->actingAs($user)->post($url . '/calculate')->assertRedirect();
        $ijaraNpv = fn () => (float) DB::table('securitization_results')->where('study_id', $study->id)->where('revenue_stream', 'ijara_mortgage')->value('net_present_value');
        $this->assertEqualsWithDelta(1041388.97, $ijaraNpv(), 0.01);

        $ga['cbe_corridor'] = array_fill(0, 24, 25);
        $this->actingAs($user)->post($this->studyUrl($company, $study->id, 'general-assumptions'), ['assumptions' => $ga, 'submit_button' => 'save'])->assertRedirect();
        $this->assertTrue($this->sectionFlags($study->id, 'securitization')['needs_recalculation']);
        $this->actingAs($user)->post($leasingUrl . '/calculate')->assertRedirect();

        $this->assertTrue($this->sectionFlags($study->id, 'securitization')['needs_recalculation'], 'the Ijara sale keeps its figures from the old rates');
        $this->assertEqualsWithDelta(1041388.97, $ijaraNpv(), 0.01);

        $this->actingAs($user)->post($url . '/calculate')->assertRedirect();
        $this->assertSame(['is_saved' => true, 'is_calculated' => true, 'needs_recalculation' => false], $this->sectionFlags($study->id, 'securitization'));
        $this->assertGreaterThan(1, abs($ijaraNpv() - 1041388.97), 'the Securitization Calculate recalculates the Ijara sale');

        // one stream sold: its Calculate leaves nothing to recalculate
        [$company, $user, $one, $oneUrl] = $this->withLeasing();
        $this->actingAs($user)->post($oneUrl, ['rows' => [$this->entry()]])->assertRedirect();
        $this->actingAs($user)->post($oneUrl . '/calculate')->assertRedirect();
        $this->actingAs($user)->post($this->studyUrl($company, $one->id, 'general-assumptions'), ['assumptions' => ['cbe_corridor' => array_fill(0, 24, 25),
            'cbe_changes' => array_fill(0, 24, 0), 'margin_leasing' => array_fill(0, 24, 2)], 'submit_button' => 'save'])->assertRedirect();
        $this->assertTrue($this->sectionFlags($one->id, 'securitization')['needs_recalculation']);
        $this->actingAs($user)->post($this->studyUrl($company, $one->id, 'sales/leasing') . '/calculate')->assertRedirect();
        $this->assertSame(['is_saved' => true, 'is_calculated' => true, 'needs_recalculation' => false], $this->sectionFlags($one->id, 'securitization'));

        // a section never calculated, with a row of another stream saved before the check with no month (it sells
        // nothing): the Leasing page's Calculate leaves nothing to wait for
        [$company, $user, $legacy, $legacyUrl] = $this->withLeasing(['leasing', 'ijara_mortgage', 'securitization']);
        $this->actingAs($user)->post($legacyUrl, ['rows' => [$this->entry()]])->assertRedirect();
        DB::table('securitization_configs')->insert(['study_id' => $legacy->id, 'revenue_stream' => 'ijara_mortgage', 'disbursement_date' => '',
            'securitization_date' => '2026-06-01', 'annual_discount_rate' => 10, 'row_order' => 1]);   // as the save stored it
        $this->actingAs($user)->post($this->studyUrl($company, $legacy->id, 'sales/leasing') . '/calculate')->assertRedirect();
        $this->assertSame(['is_saved' => true, 'is_calculated' => true, 'needs_recalculation' => false], $this->sectionFlags($legacy->id, 'securitization'));
    }

    // ── Rules of 2026-12-02 (the user's decision) ───────────────────────────────────────────────────────────────────
    // Portfolio Mortgage cheques cannot be sold, as in Vero: the sale removed the bank installments only, so the cheques,
    // the unearned discount and the bank loan stayed and the balance sheet was out every month after the sale (876,768 in
    // April on a 1,200,000 portfolio sold in April).
    public function test_portfolio_mortgage_cannot_be_securitized(): void
    {
        [$company, $user, $study] = $this->streamSetup('portfolio_mortgage', 'sales/portfolio-mortgage', ['products' => ['leasing', 'portfolio_mortgage', 'securitization']]);
        $url = $this->studyUrl($company, $study->id, 'sales/securitization');

        $this->assertSame(['leasing'], $this->props($this->actingAs($user)->get($url)->assertOk())['eligibleStreams']);

        $this->actingAs($user)->post($url, ['rows' => [$this->entry(['revenue_stream' => 'portfolio_mortgage']), $this->entry()]])->assertRedirect();
        $this->assertSame(['leasing'], DB::table('securitization_configs')->where('study_id', $study->id)->pluck('revenue_stream')->all());
    }

    // a sale of cheques saved before sells nothing: its result goes and the section is not left waiting for it
    public function test_a_portfolio_mortgage_sale_saved_before_sells_nothing(): void
    {
        [$company, $user, $study, $url] = $this->withLeasing();
        $this->actingAs($user)->post($url, ['rows' => [$this->entry()]])->assertRedirect();
        DB::table('securitization_configs')->insert(['study_id' => $study->id, 'revenue_stream' => 'portfolio_mortgage', 'disbursement_date' => '2026-01',
            'securitization_date' => '2026-04-01', 'annual_discount_rate' => 10, 'row_order' => 1]);   // as the save stored it

        $this->actingAs($user)->post($url . '/calculate')->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame(['leasing'], DB::table('securitization_results')->where('study_id', $study->id)->pluck('revenue_stream')->all());
        $this->assertSame(['is_saved' => true, 'is_calculated' => true, 'needs_recalculation' => false], $this->sectionFlags($study->id, 'securitization'));
    }

    // Loans are sold once they are lent: a sale month before the disbursement month (lent in April, sold in March) is refused.
    // The sale month may be the disbursement month itself.
    public function test_a_sale_before_the_disbursement_month_is_refused(): void
    {
        [, $user, $study, $url] = $this->withLeasing();
        $this->actingAs($user)->post($url, ['rows' => [$this->entry()]])->assertRedirect();

        $this->actingAs($user)->post($url, ['rows' => [$this->entry(), $this->entry(['disbursement_date' => '2026-04', 'securitization_date' => '2026-03-01'])]])
            ->assertSessionHasErrors(['rows.1.securitization_date' => 'Row 2: the securitization month cannot be before the disbursement month (Apr 2026).']);
        $this->assertSame(['2026-04-01'], DB::table('securitization_configs')->where('study_id', $study->id)->pluck('securitization_date')->map(fn ($d) => substr($d, 0, 10))->all());

        $this->actingAs($user)->post($url, ['rows' => [$this->entry(['disbursement_date' => '2026-04', 'securitization_date' => '2026-04-01'])]])
            ->assertSessionHasNoErrors();
    }

    // a sale saved before with its month before the disbursement month sells nothing
    public function test_a_sale_before_the_disbursement_month_saved_before_sells_nothing(): void
    {
        [, $user, $study, $url] = $this->withLeasing();
        $this->actingAs($user)->post($url, ['rows' => [$this->entry()]])->assertRedirect();
        DB::table('securitization_configs')->insert(['study_id' => $study->id, 'revenue_stream' => 'leasing', 'disbursement_date' => '2026-02',
            'securitization_date' => '2026-01-01', 'annual_discount_rate' => 10, 'row_order' => 1]);   // as the save stored it

        $this->actingAs($user)->post($url . '/calculate')->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame(['2026-01'], DB::table('securitization_results')->where('study_id', $study->id)->pluck('disbursement_date')->all());
        $this->assertSame(['is_saved' => true, 'is_calculated' => true, 'needs_recalculation' => false], $this->sectionFlags($study->id, 'securitization'));
    }
}
