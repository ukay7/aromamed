@extends('account.layout')
@section('title', 'My visits')
@section('content')
@php
    $now = now()->toDateTimeString();
    $upcoming = $visits->filter(fn ($v) => $v->starts_at >= $now && in_array($v->status, ['confirmed', 'checked_in'], true))->sortBy('starts_at');
    $past = $visits->reject(fn ($v) => $upcoming->contains('id', $v->id));
    $pill = fn ($status) => ['confirmed' => 'is-ok', 'completed' => 'is-ok', 'cancelled' => 'is-off', 'no_show' => 'is-off'][$status] ?? '';
@endphp
<div class="acct-head"><div><p class="eyebrow">My account</p><h1 class="display display-sm">My <em>visits</em></h1></div>
    <nav class="seg" aria-label="View"><a href="{{ url('/account/bookings'.($who !== 'all' ? '?who='.$who : '')) }}" @if ($view === 'list') aria-current="page" @endif>List</a><a href="{{ url('/account/bookings?view=calendar&month='.$month->format('Y-m').($who !== 'all' ? '&who='.$who : '')) }}" @if ($view === 'calendar') aria-current="page" @endif>Calendar</a></nav></div>

@php
    $whoLink = fn (string $to): string => url('/account/bookings?'.http_build_query(array_filter(['who' => $to === 'all' ? null : $to, 'view' => $view === 'calendar' ? 'calendar' : null, 'month' => $view === 'calendar' ? $month->format('Y-m') : null])));
@endphp
<nav class="who-tabs" aria-label="Whose visits">
    <a href="{{ $whoLink('all') }}" @if ($who === 'all') aria-current="page" @endif>All <b>{{ $counts['own'] + $counts['others'] }}</b></a>
    <a href="{{ $whoLink('mine') }}" @if ($who === 'mine') aria-current="page" @endif title="Visits for you">My visits <b>{{ $counts['own'] }}</b></a>
    <a href="{{ $whoLink('others') }}" @if ($who === 'others') aria-current="page" @endif title="Visits you booked for family or friends">Booked for others <b>{{ $counts['others'] }}</b></a>
</nav>

@if ($view === 'calendar')
    @php
        $start = $month->startOfWeek(\Carbon\CarbonInterface::SUNDAY);
        $end = $month->endOfMonth()->endOfWeek(\Carbon\CarbonInterface::SATURDAY);
        $byDay = $visits->where('status', '!=', 'cancelled')->groupBy(fn ($v) => substr($v->starts_at, 0, 10));
    @endphp
    <div class="acct-head" style="margin-bottom:14px"><div class="month-nav">
        <a class="mast-icon" href="{{ url('/account/bookings?view=calendar&month='.$month->subMonth()->format('Y-m')) }}" aria-label="Previous month">@include('partials.booking-icon', ['name' => 'arrow-left'])</a>
        <h2>{{ $month->format('F Y') }}</h2>
        <a class="mast-icon" href="{{ url('/account/bookings?view=calendar&month='.$month->addMonth()->format('Y-m')) }}" aria-label="Next month">@include('partials.booking-icon', ['name' => 'arrow-right'])</a>
    </div></div>
    <div class="month">
        @foreach (['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'] as $name)<span>{{ $name }}</span>@endforeach
        @for ($day = $start; $day <= $end; $day = $day->addDay())
            <div class="{{ $day->month !== $month->month ? 'is-out' : '' }} {{ $day->isToday() ? 'is-today' : '' }}"><b>{{ $day->day }}</b>
                @foreach ($byDay->get($day->toDateString(), collect()) as $visit)<a href="#visit-{{ $visit->id }}" class="{{ $visit->starts_at < $now ? 'is-past' : '' }}" title="{{ $visit->service }}">{{ \Carbon\CarbonImmutable::parse($visit->starts_at)->format('g:i') }} {{ $visit->service }}</a>@endforeach
            </div>
        @endfor
    </div>
@endif

<section class="box" style="margin-top:18px"><h2>Coming up</h2>
    @if ($upcoming->isEmpty())<p class="box-muted">No upcoming visits.</p>@endif
    <ul class="list">
        @foreach ($upcoming as $visit)
            @php($canCancel = $visit->status === 'confirmed' && \Carbon\CarbonImmutable::parse($visit->starts_at)->gte(now()->addHours($cancelHours)))
            <li id="visit-{{ $visit->id }}"><span class="date-badge"><small>{{ \Carbon\CarbonImmutable::parse($visit->starts_at)->format('M') }}</small><b>{{ \Carbon\CarbonImmutable::parse($visit->starts_at)->format('j') }}</b></span>
                <span class="grow"><strong>{{ $visit->service }}</strong><small>{{ \Carbon\CarbonImmutable::parse($visit->starts_at)->format('l g:i A') }}{{ $visit->practitioner ? ' · '.$visit->practitioner : '' }} · {{ $visit->branch }} · {{ $visit->reference }}{{ $visit->session ? ' · Session '.$visit->session['number'].' of '.$visit->session['total'] : '' }}</small>@if ($visit->for)<span class="cart-for">For {{ $visit->for }}</span>@elseif ($visit->booked_by)<span class="cart-for">Booked by {{ $visit->booked_by }}</span>@endif</span>
                <a class="btn btn-ghost btn-sm" href="{{ url('/account/bookings/'.$visit->id.'/pdf') }}" target="_blank" rel="noopener">PDF</a>
                @if ($canCancel)
                    <form method="post" action="{{ url('/account/bookings/'.$visit->id.'/cancel') }}" class="inline-form" onsubmit="return confirm('Cancel this visit? The time will be given to someone else.')">@csrf<button class="btn btn-ghost btn-sm">Cancel</button></form>
                @else
                    <small class="box-muted" title="Online cancelling closes {{ $cancelHours }} hours before">Call to change</small>
                @endif
            </li>
        @endforeach
    </ul>
    <p class="box-muted" style="margin-top:10px;font-size:.85rem">You can cancel online up to {{ $cancelHours }} hours before a visit. After that, please call the clinic.</p>
</section>

<section class="box"><h2>Past and cancelled</h2>
    @if ($past->isEmpty())<p class="box-muted">No past visits yet.</p>@endif
    <ul class="list">@foreach ($past as $visit)<li id="visit-{{ $visit->id }}"><span class="grow"><strong>{{ $visit->service }}</strong><small>{{ \Carbon\CarbonImmutable::parse($visit->starts_at)->format('M j, Y g:i A') }} · {{ $visit->reference }}{{ $visit->for ? ' · for '.$visit->for : '' }}{{ ! $visit->for && $visit->booked_by ? ' · booked by '.$visit->booked_by : '' }}</small></span><span class="pill {{ $pill($visit->status) }}">{{ str_replace('_', ' ', $visit->status) }}</span></li>@endforeach</ul>
</section>
@endsection
