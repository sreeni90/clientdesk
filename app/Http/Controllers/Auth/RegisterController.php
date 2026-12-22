<?php

namespace App\Http\Controllers\Auth;

use App\Actions\Auth\RegisterUser;
use App\Http\Controllers\Controller;
use App\Http\Requests\RegisterRequest;
use App\Models\Invitation;
use App\Support\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class RegisterController extends Controller
{
    public function __construct(private Settings $settings) {}

    /**
     * Open mode allows anyone. Invite mode allows registration only for the
     * address of a pending invitation held in this session. Closed allows none.
     */
    private function allowedEmail(Request $request): string|bool
    {
        $mode = $this->settings->registrationMode();

        if ($mode === 'open') {
            return true;
        }

        if ($mode === 'invite' && ($id = $request->session()->get('invitation.id'))) {
            $invitation = Invitation::query()->pending()->whereKey($id)->first();

            return $invitation ? $invitation->email : false;
        }

        return false;
    }

    public function create(Request $request): View
    {
        $allowed = $this->allowedEmail($request);
        abort_if($allowed === false, 404);

        return view('auth.register', ['lockedEmail' => is_string($allowed) ? $allowed : null]);
    }

    public function store(RegisterRequest $request, RegisterUser $register): RedirectResponse
    {
        $allowed = $this->allowedEmail($request);
        abort_if($allowed === false, 404);

        $data = $request->validated();
        if (is_string($allowed) && $data['email'] !== $allowed) {
            return back()->withErrors(['email' => 'Use the address this invitation was sent to.'])->withInput();
        }

        $user = $register->handle($data);

        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->route('verification.notice')->setStatusCode(303);
    }
}
