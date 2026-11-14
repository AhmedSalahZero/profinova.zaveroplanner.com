<?php

namespace Tests\Feature;

use Tests\TestCase;

// Replaces the Laravel starter example (it expected a public home page,
// but FinVero sends visitors straight to the login screen).
class ExampleTest extends TestCase
{
    public function test_the_home_address_sends_guests_to_login(): void
    {
        $this->get('/')->assertRedirect(route('login'));
    }

    public function test_the_login_screen_opens(): void
    {
        $this->get(route('login'))->assertStatus(200);
    }
}
