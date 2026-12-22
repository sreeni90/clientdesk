<?php

namespace Tests\Feature\Checks;

use App\Enums\Role;
use App\Livewire\Workspace\Members;
use App\Livewire\Workspace\Settings;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** S-T04: hidden fields cannot raise privileges; only allowlisted fields persist. */
class PrivilegeEscalationTest extends TestCase
{
    use RefreshDatabase;

    public function test_profile_update_ignores_operator_and_verification_fields(): void
    {
        $user = User::factory()->unverified()->create();
        $user->forceFill(['email_verified_at' => now()])->save();
        $before = $user->fresh()->email_verified_at;

        $this->actingAs($user)->put('/profile', [
            'name' => 'New name', 'email' => $user->email, 'timezone' => 'UTC', 'theme' => 'dark',
            'is_operator' => 1, 'email_verified_at' => '2000-01-01 00:00:00', 'current_workspace_id' => 99, 'id' => 999,
        ])->assertStatus(303);

        $user->refresh();
        $this->assertSame('New name', $user->name);
        $this->assertFalse($user->is_operator);
        $this->assertEquals($before, $user->email_verified_at);
        $this->assertNull($user->current_workspace_id);
    }

    public function test_workspace_creation_ignores_owner_and_slug_fields(): void
    {
        $operator = User::factory()->create();
        $operator->forceFill(['is_operator' => true])->save();
        $victim = User::factory()->create();

        $this->actingAs($operator)->post('/workspaces', [
            'name' => 'Mine', 'timezone' => 'UTC', 'locale' => 'en', 'owner_user_id' => $victim->id, 'slug' => 'login',
        ])->assertStatus(303);

        $workspace = Workspace::query()->where('name', 'Mine')->firstOrFail();
        $this->assertTrue($workspace->isOwner($operator));
        $this->assertSame('mine', $workspace->slug);
    }

    public function test_member_cannot_self_promote_through_livewire_or_settings(): void
    {
        $workspace = Workspace::factory()->create();
        $member = $this->memberOf($workspace);
        $membership = $workspace->memberships()->where('user_id', $member->id)->first();

        Livewire::actingAs($member)->test(Members::class, ['workspaceId' => $workspace->id])
            ->call('changeRole', $membership->id, 'manager')->assertForbidden();

        $manager = $this->memberOf($workspace, Role::Manager);
        Livewire::actingAs($manager)->test(Settings::class, ['workspaceId' => $workspace->id])
            ->set('name', 'Still fine')->call('save');

        $this->assertSame('member', $membership->fresh()->role);
        $this->assertTrue($workspace->fresh()->isOwner($workspace->owner));
    }

    public function test_invitations_cannot_grant_the_owner_role(): void
    {
        $workspace = Workspace::factory()->create();

        Livewire::actingAs($workspace->owner)->test(Members::class, ['workspaceId' => $workspace->id])
            ->set('email', 'x@example.com')->set('role', 'owner')->call('invite')->assertHasErrors('role');
        $this->assertDatabaseCount('invitations', 0);
    }

    public function test_operator_settings_are_operator_only(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->get('/operator')->assertNotFound();
        $this->actingAs($user)->put('/operator', ['registration_mode' => 'open', 'workspace_creation' => 'verified'])->assertNotFound();
    }
}
