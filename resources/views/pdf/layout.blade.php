<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>{{ $title }}</title>
<style>
    @page { margin: 34px 40px; }
    body { font-family: 'DejaVu Sans', sans-serif; color: #241a20; font-size: 11px; line-height: 1.5; }
    .top { width: 100%; border-bottom: 3px solid #6b2f50; padding-bottom: 14px; }
    .top td { vertical-align: top; }
    .brand { font-family: 'DejaVu Serif', serif; font-size: 24px; color: #6b2f50; letter-spacing: .5px; }
    .brand small { display: block; font-family: 'DejaVu Sans', sans-serif; font-size: 8.5px; letter-spacing: 3px; color: #b38a5c; }
    .clinic { text-align: right; color: #6f6169; font-size: 10px; }
    .doc { margin: 22px 0 6px; width: 100%; }
    .doc h1 { margin: 0; font-family: 'DejaVu Serif', serif; font-size: 22px; font-weight: normal; }
    .ref { text-align: right; }
    .ref strong { display: block; font-size: 15px; color: #6b2f50; letter-spacing: 1px; }
    .muted { color: #6f6169; }
    .label { font-size: 8.5px; letter-spacing: 1.6px; text-transform: uppercase; color: #8a7f86; }
    .card { width: 100%; margin-top: 14px; border: 1px solid #e7dfe3; border-radius: 8px; }
    .card td { padding: 10px 14px; vertical-align: top; border-bottom: 1px solid #f0eaed; }
    .card tr:last-child td { border-bottom: 0; }
    .lines { width: 100%; margin-top: 16px; border-collapse: collapse; }
    .lines th { text-align: left; font-size: 8.5px; letter-spacing: 1.4px; text-transform: uppercase; color: #8a7f86; border-bottom: 1px solid #241a20; padding: 6px 8px; }
    .lines td { padding: 8px; border-bottom: 1px solid #f0eaed; }
    .num { text-align: right; white-space: nowrap; }
    .totals { width: 46%; margin: 14px 0 0 54%; border-collapse: collapse; }
    .totals td { padding: 5px 8px; }
    .totals .grand td { border-top: 2px solid #241a20; font-size: 14px; font-weight: bold; padding-top: 8px; }
    .badge { display: inline-block; padding: 3px 9px; border-radius: 10px; font-size: 9px; font-weight: bold; letter-spacing: 1px; text-transform: uppercase; }
    .badge-paid { background: #e4f1ea; color: #2f6b48; }
    .badge-due { background: #f8ebde; color: #8a5524; }
    .badge-confirmed { background: #f1e6ec; color: #6b2f50; }
    .note { margin-top: 18px; padding: 10px 14px; background: #faf6f3; border-left: 3px solid #b38a5c; color: #5a4e55; }
    .foot { position: fixed; bottom: -10px; left: 0; right: 0; text-align: center; font-size: 8.5px; color: #8a7f86; }
</style>
</head>
<body>
<table class="top"><tr>
    <td><div class="brand">aroma<small>MED SPA</small></div></td>
    <td class="clinic">
        <strong>{{ $clinic['name'] }}{{ $clinic['branch'] ? ' · '.$clinic['branch'] : '' }}</strong><br>
        {{ $clinic['location'] }}<br>
        @if ($clinic['phone']){{ $clinic['phone'] }}@endif
        @if ($clinic['phone'] && $clinic['email']) · @endif
        @if ($clinic['email']){{ $clinic['email'] }}@endif
    </td>
</tr></table>
@yield('content')
<div class="foot">{{ $clinic['name'] }} · Generated {{ now($clinic['timezone'])->format('M j, Y g:i A') }} · {{ $title }}</div>
</body>
</html>
