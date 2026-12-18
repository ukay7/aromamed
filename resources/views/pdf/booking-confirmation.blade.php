@extends('pdf.layout', ['title' => 'Booking '.$booking['reference']])

@php
    $money = fn (int $cents) => \App\Services\BookingDocuments::money($cents, $clinic['currency']);
    $statusClass = match ($booking['status']) {
        'completed' => 'done',
        'cancelled', 'no_show' => 'cancelled',
        default => 'confirmed',
    };
@endphp

@section('heading')
    <h1>Booking</h1>
    <div class="number">{{ $booking['reference'] }}</div>
    <span class="badge badge-{{ $statusClass }}">{{ ucfirst(str_replace('_', ' ', $booking['status'])) }}</span>
@endsection

@section('content')
<table class="parties"><tr>
    <td style="width:34%">
        <span class="label">Client</span>
        <strong>{{ $booking['client']['name'] }}</strong><br>
        @if ($booking['client']['email']){{ $booking['client']['email'] }}<br>@endif
        @if ($booking['client']['phone']){{ $booking['client']['phone'] }}@endif
    </td>
    <td style="width:33%">
        <span class="label">Clinic</span>
        @include('pdf.clinic-contact')
    </td>
    <td style="width:33%">
        <span class="label">Details</span>
        <table class="facts">
            <tr><td class="key">Booked</td><td>{{ $booking['created_at']->format('M j, Y') }}</td></tr>
            @if ($booking['invoice'])<tr><td class="key">Invoice</td><td>{{ $booking['invoice']['number'] }}</td></tr>@endif
            @if ($booking['package'])<tr><td class="key">Package</td><td>{{ $booking['package'] }}</td></tr>@endif
        </table>
    </td>
</tr></table>

<table class="lines">
    <thead><tr><th>Treatment</th><th style="width:150px">Date &amp; time</th><th style="width:110px">Practitioner</th><th class="num" style="width:90px">Price</th></tr></thead>
    <tbody>
        <tr>
            <td><span class="item">{{ $booking['service'] }}</span><span class="sub">{{ $booking['duration'] }} minutes{{ $booking['package'] ? ' · covered by '.$booking['package'] : '' }}</span></td>
            <td><span class="item">{{ $booking['starts_at']->format('D, M j, Y') }}</span><span class="sub">{{ $booking['starts_at']->format('g:i A') }} – {{ $booking['ends_at']->format('g:i A') }}</span></td>
            <td>{{ $booking['practitioner'] }}</td>
            <td class="num">{{ $money($booking['price_cents']) }}</td>
        </tr>
    </tbody>
</table>

<table class="summary"><tr>
    <td style="width:52%; padding-right:24px">
        <div class="callout"><strong>Before your visit</strong>Please arrive 10 minutes early. To change or cancel, contact the clinic{{ $clinic['phone'] ? ' at '.$clinic['phone'] : '' }} and quote {{ $booking['reference'] }}.</div>
    </td>
    <td>
        <table class="totals">
            @if ($booking['invoice'])
                <tr><td>Invoice {{ $booking['invoice']['number'] }}</td><td class="num">{{ $money($booking['invoice']['total_cents']) }}</td></tr>
                <tr class="grand"><td colspan="2"><span class="amount">{{ $money(max(0, $booking['invoice']['balance_cents'])) }}</span>Balance due</td></tr>
            @else
                <tr class="grand"><td colspan="2"><span class="amount">{{ $money($booking['price_cents']) }}</span>Estimated total</td></tr>
                <tr class="after"><td colspan="2">Taxes are added on the invoice. Nothing was charged online.</td></tr>
            @endif
        </table>
    </td>
</tr></table>
@endsection

@section('closing')
    <p class="thanks">We look forward to seeing you.</p>
@endsection
