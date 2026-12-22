<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    public function test_reset_request_does_not_reveal_whether_an_account_exists(): void
    {
        Notification::fake();
        $user = User::factory()->create();

        $known = $this->post('/forgot-password', ['email' => $user->email]);
        $unknown = $this->post('/forgot-password', ['email' => 'nobody@example.com']);

        $this->assertSame($known->getSession()->get('status'), $unknown->getSession()->get('status'));
        Notification::assertSentTo($user, ResetPassword::class);
    }

    public function test_password_can_be_reset_with_the_emailed_token(): void
    {
        Notification::fake();
        $user = User::factory()->create();
        $this->post('/forgot-password', ['email' => $user->email]);

        Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $notification) use ($user) {
            // The token moves from the link into the session, then out of the address bar.
            $this->get('/reset-password/'.$notification->token.'?email='.urlencode($user->email))
                ->assertRedirect(route('password.reset.form'))
                ->assertHeader('Referrer-Policy', 'no-referrer');

            $this->get('/reset-password')->assertOk()->assertDontSee($notification->token);

            $this->post('/reset-password', ['email' => $user->email, 'password' => 'brand-new-password-2', 'password_confirmation' => 'brand-new-password-2'])
                ->assertStatus(303)->assertRedirect(route('login'));

            return true;
        });

        $this->assertTrue(Hash::check('brand-new-password-2', $user->fresh()->password));
    }

    public function test_reset_without_a_token_is_refused(): void
    {
        $user = User::factory()->create();
        $this->post('/reset-password', ['email' => $user->email, 'password' => 'brand-new-password-2', 'password_confirmation' => 'brand-new-password-2'])
            ->assertRedirect(route('password.request'));
        $this->assertTrue(Hash::check('password', $user->fresh()->password));
    }
}
