@extends('account.layout')
@section('title', 'Order '.$order->number)
@section('content')
@php
    $status = ['to_schedule' => ['Choose a time', 'is-warn'], 'scheduled' => ['Booked', 'is-ok'], 'done' => ['Done', 'is-ok'], 'to_collect' => ['Pick up at the clinic', 'is-warn'], 'collected' => ['Collected', 'is-ok'], 'active' => ['Ready to book', 'is-ok'], 'pending' => ['Active once paid', 'is-warn'], 'cancelled' => ['Cancelled', 'is-off']];
@endphp
<div class="acct-head"><div><p class="eyebrow">Order · {{ \Carbon\CarbonImmutable::parse($order->created_at)->format('M j, Y') }}</p><h1 class="display display-sm">{{ $order->number }}</h1></div><span class="pill {{ ['cancelled' => 'is-off', 'invoiced' => 'is-ok'][$order->status] ?? '' }}">{{ $order->status }}</span></div>
<section class="box"><h2>What you ordered</h2>
    <ul class="list">
        @foreach ($items as $item)
            <li><span class="grow"><strong>{{ $item->description }}@if ($item->quantity > 1) × {{ $item->quantity }}@endif</strong>
                <small>
                    @if ($item->visit) {{ \Carbon\CarbonImmutable::parse($item->visit->starts_at)->format('l, M j · g:i A') }} · {{ \App\Services\BookingDocuments::reference($item->visit->id) }}@endif
                    @if ($item->for && $item->for !== $account->name) · for {{ $item->for }}@endif
                    @if ($item->package) {{ $item->package->sessions_used }} of {{ $item->package->sessions_total }} sessions used · use by {{ \Carbon\CarbonImmutable::parse($item->package->expires_on)->format('M j, Y') }}@endif
                    @if ($item->card) Code {{ $item->card->status === 'pending' ? 'shown once paid' : \App\Services\GiftCards::pretty($item->card->code) }} · for {{ $item->card->recipient_name }}@endif
                </small></span>
                <span>{{ $money($item->total_cents) }}</span>
                <span class="pill {{ $status[$item->status][1] ?? '' }}">{{ $status[$item->status][0] ?? $item->status }}</span>
                @if ($item->status === 'to_schedule' && $order->status !== 'cancelled')<a class="btn btn-brand btn-sm" href="{{ url('/account/schedule?item='.$item->id) }}">Choose a time</a>@endif
                @if ($item->item_type === 'package' && $item->client_package_id && $order->status !== 'cancelled')<a class="btn btn-ghost btn-sm" href="{{ url('/account/schedule?package='.$item->client_package_id) }}">Book a session</a>@endif
            </li>
        @endforeach
    </ul>
    <dl class="totals" style="margin-top:12px;max-width:340px;margin-left:auto">
        <div><dt>Subtotal</dt><dd>{{ $money($order->subtotal_cents) }}</dd></div>
        @if ($order->discount_cents > 0)<div><dt>{{ \App\Services\OrderService::discountLabel($order->discount_percent) }}</dt><dd>−{{ $money($order->discount_cents) }}</dd></div>@endif
        <div><dt>Tax</dt><dd>{{ $money($order->tax_cents) }}</dd></div>
        <div class="grand"><dt>Total</dt><dd>{{ $money($order->total_cents) }}</dd></div>
    </dl>
    @if ($giftCard)
        <p class="gift-applied" style="max-width:440px;margin-left:auto">@include('partials.booking-icon', ['name' => 'gift']) Gift card {{ \App\Services\GiftCards::pretty($giftCard->code) }} pays up to {{ $money(min($giftCard->balance_cents, $order->total_cents)) }} when the clinic makes your invoice.</p>
    @endif
</section>
<section class="box"><h2>Invoice</h2>
    @if ($invoice)
        <ul class="list"><li><span class="grow"><strong><a class="link" href="{{ url('/account/invoices/'.$invoice->id) }}">{{ $invoice->number }}</a></strong><small>{{ \Carbon\CarbonImmutable::parse($invoice->created_at)->format('M j, Y') }} · total {{ $money($invoice->total_cents) }} · paid {{ $money($invoice->paid_cents) }}{{ $invoice->balance_cents > 0 ? ' · '.$money($invoice->balance_cents).' left to pay at the clinic' : '' }}</small></span>
            <span class="pill {{ $invoice->state[1] }}">{{ $invoice->state[0] }}</span>
            <a class="btn btn-ghost btn-sm" href="{{ url('/account/invoices/'.$invoice->id) }}" title="See lines and payments">Details</a>
            <a class="btn btn-ghost btn-sm" href="{{ url('/account/invoices/'.$invoice->id.'/pdf') }}" target="_blank" rel="noopener" title="Download the invoice">@include('partials.booking-icon', ['name' => 'file']) PDF</a></li></ul>
    @else
        <p class="box-muted">No invoice yet. You pay at the clinic; the clinic makes your invoice when you visit.</p>
    @endif
</section>
@endsection
