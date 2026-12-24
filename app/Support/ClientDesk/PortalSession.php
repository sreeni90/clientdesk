<?php

namespace App\Support\ClientDesk;

use App\Models\CrmSetting;
use App\Models\PortalAccess;
use App\Models\Workspace;
use Illuminate\Http\Request;

/**
 * The customer's portal session, kept apart from team sign-ins under its own
 * session key. Every request rechecks the access row, so removing access or
 * turning the portal off ends the session on the next page load.
 */
class PortalSession
{
    private const KEY = 'portal';

    public static function start(Request $request, PortalAccess $access): void
    {
        $request->session()->regenerate();
        $request->session()->put(self::KEY, [
            'workspace_id' => $access->workspace_id,
            'access_id' => $access->getKey(),
            'version' => $access->version,
            'seen' => now()->getTimestamp(),
            'started' => now()->getTimestamp(),
        ]);
    }

    public static function current(Request $request, Workspace $workspace): ?PortalAccess
    {
        $data = $request->session()->get(self::KEY);
        if (! is_array($data) || (int) ($data['workspace_id'] ?? 0) !== (int) $workspace->getKey()) {
            return null;
        }

        $idle = (int) config('clientdesk.portal.idle_minutes') * 60;
        if (now()->getTimestamp() - (int) ($data['seen'] ?? 0) > $idle) {
            self::end($request);

            return null;
        }

        $access = PortalAccess::query()->with('contact')->whereKey((int) $data['access_id'])->first();
        $valid = $access
            && (int) $access->workspace_id === (int) $workspace->getKey()
            && $access->isActive()
            && $access->version === (int) $data['version']
            && $access->contact
            && $access->contact->normalized_email === $access->consented_email
            && ($settings = CrmSetting::for($workspace))->portal_enabled
            // Turning the portal off and on again ends the sessions from before.
            && (! $settings->portal_enabled_at || (int) ($data['started'] ?? 0) >= $settings->portal_enabled_at->getTimestamp());

        if (! $valid) {
            self::end($request);

            return null;
        }

        $data['seen'] = now()->getTimestamp();
        $request->session()->put(self::KEY, $data);
        if (! $access->last_seen_at || $access->last_seen_at->lt(now()->subMinutes(5))) {
            $access->forceFill(['last_seen_at' => now()])->saveQuietly();
        }

        return $access;
    }

    public static function end(Request $request): void
    {
        $request->session()->forget(self::KEY);
    }
}
