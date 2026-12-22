<?php

namespace App\Livewire\Workspace;

use App\Actions\Workspaces\ChangeMemberRole;
use App\Actions\Workspaces\InviteMember;
use App\Actions\Workspaces\RevokeInvitation;
use App\Actions\Workspaces\RevokeMembership;
use App\Enums\Role;
use App\Livewire\Concerns\BelongsToWorkspace;
use App\Models\Delivery;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Validation\Rule;
use Livewire\Component;

class Members extends Component
{
    use AuthorizesRequests, BelongsToWorkspace;

    public string $email = '';

    public string $role = 'member';

    public ?string $status = null;

    public function mount(int $workspaceId): void
    {
        $this->workspaceId = $workspaceId;
        $this->authorize('viewMembers', $this->workspace());
    }

    public function invite(InviteMember $invite): void
    {
        $workspace = $this->workspace();
        $this->authorize('manageMembers', $workspace);

        $data = $this->validate([
            'email' => ['required', 'email', 'max:255'],
            'role' => ['required', Rule::in(Role::assignable())],
        ]);

        $invitation = $invite->handle(auth()->user(), $workspace, $data['email'], $data['role']);
        $this->reset('email', 'role');
        $this->status = 'Invitation saved for '.$invitation->email.'.';
    }

    public function changeRole(int $membershipId, string $role, ChangeMemberRole $change): void
    {
        $workspace = $this->workspace();
        $this->authorize('manageMembers', $workspace);
        validator(['role' => $role], ['role' => ['required', Rule::in(Role::assignable())]])->validate();

        $change->handle(auth()->user(), $workspace, $membershipId, $role);
        $this->status = 'Role updated.';
    }

    public function revoke(int $membershipId, RevokeMembership $revoke): void
    {
        $workspace = $this->workspace();
        $this->authorize('manageMembers', $workspace);

        $revoke->handle(auth()->user(), $workspace, $membershipId);
        $this->status = 'Member removed.';
    }

    public function revokeInvitation(int $invitationId, RevokeInvitation $revoke): void
    {
        $workspace = $this->workspace();
        $this->authorize('manageMembers', $workspace);

        $revoke->handle(auth()->user(), $workspace, $invitationId);
        $this->status = 'Invitation cancelled.';
    }

    public function render()
    {
        $workspace = $this->workspace();
        $canManage = auth()->user()->can('manageMembers', $workspace);

        $invitations = $canManage ? $workspace->invitations()->pending()->latest('id')->get() : collect();
        $deliveries = $canManage
            ? $workspace->deliveries()->where('kind', 'invitation')
                ->whereIn('subject_id', $invitations->pluck('id'))
                ->get()->keyBy('subject_id')
            : collect();

        return view('livewire.workspace.members', [
            'workspace' => $workspace,
            'canManage' => $canManage,
            'memberships' => $workspace->memberships()->active()->with('user')->orderBy('id')->get(),
            'invitations' => $invitations,
            'deliveries' => $deliveries,
            'roles' => Role::assignable(),
            'outstanding' => [Delivery::PENDING, Delivery::FAILED, Delivery::SENDING],
        ]);
    }
}
