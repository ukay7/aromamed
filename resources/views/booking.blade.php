<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Book at {{ $branch->name }} · Aroma Med Spa</title>
    @include('partials.branch-theme')
    <link rel="stylesheet" href="{{ asset('css/booking.css') }}">
</head>
<body class="portal">
    <a class="skip" href="#booking-content">Skip to booking</a>
    @include('partials.booking-header')

    <main class="wrap" id="booking-content">
        @if (session('success'))
            <section class="receipt">
                <span class="disc"><span class="ico check"></span></span>
                <p class="kicker plum">Appointment confirmation</p>
                <h1>Your visit is booked.</h1>

                @if ($confirmation = session('booking_confirmation'))
                    <h2>{{ $confirmation['service'] }}</h2>
                    <p>{{ \Carbon\CarbonImmutable::parse($confirmation['starts_at'], $branch->timezone)->format('l, F j · g:i A') }} ({{ $branch->timezone }})</p>
                    <p>With {{ $confirmation['practitioner'] }} at {{ $branch->name }} · {{ $branch->location }}</p>
                    @if ($confirmation['package'])
                        <p>Package requested: {{ $confirmation['package'] }}. Your clinic can arrange the package at your visit.</p>
                    @endif
                @endif

                <p>
                    Contact the clinic if you need to change your appointment.
                    @if (filled($settings['phone'] ?? null))
                        <a href="tel:{{ preg_replace('/[^0-9+]/', '', $settings['phone']) }}">{{ $settings['phone'] }}</a>
                    @endif
                </p>
                <a class="primary" href="{{ url('/book/'.$branch->slug) }}">Book another visit →</a>
            </section>
        @else
            <div class="trail">
                <a href="{{ url('/book') }}">Locations</a><span>/</span>{{ $branch->name }}
            </div>
            <nav class="journey" aria-label="Booking steps">
                <a href="{{ url('/book') }}"><b>✓</b> Location</a>
                <button type="button" data-jump="1" aria-current="step"><b>2</b> Treatment</button>
                <button type="button" data-jump="2" disabled><b>3</b> Time</button>
                <button type="button" data-jump="3" disabled><b>4</b> Your details</button>
            </nav>

            @if ($errors->any())
                <div class="alert" role="alert">
                    <strong>Please check your booking.</strong>
                    <ul>
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif
            <noscript><p class="alert">Turn on JavaScript to view appointment times and book online.</p></noscript>

            <section data-stage="1" class="stage">
                <div class="cover branch-cover">
                    <div class="cover-copy">
                        <div class="kicker"><span class="ico pin"></span> {{ $branch->location }}</div>
                        <h1>{{ $branch->name }}<br><em>treatment menu.</em></h1>
                        <p>Choose a treatment or explore a package, then find a time with your practitioner.</p>
                    </div>
                    <div class="cover-photo"></div>
                </div>

                <section class="collection">
                    <div class="section-head">
                        <h2>Explore the menu</h2>
                        <div class="switcher" role="group" aria-label="Catalogue">
                            <button type="button" data-tab="services" aria-pressed="true">Services <span>{{ $services->count() }}</span></button>
                            <button type="button" data-tab="packages" aria-pressed="false">Packages <span>{{ $packages->count() }}</span></button>
                        </div>
                    </div>

                    <div id="services-list">
                        <div class="filters" role="group" aria-label="Filter by category">
                            <button type="button" data-category="" aria-pressed="true">All treatments</button>
                            @foreach ($services->pluck('category_name')->filter()->unique() as $category)
                                <button type="button" data-category="{{ $category }}" aria-pressed="false">{{ $category }}</button>
                            @endforeach
                        </div>
                        <div class="cards">
                            @forelse ($services as $service)
                                <article class="treatment" data-group="{{ $service->category_name }}">
                                    <div class="card-photo">
                                        <img loading="lazy" src="{{ asset(\App\Services\BookingImagery::forService($service->name, $service->category_name)) }}" alt="">
                                        <span class="photo-tag"><span class="ico clock"></span>{{ $service->duration }} min</span>
                                    </div>
                                    <div class="card-content">
                                        <p class="kicker plum">{{ $service->category_name ?: 'Treatment' }}</p>
                                        <h3>{{ $service->name }}</h3>
                                        <p class="procedure">{{ \App\Services\BookingCatalogCopy::description($service->name, $service->description) }}</p>
                                        <div class="card-action">
                                            <strong>{{ $branch->currency }} {{ number_format($service->price_cents / 100, 2) }}</strong>
                                            <button class="select-btn" type="button" data-service="{{ $service->id }}" aria-label="Choose {{ $service->name }}">
                                                Choose time <span aria-hidden="true">→</span>
                                            </button>
                                        </div>
                                    </div>
                                </article>
                            @empty
                                <p class="empty">This location has no treatments available for online booking yet. <a href="{{ url('/book') }}">View other locations</a></p>
                            @endforelse
                        </div>
                    </div>

                    <div id="packages-list" hidden>
                        <div class="cards">
                            @forelse ($packages as $package)
                                @php
                                    $included = $services->firstWhere('id', $package->service_id);
                                @endphp
                                @if ($included)
                                    <article class="treatment package">
                                        <div class="card-photo">
                                            <img loading="lazy" src="{{ asset(\App\Services\BookingImagery::forService($included->name, $included->category_name)) }}" alt="">
                                            <span class="photo-tag">{{ $package->sessions }} sessions</span>
                                        </div>
                                        <div class="card-content">
                                            <p class="kicker plum">Treatment package</p>
                                            <h3>{{ $package->name }}</h3>
                                            <p class="procedure">{{ $package->sessions }} sessions of {{ $included->name }} · Valid for {{ $package->valid_days }} days.</p>
                                            <div class="card-action">
                                                <strong>{{ $branch->currency }} {{ number_format($package->price_cents / 100, 2) }}</strong>
                                                <button type="button" class="select-btn" data-service="{{ $included->id }}" data-package="{{ $package->id }}">Book a visit →</button>
                                            </div>
                                        </div>
                                    </article>
                                @endif
                            @empty
                                <p class="empty">This location has no packages available for online booking. <button type="button" class="text-btn" data-tab="services">Browse services</button></p>
                            @endforelse
                        </div>
                    </div>
                </section>
            </section>

            <div class="booking-layout" id="later-stages" hidden>
                <div>
                    <section class="stage" data-stage="2" hidden>
                        <p class="kicker plum">Appointment time</p>
                        <h1 tabindex="-1">Choose a time.</h1>
                        <label class="field">Practitioner<select id="practitioner"></select></label>

                        <div class="calendar">
                            <div class="calendar-head">
                                <div>
                                    <h3>Available times</h3>
                                    <small>{{ $branch->timezone }}</small>
                                </div>
                                <div class="week-controls">
                                    <button type="button" id="prev-week" aria-label="Previous week">←</button>
                                    <button type="button" id="next-week" aria-label="Next week">→</button>
                                </div>
                            </div>
                            <label class="date-jump">
                                Week starting
                                <input type="date" id="week-start" min="{{ now($branch->timezone)->toDateString() }}" value="{{ now($branch->timezone)->toDateString() }}">
                            </label>
                            <p id="slots-status" class="slot-status" role="status"></p>
                            <div class="table-scroll">
                                <table id="slot-table" aria-label="Available appointment start times"></table>
                            </div>
                        </div>
                        <div class="stage-actions">
                            <button class="text-btn" type="button" data-back="1">← Treatments</button>
                            <button class="primary" type="button" id="to-details" disabled>Continue to details →</button>
                        </div>
                    </section>

                    <section class="stage" data-stage="3" hidden>
                        <p class="kicker plum">Guest details</p>
                        <h1 tabindex="-1">Your details.</h1>
                        <form method="post" id="book-form" action="{{ url('/book/'.$branch->slug) }}">
                            @csrf
                            <input type="hidden" name="service_id">
                            <input type="hidden" name="staff_id">
                            <input type="hidden" name="starts_at">
                            <input type="hidden" name="package_id">

                            <div class="form-card">
                                <h3>Contact information</h3>
                                <div class="fields">
                                    <label class="field wide">
                                        Full name
                                        <input autocomplete="name" name="name" maxlength="100" value="{{ old('name') }}" required>
                                    </label>
                                    <label class="field">
                                        Email address
                                        <input type="email" autocomplete="email" name="email" maxlength="255" value="{{ old('email') }}" required>
                                    </label>
                                    <label class="field">
                                        Phone number
                                        <input type="tel" autocomplete="tel" name="phone" maxlength="40" value="{{ old('phone') }}" required>
                                    </label>
                                </div>
                            </div>

                            <fieldset id="consent" class="form-card" hidden disabled>
                                <legend>Treatment consent</legend>
                                <h3 id="consent-title"></h3>
                                <p id="consent-terms" class="terms"></p>
                                <input type="hidden" name="consent_template_id">
                                <input type="hidden" name="consent_version">
                                <label class="field">
                                    Your responses (if applicable)
                                    <textarea name="consent_responses" rows="2">{{ old('consent_responses') }}</textarea>
                                </label>
                                <label class="field">
                                    Signature — type your full name
                                    <input name="signed_name" maxlength="100" autocomplete="off" value="{{ old('signed_name') }}" required>
                                </label>
                                <label class="checkbox">
                                    <input name="consent_accepted" type="checkbox" value="1" required>
                                    I have read this form and sign it using the name above.
                                </label>
                            </fieldset>
                            <p class="notice" id="clinic-consent" hidden>Your clinic will arrange treatment consent at your visit.</p>
                            <label class="checkbox">
                                <input type="checkbox" name="acknowledged" value="1" @checked(old('acknowledged') == '1') required>
                                I agree to be contacted about this booking and will verify my details at the clinic.
                            </label>
                            <div class="stage-actions">
                                <button class="text-btn" type="button" data-back="2">← Change time</button>
                                <button type="submit" class="primary">Confirm appointment →</button>
                            </div>
                        </form>
                    </section>
                </div>

                <aside class="visit">
                    <div class="visit-photo"><img id="visit-img" alt=""></div>
                    <div class="visit-body">
                        <p class="kicker plum">Your visit</p>
                        <h2 id="visit-service"></h2>
                        <p id="visit-package" hidden></p>
                        <dl>
                            <dt>Location</dt><dd>{{ $branch->name }}</dd>
                            <dt>Duration</dt><dd id="visit-duration"></dd>
                            <dt>Practitioner</dt><dd id="visit-staff"></dd>
                            <dt>Time</dt><dd id="visit-time"></dd>
                            <dt>Service price</dt><dd id="visit-price"></dd>
                        </dl>
                        <small>No payment is collected online.</small>
                    </div>
                </aside>
            </div>

            @php
                $detailsFields = ['name', 'email', 'phone', 'acknowledged', 'consent_template_id', 'consent_version', 'signed_name', 'consent_accepted', 'consent_responses'];
                $bookingData = [
                    'services' => $services,
                    'packages' => $packages,
                    'staff' => $staff,
                    'assignments' => $assignments,
                    'currency' => $branch->currency,
                    'slotsUrl' => url('/book/'.$branch->slug.'/slots'),
                    'old' => [
                        'service' => old('service_id'),
                        'package' => old('package_id'),
                        'staff' => old('staff_id'),
                        'time' => old('starts_at'),
                        'details' => $errors->any() && array_diff($errors->keys(), $detailsFields) === [],
                    ],
                ];
            @endphp
            <script>window.aromaBooking = {{ Illuminate\Support\Js::from($bookingData) }};</script>
            <script src="{{ asset('js/customer-booking.js') }}" defer></script>
        @endif
    </main>
    <footer class="wrap footer">
        <span>Aroma Med Spa · {{ $branch->name }}</span>
        <nav>
            @foreach ($pages as $page)
                <a href="{{ url('/page/'.$branch->slug.'/'.$page->slug) }}">{{ $page->title }}</a>
            @endforeach
        </nav>
    </footer>
</body>
</html>
