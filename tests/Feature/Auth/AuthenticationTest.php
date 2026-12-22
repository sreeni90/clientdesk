<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_screen_renders(): void
    {
        $this->get('/login')->assertOk()->assertSee('Sign in');
    }

    public function test_user_can_sign_in_with_normalized_email_and_session_is_regenerated(): void
    {
        $user = User::factory()->create(['email' => 'pat@example.com']);
        $this->get('/login');
        $before = session()->getId();

        $this->post('/login', ['email' => '  PAT@Example.com ', 'password' => 'password'])
            ->assertStatus(303)->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($user);
        $this->assertNotSame($before, session()->getId());
    }

    public function test_wrong_password_is_rejected_and_throttled(): void
    {
        $this->freezeTime();
        $user = User::factory()->create();

        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['email' => $user->email, 'password' => 'wrong'])->assertSessionHasErrors('email');
        }

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])
            ->assertSessionHasErrors(['email' => 'Too many sign-in attempts. Try again in 60 seconds.']);
        $this->assertGuest();
    }

    public function test_logout_invalidates_the_session(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post('/logout')->assertStatus(303)->assertRedirect('/');
        $this->assertGuest();
    }

    public function test_protected_pages_reject_guests_and_unverified_accounts(): void
    {
        $this->get('/dashboard')->assertRedirect('/login');

        $unverified = User::factory()->unverified()->create();
        $this->actingAs($unverified)->get('/dashboard')->assertRedirect(route('verification.notice'));
        $this->actingAs($unverified)->get('/profile')->assertRedirect(route('verification.notice'));
    }
}
