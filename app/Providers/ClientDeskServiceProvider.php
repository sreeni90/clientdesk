<?php

namespace App\Providers;

use App\Enums\Role;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

/**
 * ClientDesk abilities on the workspace. Sales members work their own
 * contacts and deals; managers import, configure the pipeline and see the
 * whole team; the owner exports and removes records for good.
 */
class ClientDeskServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $atLeast = fn (Role $role) => fn (User $user, Workspace $workspace) => $workspace->roleOf($user)?->atLeast($role) ?? false;

        Gate::define('crm.use', $atLeast(Role::Member));
        Gate::define('crm.team', $atLeast(Role::Manager));
        Gate::define('crm.import', $atLeast(Role::Manager));
        Gate::define('crm.pipeline', $atLeast(Role::Manager));
        Gate::define('crm.export', $atLeast(Role::Owner));

        Gate::define('crm.settings', $atLeast(Role::Manager));

        RateLimiter::for('portal-link', fn (Request $request) => [
            Limit::perMinute(5)->by('portal-link|'.$request->ip()),
            Limit::perHour(6)->by('portal-link|'.$request->route('ws').'|'.mb_strtolower(trim((string) $request->input('email')))),
        ]);
        RateLimiter::for('portal-resend', fn (Request $request) => Limit::perMinute(5)->by('portal-resend|'.($request->user()?->getKey() ?: $request->ip())));
        RateLimiter::for('portal', fn (Request $request) => Limit::perMinute(30)->by('portal|'.$request->ip()));
        RateLimiter::for('mail-sync', fn (Request $request) => Limit::perMinute(4)->by('mail-sync|'.($request->user()?->getKey() ?: $request->ip())));

        RateLimiter::for('imports', fn (Request $request) => Limit::perMinute(10)->by('imports|'.($request->user()?->getKey() ?: $request->ip())));
    }
}
