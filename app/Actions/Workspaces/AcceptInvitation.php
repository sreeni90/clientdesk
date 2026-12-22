<?php

namespace App\Actions\Workspaces;

use App\Models\Invitation;
use App\Models\Membership;
use App\Models\User;
use App\Support\ActivityLogger;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class AcceptInvitation
{
    /**
     * Accept once, with the matching verified address. Repeating the request
     * after success is harmless: it returns the existing membership.
     */
    public function handle(User $user, int $invitationId): Membership
    {
        return DB::transaction(function () use ($user, $invitationId) {
            $invitation = Invitation::query()->whereKey($invitationId)->lockForUpdate()->first();

            if (! $invitation || $invitation->email !== User::normalizeEmail($user->email) || ! $user->hasVerifiedEmail()) {
                throw new NotFoundHttpException;
            }

            if ($invitation->accepted_at !== null) {
                $existing = $user->activeMembershipFor($invitation->workspace_id);
                if ($existing && (int) $invitation->accepted_by === (int) $user->getKey()) {
                    return $existing;
                }
                throw new NotFoundHttpException;
            }

            if (! $invitation->isPending()) {
                throw new NotFoundHttpException;
            }

            $membership = Membership::query()->firstOrNew([
                'workspace_id' => $invitation->workspace_id,
                'user_id' => $user->getKey(),
            ]);

            if (! $membership->isActive()) {
                $membership->role = $invitation->role;
                $membership->active_at = now();
                $membership->revoked_at = null;
                $membership->save();
            }

            $invitation->forceFill(['accepted_at' => now(), 'accepted_by' => $user->getKey()])->save();

            $user->forceFill(['current_workspace_id' => $invitation->workspace_id])->save();

            ActivityLogger::record($invitation->workspace, $user, 'member.joined', $membership, ['role' => $membership->role]);

            return $membership;
        });
    }
}
