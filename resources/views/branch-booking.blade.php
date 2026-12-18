<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Book a visit · Aroma Med Spa</title>
    <meta name="description" content="Choose an Aroma Med Spa location, explore the treatment menu and reserve a time with your practitioner.">
    @include('partials.branch-theme')
    @include('partials.booking-assets')
</head>
<body class="portal">
    <a class="skip" href="#locations">Skip to locations</a>
    @include('partials.booking-header')

    <main>
        <section class="hero">
            <div class="wrap hero-grid">
                <div class="hero-copy">
                    <p class="eyebrow" data-rise>@include('partials.booking-icon', ['name' => 'sparkle']) Online booking</p>
                    <h1 class="hero-title">
                        <span class="line" data-rise style="--d:1">Time set aside,</span>
                        <span class="line" data-rise style="--d:2"><em>just for you.</em></span>
                    </h1>
                    <p class="hero-lede" data-rise style="--d:3">Choose your Aroma location, explore the treatment menu and reserve a time with your practitioner. It takes less than a minute.</p>

                    <div class="quick-pick" data-rise style="--d:4">
                        <div class="quick-pick-head">
                            <span>Start by choosing a location</span>
                            <span class="hero-note">@include('partials.booking-icon', ['name' => 'wallet']) Nothing to pay online</span>
                        </div>
                        @forelse ($branches->take(4) as $location)
                            <a class="quick-location" href="{{ url('/book/'.$location->slug) }}" style="--d:{{ $loop->index }}">
                                <span class="quick-index">{{ str_pad((string) $loop->iteration, 2, '0', STR_PAD_LEFT) }}</span>
                                <span class="quick-text">
                                    <strong>{{ $location->name }}</strong>
                                    <small>@include('partials.booking-icon', ['name' => 'pin']) {{ $location->location }}</small>
                                </span>
                                <span class="quick-go">Book here @include('partials.booking-icon', ['name' => 'arrow-right'])</span>
                            </a>
                        @empty
                            <p class="empty">There are no active locations available for booking right now.</p>
                        @endforelse
                        @if ($branches->count() > 4)
                            <a class="link-btn quick-more" href="#locations">See all {{ $branches->count() }} locations @include('partials.booking-icon', ['name' => 'arrow-down'])</a>
                        @endif
                    </div>
                </div>

                <div class="hero-visual" data-rise style="--d:2">
                    <div class="arch">
                        <video class="arch-media" autoplay muted loop playsinline preload="metadata" poster="{{ asset('images/booking/hero-video-poster.jpg') }}" aria-hidden="true" data-hero-video>
                            <source src="{{ asset('videos/aroma-hero.mp4') }}" type="video/mp4">
                        </video>
                    </div>
                    <div class="float-card float-card-top">
                        <span class="float-icon">@include('partials.booking-icon', ['name' => 'sparkle'])</span>
                        <div><strong>Personalised care</strong><small>Chosen around your skin goals</small></div>
                    </div>
                    <div class="float-card float-card-bottom">
                        <span class="float-icon">@include('partials.booking-icon', ['name' => 'clock'])</span>
                        <div><strong>Book in 4 steps</strong><small>Location · Treatment · Time · Details</small></div>
                    </div>
                    <span class="orb orb-a" aria-hidden="true"></span>
                    <span class="orb orb-b" aria-hidden="true"></span>
                </div>
            </div>
        </section>

        @if ($treatments->isNotEmpty())
            <div class="ribbon" aria-label="Treatments available online">
                <div class="ribbon-track">
                    @foreach ([1, 2] as $copy)
                        <ul @if ($copy === 2) aria-hidden="true" @endif>
                            @foreach ($treatments as $treatment)
                                <li>{{ $treatment }}<span aria-hidden="true">@include('partials.booking-icon', ['name' => 'sparkle'])</span></li>
                            @endforeach
                        </ul>
                    @endforeach
                </div>
            </div>
        @endif

        <section class="wrap how" aria-label="How booking works">
            @foreach ([['pin', 'Pick a location', 'Find the Aroma spa that suits you.'], ['leaf', 'Explore the menu', 'Browse treatments and packages.'], ['calendar', 'Choose a time', 'See live openings with your practitioner.'], ['check', 'Confirm', 'Add your details. You’re booked.']] as [$icon, $title, $copy])
                <div class="how-step" data-reveal style="--d:{{ $loop->index }}">
                    <span class="how-num">0{{ $loop->iteration }}</span>
                    <span class="how-icon">@include('partials.booking-icon', ['name' => $icon])</span>
                    <div><h3>{{ $title }}</h3><p>{{ $copy }}</p></div>
                </div>
            @endforeach
        </section>

        <section id="locations" class="wrap section">
            <div class="section-head" data-reveal>
                <div>
                    <p class="eyebrow">Our spas</p>
                    <h2 class="display">Every Aroma <em>location</em></h2>
                </div>
                <p class="section-aside">{{ $branches->count() }} {{ Str::plural('spa', $branches->count()) }} ready to welcome you. Each location keeps its own menu, team and schedule.</p>
            </div>

            <div class="location-grid">
                @forelse ($branches as $location)
                    <a class="location-card" href="{{ url('/book/'.$location->slug) }}" data-reveal style="--d:{{ $loop->index % 3 }}">
                        <div class="location-media">
                            <img src="{{ asset('images/booking/'.['facial', 'skincare', 'wellness', 'hydration', 'massage'][$loop->index % 5].'.webp') }}" alt="" loading="lazy">
                            <span class="location-index">{{ str_pad((string) $loop->iteration, 2, '0', STR_PAD_LEFT) }}</span>
                        </div>
                        <div class="location-body">
                            <div>
                                <h3>{{ $location->name }}</h3>
                                <p>@include('partials.booking-icon', ['name' => 'pin']) {{ $location->location }}</p>
                            </div>
                            <span class="round-arrow" aria-hidden="true">@include('partials.booking-icon', ['name' => 'arrow-up-right'])</span>
                        </div>
                        <span class="location-cta">View treatments &amp; book</span>
                    </a>
                @empty
                    <p class="empty">There are no active locations available for booking right now. Please check back soon.</p>
                @endforelse
            </div>
        </section>
    </main>

    <footer class="footer">
        <div class="wrap footer-inner">
            <span class="footer-brand">aroma <small>Med Spa</small></span>
            <span>Online appointment booking</span>
        </div>
    </footer>
</body>
</html>
