<?php

namespace App\Http\Controllers;

use App\Actions\Workspaces\AcceptInvitation;
use App\Models\Invitation;
use App\Models\User;
use App\Support\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class InvitationController extends Controller
{
    /**
     * Exchange the emailed token for a session entry and redirect, so the
     * token leaves the address bar, history and any Referer header.
     */
    public function show(Request $request, string $token): RedirectResponse
    {
        $invitation = Invitation::findPendingByToken($token);
        abort_unless($invitation, 404);

        $request->session()->put('invitation.id', $invitation->getKey());

        return redirect()->route('invitations.accept.show')->header('Referrer-Policy', 'no-referrer');
    }

    public function accept(Request $request, Settings $settings): View
    {
        $invitation = $this->sessionInvitation($request);
        $user = $request->user();

        return view('invitations.accept', [
            'invitation' => $invitation,
            'user' => $user,
            'emailMatches' => $user && User::normalizeEmail($user->email) === $invitation->email,
            'canRegister' => in_array($settings->registrationMode(), ['open', 'invite'], true)
                && ! User::query()->where('email', $invitation->email)->exists(),
        ]);
    }

    public function store(Request $request, AcceptInvitation $accept): RedirectResponse
    {
        $id = (int) $request->session()->get('invitation.id');
        abort_unless($id, 404);

        $membership = $accept->handle($request->user(), $id);
        $request->session()->forget('invitation.id');

        return redirect()->route('workspaces.show', $membership->workspace->slug)
            ->with('status', 'You joined '.$membership->workspace->name.'.')
            ->setStatusCode(303);
    }

    private function sessionInvitation(Request $request): Invitation
    {
        $id = $request->session()->get('invitation.id');
        $invitation = $id ? Invitation::query()->pending()->with('workspace')->whereKey($id)->first() : null;
        abort_unless($invitation, 404);

        return $invitation;
    }
}
