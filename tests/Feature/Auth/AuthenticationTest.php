<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_screen_can_be_rendered(): void
    {
        $response = $this->get('/login');

        $response->assertStatus(200);
    }

    public function test_users_can_authenticate_using_the_login_screen(): void
    {
        $user = User::factory()->create();

        $response = $this->post('/login', [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $this->assertAuthenticated();
        $response->assertRedirect(route('dashboard', absolute: false));
    }

    public function test_users_can_not_authenticate_with_invalid_password(): void
    {
        $user = User::factory()->create();

        $this->post('/login', [
            'email' => $user->email,
            'password' => 'wrong-password',
        ]);

        $this->assertGuest();
    }

    public function test_users_can_logout(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post('/logout');

        $this->assertGuest();
        $response->assertRedirect('/');
    }

    public function test_the_saved_dark_theme_is_set_before_first_paint_on_app_pages_only(): void
    {
        $this->get('/login')->assertOk()->assertDontSee("localStorage.getItem('fv_theme')", false);

        $html = $this->actingAs(User::factory()->create())->get('/profile')->assertOk()->getContent();

        $script = strpos($html, "localStorage.getItem('fv_theme')");
        $this->assertNotFalse($script, 'An app page sets the saved theme itself.');
        $this->assertLessThan(strpos($html, '<body'), $script);
        $this->assertLessThan(strpos($html, 'rel="stylesheet" href="'.url('build')) ?: PHP_INT_MAX, $script);
    }
}
