<?php

namespace App\Actions\Workspaces;

use App\Models\User;
use App\Models\Workspace;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class DeleteWorkspace
{
    public function handle(User $actor, Workspace $workspace): void
    {
        $id = $workspace->getKey();

        DB::transaction(function () use ($workspace, $id) {
            User::query()->where('current_workspace_id', $id)->update(['current_workspace_id' => null]);
            $workspace->delete(); // child rows are removed by foreign key cascades
        });

        // Files go after the database commit; a failure here leaves orphans, not broken records.
        Storage::disk('local')->deleteDirectory('workspaces/'.$id);
    }
}
