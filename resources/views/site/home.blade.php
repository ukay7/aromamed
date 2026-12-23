@extends('site.layout')

@php
    $places = $locations->pluck('name')->implode(' · ');
    $menuWords = $categories->pluck('name')->map(fn ($name) => \Illuminate\Support\Str::lower($name))->values();
    $menuSentence = $menuWords->count() > 1 ? $menuWords->slice(0, -1)->implode(', ').' and '.$menuWords->last() : ($menuWords->first() ?? 'skin care');
    $icons = ['icon-facial-treatment', 'icon-facial', 'icon-serum', 'icon-cream', 'icon-facial-massage', 'icon-botox-1', 'icon-facial-1'];
    $firstOpen = collect($hours)->firstWhere('open', true);
    $giftUrl = $locations->count() === 1 ? $locations->first()->book_url.'#gift' : url('/').'/#locations';
    $photos = \App\Services\SiteCatalog::PHOTOS;
@endphp

@section('title', 'Laser, skin & body care')
@section('description', 'Certified laser hair removal, facials, skin and body treatments at '.$brand['name'].'. See prices and packages, choose a time online and pay at the clinic.')

@section('content')
    <section class="banner-one" id="home">
        <div class="banner-one__shape-1 float-bob-y"><img src="{{ asset('site/images/shapes/banner-one-shape-1.png') }}" alt=""></div>
        <div class="banner-one__shape-2 float-bob-x"><img src="{{ asset('site/images/shapes/banner-one-shape-2.png') }}" alt=""></div>
        <div class="banner-one__shape-3 float-bob-y"><img src="{{ asset('site/images/shapes/banner-one-shape-3.png') }}" alt=""></div>
        <div class="container">
            <div class="banner-one__inner">
                <div class="row">
                    <div class="col-xl-6"></div>
                    <div class="col-xl-6">
                        <div class="banner-one__content-box">
                            <p class="banner-one__sub-title">{{ $brand['name'] }}{{ $places ? ' — '.$places : '' }}</p>
                            <h1 class="banner-one__title">Personal care for <span>glowing skin</span></h1>
                            <p class="banner-one__text">{{ ucfirst($menuSentence) }} by certified practitioners. Choose your treatment, pick a time online and pay at the clinic.</p>
                            <div class="banner-one__btn-and-trusted-client">
                                <div class="banner-one__btn-box">
                                    <a class="thm-btn" href="{{ $bookUrl }}">Book a visit <span class="fas fa-arrow-right" aria-hidden="true"></span></a>
                                </div>
                                <div class="banner-one__trusted-client">
                                    <div class="banner-one__trusted-client-content">
                                        @if ($stats['treatments'])
                                            <p class="banner-one__trusted-client-content-title">{{ $stats['treatments'] }} treatments from {{ $site->money($stats['from_cents']) }}</p>
                                        @else
                                            <p class="banner-one__trusted-client-content-title">Personalized skin &amp; laser care</p>
                                        @endif
                                        <p class="banner-one__trusted-client-content-review">{{ $brand['address'][1] ?? ($brand['address'][0] ?? $places) }}</p>
                                    </div>
                                </div>
                            </div>
                            <ul class="hero-facts">
                                <li><i class="far fa-calendar-check" aria-hidden="true"></i> Live times online</li>
                                <li><i class="far fa-wallet" aria-hidden="true"></i> Pay at the clinic</li>
                                @if ($stats['best_saving'])
                                    <li><i class="far fa-tags" aria-hidden="true"></i> Packages save up to {{ $stats['best_saving'] }}%</li>
                                @endif
                            </ul>
                        </div>
                    </div>
                </div>
                <div class="banner-one__img hero-video">
                    <video id="hero-spa-video" muted loop playsinline preload="metadata" poster="{{ asset($photos['hero']) }}" aria-label="A relaxing facial treatment at the spa">
                        <source src="{{ asset('site/videos/aroma-hero.mp4') }}" type="video/mp4">
                    </video>
                    <button type="button" class="hero-video-toggle" aria-controls="hero-spa-video" aria-label="Play background video"><span class="hero-video-toggle-icon" aria-hidden="true">▶</span><span class="hero-video-toggle-text">Play video</span></button>
                </div>
            </div>
        </div>
    </section>

    <section class="about-two" id="about">
        <div class="container">
            <div class="about-two__top">
                <div class="row">
                    <div class="col-xl-6">
                        <div class="about-two__top-left">
                            <div class="section-title text-left sec-title-animation animation-style2">
                                <div class="section-title__tagline-box">
                                    <p class="section-title__tagline">About us</p>
                                    <div class="section-title__tagline-shape"></div>
                                </div>
                                <h2 class="section-title__title title-animation">Precision and care in <br>every treatment</h2>
                            </div>
                        </div>
                    </div>
                    <div class="col-xl-6">
                        <div class="about-two__top-right">
                            <p>We start with your skin and your goals. Every plan begins with a consultation, uses medical-grade devices and is carried out by certified practitioners, so you only book what your skin needs.</p>
                            <div class="about-two__btn-box">
                                <a class="thm-btn" href="{{ url('/about') }}">Our story <span class="fas fa-arrow-right" aria-hidden="true"></span></a>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="about-two__bottom">
                <div class="row">
                    <div class="col-xl-6 wow fadeInRight" data-wow-delay="0ms" data-wow-duration="1500ms">
                        <div class="about-two__left">
                            <div class="about-two__video-and-counter">
                                <div class="about-two__video-link">
                                    <a href="{{ $brand['phone_link'] ?: url('/contact') }}" aria-label="Call the clinic" title="Call the clinic">
                                        <div class="about-two__video-icon"><span class="fa fa-phone"></span><i class="ripple"></i></div>
                                    </a>
                                </div>
                                <div class="about-two__counter">
                                    <div class="about-two__counter-count"><h3>{{ $stats['treatments'] ?: 'Free' }}</h3></div>
                                    <h4>{{ $stats['treatments'] ? 'Treatments to choose from' : 'Personal consultation' }}</h4>
                                </div>
                            </div>
                            <div class="about-two__img-box">
                                <div class="about-two__img"><img src="{{ asset($photos['laser-face']) }}" alt="A laser treatment at {{ $brand['name'] }}" loading="lazy"></div>
                                <div class="about-two__img-content">
                                    <ul class="about-two__img-content-list">
                                        <li>
                                            <div class="about-two__opening-hours">
                                                <h5>Opening hours</h5>
                                                @forelse (array_slice($hours, 0, 2) as $row)
                                                    <p>{{ $row['days'] }}: {{ $row['hours'] }}</p>
                                                @empty
                                                    <p>Visits by appointment</p>
                                                @endforelse
                                            </div>
                                        </li>
                                        @if ($brand['phone'])
                                            <li>
                                                <div class="about-two__call">
                                                    <div class="about-two__call-icon"><span class="icon-call"></span></div>
                                                    <div class="about-two__call-content">
                                                        <h5>Speak with us</h5>
                                                        <p><a href="{{ $brand['phone_link'] }}">{{ $brand['phone'] }}</a></p>
                                                    </div>
                                                </div>
                                            </li>
                                        @endif
                                    </ul>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-xl-6 wow fadeInLeft" data-wow-delay="0ms" data-wow-duration="1500ms">
                        <div class="about-two__right">
                            <div class="about-two__img-box-two">
                                <div class="about-two__img-two"><img src="{{ asset($photos['facial']) }}" alt="A HydraFacial treatment" loading="lazy"></div>
                                <div class="about-two__satisfied-client">
                                    <div class="about-two__satisfied-count"><h3>Your skin</h3></div>
                                    <h4>Your personal care plan</h4>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    @if ($categories->isNotEmpty())
        <section class="services-two" id="services">
            <div class="container">
                <div class="services-two__top">
                    <div class="services-two__top-left">
                        <div class="section-title text-left sec-title-animation animation-style2">
                            <div class="section-title__tagline-box">
                                <p class="section-title__tagline">Our treatments</p>
                                <div class="section-title__tagline-shape"></div>
                            </div>
                            <h2 class="section-title__title title-animation">Find the care <br>that suits you</h2>
                        </div>
                    </div>
                    <div class="services-two__top-right">
                        <p>Prices are per visit. Pick a treatment to see its<br> open times, or ask us at your consultation.</p>
                        <div class="services-two__top-btn-box">
                            <a class="thm-btn" href="{{ url('/treatments') }}">All treatments &amp; prices <span class="fas fa-arrow-right" aria-hidden="true"></span></a>
                        </div>
                    </div>
                </div>
                <div class="services-two__bottom">
                    <div class="row">
                        @foreach ($categories->take(6) as $category)
                            <div class="col-xl-4 col-lg-6 col-md-6 wow {{ $loop->even ? 'fadeInRight' : 'fadeInLeft' }}" data-wow-delay="0ms" data-wow-duration="1500ms">
                                <div class="services-two__single menu-card">
                                    <div class="services-two__icon-and-count-box">
                                        <div class="services-two__icon"><span class="{{ $icons[$loop->index % count($icons)] }}"></span></div>
                                        <div class="menu-card__count">{{ $category->count }} {{ \Illuminate\Support\Str::plural('treatment', $category->count) }}</div>
                                    </div>
                                    <h3 class="services-two__title"><a href="{{ url('/treatments') }}#{{ $category->slug }}">{{ $category->name }}</a></h3>
                                    <p class="menu-card__from">from <b>{{ $site->money($category->from_cents) }}</b> a visit</p>
                                    <ul class="menu-card__list">
                                        @foreach ($category->examples as $example)<li>{{ \Illuminate\Support\Str::limit($example, 34) }}</li>@endforeach
                                    </ul>
                                    <a href="{{ $category->book_url }}" class="services-two__read-more">Book now <span class="icon-right-arrow"></span></a>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>
        </section>
    @endif

    @if ($featured->isNotEmpty())
        <section class="category-one">
            <div class="category-one__shape-1"><img src="{{ asset('site/images/shapes/category-shape-1.png') }}" alt=""></div>
            <div class="category-one__shape-2"><img src="{{ asset('site/images/shapes/category-shape-2.png') }}" alt=""></div>
            <div class="container">
                <div class="category-one__top">
                    <div class="category-one__top-left">
                        <div class="section-title text-left sec-title-animation animation-style2">
                            <div class="section-title__tagline-box">
                                <p class="section-title__tagline">Popular now</p>
                                <div class="section-title__tagline-shape"></div>
                            </div>
                            <h2 class="section-title__title title-animation">Book a favourite <br>in a minute</h2>
                        </div>
                    </div>
                    <div class="category-one__top-right">
                        <p>Choose a treatment, see the times it is offered<br> and reserve yours. We confirm by email.</p>
                        <div class="category-one__top-btn-box">
                            <a class="thm-btn" href="{{ $bookUrl }}">See all times <span class="fas fa-arrow-right" aria-hidden="true"></span></a>
                        </div>
                    </div>
                </div>
                <div class="category-one__bottom">
                    <div class="row">
                        @foreach ($featured as $service)
                            <div class="col-xl-3 col-lg-6 col-md-6 wow fadeInUp" data-wow-delay="{{ $loop->index * 150 }}ms">
                                <div class="category-one__single treat-card">
                                    <div class="category-one__img">
                                        <img src="{{ $service->image }}" alt="{{ $service->name }}" loading="lazy">
                                        <span class="treat-card__price">{{ $site->money((int) $service->price_cents) }}</span>
                                    </div>
                                    <div class="category-one__content">
                                        <div>
                                            <h4 class="category-one__title"><a href="{{ $service->book_url }}">{{ \Illuminate\Support\Str::limit($service->name, 42) }}</a></h4>
                                            <p class="treat-card__meta">{{ $service->category }} · {{ $service->duration }} min</p>
                                        </div>
                                        <a href="{{ $service->book_url }}" class="category-one__read-more" title="Book {{ $service->name }}" aria-label="Book {{ $service->name }}"><span class="icon-right-arrow"></span></a>
                                    </div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>
        </section>
    @endif

    @if ($offers->isNotEmpty())
        <section class="aroma-packages" id="packages">
            <div class="container">
                <div class="section-title text-center sec-title-animation animation-style1">
                    <div class="section-title__tagline-box">
                        <p class="section-title__tagline">Packages</p>
                        <div class="section-title__tagline-shape"></div>
                    </div>
                    <h2 class="section-title__title title-animation">Courses that pay off</h2>
                </div>
                <p class="aroma-packages__lede">Most treatments work best as a course. Buy the sessions together, save on every visit, and we book your follow-ups with you.</p>
                <div class="row gutter-y-30">
                    @foreach ($offers as $offer)
                        <div class="col-xl-4 col-md-6 wow fadeInUp" data-wow-delay="{{ ($loop->index % 3) * 120 }}ms">
                            <article class="pack-card">
                                <div class="pack-card__top">
                                    <span class="pack-card__sessions">{{ $offer->sessions }} sessions</span>
                                    @if ($offer->save_percent)<span class="pack-card__save">Save {{ $offer->save_percent }}%</span>@endif
                                </div>
                                <h3 class="pack-card__title">{{ $offer->service }}</h3>
                                <p class="pack-card__price"><b>{{ $site->money((int) $offer->price_cents) }}</b>@if ($offer->save_cents)<s>{{ $site->money($offer->full_cents) }}</s>@endif</p>
                                <p class="pack-card__per">{{ $site->money($offer->per_visit_cents) }} a visit @if ($offer->save_cents)· you save {{ $site->money($offer->save_cents) }}@endif</p>
                                <div class="pack-card__actions">
                                    <form method="post" action="{{ $offer->cart_url }}" data-add-cart>
                                        @csrf
                                        <input type="hidden" name="type" value="package">
                                        <input type="hidden" name="id" value="{{ $offer->id }}">
                                        <button class="thm-btn pack-card__add" type="submit">Add to cart <span class="far fa-shopping-bag" aria-hidden="true"></span></button>
                                    </form>
                                    <a class="text-link" href="{{ $offer->book_url }}">Details <span aria-hidden="true">↗</span></a>
                                </div>
                            </article>
                        </div>
                    @endforeach
                </div>
                <p class="aroma-packages__more"><a class="text-link" href="{{ url('/treatments') }}#packages">See all {{ $stats['packages'] }} packages <span aria-hidden="true">↗</span></a></p>
            </div>
        </section>
    @endif

    <section class="why-choose-two" id="why">
        <div class="why-choose-two__img" style="background-image: url({{ asset($photos['portrait']) }});"></div>
        <div class="container">
            <div class="row">
                <div class="col-xl-6"></div>
                <div class="col-xl-6">
                    <div class="why-choose-two__content-box">
                        <div class="section-title text-left sec-title-animation animation-style2">
                            <div class="section-title__tagline-box">
                                <p class="section-title__tagline">Why choose us</p>
                                <div class="section-title__tagline-shape"></div>
                            </div>
                            <h2 class="section-title__title title-animation">Care you can trust, visit after visit</h2>
                        </div>
                        <p class="why-choose-two__text">From your first consultation to your last session, the same careful standards apply.</p>
                        <div class="why-choose-two__point-box">
                            <ul class="why-choose-two__point">
                                <li>
                                    <div class="icon"><span class="icon-patient"></span></div>
                                    <div class="content">
                                        <h3>Certified practitioners</h3>
                                        <p>Trained, certified staff using medical-grade lasers and devices.</p>
                                    </div>
                                </li>
                                <li>
                                    <div class="icon"><span class="icon-protection"></span></div>
                                    <div class="content">
                                        <h3>A plan before any treatment</h3>
                                        <p>We check your skin, explain aftercare and agree the plan with you first.</p>
                                    </div>
                                </li>
                            </ul>
                        </div>
                        <div class="why-choose-two__content-box-btn">
                            <a class="thm-btn" href="{{ $bookUrl }}">Book your visit <span class="fas fa-arrow-right" aria-hidden="true"></span></a>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <section class="aroma-steps">
        <div class="container">
            <div class="section-title text-center sec-title-animation animation-style1">
                <div class="section-title__tagline-box">
                    <p class="section-title__tagline">How it works</p>
                    <div class="section-title__tagline-shape"></div>
                </div>
                <h2 class="section-title__title title-animation">Your visit, step by step</h2>
            </div>
            <ol class="aroma-steps__list">
                @foreach ([
                    ['far fa-spa', 'Choose a treatment', 'Browse the menu and prices, or pick a package.'],
                    ['far fa-calendar-alt', 'Pick a time', 'See the live times for your treatment and reserve one.'],
                    ['far fa-user-md', 'Visit the clinic', 'Your practitioner is chosen for you when you check in.'],
                    ['far fa-wallet', 'Pay at the clinic', 'Nothing to pay online. We confirm by email.'],
                ] as [$icon, $title, $copy])
                    <li class="wow fadeInUp" data-wow-delay="{{ $loop->index * 120 }}ms">
                        <span class="aroma-steps__num">0{{ $loop->iteration }}</span>
                        <span class="aroma-steps__icon"><i class="{{ $icon }}" aria-hidden="true"></i></span>
                        <h3>{{ $title }}</h3>
                        <p>{{ $copy }}</p>
                    </li>
                @endforeach
            </ol>
        </div>
    </section>

    <section class="work-one">
        <div class="container">
            <div class="section-title text-center sec-title-animation animation-style1">
                <div class="section-title__tagline-box">
                    <p class="section-title__tagline">A moment for you</p>
                    <div class="section-title__tagline-shape"></div>
                </div>
                <h2 class="section-title__title title-animation">Discover your next glow</h2>
            </div>
            <div class="work-one__bottom">
                <div class="swiper-container work-one__carousel">
                    <div class="swiper-wrapper">
                        @foreach ([
                            ['facial', 'Facials & HydraFacial'],
                            ['laser-legs', 'Laser hair removal'],
                            ['skin', 'Skin renewal'],
                            ['body', 'Body treatments'],
                            ['roller', 'Aftercare at home'],
                        ] as [$photo, $title])
                            <div class="swiper-slide">
                                <div class="work-one__signle">
                                    <div class="work-one__img">
                                        <img src="{{ asset($photos[$photo]) }}" alt="{{ $title }}" loading="lazy">
                                        <div class="work-one__content">
                                            <div class="work-one__arrow">
                                                <a href="{{ asset($photos[$photo]) }}" class="img-popup" title="View larger" aria-label="View {{ $title }} larger"><span class="icon-right-up"></span></a>
                                            </div>
                                            <p>{{ $brand['name'] }}</p>
                                            <h3><a href="{{ url('/treatments') }}">{{ $title }}</a></h3>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                    <div class="swiper-dot-style-box"><div class="work-one-dot-style1"></div></div>
                </div>
            </div>
        </div>
    </section>

    @if ($locations->isNotEmpty())
        <section class="aroma-gift">
            <div class="container">
                <div class="aroma-gift__band wow fadeInUp">
                    <div class="aroma-gift__card" aria-hidden="true">
                        <img src="{{ $brand['logo_url'] }}" alt="">
                        <span class="aroma-gift__brand">{{ $brand['name'] }}</span>
                        <span class="aroma-gift__label">Gift card</span>
                        <span class="aroma-gift__amount">$100</span>
                    </div>
                    <div class="aroma-gift__copy">
                        <p class="section-title__tagline">Gift cards</p>
                        <h2 class="section-title__title">Give the gift of glow</h2>
                        <p>Choose an amount or a full package. We email it with your message, ready to use at the clinic.</p>
                        <a class="thm-btn" href="{{ $giftUrl }}">Send a gift card <span class="fas fa-arrow-right" aria-hidden="true"></span></a>
                    </div>
                </div>
            </div>
        </section>
    @endif

    @include('site.partials.faq')

    @if ($locations->count() > 1)
        <section class="aroma-locations" id="locations">
            <div class="container">
                <div class="section-title text-center sec-title-animation animation-style1">
                    <div class="section-title__tagline-box">
                        <p class="section-title__tagline">Our locations</p>
                        <div class="section-title__tagline-shape"></div>
                    </div>
                    <h2 class="section-title__title title-animation">Choose where to visit</h2>
                </div>
                <div class="row gutter-y-30">
                    @foreach ($locations as $location)
                        <div class="col-lg-6">
                            <a class="location-tile" href="{{ $location->book_url }}">
                                <span class="location-tile__name">{{ $location->name }}</span>
                                <span class="location-tile__where"><i class="far fa-map-marker-alt" aria-hidden="true"></i> {{ implode(', ', $location->brand['address']) ?: $location->location }}</span>
                                <span class="location-tile__go">Book at {{ $location->name }} <span class="fas fa-arrow-right" aria-hidden="true"></span></span>
                            </a>
                        </div>
                    @endforeach
                </div>
            </div>
        </section>
    @elseif ($locations->isEmpty())
        <section class="aroma-locations" id="locations">
            <div class="container"><p class="aroma-empty">Online booking opens soon. Please call us to book your visit.</p></div>
        </section>
    @endif

    @include('site.partials.contact-band', ['categories' => $categories])

    <section class="aroma-marquee" aria-label="Our areas of care">
        <div>
            @foreach ([1, 2] as $copy)
                <span @if ($copy === 2) aria-hidden="true" @endif>@foreach ($categories->pluck('name')->whenEmpty(fn ($c) => collect(['Skin care', 'Laser care', 'Body care'])) as $name){{ $name }} ✧ @endforeach Your glow ✧ </span>
            @endforeach
        </div>
    </section>
@endsection
