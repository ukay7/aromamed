<header class="masthead" data-masthead>
    <div class="wrap mast-inner">
        <a class="brand" href="{{ url('/book') }}" aria-label="Aroma Med Spa locations">
            @include('partials.brand-mark')
            <span class="brand-word">aroma<small>Med Spa</small></span>
        </a>
        <nav class="mast-nav" aria-label="Booking navigation">
            @if (isset($branch))
                <span class="mast-branch">@include('partials.booking-icon', ['name' => 'pin']) {{ $branch->name }}</span>
                <a class="btn btn-ghost btn-sm mast-hide" href="{{ url('/book') }}">Change location</a>
                @php($bagCount = $cartCount ?? app(\App\Services\ShopCart::class)->count((int) $branch->id))
                <a class="mast-icon" href="{{ url('/book/'.$branch->slug.'/cart') }}" aria-label="Cart, {{ $bagCount }} {{ $bagCount === 1 ? 'item' : 'items' }}" data-cart-link>@include('partials.booking-icon', ['name' => 'bag'])<b data-cart-count @if (! $bagCount) hidden @endif>{{ $bagCount }}</b></a>
                <a class="mast-icon" href="{{ url(auth('customer')->check() ? '/account' : '/account/login?branch='.$branch->slug) }}" aria-label="{{ auth('customer')->check() ? 'My account' : 'Sign in' }}">@include('partials.booking-icon', ['name' => 'user'])</a>
            @elseif (isset($branchSlug))
                <a class="mast-link" href="{{ url('/book') }}">Our locations</a>
                <a class="btn btn-brand btn-sm" href="{{ url('/book/'.$branchSlug) }}">Book a visit @include('partials.booking-icon', ['name' => 'arrow-right'])</a>
            @else
                <a class="btn btn-brand btn-sm" href="#locations">Book a visit @include('partials.booking-icon', ['name' => 'arrow-down'])</a>
            @endif
        </nav>
    </div>
</header>
