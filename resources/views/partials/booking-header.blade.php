<header class="masthead">
    <div class="wrap mast-inner">
        <a class="brand" href="{{ url('/book') }}" aria-label="Aroma Med Spa locations">
            <span class="petals" aria-hidden="true"><i></i><i></i><i></i></span>
            <span>aroma<small>MED SPA</small></span>
        </a>
        <nav aria-label="Booking navigation">
            @if(isset($branch))
                <a class="nav-action" href="{{ url('/book') }}">
                    <span class="ico pin" aria-hidden="true"></span> Change location
                </a>
            @elseif(isset($branchSlug))
                <a class="nav-locations" href="{{ url('/book') }}">Our locations</a>
                <a class="nav-action" href="{{ url('/book/'.$branchSlug) }}">Book a visit →</a>
            @else
                <a class="nav-action" href="#locations">Choose a location <span aria-hidden="true">↗</span></a>
            @endif
        </nav>
    </div>
</header>
