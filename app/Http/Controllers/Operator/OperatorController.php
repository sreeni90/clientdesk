<?php

namespace App\Http\Controllers\Operator;

use App\Http\Controllers\Controller;
use App\Models\Delivery;
use App\Support\Outbox;
use App\Support\Scheduler;
use App\Support\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Installation settings for operators. Operators get no implicit access to
 * workspace records: this screen shows counts and configuration only.
 */
class OperatorController extends Controller
{
    public function __construct(private Settings $settings) {}

    public function show(): View
    {
        return view('operator.show', [
            'registrationMode' => $this->settings->registrationMode(),
            'workspaceCreation' => $this->settings->workspaceCreation(),
            'mailVerifiedAt' => $this->settings->get('mail_verified_at'),
            'schedulerLastRun' => Scheduler::lastRun(),
            'schedulerRunning' => Scheduler::isRunning(),
            'outstandingDeliveries' => Delivery::query()->whereIn('state', [Delivery::PENDING, Delivery::FAILED])->count(),
            'environment' => [
                'Starter version' => config('starter.version'),
                'Laravel' => app()->version(),
                'PHP (web)' => PHP_VERSION,
                'Database' => config('database.default'),
                'Mailer' => config('mail.default'),
                'Cache' => config('cache.default'),
                'Sessions' => config('session.driver'),
                'Queue' => config('queue.default'),
            ],
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'registration_mode' => ['required', Rule::in(['open', 'invite', 'closed'])],
            'workspace_creation' => ['required', Rule::in(['operators', 'verified'])],
        ]);

        // Public registration depends on verification email, so mail must work first.
        if ($data['registration_mode'] === 'open' && ! $this->settings->get('mail_verified_at')) {
            throw ValidationException::withMessages(['registration_mode' => 'Send a successful test email before opening public registration.']);
        }

        $this->settings->set('registration_mode', $data['registration_mode']);
        $this->settings->set('workspace_creation', $data['workspace_creation']);

        return redirect()->route('operator.show')->with('status', 'Installation settings saved.')->setStatusCode(303);
    }

    public function testMail(Request $request): RedirectResponse
    {
        $user = $request->user();
        $delivery = Outbox::record(null, 'smtp_test:'.$user->getKey().':'.now()->format('YmdHisv'), $user->email, 'smtp_test');
        $state = Outbox::attempt($delivery);

        if ($state === Delivery::SENT && config('mail.default') === 'log') {
            return back()->with('status', 'Mail is set to write to the log file, so nothing was delivered. Configure SMTP in the private configuration file to send real email.')->setStatusCode(303);
        }

        if ($state === Delivery::SENT) {
            $this->settings->set('mail_verified_at', now()->toIso8601String());

            return back()->with('status', 'Test email sent to '.$user->email.'. Check that it arrived in the mailbox.')->setStatusCode(303);
        }

        // A one-off test should not keep retrying in the background.
        $delivery->refresh()->forceFill(['state' => Delivery::FAILED])->save();

        return back()->withErrors(['mail' => 'The test email failed ('.$delivery->last_error_code.'). Check the SMTP settings in the private configuration file.'])->setStatusCode(303);
    }
}
