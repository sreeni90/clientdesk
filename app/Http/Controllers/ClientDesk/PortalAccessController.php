<?php

namespace App\Http\Controllers\ClientDesk;

use App\Actions\ClientDesk\PortalAccounts;
use App\Http\Controllers\Controller;
use App\Support\ActivityLogger;
use App\Support\CurrentWorkspace;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Portal access, shared updates and the email-sync choice on a contact page.
 * Anyone who may work the contact (its owner or a manager) may use them.
 */
class PortalAccessController extends Controller
{
    use FindsRecords;

    public function grant(Request $request, CurrentWorkspace $current, PortalAccounts $portal, int $contact): RedirectResponse
    {
        $workspace = $current->workspace;
        $contact = $this->contact($request, $workspace, $contact, 'update');
        $request->validateWithBag('portal', ['consent' => ['accepted']], [
            'consent.accepted' => 'Confirm that '.$contact->name.' agreed to receive sign-in emails.',
        ]);
        $portal->grant($request->user(), $contact);

        return $this->back($workspace, $contact, 'Portal access given. '.$contact->name.' has been emailed a sign-in link.');
    }

    public function resend(Request $request, CurrentWorkspace $current, PortalAccounts $portal, int $contact): RedirectResponse
    {
        $workspace = $current->workspace;
        $contact = $this->contact($request, $workspace, $contact, 'update');
        $portal->resend($request->user(), $contact);

        return $this->back($workspace, $contact, 'A new sign-in link is on its way to '.$contact->email.'.');
    }

    public function revoke(Request $request, CurrentWorkspace $current, PortalAccounts $portal, int $contact): RedirectResponse
    {
        $workspace = $current->workspace;
        $contact = $this->contact($request, $workspace, $contact, 'update');
        $portal->revoke($request->user(), $contact);

        return $this->back($workspace, $contact, 'Portal access removed. Any open portal session has ended.');
    }

    public function share(Request $request, CurrentWorkspace $current, PortalAccounts $portal, int $contact): RedirectResponse
    {
        $workspace = $current->workspace;
        $contact = $this->contact($request, $workspace, $contact, 'update');
        $data = $request->validateWithBag('update', ['update' => ['required', 'string', 'max:2000']], ['update.required' => 'Write the update first.']);
        $portal->shareUpdate($request->user(), $contact, $data['update']);

        return $this->back($workspace, $contact, 'Update shared. '.$contact->name.' sees it in the portal.');
    }

    public function emailSync(Request $request, CurrentWorkspace $current, int $contact): RedirectResponse
    {
        $workspace = $current->workspace;
        $contact = $this->contact($request, $workspace, $contact, 'update');
        $on = $request->boolean('email_sync');
        $contact->forceFill(['email_sync' => $on])->save();
        ActivityLogger::record($workspace, $request->user(), $on ? 'contact.email_sync_on' : 'contact.email_sync_off', $contact);

        return $this->back($workspace, $contact, $on
            ? 'Emails with '.$contact->name.' will be copied to the timeline.'
            : 'Emails with '.$contact->name.' will no longer be copied. Emails already copied stay on the timeline.');
    }

    private function back($workspace, $contact, string $status): RedirectResponse
    {
        return redirect()->to(route('contacts.show', [$workspace->slug, $contact->id]).'#portal-heading')->with('status', $status)->setStatusCode(303);
    }
}
