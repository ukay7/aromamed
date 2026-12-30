<?php

namespace App\Http\Controllers;

use App\Models\CustomerAccount;
use App\Services\ClinicBrand;
use App\Services\CustomerAccounts;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

/** Signing up, verifying the email with a code, signing in and resetting a password, for clients. */
class CustomerAccountController extends Controller
{
    public function __construct(private CustomerAccounts $accounts) {}

    public function showLogin(Request $request): View
    {
        $this->rememberBranch($request);

        return $this->screen('login', []);
    }

    public function login(Request $request): RedirectResponse
    {
        $data = $request->validate(['email' => 'required|email|max:255', 'password' => 'required|string|max:255']);
        $organization = $this->accounts->organizationFor(session('account.branch'));
        $credentials = ['email' => Str::lower($data['email']), 'password' => $data['password'], 'organization_id' => $organization];
        if (! Auth::guard('customer')->attempt($credentials, $request->boolean('remember'))) {
            throw ValidationException::withMessages(['email' => 'The email or password is not right.']);
        }
        $request->session()->regenerate();
        $account = Auth::guard('customer')->user();
        if (! $account->isVerified()) {
            return redirect('/account/verify');
        }

        return redirect(session()->pull('account.intended', '/account'));
    }

    public function showRegister(Request $request): View
    {
        $this->rememberBranch($request);

        return $this->screen('register', []);
    }

    public function register(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => 'required|string|max:100', 'email' => 'required|email|max:255', 'phone' => 'required|string|max:40',
            'password' => ['required', 'confirmed', Password::min(8)],
        ]);
        $account = $this->accounts->register($this->accounts->organizationFor(session('account.branch')), $data);
        $this->accounts->addToClinic($account, session('account.branch'));
        Auth::guard('customer')->login($account);
        $request->session()->regenerate();
        if (! $this->accounts->codesByEmail()) {
            return redirect('/account/verify');
        }

        return redirect('/account/verify')->with('account_code', $this->accounts->sendCode($account, 'verify'));
    }

    /**
     * The step between signing up and using the account. With an email service it asks for the emailed code.
     * Without one, a person who is new to the clinic goes straight through, and a person the clinic already
     * has records for is asked to wait until staff confirm them.
     */
    public function showVerify(): View|RedirectResponse
    {
        $account = Auth::guard('customer')->user();
        if (! $account) {
            return redirect('/account/login');
        }
        $byEmail = $this->accounts->codesByEmail();
        if (! $account->isVerified() && ! $byEmail && $this->accounts->isNewToTheClinic($account)) {
            $this->accounts->confirm($account);
            session()->flash('account_success', 'Your account is ready. Welcome!');
        }
        if ($account->isVerified()) {
            return redirect(session()->pull('account.intended', '/account'));
        }

        return $this->screen($byEmail ? 'verify' : 'waiting', ['email' => $account->email]);
    }

    public function verify(Request $request): RedirectResponse
    {
        if (! $this->accounts->codesByEmail()) {
            return redirect('/account/verify');
        }
        $data = $request->validate(['code' => 'required|string|max:12']);
        $account = Auth::guard('customer')->user();
        $this->accounts->verify($account, $data['code']);

        return redirect(session()->pull('account.intended', '/account'))->with('account_success', 'Your email is verified. Welcome!');
    }

    public function resend(): RedirectResponse
    {
        if (! $this->accounts->codesByEmail()) {
            return redirect('/account/verify');
        }
        $account = Auth::guard('customer')->user();
        $code = $this->accounts->sendCode($account, 'verify');

        return back()->with('account_note', 'A new code is on its way to '.$account->email.'.')->with('account_code', $code);
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::guard('customer')->logout();
        $request->session()->forget(['shop', 'account']);
        $request->session()->regenerateToken();

        return redirect('/account/login')->with('account_note', 'You are signed out.');
    }

    public function showForgot(): View
    {
        return $this->screen('forgot', []);
    }

    public function forgot(Request $request): RedirectResponse
    {
        $data = $request->validate(['email' => 'required|email|max:255']);
        session(['account.reset_email' => Str::lower($data['email'])]);
        if (! $this->accounts->codesByEmail()) {
            return redirect('/account/reset');
        }
        $account = CustomerAccount::where('organization_id', $this->accounts->organizationFor(session('account.branch')))->where('email', Str::lower($data['email']))->first();
        $code = $account ? $this->accounts->sendCode($account, 'reset') : null;

        return redirect('/account/reset')->with('account_note', 'If an account uses that email, a code is on its way.')->with('account_code', $code);
    }

    public function showReset(): View
    {
        return $this->screen('reset', ['email' => session('account.reset_email')]);
    }

    public function reset(Request $request): RedirectResponse
    {
        $data = $request->validate(['email' => 'required|email', 'code' => 'required|string|max:12', 'password' => ['required', 'confirmed', Password::min(8)]]);
        $account = CustomerAccount::where('organization_id', $this->accounts->organizationFor(session('account.branch')))->where('email', Str::lower($data['email']))->first();
        if (! $account) {
            throw ValidationException::withMessages(['code' => 'That code is not right.']);
        }
        $this->accounts->checkCode($account, $data['code']);
        $account->forceFill(['password' => $data['password'], 'email_verified_at' => $account->email_verified_at ?? now()])->save();
        $this->accounts->link($account);
        Auth::guard('customer')->login($account);
        $request->session()->regenerate();

        return redirect('/account')->with('account_success', 'Your new password is saved.');
    }

    /** @param array<string, mixed> $data */
    private function screen(string $mode, array $data): View
    {
        $slug = session('account.branch');
        $branch = ($slug ? DB::table('branches')->where('slug', $slug)->where('active', true)->first() : null) ?? DB::table('branches')->where('active', true)->orderBy('id')->first();

        return view('account.auth', $data + ['mode' => $mode, 'branch' => $branch, 'brand' => ClinicBrand::card($branch?->id), 'byEmail' => $this->accounts->codesByEmail()]);
    }

    private function rememberBranch(Request $request): void
    {
        if ($request->filled('branch')) {
            session(['account.branch' => (string) $request->query('branch')]);
        }
    }
}
