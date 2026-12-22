<?php

namespace App\Http\Middleware;

use App\Support\CurrentWorkspace;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Resolves /w/{ws}/… through the signed-in user's active membership. Anything
 * else is a 404, so the response never reveals whether a workspace exists.
 */
class ResolveWorkspace
{
    public function __construct(private CurrentWorkspace $current) {}

    public function handle(Request $request, Closure $next): Response
    {
        $route = $request->route();
        $slug = (string) $route->parameter('ws');
        $user = $request->user();

        abort_if(! $user, 404);

        [$workspace, $membership, $role] = CurrentWorkspace::resolve($user, $slug);
        $this->current->set($workspace, $membership, $role);

        if ((int) $user->current_workspace_id !== (int) $workspace->getKey()) {
            $user->forceFill(['current_workspace_id' => $workspace->getKey()])->saveQuietly();
        }

        $route->forgetParameter('ws');
        View::share('currentWorkspace', $workspace);
        View::share('currentRole', $role);

        return $next($request);
    }
}
