<?php

namespace Tests\Feature\Workspaces;

use App\Enums\Role;
use App\Livewire\Workspace\Members;
use App\Mail\InvitationMail;
use App\Models\Delivery;
use App\Models\Invitation;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Tests\TestCase;

class InvitationTest extends TestCase
{
    use RefreshDatabase;

    private function invite(Workspace $workspace, string $email = 'new@example.com', string $role = 'member'): Invitation
    {
        Livewire::actingAs($workspace->owner)
            ->test(Members::class, ['workspaceId' => $workspace->id])
            ->set('email', $email)->set('role', $role)
            ->call('invite')
            ->assertHasNoErrors();

        return Invitation::query()->latest('id')->firstOrFail();
    }

    private function tokenFromMail(): string
    {
        $token = null;
        Mail::assertSent(InvitationMail::class, function (InvitationMail $mail) use (&$token) {
            preg_match('#/invitations/([A-Za-z0-9]+)#', $mail->render(), $m);
            $token = $m[1] ?? null;

            return true;
        });

        return $token;
    }

    public function test_owner_invites_and_the_email_carries_a_working_link(): void
    {
        Mail::fake();
        $workspace = Workspace::factory()->create();
        $invitation = $this->invite($workspace, 'New@Example.com', 'manager');

        $this->assertSame('new@example.com', $invitation->email);
        $this->assertSame(64, strlen($invitation->token_hash));
        $this->assertDatabaseHas('deliveries', ['event_key' => 'invitation:'.$invitation->id, 'state' => Delivery::SENT]);

        $token = $this->tokenFromMail();
        $this->assertSame($invitation->token_hash, Invitation::hashToken($token));
        $this->assertNotSame($token, $invitation->getRawOriginal('token_encrypted'), 'Token is encrypted at rest.');
    }

    public function test_invited_user_accepts_once_with_the_matching_verified_address(): void
    {
        Mail::fake();
        $workspace = Workspace::factory()->create();
        $this->invite($workspace, 'pat@example.com', 'manager');
        $token = $this->tokenFromMail();
        $pat = User::factory()->create(['email' => 'pat@example.com']);

        $this->actingAs($pat)->get('/invitations/'.$token)
            ->assertRedirect(route('invitations.accept.show'))
            ->assertHeader('Referrer-Policy', 'no-referrer');
        $this->actingAs($pat)->get('/invitation')->assertOk()->assertSee('Accept invitation')->assertDontSee($token);

        $this->actingAs($pat)->post('/invitation')->assertStatus(303)->assertRedirect(route('workspaces.show', $workspace->slug));
        $this->assertSame(Role::Manager, $workspace->roleOf($pat));

        // Repeating the request creates nothing new (S-T05 idempotency).
        $this->actingAs($pat)->withSession(['invitation.id' => Invitation::query()->first()->id])->post('/invitation')->assertStatus(303);
        $this->assertSame(1, $workspace->memberships()->where('user_id', $pat->id)->count());
        $this->assertSame(1, $workspace->activityLogs()->where('event', 'member.joined')->count());

        // The link cannot be used again.
        $this->get('/invitations/'.$token)->assertNotFound();
    }

    public function test_a_different_or_unverified_account_cannot_accept(): void
    {
        Mail::fake();
        $workspace = Workspace::factory()->create();
        $invitation = $this->invite($workspace, 'pat@example.com');

        $mallory = User::factory()->create(['email' => 'mallory@example.com']);
        $this->actingAs($mallory)->withSession(['invitation.id' => $invitation->id])->post('/invitation')->assertNotFound();

        $unverified = User::factory()->unverified()->create(['email' => 'pat@example.com']);
        $this->actingAs($unverified)->withSession(['invitation.id' => $invitation->id])->post('/invitation')
            ->assertRedirect(route('verification.notice'));

        $this->assertNull($invitation->fresh()->accepted_at);
        $this->assertSame(1, $workspace->memberships()->count());
    }

    public function test_expired_and_revoked_invitations_fail_without_cron(): void
    {
        Mail::fake();
        $workspace = Workspace::factory()->create();
        $invitation = $this->invite($workspace, 'pat@example.com');
        $token = $this->tokenFromMail();
        $pat = User::factory()->create(['email' => 'pat@example.com']);

        $this->travel(8)->days();
        $this->get('/invitations/'.$token)->assertNotFound();
        $this->actingAs($pat)->withSession(['invitation.id' => $invitation->id])->post('/invitation')->assertNotFound();
        $this->travelBack();

        $invitation->forceFill(['revoked_at' => now()])->save();
        $this->get('/invitations/'.$token)->assertNotFound();
        $this->assertNull($pat->activeMembershipFor($workspace));
    }

    public function test_re_inviting_replaces_the_open_invitation_and_members_cannot_be_invited_twice(): void
    {
        Mail::fake();
        $workspace = Workspace::factory()->create();
        $first = $this->invite($workspace, 'pat@example.com');
        $second = $this->invite($workspace, 'pat@example.com');

        $this->assertNotNull($first->fresh()->revoked_at);
        $this->assertNull($second->fresh()->revoked_at);

        $member = $this->memberOf($workspace);
        Livewire::actingAs($workspace->owner)->test(Members::class, ['workspaceId' => $workspace->id])
            ->set('email', $member->email)->call('invite')->assertHasErrors('email');
    }

    public function test_only_the_owner_can_invite(): void
    {
        $workspace = Workspace::factory()->create();
        $manager = $this->memberOf($workspace, Role::Manager);

        Livewire::actingAs($manager)->test(Members::class, ['workspaceId' => $workspace->id])
            ->set('email', 'x@example.com')->call('invite')->assertForbidden();
        $this->assertDatabaseCount('invitations', 0);
    }

    public function test_previously_revoked_member_can_rejoin_by_invitation(): void
    {
        Mail::fake();
        $workspace = Workspace::factory()->create();
        $pat = $this->memberOf($workspace, Role::Member, ['email' => 'pat@example.com']);
        $workspace->memberships()->where('user_id', $pat->id)->update(['revoked_at' => now()]);

        $invitation = $this->invite($workspace, 'pat@example.com', 'manager');
        $this->actingAs($pat)->withSession(['invitation.id' => $invitation->id])->post('/invitation')->assertStatus(303);

        $this->assertSame(Role::Manager, $workspace->roleOf($pat));
    }
}
