<?php

namespace Tests\Feature\Workspaces;

use App\Enums\Role;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OwnershipTransferTest extends TestCase
{
    use RefreshDatabase;

    public function test_transfer_requires_recent_password_confirmation(): void
    {
        $workspace = Workspace::factory()->create();
        $successor = $this->memberOf($workspace);
        $membership = $workspace->memberships()->where('user_id', $successor->id)->first();

        $this->actingAs($workspace->owner)->post(route('workspaces.transfer', $workspace->slug), ['successor' => $membership->id])
            ->assertRedirect(route('password.confirm'));
        $this->assertFalse($workspace->fresh()->isOwner($successor));
    }

    public function test_owner_transfers_to_a_verified_member_and_stays_as_manager(): void
    {
        $workspace = Workspace::factory()->create();
        $owner = $workspace->owner;
        $successor = $this->memberOf($workspace);
        $membership = $workspace->memberships()->where('user_id', $successor->id)->first();

        $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()])
            ->post(route('workspaces.transfer', $workspace->slug), ['successor' => $membership->id])->assertStatus(303);

        $workspace->refresh();
        $this->assertTrue($workspace->isOwner($successor));
        $this->assertSame(Role::Manager, $workspace->roleOf($owner));
        $this->assertSame(Role::Owner, $workspace->roleOf($successor));
        $this->assertDatabaseHas('activity_logs', ['workspace_id' => $workspace->id, 'event' => 'workspace.ownership_transferred']);
    }

    public function test_unverified_revoked_or_foreign_successors_are_refused(): void
    {
        $workspace = Workspace::factory()->create();
        $other = Workspace::factory()->create();
        $unverified = $this->memberOf($workspace, Role::Member, ['email_verified_at' => null]);
        $revoked = $this->memberOf($workspace);
        $workspace->memberships()->where('user_id', $revoked->id)->update(['revoked_at' => now()]);
        $outsider = $this->memberOf($other);

        $ids = [
            $workspace->memberships()->where('user_id', $unverified->id)->value('id'),
            $workspace->memberships()->where('user_id', $revoked->id)->value('id'),
            $other->memberships()->where('user_id', $outsider->id)->value('id'),
        ];

        foreach ($ids as $id) {
            $this->actingAs($workspace->owner)->withSession(['auth.password_confirmed_at' => time()])
                ->post(route('workspaces.transfer', $workspace->slug), ['successor' => $id])->assertSessionHasErrors('successor');
        }

        $this->assertTrue($workspace->fresh()->isOwner($workspace->owner));
    }

    public function test_managers_cannot_transfer_ownership(): void
    {
        $workspace = Workspace::factory()->create();
        $manager = $this->memberOf($workspace, Role::Manager);
        $membership = $workspace->memberships()->where('user_id', $manager->id)->first();

        $this->actingAs($manager)->withSession(['auth.password_confirmed_at' => time()])
            ->post(route('workspaces.transfer', $workspace->slug), ['successor' => $membership->id])->assertForbidden();
        $this->assertFalse($workspace->fresh()->isOwner($manager));
    }
}
