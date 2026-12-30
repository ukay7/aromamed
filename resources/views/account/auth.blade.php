<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ ['login' => 'Sign in', 'register' => 'Create your account', 'verify' => 'Verify your email', 'waiting' => 'Confirming your account', 'forgot' => 'Forgot password', 'reset' => 'New password'][$mode] }} · {{ $brand['name'] }}</title>
    <link rel="icon" href="{{ asset('images/brand/aroma-icon-32.png') }}">
    @include('partials.branch-theme')
    @include('partials.booking-assets')
</head>
<body class="portal">
    @include('partials.booking-header')
    <main class="auth">
        <section class="auth-art" aria-hidden="true">
            <img src="{{ $brand['logo_url'] }}" alt="">
            <h2>Your visits, orders and forms in one place.</h2>
            <p>Book your treatments, see your packages, sign forms before you arrive, and keep every invoice.</p>
        </section>
        <section class="auth-form">
            <div>
                @if (session('account_note'))<p class="note" role="status">{{ session('account_note') }}</p>@endif
                @if (session('account_code'))<p class="note is-code" role="status">Test mode, emails are not sent. Your code is <strong>{{ session('account_code') }}</strong></p>@endif
                @if ($errors->any())<div class="note" role="alert">@foreach ($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div>@endif

                @if ($mode === 'login')
                    <p class="eyebrow">{{ $brand['name'] }}</p>
                    <h1 class="display display-sm">Welcome <em>back</em></h1>
                    <p class="lead">Sign in to see your visits and orders.</p>
                    <form method="post" action="{{ url('/account/login') }}">
                        @csrf
                        <label class="field">Email<input type="email" name="email" value="{{ old('email') }}" autocomplete="email" required autofocus></label>
                        <label class="field">Password<input type="password" name="password" autocomplete="current-password" required></label>
                        <label class="check"><input type="checkbox" name="remember" value="1"><span class="check-box">@include('partials.booking-icon', ['name' => 'check', 'stroke' => 2.4])</span><span>Keep me signed in</span></label>
                        <button class="btn btn-brand btn-lg btn-block">Sign in @include('partials.booking-icon', ['name' => 'arrow-right'])</button>
                    </form>
                    <p class="auth-switch"><a href="{{ url('/account/forgot') }}">Forgot password?</a></p>
                    <p class="auth-switch">New here? <a href="{{ url('/account/register') }}">Create an account</a></p>
                @elseif ($mode === 'register')
                    <p class="eyebrow">{{ $brand['name'] }}</p>
                    <h1 class="display display-sm">Create your <em>account</em></h1>
                    <p class="lead">{{ $byEmail ? 'We will email you a code to confirm it is you.' : 'It takes a minute. Then you can book and order right away.' }}</p>
                    <form method="post" action="{{ url('/account/register') }}">
                        @csrf
                        @php($me = session('shop.people.me') ?? [])
                        <label class="field">Full name<input name="name" value="{{ old('name', $me['name'] ?? '') }}" autocomplete="name" required maxlength="100"></label>
                        <div class="field-row">
                            <label class="field">Email<input type="email" name="email" value="{{ old('email', $me['email'] ?? '') }}" autocomplete="email" required></label>
                            <label class="field">Phone<input type="tel" name="phone" value="{{ old('phone', $me['phone'] ?? '') }}" autocomplete="tel" required maxlength="40"></label>
                        </div>
                        <div class="field-row">
                            <label class="field">Password<input type="password" name="password" autocomplete="new-password" required minlength="8"><small>At least 8 characters</small></label>
                            <label class="field">Password again<input type="password" name="password_confirmation" autocomplete="new-password" required minlength="8"></label>
                        </div>
                        <button class="btn btn-brand btn-lg btn-block">Create account @include('partials.booking-icon', ['name' => 'arrow-right'])</button>
                    </form>
                    <p class="auth-switch">Already have an account? <a href="{{ url('/account/login') }}">Sign in</a></p>
                @elseif ($mode === 'verify')
                    <p class="eyebrow">One last step</p>
                    <h1 class="display display-sm">Check your <em>email</em></h1>
                    <p class="lead">We sent a 6-digit code to <strong>{{ $email }}</strong>. It works for {{ \App\Services\CustomerAccounts::CODE_MINUTES }} minutes.</p>
                    <form method="post" action="{{ url('/account/verify') }}">
                        @csrf
                        <label class="field">Code<input class="code-input" name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="6" pattern="[0-9 ]{6,7}" required autofocus></label>
                        <button class="btn btn-brand btn-lg btn-block">Verify @include('partials.booking-icon', ['name' => 'check'])</button>
                    </form>
                    <form method="post" action="{{ url('/account/verify/resend') }}" class="auth-switch">@csrf No email? Check spam, or <button class="link">send a new code</button></form>
                    <form method="post" action="{{ url('/account/logout') }}" class="auth-switch">@csrf <button class="link">Use a different email</button></form>
                @elseif ($mode === 'waiting')
                    <p class="eyebrow">One last step</p>
                    <h1 class="display display-sm">We will <em>confirm</em> your account</h1>
                    <p class="lead">Our team checks it is you before <strong>{{ $email }}</strong> can be used here. @if ($brand['phone'])Call us at <a href="{{ $brand['phone_link'] }}">{{ $brand['phone'] }}</a>@else Call the clinic @endif or ask at the front desk, and we will switch it on.</p>
                    <a class="btn btn-brand btn-lg btn-block" href="{{ url('/account/verify') }}">I have been confirmed @include('partials.booking-icon', ['name' => 'arrow-right'])</a>
                    <form method="post" action="{{ url('/account/logout') }}" class="auth-switch">@csrf <button class="link">Use a different email</button></form>
                @elseif ($mode === 'forgot')
                    <h1 class="display display-sm">Forgot your <em>password?</em></h1>
                    @if ($byEmail)
                        <p class="lead">Enter your email and we will send you a code.</p>
                    @else
                        <p class="lead">Our team gives you a 6-digit code. @if ($brand['phone'])Call us at <a href="{{ $brand['phone_link'] }}">{{ $brand['phone'] }}</a>@else Call the clinic @endif or ask at the front desk, then enter your email here.</p>
                    @endif
                    <form method="post" action="{{ url('/account/forgot') }}">
                        @csrf
                        <label class="field">Email<input type="email" name="email" value="{{ old('email') }}" required autofocus></label>
                        <button class="btn btn-brand btn-lg btn-block">{{ $byEmail ? 'Send code' : 'I have a code' }}</button>
                    </form>
                    <p class="auth-switch"><a href="{{ url('/account/login') }}">Back to sign in</a></p>
                @else
                    <h1 class="display display-sm">Choose a new <em>password</em></h1>
                    @unless ($byEmail)<p class="lead">Enter the code our team gave you. It works for {{ \App\Services\CustomerAccounts::CODE_MINUTES }} minutes.</p>@endunless
                    <form method="post" action="{{ url('/account/reset') }}">
                        @csrf
                        <label class="field">Email<input type="email" name="email" value="{{ old('email', $email) }}" required></label>
                        <label class="field">{{ $byEmail ? 'Code from the email' : 'Code from the clinic' }}<input class="code-input" name="code" inputmode="numeric" maxlength="6" required></label>
                        <div class="field-row">
                            <label class="field">New password<input type="password" name="password" autocomplete="new-password" required minlength="8"></label>
                            <label class="field">Again<input type="password" name="password_confirmation" autocomplete="new-password" required minlength="8"></label>
                        </div>
                        <button class="btn btn-brand btn-lg btn-block">Save and sign in</button>
                    </form>
                @endif
            </div>
        </section>
    </main>
    @include('partials.booking-footer')
</body>
</html>
