<?php

namespace App\Http\Controllers;

use App\Support\SyntheticDataCheck;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * The Check now button on /devinfo: looks for synthetic development data in this database and
 * goes back to /devinfo, which shows the result. For members with the developer tools permission
 * ([dev] tools) and superusers, in every environment, production included (read-only, counts only).
 */
class SyntheticDataCheckController extends Controller
{
    public function __invoke(Request $request, SyntheticDataCheck $check): RedirectResponse
    {
        abort_unless($request->user()->can('dev-tools'), 403);

        $check->run('the Check now button on /devinfo');

        return redirect('/devinfo#synthetic-data');
    }
}
