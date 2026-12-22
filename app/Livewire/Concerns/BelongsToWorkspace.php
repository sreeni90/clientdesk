<?php

namespace App\Livewire\Concerns;

use App\Enums\Role;
use App\Models\Workspace;
use App\Support\CurrentWorkspace;
use Livewire\Attributes\Locked;

/**
 * Livewire components re-resolve the workspace through the user's active
 * membership on every request. A member removed while the screen is open
 * loses access on the next action.
 */
trait BelongsToWorkspace
{
    #[Locked]
    public int $workspaceId;

    private ?Workspace $resolvedWorkspace = null;

    private ?Role $resolvedRole = null;

    public function hydrateBelongsToWorkspace(): void
    {
        $this->resolveWorkspace();
    }

    protected function resolveWorkspace(): Workspace
    {
        $user = auth()->user();
        abort_unless($user, 404);

        [$workspace, , $role] = CurrentWorkspace::resolve($user, $this->workspaceId);
        $this->resolvedWorkspace = $workspace;
        $this->resolvedRole = $role;

        return $workspace;
    }

    protected function workspace(): Workspace
    {
        return $this->resolvedWorkspace ?? $this->resolveWorkspace();
    }

    protected function role(): ?Role
    {
        $this->workspace();

        return $this->resolvedRole;
    }
}
