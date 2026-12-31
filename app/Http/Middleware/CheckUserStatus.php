<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class CheckUserStatus
{
    private const SIGNED_IN_STATUSES = ['active', 'hiatus', 'suspended'];

    /**
     * Handle an incoming request.
     */
    public function handle(Request $request, Closure $next): Response
    {

        // Only active, hiatus and suspended members stay logged in. Hiatus and suspended members use
        // kOS normally for now; only their keys stop. To be revisited after the move.
        if (! Auth::guest()) {
            // if user was deactivated while logged in, boot them out
            if (! in_array(Auth::user()->status, self::SIGNED_IN_STATUSES, true)) {
                Auth::logout();

                return redirect('/login')->with('error', 'Your account is no longer active.');
            }
        }

        return $next($request);
    }
}
