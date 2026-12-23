@extends('site.layout')

@php($address = implode(', ', $brand['address']))

@section('title', 'Contact us')
@section('description', 'Call, email or visit '.$brand['name'].($address ? ' at '.$address : '').'. Opening hours, directions and online booking.')

@section('content')
    @include('site.partials.page-header', ['title' => 'Contact us', 'photo' => 'calm', 'lede' => 'Questions before you book? We are happy to help.'])

    <section class="contact-info">
        <div class="container">
            <div class="row gutter-y-30">
                @if ($brand['phone'])
                    <div class="col-xl-3 col-lg-6 wow fadeInLeft" data-wow-delay="100ms">
                        <div class="contact-info__single">
                            <div class="contact-info__icon"><span class="icon-call"></span></div>
                            <p>Call us</p>
                            <h5><a href="{{ $brand['phone_link'] }}">{{ $brand['phone'] }}</a></h5>
                        </div>
                    </div>
                @endif
                @if ($brand['email'])
                    <div class="col-xl-3 col-lg-6 wow fadeInUp" data-wow-delay="200ms">
                        <div class="contact-info__single">
                            <div class="contact-info__icon"><span class="icon-envelope"></span></div>
                            <p>Email us</p>
                            <h5><a href="mailto:{{ $brand['email'] }}">{{ $brand['email'] }}</a></h5>
                        </div>
                    </div>
                @endif
                <div class="col-xl-3 col-lg-6 wow fadeInRight" data-wow-delay="300ms">
                    <div class="contact-info__single">
                        <div class="contact-info__icon"><span class="fas fa-clock"></span></div>
                        <p>Opening hours</p>
                        @forelse ($hours as $row)
                            <h5>{{ $row['days'] }}<br><small>{{ $row['hours'] }}</small></h5>
                        @empty
                            <h5>By appointment</h5>
                        @endforelse
                    </div>
                </div>
                @if ($address)
                    <div class="col-xl-3 col-lg-6 wow fadeInRight" data-wow-delay="400ms">
                        <div class="contact-info__single">
                            <div class="contact-info__icon"><span class="icon-location"></span></div>
                            <p>Visit us</p>
                            <h5>@foreach ($brand['address'] as $line){{ $line }}@if (! $loop->last)<br>@endif @endforeach</h5>
                        </div>
                    </div>
                @endif
            </div>
        </div>
    </section>

    <section class="contact-page aroma-contact">
        <div class="container">
            <div class="row gutter-y-30">
                <div class="col-xl-6">
                    @if ($address)
                        <div class="aroma-contact__map">
                            <iframe title="Map to {{ $brand['name'] }}" src="https://maps.google.com/maps?q={{ rawurlencode($address) }}&amp;z=15&amp;output=embed" loading="lazy" referrerpolicy="no-referrer-when-downgrade"></iframe>
                        </div>
                        <a class="text-link aroma-contact__directions" href="{{ $directions }}" target="_blank" rel="noopener noreferrer">Get directions <span aria-hidden="true">↗</span></a>
                    @endif
                </div>
                <div class="col-xl-6">
                    <div class="aroma-contact__form" id="message">
                        <p class="section-title__tagline">Write to us</p>
                        <h2 class="section-title__title">Send us a message</h2>
                        <p>Tell us what you would like help with. Your message goes straight to our team, and we answer by phone or email.</p>
                        <div class="contact-note is-sent" role="status" data-contact-sent @unless (session('contact_sent')) hidden @endunless>{{ session('contact_sent') }}</div>
                        <div class="contact-note is-error" role="alert" data-contact-error @unless ($errors->any()) hidden @endunless>{{ $errors->first() }}</div>
                        <form method="post" action="{{ url('/contact') }}" data-contact-form>
                            @csrf
                            <div class="aroma-contact__grid">
                                <label>Your name<input name="name" type="text" autocomplete="name" maxlength="100" value="{{ old('name') }}" required></label>
                                <label>Phone<input name="phone" type="tel" autocomplete="tel" maxlength="40" value="{{ old('phone') }}"></label>
                                <label>Email<input name="email" type="email" autocomplete="email" maxlength="255" value="{{ old('email') }}"></label>
                                <label>I’m interested in
                                    <select class="ignore" name="topic">
                                        <option value="">Not sure yet</option>
                                        @foreach ($categories as $category)<option @selected(old('topic') === $category->name)>{{ $category->name }}</option>@endforeach
                                    </select>
                                </label>
                                <label class="wide">Message<textarea name="message" rows="4" maxlength="3000" required placeholder="Your question, or the days and times that suit you">{{ old('message') }}</textarea></label>
                                <label class="contact-trap" aria-hidden="true">Website<input name="website" type="text" tabindex="-1" autocomplete="off"></label>
                            </div>
                            <p class="contact-hint">Add a phone number or an email, so we can answer you.</p>
                            <div class="contact-actions">
                                <button class="thm-btn" type="submit">Send message <span class="fas fa-arrow-right" aria-hidden="true"></span></button>
                                <a class="text-link" href="{{ $bookUrl }}">Or book online <span class="fas fa-arrow-right" aria-hidden="true"></span></a>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </section>

    @if ($locations->count() > 1)
        <section class="aroma-locations">
            <div class="container">
                <div class="row gutter-y-30">
                    @foreach ($locations as $location)
                        <div class="col-lg-6">
                            <a class="location-tile" href="{{ $location->book_url }}">
                                <span class="location-tile__name">{{ $location->name }}</span>
                                <span class="location-tile__where"><i class="far fa-map-marker-alt" aria-hidden="true"></i> {{ implode(', ', $location->brand['address']) ?: $location->location }}</span>
                                @foreach ($location->hours as $row)<span class="location-tile__hours">{{ $row['days'] }}: {{ $row['hours'] }}</span>@endforeach
                                <span class="location-tile__go">Book at {{ $location->name }} <span class="fas fa-arrow-right" aria-hidden="true"></span></span>
                            </a>
                        </div>
                    @endforeach
                </div>
            </div>
        </section>
    @endif

    @include('site.partials.faq')
@endsection
