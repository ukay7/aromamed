<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Book at {{ $branch->name }} · Aroma Med Spa</title>
    <meta name="description" content="Choose a treatment at Aroma Med Spa {{ $branch->name }}, pick a time and add it to your cart, all on one page.">
    @include('partials.branch-theme')
    @include('partials.booking-assets')
    @unless (session('success'))
        <link rel="stylesheet" href="{{ asset('css/book-one.css') }}?v={{ filemtime(public_path('css/book-one.css')) }}">
    @endunless
</head>
<body class="portal @unless (session('success')) bk-page @endunless">
    <a class="skip" href="#booking-content">Skip to booking</a>
    {{-- The header and the booking box fill the first screen. The footer comes under it. --}}
    <div class="bk-screen">
        @include('partials.booking-header')

        <main id="booking-content">
            @if (session('success'))
                @include('partials.booking-receipt')
            @else
                @include('partials.booking-box', ['desk' => null])
            @endif
        </main>
    </div>

    @include('partials.booking-footer')
</body>
</html>
