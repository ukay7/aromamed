@extends('account.layout')
@section('title', $form['name'])
@push('head')
<link rel="stylesheet" href="{{ asset('css/aroma-forms.css') }}?v={{ filemtime(public_path('css/aroma-forms.css')) }}">
@endpush
@section('content')
<div class="acct-head"><div><p class="eyebrow">Signed {{ \Carbon\CarbonImmutable::parse($consent->signed_at)->format('M j, Y g:i A') }}</p><h1 class="display display-sm">{{ $form['name'] }}</h1></div><button class="btn btn-ghost btn-sm" onclick="window.print()">Print</button></div>
<div class="box" data-signed-body></div>
@endsection
@push('scripts')
<script src="{{ asset('js/signature-pad.js') }}?v={{ filemtime(public_path('js/signature-pad.js')) }}"></script>
<script src="{{ asset('js/aroma-forms.js') }}?v={{ filemtime(public_path('js/aroma-forms.js')) }}"></script>
<script>
document.querySelector('[data-signed-body]').innerHTML = window.AromaForms.view(@json($form), @json($answers), { brand: @json($brand), signedName: @json($consent->signed_name), signedAt: @json($consent->signed_at), signature: @json($consent->signature) });
</script>
@endpush
