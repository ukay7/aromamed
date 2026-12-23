@extends('site.layout')

{{-- The words on this page are edited in Clinic settings → Website. --}}
@php
    $photos = \App\Services\SiteCatalog::PHOTOS;
    $pointColumns = array_chunk($about['points'], max(1, (int) ceil(count($about['points']) / 2)));
    $icons = ['icon-patient', 'icon-protection', 'icon-facial-massage'];
@endphp

@section('title', 'About us')
@section('description', 'About '.$brand['name'].': certified practitioners, medical-grade devices and a personal plan for your skin.')

@section('content')
    @include('site.partials.page-header', ['title' => 'About us', 'photo' => 'calm', 'lede' => $about['intro']])

    <section class="about-one about-one--about">
        <div class="about-one-shape-1 float-bob-y"><img src="{{ asset('site/images/shapes/about-one-shape-1.png') }}" alt=""></div>
        <div class="about-one-shape-2 float-bob-y"><img src="{{ asset('site/images/shapes/about-one-shape-2.png') }}" alt=""></div>
        <div class="container">
            <div class="row">
                <div class="col-xl-6 wow fadeInRight" data-wow-delay="0ms" data-wow-duration="1500ms">
                    <div class="about-one__left">
                        <div class="about-one__img-box">
                            <div class="about-one__img"><img src="{{ asset($photos['laser-face']) }}" alt="A laser treatment at {{ $brand['name'] }}" loading="lazy"></div>
                            <div class="about-one__img-two-and-content">
                                <div class="about-one__img-two-counter">
                                    <div class="about-one__img-two-counter-count">
                                        <h3 class="odometer" data-count="{{ max(1, $stats['treatments']) }}">00</h3>
                                    </div>
                                    <div class="about-one__img-two-counter-count-title"><h4>Treatments on our menu</h4></div>
                                </div>
                                <div class="about-one__img-2"><img src="{{ asset($photos['skin']) }}" alt="A skin renewal treatment" loading="lazy"></div>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-xl-6 wow fadeInLeft" data-wow-delay="0ms" data-wow-duration="1500ms">
                    <div class="about-one__right">
                        <div class="section-title text-left sec-title-animation animation-style2">
                            <div class="section-title__tagline-box">
                                <p class="section-title__tagline">Our story</p>
                                <div class="section-title__tagline-shape"></div>
                            </div>
                            <h2 class="section-title__title title-animation">{{ $about['title'] }}</h2>
                        </div>
                        @foreach ($about['paragraphs'] as $paragraph)
                            <p class="about-one__text">{{ $paragraph }}</p>
                        @endforeach
                        @if ($about['points'])
                            <div class="about-one__point-box">
                                @foreach ($pointColumns as $column)
                                    <ul class="about-one__point @if (! $loop->first) two @endif">
                                        @foreach ($column as $point)
                                            <li><div class="icon"><span class="icon-check"></span></div><div class="text"><p>{{ $point }}</p></div></li>
                                        @endforeach
                                    </ul>
                                @endforeach
                            </div>
                        @endif
                        <div class="about-one__btn-and-author-box">
                            <div class="about-one__btn-box">
                                <a class="thm-btn" href="{{ url('/treatments') }}">See treatments <span class="fas fa-arrow-right" aria-hidden="true"></span></a>
                            </div>
                            @if ($brand['phone'])
                                <a class="about-call" href="{{ $brand['phone_link'] }}">
                                    <span class="about-call__icon"><span class="icon-call"></span></span>
                                    <span><small>Questions first?</small>{{ $brand['phone'] }}</span>
                                </a>
                            @endif
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <section class="aroma-stats">
        <div class="container">
            <ul class="aroma-stats__list">
                <li><b class="odometer" data-count="{{ $stats['treatments'] }}">0</b><span>Treatments</span></li>
                <li><b class="odometer" data-count="{{ $stats['categories'] }}">0</b><span>Areas of care</span></li>
                @if ($stats['packages'])<li><b class="odometer" data-count="{{ $stats['packages'] }}">0</b><span>Packages</span></li>@endif
                @if ($stats['best_saving'])<li><b><span class="odometer" data-count="{{ $stats['best_saving'] }}">0</span>%</b><span>Saved with a package</span></li>@endif
            </ul>
        </div>
    </section>

    @if ($about['promises'])
        <section class="aroma-values">
            <div class="container">
                <div class="section-title text-center sec-title-animation animation-style1">
                    <div class="section-title__tagline-box">
                        <p class="section-title__tagline">What we stand for</p>
                        <div class="section-title__tagline-shape"></div>
                    </div>
                    <h2 class="section-title__title title-animation">{{ $about['promises_title'] }}</h2>
                </div>
                <div class="row gutter-y-30 justify-content-center">
                    @foreach ($about['promises'] as $promise)
                        <div class="col-lg-4 wow fadeInUp" data-wow-delay="{{ ($loop->index % 3) * 120 }}ms">
                            <div class="value-card">
                                <span class="value-card__icon"><span class="{{ $icons[$loop->index % 3] }}"></span></span>
                                <h3>{{ $promise['title'] }}</h3>
                                <p>{{ $promise['text'] }}</p>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        </section>
    @endif

    <section class="why-choose-two">
        <div class="why-choose-two__img" style="background-image: url({{ asset($photos['facial']) }});"></div>
        <div class="container">
            <div class="row">
                <div class="col-xl-6"></div>
                <div class="col-xl-6">
                    <div class="why-choose-two__content-box">
                        <div class="section-title text-left sec-title-animation animation-style2">
                            <div class="section-title__tagline-box">
                                <p class="section-title__tagline">Our team</p>
                                <div class="section-title__tagline-shape"></div>
                            </div>
                            <h2 class="section-title__title title-animation">{{ $about['team_title'] }}</h2>
                        </div>
                        <p class="why-choose-two__text">{{ $about['team_text'] }}</p>
                        @if ($about['team_points'])
                            <div class="why-choose-two__point-box">
                                <ul class="why-choose-two__point">
                                    @foreach ($about['team_points'] as $point)
                                        <li>
                                            <div class="icon"><span class="{{ $icons[$loop->index % 3] }}"></span></div>
                                            <div class="content"><h3>{{ $point['title'] }}</h3><p>{{ $point['text'] }}</p></div>
                                        </li>
                                    @endforeach
                                </ul>
                            </div>
                        @endif
                        <div class="why-choose-two__content-box-btn">
                            <a class="thm-btn" href="{{ $bookUrl }}">Book a visit <span class="fas fa-arrow-right" aria-hidden="true"></span></a>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    @include('site.partials.faq')
    @include('site.partials.contact-band', ['categories' => $categories])
@endsection
