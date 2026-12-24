<?php

namespace App\Http\Controllers\ClientDesk;

use App\Http\Controllers\Controller;
use App\Models\CrmSetting;
use App\Models\PortalAccess;
use App\Support\ActivityLogger;
use App\Support\ClientDesk\MailSync;
use App\Support\CurrentWorkspace;
use App\Support\Scheduler;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** The Portal & email page: managers turn the customer portal on and set up email sync. */
class PortalSettingsController extends Controller
{
    public function show(Request $request, CurrentWorkspace $current): View
    {
        $workspace = $current->workspace;
        $this->authorize('crm.settings', $workspace);

        return view('clientdesk.connections', [
            'workspace' => $workspace,
            'settings' => CrmSetting::for($workspace),
            'activeAccesses' => PortalAccess::query()->where('workspace_id', $workspace->getKey())->whereNull('revoked_at')->count(),
            'account' => $workspace->mailAccount,
            'syncAvailable' => MailSync::available(),
            'cronRunning' => Scheduler::isRunning(),
        ]);
    }

    public function update(Request $request, CurrentWorkspace $current): RedirectResponse
    {
        $workspace = $current->workspace;
        $this->authorize('crm.settings', $workspace);
        $data = $request->validateWithBag('portal', [
            'portal_enabled' => ['boolean'],
            'portal_welcome' => ['nullable', 'string', 'max:1000'],
        ]);

        $settings = CrmSetting::for($workspace);
        $wasOn = (bool) $settings->portal_enabled;
        $settings->forceFill([
            'portal_enabled' => $request->boolean('portal_enabled'),
            'portal_welcome' => trim((string) ($data['portal_welcome'] ?? '')) ?: null,
        ])->save();

        if (! $wasOn && $settings->portal_enabled) {
            $settings->forceFill(['portal_enabled_at' => now()])->save();
        }
        if ($wasOn !== $settings->portal_enabled) {
            ActivityLogger::record($workspace, $request->user(), $settings->portal_enabled ? 'portal.enabled' : 'portal.disabled');
        }

        return redirect()->route('connections.show', $workspace->slug)->with('status', $settings->portal_enabled
            ? 'Customer portal saved. It is on.'
            : 'Customer portal saved. It is off, and no customer can sign in.')->setStatusCode(303);
    }
}
