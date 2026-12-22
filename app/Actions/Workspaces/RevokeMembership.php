<?php

namespace App\Actions\Workspaces;

use App\Models\Membership;
use App\Models\User;
use App\Models\Workspace;
use App\Support\ActivityLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RevokeMembership
{
    public function handle(User $actor, Workspace $workspace, int $membershipId): Membership
    {
        return DB::transaction(function () use ($actor, $workspace, $membershipId) {
            $membership = $workspace->memberships()->active()->whereKey($membershipId)->lockForUpdate()->firstOrFail();

            if ((int) $membership->user_id === (int) $workspace->owner_user_id) {
                throw ValidationException::withMessages(['member' => 'The owner cannot be removed. Transfer ownership first.']);
            }

            $membership->revoked_at = now();
            $membership->save();

            User::query()->whereKey($membership->user_id)
                ->where('current_workspace_id', $workspace->getKey())
                ->update(['current_workspace_id' => null]);

            ActivityLogger::record($workspace, $actor, 'member.revoked', $membership);

            return $membership;
        });
    }
}
