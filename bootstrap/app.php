<?php

use App\Http\Middleware\ApiTokenAuth;
use App\Http\Middleware\CheckUserStatus;
use App\Http\Middleware\HttpsProtocol;
use App\Providers\AppServiceProvider;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Middleware\HandleCors;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\AuthenticateSession;
use Symfony\Component\HttpFoundation\Exception\SuspiciousOperationException;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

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
        // Answer only to the site's own host name (from APP_URL) and any listed in TRUSTED_HOSTS,
        // so links in emails, such as the password reset link, can't be pointed at another host.
        // Laravel skips this check on a local machine and while tests run.
        $middleware->trustHosts(at: fn () => array_map(
            fn (string $host) => '^'.preg_quote($host).'$',
            array_filter([parse_url((string) config('app.url'), PHP_URL_HOST), ...config('app.trusted_hosts', [])]),
        ), subdomains: false);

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
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        // Someone who opens a page by a host name that isn't trusted (see trustHosts above), such as
        // an old bookmark, is sent to the same page at APP_URL. Gatekeepers, API clients and submitted
        // forms keep the 400: a redirect would drop what they sent, such as a door's swipes.
        $exceptions->render(function (BadRequestHttpException $e, Request $request) {
            $app_url = (string) config('app.url');
            $opens_a_page = $request->isMethodSafe() && ! $request->is('keys', 'keys/*', 'api', 'api/*');

            if ($e->getPrevious() instanceof SuspiciousOperationException && $opens_a_page && parse_url($app_url, PHP_URL_HOST)) {
                // temporary, because browsers remember a permanent redirect even after APP_URL is corrected
                return redirect()->away(rtrim($app_url, '/').'/'.ltrim($request->getRequestUri(), '/'), 302);
            }
        });

        // too many tries at the kiosk: a kiosk page that goes back to the start by itself, because
        // the kiosk has no keyboard to reload Laravel's own error page with
        $exceptions->render(fn (ThrottleRequestsException $e, Request $request) => $request->is('kiosk/*') ? response()->view('kiosk.page', ['page' => [
            'title' => 'Login',
            'icon' => 'warning',
            'heading' => 'Too many tries. Please wait a minute.',
            'refresh' => 10,
            'refresh_url' => '/kiosk',
        ]], 429, $e->getHeaders()) : null);

        // API clients get errors as JSON, whatever their Accept header says.
        $exceptions->shouldRenderJsonWhen(fn (Request $request) => $request->is('api', 'api/*') || $request->expectsJson());
    })->create();
