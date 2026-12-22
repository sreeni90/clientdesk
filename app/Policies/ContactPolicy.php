<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\Contact;
use App\Models\User;

/**
 * Managers see every contact; a sales member sees the contacts assigned to
 * them. Each check reloads the membership, so a removed member loses access
 * on the next request.
 */
class ContactPolicy
{
    public function view(User $user, Contact $contact): bool
    {
        $role = $contact->workspace->roleOf($user);
        if (! $role) {
            return false;
        }

        return $role->atLeast(Role::Manager) || (int) $contact->owner_id === (int) $user->getKey();
    }

    public function update(User $user, Contact $contact): bool
    {
        return $this->view($user, $contact);
    }

    public function assign(User $user, Contact $contact): bool
    {
        return $contact->workspace->roleOf($user)?->atLeast(Role::Manager) ?? false;
    }

    public function delete(User $user, Contact $contact): bool
    {
        return $contact->workspace->roleOf($user)?->atLeast(Role::Owner) ?? false;
    }
}
