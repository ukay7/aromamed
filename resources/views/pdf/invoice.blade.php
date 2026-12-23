@extends('pdf.layout', ['title' => 'Invoice '.$invoice->number])

@php
    $money = fn (int $cents) => \App\Services\BookingDocuments::money($cents, $clinic['currency']);
    $day = fn (?string $value) => $value ? \Carbon\Carbon::parse($value)->format('M j, Y') : '—';
    $paidInFull = $balance_cents <= 0;
    $refunded = $payments->isNotEmpty() && $paid_cents <= 0 && $payments->contains(fn (object $payment): bool => $payment->amount_cents < 0);
    $state = $refunded ? ['Refunded', 'cancelled'] : ($paidInFull ? ['Paid', 'paid'] : ($paid_cents > 0 ? ['Part paid', 'due'] : ['Due', 'due']));
    $reach = array_filter([$clinic['phone'] ? 'call '.$clinic['phone'] : null, $clinic['email'] ? 'email '.$clinic['email'] : null]);
@endphp

@section('doc_type', 'Invoice')
@section('doc_number', $invoice->number)
@section('doc_status')
    <span class="pill pill-{{ $state[1] }}">{{ $state[0] }}</span>
@endsection

@section('content')
<div class="meta"><table><tr>
    <td class="first"><div class="label">Issued</div><div class="value">{{ $day($invoice->created_at) }}</div></td>
    <td><div class="label">Due</div><div class="value">{{ $day($invoice->due_on) }}</div></td>
    @if ($order)<td><div class="label">Order</div><div class="value">{{ $order->number }}</div></td>@endif
    @if ($visit_references)<td><div class="label">{{ count($visit_references) === 1 ? 'Visit' : 'Visits' }}</div><div class="value">{{ implode(', ', $visit_references) }}</div></td>@endif
    @if ($refunded)
        <td><div class="label">Refunded</div><div class="value value-accent">{{ $money(abs($payments->where('amount_cents', '<', 0)->sum('amount_cents'))) }}</div></td>
    @elseif ($paidInFull)
        <td><div class="label">Paid</div><div class="value value-accent">{{ $money($paid_cents) }}</div></td>
    @else
        <td><div class="label">Amount due</div><div class="value value-accent">{{ $money($balance_cents) }}</div></td>
    @endif
</tr></table></div>

<table class="parties"><tr>
    <td style="width:50%">
        <div class="label">Billed to</div>
        <div class="name">{{ $client->name }}</div>
        @if ($client->email){{ $client->email }}<br>@endif
        @if ($client->phone){{ $client->phone }}@endif
    </td>
    <td class="last" style="width:50%">
        <div class="label">From</div>
        <div class="name">{{ $clinic['legal_name'] ?: $clinic['name'] }}</div>
        @include('pdf.clinic-contact')
        @if ($clinic['tax_number'])<br>HST / GST {{ $clinic['tax_number'] }}@endif
    </td>
</tr></table>

<table class="items">
    <thead><tr>
        <th class="first">Description</th>
        <th class="num" style="width:40px">Qty</th>
        <th class="num" style="width:96px">Unit price</th>
        <th class="num last" style="width:96px">Amount</th>
    </tr></thead>
    <tbody>
    @foreach ($lines as $line)
        <tr>
            <td class="first"><div class="item-name">{{ $line->description }}</div>@if ($line->detail)<div class="item-sub">{{ $line->detail }}</div>@endif</td>
            <td class="num">{{ $line->quantity }}</td>
            <td class="num">{{ $money($line->unit_price_cents) }}</td>
            <td class="num last">{{ $money($line->total_cents) }}</td>
        </tr>
    @endforeach
    </tbody>
</table>

<table class="summary"><tr>
    <td style="width:52%; padding-right:30px">
        @if ($refunded)
            <div class="callout"><div class="callout-title">Refunded</div>The payments on this invoice were returned to you.</div>
        @elseif ($paidInFull)
            <div class="callout callout-paid"><div class="callout-title">Paid in full</div>Thank you. Nothing is left to pay on this invoice.</div>
        @else
            <div class="callout callout-due"><div class="callout-title">{{ $money($balance_cents) }} due by {{ $day($invoice->due_on) }}</div>Pay at the clinic with cash or a gift card. Please quote invoice <span class="nowrap">{{ $invoice->number }}</span>.</div>
        @endif
    </td>
    <td>
        <table class="totals">
            <tr><td>Subtotal</td><td class="num">{{ $money($invoice->subtotal_cents) }}</td></tr>
            @if ($invoice->discount_cents)<tr><td>Discount</td><td class="num">− {{ $money($invoice->discount_cents) }}</td></tr>@endif
            <tr><td>Tax{{ $clinic['tax_percent'] ? ' ('.rtrim(rtrim(number_format($clinic['tax_percent'], 2), '0'), '.').'%)' : '' }}</td><td class="num">{{ $money($invoice->tax_cents) }}</td></tr>
            <tr class="total"><td>Total</td><td class="num">{{ $money($invoice->total_cents) }}</td></tr>
            <tr class="gap"><td>Paid</td><td class="num">{{ $money($paid_cents) }}</td></tr>
            <tr class="balance{{ $balance_cents > 0 ? ' balance-due' : '' }}"><td>Balance due</td><td class="num">{{ $money(max(0, $balance_cents)) }}</td></tr>
        </table>
    </td>
</tr></table>

@if ($payments->isNotEmpty())
    <div class="section-title">Payments</div>
    <table class="items" style="margin-top:0">
        <thead><tr>
            <th class="first" style="width:110px">Date</th>
            <th>Method</th>
            <th>Reference</th>
            <th class="num last" style="width:96px">Amount</th>
        </tr></thead>
        <tbody>
        @foreach ($payments as $payment)
            <tr>
                <td class="first">{{ $day($payment->created_at) }}</td>
                <td>{{ $payment->amount_cents < 0 ? 'Refund · ' : '' }}{{ $payment->method }}</td>
                <td>{{ $payment->reference ?: '—' }}</td>
                <td class="num last">{{ $payment->amount_cents < 0 ? '− ' : '' }}{{ $money(abs($payment->amount_cents)) }}</td>
            </tr>
        @endforeach
        </tbody>
    </table>
@endif

@if ($invoice->notes)
    <div class="note"><div class="label">Notes</div>{!! nl2br(e($invoice->notes)) !!}</div>
@endif
@endsection

@section('closing')
    <p class="closing serif">{{ ($clinic['footer'] ?? null) ?: 'Thank you for choosing '.$clinic['name'].'.' }}</p>
    @if ($reach)
        <p class="closing-sub">Questions about this invoice? {{ ucfirst(implode(' or ', $reach)) }} and quote {{ $invoice->number }}.</p>
    @endif
@endsection
