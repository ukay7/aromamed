{{-- The website's footer on the booking, cart, account and policy pages, then the script for the header's menu. --}}
@include('site.partials.footer', \App\Services\SiteCatalog::chromeFor($branch ?? null) + ['top' => '#top'])
<script src="{{ asset('site/js/aroma-chrome.js') }}?v={{ filemtime(public_path('site/js/aroma-chrome.js')) }}"></script>
