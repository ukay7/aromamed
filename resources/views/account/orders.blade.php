@extends('account.layout')
@section('title', 'Orders')
@section('content')
<div class="acct-head"><div><p class="eyebrow">My account</p><h1 class="display display-sm">My <em>orders</em></h1></div></div>
<section class="box">
    @if ($orders->isEmpty())<p class="box-muted">No orders yet. Add treatments, packages or products to your cart to order online.</p>@endif
    <ul class="list">@foreach ($orders as $order)<li><span class="grow"><strong><a class="link" href="{{ url('/account/orders/'.$order->id) }}">{{ $order->number }}</a></strong><small>{{ \Carbon\CarbonImmutable::parse($order->created_at)->format('M j, Y') }} · {{ $order->items->pluck('description')->implode(', ') }}</small>@if ($order->invoice)<span class="invoice-for">Invoice <a class="link" href="{{ url('/account/invoices/'.$order->invoice->id) }}">{{ $order->invoice->number }}</a> · <span class="pill {{ $order->invoice->state[1] }}">{{ $order->invoice->state[0] }}</span></span>@else<span class="invoice-for">Pay at the clinic · no invoice yet</span>@endif</span><span>{{ $money($order->total_cents) }}</span><span class="pill {{ ['cancelled' => 'is-off', 'invoiced' => 'is-ok'][$order->status] ?? '' }}">{{ $order->status }}</span></li>@endforeach</ul>
</section>
@endsection
