<?php

namespace Tests\Feature\Checks;

use App\Livewire\Workspace\Members;
use App\Mail\InvitationMail;
use App\Models\Delivery;
use App\Models\Invitation;
use App\Models\Workspace;
use App\Support\Scheduler;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Tests\TestCase;

/** S-T06: with SMTP and cron disabled, saved work survives and pending delivery is visible. */
class MailAndCronOutageTest extends TestCase
{
    use RefreshDatabase;

    private function breakSmtp(): void
    {
        config([
            'mail.default' => 'smtp',
            'mail.mailers.smtp.host' => '127.0.0.1',
            'mail.mailers.smtp.port' => 1,
            'mail.mailers.smtp.timeout' => 1,
        ]);
        Mail::purge('smtp');
    }

    public function test_invitation_is_saved_and_shown_as_pending_when_smtp_fails(): void
    {
        $this->breakSmtp();
        $workspace = Workspace::factory()->create();

        Livewire::actingAs($workspace->owner)->test(Members::class, ['workspaceId' => $workspace->id])
            ->set('email', 'pat@example.com')->call('invite')->assertHasNoErrors()
            ->assertSee('Email not sent yet');

        $invitation = Invitation::query()->firstOrFail();
        $delivery = Delivery::query()->where('event_key', 'invitation:'.$invitation->id)->firstOrFail();
        $this->assertSame(Delivery::PENDING, $delivery->state);
        $this->assertSame(1, $delivery->tries);
        $this->assertNotNull($delivery->last_error_code);
        $this->assertTrue($invitation->isPending(), 'The business record is kept.');

        // The dashboard counts it and warns that timed work is paused.
        $this->actingAs($workspace->owner)->get(route('workspaces.show', $workspace->slug))
            ->assertSee('Scheduled tasks are not running')
            ->assertSeeInOrder(['Emails waiting', '1']);
    }

    public function test_owner_retries_after_mail_is_fixed_without_duplicating_the_invitation(): void
    {
        $this->breakSmtp();
        $workspace = Workspace::factory()->create();
        Livewire::actingAs($workspace->owner)->test(Members::class, ['workspaceId' => $workspace->id])
            ->set('email', 'pat@example.com')->call('invite');
        $delivery = Delivery::query()->firstOrFail();

        Mail::fake();
        $this->actingAs($workspace->owner)->post(route('deliveries.retry', [$workspace->slug, $delivery->id]))->assertStatus(303);

        Mail::assertSent(InvitationMail::class, 1);
        $this->assertSame(Delivery::SENT, $delivery->fresh()->state);
        $this->assertSame(1, Invitation::query()->count());
        $this->assertSame(1, Delivery::query()->count());

        // A second retry of a sent delivery is refused; nothing is sent twice.
        $this->actingAs($workspace->owner)->post(route('deliveries.retry', [$workspace->slug, $delivery->id]))->assertNotFound();
        Mail::assertSent(InvitationMail::class, 1);
    }

    public function test_cron_retries_due_deliveries_and_cancels_stale_ones(): void
    {
        $this->breakSmtp();
        $workspace = Workspace::factory()->create();
        Livewire::actingAs($workspace->owner)->test(Members::class, ['workspaceId' => $workspace->id])
            ->set('email', 'pat@example.com')->call('invite')
            ->set('email', 'sam@example.com')->call('invite');
        [$first, $second] = Delivery::query()->orderBy('id')->get()->all();

        // Revoking the second invitation means its email should never go out.
        Invitation::query()->whereKey($second->subject_id)->update(['revoked_at' => now()]);

        Mail::fake();
        $this->travel(5)->minutes();
        Artisan::call('deliveries:retry');

        $this->assertSame(Delivery::SENT, $first->fresh()->state);
        $this->assertSame(Delivery::CANCELLED, $second->fresh()->state);
        Mail::assertSent(InvitationMail::class, 1);
    }

    public function test_deliveries_stop_after_the_configured_number_of_tries(): void
    {
        $this->breakSmtp();
        config(['starter.deliveries.max_tries' => 2]);
        $workspace = Workspace::factory()->create();
        Livewire::actingAs($workspace->owner)->test(Members::class, ['workspaceId' => $workspace->id])
            ->set('email', 'pat@example.com')->call('invite');

        $this->travel(2)->hours();
        Artisan::call('deliveries:retry');

        $delivery = Delivery::query()->firstOrFail();
        $this->assertSame(Delivery::FAILED, $delivery->state);
        $this->assertSame(2, $delivery->tries);
    }

    public function test_scheduler_heartbeat_marks_timed_work_as_running(): void
    {
        $this->assertFalse(Scheduler::isRunning());
        Artisan::call('starter:heartbeat');
        $this->assertTrue(Scheduler::isRunning());

        $this->travel(11)->minutes();
        $this->assertFalse(Scheduler::isRunning());
    }

    public function test_purge_removes_only_old_unaccepted_invitations(): void
    {
        $workspace = Workspace::factory()->create();
        $base = ['workspace_id' => $workspace->id, 'email' => 'a@example.com', 'role' => 'member', 'token_encrypted' => 't'];
        Invitation::query()->create($base + ['token_hash' => str_repeat('a', 64), 'expires_at' => now()->subDays(40)]);
        Invitation::query()->create($base + ['token_hash' => str_repeat('b', 64), 'expires_at' => now()->addDay()]);

        Artisan::call('invitations:purge');
        $this->assertSame(1, Invitation::query()->count());
    }
}
