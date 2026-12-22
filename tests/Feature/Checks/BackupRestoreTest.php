<?php

namespace Tests\Feature\Checks;

use App\Livewire\Workspace\Members;
use App\Models\Attachment;
use App\Models\Invitation;
use App\Models\Workspace;
use App\Support\Backup;
use App\Support\DatabaseTables;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * S-06 and S-T09: restore a snapshot into a separate database and file
 * root, then check sign-in, encrypted data, files and record counts.
 */
class BackupRestoreTest extends TestCase
{
    use RefreshDatabase;

    private string $target = 'restore_target';

    protected function setUp(): void
    {
        parent::setUp();

        $default = config('database.default');
        if ($default === 'sqlite') {
            $file = $this->privateRoot.'/restore.sqlite';
            touch($file);
            config(['database.connections.'.$this->target => array_merge(config('database.connections.sqlite'), ['database' => $file])]);
        } else {
            $database = getenv('RESTORE_TEST_DB_DATABASE');
            if (! $database) {
                $this->markTestSkipped('Set RESTORE_TEST_DB_DATABASE to an empty database on the same server.');
            }
            config(['database.connections.'.$this->target => array_merge(config('database.connections.'.$default), ['database' => $database])]);
            Schema::connection($this->target)->dropAllTables();
        }
    }

    protected function tearDown(): void
    {
        if (config('database.default') !== 'sqlite' && getenv('RESTORE_TEST_DB_DATABASE')) {
            Schema::connection($this->target)->dropAllTables();
        }
        DB::purge($this->target);
        parent::tearDown();
    }

    private function seedSnapshot(): array
    {
        Mail::fake();
        $workspace = Workspace::factory()->create();
        $member = $this->memberOf($workspace);
        Livewire::actingAs($workspace->owner)->test(Members::class, ['workspaceId' => $workspace->id])
            ->set('email', 'invitee@example.com')->call('invite');
        $this->actingAs($member)->post(route('files.store', $workspace->slug), [
            'file' => UploadedFile::fake()->createWithContent('report.csv', "name,total\nalpha,10\n"),
        ])->assertStatus(303);

        return [$workspace, $member, Invitation::query()->firstOrFail()->token_encrypted, Attachment::query()->firstOrFail()];
    }

    public function test_snapshot_restores_into_a_separate_database_and_file_root(): void
    {
        [$workspace, $member, $token, $attachment] = $this->seedSnapshot();
        $zip = $this->privateRoot.'/backup.zip';

        $result = Backup::create($zip, 'backup-pass-123');
        $this->assertSame(1, $result['manifest']['files']);
        $this->assertArrayNotHasKey('migrations', $result['manifest']['tables']);

        // A separate account: new file root, empty database.
        $newRoot = $this->privateRoot.'/restored-files';
        File::ensureDirectoryExists($newRoot);
        config(['filesystems.disks.local.root' => $newRoot]);
        Storage::forgetDisk('local');

        $restored = Backup::restore($zip, 'backup-pass-123', $this->target);
        $this->assertSame($result['manifest']['tables'], $restored['counts']);

        $db = DB::connection($this->target);
        // Sign-in works with the restored password hash.
        $row = $db->table('users')->where('email', $member->email)->first();
        $this->assertTrue(Hash::check('password', $row->password));
        // Encrypted data decrypts with the same APP_KEY.
        $invitation = (new Invitation)->setConnection($this->target)->newQuery()->firstOrFail();
        $this->assertSame($token, $invitation->token_encrypted);
        // Files match byte for byte.
        $this->assertSame($attachment->sha256, hash('sha256', Storage::disk('local')->get($attachment->disk_path)));
        // Workspace rows match.
        $this->assertSame($workspace->slug, $db->table('workspaces')->value('slug'));
    }

    public function test_wrong_password_and_non_empty_targets_are_refused(): void
    {
        $this->seedSnapshot();
        $zip = $this->privateRoot.'/backup.zip';
        Backup::create($zip, 'right-password-1');

        try {
            Backup::restore($zip, 'wrong-password', $this->target);
            $this->fail('A wrong password should not restore.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('password', $e->getMessage());
        }

        // The failed attempt only created the empty schema; a second, correct restore works.
        $this->assertSame(0, DB::connection($this->target)->table('users')->count());
        Backup::restore($zip, 'right-password-1', $this->target);

        $this->expectExceptionMessage('not empty');
        Backup::restore($zip, 'right-password-1', $this->target);
    }

    public function test_commands_back_up_and_restore(): void
    {
        $this->seedSnapshot();
        $zip = $this->privateRoot.'/cli.zip';

        $this->artisan('starter:backup', ['path' => $zip])
            ->expectsOutputToContain('APP_KEY is not in the backup')->assertSuccessful();
        $this->artisan('starter:restore', ['path' => $zip, '--database' => $this->target])
            ->expectsOutputToContain('Record counts match')->assertSuccessful();
        $this->assertContains('users', DatabaseTables::of($this->target));
    }
}
