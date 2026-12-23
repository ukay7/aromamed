@extends('site.layout')

@section('title', 'Shop')
@section('description', 'Skin care products chosen by the '.$brand['name'].' team. Add to your cart and collect at the clinic.')

@section('content')
    @include('site.partials.page-header', ['title' => 'Shop', 'photo' => 'roller', 'lede' => 'Home care chosen by our team. Order online, pay and collect at the clinic.'])

    <section class="section shop-section">
        <div class="container">
            @if ($products->isEmpty())
                <div class="empty-state">
                    <p>Our online shop is being stocked. Ask us about home care at your next visit.</p>
                    <a class="thm-btn" href="{{ url('/treatments') }}">See treatments <span class="fas fa-arrow-right" aria-hidden="true"></span></a>
                </div>
            @else
                <div class="shop-toolbar">
                    <p data-product-count aria-live="polite">Showing {{ $products->count() }} {{ \Illuminate\Support\Str::plural('product', $products->count()) }}</p>
                    <div>
                        <label for="product-search">Search</label>
                        <input id="product-search" class="shop-search" type="search" placeholder="Search products…" data-product-search>
                    </div>
                </div>
                <div class="product-grid">
                    @foreach ($products as $product)
                        <article class="product-card shop-card wow fadeInUp" data-product-name="{{ \Illuminate\Support\Str::lower($product->name.' '.$product->description) }}">
                            <div class="shop-card__img">
                                <img src="{{ $product->image }}" alt="{{ $product->name }}" loading="lazy">
                                @if ($product->stock <= 3)<span class="shop-card__tag">Only {{ $product->stock }} left</span>@endif
                            </div>
                            <div class="shop-card__body">
                                <h3 class="theme-product-title">{{ $product->name }}</h3>
                                @if ($product->description)<p>{{ \Illuminate\Support\Str::limit($product->description, 120) }}</p>@endif
                                <div class="shop-card__foot">
                                    <span class="shop-card__price">{{ $site->money((int) $product->price_cents) }}</span>
                                    <form method="post" action="{{ $product->cart_url }}" data-add-cart>
                                        @csrf
                                        <input type="hidden" name="type" value="product">
                                        <input type="hidden" name="id" value="{{ $product->id }}">
                                        <button class="thm-btn shop-card__add" type="submit">Add to cart <span class="far fa-shopping-bag" aria-hidden="true"></span></button>
                                    </form>
                                </div>
                            </div>
                        </article>
                    @endforeach
                </div>
                <div class="empty-state" data-product-empty hidden><p>No products match your search.</p></div>
            @endif
        </div>
    </section>
@endsection
