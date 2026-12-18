@extends('pdf.layout', ['title' => 'Invoice '.$invoice->number])

@php
    $money = fn (int $cents) => \App\Services\BookingDocuments::money($cents, $clinic['currency']);
    $day = fn (?string $value) => $value ? \Carbon\Carbon::parse($value)->format('M j, Y') : '—';
    $paidInFull = $balance_cents <= 0;
    $refunded = $payments->isNotEmpty() && $paid_cents <= 0 && $payments->contains(fn (object $payment): bool => $payment->amount_cents < 0);
    $state = $refunded ? ['Refunded', 'cancelled'] : ($paidInFull ? ['Paid', 'paid'] : ($paid_cents > 0 ? ['Part paid', 'due'] : ['Due', 'due']));
@endphp

@section('heading')
    <h1>Invoice</h1>
    <div class="number">{{ $invoice->number }}</div>
    <span class="badge badge-{{ $state[1] }}">{{ $state[0] }}</span>
@endsection

@section('content')
<table class="parties"><tr>
    <td style="width:34%">
        <span class="label">Billed to</span>
        <strong>{{ $client->name }}</strong><br>
        @if ($client->email){{ $client->email }}<br>@endif
        @if ($client->phone){{ $client->phone }}@endif
    </td>
    <td style="width:33%">
        <span class="label">From</span>
        @include('pdf.clinic-contact')
    </td>
    <td style="width:33%">
        <span class="label">Details</span>
        <table class="facts">
            <tr><td class="key">Issued</td><td>{{ $day($invoice->created_at) }}</td></tr>
            <tr><td class="key">Due</td><td>{{ $day($invoice->due_on) }}</td></tr>
            @if ($order)<tr><td class="key">Order</td><td>{{ $order->number }}</td></tr>@endif
            @if ($visit_references)<tr><td class="key">{{ count($visit_references) === 1 ? 'Visit' : 'Visits' }}</td><td>{{ implode(', ', $visit_references) }}</td></tr>@endif
        </table>
    </td>
</tr></table>

<table class="lines">
    <thead><tr><th>Description</th><th class="num" style="width:40px">Qty</th><th class="num" style="width:90px">Unit price</th><th class="num" style="width:90px">Amount</th></tr></thead>
    <tbody>
    @foreach ($lines as $line)
        <tr>
            <td><span class="item">{{ $line->description }}</span>@if ($line->detail)<span class="sub">{{ $line->detail }}</span>@endif</td>
            <td class="num">{{ $line->quantity }}</td>
            <td class="num">{{ $money($line->unit_price_cents) }}</td>
            <td class="num">{{ $money($line->total_cents) }}</td>
        </tr>
    @endforeach
    </tbody>
</table>

<table class="summary"><tr>
    <td style="width:52%; padding-right:24px">
        @if ($refunded)
            <div class="callout"><strong>Refunded</strong>The payments on this invoice were returned.</div>
        @elseif ($paidInFull)
            <div class="callout callout-paid"><strong>Paid in full</strong>Thank you. No balance is left on this invoice.</div>
        @else
            <div class="callout callout-due"><strong>{{ $money($balance_cents) }} to pay by {{ $day($invoice->due_on) }}</strong>Pay at the clinic with cash or a gift card. Quote <span class="nowrap">{{ $invoice->number }}</span>.</div>
        @endif
    </td>
    <td>
        <table class="totals">
            <tr><td>Subtotal</td><td class="num">{{ $money($invoice->subtotal_cents) }}</td></tr>
            @if ($invoice->discount_cents)<tr><td>Discount</td><td class="num">− {{ $money($invoice->discount_cents) }}</td></tr>@endif
            <tr><td>Tax{{ $clinic['tax_percent'] ? ' ('.rtrim(rtrim(number_format($clinic['tax_percent'], 2), '0'), '.').'%)' : '' }}</td><td class="num">{{ $money($invoice->tax_cents) }}</td></tr>
            <tr class="grand"><td colspan="2"><span class="amount">{{ $money($invoice->total_cents) }}</span>Total</td></tr>
            <tr class="after"><td>Paid</td><td class="num">{{ $money($paid_cents) }}</td></tr>
            <tr class="due"><td>Balance due</td><td class="num">{{ $money(max(0, $balance_cents)) }}</td></tr>
        </table>
    </td>
</tr></table>

@if ($payments->isNotEmpty())
    <div class="section-title">Payments</div>
    <table class="lines">
        <thead><tr><th style="width:90px">Date</th><th>Method</th><th>Reference</th><th class="num" style="width:90px">Amount</th></tr></thead>
        <tbody>
        @foreach ($payments as $payment)
            <tr>
                <td>{{ $day($payment->created_at) }}</td>
                <td>{{ $payment->amount_cents < 0 ? 'Refund · ' : '' }}{{ $payment->method }}</td>
                <td>{{ $payment->reference ?: '—' }}</td>
                <td class="num">{{ $payment->amount_cents < 0 ? '− ' : '' }}{{ $money(abs($payment->amount_cents)) }}</td>
            </tr>
        @endforeach
        </tbody>
    </table>
@endif

@if ($invoice->notes)
    <div class="note">{{ $invoice->notes }}</div>
@endif
@endsection

@section('closing')
    <p class="thanks">Thank you for choosing {{ $clinic['name'] }}.</p>
@endsection
