<?php

namespace App\Actions\Workspaces;

use App\Models\User;
use App\Models\Workspace;
use App\Support\ActivityLogger;
use Illuminate\Support\Facades\DB;

class RevokeInvitation
{
    public function handle(User $actor, Workspace $workspace, int $invitationId): void
    {
        DB::transaction(function () use ($actor, $workspace, $invitationId) {
            $invitation = $workspace->invitations()->pending()->whereKey($invitationId)->lockForUpdate()->firstOrFail();
            $invitation->forceFill(['revoked_at' => now()])->save();
            ActivityLogger::record($workspace, $actor, 'invitation.revoked', $invitation, ['email' => $invitation->email]);
        });
    }
}
