<?php

namespace App\Http\Controllers\ClientDesk;

use App\Models\Company;
use App\Models\Contact;
use App\Models\Deal;
use App\Models\Reminder;
use App\Models\Workspace;
use Illuminate\Http\Request;

/**
 * Records are looked up inside the current workspace first, then checked
 * against the policy. Both failures answer 404, so a sales member cannot
 * tell an unassigned contact from one that does not exist.
 */
trait FindsRecords
{
    protected function contact(Request $request, Workspace $workspace, int $id, string $ability = 'view'): Contact
    {
        $contact = $workspace->contacts()->whereKey($id)->first();
        abort_unless($contact && $request->user()->can($ability, $contact), 404);

        return $contact;
    }

    protected function deal(Request $request, Workspace $workspace, int $id, string $ability = 'view'): Deal
    {
        $deal = $workspace->deals()->whereKey($id)->first();
        abort_unless($deal && $request->user()->can($ability, $deal), 404);

        return $deal;
    }

    protected function company(Request $request, Workspace $workspace, int $id, string $ability = 'view'): Company
    {
        $company = $workspace->companies()->whereKey($id)->first();
        abort_unless($company && $request->user()->can($ability, $company), 404);

        return $company;
    }

    protected function reminder(Request $request, Workspace $workspace, int $id): Reminder
    {
        $reminder = $workspace->reminders()->whereKey($id)->first();
        abort_unless($reminder && $request->user()->can('update', $reminder), 404);

        return $reminder;
    }
}
