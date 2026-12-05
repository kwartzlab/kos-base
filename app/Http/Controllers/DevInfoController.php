<?php

namespace App\Http\Controllers;

use App\Support\EnvironmentInfo;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * /devinfo: the server's environment details, in every environment, for members with the
 * developer tools permission ([dev] tools) and for superusers.
 */
class DevInfoController extends Controller
{
    public function __invoke(Request $request): View
    {
        abort_unless($request->user()->can('dev-tools'), 403);

        return view('devinfo', [
            'server' => EnvironmentInfo::server(),
            'packages' => EnvironmentInfo::packages(),
            'extensions' => EnvironmentInfo::phpExtensions(),
        ]);
    }
}
