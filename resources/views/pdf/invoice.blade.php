@extends('pdf.layout', ['title' => 'Invoice '.$invoice->number])

@section('content')
@php
    $money = fn (int $cents) => \App\Services\BookingDocuments::money($cents, $clinic['currency']);
    $paidInFull = $balance_cents <= 0;
@endphp
<table class="doc"><tr>
    <td><h1>Invoice</h1><span class="muted">Issued {{ \Carbon\Carbon::parse($invoice->created_at)->format('M j, Y') }} · Due {{ \Carbon\Carbon::parse($invoice->due_on)->format('M j, Y') }}</span></td>
    <td class="ref"><span class="label">Invoice number</span><strong>{{ $invoice->number }}</strong><span class="badge {{ $paidInFull ? 'badge-paid' : 'badge-due' }}">{{ $paidInFull ? 'Paid' : ($paid_cents > 0 ? 'Partly paid' : 'Due') }}</span></td>
</tr></table>

<table class="card">
    <tr>
        <td style="width:50%"><span class="label">Billed to</span><br><strong>{{ $client->name }}</strong><br>{{ $client->email }}<br>{{ $client->phone }}</td>
        <td><span class="label">Booking reference</span><br><strong>{{ $booking_reference ?? '—' }}</strong></td>
    </tr>
</table>

<table class="lines">
    <thead><tr><th>Description</th><th class="num">Qty</th><th class="num">Unit price</th><th class="num">Amount</th></tr></thead>
    <tbody>
    @foreach ($lines as $line)
        <tr><td>{{ $line->description }}</td><td class="num">{{ $line->quantity }}</td><td class="num">{{ $money($line->unit_price_cents) }}</td><td class="num">{{ $money($line->total_cents) }}</td></tr>
    @endforeach
    </tbody>
</table>
<table class="totals">
    <tr><td>Subtotal</td><td class="num">{{ $money($invoice->subtotal_cents) }}</td></tr>
    @if ($invoice->discount_cents)<tr><td>Discount</td><td class="num">− {{ $money($invoice->discount_cents) }}</td></tr>@endif
    <tr><td>Tax</td><td class="num">{{ $money($invoice->tax_cents) }}</td></tr>
    <tr class="grand"><td>Total</td><td class="num">{{ $money($invoice->total_cents) }}</td></tr>
    <tr><td>Paid</td><td class="num">{{ $money($paid_cents) }}</td></tr>
    <tr><td><strong>Balance</strong></td><td class="num"><strong>{{ $money(max(0, $balance_cents)) }}</strong></td></tr>
</table>

@if ($payments->isNotEmpty())
<table class="lines">
    <thead><tr><th>Payment</th><th>Method</th><th>Reference</th><th class="num">Amount</th></tr></thead>
    <tbody>
    @foreach ($payments as $payment)
        <tr><td>#{{ $payment->id }} · {{ \Carbon\Carbon::parse($payment->created_at)->format('M j, Y') }}</td><td>{{ $payment->method }}</td><td>{{ $payment->reference }}</td><td class="num">{{ $payment->amount_cents < 0 ? 'Refund ' : '' }}{{ $money(abs($payment->amount_cents)) }}</td></tr>
    @endforeach
    </tbody>
</table>
@endif

@if ($invoice->notes)
<div class="note">{{ $invoice->notes }}</div>
@endif
@endsection
