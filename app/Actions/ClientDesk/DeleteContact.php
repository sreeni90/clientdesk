<?php

namespace App\Actions\ClientDesk;

use App\Models\Contact;
use App\Models\User;
use App\Support\ActivityLogger;
use Illuminate\Support\Facades\DB;

/** Permanent removal, owner only: the contact, its deals, timeline and follow-ups. */
class DeleteContact
{
    public function handle(User $actor, Contact $contact): void
    {
        DB::transaction(function () use ($actor, $contact) {
            $workspace = $contact->workspace;
            $contact->delete(); // deals, activities and reminders go by foreign key cascade
            ActivityLogger::record($workspace, $actor, 'contact.deleted');
        });
    }
}
