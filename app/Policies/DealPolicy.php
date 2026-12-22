<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\Deal;
use App\Models\User;

/** Managers see every deal; a sales member sees the deals assigned to them. */
class DealPolicy
{
    public function view(User $user, Deal $deal): bool
    {
        $role = $deal->workspace->roleOf($user);
        if (! $role) {
            return false;
        }

        return $role->atLeast(Role::Manager) || (int) $deal->owner_id === (int) $user->getKey();
    }

    public function update(User $user, Deal $deal): bool
    {
        return $this->view($user, $deal);
    }

    public function assign(User $user, Deal $deal): bool
    {
        return $deal->workspace->roleOf($user)?->atLeast(Role::Manager) ?? false;
    }
}
