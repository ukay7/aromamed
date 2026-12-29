{{--
    The top of every public page: the bar with the phone and the address, then the logo, the pages, the cart,
    the account and "Book now". The website's own pages show it, and so do the booking, cart and account
    pages, so a visitor can always go anywhere else.
    While the website's own pages are closed ($website is false) the menu is left out and the logo leads to
    the booking page: only the cart, the account and "Book now" stay.
    Needs what SiteCatalog::chrome() gives. $page names the page being shown, to mark it in the menu.
--}}
<div class="topbar">
    <div class="wrap">
        @if ($brand['phone'])
            <a href="{{ $brand['phone_link'] }}"><i class="far fa-phone" aria-hidden="true"></i> {{ $brand['phone'] }}</a>
        @endif
        @if ($brand['address'])
            <span><i class="far fa-map-marker-alt" aria-hidden="true"></i> {{ implode(' · ', $brand['address']) }}</span>
        @endif
        <a href="{{ $bookUrl }}">Book online · pay at the clinic <span aria-hidden="true">↗</span></a>
    </div>
</div>

<header @class(['site-header', 'site-header--booking' => ! $website])>
    <div class="wrap nav-inner">
        @include('site.partials.wordmark', ['label' => $brand['name'].($website ? ' home' : ' booking')])
        @if ($website)
            <nav id="navigation" aria-label="Main navigation">
                @foreach ($nav as [$key, $href, $label])
                    <a href="{{ $href }}" @if ($page === $key) class="active" aria-current="page" @endif>{{ $label }}</a>
                @endforeach
                <a class="thm-btn nav-menu-book" href="{{ $bookUrl }}">Book now <span class="fas fa-arrow-right" aria-hidden="true"></span></a>
            </nav>
        @endif
        <div class="nav-actions">
            <a class="nav-icon" href="{{ $cart['url'] }}" title="Cart" aria-label="Cart, {{ $cart['count'] }} {{ $cart['count'] === 1 ? 'item' : 'items' }}" data-cart-link>
                <i class="far fa-shopping-bag" aria-hidden="true"></i>
                <b data-cart-count @if (! $cart['count']) hidden @endif>{{ $cart['count'] }}</b>
            </a>
            <a class="nav-icon" href="{{ $accountLink['url'] }}" title="{{ $accountLink['label'] }}" aria-label="{{ $accountLink['label'] }}">
                <i class="far fa-user" aria-hidden="true"></i>
            </a>
            <a class="thm-btn nav-cta" href="{{ $bookUrl }}">Book now <span class="fas fa-arrow-right" aria-hidden="true"></span></a>
            @if ($website)
                <button class="menu-toggle" type="button" aria-label="Open navigation" aria-controls="navigation" aria-expanded="false"><span></span><span></span><span></span></button>
            @endif
        </div>
    </div>
</header>
