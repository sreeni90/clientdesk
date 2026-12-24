<?php

namespace App\Http\Controllers\ClientDesk;

use App\Http\Controllers\Controller;
use App\Models\MailAccount;
use App\Support\ActivityLogger;
use App\Support\ClientDesk\Mail\MailSyncException;
use App\Support\ClientDesk\MailSync;
use App\Support\CurrentWorkspace;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Managers connect the workspace mailbox, test it and run a sync by hand. */
class MailSyncController extends Controller
{
    public function update(Request $request, CurrentWorkspace $current): RedirectResponse
    {
        $workspace = $current->workspace;
        $this->authorize('crm.settings', $workspace);
        $account = $workspace->mailAccount;

        $data = $request->validateWithBag('mail', [
            'host' => ['required', 'string', 'max:255', 'regex:/^[A-Za-z0-9.\-:\[\]]+$/'],
            'port' => ['required', 'integer', 'between:1,65535'],
            'security' => ['required', Rule::in(MailAccount::SECURITY)],
            'username' => ['required', 'string', 'max:255'],
            'password' => [$account ? 'nullable' : 'required', 'string', 'max:500'],
            'folder' => ['required', 'string', 'max:255'],
            'retention_days' => ['required', 'integer', 'between:0,3650'],
            'enabled' => ['boolean'],
        ], [
            'host.required' => 'Enter the IMAP server name, such as imap.example.com.',
            'host.regex' => 'Enter a server name such as imap.example.com.',
            'username.required' => 'Enter the mailbox username.',
            'folder.required' => 'Enter the folder to read, usually INBOX.',
            'password.required' => 'Enter the mailbox password or app password.',
        ]);

        $account ??= new MailAccount;
        $changedServer = $account->exists && ($account->host !== $data['host'] || $account->username !== $data['username'] || $account->folder !== $data['folder'] || (int) $account->port !== (int) $data['port']);
        $account->forceFill([
            'host' => strtolower(trim($data['host'])),
            'port' => (int) $data['port'],
            'security' => $data['security'],
            'username' => trim($data['username']),
            'folder' => trim($data['folder']),
            'retention_days' => (int) $data['retention_days'],
            'enabled' => $request->boolean('enabled'),
            'updated_by' => $request->user()->getKey(),
        ]);
        if (filled($data['password'] ?? null)) {
            $account->password_encrypted = $data['password'];
        }
        if ($changedServer) {
            // A different mailbox starts its own position; Message-IDs still stop duplicates.
            $account->uidvalidity = null;
            $account->last_uid = 0;
        }
        $account->workspace_id = $workspace->getKey();
        $account->save();

        ActivityLogger::record($workspace, $request->user(), 'mail_sync.saved', $account);

        return redirect()->route('connections.show', $workspace->slug)->with('status', $account->enabled
            ? 'Email sync saved and on. Use Test connection to check the details.'
            : 'Email sync saved. It is off until you tick "Copy emails".')->setStatusCode(303);
    }

    public function test(Request $request, CurrentWorkspace $current, MailSync $sync): RedirectResponse
    {
        $workspace = $current->workspace;
        $this->authorize('crm.settings', $workspace);
        $account = $workspace->mailAccount;
        abort_unless($account, 404);

        try {
            $state = $sync->test($account);
            $status = 'Connected. The folder holds '.$state['exists'].' '.($state['exists'] === 1 ? 'message' : 'messages').'.';
            $account->forceFill(['last_error' => null])->save();
        } catch (MailSyncException $e) {
            $account->forceFill(['last_error' => $e->reason, 'last_attempt_at' => now()])->save();

            return redirect()->route('connections.show', $workspace->slug)
                ->withErrors(['host' => MailSyncException::describe($e->reason)], 'mail')->setStatusCode(303);
        }

        return redirect()->route('connections.show', $workspace->slug)->with('status', $status)->setStatusCode(303);
    }

    public function sync(Request $request, CurrentWorkspace $current, MailSync $sync): RedirectResponse
    {
        $workspace = $current->workspace;
        $this->authorize('crm.settings', $workspace);
        $account = $workspace->mailAccount;
        abort_unless($account, 404);
        if (! $account->enabled) {
            return redirect()->route('connections.show', $workspace->slug)
                ->withErrors(['enabled' => 'Turn on "Copy emails" first.'], 'mail')->setStatusCode(303);
        }

        try {
            $result = $sync->run($account);
        } catch (MailSyncException $e) {
            return redirect()->route('connections.show', $workspace->slug)
                ->withErrors(['host' => MailSyncException::describe($e->reason)], 'mail')->setStatusCode(303);
        }

        $status = $result === null
            ? 'A sync is already running. Try again in a minute.'
            : 'Sync done: '.$result['copied'].' '.($result['copied'] === 1 ? 'email' : 'emails').' copied to timelines.'
                .($result['more'] ? ' More are waiting; they come in with the next sync.' : '');

        return redirect()->route('connections.show', $workspace->slug)->with('status', $status)->setStatusCode(303);
    }

    public function destroy(Request $request, CurrentWorkspace $current): RedirectResponse
    {
        $workspace = $current->workspace;
        $this->authorize('crm.settings', $workspace);
        $account = $workspace->mailAccount;
        abort_unless($account, 404);
        $account->delete();
        ActivityLogger::record($workspace, $request->user(), 'mail_sync.removed');

        return redirect()->route('connections.show', $workspace->slug)
            ->with('status', 'Mailbox disconnected and its password deleted. Emails already copied stay on the timelines.')->setStatusCode(303);
    }
}
