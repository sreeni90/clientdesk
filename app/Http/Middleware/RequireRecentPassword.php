<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Like the framework's password.confirm, but safe for POST and DELETE routes:
 * after confirming, the user returns to the page that held the form.
 */
class RequireRecentPassword
{
    public function handle(Request $request, Closure $next): Response
    {
        $confirmedAt = (int) $request->session()->get('auth.password_confirmed_at', 0);

        if (time() - $confirmedAt < (int) config('auth.password_timeout', 10800)) {
            return $next($request);
        }

        $back = $request->isMethod('GET') ? $request->fullUrl() : url()->previous(route('dashboard'));
        $request->session()->put('url.intended', $back);

        return redirect()->route('password.confirm')->with('status', 'Confirm your password to continue.')->setStatusCode(303);
    }
}
