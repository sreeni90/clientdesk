<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\View\View;

class PasswordResetController extends Controller
{
    public function request(): View
    {
        return view('auth.forgot-password');
    }

    /** The response is the same whether or not the address has an account. */
    public function email(Request $request): RedirectResponse
    {
        $request->validate(['email' => ['required', 'email', 'max:255']]);

        try {
            Password::sendResetLink(['email' => User::normalizeEmail($request->input('email'))]);
        } catch (\Throwable $e) {
            Log::warning('Password reset email failed', ['error' => class_basename($e)]);
        }

        return back()->with('status', 'If an account exists for that address, we have emailed a reset link.')->setStatusCode(303);
    }

    /** Exchange the token in the link for the session, so it leaves the address bar. */
    public function exchange(Request $request, string $token): RedirectResponse
    {
        $request->session()->put('password_reset.token', $token);
        $request->session()->put('password_reset.email', User::normalizeEmail((string) $request->query('email')));

        return redirect()->route('password.reset.form')->header('Referrer-Policy', 'no-referrer');
    }

    public function edit(Request $request): View|RedirectResponse
    {
        if (! $request->session()->has('password_reset.token')) {
            return redirect()->route('password.request');
        }

        return view('auth.reset-password', ['email' => $request->session()->get('password_reset.email')]);
    }

    public function update(Request $request): RedirectResponse
    {
        $token = $request->session()->get('password_reset.token');
        if (! $token) {
            return redirect()->route('password.request');
        }

        $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'confirmed', 'max:1024', PasswordRule::defaults()],
        ]);

        $status = Password::reset(
            ['email' => User::normalizeEmail($request->input('email')), 'password' => $request->input('password'), 'token' => $token],
            function (User $user, string $password) {
                $user->forceFill(['password' => $password, 'remember_token' => Str::random(60)])->save();
                event(new PasswordReset($user));
            },
        );

        if ($status !== Password::PASSWORD_RESET) {
            return back()->withErrors(['email' => __($status)])->withInput($request->only('email'));
        }

        $request->session()->forget(['password_reset.token', 'password_reset.email']);

        return redirect()->route('login')->with('status', 'Your password has been reset. You can sign in now.')->setStatusCode(303);
    }
}
