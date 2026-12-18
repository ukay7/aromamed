@extends('account.layout')
@section('title', 'Gift cards')
@section('content')
@php
    $received = $cards->where('received', true);
    $bought = $cards->where('bought', true)->where('received', false);
    $state = function (object $card): array {
        return match (true) {
            $card->status === 'pending' => ['Active once paid', 'is-warn'],
            $card->status === 'used' => [$card->kind === 'package' ? 'Added to packages' : 'Fully used', 'is-off'],
            $card->expired => ['Expired', 'is-off'],
            default => ['Ready to use', 'is-ok'],
        };
    };
@endphp
<div class="acct-head"><div><p class="eyebrow">My account</p><h1 class="display display-sm">Gift <em>cards</em></h1></div></div>

<section class="box">
    <h2>Have a gift card code?</h2>
    <p class="box-muted">Add it here to keep it with your account. Cards sent to your email or phone show up on their own.</p>
    <form method="post" action="{{ url('/account/gift-cards') }}" class="gift-apply" style="max-width:460px">
        @csrf
        <label class="sr-only" for="claim-code">Gift card code</label>
        <input id="claim-code" name="code" placeholder="AROMA-XXXX-XXXX" value="{{ old('code') }}" autocomplete="off" maxlength="30" required>
        <button class="btn btn-brand btn-sm">Add card</button>
    </form>
</section>

<section class="box">
    <h2>Cards for you</h2>
    @if ($received->isEmpty())
        <p class="box-muted">No gift cards yet.</p>
    @else
        <ul class="list gift-list">
            @foreach ($received as $card)
                @php([$label, $tone] = $state($card))
                <li>
                    <span class="gift-badge">@include('partials.booking-icon', ['name' => 'gift'])</span>
                    <span class="grow">
                        <strong>{{ $card->kind === 'package' ? $card->package : $money($card->initial_cents).' gift card' }}</strong>
                        <small>
                            @if ($card->status === 'pending') Code shows once it is paid @else <b class="gift-code">{{ \App\Services\GiftCards::pretty($card->code) }}</b> @endif
                            @if ($card->kind === 'amount' && $card->status !== 'pending') · {{ $money($card->balance_cents) }} left @endif
                            @if ($card->from) · from {{ $card->from }} @endif
                            · {{ $card->branch }}@if ($card->expires_on) · use by {{ \Carbon\CarbonImmutable::parse($card->expires_on)->format('M j, Y') }}@endif
                        </small>
                        @if ($card->message)<small class="gift-message">“{{ $card->message }}”</small>@endif
                    </span>
                    <span class="pill {{ $tone }}">{{ $label }}</span>
                    @if ($card->status === 'active' && ! $card->expired)
                        @if ($card->kind === 'package')
                            <form method="post" action="{{ url('/account/gift-cards/'.$card->id.'/redeem') }}" class="inline-form">@csrf<button class="btn btn-brand btn-sm">Add to my packages</button></form>
                        @else
                            <a class="btn btn-ghost btn-sm" href="{{ url('/book/'.\Illuminate\Support\Facades\DB::table('branches')->where('id', $card->branch_id)->value('slug')) }}" title="Type the code in your cart, or show it at the clinic">Use it</a>
                        @endif
                    @endif
                </li>
            @endforeach
        </ul>
        <p class="box-muted gift-how">To use an amount card, type its code in your cart before you order, or show it at the clinic when you pay.</p>
    @endif
</section>

@if ($bought->isNotEmpty())
    <section class="box">
        <h2>Cards you gave</h2>
        <ul class="list gift-list">
            @foreach ($bought as $card)
                @php([$label, $tone] = $state($card))
                <li>
                    <span class="gift-badge">@include('partials.booking-icon', ['name' => 'gift'])</span>
                    <span class="grow">
                        <strong>{{ $card->kind === 'package' ? $card->package : $money($card->initial_cents).' gift card' }} · for {{ $card->recipient_name }}</strong>
                        <small>
                            @if ($card->status === 'pending') Code shows once it is paid at the clinic @else <b class="gift-code">{{ \App\Services\GiftCards::pretty($card->code) }}</b> · give this code to {{ $card->recipient_name }} @endif
                            @if ($card->recipient_email) · sent to {{ $card->recipient_email }} @endif
                        </small>
                    </span>
                    <span class="pill {{ $tone }}">{{ $label }}</span>
                </li>
            @endforeach
        </ul>
    </section>
@endif
@endsection
