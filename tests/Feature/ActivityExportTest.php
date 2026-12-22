<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Workspace;
use App\Support\ActivityLogger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ActivityExportTest extends TestCase
{
    use RefreshDatabase;

    public function test_manager_exports_csv_with_formulas_neutralized(): void
    {
        $workspace = Workspace::factory()->create();
        $manager = $this->memberOf($workspace, Role::Manager, ['name' => '=HYPERLINK("http://evil")']);
        ActivityLogger::record($workspace, $manager, 'workspace.updated', $workspace, ['name' => '@SUM(1)', 'secret' => 'dropped']);

        $response = $this->actingAs($manager)->get(route('activity.export', $workspace->slug));
        $response->assertOk()->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
        $csv = $response->streamedContent();

        $this->assertStringContainsString("\"'=HYPERLINK(\"\"http://evil\"\")\"", $csv);
        $this->assertStringNotContainsString('dropped', $csv, 'Only allowlisted metadata is stored.');
        $this->assertStringStartsWith('time_utc,actor,event', $csv);
        $this->assertDatabaseHas('activity_logs', ['workspace_id' => $workspace->id, 'event' => 'activity.exported']);
    }

    public function test_members_cannot_view_or_export_activity(): void
    {
        $workspace = Workspace::factory()->create();
        $member = $this->memberOf($workspace);

        $this->actingAs($member)->get(route('activity.index', $workspace->slug))->assertForbidden();
        $this->actingAs($member)->get(route('activity.export', $workspace->slug))->assertForbidden();
    }

    public function test_activity_page_lists_entries_in_the_workspace_timezone(): void
    {
        $workspace = Workspace::factory()->create(['timezone' => 'Asia/Kolkata']);
        ActivityLogger::record($workspace, $workspace->owner, 'workspace.created', $workspace);

        $this->actingAs($workspace->owner)->get(route('activity.index', $workspace->slug))
            ->assertOk()->assertSee('Time (Asia/Kolkata)')->assertSee('workspace.created');
    }
}
