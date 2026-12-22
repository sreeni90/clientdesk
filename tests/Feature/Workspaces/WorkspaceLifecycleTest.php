<?php

namespace Tests\Feature\Workspaces;

use App\Enums\Role;
use App\Models\ActivityLog;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WorkspaceLifecycleTest extends TestCase
{
    use RefreshDatabase;

    public function test_operator_creates_a_workspace_and_becomes_owner(): void
    {
        $operator = User::factory()->create();
        $operator->forceFill(['is_operator' => true])->save();

        $this->actingAs($operator)->post('/workspaces', ['name' => 'Acme Studio', 'timezone' => 'Asia/Kolkata', 'locale' => 'en'])
            ->assertStatus(303);

        $workspace = Workspace::query()->where('name', 'Acme Studio')->firstOrFail();
        $this->assertSame('acme-studio', $workspace->slug);
        $this->assertTrue($workspace->isOwner($operator));
        $this->assertSame(Role::Owner, $workspace->roleOf($operator));
        $this->assertDatabaseHas('activity_logs', ['workspace_id' => $workspace->id, 'event' => 'workspace.created']);
    }

    public function test_workspace_creation_follows_the_installation_setting(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->get('/workspaces/create')->assertForbidden();
        $this->actingAs($user)->post('/workspaces', ['name' => 'Nope', 'timezone' => 'UTC', 'locale' => 'en'])->assertForbidden();

        app(Settings::class)->set('workspace_creation', 'verified');
        $this->actingAs($user)->post('/workspaces', ['name' => 'Allowed', 'timezone' => 'UTC', 'locale' => 'en'])->assertStatus(303);
    }

    public function test_reserved_and_duplicate_slugs_get_a_unique_value(): void
    {
        $this->assertSame('login-team', Workspace::uniqueSlugFrom('Login'));
        Workspace::factory()->create(['slug' => 'acme']);
        $this->assertSame('acme-2', Workspace::uniqueSlugFrom('ACME'));
    }

    public function test_dashboard_redirects_to_the_current_workspace(): void
    {
        $workspace = Workspace::factory()->create();
        $this->actingAs($workspace->owner)->get('/dashboard')->assertRedirect(route('workspaces.show', $workspace->slug));

        $loner = User::factory()->create();
        $this->actingAs($loner)->get('/dashboard')->assertOk()->assertSee('not a member of any workspace');
    }

    public function test_switching_only_reaches_workspaces_with_an_active_membership(): void
    {
        $a = Workspace::factory()->create();
        $b = Workspace::factory()->create();
        $user = $this->memberOf($a);
        $this->memberOf($b, Role::Member, [])->delete(); // unrelated

        $this->actingAs($user)->post('/workspaces/switch', ['workspace' => $b->slug])->assertNotFound();
        $this->assertNotSame($b->id, $user->fresh()->current_workspace_id);

        $this->actingAs($user)->post('/workspaces/switch', ['workspace' => $a->slug])->assertRedirect(route('workspaces.show', $a->slug));
        $this->assertSame($a->id, $user->fresh()->current_workspace_id);
    }

    public function test_managers_update_settings_members_cannot(): void
    {
        $workspace = Workspace::factory()->create();
        $member = $this->memberOf($workspace);
        $manager = $this->memberOf($workspace, Role::Manager);

        $this->actingAs($member)->get(route('workspaces.settings', $workspace->slug))->assertForbidden();
        $this->actingAs($manager)->get(route('workspaces.settings', $workspace->slug))->assertOk();
    }

    public function test_owner_deletes_a_workspace_after_password_confirmation(): void
    {
        $workspace = Workspace::factory()->create();
        $owner = $workspace->owner;

        $this->actingAs($owner)->from(route('workspaces.settings', $workspace->slug))
            ->delete(route('workspaces.destroy', $workspace->slug), ['confirm_slug' => $workspace->slug])
            ->assertRedirect(route('password.confirm'));
        $this->assertModelExists($workspace);

        $this->actingAs($owner)->post('/confirm-password', ['password' => 'password'])
            ->assertRedirect(route('workspaces.settings', $workspace->slug));

        $this->actingAs($owner)->delete(route('workspaces.destroy', $workspace->slug), ['confirm_slug' => 'wrong'])->assertSessionHasErrors('confirm_slug');
        $this->actingAs($owner)->delete(route('workspaces.destroy', $workspace->slug), ['confirm_slug' => $workspace->slug])->assertStatus(303);

        $this->assertModelMissing($workspace);
        $this->assertSame(0, ActivityLog::query()->where('workspace_id', $workspace->id)->count());
    }

    public function test_managers_cannot_delete_a_workspace(): void
    {
        $workspace = Workspace::factory()->create();
        $manager = $this->memberOf($workspace, Role::Manager);

        $this->actingAs($manager)->withSession(['auth.password_confirmed_at' => time()])
            ->delete(route('workspaces.destroy', $workspace->slug), ['confirm_slug' => $workspace->slug])->assertForbidden();
        $this->assertModelExists($workspace);
    }
}
