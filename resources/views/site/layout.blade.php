@php
    $siteCss = ['bootstrap.min', 'aroma-links', 'animate.min', 'custom-animate', 'swiper.min', 'font-awesome-all', 'jarallax', 'jquery.magnific-popup', 'odometer.min', 'flaticon', 'owl.carousel.min', 'owl.theme.default.min', 'nice-select', 'jquery-ui', 'aos', 'timePicker', 'twentytwenty', 'style', 'responsive'];
    $siteJs = ['jquery-latest', 'bootstrap.bundle.min', 'jarallax.min', 'jquery.appear.min', 'swiper.min', 'jquery.magnific-popup.min', 'jquery.validate.min', 'odometer.min', 'wow', 'isotope', 'owl.carousel.min', 'jquery-ui', 'jquery.circleType', 'jquery.lettering.min', 'jquery.fittext', 'jquery.nice-select.min', 'marquee.min', 'jquery-sidebar-content', 'aos', 'gsap/gsap', 'gsap/ScrollTrigger', 'gsap/SplitText', 'timePicker', 'twentytwenty', 'jquery.event.move', 'script'];
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title') | {{ $brand['name'] }}</title>
    <meta name="description" content="@yield('description')">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <link rel="icon" type="image/png" sizes="32x32" href="{{ asset('images/brand/aroma-icon-32.png') }}">
    <link rel="apple-touch-icon" href="{{ asset('images/brand/aroma-icon-180.png') }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Montserrat:wght@300..700&family=Prata&family=My+Soul&display=swap">
    @foreach ($siteCss as $sheet)
        <link rel="stylesheet" href="{{ asset('site/css/'.$sheet.'.css') }}">
    @endforeach
    <link rel="stylesheet" href="{{ asset('site/css/aroma-chrome.css') }}?v={{ filemtime(public_path('site/css/aroma-chrome.css')) }}">
    <link rel="stylesheet" href="{{ asset('site/css/aroma-site.css') }}?v={{ filemtime(public_path('site/css/aroma-site.css')) }}">
    <style id="site-theme">:root{--pureglow-base:{{ $theme['primary'] }};--pureglow-base-rgb:{{ $theme['primary_rgb'] }};--aroma-deep:{{ $theme['deep'] }};--aroma-deep-rgb:{{ $theme['deep_rgb'] }};--pureglow-primary:{{ $theme['background'] }};--pureglow-primary-rgb:{{ $theme['background_rgb'] }}}</style>
</head>
<body class="aroma-site page-{{ $page }}" data-locations="{{ $locations->count() }}">
    <a class="skip-link" href="#main">Skip to content</a>

    @include('site.partials.header')

    <main id="main">
        @yield('content')
    </main>

    @include('site.partials.footer')

    <div class="site-toast" role="status" aria-live="polite" hidden>
        <i class="fas fa-check-circle" aria-hidden="true"></i>
        <span data-toast-text></span>
        <a href="{{ $cart['url'] }}" data-toast-cart>View cart</a>
    </div>

    <a href="#" data-target="html" class="scroll-to-target scroll-to-top" aria-label="Back to top"><span class="scroll-to-top__wrapper"><span class="scroll-to-top__inner"></span></span><span class="scroll-to-top__text">Go back top</span></a>

    @foreach ($siteJs as $script)
        <script src="{{ asset('site/js/'.$script.'.js') }}"></script>
    @endforeach
    <script src="{{ asset('site/js/aroma-chrome.js') }}?v={{ filemtime(public_path('site/js/aroma-chrome.js')) }}"></script>
    <script src="{{ asset('site/js/aroma-site.js') }}?v={{ filemtime(public_path('site/js/aroma-site.js')) }}"></script>
</body>
</html>
