@extends('account.layout')
@section('title', 'Invoice '.$invoice->number)
@section('content')
<div class="acct-head"><div><p class="eyebrow">Invoice · {{ \Carbon\CarbonImmutable::parse($invoice->created_at)->format('M j, Y') }}</p><h1 class="display display-sm">{{ $invoice->number }}</h1></div>
    <div class="head-actions"><span class="pill {{ $invoice->state[1] }}">{{ $invoice->state[0] }}</span><a class="btn btn-ghost btn-sm" href="{{ url('/account/invoices/'.$invoice->id.'/pdf') }}" target="_blank" rel="noopener" title="Download the invoice">@include('partials.booking-icon', ['name' => 'file']) PDF</a></div></div>

<section class="box">
    <dl class="invoice-facts">
        <div><dt>For</dt><dd>
            @if ($invoice->order)Order <a class="link" href="{{ url('/account/orders/'.$invoice->order->id) }}">{{ $invoice->order->number }}</a>
            @elseif ($visits->isNotEmpty()){{ $visits->count() === 1 ? 'A visit' : $visits->count().' visits' }} at the clinic
            @else Clinic invoice @endif
            @if ($invoice->for) · for {{ $invoice->for }}@endif
        </dd></div>
        <div><dt>Due</dt><dd>{{ \Carbon\CarbonImmutable::parse($invoice->due_on)->format('M j, Y') }}</dd></div>
        <div><dt>Paid</dt><dd>{{ $money($invoice->paid_cents) }}</dd></div>
        <div><dt>Left to pay</dt><dd>{{ $money(max(0, $invoice->balance_cents)) }}</dd></div>
    </dl>
    @if ($visits->isNotEmpty())
        <p class="invoice-visits">@foreach ($visits as $visit)<a class="link" href="{{ url('/account/bookings#visit-'.$visit->id) }}">{{ $visit->service }} · {{ \Carbon\CarbonImmutable::parse($visit->starts_at)->format('M j, g:i A') }} · {{ \App\Services\BookingDocuments::reference($visit->id) }}</a>@endforeach</p>
    @endif
</section>

<section class="box"><h2>What it is for</h2>
    <ul class="list">@foreach ($lines as $line)<li><span class="grow"><strong>{{ $line->description }}@if ($line->quantity > 1) × {{ $line->quantity }}@endif</strong>@if ($line->quantity > 1)<small>{{ $money($line->unit_price_cents) }} each</small>@endif</span><span>{{ $money($line->total_cents) }}</span></li>@endforeach</ul>
    <dl class="totals" style="margin-top:12px;max-width:340px;margin-left:auto">
        <div><dt>Subtotal</dt><dd>{{ $money($invoice->subtotal_cents) }}</dd></div>
        @if ($invoice->discount_cents > 0)<div><dt>Discount</dt><dd>−{{ $money($invoice->discount_cents) }}</dd></div>@endif
        <div><dt>Tax</dt><dd>{{ $money($invoice->tax_cents) }}</dd></div>
        <div class="grand"><dt>Total</dt><dd>{{ $money($invoice->total_cents) }}</dd></div>
    </dl>
</section>

<section class="box"><h2>Payments</h2>
    @if ($payments->isEmpty())<p class="box-muted">No payments yet. You pay at the clinic.</p>@endif
    <ul class="list">@foreach ($payments as $payment)<li><span class="grow"><strong>{{ $payment->refund_of || $payment->amount_cents < 0 ? 'Refund' : 'Payment' }} · {{ $payment->method }}</strong><small>{{ \Carbon\CarbonImmutable::parse($payment->created_at)->format('M j, Y g:i A') }}@if ($payment->reference) · {{ $payment->reference }}@endif</small></span><span>{{ $money((int) $payment->amount_cents) }}</span></li>@endforeach</ul>
    @if ($invoice->balance_cents > 0)<p class="box-muted" style="margin-top:10px">{{ $money($invoice->balance_cents) }} is left to pay at the clinic.</p>@endif
</section>
<p><a class="link" href="{{ url('/account/invoices') }}">← All invoices</a></p>
@endsection
