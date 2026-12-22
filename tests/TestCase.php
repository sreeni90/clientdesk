<?php

namespace Tests;

use App\Enums\Role;
use App\Models\Membership;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Installation;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\File;

abstract class TestCase extends BaseTestCase
{
    protected string $privateRoot;

    /** Tests run as an installed application unless they opt out. */
    protected bool $installed = true;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();

        // Installer state and private files live in a per-process temporary directory.
        $this->privateRoot = sys_get_temp_dir().'/starter-tests-'.getmypid();
        File::ensureDirectoryExists($this->privateRoot.'/installer');
        File::ensureDirectoryExists($this->privateRoot.'/files');
        config([
            'starter.paths.env' => $this->privateRoot.'/.env',
            'starter.paths.installed_flag' => $this->privateRoot.'/installer/installed.json',
            'starter.paths.setup_secret' => $this->privateRoot.'/installer/setup-secret.txt',
            'starter.paths.journal' => $this->privateRoot.'/installer/journal.json',
            'starter.paths.lock' => $this->privateRoot.'/installer/install.lock',
            'starter.paths.temporary_key' => $this->privateRoot.'/installer/temporary.key',
            'filesystems.disks.local.root' => $this->privateRoot.'/files',
        ]);
        Installation::forgetState();

        if ($this->installed) {
            Installation::writeFlag();
        }
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->privateRoot);
        Installation::forgetState();

        parent::tearDown();
    }

    protected function memberOf(Workspace $workspace, Role $role = Role::Member, array $userState = []): User
    {
        $user = User::factory()->create($userState);
        Membership::query()->create([
            'workspace_id' => $workspace->id,
            'user_id' => $user->id,
            'role' => $role === Role::Owner ? Role::Manager->value : $role->value,
            'active_at' => now(),
        ]);

        return $user;
    }
}
