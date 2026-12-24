<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Foundation\Auth\SendsPasswordResetEmails;
use Illuminate\Http\Request;
use Illuminate\Routing\Attributes\Controllers\Middleware;

#[Middleware('guest')]
class ForgotPasswordController extends Controller
{
    /*
    |--------------------------------------------------------------------------
    | Password Reset Controller
    |--------------------------------------------------------------------------
    |
    | This controller is responsible for handling password reset emails and
    | includes a trait which assists in sending these notifications from
    | your application to your users. Feel free to explore this trait.
    |
    */

    use SendsPasswordResetEmails;

    // the same answer whether or not the address has an account, so the page can't be used to
    // find out who has one
    private const ANSWER = 'If that email address has a kOS account, a password reset link is on its way.';

    protected function sendResetLinkResponse(Request $request, $response)
    {
        return back()->with('status', self::ANSWER);
    }

    // an unknown address, or a second request too soon, gets the same answer as a sent link
    protected function sendResetLinkFailedResponse(Request $request, $response)
    {
        return back()->with('status', self::ANSWER);
    }
}
