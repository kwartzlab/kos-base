<?php

namespace App\Http\Controllers;

use App\Support\EnvironmentInfo;
use App\Support\SyntheticDataCheck;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * /devinfo: the server's environment details, in every environment, for members with the
 * developer tools permission ([dev] tools) and for superusers. Also the last synthetic data check
 * (App\Support\SyntheticDataCheck), with a button to check again.
 */
class DevInfoController extends Controller
{
    public function __invoke(Request $request, SyntheticDataCheck $check): View
    {
        abort_unless($request->user()->can('dev-tools'), 403);

        return view('devinfo', [
            'server' => EnvironmentInfo::server(),
            'packages' => EnvironmentInfo::packages(),
            'extensions' => EnvironmentInfo::phpExtensions(),
            'syntheticCheck' => $check->last(),
        ]);
    }
}
