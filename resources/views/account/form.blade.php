@extends('account.layout')
@section('title', $form['name'])
@push('head')
<link rel="stylesheet" href="{{ asset('css/aroma-forms.css') }}?v={{ filemtime(public_path('css/aroma-forms.css')) }}">
@endpush
@section('content')
<form method="post" action="{{ url('/account/forms/'.$form['id']) }}" class="box" data-account-form>
    @csrf
    <input type="hidden" name="version" value="{{ $form['version'] }}">
    <input type="hidden" name="client" value="{{ $client->id }}">
    @if ($visit)<input type="hidden" name="appointment_id" value="{{ $visit }}">@endif
    <div data-form-body></div>
    <div style="display:flex;gap:10px;justify-content:flex-end;margin-top:18px"><a class="btn btn-ghost" href="{{ url('/account/forms') }}">Cancel</a><button class="btn btn-brand">Sign and send @include('partials.booking-icon', ['name' => 'check'])</button></div>
</form>
@endsection
@push('scripts')
<script src="{{ asset('js/signature-pad.js') }}?v={{ filemtime(public_path('js/signature-pad.js')) }}"></script>
<script src="{{ asset('js/aroma-forms.js') }}?v={{ filemtime(public_path('js/aroma-forms.js')) }}"></script>
<script>
(() => {
    const form = document.querySelector('[data-account-form]');
    const body = form.querySelector('[data-form-body]');
    body.innerHTML = window.AromaForms.render(@json($form), { brand: @json($brand), prefill: @json($prefill), answers: @json(old('answers', [])) });
    window.AromaForms.bind(body);
})();
</script>
@endpush
