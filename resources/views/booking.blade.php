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
                        <div class="menu-head-actions">
                        <div class="segmented" role="group" aria-label="Catalogue">
                            <button type="button" data-tab="services" aria-pressed="true">Treatments <span>{{ $services->count() }}</span></button>
                            <button type="button" data-tab="packages" aria-pressed="false">Packages <span>{{ $packages->count() }}</span></button>
                            @if ($products->isNotEmpty())<button type="button" data-tab="products" aria-pressed="false">Products <span>{{ $products->count() }}</span></button>@endif
                            <i class="segmented-thumb" aria-hidden="true"></i>
                        </div>
                        <button type="button" class="gift-open" data-gift-open title="Give a gift card">@include('partials.booking-icon', ['name' => 'gift']) <span>Gift card</span></button>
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
                                        <img loading="lazy" src="{{ $service->image }}" alt="">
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
                                            <span class="foot-actions">
                                                <button class="btn btn-brand btn-sm select-btn" type="button" data-service="{{ $service->id }}" aria-label="Choose {{ $service->name }}">
                                                    Book @include('partials.booking-icon', ['name' => 'arrow-right'])
                                                </button>
                                            </span>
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
                                            <img loading="lazy" src="{{ $included->image }}" alt="">
                                            <span class="tag">@include('partials.booking-icon', ['name' => 'layers']) {{ $package->sessions }} sessions</span>
                                            @if ($package->sessions > 0)
                                                <span class="tag tag-right tag-gold">{{ $branch->currency }} {{ number_format($package->price_cents / 100 / $package->sessions, 2) }} / visit</span>
                                            @endif
                                        </div>
                                        <div class="treatment-body">
                                            <p class="kicker">Treatment package</p>
                                            <h3>{{ $package->name }}</h3>
                                            <p class="procedure">{{ $package->description ?: $package->sessions.' sessions of '.$included->name.'.' }} Valid for {{ $package->valid_days }} days.</p>
                                            <div class="treatment-foot">
                                                <div class="price"><small>{{ $branch->currency }}</small> {{ number_format($package->price_cents / 100, 2) }}</div>
                                                <form method="post" action="{{ url('/book/'.$branch->slug.'/cart') }}" data-add-cart>@csrf<input type="hidden" name="type" value="package"><input type="hidden" name="id" value="{{ $package->id }}"><button class="btn btn-brand btn-sm">@include('partials.booking-icon', ['name' => 'bag']) Add to cart</button></form>
                                            </div>
                                        </div>
                                    </article>
                                @endif
                            @empty
                                <p class="empty">This location has no packages available online. <button type="button" class="link-btn" data-tab="services">Browse treatments</button></p>
                            @endforelse
                        </div>
                        <p class="package-how">Buy a package, then book each session from your account. Sessions are counted as you use them (1 of {{ $packages->max('sessions') ?: 3 }}, 2 of {{ $packages->max('sessions') ?: 3 }} …).</p>
                    </div>

                    @if ($products->isNotEmpty())
                        <div id="products-list" hidden>
                            <div class="cards">
                                @foreach ($products as $product)
                                    <article class="treatment product">
                                        <div class="treatment-media"><img loading="lazy" src="{{ \App\Services\BookingImagery::url($product->image_path ?: \App\Services\BookingImagery::PRODUCTS) }}" alt="">@if ($product->stock <= 3)<span class="tag tag-right tag-gold">Only {{ $product->stock }} left</span>@endif</div>
                                        <div class="treatment-body">
                                            <p class="kicker">Skin care</p>
                                            <h3>{{ $product->name }}</h3>
                                            @if ($product->description)<p class="procedure">{{ $product->description }}</p>@endif
                                            <div class="treatment-foot">
                                                <div class="price"><small>{{ $branch->currency }}</small> {{ number_format($product->price_cents / 100, 2) }}</div>
                                                <form method="post" action="{{ url('/book/'.$branch->slug.'/cart') }}" data-add-cart>@csrf<input type="hidden" name="type" value="product"><input type="hidden" name="id" value="{{ $product->id }}"><button class="btn btn-brand btn-sm">@include('partials.booking-icon', ['name' => 'bag']) Add to cart</button></form>
                                            </div>
                                        </div>
                                    </article>
                                @endforeach
                            </div>
                        </div>
                    @endif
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
                            <div class="added-panel panel" id="added-panel" hidden tabindex="-1">
                                <span class="added-check">@include('partials.booking-icon', ['name' => 'check', 'stroke' => 2.4])</span>
                                <div>
                                    <p class="eyebrow">Added to your cart</p>
                                    <h2 id="added-name"></h2>
                                    <p id="added-detail"></p>
                                </div>
                                <div class="added-actions">
                                    <button type="button" class="btn btn-ghost" id="book-another">@include('partials.booking-icon', ['name' => 'plus']) Book another treatment</button>
                                    <a class="btn btn-brand" href="{{ url('/book/'.$branch->slug.'/cart') }}">Go to cart and check out @include('partials.booking-icon', ['name' => 'arrow-right'])</a>
                                </div>
                            </div>
                            <form method="post" id="book-form" action="{{ url('/book/'.$branch->slug.'/cart') }}">
                                @csrf
                                <input type="hidden" name="type" value="service">
                                <input type="hidden" name="service_id">
                                <input type="hidden" name="staff_id">
                                <input type="hidden" name="starts_at">
                                <input type="hidden" name="package_id">
                                <div class="note" role="alert" id="book-errors" hidden></div>

                                <div class="panel">
                                    <div class="panel-head"><h2>Who is this visit for?</h2><span class="panel-hint">You can book for others too</span></div>
                                    <div class="who" role="radiogroup" aria-label="Who is this visit for">
                                        <label class="who-option">
                                            <input type="radio" name="for" value="me" @checked(old('for', 'me') === 'me')>
                                            <span>@include('partials.booking-icon', ['name' => 'user'])<strong>Me</strong><small>{{ $account ? $account->name : 'My own visit' }}</small></span>
                                        </label>
                                        <label class="who-option">
                                            <input type="radio" name="for" value="other" @checked(old('for') === 'other')>
                                            <span>@include('partials.booking-icon', ['name' => 'plus'])<strong>Someone else</strong><small>Family or a friend</small></span>
                                        </label>
                                    </div>
                                    @if ($account)
                                        <p class="who-me" data-who="me">Booking as <strong>{{ $account->name }}</strong> · {{ $account->email }}@if ($account->phone) · {{ $account->phone }}@endif</p>
                                    @endif
                                    <div class="people-chips" data-who="other" data-chips hidden>
                                        <span>Booked for before:</span>
                                        @foreach ($people['others'] as $person)
                                            <button type="button" data-person="{{ json_encode($person) }}">{{ $person['name'] }}</button>
                                        @endforeach
                                    </div>
                                    <div class="fields fields-contact" id="contact-fields">
                                        <label class="field">
                                            <span data-label-me="Full name" data-label-other="Their full name">Full name</span>
                                            <input autocomplete="name" name="name" maxlength="100" value="{{ old('name', $people['me']['name'] ?? '') }}" placeholder="First and last name" required>
                                        </label>
                                        <label class="field">
                                            <span data-label-me="Email address" data-label-other="Their email (optional)">Email address</span>
                                            <input type="email" autocomplete="email" name="email" maxlength="255" value="{{ old('email', $people['me']['email'] ?? '') }}" placeholder="you@example.com" required>
                                        </label>
                                        <label class="field">
                                            <span data-label-me="Phone number" data-label-other="Their phone">Phone number</span>
                                            <input type="tel" autocomplete="tel" name="phone" maxlength="40" value="{{ old('phone', $people['me']['phone'] ?? '') }}" placeholder="Best number to reach you" required>
                                        </label>
                                    </div>
                                    @unless ($account)
                                        <p class="panel-hint who-hint" data-who="me">Your account will use this email when you check out. Already have one? You can sign in at checkout.</p>
                                    @endunless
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
                                            <span>Your full name</span>
                                            <input name="signed_name" maxlength="100" autocomplete="off" value="{{ old('signed_name') }}" required>
                                        </label>
                                        <div class="field wide">
                                            <span>Your signature</span>
                                            <signature-pad name="signature" signer="signed_name" value="{{ old('signature') }}"></signature-pad>
                                        </div>
                                    </div>
                                    <label class="check">
                                        <input name="consent_accepted" type="checkbox" value="1" required>
                                        <span class="check-box">@include('partials.booking-icon', ['name' => 'check', 'stroke' => 2.4])</span>
                                        <span>I have read this form, and the signature above is mine.</span>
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
                                    <button type="submit" class="btn btn-brand btn-lg">@include('partials.booking-icon', ['name' => 'bag']) Add to cart</button>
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
                                <button class="btn btn-brand btn-lg" type="submit" form="book-form" id="aside-submit">@include('partials.booking-icon', ['name' => 'bag']) Add to cart</button>
                            </div>
                            <p class="visit-note">@include('partials.booking-icon', ['name' => 'wallet']) No payment online. Your time is booked when you check out.</p>
                        </div>
                    </aside>
                </div>
            </div>

            <div class="mobile-bar" id="mobile-bar" hidden>
                <div><small id="mobile-service"></small><strong id="mobile-time">Choose a time</strong></div>
                <button type="button" class="btn btn-brand" id="mobile-continue" disabled>Continue</button>
            </div>

            @php
                $detailsFields = ['name', 'email', 'phone', 'for', 'acknowledged', 'consent_template_id', 'consent_version', 'signed_name', 'signature', 'consent_accepted', 'consent_responses'];
                $bookingData = [
                    'services' => $services,
                    'packages' => $packages,
                    'staff' => $staff,
                    'assignments' => $assignments,
                    'currency' => $branch->currency,
                    'slotsUrl' => url('/book/'.$branch->slug.'/slots'),
                    'phone' => filled($settings['phone'] ?? null) ? $settings['phone'] : null,
                    'noticeHours' => (int) ($settings['booking_notice_hours'] ?? 0),
                    'signedIn' => (bool) $account,
                    'me' => $people['me'],
                    'old' => [
                        'service' => old('service_id'),
                        'consent' => old('consent_template_id').':'.old('consent_version'),
                        'package' => old('package_id'),
                        'staff' => old('staff_id'),
                        'time' => old('starts_at'),
                        'details' => $errors->any() && array_diff($errors->keys(), $detailsFields) === [],
                    ],
                ];
            @endphp
            <script>window.aromaBooking = {{ Illuminate\Support\Js::from($bookingData) }};</script>
            <script src="{{ asset('js/signature-pad.js') }}?v={{ filemtime(public_path('js/signature-pad.js')) }}" defer></script>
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
    @include('shop.gift-dialog', ['ajax' => true, 'giftPackages' => $packages, 'money' => fn (int $cents): string => \App\Services\BookingDocuments::money($cents, $branch->currency)])
</body>
</html>
