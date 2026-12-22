<?php

namespace App\Actions\Workspaces;

use App\Models\Invitation;
use App\Models\User;
use App\Models\Workspace;
use App\Support\ActivityLogger;
use App\Support\Outbox;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class InviteMember
{
    public function handle(User $actor, Workspace $workspace, string $email, string $role): Invitation
    {
        $email = User::normalizeEmail($email);

        return DB::transaction(function () use ($actor, $workspace, $email, $role) {
            $alreadyMember = $workspace->memberships()->active()
                ->whereHas('user', fn ($q) => $q->where('email', $email))
                ->exists();

            if ($alreadyMember) {
                throw ValidationException::withMessages(['email' => 'This person is already a member of the workspace.']);
            }

            // One open invitation per address: a new invitation replaces the old one.
            $workspace->invitations()->pending()->where('email', $email)->update(['revoked_at' => now()]);

            $token = Str::random(48);
            $invitation = Invitation::query()->create([
                'workspace_id' => $workspace->getKey(),
                'invited_by' => $actor->getKey(),
                'email' => $email,
                'role' => $role,
                'token_hash' => Invitation::hashToken($token),
                'token_encrypted' => $token,
                'expires_at' => now()->addDays((int) config('starter.invitations.expire_days')),
            ]);

            $delivery = Outbox::record($workspace, 'invitation:'.$invitation->getKey(), $email, 'invitation', $invitation);

            ActivityLogger::record($workspace, $actor, 'member.invited', $invitation, ['email' => $email, 'role' => $role]);

            Outbox::sendAfterCommit($delivery);

            return $invitation;
        });
    }
}
