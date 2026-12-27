<?php

use App\Http\Middleware\ForceJsonResponse;
use App\Http\Middleware\HandleInertiaRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        // Marketing and legal pages: static, so no session or cookies (see routes/web.php).
        then: function () {
            Route::group([], base_path('routes/web.php'));
            // The admin: sessions, CSRF and Inertia (see routes/admin.php).
            Route::middleware(['web', HandleInertiaRequests::class])->prefix('admin')->group(base_path('routes/admin.php'));
        },
    )
    // Token-authenticated channel auth for the app: POST /api/v1/broadcasting/auth.
    ->withBroadcasting(__DIR__.'/../routes/channels.php', ['prefix' => 'api/v1', 'middleware' => ['auth:sanctum']])
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->api(prepend: ForceJsonResponse::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // API errors render as JSON; the website's render as pages.
        $exceptions->shouldRenderJsonWhen(fn (Request $request) => $request->is('api/*') || $request->expectsJson());
    })->create();
