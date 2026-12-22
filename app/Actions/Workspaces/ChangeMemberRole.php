<?php

namespace App\Actions\Workspaces;

use App\Models\Membership;
use App\Models\User;
use App\Models\Workspace;
use App\Support\ActivityLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ChangeMemberRole
{
    public function handle(User $actor, Workspace $workspace, int $membershipId, string $role): Membership
    {
        return DB::transaction(function () use ($actor, $workspace, $membershipId, $role) {
            $membership = $workspace->memberships()->active()->whereKey($membershipId)->lockForUpdate()->firstOrFail();

            if ((int) $membership->user_id === (int) $workspace->owner_user_id) {
                throw ValidationException::withMessages(['role' => 'Transfer ownership to change the owner role.']);
            }

            $from = $membership->role;
            $membership->role = $role;
            $membership->save();

            if ($from !== $role) {
                ActivityLogger::record($workspace, $actor, 'member.role_changed', $membership, ['from_role' => $from, 'to_role' => $role]);
            }

            return $membership;
        });
    }
}
