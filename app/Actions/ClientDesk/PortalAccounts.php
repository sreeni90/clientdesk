<?php

namespace App\Actions\ClientDesk;

use App\Models\Activity;
use App\Models\Contact;
use App\Models\CrmSetting;
use App\Models\PortalAccess;
use App\Models\PortalLink;
use App\Models\User;
use App\Models\Workspace;
use App\Support\ActivityLogger;
use App\Support\Outbox;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * The customer portal's state changes. A team member grants access after the
 * customer agreed to receive sign-in emails; the customer signs in with a
 * one-time link sent to that address; either side can end access, and a new
 * email address ends it too. Every change raises the access version, so an
 * older link or session stops working at once.
 */
class PortalAccounts
{
    /** Gives the contact portal access and emails them a first sign-in link. */
    public function grant(User $actor, Contact $contact): PortalAccess
    {
        $workspace = $contact->workspace;
        if (! CrmSetting::for($workspace)->portal_enabled) {
            throw ValidationException::withMessages(['portal' => 'Turn on the customer portal for this workspace first.']);
        }

        return DB::transaction(function () use ($actor, $contact, $workspace) {
            $contact = Contact::query()->lockForUpdate()->findOrFail($contact->getKey());
            $access = PortalAccess::query()->where('contact_id', $contact->getKey())->lockForUpdate()->first();

            if ($access?->isActive() && $access->consented_email === $contact->normalized_email) {
                return $access;
            }

            $access ??= new PortalAccess(['workspace_id' => $workspace->getKey(), 'contact_id' => $contact->getKey()]);
            $access->forceFill([
                'granted_by' => $actor->getKey(),
                'consented_email' => $contact->normalized_email,
                'granted_at' => now(),
                'revoked_at' => null,
                'revoked_reason' => null,
                'version' => $access->exists ? $access->version + 1 : 1,
            ])->save();

            $this->timeline($contact, $actor, 'Gave portal access. '.$contact->name.' agreed to receive sign-in emails at '.$contact->email.'.');
            ActivityLogger::record($workspace, $actor, 'portal.granted', $contact);
            $this->issueLink($access, 'invite');

            return $access;
        });
    }

    /** Ends access. $reason is team, customer or email_changed. */
    public function revoke(?User $actor, Contact $contact, string $reason = 'team'): ?PortalAccess
    {
        return DB::transaction(function () use ($actor, $contact, $reason) {
            $access = PortalAccess::query()->where('contact_id', $contact->getKey())->lockForUpdate()->first();
            if (! $access || ! $access->isActive()) {
                return $access;
            }

            $access->forceFill(['revoked_at' => now(), 'revoked_reason' => $reason, 'version' => $access->version + 1])->save();
            // Unused links die with the access; their tokens are no longer needed.
            PortalLink::query()->where('portal_access_id', $access->getKey())->whereNull('used_at')
                ->update(['token_encrypted' => null, 'expires_at' => now()]);

            $note = match ($reason) {
                'customer' => $contact->name.' closed their portal access.',
                'email_changed' => 'Portal access ended because the email address changed. Give access again to use the new address.',
                default => 'Removed portal access.',
            };
            $this->timeline($contact, $reason === 'customer' ? null : $actor, $note);
            ActivityLogger::record($contact->workspace, $actor, 'portal.revoked', $contact, ['kind' => $reason]);

            return $access;
        });
    }

    /**
     * A customer asked for a sign-in link. Says nothing about whether the
     * address has access: the caller shows the same message either way.
     */
    public function requestLink(Workspace $workspace, string $email): void
    {
        $normalized = Contact::normalizeEmail($email);
        if ($normalized === '' || ! CrmSetting::for($workspace)->portal_enabled) {
            return;
        }

        DB::transaction(function () use ($workspace, $normalized) {
            $access = PortalAccess::query()
                ->where('workspace_id', $workspace->getKey())
                ->whereNull('revoked_at')
                ->where('consented_email', $normalized)
                ->whereHas('contact', fn ($q) => $q->where('normalized_email', $normalized))
                ->lockForUpdate()
                ->first();

            if (! $access) {
                return;
            }

            // One link a minute is plenty; extra requests send nothing new.
            $recent = PortalLink::query()->where('portal_access_id', $access->getKey())
                ->where('created_at', '>', now()->subMinute())->exists();
            if (! $recent) {
                $this->issueLink($access, 'sign_in');
            }
        });
    }

