<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Book at {{ $branch->name }} · Aroma Med Spa</title>
    <meta name="description" content="Explore the treatment menu at Aroma Med Spa {{ $branch->name }} and reserve a time with your practitioner.">
    @include('partials.branch-theme')
    @include('partials.booking-assets')
</head>
<body class="portal">
    <a class="skip" href="#booking-content">Skip to booking</a>
    @include('partials.booking-header')

    <main id="booking-content">
        @if (session('success'))
            @php
                $confirmation = session('booking_confirmation');
                $visitStart = $confirmation ? \Carbon\CarbonImmutable::parse($confirmation['starts_at'], $branch->timezone) : null;
                $visitEnd = $visitStart?->addMinutes((int) ($confirmation['duration'] ?? 60));
            @endphp
            <section class="wrap receipt-wrap">
                <div class="receipt" data-rise>
                    <div class="receipt-seal" aria-hidden="true">
                        <svg viewBox="0 0 64 64"><circle class="seal-ring" cx="32" cy="32" r="29"/><path class="seal-check" d="m20 33 8 8 16-17"/></svg>
                        <span class="burst"></span>
                    </div>
                    <p class="eyebrow">Appointment confirmed</p>
                    <h1 class="display">You’re booked. <em>We can’t wait to see you.</em></h1>

                    @if ($confirmation && ! empty($confirmation['reference']))
                        <div class="receipt-ref" data-copy="{{ $confirmation['reference'] }}">
                            <span>Booking reference</span>
                            <strong>{{ $confirmation['reference'] }}</strong>
                            <button type="button" class="receipt-copy" data-copy-btn aria-label="Copy booking reference">Copy</button>
                        </div>
                    @endif

                    @if ($confirmation)
                        <div class="receipt-card">
                            <div class="receipt-when">
                                <span class="receipt-day">{{ $visitStart->format('D') }}</span>
                                <span class="receipt-date">{{ $visitStart->format('j') }}</span>
                                <span class="receipt-month">{{ $visitStart->format('M Y') }}</span>
                            </div>
                            <dl class="receipt-list">
                                <div><dt>Treatment</dt><dd>{{ $confirmation['service'] }}</dd></div>
                                <div><dt>Time</dt><dd>{{ $visitStart->format('l, F j · g:i A') }}</dd></div>
                                <div><dt>Practitioner</dt><dd>{{ $confirmation['practitioner'] }}</dd></div>
                                <div><dt>Location</dt><dd>{{ $branch->name }} · {{ $branch->location }}</dd></div>
                                @if (isset($confirmation['price_cents']))
                                    <div><dt>Estimated total</dt><dd>{{ \App\Services\BookingDocuments::money($confirmation['price_cents'], $settings['currency'] ?? $branch->currency) }} <small class="receipt-small">· pay at the clinic, taxes added at checkout</small></dd></div>
                                @endif
                                @if ($confirmation['package'])
                                    <div><dt>Package interest</dt><dd>{{ $confirmation['package'] }} · arranged with the clinic at your visit</dd></div>
                                @endif
                            </dl>
                        </div>
                    @endif

                    <p class="receipt-note">
                        Times are shown in {{ $branch->timezone }}. To change your appointment, please contact the clinic
                        @if (filled($settings['phone'] ?? null))
                            at <a href="tel:{{ preg_replace('/[^0-9+]/', '', $settings['phone']) }}">{{ $settings['phone'] }}</a>.
                        @else
                            directly.
                        @endif
                    </p>
                    <div class="receipt-actions">
                        @if ($confirmation)
                            <button type="button" class="btn btn-ghost" data-ics
                                data-title="{{ $confirmation['service'] }} · Aroma Med Spa"
                                data-location="Aroma Med Spa {{ $branch->name }}, {{ $branch->location }}"
                                data-details="With {{ $confirmation['practitioner'] }}{{ ! empty($confirmation['reference']) ? ' · Ref '.$confirmation['reference'] : '' }}"
                                data-start="{{ $visitStart->utc()->format('Ymd\THis\Z') }}"
                                data-end="{{ $visitEnd->utc()->format('Ymd\THis\Z') }}">
                                @include('partials.booking-icon', ['name' => 'calendar']) Add to calendar
                            </button>
                        @endif
                        @if (! empty($confirmation['pdf_url']))
                            <a class="btn btn-ghost" href="{{ $confirmation['pdf_url'] }}" target="_blank" rel="noopener">
                                @include('partials.booking-icon', ['name' => 'arrow-down']) Download PDF
                            </a>
                        @endif
                        <a class="btn btn-brand" href="{{ url('/book/'.$branch->slug) }}">Book another visit @include('partials.booking-icon', ['name' => 'arrow-right'])</a>
                    </div>
                </div>
            </section>
            <script>
                document.querySelector('[data-copy-btn]')?.addEventListener('click', event => {
                    const button = event.currentTarget;
                    navigator.clipboard?.writeText(button.closest('[data-copy]').dataset.copy).then(() => {
                        button.textContent = 'Copied';
                        setTimeout(() => { button.textContent = 'Copy'; }, 1800);
                    });
                });
                document.querySelector('[data-ics]')?.addEventListener('click', event => {
                    const d = event.currentTarget.dataset;
                    const clean = value => value.replace(/[\\;,]/g, match => '\\' + match).replace(/\n/g, '\\n');
                    const ics = ['BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//Aroma Med Spa//Booking//EN', 'BEGIN:VEVENT',
                        'UID:' + d.start + '-' + Math.random().toString(36).slice(2) + '@aroma', 'DTSTAMP:' + new Date().toISOString().replace(/[-:]/g, '').slice(0, 15) + 'Z',
                        'DTSTART:' + d.start, 'DTEND:' + d.end, 'SUMMARY:' + clean(d.title), 'LOCATION:' + clean(d.location), 'DESCRIPTION:' + clean(d.details),
                        'END:VEVENT', 'END:VCALENDAR'].join('\r\n');
                    const link = Object.assign(document.createElement('a'), {href: URL.createObjectURL(new Blob([ics], {type: 'text/calendar'})), download: 'aroma-appointment.ics'});
                    link.click();
                    setTimeout(() => URL.revokeObjectURL(link.href), 1000);
                });
            </script>
        @else
            @php
                $categories = $services->pluck('category_name')->filter()->unique()->values();
                $practitionerCount = $staff->filter(fn ($member): bool => $assignments->contains('staff_id', $member->id))->count();
            @endphp

            <section class="branch-band" id="branch-band">
                <div class="wrap branch-band-inner">
                    <div class="branch-band-media" data-rise><img src="{{ asset('images/booking/hero.webp') }}" alt=""></div>
                    <div class="branch-band-copy" data-rise style="--d:1">
                        <nav class="trail" aria-label="Breadcrumb">
                            <a href="{{ url('/book') }}">Locations</a>
                            <span aria-hidden="true">/</span>
                            <span aria-current="page">{{ $branch->name }}</span>
                        </nav>
                        <h1 class="display">{{ $branch->name }} <em>treatment menu</em></h1>
                        <p class="branch-band-meta">
                            <span>@include('partials.booking-icon', ['name' => 'pin']) {{ $branch->location }}</span>
                            <span class="live"><span class="pulse-dot" aria-hidden="true"></span> Live availability</span>
                        </p>
                    </div>
                    <dl class="stats" data-rise style="--d:2">
                        <div><dt>Treatments</dt><dd>{{ $services->count() }}</dd></div>
                        <div><dt>Practitioners</dt><dd>{{ $practitionerCount }}</dd></div>
                        <div><dt>Packages</dt><dd>{{ $packages->count() }}</dd></div>
                    </dl>
                </div>
            </section>

            <div class="journey-bar">
                <nav class="wrap journey" aria-label="Booking steps">
                    <a class="journey-step is-done" href="{{ url('/book') }}"><b>@include('partials.booking-icon', ['name' => 'check', 'stroke' => 2.2])</b><span>Location</span></a>
                    <button class="journey-step" type="button" data-jump="1" aria-current="step"><b>2</b><span>Treatment</span></button>
                    <button class="journey-step" type="button" data-jump="2" disabled><b>3</b><span>Time</span></button>
                    <button class="journey-step" type="button" data-jump="3" disabled><b>4</b><span>Details</span></button>
                    <span class="journey-progress" aria-hidden="true"><i></i></span>
                </nav>
            </div>

            <div class="wrap">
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
                    <div class="menu-head">
                        <div>
                            <p class="eyebrow">Step 2 of 4</p>
                            <h2 class="display display-sm">Choose your <em>treatment</em></h2>
                        </div>
                        <div class="segmented" role="group" aria-label="Catalogue">
                            <button type="button" data-tab="services" aria-pressed="true">Treatments <span>{{ $services->count() }}</span></button>
                            <button type="button" data-tab="packages" aria-pressed="false">Packages <span>{{ $packages->count() }}</span></button>
                            <i class="segmented-thumb" aria-hidden="true"></i>
                        </div>
                    </div>

                    <div id="services-list">
                        <div class="menu-tools">
                            <div class="chips" role="group" aria-label="Filter by category">
                                <button type="button" class="chip" data-category="" aria-pressed="true">All</button>
                                @foreach ($categories as $category)
                                    <button type="button" class="chip" data-category="{{ $category }}" aria-pressed="false">{{ $category }}</button>
                                @endforeach
                            </div>
                            <label class="search">
                                @include('partials.booking-icon', ['name' => 'search'])
                                <span class="sr-only">Search treatments</span>
                                <input type="search" id="menu-search" placeholder="Search treatments" autocomplete="off">
                            </label>
                        </div>

                        @php
                            $dealsByService = $packages->groupBy('service_id')->map(fn ($group) => $group->sortByDesc('sessions')->first());
                        @endphp
                        <div class="cards">
                            @forelse ($services as $service)
                                <article class="treatment" data-group="{{ $service->category_name }}" data-name="{{ Str::lower($service->name.' '.$service->category_name) }}">
                                    <div class="treatment-media">
                                        <img loading="lazy" src="{{ asset(\App\Services\BookingImagery::forService($service->name, $service->category_name)) }}" alt="">
                                        <span class="tag">@include('partials.booking-icon', ['name' => 'clock']) {{ $service->duration }} min</span>
                                        @if ($service->consent_form)
                                            <span class="tag tag-right">@include('partials.booking-icon', ['name' => 'shield']) Online consent</span>
                                        @endif
                                    </div>
                                    <div class="treatment-body">
                                        <p class="kicker">{{ $service->category_name ?: 'Treatment' }}</p>
                                        <h3>{{ $service->name }}</h3>
                                        <p class="procedure">{{ \App\Services\BookingCatalogCopy::description($service->name, $service->description) }}</p>
                                        @php
                                            $deal = $dealsByService->get($service->id);
                                            $saving = $deal ? $deal->sessions * $service->price_cents - $deal->price_cents : 0;
                                        @endphp
                                        @if ($deal)
                                            <button type="button" class="deal" data-service="{{ $service->id }}" data-package="{{ $deal->id }}" aria-label="Book with the {{ $deal->sessions }} session package">
                                                <span class="deal-sessions">{{ $deal->sessions }}<small>sessions</small></span>
                                                <span class="deal-text"><strong>{{ $branch->currency }} {{ number_format($deal->price_cents / 100, 0) }}</strong>
                                                    <small>{{ $branch->currency }} {{ number_format($deal->price_cents / $deal->sessions / 100, 0) }} per visit</small></span>
                                                @if ($saving > 0)
                                                    <span class="deal-save">Save {{ number_format($saving / 100, 0) }}</span>
                                                @endif
                                            </button>
                                        @endif
                                        <div class="treatment-foot">
                                            <div class="price"><small>{{ $branch->currency }}</small> {{ number_format($service->price_cents / 100, 2) }}<span class="price-per">per session</span></div>
                                            <button class="btn btn-brand btn-sm select-btn" type="button" data-service="{{ $service->id }}" aria-label="Choose {{ $service->name }}">
                                                Book @include('partials.booking-icon', ['name' => 'arrow-right'])
                                            </button>
                                        </div>
                                    </div>
                                </article>
                            @empty
                                <p class="empty">This location has no treatments available for online booking yet. <a href="{{ url('/book') }}">View other locations</a></p>
                            @endforelse
                        </div>
                        <p class="empty" id="menu-empty" hidden>No treatments match your search. <button type="button" class="link-btn" id="menu-reset">Show all treatments</button></p>
                    </div>

                    <div id="packages-list" hidden>
                        <div class="cards">
                            @forelse ($packages as $package)
                                @php
                                    $included = $services->firstWhere('id', $package->service_id);
                                @endphp
                                @if ($included)
                                    <article class="treatment package">
                                        <div class="treatment-media">
                                            <img loading="lazy" src="{{ asset(\App\Services\BookingImagery::forService($included->name, $included->category_name)) }}" alt="">
                                            <span class="tag">@include('partials.booking-icon', ['name' => 'layers']) {{ $package->sessions }} sessions</span>
                                            @if ($package->sessions > 0)
                                                <span class="tag tag-right tag-gold">{{ $branch->currency }} {{ number_format($package->price_cents / 100 / $package->sessions, 2) }} / visit</span>
                                            @endif
                                        </div>
                                        <div class="treatment-body">
                                            <p class="kicker">Treatment package</p>
                                            <h3>{{ $package->name }}</h3>
                                            <p class="procedure">{{ $package->sessions }} sessions of {{ $included->name }}, valid for {{ $package->valid_days }} days. Book your first visit now and arrange the package with the clinic.</p>
                                            <div class="treatment-foot">
                                                <div class="price"><small>{{ $branch->currency }}</small> {{ number_format($package->price_cents / 100, 2) }}</div>
                                                <button type="button" class="btn btn-brand btn-sm select-btn" data-service="{{ $included->id }}" data-package="{{ $package->id }}" aria-label="Book a visit with {{ $package->name }}">
                                                    Book a visit @include('partials.booking-icon', ['name' => 'arrow-right'])
                                                </button>
                                            </div>
                                        </div>
                                    </article>
                                @endif
                            @empty
                                <p class="empty">This location has no packages available online. <button type="button" class="link-btn" data-tab="services">Browse treatments</button></p>
                            @endforelse
                        </div>
                    </div>
                </section>

                <div class="booking-layout" id="later-stages" hidden>
                    <div class="booking-main">
                        <section class="stage" data-stage="2" hidden>
                            <div class="stage-top">
                                <button class="icon-btn" type="button" data-back="1" aria-label="Back to treatments">@include('partials.booking-icon', ['name' => 'arrow-left'])</button>
                                <div>
                                    <p class="eyebrow">Step 3 of 4</p>
                                    <h1 class="display display-sm" tabindex="-1">When would you like <em>to visit?</em></h1>
                                </div>
                            </div>

                            <div class="panel calendar">
                                <div class="cal-head">
                                    <div class="cal-staff">
                                        <span class="cal-label">Practitioner <span id="practitioner-hint"></span></span>
                                        <div class="practitioners" id="practitioners" role="radiogroup" aria-label="Practitioner"></div>
                                    </div>
                                    <div class="cal-nav">
                                        <h2 id="month-label">Available times</h2>
                                        <div class="week-controls">
                                            <label class="date-jump" title="Jump to a date">
                                                @include('partials.booking-icon', ['name' => 'calendar'])
                                                <span class="sr-only">Week starting</span>
                                                <input type="date" id="week-start" min="{{ now($branch->timezone)->toDateString() }}" value="{{ now($branch->timezone)->toDateString() }}">
                                            </label>
                                            <button type="button" class="icon-btn" id="prev-week" aria-label="Previous week">@include('partials.booking-icon', ['name' => 'arrow-left'])</button>
                                            <button type="button" class="icon-btn" id="next-week" aria-label="Next week">@include('partials.booking-icon', ['name' => 'arrow-right'])</button>
                                        </div>
                                    </div>
                                </div>
                                <div class="day-strip" id="day-strip" role="tablist" aria-label="Choose a day"></div>
                                <div class="cal-status">
                                    <p id="slots-status" class="slot-status" role="status"></p>
                                    <span class="panel-hint">@include('partials.booking-icon', ['name' => 'pin']) Times in {{ $branch->timezone }}</span>
                                </div>
                                <div class="slot-groups" id="slot-groups"></div>
                            </div>
                        </section>

                        <section class="stage" data-stage="3" hidden>
                            <div class="stage-top">
                                <button class="icon-btn" type="button" data-back="2" aria-label="Back to times">@include('partials.booking-icon', ['name' => 'arrow-left'])</button>
                                <div>
                                    <p class="eyebrow">Step 4 of 4</p>
                                    <h1 class="display display-sm" tabindex="-1">Almost there. <em>Your details.</em></h1>
                                </div>
                            </div>
                            <form method="post" id="book-form" action="{{ url('/book/'.$branch->slug) }}">
                                @csrf
                                <input type="hidden" name="service_id">
                                <input type="hidden" name="staff_id">
                                <input type="hidden" name="starts_at">
                                <input type="hidden" name="package_id">

                                <div class="panel">
                                    <div class="panel-head"><h2>Contact information</h2><span class="panel-hint">Used only for this booking</span></div>
                                    <div class="fields fields-contact">
                                        <label class="field">
                                            <span>Full name</span>
                                            <input autocomplete="name" name="name" maxlength="100" value="{{ old('name') }}" placeholder="First and last name" required>
                                        </label>
                                        <label class="field">
                                            <span>Email address</span>
                                            <input type="email" autocomplete="email" name="email" maxlength="255" value="{{ old('email') }}" placeholder="you@example.com" required>
                                        </label>
                                        <label class="field">
                                            <span>Phone number</span>
                                            <input type="tel" autocomplete="tel" name="phone" maxlength="40" value="{{ old('phone') }}" placeholder="Best number to reach you" required>
                                        </label>
                                    </div>
                                </div>

                                <fieldset id="consent" class="panel consent" hidden disabled>
                                    <legend class="sr-only">Treatment consent</legend>
                                    <div class="panel-head">
                                        <h2>@include('partials.booking-icon', ['name' => 'shield']) <span id="consent-title"></span></h2>
                                        <span class="panel-hint">Treatment consent</span>
                                    </div>
                                    <div id="consent-terms" class="terms" tabindex="0"></div>
                                    <input type="hidden" name="consent_template_id">
                                    <input type="hidden" name="consent_version">
                                    <div class="fields">
                                        <label class="field wide">
                                            <span>Your responses <small>(if applicable)</small></span>
                                            <textarea name="consent_responses" rows="3">{{ old('consent_responses') }}</textarea>
                                        </label>
                                        <label class="field wide">
                                            <span>Signature: type your full name</span>
                                            <input class="signature" name="signed_name" maxlength="100" autocomplete="off" value="{{ old('signed_name') }}" required>
                                        </label>
                                    </div>
                                    <label class="check">
                                        <input name="consent_accepted" type="checkbox" value="1" required>
                                        <span class="check-box">@include('partials.booking-icon', ['name' => 'check', 'stroke' => 2.4])</span>
                                        <span>I have read this form and sign it using the name above.</span>
                                    </label>
                                </fieldset>
                                <p class="notice" id="clinic-consent" hidden>@include('partials.booking-icon', ['name' => 'shield']) Your clinic will take you through treatment consent at your visit.</p>

                                <label class="check">
                                    <input type="checkbox" name="acknowledged" value="1" @checked(old('acknowledged') == '1') required>
                                    <span class="check-box">@include('partials.booking-icon', ['name' => 'check', 'stroke' => 2.4])</span>
                                    <span>I agree to be contacted about this booking and will verify my details at the clinic.</span>
                                </label>
                                <div class="stage-actions form-actions">
                                    <button class="link-btn" type="button" data-back="2">@include('partials.booking-icon', ['name' => 'arrow-left']) Change time</button>
                                    <button type="submit" class="btn btn-brand btn-lg">Confirm appointment @include('partials.booking-icon', ['name' => 'check'])</button>
                                </div>
                            </form>
                        </section>
                    </div>

                    <aside class="visit" aria-label="Your visit">
                        <div class="visit-media"><img id="visit-img" alt=""><span class="visit-badge">Your visit</span></div>
                        <div class="visit-body">
                            <h2 id="visit-service"></h2>
                            <p id="visit-package" class="visit-package" hidden></p>
                            <ul class="visit-list">
                                <li>@include('partials.booking-icon', ['name' => 'pin'])<div><small>Location</small><span>{{ $branch->name }}</span></div></li>
                                <li>@include('partials.booking-icon', ['name' => 'user'])<div><small>Practitioner</small><span id="visit-staff"></span></div></li>
                                <li>@include('partials.booking-icon', ['name' => 'calendar'])<div><small>Date &amp; time</small><span id="visit-time"></span></div></li>
                                <li>@include('partials.booking-icon', ['name' => 'clock'])<div><small>Duration</small><span id="visit-duration"></span></div></li>
                            </ul>
                            <div class="visit-total"><span>Service price</span><strong id="visit-price"></strong></div>
                            <div class="visit-cta">
                                <button class="btn btn-brand btn-lg" type="button" id="to-details" disabled>Continue to details @include('partials.booking-icon', ['name' => 'arrow-right'])</button>
                                <button class="btn btn-brand btn-lg" type="submit" form="book-form" id="aside-submit">Confirm appointment @include('partials.booking-icon', ['name' => 'check'])</button>
                            </div>
                            <p class="visit-note">@include('partials.booking-icon', ['name' => 'wallet']) No payment is collected online.</p>
                        </div>
                    </aside>
                </div>
            </div>

            <div class="mobile-bar" id="mobile-bar" hidden>
                <div><small id="mobile-service"></small><strong id="mobile-time">Choose a time</strong></div>
                <button type="button" class="btn btn-brand" id="mobile-continue" disabled>Continue</button>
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
            <script src="{{ asset('js/customer-booking.js') }}?v={{ filemtime(public_path('js/customer-booking.js')) }}" defer></script>
        @endif
    </main>

    <footer class="footer">
        <div class="wrap footer-inner">
            <span class="footer-brand">aroma <small>Med Spa · {{ $branch->name }}</small></span>
            <nav aria-label="Branch information">
                @foreach ($pages as $page)
                    <a href="{{ url('/page/'.$branch->slug.'/'.$page->slug) }}">{{ $page->title }}</a>
                @endforeach
            </nav>
        </div>
    </footer>
</body>
</html>
