<?php

namespace App\Http\Middleware;

use App\Support\Installation;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureInstalled
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->routeIs('install.*') || $request->is('up')) {
            return $next($request);
        }

        return match (Installation::state()) {
            Installation::INSTALLED => $next($request),
            Installation::NOT_INSTALLED => redirect()->route('install.show'),
            default => response()->view('errors.unavailable', [], 503),
        };
    }
}
