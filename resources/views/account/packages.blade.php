@extends('account.layout')
@section('title', 'Packages')
@section('content')
<div class="acct-head"><div><p class="eyebrow">My account</p><h1 class="display display-sm">My <em>packages</em></h1></div></div>
<section class="box">
    @if ($packages->isEmpty())<p class="box-muted">No packages yet. A package gives you several sessions of one treatment for a better price.</p>@endif
    <ul class="list">@foreach ($packages as $package)<li><span class="grow"><strong>{{ $package->name }}</strong>
        <span class="dots" aria-label="{{ $package->sessions_used }} used, {{ $package->booked }} booked, {{ $package->left }} left">@for ($i = 0; $i < $package->sessions_total; $i++)<i class="{{ $i < $package->sessions_used ? 'is-used' : ($i < $package->sessions_used + $package->booked ? 'is-booked' : '') }}"></i>@endfor</span>
        <small>{{ $package->sessions_used }} of {{ $package->sessions_total }} used · {{ $package->booked }} booked · {{ $package->left }} left · use by {{ \Carbon\CarbonImmutable::parse($package->expires_on)->format('M j, Y') }}</small></span>
        @if ($package->expired)<span class="pill is-off">Expired</span>@elseif ($package->left > 0)<a class="btn btn-brand btn-sm" href="{{ url('/account/schedule?package='.$package->id) }}">Book session {{ $package->sessions_used + $package->booked + 1 }}</a>@else<span class="pill is-ok">All booked</span>@endif
    </li>@endforeach</ul>
</section>
@endsection
