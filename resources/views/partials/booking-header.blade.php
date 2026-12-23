{{--
    The website's header on the booking, cart, account and policy pages, so a visitor can go anywhere from
    them. When the page knows its location ($branch), the phone, the cart and the links are that location's.
--}}
@include('site.partials.header', \App\Services\SiteCatalog::chromeFor($branch ?? null) + ['page' => 'book'])
