<?php

namespace App\Actions\Workspaces;

use App\Models\User;
use App\Models\Workspace;
use App\Support\ActivityLogger;
use Illuminate\Support\Facades\DB;

class UpdateWorkspace
{
    /** @param array{name: string, timezone: string, locale: string} $data validated values */
    public function handle(User $actor, Workspace $workspace, array $data): Workspace
    {
        return DB::transaction(function () use ($actor, $workspace, $data) {
            $workspace->fill(array_intersect_key($data, array_flip(['name', 'timezone', 'locale'])));
            $changed = array_keys($workspace->getDirty());
            $workspace->save();

            if ($changed) {
                ActivityLogger::record($workspace, $actor, 'workspace.updated', $workspace, ['fields' => $changed]);
            }

            return $workspace;
        });
    }
}
