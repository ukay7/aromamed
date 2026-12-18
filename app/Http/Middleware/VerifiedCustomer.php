<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/** Sends a signed-in client who has not entered their email code yet to the code page. */
class VerifiedCustomer
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! Auth::guard('customer')->user()?->isVerified()) {
            return redirect('/account/verify');
        }

        return $next($request);
    }
}
