<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Settings;

/**
 * Every check reloads the membership, so a revoked member loses access on the
 * next request, including Livewire updates from a screen that was already open.
 */
class WorkspacePolicy
{
    private function atLeast(User $user, Workspace $workspace, Role $role): bool
    {
        return $workspace->roleOf($user)?->atLeast($role) ?? false;
    }

    public function create(User $user): bool
    {
        return $user->hasVerifiedEmail()
            && ($user->is_operator || app(Settings::class)->workspaceCreation() === 'verified');
    }

    public function view(User $user, Workspace $workspace): bool
    {
        return $this->atLeast($user, $workspace, Role::Member);
    }

    public function update(User $user, Workspace $workspace): bool
    {
        return $this->atLeast($user, $workspace, Role::Manager);
    }

    public function viewMembers(User $user, Workspace $workspace): bool
    {
        return $this->atLeast($user, $workspace, Role::Member);
    }

    public function manageMembers(User $user, Workspace $workspace): bool
    {
        return $this->atLeast($user, $workspace, Role::Owner);
    }

    public function transfer(User $user, Workspace $workspace): bool
    {
        return $this->atLeast($user, $workspace, Role::Owner);
    }

    public function delete(User $user, Workspace $workspace): bool
    {
        return $this->atLeast($user, $workspace, Role::Owner);
    }

    public function viewActivity(User $user, Workspace $workspace): bool
    {
        return $this->atLeast($user, $workspace, Role::Manager);
    }

    public function export(User $user, Workspace $workspace): bool
    {
        return $this->atLeast($user, $workspace, Role::Manager);
    }

    public function uploadFiles(User $user, Workspace $workspace): bool
    {
        return $this->atLeast($user, $workspace, Role::Member);
    }

    public function retryDelivery(User $user, Workspace $workspace): bool
    {
        return $this->atLeast($user, $workspace, Role::Owner);
    }
}
