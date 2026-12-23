<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="robots" content="noindex">
    <title>Book at the desk · {{ $branch->name }} · Aroma Med Spa</title>
    @include('partials.branch-theme')
    @include('partials.booking-assets', ['chrome' => false])
    <link rel="stylesheet" href="{{ asset('css/book-one.css') }}?v={{ filemtime(public_path('css/book-one.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/book-desk.css') }}?v={{ filemtime(public_path('css/book-desk.css')) }}">
</head>
{{--
    Booking at the desk. Staff use the website's booking box for a client they choose: treatments with their
    times, packages, skin care and gift cards go in that client's booking, which is saved as a draft until it
    is confirmed. The drafts of other clients wait in the bar at the top.
--}}
<body class="portal bk-page bk-desk{{ $done ? ' is-done' : '' }}">
    <a class="skip" href="#booking-content">Skip to booking</a>
    <header class="masthead desk-mast">
        <div class="wrap mast-inner">
            <a class="brand" href="{{ url('/admin/appointments') }}" aria-label="Back to appointments" title="Back to appointments">
                @include('partials.brand-mark')
                <span class="brand-word">aroma<small>Staff booking</small></span>
            </a>
            <div class="desk-drafts" data-desk-drafts data-url="{{ url('/api/staff-booking/drafts') }}" data-page="{{ url('/admin/book') }}" data-branch="{{ $branch->id }}" aria-label="Drafts">
                <span class="desk-drafts-label" @unless ($drafts) hidden @endunless>Drafts</span>
                @foreach ($drafts as $draft)
                    <span class="desk-draft{{ ($desk['client']['id'] ?? null) === $draft['client_id'] ? ' is-open' : '' }}">
                        <a href="{{ url('/admin/book?client='.$draft['client_id']) }}" title="{{ $draft['name'] }} · {{ $draft['count'] }} {{ $draft['count'] === 1 ? 'item' : 'items' }} · {{ $draft['total'] }} · saved {{ $draft['updated'] }}{{ $draft['by'] ? ' by '.$draft['by'] : '' }}">{{ $draft['name'] }} <b>{{ $draft['count'] }}</b></a>
                        <button type="button" data-draft-discard="{{ $draft['client_id'] }}" data-name="{{ $draft['name'] }}" aria-label="Discard the draft of {{ $draft['name'] }}" title="Discard this draft">@include('partials.booking-icon', ['name' => 'x'])</button>
                    </span>
                @endforeach
            </div>
            <nav class="mast-nav" aria-label="Workspace">
                <a class="btn btn-ghost btn-sm" href="{{ url('/admin/appointments') }}">@include('partials.booking-icon', ['name' => 'arrow-left']) Appointments</a>
            </nav>
        </div>
    </header>

    <main id="booking-content">
        @if ($done)
            <section class="wrap desk-done">
                <div class="desk-done-card">
                    <div class="receipt-seal" aria-hidden="true">
                        <svg viewBox="0 0 64 64"><circle class="seal-ring" cx="32" cy="32" r="29"/><path class="seal-check" d="m20 33 8 8 16-17"/></svg>
                        <span class="burst"></span>
                    </div>
                    <p class="eyebrow">Booking confirmed</p>
                    <h1 class="display display-sm">Booked for <em>{{ $done['client'] }}</em></h1>
                    <p class="desk-done-ref">Order <strong>{{ $done['number'] }}</strong>@if ($done['visits']) · {{ $done['visits'] }} {{ $done['visits'] === 1 ? 'appointment' : 'appointments' }} on the calendar @endif</p>
                    <ul class="desk-done-list">
                        @foreach ($done['items'] as $item)
                            <li>
                                <div>
                                    <strong>{{ $item['name'] }}</strong>
                                    @if ($item['when'])<small>{{ $item['when'] }} · {{ $item['reference'] }} · {{ $item['practitioner'] }}</small>@endif
                                </div>
                                <span>{{ $item['status'] }}</span>
                                <b>{{ $item['price'] }}</b>
                            </li>
                        @endforeach
                    </ul>
                    <dl class="bk-totals">
                        <div><dt>Subtotal</dt><dd>{{ $done['subtotal'] }}</dd></div>
                        @if ($done['discount'])
                            <div class="is-discount"><dt>{{ $done['discount_label'] }}</dt><dd>−{{ $done['discount'] }}</dd></div>
                        @endif
                        <div><dt>Tax</dt><dd>{{ $done['tax'] }}</dd></div>
                        <div class="is-grand"><dt>Total</dt><dd>{{ $done['total'] }}</dd></div>
                    </dl>
                    <p class="desk-done-note">{{ $done['owing'] ? 'Nothing is paid yet. Open the order to make its invoice and take the payment.' : 'Nothing to pay for this booking.' }}</p>
                    <div class="desk-done-actions">
                        @if (auth()->user()->allowed('orders.view'))
                            <a class="btn btn-brand" href="{{ url('/admin/orders?open='.$done['id']) }}">@include('partials.booking-icon', ['name' => 'wallet']) Open the order</a>
                        @endif
                        @if (auth()->user()->allowed('clients.view'))
                            <a class="btn btn-ghost" href="{{ url('/admin/clients/'.$done['client_id']) }}">@include('partials.booking-icon', ['name' => 'user']) Client profile</a>
                        @endif
                        <a class="btn btn-ghost" href="{{ url('/admin/book') }}">@include('partials.booking-icon', ['name' => 'plus']) Book another client</a>
                        <a class="btn btn-ghost" href="{{ url('/admin/appointments') }}">@include('partials.booking-icon', ['name' => 'calendar']) Appointments</a>
                    </div>
                </div>
            </section>
        @else
            @if ($desk['pruned'])
                <p class="wrap desk-flash" role="status">{{ $desk['pruned'] }} {{ $desk['pruned'] === 1 ? 'item was' : 'items were' }} taken out of this draft because {{ $desk['pruned'] === 1 ? 'it is' : 'they are' }} no longer offered.</p>
            @endif
            @include('partials.booking-box', ['desk' => $desk])

            @if ($desk['canAddClient'])
                <dialog class="bk-dialog desk-dialog" data-desk-client-dialog aria-labelledby="desk-client-title">
                    <form method="dialog" novalidate>
                        <header>
                            <h3 id="desk-client-title">New client</h3>
                            <button type="button" class="icon-btn" data-desk-client-close aria-label="Close" title="Close">@include('partials.booking-icon', ['name' => 'x'])</button>
                        </header>
                        <div class="bk-dialog-body">
                            <div class="bk-fields is-pairs">
                                <label class="bk-field is-wide"><span>Full name</span><input name="name" maxlength="100" autocomplete="off" placeholder="First and last" required></label>
                                <label class="bk-field"><span>Phone</span><input type="tel" name="phone" maxlength="40" autocomplete="off" placeholder="Best number" required></label>
                                <label class="bk-field"><span>Email <small>(optional)</small></span><input type="email" name="email" maxlength="255" autocomplete="off" placeholder="name@example.com"></label>
                            </div>
                            <p class="bk-hint">@include('partials.booking-icon', ['name' => 'user']) <span>Someone already on file with this email, or this phone and first name, is opened instead of added twice.</span></p>
                        </div>
                        <div class="bk-note is-error" role="alert" data-desk-client-error hidden></div>
                        <footer>
                            <button type="button" class="btn btn-ghost btn-sm" data-desk-client-close>Cancel</button>
                            <button type="submit" class="btn btn-brand btn-sm">Add and book</button>
                        </footer>
                    </form>
                </dialog>
            @endif
        @endif
    </main>
    @if ($done)
        <script src="{{ asset('js/book-desk.js') }}?v={{ filemtime(public_path('js/book-desk.js')) }}" defer></script>
    @endif
</body>
</html>
