<?php

namespace App\Http\Controllers;

use App\Actions\Auth\RegisterUser;
use App\Http\Requests\ProfileRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ProfileController extends Controller
{
    public function edit(Request $request): View
    {
        return view('profile.edit', ['user' => $request->user()]);
    }

    /** Only allowlisted fields are written; operator flags and verification are ignored. */
    public function update(ProfileRequest $request): RedirectResponse
    {
        $user = $request->user();
        $data = $request->safe()->only(['name', 'email', 'timezone', 'theme']);
        $emailChanged = $data['email'] !== $user->email;

        if ($emailChanged && ! Hash::check((string) $request->input('current_password'), $user->password)) {
            throw ValidationException::withMessages(['current_password' => 'Enter your current password to change your email address.']);
        }

        $user->fill($data);
        if ($emailChanged) {
            $user->email_verified_at = null;
        }
        $user->save();

        if ($emailChanged) {
            RegisterUser::sendVerification($user);
        }

        return redirect()->route('profile.edit')->with('status', $emailChanged
            ? 'Profile saved. Check your new address for a verification link.'
            : 'Profile saved.')->setStatusCode(303);
    }

    public function password(Request $request): RedirectResponse
    {
        // Own error bag: the details form above has a current-password field too.
        $request->validateWithBag('password', [
            'current_password' => ['required', 'string', 'current_password'],
            'password' => ['required', 'confirmed', 'max:1024', Password::defaults()],
        ]);

        $request->user()->forceFill(['password' => $request->input('password')])->save();
        $request->session()->regenerate();

        return redirect()->route('profile.edit')->with('status', 'Password changed.')->setStatusCode(303);
    }
}
