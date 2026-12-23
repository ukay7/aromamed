{{-- The receipt after a visit is booked in one step: what was booked, the reference and the PDF. Needs $branch and $settings. --}}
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
                    <div><dt>Practitioner</dt><dd>{{ $confirmation['practitioner'] ?? 'Chosen when you check in' }}</dd></div>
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
                    data-details="{{ ! empty($confirmation['practitioner']) ? 'With '.$confirmation['practitioner'].' · ' : '' }}{{ ! empty($confirmation['reference']) ? 'Ref '.$confirmation['reference'] : '' }}"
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
