@extends('pdf.layout', ['title' => $form['name']])

@section('content')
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
@endphp
<style>
    .form-title { margin: 20px 0 4px; font-family: 'DejaVu Serif', serif; font-size: 20px; }
    .section { margin-top: 16px; }
    .section h2 { margin: 0 0 6px; font-family: 'DejaVu Serif', serif; font-size: 14px; color: #8f2873; border-bottom: 1px solid #ead2e2; padding-bottom: 3px; }
    .qa { width: 100%; border-collapse: collapse; }
    .qa td { width: 50%; padding: 5px 8px 5px 0; vertical-align: top; }
    .q { font-size: 9px; color: #7d6577; }
    .a { display: block; min-height: 14px; border-bottom: 1px solid #e7dfe3; padding: 2px 0; }
    .blank { color: #b3a2ad; font-style: italic; }
    .terms { margin-top: 16px; padding: 10px 12px; background: #fcf5f9; font-size: 10px; color: #4b3546; }
    .sign { width: 100%; margin-top: 18px; }
    .sign td { width: 50%; vertical-align: bottom; padding-right: 14px; }
    .sign img { height: 60px; }
    .closing { margin-top: 16px; text-align: center; font-weight: bold; font-style: italic; font-size: 10px; color: #7d6577; }
</style>
<h1 class="form-title">{{ $form['name'] }}</h1>
<span class="muted">{{ $client['name'] }} · Signed {{ $long($signed_at) }}{{ $online ? ' online' : ' at the clinic' }} · Version {{ $version }}</span>

@foreach ($form['fields']['sections'] as $section)
    <div class="section">
        @if ($section['title'])<h2>{{ $section['title'] }}</h2>@endif
        @php($cells = [])
        @foreach ($section['fields'] as $field)
            @if (in_array($field['type'], ['heading', 'note'], true))
                @php($cells[] = ['wide' => true, 'html' => '<span class="q">'.e($field['label']).'</span>'])
            @else
                @php($text = $answer($field))
                @php($cells[] = ['wide' => $field['width'] === 'full' || in_array($field['type'], ['textarea', 'checkbox', 'agree'], true), 'html' => '<span class="q">'.e($field['label']).'</span><span class="a'.($text === '' ? ' blank' : '').'">'.($text === '' ? 'No answer' : nl2br(e($text))).'</span>'])
            @endif
        @endforeach
        <table class="qa">
            @php($open = null)
            @foreach ($cells as $cell)
                @if ($cell['wide'])
                    @if ($open)<tr><td>{!! $open !!}</td><td></td></tr>@php($open = null)@endif
                    <tr><td colspan="2">{!! $cell['html'] !!}</td></tr>
                @elseif ($open)
                    <tr><td>{!! $open !!}</td><td>{!! $cell['html'] !!}</td></tr>@php($open = null)
                @else
                    @php($open = $cell['html'])
                @endif
            @endforeach
            @if ($open)<tr><td>{!! $open !!}</td><td></td></tr>@endif
        </table>
    </div>
@endforeach

@if ($responses)
    <div class="section"><h2>Answers</h2><span class="a">{!! nl2br(e($responses)) !!}</span></div>
@endif
@if ($form['content'])
    <div class="terms"><strong>Acknowledgment &amp; Consent</strong><br>{!! nl2br(e($form['content'])) !!}</div>
@endif
<table class="sign"><tr>
    <td><span class="q">Client signature</span><br>@if ($signature_image)<img src="{{ $signature_image }}" alt="">@endif<span class="a">{{ $signed_name }}</span></td>
    <td><span class="q">Date</span><span class="a">{{ $long($signed_at) }}</span></td>
</tr></table>
@if ($brand['form_footer'])<p class="closing">{{ $brand['form_footer'] }}</p>@endif
@endsection
