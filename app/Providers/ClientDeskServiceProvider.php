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

        RateLimiter::for('imports', fn (Request $request) => Limit::perMinute(10)->by('imports|'.($request->user()?->getKey() ?: $request->ip())));
    }
}
