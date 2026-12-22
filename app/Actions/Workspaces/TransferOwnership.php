<?php

namespace App\Actions\Workspaces;

use App\Enums\Role;
use App\Models\User;
use App\Models\Workspace;
use App\Support\ActivityLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TransferOwnership
{
    /**
     * Move ownership to an active, verified member under a row lock. The
     * previous owner stays on as a manager.
     */
    public function handle(User $actor, Workspace $workspace, int $successorMembershipId): Workspace
    {
        return DB::transaction(function () use ($actor, $workspace, $successorMembershipId) {
            $locked = Workspace::query()->whereKey($workspace->getKey())->lockForUpdate()->firstOrFail();

            if (! $locked->isOwner($actor)) {
                throw ValidationException::withMessages(['successor' => 'Only the current owner can transfer ownership.']);
            }

            $membership = $locked->memberships()->active()->whereKey($successorMembershipId)->with('user')->lockForUpdate()->first();

            if (! $membership || (int) $membership->user_id === (int) $actor->getKey()) {
                throw ValidationException::withMessages(['successor' => 'Choose another active member of this workspace.']);
            }

            if (! $membership->user->hasVerifiedEmail()) {
                throw ValidationException::withMessages(['successor' => 'The new owner must have a verified email address.']);
            }

            $previousOwnerId = $locked->owner_user_id;
            $locked->owner_user_id = $membership->user_id;
            $locked->save();

            // Owner membership rows are stored as manager; the previous owner keeps manager rights.
            $membership->role = Role::Manager->value;
            $membership->save();
            $locked->memberships()->where('user_id', $previousOwnerId)->update(['role' => Role::Manager->value]);

            ActivityLogger::record($locked, $actor, 'workspace.ownership_transferred', $locked, [
                'previous_owner_id' => $previousOwnerId,
                'new_owner_id' => $membership->user_id,
            ]);

            return $locked;
        });
    }
}
