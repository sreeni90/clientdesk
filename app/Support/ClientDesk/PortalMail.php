<?php

namespace App\Support\ClientDesk;

use App\Mail\PortalLinkMail;
use App\Mail\PortalMessageMail;
use App\Models\Activity;
use App\Models\CrmSetting;
use App\Models\Delivery;
use App\Models\PortalLink;
use App\Models\User;
use Illuminate\Contracts\Mail\Mailable;

/**
 * Rebuilds portal emails for the outbox from current state, so a link that
 * was used, expired or revoked before the send goes out as nothing.
 */
class PortalMail
{
    public static function link(Delivery $delivery): ?Mailable
    {
        $link = PortalLink::query()->with('access.contact', 'access.workspace')->find($delivery->subject_id);
        $access = $link?->access;

        if (! $link || ! $access || (int) $link->workspace_id !== (int) $delivery->workspace_id
            || $link->used_at !== null || $link->expires_at->isPast() || $link->token_encrypted === null
            || ! $access->isActive() || $access->version !== $link->access_version
            || ! $access->contact || $access->contact->normalized_email !== $delivery->recipient
            || ! CrmSetting::for($access->workspace)->portal_enabled) {
            return null;
        }

        return new PortalLinkMail($link, $link->token_encrypted);
    }

    public static function message(Delivery $delivery): ?Mailable
    {
        $activity = Activity::query()->with('contact.workspace', 'contact.owner')->find($delivery->subject_id);
        $owner = $activity?->contact?->owner;

        if (! $activity || $activity->type !== 'customer_message' || (int) $activity->workspace_id !== (int) $delivery->workspace_id || ! $owner) {
            return null;
        }

        // Only to the person the delivery was recorded for, while they still own the contact and are a member.
        if (User::normalizeEmail($owner->email) !== $delivery->recipient || ! $activity->contact->workspace->hasActiveMember($owner->getKey())) {
            return null;
        }

        return new PortalMessageMail($activity);
    }
}
