<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\Company;
use App\Models\User;

/**
 * Managers see every company. A sales member sees companies they added and
 * companies of contacts assigned to them.
 */
class CompanyPolicy
{
    public function view(User $user, Company $company): bool
    {
        $role = $company->workspace->roleOf($user);
        if (! $role) {
            return false;
        }

        return $role->atLeast(Role::Manager)
            || (int) $company->owner_id === (int) $user->getKey()
            || $company->contacts()->where('owner_id', $user->getKey())->exists();
    }

    public function update(User $user, Company $company): bool
    {
        $role = $company->workspace->roleOf($user);

        return $role !== null && ($role->atLeast(Role::Manager) || (int) $company->owner_id === (int) $user->getKey());
    }
}
