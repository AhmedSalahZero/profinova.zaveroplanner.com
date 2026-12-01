<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\BuildsCompany;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  FinVero NBFS — The message of a finished action reaches the page
//  Location: tests/Feature/FlashMessagesTest.php
//
//  The controllers leave the message in three ways: 'success' / 'error', 'flash' => ['success' => …] and
//  'flash' => ['type' => …, 'message' => …]. Every page reads $page.props.flash.success / .error.
// ══════════════════════════════════════════════════════════════════
class FlashMessagesTest extends TestCase
{
    use BuildsCompany;

    public function test_saving_the_field_mapping_of_the_revenues_shows_its_message_on_the_page(): void
    {
        $company = $this->makeCompany();
        $user    = $this->makeUser('manager', $company);

        $this->actingAs($user)->from(route('company.revenues.field-mappings', $company->id))->followingRedirects()
            ->post(route('company.revenues.save-field-mappings', $company->id), ['fields' => [['key' => 'date', 'active' => true]]])
            ->assertInertia(fn ($page) => $page->where('flash.success', 'Field mapping saved successfully.'));
    }

    public function test_saving_kpis_shows_its_message_on_the_page_it_leads_to(): void
    {
        $company = $this->makeCompany();

        $this->actingAs($this->makeUser('analyst', $company))->followingRedirects()
            ->post(route('company.kpis.save-entry', $company->id), ['period_type' => 'monthly', 'period_label' => '2026-03', 'entries' => [['kpi_definition_id' => 0, 'actual' => 5, 'target' => 4, 'notes' => null]]])
            ->assertInertia(fn ($page) => $page->component('Kpi/Dashboard')->where('flash.success', 'KPI data saved successfully.'));
    }

    public function test_profitability_without_data_says_why_it_opened_another_page(): void
    {
        $company = $this->makeCompany();

        $this->actingAs($this->makeUser('manager', $company))->followingRedirects()
            ->get(route('company.profitability.index', $company->id))
            ->assertInertia(fn ($page) => $page->component('Revenues/FieldMapping')->where('flash.error', 'Upload revenues and expense data first.'));
    }

    private const DEACTIVATED = 'Your account has been deactivated. Please contact your administrator.';

    /** A signed-in user who is then switched off. */
    private function deactivatedUser(): void
    {
        $user = $this->makeUser('manager', $this->makeCompany());
        $this->actingAs($user);
        $user->forceFill(['is_active' => false])->save();
    }

    private function assertSignInPageSays(?string $reason): void
    {
        $this->followingRedirects()->get(route('dashboard'), ['Accept' => 'text/html,application/xhtml+xml'])
            ->assertInertia(fn ($page) => $page->component('Auth/Login')->where('signedOutReason', $reason));
    }

    public function test_a_deactivated_user_reads_why_on_the_sign_in_page_once(): void
    {
        $this->deactivatedUser();

        $this->assertSignInPageSays(self::DEACTIVATED);
        $this->assertSignInPageSays(null);
    }

    public function test_the_reason_waits_when_the_first_request_is_a_json_one(): void
    {
        $this->deactivatedUser();
        $this->getJson(route('dashboard'))->assertForbidden();

        $this->assertSignInPageSays(self::DEACTIVATED);
    }

    public function test_the_reason_waits_when_a_background_fetch_follows_the_redirect(): void
    {
        $this->deactivatedUser();
        $this->get(route('dashboard'), ['Accept' => '*/*'])->assertRedirect(route('login'));
        $this->get(route('login'), ['Accept' => '*/*'])->assertOk();

        $this->assertSignInPageSays(self::DEACTIVATED);
    }

    public function test_signing_in_clears_the_reason(): void
    {
        $user = $this->makeUser('manager', $this->makeCompany());

        $this->withSession(['signed_out_reason' => 'old'])->post('/login', ['email' => $user->email, 'password' => 'password']);

        $this->assertAuthenticated();
        $this->assertNull(session('signed_out_reason'));
    }

    #[DataProvider('messages')]
    public function test_every_way_of_leaving_a_message_reaches_the_page(array $session, ?string $success, ?string $error): void
    {
        $company = $this->makeCompany();

        $this->actingAs($this->makeUser('manager', $company))->withSession($session)
            ->get(route('company.sales.upload-page', $company->id))->assertOk()
            ->assertInertia(fn ($page) => $page->where('flash.success', $success)->where('flash.error', $error));
    }

    public static function messages(): array
    {
        return [
            'success'            => [['success' => 'Done'], 'Done', null],
            'error'              => [['error' => 'No'], null, 'No'],
            'flash success'      => [['flash' => ['success' => 'Done']], 'Done', null],
            'flash error'        => [['flash' => ['error' => 'No']], null, 'No'],
            'flash typed'        => [['flash' => ['type' => 'success', 'message' => 'Done']], 'Done', null],
            'flash typed error'  => [['flash' => ['type' => 'error', 'message' => 'No']], null, 'No'],
            'nothing'            => [[], null, null],
        ];
    }
}
