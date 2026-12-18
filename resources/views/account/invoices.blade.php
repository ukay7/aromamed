@extends('account.layout')
@section('title', 'Invoices')
@section('content')
<div class="acct-head"><div><p class="eyebrow">My account</p><h1 class="display display-sm">My <em>invoices</em></h1></div></div>
<section class="box">
    @if ($invoices->isEmpty())<p class="box-muted">No invoices yet. The clinic makes your invoice when you visit.</p>@endif
    <ul class="list">
        @foreach ($invoices as $invoice)
            <li><span class="grow"><strong><a class="link" href="{{ url('/account/invoices/'.$invoice->id) }}">{{ $invoice->number }}</a></strong>
                <small>{{ \Carbon\CarbonImmutable::parse($invoice->created_at)->format('M j, Y') }} · total {{ $money($invoice->total_cents) }}@if ($invoice->paid_cents > 0 && $invoice->balance_cents > 0) · paid {{ $money($invoice->paid_cents) }}@endif</small>
                <span class="invoice-for">
                    @if ($invoice->order)For order <a class="link" href="{{ url('/account/orders/'.$invoice->order->id) }}">{{ $invoice->order->number }}</a>
                    @elseif ($invoice->visits)For {{ count($invoice->visits) === 1 ? 'visit' : 'visits' }} {{ implode(', ', $invoice->visits) }}
                    @else Clinic invoice @endif
                    @if ($invoice->for) · for {{ $invoice->for }}@endif
                </span></span>
                <span class="pill {{ $invoice->state[1] }}">{{ $invoice->state[0] }}{{ $invoice->balance_cents > 0 && $invoice->state[0] !== 'Refunded' ? ' · '.$money($invoice->balance_cents).' left' : '' }}</span>
                <a class="btn btn-ghost btn-sm" href="{{ url('/account/invoices/'.$invoice->id) }}" title="See lines and payments">Details</a>
                <a class="btn btn-ghost btn-sm" href="{{ url('/account/invoices/'.$invoice->id.'/pdf') }}" target="_blank" rel="noopener" title="Download the invoice">@include('partials.booking-icon', ['name' => 'file']) PDF</a></li>
        @endforeach
    </ul>
</section>
@endsection
