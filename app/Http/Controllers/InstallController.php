<?php

namespace App\Http\Controllers;

use App\Http\Requests\InstallRequest;
use App\Support\Installation;
use App\Support\Installer;
use App\Support\Preflight;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * The browser installer. It stays closed until a setup secret exists in a
 * private file, and closes for good once setup finishes.
 */
class InstallController extends Controller
{
    private function guard(): ?Response
    {
        return match (true) {
            Installation::state() === Installation::INSTALLED => abort(404),
            Installation::state() === Installation::UNKNOWN => response()->view('errors.unavailable', [], 503),
            ! Installation::secretExists() => response()->view('install.locked', [], 403),
            default => null,
        };
    }

    private function unlocked(Request $request): bool
    {
        $fingerprint = Installation::secretFingerprint();

        return $fingerprint !== null && hash_equals($fingerprint, (string) $request->session()->get('installer.unlocked'));
    }

    public function show(Request $request): View|Response
    {
        if ($blocked = $this->guard()) {
            return $blocked;
        }

        if (! $this->unlocked($request)) {
            return view('install.unlock');
        }

        $checks = Preflight::run();

        return view('install.setup', [
            'checks' => $checks,
            'passes' => Preflight::passes($checks),
            'resuming' => ! empty(Installation::journal()['steps'] ?? []),
            'timezones' => \DateTimeZone::listIdentifiers(),
        ]);
    }

    public function unlock(Request $request): RedirectResponse|Response
    {
        if ($blocked = $this->guard()) {
            return $blocked;
        }

        $request->validate(['secret' => ['required', 'string', 'max:512']]);

        if (! Installation::secretMatches((string) $request->input('secret'))) {
            throw ValidationException::withMessages(['secret' => 'That setup secret is not correct.']);
        }

        $request->session()->regenerate();
        $request->session()->put('installer.unlocked', Installation::secretFingerprint());

        return redirect()->route('install.show')->setStatusCode(303);
    }

    public function store(InstallRequest $request, Installer $installer): RedirectResponse|Response
    {
        if ($blocked = $this->guard()) {
            return $blocked;
        }
        abort_unless($this->unlocked($request), 403);

        if (! Preflight::passes(Preflight::run())) {
            throw ValidationException::withMessages(['preflight' => 'Fix the failed checks before continuing.']);
        }

        $installer->run($request->validated());

        $request->session()->invalidate();

        return redirect('/login')->with('status', 'Setup is complete. Sign in with the owner account.')->setStatusCode(303);
    }
}
