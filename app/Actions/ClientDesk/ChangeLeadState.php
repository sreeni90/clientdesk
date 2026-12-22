<?php

namespace App\Actions\ClientDesk;

use App\Models\Activity;
use App\Models\Contact;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Lead status moves new → contacted → qualified or disqualified. Qualifying
 * goes through QualifyContact so the deal is created with it. A disqualified
 * lead can be reconsidered (back to contacted); a qualified lead stays.
 */
class ChangeLeadState
{
    public const ALLOWED = [
        Contact::NEW => [Contact::CONTACTED, Contact::DISQUALIFIED],
        Contact::CONTACTED => [Contact::DISQUALIFIED],
        Contact::DISQUALIFIED => [Contact::CONTACTED],
        Contact::QUALIFIED => [],
    ];

    public function handle(User $actor, Contact $contact, string $to): Contact
    {
        return DB::transaction(function () use ($actor, $contact, $to) {
            $contact = Contact::query()->whereKey($contact->getKey())->lockForUpdate()->firstOrFail();
            $from = $contact->lead_state;

            if ($from === $to) {
                return $contact;
            }
            if (! in_array($to, self::ALLOWED[$from] ?? [], true)) {
                throw ValidationException::withMessages(['state' => 'A '.$from.' lead cannot become '.$to.'.']);
            }

            $contact->lead_state = $to;
            $contact->save();

            Activity::query()->create([
                'workspace_id' => $contact->workspace_id,
                'contact_id' => $contact->getKey(),
                'actor_id' => $actor->getKey(),
                'type' => 'state',
                'note' => ucfirst($from).' → '.ucfirst($to),
                'occurred_at' => now(),
            ]);

            return $contact;
        });
    }
}
