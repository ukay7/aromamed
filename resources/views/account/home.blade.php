@extends('account.layout')
@section('title', 'Overview')
@section('content')
<div class="acct-head"><div><p class="eyebrow">My account</p><h1 class="display display-sm">Hello, <em>{{ \Illuminate\Support\Str::before($account->name, ' ') }}</em></h1></div>
    @if ($branch)<a class="btn btn-brand" href="{{ url('/book/'.$branch->slug) }}">Book a visit @include('partials.booking-icon', ['name' => 'arrow-right'])</a>@endif</div>

@if ($toSchedule->isNotEmpty())
    <section class="box"><h2>Choose a time</h2><p class="box-muted">You bought these treatments. Pick a time for each one.</p>
        <ul class="list">@foreach ($toSchedule as $item)<li><span class="grow"><strong>{{ $item->description }}</strong><small>Order {{ $item->number }}</small></span><a class="btn btn-brand btn-sm" href="{{ url('/account/schedule?item='.$item->id) }}">Choose a time</a></li>@endforeach</ul></section>
@endif

<div class="tiles" style="margin-top:18px">
    <section class="box"><h2>Coming up</h2>
        @forelse ($upcoming as $visit)
            <ul class="list"><li><span class="date-badge"><small>{{ \Carbon\CarbonImmutable::parse($visit->starts_at)->format('M') }}</small><b>{{ \Carbon\CarbonImmutable::parse($visit->starts_at)->format('j') }}</b></span><span class="grow"><strong>{{ $visit->service }}</strong><small>{{ \Carbon\CarbonImmutable::parse($visit->starts_at)->format('D g:i A') }}{{ $visit->practitioner ? ' · '.$visit->practitioner : '' }}{{ $visit->session ? ' · Session '.$visit->session['number'].' of '.$visit->session['total'] : '' }}</small>@if ($visit->for)<span class="cart-for">For {{ $visit->for }}</span>@endif</span></li></ul>
        @empty
            <p class="box-muted">No visits booked.</p>
        @endforelse
        <p class="visit-split"><a href="{{ url('/account/bookings?who=mine') }}" title="Visits for you"><b>{{ $counts['own'] }}</b> my visits</a><a href="{{ url('/account/bookings?who=others') }}" title="Visits you booked for family or friends"><b>{{ $counts['others'] }}</b> booked for others</a></p>
        <p style="margin:12px 0 0"><a class="link" href="{{ url('/account/bookings') }}">All my visits →</a></p>
    </section>
    <section class="box"><h2>To do</h2>
        <ul class="list">
            @foreach ($pending as $form)<li><span class="grow"><strong>Sign: {{ $form['name'] }}</strong>@if ($form['visit'])<small>{{ $form['visit'] }}</small>@endif</span><a class="btn btn-ghost btn-sm" href="{{ url('/account/forms/'.$form['template_id'].'?client='.$form['client_id'].($form['appointment_id'] ? '&visit='.$form['appointment_id'] : '')) }}">Fill now</a></li>@endforeach
            @foreach ($unpaid as $invoice)<li><span class="grow"><strong>Invoice {{ $invoice->number }}</strong><small>{{ $money($invoice->balance_cents) }} to pay at the clinic</small></span><a class="btn btn-ghost btn-sm" href="{{ url('/account/invoices/'.$invoice->id.'/pdf') }}" target="_blank" rel="noopener">View</a></li>@endforeach
            @if (! count($pending) && $unpaid->isEmpty())<li><span class="box-muted">Nothing to do. You are all set.</span></li>@endif
        </ul>
    </section>
</div>
@if ($packages->isNotEmpty())
    <section class="box" style="margin-top:18px"><h2>My packages</h2>
        <ul class="list">@foreach ($packages as $package)<li><span class="grow"><strong>{{ $package->name }}</strong><small>{{ $package->sessions_used }} of {{ $package->sessions_total }} used · {{ $package->left }} left to book</small></span>@unless ($package->expired)<a class="btn btn-ghost btn-sm" href="{{ url('/account/schedule?package='.$package->id) }}">Book a session</a>@endunless</li>@endforeach</ul>
    </section>
@endif
@endsection
