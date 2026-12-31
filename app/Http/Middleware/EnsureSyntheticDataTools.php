<?php

namespace App\Http\Middleware;

use App\DevSeed\SyntheticDataGuard;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * In front of every synthetic data tool page. Outside an allowed environment the pages do not
 * exist (404, as if the routes were never registered, which outside one they are not). Inside,
 * only members with the developer tools permission (or superusers) get through. The database
 * checks are left to the pages, which explain them, and to the runner, which refuses anyway.
 */
class EnsureSyntheticDataTools
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(SyntheticDataGuard::environmentAllows(), 404);
        abort_unless($request->user()?->can('dev-tools'), 403);

        return $next($request);
    }
}
