<?php

use App\Http\Middleware\ApplySettings;
use App\Http\Middleware\PlainQueryValues;
use App\Http\Middleware\UseDatabaseRole;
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
        // Saved Settings apply to the whole request, including the sign-out time.
        $middleware->web(prepend: [ApplySettings::class]);
        // List filters in the URL are plain text; see the class.
        $middleware->web(append: [PlainQueryValues::class]);
        // Database work runs as the signed-in user's PostgreSQL role; see the class.
        $middleware->web(append: [UseDatabaseRole::class]);
        $middleware->redirectGuestsTo(fn () => route('login'));
        $middleware->redirectUsersTo(fn () => route('dashboard'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
