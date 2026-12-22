<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\Reminder;
use App\Models\User;
use App\Models\Workspace;

/** A follow-up belongs to its owner; managers can act on the team's. */
class ReminderPolicy
{
    public function update(User $user, Reminder $reminder): bool
    {
        $role = Workspace::query()->find($reminder->workspace_id)?->roleOf($user);
        if (! $role) {
            return false;
        }

        return $role->atLeast(Role::Manager) || (int) $reminder->owner_id === (int) $user->getKey();
    }
}
