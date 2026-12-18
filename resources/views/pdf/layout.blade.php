<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>{{ $title }}</title>
<style>
    @page { margin: 44px 48px 70px; }
    body { font-family: 'DejaVu Sans', sans-serif; color: #2b2229; font-size: 10px; line-height: 1.55; }
    table { border-collapse: collapse; }
    .band { position: fixed; top: -44px; left: -48px; right: -48px; height: 7px; background: #8f2873; }
    .foot { position: fixed; bottom: -44px; left: 0; right: 0; padding-top: 8px; border-top: 1px solid #eae2e7; font-size: 7.5px; color: #9a8d95; }
    .foot table { width: 100%; }
    .foot .stamp { text-align: right; }
    .top { width: 100%; }
    .top td { vertical-align: top; }
    .mark { width: 52px; }
    .mark img { width: 44px; }
    .brand { padding-top: 3px; font-family: 'DejaVu Serif', serif; font-size: 18px; letter-spacing: 1.6px; text-transform: uppercase; color: #8f2873; }
    .brand small { display: block; margin-top: 2px; font-family: 'DejaVu Sans', sans-serif; font-size: 8.5px; letter-spacing: .3px; text-transform: none; color: #8a7f86; }
    .clinic { text-align: right; font-size: 8.5px; color: #6f6169; }
    .clinic strong { color: #2b2229; }
    .heading { text-align: right; }
    .heading h1 { margin: 0; font-family: 'DejaVu Serif', serif; font-size: 25px; font-weight: normal; line-height: 1.05; letter-spacing: 4px; text-transform: uppercase; color: #2b2229; }
    .heading .number { margin: 5px 0 7px; font-size: 11px; font-weight: bold; letter-spacing: 1.2px; color: #8f2873; }
    .divider { margin-top: 18px; border-top: 1px solid #eae2e7; }
    .muted { color: #8a7f86; }
    .label { display: block; margin-bottom: 4px; font-size: 7.5px; font-weight: bold; letter-spacing: 1.5px; text-transform: uppercase; color: #a08f9a; }
    .parties { width: 100%; margin-top: 18px; }
    .parties td { vertical-align: top; padding-right: 18px; }
    .parties td:last-child { padding-right: 0; }
    .parties strong { font-size: 11px; }
    .facts td { padding: 1px 0; vertical-align: top; }
    .facts .key { width: 62px; color: #8a7f86; }
    .lines { width: 100%; margin-top: 24px; }
    .lines th { padding: 8px 10px; background: #f7eff4; font-size: 7.5px; font-weight: bold; letter-spacing: 1.3px; text-align: left; text-transform: uppercase; color: #6f5a68; }
    .lines td { padding: 10px; border-bottom: 1px solid #efe7ec; vertical-align: top; }
    .lines .item { font-weight: bold; }
    .lines .sub { display: block; margin-top: 1px; font-size: 8.5px; font-weight: normal; color: #8a7f86; }
    .num, .nowrap { text-align: right; white-space: nowrap; }
    .nowrap { text-align: inherit; }
    .summary { width: 100%; margin-top: 18px; }
    .summary > tbody > tr > td, .summary > tr > td { vertical-align: top; }
    .totals { width: 100%; }
    .totals td { padding: 5px 10px; }
    .totals .grand { background: #8f2873; }
    .totals .grand td { padding: 9px 10px; background: #8f2873; font-size: 12px; font-weight: bold; color: #fff; }
    .totals .grand .amount { float: right; white-space: nowrap; }
    .totals .after td { color: #6f6169; }
    .totals .due td { padding-top: 8px; border-top: 1px solid #eae2e7; font-size: 11.5px; font-weight: bold; color: #2b2229; }
    .badge { display: inline-block; padding: 3px 10px; border-radius: 10px; font-size: 8px; font-weight: bold; letter-spacing: 1.2px; text-transform: uppercase; }
    .badge-paid { background: #e3f1e8; color: #2f6b48; }
    .badge-due { background: #fbeedd; color: #8a5524; }
    .badge-confirmed { background: #f3e6ee; color: #8f2873; }
    .badge-done { background: #e8eef7; color: #3a5a8a; }
    .badge-cancelled { background: #f2eeee; color: #7a6a6a; }
    .callout { padding: 12px 14px; border-radius: 8px; background: #faf6f8; }
    .callout strong { display: block; font-size: 11px; }
    .callout-paid { background: #eef7f1; color: #2f6b48; }
    .callout-due { background: #fdf5ea; color: #7a4a1e; }
    .section-title { margin: 24px 0 0; font-size: 7.5px; font-weight: bold; letter-spacing: 1.5px; text-transform: uppercase; color: #a08f9a; }
    .section-title + .lines { margin-top: 6px; }
    .note { margin-top: 20px; padding: 10px 14px; border-left: 3px solid #c9a0bb; background: #faf6f8; color: #5a4e55; }
    .thanks { margin-top: 26px; font-family: 'DejaVu Serif', serif; font-size: 12px; color: #8f2873; }
</style>
</head>
<body>
<div class="band"></div>
<div class="foot"><table><tr>
    <td>{{ $clinic['legal_name'] ?: $clinic['name'] }}@if ($clinic['phone']) · {{ $clinic['phone'] }}@endif @if ($clinic['email']) · {{ $clinic['email'] }}@endif @if ($clinic['website']) · {{ $clinic['website'] }}@endif @if ($clinic['tax_number']) · HST / GST {{ $clinic['tax_number'] }}@endif</td>
    <td class="stamp">{{ $title }} · {{ now($clinic['timezone'])->format('M j, Y g:i A') }}</td>
</tr></table></div>

<table class="top"><tr>
    <td class="mark"><img src="{{ $clinic['logo'] }}" alt=""></td>
    <td><div class="brand">{{ $clinic['name'] }}@if ($clinic['tagline'])<small>{{ $clinic['tagline'] }}</small>@endif</div></td>
    @hasSection('heading')
        <td class="heading">@yield('heading')</td>
    @else
        <td class="clinic">@include('pdf.clinic-contact')</td>
    @endif
</tr></table>
<div class="divider"></div>
@yield('content')
@if (! empty($clinic['footer']))<p class="thanks">{{ $clinic['footer'] }}</p>@else @yield('closing')@endif
</body>
</html>
