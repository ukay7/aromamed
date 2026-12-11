<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Our locations · Aroma Med Spa</title><link rel="stylesheet" href="{{ asset('css/booking.css') }}"></head>
<body class="portal"><a class="skip" href="#locations">Skip to locations</a>
@include('partials.booking-header')
<main class="wrap">
<section class="cover directory-cover"><div class="cover-copy"><div class="kicker"><span class="rule"></span> Appointment booking</div>
<h1>Find your<br><em>Aroma location.</em></h1><p>Explore treatments, meet your practitioner and choose a time at the spa that suits you.</p>
<a class="cover-link" href="#locations">Explore locations <span aria-hidden="true">↓</span></a></div><div class="cover-photo" role="presentation"></div></section>
<section id="locations" class="collection"><div class="section-head"><div><p class="kicker plum">Step 1 of 4</p><h2>Choose your location</h2></div><span class="count">{{ $branches->count() }} {{ Str::plural('location', $branches->count()) }}</span></div>
<div class="location-grid">@forelse($branches as $location)
<a class="location-card tone-{{ $loop->index % 3 }}" href="{{ url('/book/'.$location->slug) }}">
<img class="location-image" src="{{ asset('images/booking/'.['facial','skincare','wellness'][$loop->index % 3].'.webp') }}" alt="" loading="lazy">
<div class="location-top"><span class="disc"><span class="ico pin"></span></span><span class="round-arrow" aria-hidden="true">↗</span></div>
<h3>{{ $location->name }}</h3><p>{{ $location->location }}</p><span class="location-link">Explore treatments <span aria-hidden="true">→</span></span></a>
@empty<p class="empty">There are no active locations available for booking.</p>@endforelse</div></section></main>
<footer class="wrap footer"><span>Aroma Med Spa</span><span>Customer booking</span></footer></body></html>
