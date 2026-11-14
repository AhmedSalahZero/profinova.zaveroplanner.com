<?php

namespace Tests\Feature;

use App\Services\CompanySubscriptionService;
use Tests\Concerns\BuildsCompany;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  FinVero NBFS — Company subscription
//  Location: tests/Feature/SubscriptionTest.php
//  End date maths, "expiring soon" warning, and the rule that users of
//  an expired company are signed out. The super admin is never blocked.
//  "Today" is frozen at 2026-06-15 so results never depend on the date
//  you run the tests.
// ══════════════════════════════════════════════════════════════════
class SubscriptionTest extends TestCase
{
    use BuildsCompany;

    private CompanySubscriptionService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(now()->setDate(2026, 6, 15)->startOfDay());
        config()->set('subscription.warning_days', 30);
        config()->set('subscription.expired_message', 'Your subscription has expired.');
        $this->service = app(CompanySubscriptionService::class);
    }

    public function test_end_date_is_start_plus_the_months(): void
    {
        $this->assertSame('2027-03-15', $this->service->calculateEndDate('2026-03-15', 12)->toDateString());
        $this->assertSame('2026-09-01', $this->service->calculateEndDate('2026-03-01', 6)->toDateString());
    }

    public function test_end_date_does_not_overflow_into_the_next_month(): void
    {
        $this->assertSame('2026-02-28', $this->service->calculateEndDate('2026-01-31', 1)->toDateString());
    }

    public function test_no_end_date_means_never_expires(): void
    {
        $company = $this->makeCompany();

        $this->assertNull($this->service->remainingDays($company));
        $this->assertFalse($this->service->isExpired($company));
        $this->assertFalse($this->service->isExpiringSoon($company));
    }

    public function test_remaining_days_are_counted_from_today(): void
    {
        $company = $this->makeCompany(['subscription_end_date' => '2026-06-25']);

        $this->assertSame(10, $this->service->remainingDays($company));
    }

    public function test_the_last_day_is_still_valid(): void
    {
        $company = $this->makeCompany(['subscription_end_date' => '2026-06-15']);

        $this->assertSame(0, $this->service->remainingDays($company));
        $this->assertFalse($this->service->isExpired($company));
        $this->assertTrue($this->service->isExpiringSoon($company));
    }

    public function test_the_day_after_the_end_date_is_expired(): void
    {
        $company = $this->makeCompany(['subscription_end_date' => '2026-06-14']);

        $this->assertSame(-1, $this->service->remainingDays($company));
        $this->assertTrue($this->service->isExpired($company));
        $this->assertFalse($this->service->isExpiringSoon($company));
    }

    public function test_expiring_soon_uses_the_warning_days(): void
    {
        $soon = $this->makeCompany(['subscription_end_date' => '2026-07-15']);   // 30 days left
        $far  = $this->makeCompany(['subscription_end_date' => '2026-07-16']);   // 31 days left

        $this->assertTrue($this->service->isExpiringSoon($soon));
        $this->assertFalse($this->service->isExpiringSoon($far));
    }

    public function test_status_summary(): void
    {
        $status = $this->service->status($this->makeCompany(['subscription_end_date' => '2026-06-20']));

        $this->assertSame(5, $status['remaining_days']);
        $this->assertSame(30, $status['warning_days']);
        $this->assertFalse($status['is_expired']);
        $this->assertTrue($status['is_expiring_soon']);
    }

    public function test_null_company_is_safe(): void
    {
        $this->assertNull($this->service->remainingDays(null));
        $this->assertFalse($this->service->isExpired(null));
    }

    public function test_user_of_an_expired_company_is_signed_out(): void
    {
        $company = $this->makeCompany(['subscription_end_date' => '2026-06-01']);
        $user    = $this->makeUser('manager', $company);

        $this->actingAs($user)->get(route('dashboard'))->assertRedirect(route('login'));

        $this->assertGuest();
    }

    public function test_expired_company_gets_a_clear_message_for_json_requests(): void
    {
        $company = $this->makeCompany(['subscription_end_date' => '2026-06-01']);
        $user    = $this->makeUser('manager', $company);

        $this->actingAs($user)->getJson(route('dashboard'))
            ->assertStatus(403)
            ->assertJson(['message' => 'Your subscription has expired.']);
    }

    public function test_user_of_an_active_company_is_not_signed_out(): void
    {
        $company = $this->makeCompany(['subscription_end_date' => '2026-12-31']);
        $user    = $this->makeUser('manager', $company);

        $response = $this->actingAs($user)->get(route('dashboard'));

        $this->assertNotSame(route('login'), $response->headers->get('Location'));
        $this->assertAuthenticatedAs($user);
    }

    public function test_super_admin_is_never_blocked(): void
    {
        $admin = $this->makeSuperAdmin();

        $response = $this->actingAs($admin)->get(route('dashboard'));

        $this->assertNotSame(route('login'), $response->headers->get('Location'));
        $this->assertAuthenticatedAs($admin);
    }
}
