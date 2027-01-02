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

    public function sendResetLinkEmail(Request $request)
    {
        $this->validateEmail($request);
        $credentials = $this->credentials($request);

        // sent after the page has answered, so a slow or failing mail server gives nothing away
        // either (a failure is logged)
        defer(fn () => $this->broker()->sendResetLink($credentials));

        return back()->with('status', self::ANSWER);
    }
}
