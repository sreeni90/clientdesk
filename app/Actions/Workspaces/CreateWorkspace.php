<?php

namespace App\Actions\Workspaces;

use App\Enums\Role;
use App\Models\Membership;
use App\Models\User;
use App\Models\Workspace;
use App\Support\ActivityLogger;
use Illuminate\Support\Facades\DB;

class CreateWorkspace
{
    /** @param array{name: string, timezone?: string, locale?: string} $data validated values */
    public function handle(User $owner, array $data): Workspace
    {
        return DB::transaction(function () use ($owner, $data) {
            $workspace = new Workspace([
                'name' => $data['name'],
                'slug' => Workspace::uniqueSlugFrom($data['name']),
                'timezone' => $data['timezone'] ?? $owner->timezone ?? 'UTC',
                'locale' => $data['locale'] ?? 'en',
            ]);
            $workspace->owner_user_id = $owner->getKey();
            $workspace->save();

            Membership::query()->create([
                'workspace_id' => $workspace->getKey(),
                'user_id' => $owner->getKey(),
                'role' => Role::Manager->value, // stored role; owner is derived from owner_user_id
                'active_at' => now(),
            ]);

            $owner->forceFill(['current_workspace_id' => $workspace->getKey()])->save();

            ActivityLogger::record($workspace, $owner, 'workspace.created', $workspace, ['name' => $workspace->name]);

            return $workspace;
        });
    }
}
