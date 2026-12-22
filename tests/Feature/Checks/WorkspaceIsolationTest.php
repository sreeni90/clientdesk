<?php

namespace Tests\Feature\Checks;

use App\Enums\Role;
use App\Livewire\Workspace\Settings;
use App\Models\ActivityLog;
use App\Models\Attachment;
use App\Models\Delivery;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * S-T02 and the starter isolation test: replay valid edit, export and
 * attachment requests from one workspace against another.
 */
class WorkspaceIsolationTest extends TestCase
{
    use RefreshDatabase;

    public function test_replayed_cross_workspace_requests_return_404_and_change_nothing(): void
    {
        Mail::fake();
        // Overlapping, similar slugs.
        $mine = Workspace::factory()->create(['slug' => 'acme', 'name' => 'Acme']);
        $theirs = Workspace::factory()->create(['slug' => 'acme-2', 'name' => 'Acme Two']);

        $me = $this->memberOf($mine, Role::Manager);
        $theirMember = $this->memberOf($theirs);

        $this->actingAs($theirs->owner)->post(route('files.store', $theirs->slug), [
            'file' => UploadedFile::fake()->createWithContent('plan.txt', 'secret plan'),
        ])->assertStatus(303);
        $theirFile = Attachment::query()->where('workspace_id', $theirs->id)->firstOrFail();

        $delivery = Delivery::query()->create(['workspace_id' => $theirs->id, 'event_key' => 'x:1', 'recipient' => 'a@example.com', 'kind' => 'invitation', 'state' => 'failed']);

        $before = [
            'logs' => ActivityLog::query()->where('workspace_id', $theirs->id)->count(),
            'deliveries' => Delivery::query()->where('workspace_id', $theirs->id)->pluck('state', 'id')->all(),
            'name' => $theirs->name,
            'members' => $theirs->memberships()->active()->count(),
        ];

        $this->actingAs($me);
        $this->get(route('workspaces.show', $theirs->slug))->assertNotFound();
        $this->get(route('workspaces.settings', $theirs->slug))->assertNotFound();
        $this->get(route('activity.export', $theirs->slug))->assertNotFound();
        $this->get(route('activity.index', $theirs->slug))->assertNotFound();
        $this->get(route('files.download', [$theirs->slug, $theirFile->id]))->assertNotFound();
        $this->delete(route('files.destroy', [$theirs->slug, $theirFile->id]))->assertNotFound();
        $this->post(route('deliveries.retry', [$theirs->slug, $delivery->id]))->assertNotFound();
        $this->withSession(['auth.password_confirmed_at' => time()])
            ->post(route('workspaces.transfer', $theirs->slug), ['successor' => $theirs->memberships()->where('user_id', $theirMember->id)->value('id')])->assertNotFound();

        // Child records addressed through my own workspace are not found either.
        $this->get(route('files.download', [$mine->slug, $theirFile->id]))->assertNotFound();
        $this->delete(route('files.destroy', [$mine->slug, $theirFile->id]))->assertNotFound();
        $this->post(route('deliveries.retry', [$mine->slug, $delivery->id]))->assertNotFound();

        $theirs->refresh();
        $this->assertSame($before['name'], $theirs->name);
        $this->assertSame($before['members'], $theirs->memberships()->active()->count());
        $this->assertSame($before['logs'], ActivityLog::query()->where('workspace_id', $theirs->id)->count());
        $this->assertSame($before['deliveries'], Delivery::query()->where('workspace_id', $theirs->id)->pluck('state', 'id')->all());
        $this->assertModelExists($theirFile);
        Storage::disk('local')->assertExists($theirFile->disk_path);
        Mail::assertNothingSent();
    }

    public function test_livewire_components_cannot_be_mounted_for_another_workspace(): void
    {
        $mine = Workspace::factory()->create();
        $theirs = Workspace::factory()->create();
        $me = $this->memberOf($mine, Role::Manager);

        Livewire::actingAs($me)->test(Settings::class, ['workspaceId' => $theirs->id])->assertNotFound();
    }

    public function test_operators_get_no_implicit_workspace_access(): void
    {
        $workspace = Workspace::factory()->create();
        $operator = User::factory()->create();
        $operator->forceFill(['is_operator' => true])->save();

        $this->actingAs($operator)->get(route('workspaces.show', $workspace->slug))->assertNotFound();
        $this->actingAs($operator)->get(route('activity.export', $workspace->slug))->assertNotFound();
        $this->actingAs($operator)->get(route('operator.show'))->assertOk()->assertDontSee($workspace->name);
    }
}
