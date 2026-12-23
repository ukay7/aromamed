@extends('emails.layout')

@section('body')
<p style="margin:0 0 14px;">Hi {{ $name }},</p>
<p style="margin:0 0 18px;">Thank you. Your order <strong>{{ $order->number }}</strong> is placed. You pay at the clinic.</p>
<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="font-size:14px;border-collapse:collapse;">
    @foreach ($items as $item)
        <tr><td style="padding:8px 0;border-bottom:1px solid #f0e2eb;">{{ $item->description }}@if ($item->quantity > 1) × {{ $item->quantity }}@endif</td><td align="right" style="padding:8px 0;border-bottom:1px solid #f0e2eb;">{{ $money($item->total_cents) }}</td></tr>
    @endforeach
    @if (($order->discount_cents ?? 0) > 0)
        <tr><td style="padding:8px 0;">{{ \App\Services\OrderService::discountLabel($order->discount_percent) }}</td><td align="right" style="padding:8px 0;">−{{ $money($order->discount_cents) }}</td></tr>
    @endif
    <tr><td style="padding:8px 0;">Tax</td><td align="right" style="padding:8px 0;">{{ $money($order->tax_cents) }}</td></tr>
    <tr><td style="padding:8px 0;font-weight:bold;">Total</td><td align="right" style="padding:8px 0;font-weight:bold;">{{ $money($order->total_cents) }}</td></tr>
</table>
@if ($toSchedule)
    <p style="margin:18px 0 0;">Next, choose a time for {{ $toSchedule === 1 ? 'your treatment' : 'your '.$toSchedule.' treatments' }} in your account.</p>
@endif
<p style="margin:18px 0 0;"><a href="{{ $link }}" style="display:inline-block;padding:12px 20px;border-radius:10px;background:#8f2873;color:#ffffff;text-decoration:none;font-weight:bold;">Open my account</a></p>
@endsection
