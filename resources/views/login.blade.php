<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#7a2263">
    <link rel="icon" type="image/png" href="{{ asset('images/brand/aroma-icon-32.png') }}">
    <title>Sign in · Aroma Med Spa</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:ital,wght@0,500;0,600;0,700;1,500;1,600&family=Manrope:wght@400;500;600;700&display=swap">
    <link rel="stylesheet" href="{{ asset('css/login.css') }}?v={{ filemtime(public_path('css/login.css')) }}">
</head>
@php($brandCard = \App\Services\ClinicBrand::card())
<body class="auth">
    <section class="stage" aria-label="Aroma Med Spa">
        <a class="brand" href="/login" aria-label="Aroma Med Spa">
            @include('partials.brand-mark')
            <span>AROMA<small>Med Spa</small></span>
        </a>

        <div class="window" aria-hidden="true">
            <svg class="window-line" viewBox="0 0 400 600" preserveAspectRatio="none" fill="none">
                <path d="M1 599V200C1 90 90 1 200 1s199 89 199 199v399"/>
            </svg>
            <div class="window-glass">
                <img class="window-logo" src="{{ $brandCard['logo_url'] }}" alt="">
            </div>
        </div>

        <p class="headline">
            <span><b>The quiet</b></span>
            <span><b>behind every</b></span>
            <span><b><em>beautiful visit.</em></b></span>
        </p>
    </section>

    <main class="entry">
        <div class="entry-inner">
            <p class="today" data-today>{{ now()->format('l, F j') }}</p>
            <h1 data-greeting>Welcome back</h1>
            <p class="intro">Staff sign in. Open your clinic workspace.</p>

            @if ($errors->any())
                <div class="auth-error" id="login-error" role="alert">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 7.5v5.5M12 16.4v.1"/></svg>
                    <span>{{ $errors->first() }}</span>
                </div>
            @endif

            <form action="/login" method="post" data-login-form>
                @csrf
                <div class="field">
                    <input id="login-email" type="email" name="email" value="{{ old('email') }}" placeholder=" " required autocomplete="username" autocapitalize="none" spellcheck="false" @if ($errors->any()) aria-invalid="true" aria-describedby="login-error" @else autofocus @endif>
                    <label for="login-email">Email address</label>
                </div>
                <div class="field has-action">
                    <input id="login-password" type="password" name="password" placeholder=" " required autocomplete="current-password" @if ($errors->any()) aria-describedby="login-error" autofocus @endif>
                    <label for="login-password">Password</label>
                    <button type="button" id="password-toggle" aria-label="Show password" aria-controls="login-password" aria-pressed="false">
                        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M2.5 12S6 5.5 12 5.5 21.5 12 21.5 12 18 18.5 12 18.5 2.5 12 2.5 12Z"/><circle cx="12" cy="12" r="3"/><path class="eye-slash" pathLength="1" d="m4 4 16 16"/></svg>
                    </button>
                </div>
                <p class="caps-note" id="caps-lock-note" role="status" hidden>Caps Lock is on</p>

                <button class="sign-in" type="submit">
                    <span data-submit-label>Sign in</span>
                    <svg class="arrow" viewBox="0 0 24 24" aria-hidden="true"><path d="M4 12h15M13 6l6 6-6 6"/></svg>
                    <i class="spinner" aria-hidden="true"></i>
                </button>
            </form>

            <p class="help">Can’t get in? Ask your clinic administrator.</p>
        </div>

        <footer>
            <span>© {{ date('Y') }} {{ $brandCard['name'] }}</span>
            <a href="/account/login">Are you a client? <b>Client sign in</b></a>
            <a href="/book">Here for a treatment? <b>Book a visit</b></a>
        </footer>
    </main>
    <script src="{{ asset('js/login.js') }}?v={{ filemtime(public_path('js/login.js')) }}" defer></script>
</body>
</html>
