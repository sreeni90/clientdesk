<?php

namespace Tests\Feature\Workspaces;

use App\Enums\Role;
use App\Livewire\Workspace\Members;
use App\Livewire\Workspace\Settings;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Tests\TestCase;

class MembershipTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_changes_roles_and_revokes_members(): void
    {
        $workspace = Workspace::factory()->create();
        $member = $this->memberOf($workspace);
        $membership = $workspace->memberships()->where('user_id', $member->id)->first();

        Livewire::actingAs($workspace->owner)->test(Members::class, ['workspaceId' => $workspace->id])
            ->call('changeRole', $membership->id, 'manager')->assertHasNoErrors()
            ->call('revoke', $membership->id)->assertHasNoErrors();

        $this->assertNotNull($membership->fresh()->revoked_at);
        $this->assertNull($workspace->roleOf($member));
        $this->assertDatabaseHas('activity_logs', ['workspace_id' => $workspace->id, 'event' => 'member.role_changed']);
        $this->assertDatabaseHas('activity_logs', ['workspace_id' => $workspace->id, 'event' => 'member.revoked']);
    }

    public function test_owner_role_cannot_be_changed_or_removed_and_owner_is_not_a_storable_role(): void
    {
        $workspace = Workspace::factory()->create();
        $ownerMembership = $workspace->memberships()->where('user_id', $workspace->owner_user_id)->first();
        $member = $this->memberOf($workspace);
        $membership = $workspace->memberships()->where('user_id', $member->id)->first();

        Livewire::actingAs($workspace->owner)->test(Members::class, ['workspaceId' => $workspace->id])
            ->call('revoke', $ownerMembership->id)->assertHasErrors('member')
            ->call('changeRole', $ownerMembership->id, 'member')->assertHasErrors('role')
            ->call('changeRole', $membership->id, 'owner')->assertHasErrors('role');

        $this->assertSame('member', $membership->fresh()->role);
        $this->assertTrue($workspace->fresh()->isOwner($workspace->owner));
    }

    public function test_managers_and_members_cannot_manage_memberships(): void
    {
        $workspace = Workspace::factory()->create();
        $manager = $this->memberOf($workspace, Role::Manager);
        $member = $this->memberOf($workspace);
        $target = $workspace->memberships()->where('user_id', $member->id)->first();

        Livewire::actingAs($manager)->test(Members::class, ['workspaceId' => $workspace->id])
            ->call('changeRole', $target->id, 'manager')->assertForbidden();
        Livewire::actingAs($member)->test(Members::class, ['workspaceId' => $workspace->id])
            ->call('revoke', $target->id)->assertForbidden();

        $this->assertSame('member', $target->fresh()->role);
        $this->assertNull($target->fresh()->revoked_at);
    }

    /** S-T03: a member removed while a Livewire screen is open loses access on the next action. */
    public function test_removed_member_with_an_open_livewire_screen_loses_access(): void
    {
        $workspace = Workspace::factory()->create();
        $manager = $this->memberOf($workspace, Role::Manager);

        $screen = Livewire::actingAs($manager)->test(Settings::class, ['workspaceId' => $workspace->id]);
        $screen->assertSet('name', $workspace->name);

        $workspace->memberships()->where('user_id', $manager->id)->update(['revoked_at' => now()]);

        // The next Livewire request, carrying both the change and the save, is
        // refused as not found while hydrating, before any action runs.
        $screen->update(
            calls: [['method' => 'save', 'params' => [], 'path' => '']],
            updates: ['name' => 'Hijacked'],
        )->assertNotFound();
        $this->assertNotSame('Hijacked', $workspace->fresh()->name);

        // The full page and an export are refused as well.
        $this->actingAs($manager)->get(route('workspaces.settings', $workspace->slug))->assertNotFound();
        $this->actingAs($manager)->get(route('activity.export', $workspace->slug))->assertNotFound();
    }

    public function test_demoted_manager_loses_manager_actions_immediately(): void
    {
        $workspace = Workspace::factory()->create();
        $manager = $this->memberOf($workspace, Role::Manager);
        $screen = Livewire::actingAs($manager)->test(Settings::class, ['workspaceId' => $workspace->id]);

        $workspace->memberships()->where('user_id', $manager->id)->update(['role' => 'member']);

        $screen->set('name', 'Changed')->call('save')->assertForbidden();
        $this->assertNotSame('Changed', $workspace->fresh()->name);
    }

    public function test_locked_workspace_id_cannot_be_tampered_with(): void
    {
        $mine = Workspace::factory()->create();
        $theirs = Workspace::factory()->create();
        $manager = $this->memberOf($mine, Role::Manager);

        $this->expectException(CannotUpdateLockedPropertyException::class);
        Livewire::actingAs($manager)->test(Settings::class, ['workspaceId' => $mine->id])->set('workspaceId', $theirs->id);
    }

    public function test_manager_saves_workspace_settings(): void
    {
        $workspace = Workspace::factory()->create();
        $manager = $this->memberOf($workspace, Role::Manager);

        Livewire::actingAs($manager)->test(Settings::class, ['workspaceId' => $workspace->id])
            ->set('name', 'Renamed')->set('timezone', 'Europe/Berlin')->call('save')->assertHasNoErrors()
            ->set('timezone', 'Mars/Base')->call('save')->assertHasErrors('timezone');

        $this->assertSame('Renamed', $workspace->fresh()->name);
        $this->assertSame('Europe/Berlin', $workspace->fresh()->timezone);
    }

    public function test_members_page_renders_for_every_role(): void
    {
        $workspace = Workspace::factory()->create();
        $member = $this->memberOf($workspace);

        $this->actingAs($member)->get(route('workspaces.members', $workspace->slug))->assertOk()->assertDontSee('Invite someone');
        $this->actingAs($workspace->owner)->get(route('workspaces.members', $workspace->slug))->assertOk()->assertSee('Invite someone');
    }
}