    /** A team member sends a fresh sign-in link from the contact page. */
    public function resend(User $actor, Contact $contact): void
    {
        DB::transaction(function () use ($actor, $contact) {
            $access = PortalAccess::query()->where('contact_id', $contact->getKey())->lockForUpdate()->first();
            if (! $access?->isActive() || ! CrmSetting::for($contact->workspace)->portal_enabled) {
                throw ValidationException::withMessages(['portal' => 'This contact has no portal access.']);
            }
            $this->issueLink($access, 'sign_in');
            ActivityLogger::record($contact->workspace, $actor, 'portal.link_sent', $contact);
        });
    }

    /**
     * Uses a sign-in link. Returns the access it opens, or null when the link
     * is unknown, used, expired or belongs to an older grant. A link opens a
     * session once, even when two requests race for it.
     */
    public function consume(Workspace $workspace, string $token): ?PortalAccess
    {
        if (! CrmSetting::for($workspace)->portal_enabled) {
            return null;
        }

        return DB::transaction(function () use ($workspace, $token) {
            $link = PortalLink::query()
                ->where('workspace_id', $workspace->getKey())
                ->where('token_hash', PortalLink::hashToken($token))
                ->lockForUpdate()
                ->first();

            if (! $link || $link->used_at !== null || $link->expires_at->isPast()) {
                return null;
            }

            $access = PortalAccess::query()->with('contact')->lockForUpdate()->find($link->portal_access_id);
            $valid = $access?->isActive()
                && $access->version === $link->access_version
                && $access->contact
                && $access->contact->normalized_email === $access->consented_email;

            $used = PortalLink::query()->whereKey($link->getKey())->whereNull('used_at')
                ->update(['used_at' => now(), 'token_encrypted' => null]);

            if (! $valid || $used !== 1) {
                return null;
            }

            $access->forceFill(['last_seen_at' => now()])->save();

            return $access;
        });
    }

    /** A team member writes an update the customer will see in the portal. */
    public function shareUpdate(User $actor, Contact $contact, string $text): Activity
    {
        return Activity::query()->create([
            'workspace_id' => $contact->workspace_id,
            'contact_id' => $contact->getKey(),
            'actor_id' => $actor->getKey(),
            'type' => 'update',
            'note' => trim($text),
            'occurred_at' => now(),
            'shared_at' => now(),
        ]);
    }

    /** The customer sends a message; the contact's owner is emailed about it. */
    public function customerMessage(PortalAccess $access, string $text): Activity
    {
        return DB::transaction(function () use ($access, $text) {
            $contact = $access->contact;
            $activity = Activity::query()->create([
                'workspace_id' => $contact->workspace_id,
                'contact_id' => $contact->getKey(),
                'actor_id' => null,
                'type' => 'customer_message',
                'note' => trim($text),
                'occurred_at' => now(),
                'shared_at' => now(),
            ]);

            $recipient = $contact->owner;
            if ($recipient && $contact->workspace->hasActiveMember($recipient->getKey())) {
                $delivery = Outbox::record($contact->workspace, 'portal_message:'.$activity->getKey(), $recipient->email, 'portal_message', $activity);
                Outbox::sendAfterCommit($delivery);
            }

            return $activity;
        });
    }

    /** Called when a contact's address changes: the consent was for the old one. */
    public function emailChanged(?User $actor, Contact $contact): void
    {
        $this->revoke($actor, $contact, 'email_changed');
    }

    /** Removes used and expired links. Access checks never wait for this. */
    public function prune(): int
    {
        return PortalLink::query()
            ->where(fn ($q) => $q->where('expires_at', '<', now()->subDay())->orWhere('used_at', '<', now()->subDay()))
            ->delete();
    }

    private function issueLink(PortalAccess $access, string $purpose): PortalLink
    {
        $token = Str::random(48);
        $link = PortalLink::query()->create([
            'workspace_id' => $access->workspace_id,
            'portal_access_id' => $access->getKey(),
            'access_version' => $access->version,
            'token_hash' => PortalLink::hashToken($token),
            'token_encrypted' => $token,
            'purpose' => $purpose,
            'expires_at' => now()->addMinutes((int) config('clientdesk.portal.link_minutes')),
        ]);

        $delivery = Outbox::record($access->workspace, 'portal_link:'.$link->getKey(), $access->consented_email, 'portal_link', $link);
        Outbox::sendAfterCommit($delivery);

        return $link;
    }

    private function timeline(Contact $contact, ?User $actor, string $note): void
    {
        Activity::query()->create([
            'workspace_id' => $contact->workspace_id,
            'contact_id' => $contact->getKey(),
            'actor_id' => $actor?->getKey(),
            'type' => 'portal',
            'note' => $note,
            'occurred_at' => now(),
        ]);
    }
}
