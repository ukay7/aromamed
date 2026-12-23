<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>{{ $title }}</title>
@php
    $color = fn (?string $value, string $fallback): string => preg_match('/^#[0-9a-fA-F]{6}$/', (string) $value) ? $value : $fallback;
    $accent = $color($clinic['accent'] ?? null, '#ad2f8c');
    $deep = $color($clinic['deep'] ?? null, '#3f1736');
    $mix = function (string $hex, float $share): string {
        [$red, $green, $blue] = array_map('hexdec', str_split(ltrim($hex, '#'), 2));

        return sprintf('#%02x%02x%02x', (int) round(255 - (255 - $red) * $share), (int) round(255 - (255 - $green) * $share), (int) round(255 - (255 - $blue) * $share));
    };
    $tint = $mix($accent, .055);
    $tintStrong = $mix($accent, .13);
    $tintLine = $mix($accent, .2);
    $line = $mix($deep, .13);
    $clinicAddress = implode(', ', $clinic['address'] ?? []) ?: ($clinic['location'] ?? '');
    $clinicContact = array_filter([$clinic['phone'] ?? null, $clinic['email'] ?? null, $clinic['website'] ?? null, ! empty($clinic['tax_number']) ? 'HST / GST '.$clinic['tax_number'] : null]);
@endphp
<style>
    @page { margin: 58px 58px 88px; }
    body { margin: 0; font-family: Helvetica, 'DejaVu Sans', sans-serif; font-size: 9.5px; line-height: 1.5; color: #2b2229; }
    table { width: 100%; border-collapse: collapse; }
    td, th { vertical-align: top; }
    p { margin: 0; }
    .serif { font-family: Times, 'DejaVu Serif', serif; }
    .muted { color: #85777f; }
    .num { text-align: right; white-space: nowrap; }
    .nowrap { white-space: nowrap; }

    .band { position: fixed; top: -58px; left: -58px; right: -58px; height: 7px; background: {{ $deep }}; }
    .band-accent { position: fixed; top: -51px; left: -58px; right: -58px; height: 2px; background: {{ $accent }}; }
    .page-foot { position: fixed; bottom: -64px; left: 0; right: 0; padding-top: 9px; border-top: 1px solid {{ $line }}; font-size: 7.2px; line-height: 1.6; color: #8d8089; }
    .page-foot .clinic-name { font-weight: bold; color: #4e434a; }
    .page-foot .right { width: 34%; text-align: right; }
    .page-count:after { content: "Page " counter(page) " of {{ max(1, (int) ($page_count ?? 1)) }}"; }

    .masthead td { vertical-align: middle; }
    .masthead .logo { width: 60px; }
    .masthead .logo img { height: 52px; }
    .brand-name { font-size: 23px; line-height: 1.1; color: {{ $deep }}; }
    .brand-tagline { margin-top: 5px; font-size: 6.8px; font-weight: bold; letter-spacing: 1.9px; text-transform: uppercase; color: {{ $accent }}; }
    .doc { text-align: right; }
    .doc-type { font-size: 7.4px; font-weight: bold; letter-spacing: 2.2px; text-transform: uppercase; color: {{ $accent }}; }
    .doc-number { margin: 3px 0 7px; font-size: 19px; font-weight: bold; letter-spacing: .4px; color: #2b2229; }
    .rule { height: 0; margin: 20px 0 24px; border-top: 1px solid {{ $line }}; }

    .label { font-size: 6.8px; font-weight: bold; letter-spacing: 1.5px; text-transform: uppercase; color: #9b8c96; }
    .value { margin-top: 3px; font-size: 10px; font-weight: bold; color: #2b2229; }
    .value-accent { color: {{ $accent }}; }

    .pill { display: inline-block; padding: 3px 10px; border-radius: 9px; font-size: 6.8px; font-weight: bold; letter-spacing: 1.3px; text-transform: uppercase; }
    .pill-confirmed { background: {{ $tintStrong }}; color: {{ $accent }}; }
    .pill-paid, .pill-signed { background: #e2f1e7; color: #2c6a47; }
    .pill-due { background: #fbecd8; color: #8a5524; }
    .pill-done { background: #e6edf6; color: #36557f; }
    .pill-cancelled { background: #efebee; color: #75686f; }

    .hello { font-size: 23px; line-height: 1.2; color: {{ $deep }}; }
    .lede { margin: 5px 0 20px; font-size: 10px; color: #6f626b; }

    .meta { padding: 12px 16px; border-radius: 8px; background: {{ $tint }}; }
    .meta td { padding: 0 14px; border-left: 1px solid {{ $tintLine }}; }
    .meta td.first { padding-left: 0; border-left: 0; }

    .parties { margin-top: 24px; }
    .parties td { padding-right: 22px; line-height: 1.6; color: #4e434a; }
    .parties td.last { padding-right: 0; }
    .parties .name { margin: 4px 0 1px; font-size: 11px; font-weight: bold; color: #2b2229; }
    .facts { width: auto; margin-top: 4px; }
    .facts td { padding: 0 12px 1px 0; color: #2b2229; }
    .facts td.key { color: #85777f; }

    .visit { padding: 16px 18px 15px; border: 1px solid {{ $tintLine }}; border-radius: 10px; background: {{ $tint }}; }
    .visit-name { margin: 4px 0 2px; font-size: 15px; font-weight: bold; color: #2b2229; }
    .visit-sub { font-size: 8.5px; color: {{ $accent }}; }
    .visit-facts { margin-top: 13px; }
    .visit-facts td { padding: 11px 14px 0; border-top: 1px solid {{ $tintLine }}; }
    .visit-facts td.first { padding-left: 0; }

    .items { margin-top: 26px; }
    .items th { padding: 0 10px 7px; border-bottom: 1.5px solid {{ $deep }}; font-size: 6.8px; font-weight: bold; letter-spacing: 1.4px; text-align: left; text-transform: uppercase; color: {{ $deep }}; }
    .items td { padding: 10px; border-bottom: 1px solid {{ $line }}; }
    .items th.first, .items td.first { padding-left: 0; }
    .items th.last, .items td.last { padding-right: 0; }
    .items th.num { text-align: right; }
    .items tr { page-break-inside: avoid; }
    .item-name { font-size: 10px; font-weight: bold; color: #2b2229; }
    .item-sub { margin-top: 2px; font-size: 8px; color: #85777f; }

    .summary { margin-top: 18px; page-break-inside: avoid; }
    .totals td { padding: 4px 12px; color: #4e434a; }
    .totals td.num { color: #2b2229; }
    .totals tr.total td { padding: 9px 12px; background: {{ $deep }}; font-size: 11.5px; font-weight: bold; color: #ffffff; }
    .totals tr.gap td { padding-top: 9px; }
    .totals tr.balance td { padding-top: 7px; padding-bottom: 7px; border-bottom: 1px solid {{ $line }}; font-size: 11px; font-weight: bold; color: #2b2229; }
    .totals tr.balance-due td { color: {{ $accent }}; }
    .totals tr.after td { padding-top: 7px; font-size: 8px; color: #85777f; }

    .callout { padding: 12px 14px; border-left: 3px solid {{ $accent }}; background: {{ $tint }}; color: #4e434a; }
    .callout-title { margin-bottom: 3px; font-size: 10.5px; font-weight: bold; color: #2b2229; }
    .callout-paid { border-left-color: #3d8b5f; background: #eef7f1; }
    .callout-paid .callout-title { color: #2c6a47; }
    .callout-due { border-left-color: #c98a35; background: #fdf5e9; }
    .callout-due .callout-title { color: #7d4d1c; }

    .section-title { margin: 26px 0 10px; padding-bottom: 6px; border-bottom: 1px solid {{ $line }}; font-size: 7.4px; font-weight: bold; letter-spacing: 1.6px; text-transform: uppercase; color: {{ $deep }}; page-break-after: avoid; }
    .section-title .count { color: {{ $accent }}; }
    .checklist td { padding: 0 0 7px; color: #4e434a; }
    .checklist td.tick { width: 16px; font-weight: bold; color: {{ $accent }}; }
    .note { margin-top: 18px; padding: 11px 14px; border-radius: 6px; background: #f8f5f7; color: #4e434a; }
    .note .label { margin-bottom: 3px; }

    .form-name { font-size: 23px; line-height: 1.2; color: {{ $deep }}; }
    .form-intro { margin: 4px 0 16px; font-size: 9.5px; color: #6f626b; }
    .qa td { width: 50%; padding: 0 14px 11px 0; }
    .qa td.right { padding: 0 0 11px 14px; }
    .qa td.wide { width: 100%; padding: 0 0 11px; }
    .q { font-size: 8px; color: #85777f; }
    .a { margin-top: 2px; padding-bottom: 4px; border-bottom: 1px solid {{ $line }}; font-size: 10px; color: #2b2229; }
    .a-blank { font-style: italic; color: #b4a6af; }
    .qa-note { font-size: 8.5px; font-style: italic; color: #6f626b; }
    .consent { margin-top: 22px; padding: 14px 16px; border: 1px solid {{ $tintLine }}; border-radius: 8px; background: {{ $tint }}; font-size: 9px; line-height: 1.65; color: #4e434a; page-break-inside: avoid; }
    .consent .label { margin-bottom: 5px; color: {{ $deep }}; }
    .signature { margin-top: 30px; page-break-inside: avoid; }
    .signature td { padding-right: 34px; }
    .signature td.last { padding-right: 0; }
    .sign-space { height: 58px; }
    .sign-space img { height: 56px; }
    .sign-date { height: 20px; padding-top: 38px; font-size: 11px; color: #2b2229; }
    .sign-line { margin: 2px 0 6px; border-top: 1px solid #2b2229; }
    .form-footer { margin-top: 24px; text-align: center; font-size: 8.5px; font-style: italic; color: #85777f; }

    .closing { margin-top: 30px; font-size: 14px; font-style: italic; color: {{ $accent }}; }
    .closing-sub { margin-top: 4px; font-size: 8.5px; color: #85777f; }
</style>
</head>
<body>
<div class="band"></div>
<div class="band-accent"></div>
<div class="page-foot"><table><tr>
    <td><span class="clinic-name">{{ ($clinic['legal_name'] ?? null) ?: $clinic['name'] }}</span>@if ($clinicAddress) · {{ $clinicAddress }}@endif<br>{{ implode(' · ', $clinicContact) }}</td>
    <td class="right">{{ $title }}<br><span class="page-count"></span></td>
</tr></table></div>

<table class="masthead"><tr>
    @if (! empty($clinic['logo']))<td class="logo"><img src="{{ $clinic['logo'] }}" alt=""></td>@endif
    <td>
        <div class="brand-name serif">{{ $clinic['name'] }}</div>
        @if (! empty($clinic['tagline']))<div class="brand-tagline">{{ $clinic['tagline'] }}</div>@endif
    </td>
    <td class="doc">
        <div class="doc-type">@yield('doc_type')</div>
        <div class="doc-number">@yield('doc_number')</div>
        @yield('doc_status')
    </td>
</tr></table>
<div class="rule"></div>

@yield('content')
@yield('closing')
</body>
</html>
