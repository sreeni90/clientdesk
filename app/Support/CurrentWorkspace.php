<?php

namespace App\Support;

use App\Enums\Role;
use App\Models\Membership;
use App\Models\User;
use App\Models\Workspace;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The workspace resolved for the current request through an active membership.
 */
class CurrentWorkspace
{
    public ?Workspace $workspace = null;

    public ?Membership $membership = null;

    public ?Role $role = null;

    /**
     * Resolve a workspace slug or id for a user. Anything the user cannot
     * reach through an active membership is reported as not found.
     */
    public static function resolve(User $user, string|int $slugOrId): array
    {
        $query = Workspace::query();
        is_int($slugOrId) ? $query->whereKey($slugOrId) : $query->where('slug', $slugOrId);
        $workspace = $query->first();

        $membership = $workspace ? $user->activeMembershipFor($workspace) : null;

        if (! $workspace || ! $membership) {
            throw new NotFoundHttpException;
        }

        $role = $workspace->isOwner($user) ? Role::Owner : Role::from($membership->role);

        return [$workspace, $membership, $role];
    }

    public function set(Workspace $workspace, Membership $membership, Role $role): void
    {
        $this->workspace = $workspace;
        $this->membership = $membership;
        $this->role = $role;
    }

    public function has(): bool
    {
        return $this->workspace !== null;
    }
}
