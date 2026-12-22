<?php

namespace App\Actions\ClientDesk;

use App\Models\Activity;
use App\Models\Contact;
use App\Models\Deal;
use App\Models\Stage;
use App\Models\User;
use App\Support\ClientDesk\Pipelines;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Qualifying a lead creates its open deal and the conversion entry in one
 * transaction. The deal carries a conversion key that is unique per
 * workspace, so a replayed or simultaneous request returns the same deal.
 */
class QualifyContact
{
    /**
     * @return array{0: Deal, 1: bool} the deal and whether this call created it
     */
    public function handle(User $actor, Contact $contact, array $data = []): array
    {
        $key = self::conversionKey($contact);

        try {
            return DB::transaction(function () use ($actor, $contact, $data, $key) {
                $contact = Contact::query()->whereKey($contact->getKey())->lockForUpdate()->firstOrFail();

                $existing = $this->existing($contact, $key);
                if ($existing) {
                    return [$existing, false];
                }
                if (! in_array($contact->lead_state, [Contact::NEW, Contact::CONTACTED], true)) {
                    throw ValidationException::withMessages(['state' => 'Only a new or contacted lead can be qualified.']);
                }

                $pipeline = Pipelines::for($contact->workspace);
                $stage = $pipeline->openStages()->first();
                if (! $stage instanceof Stage) {
                    throw ValidationException::withMessages(['state' => 'The pipeline has no open stage. Ask a manager to add one.']);
                }

                $deal = new Deal([
                    'title' => trim((string) ($data['title'] ?? '')) ?: $contact->name,
                    'amount_minor' => (int) ($data['amount_minor'] ?? 0),
                    'owner_id' => $contact->owner_id ?? $actor->getKey(),
                ]);
                $deal->workspace_id = $contact->workspace_id;
                $deal->contact_id = $contact->getKey();
                $deal->stage_id = $stage->getKey();
                $deal->conversion_key = $key;
                $deal->save();

                $contact->lead_state = Contact::QUALIFIED;
                $contact->save();

                Activity::query()->create([
                    'workspace_id' => $contact->workspace_id,
                    'contact_id' => $contact->getKey(),
                    'deal_id' => $deal->getKey(),
                    'actor_id' => $actor->getKey(),
                    'type' => 'qualified',
                    'note' => 'Qualified. Deal "'.$deal->title.'" opened in '.$stage->label.'.',
                    'occurred_at' => now(),
                ]);

                return [$deal, true];
            });
        } catch (UniqueConstraintViolationException) {
            return [$this->existing($contact, $key) ?? throw new \RuntimeException('Conversion conflict without a deal.'), false];
        }
    }

    public static function conversionKey(Contact $contact): string
    {
        return 'contact:'.$contact->getKey();
    }

    private function existing(Contact $contact, string $key): ?Deal
    {
        return Deal::query()->where('workspace_id', $contact->workspace_id)->where('conversion_key', $key)->first();
    }
}
