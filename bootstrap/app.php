<?php

use App\Http\Middleware\ApiTokenAuth;
use App\Http\Middleware\CheckUserStatus;
use App\Http\Middleware\EnsureSyntheticDataTools;
use App\Http\Middleware\HttpsProtocol;
use App\Providers\AppServiceProvider;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\HandleCors;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\AuthenticateSession;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        // Laravel's health check: 200 when the app boots, for deploy checks and uptime monitoring.
        health: '/up',
        // channels: __DIR__.'/../routes/channels.php',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->redirectGuestsTo(fn () => route('login'));
        $middleware->redirectUsersTo(AppServiceProvider::HOME);

        $middleware->preventRequestForgery(except: [
            'keys/*',
            'keys',
            '/deploy',
        ]);

        $middleware->web([
            AuthenticateSession::class,
            HttpsProtocol::class,
            CheckUserStatus::class,
        ]);

        // Laravel 11 adds CORS handling by default; kOS never had it and its API has no
        // browser clients, so keep responses unchanged.
        $middleware->remove(HandleCors::class);

        $middleware->throttleApi();

        $middleware->alias([
            'api_token' => ApiTokenAuth::class,
            'synthetic-data' => EnsureSyntheticDataTools::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        // API clients get errors as JSON, whatever their Accept header says.
        $exceptions->shouldRenderJsonWhen(fn (Request $request) => $request->is('api', 'api/*') || $request->expectsJson());
    })->create();
