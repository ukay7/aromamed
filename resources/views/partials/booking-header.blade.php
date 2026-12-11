<header class="masthead" data-masthead>
    <div class="wrap mast-inner">
        <a class="brand" href="{{ url('/book') }}" aria-label="Aroma Med Spa locations">
            <svg class="brand-mark" viewBox="0 0 40 40" aria-hidden="true" focusable="false">
                <path d="M20 5.5c4.2 5 6.3 10 6.3 15S23.8 29.6 20 33c-3.8-3.4-6.3-7.5-6.3-12.5S15.8 10.5 20 5.5Z"/>
                <path d="M5.5 14c6.2.9 10.8 3.9 12.9 8.4 1.6 3.6 1.5 7.7 1.6 10.6-4.1-.5-8.6-2.4-11.3-6.4C6.2 23 5.5 18.6 5.5 14Z" opacity=".62"/>
                <path d="M34.5 14c-6.2.9-10.8 3.9-12.9 8.4-1.6 3.6-1.5 7.7-1.6 10.6 4.1-.5 8.6-2.4 11.3-6.4 2.5-3.6 3.2-8 3.2-12.6Z" opacity=".62"/>
            </svg>
            <span class="brand-word">aroma<small>Med Spa</small></span>
        </a>
        <nav class="mast-nav" aria-label="Booking navigation">
            @if (isset($branch))
                <span class="mast-branch">@include('partials.booking-icon', ['name' => 'pin']) {{ $branch->name }}</span>
                <a class="btn btn-ghost btn-sm" href="{{ url('/book') }}">Change location</a>
            @elseif (isset($branchSlug))
                <a class="mast-link" href="{{ url('/book') }}">Our locations</a>
                <a class="btn btn-brand btn-sm" href="{{ url('/book/'.$branchSlug) }}">Book a visit @include('partials.booking-icon', ['name' => 'arrow-right'])</a>
            @else
                <a class="btn btn-brand btn-sm" href="#locations">Book a visit @include('partials.booking-icon', ['name' => 'arrow-down'])</a>
            @endif
        </nav>
    </div>
</header>
