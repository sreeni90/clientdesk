<?php

use App\Http\Middleware\EnsureInstalled;
use App\Http\Middleware\EnsureOperator;
use App\Http\Middleware\RequireRecentPassword;
use App\Http\Middleware\ResolveWorkspace;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(prepend: [EnsureInstalled::class], append: [SecurityHeaders::class]);
        $middleware->alias([
            'workspace' => ResolveWorkspace::class,
            'operator' => EnsureOperator::class,
            'recent.password' => RequireRecentPassword::class,
        ]);
        $middleware->redirectGuestsTo(fn () => route('login'));
        $middleware->redirectUsersTo(fn () => route('dashboard'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
        // Tokens and passwords never reach the logs.
        $exceptions->dontFlash(['current_password', 'password', 'password_confirmation', 'owner_password', 'owner_password_confirmation', 'db_password', 'mail_password', 'secret']);
    })->create();
