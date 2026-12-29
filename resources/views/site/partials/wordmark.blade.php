{{--
    The logo and the clinic's name, linked to the home page, or to the booking page while the website's own
    pages are closed ($homeUrl). $label names the link for screen readers when the header shows it.
--}}
@php($nameParts = explode(' ', trim($brand['name']), 2))
<a class="wordmark" href="{{ $homeUrl ?? url('/') }}" @isset($label) aria-label="{{ $label }}" @endisset>
    <img class="brand-logo" src="{{ $brand['logo_url'] }}" alt="" width="40" height="48">
    <span>{{ $nameParts[0] }}@if (isset($nameParts[1]))<span class="brand-small">{{ $nameParts[1] }}</span>@endif</span>
</a>
