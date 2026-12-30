<?php

namespace App\Http\Middleware;

use App\Models\CustomerAccount;
use Closure;
use Illuminate\Auth\SessionGuard;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Keeps a client signed in only in a browser that signed in with the password the account has now. A new
 * password, chosen in the profile, with a reset code or by signing up again over a sign-up that was never
 * confirmed, closes every other browser that was signed in to the account.
 */
class CurrentCustomerPassword
{
    /** Where the sign-in keeps a fingerprint of the password it was made with. */
    private const FINGERPRINT = 'password_hash_customer';

    public function handle(Request $request, Closure $next): Response
    {
        $account = $this->signedIn($request);
        if (! $account) {
            return $next($request);
        }
        $guard = $this->guard();
        $session = $request->session();
        $password = (string) $account->getAuthPassword();
        if ($guard->viaRemember() || ! $session->has(self::FINGERPRINT)) {
            $session->put(self::FINGERPRINT, $guard->hashPasswordForCookie($password));
        }
        $kept = (string) $session->get(self::FINGERPRINT);
        if (! hash_equals($guard->hashPasswordForCookie($password), $kept) && ! hash_equals($password, $kept)) {
            $guard->logoutCurrentDevice();
            if ($request->is('account', 'account/*')) {
                return redirect('/account/login')->with('account_note', 'Please sign in again. The password of this account was changed.');
            }

            return $next($request);
        }
        $response = $next($request);
        $account = $this->signedIn($request);
        if ($account) {
            $session->put(self::FINGERPRINT, $guard->hashPasswordForCookie((string) $account->getAuthPassword()));
        }

        return $response;
    }

    /** The client account this browser's session is signed in to, if any. */
    private function signedIn(Request $request): ?CustomerAccount
    {
        $guard = $this->guard();
        $account = $request->hasSession() ? $guard->user() : null;
        $fromSession = $account instanceof CustomerAccount && (string) $request->session()->get($guard->getName()) === (string) $account->getKey();

        return $fromSession ? $account : null;
    }

    private function guard(): SessionGuard
    {
        return Auth::guard('customer');
    }
}
