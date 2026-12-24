<?php

namespace App\Http\Controllers\Portal;

use App\Actions\ClientDesk\PortalAccounts;
use App\Http\Controllers\Controller;
use App\Models\Activity;
use App\Models\CrmSetting;
use App\Models\PortalLink;
use App\Models\Workspace;
use App\Support\ClientDesk\PortalSession;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * The customer portal. Customers never get a password: they ask for a
 * one-time link at the address they agreed to, and see only their own
 * contact's deals and the messages shared with them.
 */
class PortalController extends Controller
{
    public const LINK_SENT = 'If this address can use the portal, a sign-in link is on its way. It works once, for a short time.';

    public function show(Request $request, string $ws): View|RedirectResponse
    {
        $workspace = $this->workspace($ws);
        if (PortalSession::current($request, $workspace)) {
            return redirect()->route('portal.home', $workspace->slug);
        }

        return view('portal.sign-in', ['workspace' => $workspace, 'settings' => CrmSetting::for($workspace)]);
    }

    public function link(Request $request, PortalAccounts $portal, string $ws): RedirectResponse
    {
        $workspace = $this->workspace($ws);
        $data = $request->validate(['email' => ['required', 'email', 'max:254']], ['email.required' => 'Enter your email address.']);
        $portal->requestLink($workspace, $data['email']);

        return redirect()->route('portal.show', $workspace->slug)->with('status', self::LINK_SENT)->setStatusCode(303);
    }

    /** Moves the emailed token into the session, so it leaves the address bar, history and Referer. */
    public function token(Request $request, string $ws, string $token): RedirectResponse
    {
        $workspace = $this->workspace($ws);
        $request->session()->put('portal_token', ['workspace_id' => $workspace->getKey(), 'token' => $token]);

        return redirect()->route('portal.enter', $workspace->slug)->header('Referrer-Policy', 'no-referrer');
    }

    /** Asks for a click first, so mail scanners that open links do not use them up. */
    public function enter(Request $request, string $ws): View
    {
        $workspace = $this->workspace($ws);
        $token = $this->sessionToken($request, $workspace);
        $link = $token ? PortalLink::query()->where('workspace_id', $workspace->getKey())->where('token_hash', PortalLink::hashToken($token))->first() : null;
        $usable = $link && $link->used_at === null && $link->expires_at->isFuture();

        return view('portal.enter', ['workspace' => $workspace, 'usable' => $usable]);
    }

    public function enterStore(Request $request, PortalAccounts $portal, string $ws): RedirectResponse
    {
        $workspace = $this->workspace($ws);
        $token = $this->sessionToken($request, $workspace);
        $request->session()->forget('portal_token');
        $access = $token ? $portal->consume($workspace, $token) : null;

        if (! $access) {
            return redirect()->route('portal.show', $workspace->slug)
                ->withErrors(['email' => 'That sign-in link has expired or was already used. Ask for a new one below.'])
                ->setStatusCode(303);
        }

        PortalSession::start($request, $access);

        return redirect()->route('portal.home', $workspace->slug)->setStatusCode(303);
    }

    public function home(Request $request, string $ws): View|RedirectResponse
    {
        $workspace = $this->workspace($ws);
        $access = PortalSession::current($request, $workspace);
        if (! $access) {
            return $this->signedOut($workspace);
        }

        $contact = $access->contact->load('company', 'owner');
        $pipeline = $workspace->pipeline;

        return view('portal.home', [
            'workspace' => $workspace,
            'settings' => CrmSetting::for($workspace),
            'contact' => $contact,
            'currency' => $pipeline?->currency,
            'deals' => $contact->deals()->with('stage')->latest('id')->limit(50)->get(),
            'messages' => $contact->activities()->whereNotNull('shared_at')->whereIn('type', Activity::SHAREABLE)
                ->with('actor')->orderByDesc('occurred_at')->orderByDesc('id')->limit(50)->get()->reverse()->values(),
        ]);
    }

    public function message(Request $request, PortalAccounts $portal, string $ws): RedirectResponse
    {
        $workspace = $this->workspace($ws);
        $access = PortalSession::current($request, $workspace);
        if (! $access) {
            return $this->signedOut($workspace);
        }

        $data = $request->validate(['message' => ['required', 'string', 'max:2000']], ['message.required' => 'Write a message first.']);
        $portal->customerMessage($access, $data['message']);

        return redirect()->route('portal.home', $workspace->slug)->with('status', 'Message sent.')->setStatusCode(303);
    }

    public function leave(Request $request, string $ws): RedirectResponse
    {
        $workspace = $this->workspace($ws);
        PortalSession::end($request);

        return redirect()->route('portal.show', $workspace->slug)->with('status', 'You signed out of the portal.')->setStatusCode(303);
    }

    public function close(Request $request, PortalAccounts $portal, string $ws): RedirectResponse
    {
        $workspace = $this->workspace($ws);
        $access = PortalSession::current($request, $workspace);
        if (! $access) {
            return $this->signedOut($workspace);
        }

        $request->validateWithBag('close', ['confirm' => ['accepted']], ['confirm.accepted' => 'Tick the box to confirm.']);
        $portal->revoke(null, $access->contact, 'customer');
        PortalSession::end($request);

        return redirect()->route('portal.show', $workspace->slug)
            ->with('status', 'Your portal access is closed. You will get no more sign-in emails.')->setStatusCode(303);
    }

    /** The portal exists only for a workspace that turned it on; anything else is a plain 404. */
    private function workspace(string $slug): Workspace
    {
        $workspace = Workspace::query()->where('slug', $slug)->first();
        abort_unless($workspace && CrmSetting::for($workspace)->portal_enabled, 404);

        return $workspace;
    }

    private function sessionToken(Request $request, Workspace $workspace): ?string
    {
        $data = $request->session()->get('portal_token');

        return is_array($data) && (int) ($data['workspace_id'] ?? 0) === (int) $workspace->getKey() ? (string) $data['token'] : null;
    }

    private function signedOut(Workspace $workspace): RedirectResponse
    {
        return redirect()->route('portal.show', $workspace->slug)
            ->with('status', 'Your portal session ended. Ask for a new sign-in link.')->setStatusCode(303);
    }
}
