<?php

namespace Tests\Feature\Checks;

use App\Enums\Role;
use App\Models\Attachment;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** S-T07: unsafe uploads are rejected and nothing is served without an authorized parent record. */
class PrivateFilesTest extends TestCase
{
    use RefreshDatabase;

    public function test_member_uploads_and_downloads_a_private_file(): void
    {
        $workspace = Workspace::factory()->create();
        $member = $this->memberOf($workspace);

        $this->actingAs($member)->post(route('files.store', $workspace->slug), [
            'file' => UploadedFile::fake()->createWithContent('notes.txt', "hello\nworld"),
        ])->assertStatus(303);

        $attachment = Attachment::query()->firstOrFail();
        $this->assertSame('clean', $attachment->state);
        $this->assertStringStartsWith('workspaces/'.$workspace->id.'/', $attachment->disk_path);
        $this->assertStringNotContainsString('notes', $attachment->disk_path, 'Stored names are random.');
        Storage::disk('local')->assertExists($attachment->disk_path);

        $response = $this->actingAs($member)->get(route('files.download', [$workspace->slug, $attachment->id]));
        $response->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringContainsString('attachment', $response->headers->get('Content-Disposition'));
        $this->assertSame("hello\nworld", $response->streamedContent());
    }

    public function test_disallowed_files_are_rejected(): void
    {
        $workspace = Workspace::factory()->create();
        $member = $this->memberOf($workspace);
        $bad = [
            UploadedFile::fake()->createWithContent('shell.php', '<?php echo 1;'),
            UploadedFile::fake()->createWithContent('page.html', '<html><script>alert(1)</script></html>'),
            UploadedFile::fake()->createWithContent('image.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'),
            UploadedFile::fake()->createWithContent('fake.png', '<?php system($_GET["c"]); ?>'),
            UploadedFile::fake()->createWithContent('notes.txt', '<script>alert(1)</script>'),
            UploadedFile::fake()->create('huge.pdf', 6000, 'application/pdf'),
        ];

        foreach ($bad as $file) {
            $this->actingAs($member)->post(route('files.store', $workspace->slug), ['file' => $file])->assertSessionHasErrors('file');
        }

        $this->assertDatabaseCount('attachments', 0);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_private_paths_are_not_served_directly(): void
    {
        $workspace = Workspace::factory()->create();
        $this->actingAs($workspace->owner)->post(route('files.store', $workspace->slug), [
            'file' => UploadedFile::fake()->createWithContent('a.txt', 'plain text notes'),
        ]);
        $attachment = Attachment::query()->firstOrFail();

        $this->get('/storage/'.$attachment->disk_path)->assertNotFound();
        $this->get('/storage/app/private/'.$attachment->disk_path)->assertNotFound();

        // Guests and non-members get nothing.
        auth()->logout();
        $this->get(route('files.download', [$workspace->slug, $attachment->id]))->assertRedirect('/login');
        $stranger = $this->memberOf(Workspace::factory()->create());
        $this->actingAs($stranger)->get(route('files.download', [$workspace->slug, $attachment->id]))->assertNotFound();
    }

    public function test_quarantined_files_are_not_served(): void
    {
        $workspace = Workspace::factory()->create();
        Storage::disk('local')->put('workspaces/'.$workspace->id.'/q', 'x');
        $attachment = Attachment::query()->create([
            'workspace_id' => $workspace->id, 'disk_path' => 'workspaces/'.$workspace->id.'/q', 'original_name' => 'q.txt',
            'mime_type' => 'text/plain', 'size' => 1, 'sha256' => str_repeat('0', 64), 'state' => 'quarantined',
        ]);

        $this->actingAs($workspace->owner)->get(route('files.download', [$workspace->slug, $attachment->id]))->assertForbidden();
    }

    public function test_only_uploader_or_manager_can_delete(): void
    {
        $workspace = Workspace::factory()->create();
        $uploader = $this->memberOf($workspace);
        $other = $this->memberOf($workspace);
        $manager = $this->memberOf($workspace, Role::Manager);

        $this->actingAs($uploader)->post(route('files.store', $workspace->slug), ['file' => UploadedFile::fake()->createWithContent('a.txt', 'plain text notes')]);
        $attachment = Attachment::query()->firstOrFail();

        $this->actingAs($other)->delete(route('files.destroy', [$workspace->slug, $attachment->id]))->assertForbidden();
        $this->actingAs($manager)->delete(route('files.destroy', [$workspace->slug, $attachment->id]))->assertStatus(303);
        $this->assertModelMissing($attachment);
        Storage::disk('local')->assertMissing($attachment->disk_path);
    }
}
