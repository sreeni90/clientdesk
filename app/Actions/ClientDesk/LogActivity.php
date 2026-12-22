<?php

namespace App\Actions\ClientDesk;

use App\Models\Activity;
use App\Models\Contact;
use App\Models\User;
use Carbon\CarbonImmutable;

/** Adds a note, call, email or meeting to a contact's timeline. */
class LogActivity
{
    public function handle(User $actor, Contact $contact, string $type, string $note, ?CarbonImmutable $occurredAt = null): Activity
    {
        return Activity::query()->create([
            'workspace_id' => $contact->workspace_id,
            'contact_id' => $contact->getKey(),
            'actor_id' => $actor->getKey(),
            'type' => in_array($type, Activity::LOGGABLE, true) ? $type : 'note',
            'note' => trim($note),
            'occurred_at' => $occurredAt ?? now(),
        ]);
    }
}
