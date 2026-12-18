@extends('emails.layout')

@section('body')
<p style="margin:0 0 14px;">Hi {{ $card->recipient_name }},</p>
<p style="margin:0 0 18px;">{{ $from ? $from.' sent you' : 'You have' }} a gift card for {{ $brand['name'] }}{{ $branch ? ' '.$branch->name : '' }}: <strong>{{ $value }}</strong>.</p>
@if ($card->message)<p style="margin:0 0 18px;padding:12px 16px;border-left:3px solid #8f2873;background:#fcf5f9;font-style:italic;">“{{ $card->message }}”</p>@endif
<p style="margin:0 0 8px;text-align:center;color:#7d6577;font-size:13px;">Your gift card code</p>
<p style="margin:0 0 18px;text-align:center;"><span style="display:inline-block;padding:14px 22px;border-radius:12px;background:#fcf5f9;border:1px solid #ead2e2;font-size:24px;letter-spacing:4px;font-weight:bold;color:#8f2873;">{{ $code }}</span></p>
<p style="margin:0 0 10px;">{{ $card->kind === 'package' ? 'Create an account with this email to add the package to your account and book your sessions, or bring the code to the clinic.' : 'Type the code in your cart before you order, or show it at the clinic when you pay.' }}</p>
@if ($card->expires_on)<p style="margin:0 0 18px;color:#7d6577;font-size:13px;">Use it by {{ \Carbon\CarbonImmutable::parse($card->expires_on)->format('F j, Y') }}.</p>@endif
<p style="margin:0;text-align:center;"><a href="{{ $link }}" style="display:inline-block;padding:12px 22px;border-radius:999px;background:#8f2873;color:#ffffff;text-decoration:none;font-weight:bold;">Book a visit</a></p>
@endsection
