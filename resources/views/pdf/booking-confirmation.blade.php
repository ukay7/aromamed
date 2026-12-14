@extends('pdf.layout', ['title' => 'Booking '.$booking['reference']])

@section('content')
@php
    $money = fn (int $cents) => \App\Services\BookingDocuments::money($cents, $clinic['currency']);
@endphp
<table class="doc"><tr>
    <td><h1>Booking confirmation</h1><span class="muted">Booked {{ $booking['created_at']->format('M j, Y') }}</span></td>
    <td class="ref"><span class="label">Booking reference</span><strong>{{ $booking['reference'] }}</strong><span class="badge badge-confirmed">{{ str_replace('_', ' ', $booking['status']) }}</span></td>
</tr></table>

<table class="card">
    <tr>
        <td style="width:50%"><span class="label">Client</span><br><strong>{{ $booking['client']['name'] }}</strong><br>{{ $booking['client']['email'] }}<br>{{ $booking['client']['phone'] }}</td>
        <td><span class="label">Date &amp; time</span><br><strong>{{ $booking['starts_at']->format('l, F j, Y') }}</strong><br>{{ $booking['starts_at']->format('g:i A') }} – {{ $booking['ends_at']->format('g:i A') }} ({{ $clinic['timezone'] }})</td>
    </tr>
    <tr>
        <td><span class="label">Treatment</span><br><strong>{{ $booking['service'] }}</strong><br>{{ $booking['duration'] }} minutes</td>
        <td><span class="label">Practitioner</span><br><strong>{{ $booking['practitioner'] }}</strong></td>
    </tr>
</table>

<table class="lines">
    <thead><tr><th>Description</th><th class="num">Amount</th></tr></thead>
    <tbody>
        <tr><td>{{ $booking['service'] }}{{ $booking['package'] ? ' (covered by '.$booking['package'].')' : '' }}</td><td class="num">{{ $money($booking['price_cents']) }}</td></tr>
    </tbody>
</table>
<table class="totals">
    @if ($booking['invoice'])
        <tr><td>Invoice</td><td class="num">{{ $booking['invoice']['number'] }}</td></tr>
        <tr><td>Invoice total</td><td class="num">{{ $money($booking['invoice']['total_cents']) }}</td></tr>
        <tr class="grand"><td>Balance due</td><td class="num">{{ $money($booking['invoice']['balance_cents']) }}</td></tr>
    @else
        <tr class="grand"><td>Estimated total</td><td class="num">{{ $money($booking['price_cents']) }}</td></tr>
        <tr><td colspan="2" class="muted" style="text-align:right">Taxes added at checkout. Nothing was charged online.</td></tr>
    @endif
</table>

<div class="note">
    Please arrive 10 minutes early. To change or cancel, contact the clinic{{ $clinic['phone'] ? ' at '.$clinic['phone'] : '' }} and quote <strong>{{ $booking['reference'] }}</strong>.
</div>
@endsection
