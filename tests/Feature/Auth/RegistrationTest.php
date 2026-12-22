<?php

namespace Tests\Feature\Auth;

use App\Models\Invitation;
use App\Models\Membership;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Settings;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    private array $form = ['name' => 'Robin', 'email' => 'Robin@Example.com', 'password' => 'a-long-password-1', 'password_confirmation' => 'a-long-password-1'];

    public function test_registration_is_closed_by_default_after_install(): void
    {
        // Default mode is invite-only.
        $this->get('/register')->assertNotFound();
        $this->post('/register', $this->form)->assertNotFound();
        $this->assertDatabaseCount('users', 0);
    }

    public function test_open_mode_registers_and_sends_verification_without_granting_membership(): void
    {
        Notification::fake();
        app(Settings::class)->set('registration_mode', 'open');
        Workspace::factory()->create();

        $this->get('/register')->assertOk();
        $this->post('/register', $this->form)->assertStatus(303)->assertRedirect(route('verification.notice'));

        $user = User::query()->where('email', 'robin@example.com')->firstOrFail();
        $this->assertNull($user->email_verified_at);
        $this->assertFalse($user->is_operator);
        Notification::assertSentTo($user, VerifyEmail::class);
        $this->assertSame(0, Membership::query()->where('user_id', $user->id)->count());
    }

    public function test_closed_mode_blocks_registration(): void
    {
        app(Settings::class)->set('registration_mode', 'closed');
        $this->get('/register')->assertNotFound();
    }

    public function test_invite_mode_allows_registration_only_for_the_invited_address(): void
    {
        Notification::fake();
        $workspace = Workspace::factory()->create();
        $invitation = Invitation::query()->create([
            'workspace_id' => $workspace->id, 'email' => 'guest@example.com', 'role' => 'member',
            'token_hash' => Invitation::hashToken('tok'), 'token_encrypted' => 'tok', 'expires_at' => now()->addDay(),
        ]);

        $this->get('/invitations/tok')->assertRedirect(route('invitations.accept.show'));
        $this->get('/register')->assertOk()->assertSee('guest@example.com');

        $this->post('/register', ['email' => 'other@example.com'] + $this->form)->assertSessionHasErrors('email');
        $this->post('/register', ['email' => 'guest@example.com'] + $this->form)->assertStatus(303);

        $user = User::query()->where('email', 'guest@example.com')->firstOrFail();
        $this->assertNull($user->activeMembershipFor($workspace), 'Registration alone grants no membership.');
        $this->assertNull($invitation->fresh()->accepted_at);
    }

    public function test_registration_ignores_privileged_fields(): void
    {
        Notification::fake();
        app(Settings::class)->set('registration_mode', 'open');

        $this->post('/register', $this->form + ['is_operator' => 1, 'email_verified_at' => now()->toDateTimeString(), 'current_workspace_id' => 1]);

        $user = User::query()->where('email', 'robin@example.com')->firstOrFail();
        $this->assertFalse($user->is_operator);
        $this->assertNull($user->email_verified_at);
        $this->assertNull($user->current_workspace_id);
    }

    public function test_failed_verification_email_keeps_the_account(): void
    {
        app(Settings::class)->set('registration_mode', 'open');
        config(['mail.default' => 'smtp', 'mail.mailers.smtp.host' => '127.0.0.1', 'mail.mailers.smtp.port' => 1, 'mail.mailers.smtp.timeout' => 1]);

        $this->post('/register', $this->form)->assertStatus(303);
        $this->assertDatabaseHas('users', ['email' => 'robin@example.com']);
    }
}
