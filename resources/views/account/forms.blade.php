@extends('account.layout')
@section('title', 'Forms')
@section('content')
<div class="acct-head"><div><p class="eyebrow">My account</p><h1 class="display display-sm">My <em>forms</em></h1><p class="box-muted">Fill your forms at home before you come. It saves time at the clinic.</p></div></div>
<section class="box"><h2>To fill</h2>
    @if (! count($pending))<p class="box-muted">Nothing to fill right now.</p>@endif
    <ul class="list">@foreach ($pending as $form)<li><span class="grow"><strong>{{ $form['name'] }}</strong>@if ($form['visit'])<small>For {{ $form['visit'] }}</small>@endif</span><a class="btn btn-brand btn-sm" href="{{ url('/account/forms/'.$form['template_id'].'?client='.$form['client_id'].($form['appointment_id'] ? '&visit='.$form['appointment_id'] : '')) }}">@include('partials.booking-icon', ['name' => 'pen']) Fill and sign</a></li>@endforeach</ul>
</section>
<section class="box"><h2>Signed</h2>
    @if ($signed->isEmpty())<p class="box-muted">No signed forms yet.</p>@endif
    <ul class="list">@foreach ($signed as $form)<li><span class="grow"><strong>{{ $form->name }}</strong><small>Signed {{ \Carbon\CarbonImmutable::parse($form->signed_at)->format('M j, Y g:i A') }}</small></span><a class="btn btn-ghost btn-sm" href="{{ url('/account/signed/'.$form->id) }}">View</a></li>@endforeach</ul>
</section>
@endsection
