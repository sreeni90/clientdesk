<?php

namespace App\Actions\ClientDesk;

use App\Enums\Role;
use App\Models\Contact;
use App\Models\Deal;
use App\Models\User;
use App\Models\Workspace;
use App\Support\ClientDesk\Pipelines;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Adds a deal by hand or edits its title, amount and owner. New deals start
 * in the first open stage; stage changes go through MoveDeal.
 */
class SaveDeal
{
    public function handle(User $actor, Workspace $workspace, array $data, ?Deal $deal = null, ?Contact $contact = null): Deal
    {
        $isManager = $workspace->roleOf($actor)?->atLeast(Role::Manager) ?? false;

        $ownerId = $deal?->owner_id ?? $contact?->owner_id ?? $actor->getKey();
        if ($isManager && array_key_exists('owner_id', $data)) {
            $ownerId = $data['owner_id'] === null || $data['owner_id'] === '' ? null : (int) $data['owner_id'];
            if ($ownerId !== null && ! $workspace->hasActiveMember($ownerId)) {
                throw ValidationException::withMessages(['owner_id' => 'Choose an active member of this workspace.']);
            }
        } elseif (! $isManager && ! $deal) {
            $ownerId = $actor->getKey();
        }

        return DB::transaction(function () use ($workspace, $data, $deal, $contact, $ownerId) {
            $deal ??= new Deal;
            if (! $deal->exists) {
                $stage = Pipelines::for($workspace)->openStages()->first();
                if (! $stage) {
                    throw ValidationException::withMessages(['title' => 'The pipeline has no open stage. Ask a manager to add one.']);
                }
                $deal->workspace_id = $workspace->getKey();
                $deal->contact_id = $contact->getKey();
                $deal->stage_id = $stage->getKey();
            }
            $deal->fill([
                'title' => trim($data['title']),
                'amount_minor' => (int) $data['amount_minor'],
                'owner_id' => $ownerId,
            ]);
            $deal->save();

            return $deal;
        });
    }
}
