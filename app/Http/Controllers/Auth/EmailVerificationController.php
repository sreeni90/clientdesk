<?php

namespace App\Http\Controllers\Auth;

use App\Actions\Auth\RegisterUser;
use App\Http\Controllers\Controller;
use Illuminate\Auth\Events\Verified;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class EmailVerificationController extends Controller
{
    public function notice(Request $request): View|RedirectResponse
    {
        return $request->user()->hasVerifiedEmail()
            ? redirect()->intended(route('dashboard'))
            : view('auth.verify-email');
    }

    /** The emailed link opens a confirmation page. Nothing changes on GET. */
    public function show(Request $request, string $id, string $hash): View
    {
        $this->assertLinkMatches($request, $id, $hash);

        return view('auth.verify-email-confirm', ['action' => $request->fullUrl()]);
    }

    public function verify(Request $request, string $id, string $hash): RedirectResponse
    {
        $this->assertLinkMatches($request, $id, $hash);
        $user = $request->user();

        if (! $user->hasVerifiedEmail() && $user->markEmailAsVerified()) {
            event(new Verified($user));
        }

        return redirect()->intended(route('dashboard'))->with('status', 'Your email address is verified.')->setStatusCode(303);
    }

    public function resend(Request $request): RedirectResponse
    {
        if ($request->user()->hasVerifiedEmail()) {
            return redirect()->route('dashboard')->setStatusCode(303);
        }

        $sent = RegisterUser::sendVerification($request->user());

        return back()->with('status', $sent
            ? 'A new verification link has been sent to your email address.'
            : 'We could not send the email just now. Try again later or contact the site operator.')->setStatusCode(303);
    }

    private function assertLinkMatches(Request $request, string $id, string $hash): void
    {
        $user = $request->user();
        abort_unless(hash_equals((string) $user->getKey(), $id), 404);
        abort_unless(hash_equals(sha1($user->getEmailForVerification()), $hash), 404);
    }
}
