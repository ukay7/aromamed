<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'My account') · {{ $brand['name'] }}</title>
    <link rel="icon" href="{{ asset('images/brand/aroma-icon-32.png') }}">
    @include('partials.branch-theme')
    @include('partials.booking-assets')
    @stack('head')
</head>
<body class="portal">
    @include('partials.booking-header')
    <main class="wrap acct-page">
        @php
            $links = [
                ['/account', 'home', 'Overview'], ['/account/bookings', 'calendar', 'My visits'], ['/account/orders', 'bag', 'Orders'],
                ['/account/invoices', 'wallet', 'Invoices'], ['/account/packages', 'layers', 'Packages'], ['/account/gift-cards', 'gift', 'Gift cards'], ['/account/forms', 'file', 'Forms'], ['/account/profile', 'user', 'My details'],
            ];
            $here = '/'.trim(request()->path(), '/');
        @endphp
        <div class="acct">
            <nav class="acct-nav" aria-label="My account">
                <div class="acct-hello"><strong>{{ $account->name }}</strong><small>{{ $account->email }}</small></div>
                @foreach ($links as [$href, $icon, $label])
                    <a href="{{ url($href) }}" @if ($here === $href || ($href !== '/account' && str_starts_with($here, $href))) aria-current="page" @endif>@include('partials.booking-icon', ['name' => $icon]) {{ $label }}@if ($href === '/account/forms' && ! empty($formsWaiting))<b>{{ $formsWaiting }}</b>@endif</a>
                @endforeach
                <hr>
                @if ($branch)<a href="{{ url('/book/'.$branch->slug) }}">@include('partials.booking-icon', ['name' => 'sparkle']) Book or shop</a>@endif
                <form method="post" action="{{ url('/account/logout') }}">@csrf<button type="submit" style="width:100%">@include('partials.booking-icon', ['name' => 'out']) Sign out</button></form>
            </nav>
            <div>
                @if (session('account_success'))<p class="note is-ok" role="status">{{ session('account_success') }}</p>@endif
                @if (session('account_note'))<p class="note" role="status">{{ session('account_note') }}</p>@endif
                @if ($errors->any())<div class="note" role="alert">@foreach ($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div>@endif
                @yield('content')
            </div>
        </div>
    </main>
    @include('partials.booking-footer')
    @stack('scripts')
</body>
</html>
