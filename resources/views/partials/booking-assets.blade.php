{{--
    The fonts, styles and motion every booking, cart and account page starts from.
    These pages show the website's header and footer, so they also get its fonts, its icons, its shared
    stylesheet and the location's colors. The staff booking page has its own bar and passes 'chrome' => false.
--}}
@php($withChrome = $chrome ?? true)
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:ital,wght@0,500;0,600;1,500;1,600&family=Manrope:wght@400;500;600;700{{ $withChrome ? '&family=Montserrat:wght@300..700&family=Prata' : '' }}&display=swap">
<link rel="stylesheet" href="{{ asset('css/booking.css') }}?v={{ filemtime(public_path('css/booking.css')) }}">
<link rel="stylesheet" href="{{ asset('css/signature.css') }}?v={{ filemtime(public_path('css/signature.css')) }}">
<script src="{{ asset('js/booking-motion.js') }}?v={{ filemtime(public_path('js/booking-motion.js')) }}" defer></script>
<link rel="stylesheet" href="{{ asset('css/account.css') }}?v={{ filemtime(public_path('css/account.css')) }}">
@if ($withChrome)
    @php($siteTheme = \App\Services\SiteCatalog::chromeFor($branch ?? null)['theme'])
    <link rel="stylesheet" href="{{ asset('site/css/font-awesome-all.css') }}">
    <link rel="stylesheet" href="{{ asset('site/css/aroma-chrome.css') }}?v={{ filemtime(public_path('site/css/aroma-chrome.css')) }}">
    <style id="site-theme">:root{--pureglow-base:{{ $siteTheme['primary'] }};--pureglow-base-rgb:{{ $siteTheme['primary_rgb'] }};--aroma-deep:{{ $siteTheme['deep'] }};--aroma-deep-rgb:{{ $siteTheme['deep_rgb'] }}}</style>
@endif
