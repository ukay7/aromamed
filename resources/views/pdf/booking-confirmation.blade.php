@extends('pdf.layout', ['title' => 'Booking '.$booking['reference']])

@php
    $money = fn (int $cents) => \App\Services\BookingDocuments::money($cents, $clinic['currency']);
    [$statusClass, $statusLabel] = match ($booking['status']) {
        'completed' => ['done', 'Completed'],
        'cancelled' => ['cancelled', 'Cancelled'],
        'no_show' => ['cancelled', 'Missed'],
        default => ['confirmed', ucfirst(str_replace('_', ' ', (string) $booking['status']))],
    };
    $firstName = \Illuminate\Support\Str::before(trim((string) $booking['client']['name']), ' ');
    $reach = $clinic['phone'] ? 'call '.$clinic['phone'] : 'contact the clinic';
@endphp

@section('doc_type', 'Booking confirmation')
@section('doc_number', $booking['reference'])
@section('doc_status')
    <span class="pill pill-{{ $statusClass }}">{{ $statusLabel }}</span>
@endsection

@section('content')
@if ($statusClass === 'cancelled')
    <div class="hello serif">This visit is {{ $booking['status'] === 'no_show' ? 'marked as missed' : 'cancelled' }}.</div>
    <p class="lede">It is no longer booked. To book again, choose a new time online or {{ $reach }}.</p>
@elseif ($statusClass === 'done')
    <div class="hello serif">Thank you for your visit{{ $firstName ? ', '.$firstName : '' }}.</div>
    <p class="lede">This is the record of your treatment at {{ $clinic['name'] }}.</p>
@else
    <div class="hello serif">You’re booked{{ $firstName ? ', '.$firstName : '' }}.</div>
    <p class="lede">Here are the details of your visit. Please keep this confirmation for your records.</p>
@endif

<div class="visit">
    <div class="label">Treatment</div>
    <div class="visit-name">{{ $booking['service'] }}</div>
    @if ($booking['package'])<div class="visit-sub">Covered by your package · {{ $booking['package'] }}</div>@endif
    <table class="visit-facts"><tr>
        <td class="first" style="width:34%"><div class="label">Date</div><div class="value">{{ $booking['starts_at']->format('l, F j, Y') }}</div></td>
        <td style="width:23%"><div class="label">Time</div><div class="value">{{ $booking['starts_at']->format('g:i A') }} – {{ $booking['ends_at']->format('g:i A') }}</div></td>
        <td style="width:17%"><div class="label">Duration</div><div class="value">{{ $booking['duration'] }} min</div></td>
        <td style="width:26%"><div class="label">Practitioner</div><div class="value">{{ $booking['practitioner'] ?? 'Matched at check-in' }}</div></td>
    </tr></table>
</div>

<table class="parties"><tr>
    <td style="width:33%">
        <div class="label">Booked for</div>
        <div class="name">{{ $booking['client']['name'] }}</div>
        @if ($booking['client']['email']){{ $booking['client']['email'] }}<br>@endif
        @if ($booking['client']['phone']){{ $booking['client']['phone'] }}@endif
    </td>
    <td style="width:37%">
        <div class="label">Where</div>
        <div class="name">{{ $clinic['name'] }}</div>
        @include('pdf.clinic-contact')
    </td>
    <td class="last" style="width:30%">
        <div class="label">Booking</div>
        <table class="facts">
            <tr><td class="key">Reference</td><td>{{ $booking['reference'] }}</td></tr>
            <tr><td class="key">Booked on</td><td>{{ $booking['created_at']->format('M j, Y') }}</td></tr>
            @if ($booking['invoice'])<tr><td class="key">Invoice</td><td>{{ $booking['invoice']['number'] }}</td></tr>@endif
        </table>
    </td>
</tr></table>

<table class="summary"><tr>
    <td style="width:54%; padding-right:28px">
        @if ($statusClass === 'confirmed')
            <div class="section-title" style="margin-top:0">Before your visit</div>
            <table class="checklist">
                <tr><td class="tick">✓</td><td>Please arrive 10 minutes early so we can check you in.</td></tr>
                <tr><td class="tick">✓</td><td>Tell us about any new medicine, allergy or health change before your treatment.</td></tr>
                <tr><td class="tick">✓</td><td>To change or cancel, {{ $reach }} and quote {{ $booking['reference'] }}.</td></tr>
            </table>
        @endif
    </td>
    <td>
        <table class="totals">
            @if ($booking['invoice'])
                <tr><td>Invoice {{ $booking['invoice']['number'] }}</td><td class="num">{{ $money($booking['invoice']['total_cents']) }}</td></tr>
                <tr><td>Paid</td><td class="num">{{ $money($booking['invoice']['total_cents'] - max(0, $booking['invoice']['balance_cents'])) }}</td></tr>
                <tr class="total"><td>Balance due</td><td class="num">{{ $money(max(0, $booking['invoice']['balance_cents'])) }}</td></tr>
            @else
                <tr><td>Treatment price</td><td class="num">{{ $money($booking['price_cents']) }}</td></tr>
                <tr class="total"><td>{{ $booking['package'] ? 'Covered by package' : 'To pay at the clinic' }}</td><td class="num">{{ $booking['package'] ? 'Included' : $money($booking['price_cents']) }}</td></tr>
                <tr class="after"><td colspan="2">{{ $booking['package'] ? 'This session comes from your package.' : 'Plus tax, on your invoice. Nothing was charged online.' }}</td></tr>
            @endif
        </table>
    </td>
</tr></table>
@endsection

@section('closing')
    <p class="closing serif">{{ $statusClass === 'done' ? 'Thank you for choosing '.$clinic['name'].'.' : ($statusClass === 'cancelled' ? 'We hope to see you soon.' : 'We look forward to seeing you.') }}</p>
    @if ($clinic['phone'] || $clinic['email'])
        <p class="closing-sub">Questions? {{ ucfirst(implode(' or ', array_filter([$clinic['phone'] ? 'call '.$clinic['phone'] : null, $clinic['email'] ? 'email '.$clinic['email'] : null]))) }}.</p>
    @endif
@endsection
