@extends('pdf.layout', ['title' => $form['name']])

@php
    $long = fn (?string $value) => $value ? \Carbon\CarbonImmutable::parse($value)->format('F j, Y') : '';
    $answer = function (array $field) use ($answers, $long): string {
        $value = $answers[$field['id']] ?? null;
        $other = $answers[$field['id'].'__other'] ?? null;
        $detail = $answers[$field['id'].'__detail'] ?? null;
        if (is_array($value)) {
            return implode(', ', array_map(fn ($item) => $item === 'Other' && $other ? 'Other: '.$other : $item, $value));
        }
        if ($value === 'Other' && $other) {
            return 'Other: '.$other;
        }
        if ($field['type'] === 'yesno' && $value === 'Yes' && $detail) {
            return 'Yes — '.$detail;
        }
        if ($field['type'] === 'date') {
            return $long($value);
        }

        return (string) $value;
    };
    $kind = match ($form['kind'] ?? null) {
        'consent' => 'Consent form',
        'intake' => 'Intake form',
        default => 'Client form',
    };
@endphp

@section('doc_type', $kind)
@section('doc_number', 'F-'.str_pad((string) $id, 6, '0', STR_PAD_LEFT))
@section('doc_status')
    <span class="pill pill-signed">Signed</span>
@endsection

@section('content')
<div class="form-name serif">{{ $form['name'] }}</div>
<p class="form-intro">Completed and signed by {{ $client['name'] }}. This copy shows the form exactly as it was signed.</p>

<div class="meta"><table><tr>
    <td class="first"><div class="label">Client</div><div class="value">{{ $client['name'] }}</div></td>
    <td><div class="label">Signed on</div><div class="value">{{ $long($signed_at) }}</div></td>
    <td><div class="label">Signed</div><div class="value">{{ $online ? 'Online' : 'At the clinic' }}</div></td>
    @if (! empty($appointment_id))<td><div class="label">Visit</div><div class="value">{{ \App\Services\BookingDocuments::reference((int) $appointment_id) }}</div></td>@endif
    <td><div class="label">Form version</div><div class="value">{{ $version }}</div></td>
</tr></table></div>

@foreach ($form['fields']['sections'] as $sectionIndex => $section)
    <div class="section-title"><span class="count">{{ str_pad((string) ($sectionIndex + 1), 2, '0', STR_PAD_LEFT) }}</span>&nbsp;&nbsp;{{ $section['title'] ?: 'Details' }}</div>
    @php($cells = [])
    @foreach ($section['fields'] as $field)
        @if (in_array($field['type'], ['heading', 'note'], true))
            @php($cells[] = ['wide' => true, 'html' => '<div class="qa-note">'.e($field['label']).'</div>'])
        @else
            @php($text = $answer($field))
            @php($cells[] = ['wide' => $field['width'] === 'full' || in_array($field['type'], ['textarea', 'checkbox', 'agree'], true), 'html' => '<div class="q">'.e($field['label']).'</div><div class="a'.($text === '' ? ' a-blank' : '').'">'.($text === '' ? 'No answer' : nl2br(e($text))).'</div>'])
        @endif
    @endforeach
    <table class="qa">
        @php($open = null)
        @foreach ($cells as $cell)
            @if ($cell['wide'])
                @if ($open)<tr><td>{!! $open !!}</td><td class="right"></td></tr>@php($open = null)@endif
                <tr><td class="wide" colspan="2">{!! $cell['html'] !!}</td></tr>
            @elseif ($open)
                <tr><td>{!! $open !!}</td><td class="right">{!! $cell['html'] !!}</td></tr>@php($open = null)
            @else
                @php($open = $cell['html'])
            @endif
        @endforeach
        @if ($open)<tr><td>{!! $open !!}</td><td class="right"></td></tr>@endif
    </table>
@endforeach

@if ($responses)
    <div class="section-title">Answers</div>
    <div class="a">{!! nl2br(e($responses)) !!}</div>
@endif

@if ($form['content'])
    <div class="consent">
        <div class="label">Acknowledgment &amp; consent</div>
        {!! nl2br(e($form['content'])) !!}
    </div>
@endif

<table class="signature"><tr>
    <td style="width:58%">
        <div class="sign-space">@if ($signature_image)<img src="{{ $signature_image }}" alt="">@endif</div>
        <div class="sign-line"></div>
        <div class="label">Client signature</div>
        <div class="value">{{ $signed_name }}</div>
    </td>
    <td class="last">
        <div class="sign-date">{{ $long($signed_at) }}</div>
        <div class="sign-line"></div>
        <div class="label">Date</div>
        <div class="value">{{ $online ? 'Signed online' : 'Signed at the clinic' }}</div>
    </td>
</tr></table>
@if (! empty($brand['form_footer']))<p class="form-footer">{{ $brand['form_footer'] }}</p>@endif
@endsection
