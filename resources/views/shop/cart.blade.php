<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Your cart · {{ $brand['name'] }}</title>
    @include('partials.branch-theme')
    @include('partials.booking-assets')
</head>
<body class="portal">
    @include('partials.booking-header')
    @php($money = fn (int $cents): string => \App\Services\BookingDocuments::money($cents, $settings['currency'] ?? $branch->currency))
    <main class="wrap shop-page">
        <div class="shop-head">
            <div><p class="eyebrow">{{ $branch->name }}</p><h1 class="display display-sm">Your <em>cart</em></h1></div>
            <div class="shop-head-actions">
                <button type="button" class="gift-open" data-gift-open title="Give a gift card">@include('partials.booking-icon', ['name' => 'gift']) <span>Gift card</span></button>
                <a class="btn btn-ghost btn-sm" href="{{ url('/book/'.$branch->slug) }}">@include('partials.booking-icon', ['name' => 'arrow-left']) Keep browsing</a>
            </div>
        </div>
        @if (session('account_success'))<p class="note is-ok" role="status">{{ session('account_success') }}</p>@endif
        @if (session('cart_message'))<p class="note" role="status">{{ session('cart_message') }}</p>@endif
        @php($shopErrors = collect(['cart', 'notes', 'agree', 'quantity', 'type', 'id'])->flatMap(fn (string $field): array => $errors->get($field))->all())
        @if ($shopErrors)<div class="note" role="alert">@foreach ($shopErrors as $error)<div>{{ $error }}</div>@endforeach</div>@endif
        @if ($priced['removed'])<p class="note">Some items are no longer available online and were left out.</p>@endif

        <div class="shop-grid">
            <div>
                <section class="box" aria-labelledby="cart-title">
                    <h2 id="cart-title">In your cart</h2>
                    @if ($priced['lines'])
                        <ul class="cart-lines">
                            @foreach ($priced['lines'] as $line)
                                <li class="cart-line">
                                    <img src="{{ $line['image'] }}" alt="">
                                    <div>
                                        <strong>{{ $line['name'] }}</strong>
                                        <small>{{ $line['detail'] }}</small>
                                        @isset($line['for'])<span class="cart-for">{{ $line['for'] }}</span>@endisset
                                        <div class="cart-qty">
                                            @if (! in_array($line['type'], ['gift_card', 'service'], true))
                                                <form method="post" action="{{ url('/book/'.$branch->slug.'/cart/'.$line['key']) }}" class="inline-form">@csrf @method('PATCH')<input type="hidden" name="quantity" value="{{ $line['quantity'] - 1 }}"><button aria-label="One less">@include('partials.booking-icon', ['name' => 'minus'])</button></form>
                                                <span>{{ $line['quantity'] }}</span>
                                                <form method="post" action="{{ url('/book/'.$branch->slug.'/cart/'.$line['key']) }}" class="inline-form">@csrf @method('PATCH')<input type="hidden" name="quantity" value="{{ $line['quantity'] + 1 }}"><button aria-label="One more" @disabled(isset($line['stock']) && $line['quantity'] >= $line['stock'])>@include('partials.booking-icon', ['name' => 'plus'])</button></form>
                                            @endif
                                            @if ($line['type'] === 'gift_card')
                                                @php($gift = $line['gift'])
                                                <button type="button" class="cart-edit" data-gift-edit="{{ json_encode(['key' => $line['key'], 'kind' => $gift['kind'] ?? 'amount', 'amount' => isset($gift['amount_cents']) ? $gift['amount_cents'] / 100 : null, 'package_id' => $gift['package_id'] ?? null, 'recipient_name' => $gift['recipient_name'] ?? '', 'recipient_email' => $gift['recipient_email'] ?? '', 'recipient_phone' => $gift['recipient_phone'] ?? '', 'message' => $gift['message'] ?? '']) }}">@include('partials.booking-icon', ['name' => 'pen']) Edit</button>
                                            @endif
                                            <form method="post" action="{{ url('/book/'.$branch->slug.'/cart/'.$line['key']) }}" class="inline-form">@csrf @method('DELETE')<button class="cart-remove">Remove</button></form>
                                        </div>
                                    </div>
                                    <div class="cart-price">{{ $money($line['total_cents']) }}</div>
                                </li>
                            @endforeach
                        </ul>
                    @else
                        <p class="box-muted">Your cart is empty. Choose a treatment and a time, or add a package, a product or a gift card.</p>
                        <a class="btn btn-brand btn-sm" style="margin-top:12px" href="{{ url('/book/'.$branch->slug) }}">Book a treatment @include('partials.booking-icon', ['name' => 'arrow-right'])</a>
                    @endif
                </section>

                @if ($products->isNotEmpty())
                    <section class="box" aria-labelledby="products-title">
                        <h2 id="products-title">Skin care to take home</h2>
                        <div class="mini-cards">
                            @foreach ($products as $product)
                                <article class="mini-card">
                                    <img src="{{ $productImage($product->image_path) }}" alt="" loading="lazy">
                                    <div><strong>{{ $product->name }}</strong>@if ($product->description)<small>{{ \Illuminate\Support\Str::limit($product->description, 90) }}</small>@endif<span>{{ $money($product->price_cents) }}</span>
                                        <form method="post" action="{{ url('/book/'.$branch->slug.'/cart') }}">@csrf<input type="hidden" name="type" value="product"><input type="hidden" name="id" value="{{ $product->id }}"><button class="btn btn-ghost btn-sm btn-block">@include('partials.booking-icon', ['name' => 'plus']) Add</button></form>
                                    </div>
                                </article>
                            @endforeach
                        </div>
                    </section>
                @endif

            </div>

            <aside class="box" aria-labelledby="summary-title">
                <h2 id="summary-title">Order summary</h2>
                <dl class="totals">
                    <div><dt>Subtotal</dt><dd>{{ $money($priced['subtotal_cents']) }}</dd></div>
                    <div><dt>Tax ({{ rtrim(rtrim(number_format($priced['tax_percent'], 2), '0'), '.') }}%)</dt><dd>{{ $money($priced['tax_cents']) }}</dd></div>
                    <div class="grand"><dt>Total</dt><dd>{{ $money($priced['total_cents']) }}</dd></div>
                    @if ($giftCard && $priced['lines'])
                        <div><dt>Gift card</dt><dd>− {{ $money($giftCard['use_cents']) }}</dd></div>
                        <div class="grand"><dt>To pay at the clinic</dt><dd>{{ $money($giftCard['pay_cents']) }}</dd></div>
                    @endif
                </dl>
                @if ($priced['lines'])
                    @if ($giftCard)
                        <div class="gift-applied">
                            <span>@include('partials.booking-icon', ['name' => 'gift']) {{ $giftCard['code'] }} · balance {{ $money($giftCard['balance_cents']) }}</span>
                            <form method="post" action="{{ url('/book/'.$branch->slug.'/cart/gift-card') }}" class="inline-form">@csrf @method('DELETE')<button>Remove</button></form>
                        </div>
                    @else
                        <form method="post" action="{{ url('/book/'.$branch->slug.'/cart/gift-card') }}" class="gift-apply">
                            @csrf
                            <label class="sr-only" for="gift-code">Gift card code</label>
                            <input id="gift-code" name="gift_card_code" placeholder="Gift card code" value="{{ old('gift_card_code') }}" autocomplete="off" maxlength="30">
                            <button class="btn btn-ghost btn-sm">Apply</button>
                        </form>
                        @error('gift_card_code')<p class="field-error" role="alert">{{ $message }}</p>@enderror
                    @endif
                    <form method="post" action="{{ url('/book/'.$branch->slug.'/checkout') }}">
                        @csrf
                        @if ($account && $account->isVerified())
                            <p class="box-muted">Ordering as <strong>{{ $account->name }}</strong> · {{ $account->email }}</p>
                            <label class="field" style="margin-top:12px">Note for the clinic (optional)<textarea name="notes" rows="2" maxlength="1000">{{ old('notes') }}</textarea></label>
                            <label class="check"><input type="checkbox" name="agree" value="1" required><span class="check-box">@include('partials.booking-icon', ['name' => 'check', 'stroke' => 2.4])</span><span>I will pay at the clinic. Nothing is charged online.</span></label>
                            <button class="btn btn-brand btn-lg btn-block">Place order @include('partials.booking-icon', ['name' => 'arrow-right'])</button>
                        @else
                            <p class="box-muted">Next, sign in or create your account. Your cart is kept.</p>
                            <button class="btn btn-brand btn-lg btn-block" style="margin-top:14px">Continue to checkout @include('partials.booking-icon', ['name' => 'arrow-right'])</button>
                        @endif
                    </form>
                    <p class="box-muted" style="margin-top:14px;font-size:.85rem">Your visit times are booked when you place the order. Package sessions after the first are booked from your account. Products are picked up at the clinic.</p>
                @endif
            </aside>
        </div>
    </main>
    @include('partials.booking-footer')
    @include('shop.gift-dialog')
</body>
</html>
