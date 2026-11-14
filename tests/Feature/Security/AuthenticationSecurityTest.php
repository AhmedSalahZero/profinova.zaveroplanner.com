<?php

namespace Tests\Feature\Security;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\Group;
use Tests\Concerns\BuildsCompany;
use Tests\Feature\Security\Support\AttacksFinVero;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  FinVero NBFS — SECURITY ATTACK: signing in and registering
//  Location: tests/Feature/Security/AuthenticationSecurityTest.php
// ══════════════════════════════════════════════════════════════════
#[Group('security')]
class AuthenticationSecurityTest extends TestCase
{
    use AttacksFinVero;
    use BuildsCompany;

    public function test_repeated_wrong_passwords_lock_the_sign_in_for_a_while(): void
    {
        $user = $this->makeUser('analyst');

        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['email' => $user->email, 'password' => 'wrong-'.$i]);
        }

        $sixth = $this->post('/login', ['email' => $user->email, 'password' => 'password']);

        $sixth->assertSessionHasErrors('email');
        $this->assertGuest();   // a correct password must still fail after five wrong ones in a row (lockout)
    }

    public function test_a_wrong_password_and_an_unknown_email_get_the_same_answer(): void
    {
        $user = $this->makeUser('analyst');

        $this->post('/login', ['email' => $user->email, 'password' => 'nope-nope']);
        $messageForWrong = session('errors')->first('email');

        $this->post('/login', ['email' => 'nobody'.uniqid().'@example.test', 'password' => 'nope-nope']);
        $messageForUnknown = session('errors')->first('email');

        $this->assertNotSame('', $messageForWrong);
        $this->assertSame($messageForWrong, $messageForUnknown, 'The sign-in form answers differently for a real and an unknown email.');
    }

    public function test_a_deactivated_user_can_not_sign_in_even_with_the_right_password(): void
    {
        $user = $this->makeUser('analyst', null, ['is_active' => false]);

        $this->post('/login', ['email' => $user->email, 'password' => 'password']);

        $this->assertGuest();
    }

    public function test_a_user_of_a_deactivated_company_can_not_sign_in(): void
    {
        $company = $this->makeCompany(['is_active' => false]);
        $user = $this->makeUser('company_admin', $company);

        $this->post('/login', ['email' => $user->email, 'password' => 'password']);

        $this->assertGuest();
    }

    public function test_the_password_reset_form_does_not_reveal_which_emails_have_an_account(): void
    {
        Notification::fake();
        $user = $this->makeUser('analyst');

        $known = $this->post('/forgot-password', ['email' => $user->email]);
        $unknown = $this->post('/forgot-password', ['email' => 'ghost'.uniqid().'@example.test']);

        $known->assertSessionHasNoErrors();
        $statusForKnown = session('status');
        $unknown->assertSessionHasNoErrors();
        $this->assertSame($statusForKnown, session('status'), 'The reset form answers differently for a real and an unknown email.');
        Notification::assertSentToTimes($user, ResetPassword::class, 1);
        Notification::assertCount(1);
    }

    public function test_a_reset_token_can_not_be_reused(): void
    {
        $user = $this->makeUser('analyst');
        $token = \Illuminate\Support\Facades\Password::createToken($user);

        $payload = ['token' => $token, 'email' => $user->email, 'password' => 'Brand-New-Passw0rd!', 'password_confirmation' => 'Brand-New-Passw0rd!'];
        $this->post('/reset-password', $payload)->assertSessionHasNoErrors();
        $second = $this->post('/reset-password', array_merge($payload, ['password' => 'Another-Passw0rd!', 'password_confirmation' => 'Another-Passw0rd!']));

        $second->assertSessionHasErrors('email');
    }

    public function test_passwords_are_stored_hashed_never_as_typed(): void
    {
        $user = $this->makeUser('analyst', null, ['password' => 'PlainText-Passw0rd!']);

        $stored = \Illuminate\Support\Facades\DB::table('users')->where('id', $user->id)->value('password');

        $this->assertNotSame('PlainText-Passw0rd!', $stored);
        $this->assertTrue(\Illuminate\Support\Facades\Hash::check('PlainText-Passw0rd!', $stored));
    }

    public function test_the_login_page_never_sends_a_password_hash_to_the_browser(): void
    {
        $user = $this->makeUser('analyst');

        $body = (string) $this->actingAs($user)->get('/dashboard')->getContent();

        $this->assertStringNotContainsString($user->password, $body);
        $this->assertStringNotContainsString('remember_token', $body);
    }

    /* ── no public sign-up ────────────────────────────────────────── */

    public function test_a_stranger_can_not_create_an_account(): void
    {
        $before = User::count();

        $this->get('/register')->assertNotFound();
        $this->post('/register', [
            'name' => 'Stranger', 'email' => 'stranger@example.test',
            'password' => 'Str0ng-Passw0rd!', 'password_confirmation' => 'Str0ng-Passw0rd!',
            'role' => 'company_admin', 'is_super_admin' => true,
        ])->assertStatus(404);

        $this->assertSame($before, User::count());
        $this->assertGuest();
    }

    public function test_a_guest_is_sent_to_login_not_shown_data(): void
    {
        $company = $this->makeCompany();

        $this->get("/companies/{$company->id}/financial-studies")->assertRedirect('/login');
        $this->get('/dashboard')->assertRedirect('/login');
    }

    public function test_logging_out_ends_the_session(): void
    {
        $user = $this->makeUser('analyst');

        $this->actingAs($user)->post('/logout');

        $this->assertGuest();
    }
}
