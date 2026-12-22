<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\Attachment;
use App\Models\User;

class AttachmentPolicy
{
    public function view(User $user, Attachment $attachment): bool
    {
        return $attachment->state === 'clean'
            && ($attachment->workspace->roleOf($user)?->atLeast(Role::Member) ?? false);
    }

    public function delete(User $user, Attachment $attachment): bool
    {
        $role = $attachment->workspace->roleOf($user);

        if (! $role) {
            return false;
        }

        return $role->atLeast(Role::Manager) || (int) $attachment->uploaded_by === (int) $user->getKey();
    }
}
