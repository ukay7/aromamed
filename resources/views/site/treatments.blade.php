@extends('site.layout')

@section('title', 'Treatments & prices')
@section('description', 'Every treatment at '.$brand['name'].' with its price and length, and packages that save on a course. Book online, pay at the clinic.')

@section('content')
    @include('site.partials.page-header', ['title' => 'Treatments & prices', 'photo' => 'skin', 'slim' => true, 'lede' => 'Prices are per visit. Choose a treatment to see its open times.'])

    {{-- One board: an area of care shows at a time, in short rows, so the whole menu fits a screen. --}}
    @php($allPackages = $packages->flatten(1)->sortBy('name')->values())
    <section class="price-menu">
        <div class="container">
            @if ($categories->isEmpty())
                <p class="aroma-empty">Our online menu opens soon.@if ($brand['phone']) Call <a href="{{ $brand['phone_link'] }}">{{ $brand['phone'] }}</a> to book.@endif</p>
            @else
                <div class="menu-board" data-menu-board>
                    <div class="menu-board__bar">
                        <div class="menu-tabs" role="group" aria-label="Areas of care">
                            @foreach ($categories as $category)
                                <button type="button" class="menu-tab @if ($loop->first) selected @endif" data-menu-filter="{{ $category->slug }}" aria-pressed="{{ $loop->first ? 'true' : 'false' }}">
                                    <img src="{{ $category->image }}" alt="" loading="lazy">
                                    <span>{{ $category->name }}</span>
                                    <small>{{ $category->count }}</small>
                                </button>
                            @endforeach
                            @if ($allPackages->isNotEmpty())
                                <button type="button" class="menu-tab menu-tab--packs" data-menu-filter="packages" aria-pressed="false">
                                    <i class="far fa-tags" aria-hidden="true"></i>
                                    <span>Packages</span>
                                    <small>{{ $allPackages->count() }}</small>
                                </button>
                            @endif
                        </div>
                        <label class="menu-search">
                            <i class="far fa-search" aria-hidden="true"></i>
                            <input type="search" placeholder="Search a treatment" autocomplete="off" data-menu-search aria-label="Search treatments and packages">
                        </label>
                    </div>

                    @foreach ($categories as $category)
                        @php($items = $services->where('category', $category->name))
                        <div class="menu-panel" id="{{ $category->slug }}" data-menu-group="{{ $category->slug }}" @unless ($loop->first) hidden @endunless>
                            <header class="menu-panel__head">
                                <div>
                                    <h2>{{ $category->name }}</h2>
                                    <p>{{ $category->description ?: $category->count.' '.\Illuminate\Support\Str::plural('treatment', $category->count).', from '.$site->money($category->from_cents).' a visit.' }}</p>
                                </div>
                                <a class="menu-panel__book" href="{{ $category->book_url }}">Book {{ \Illuminate\Support\Str::lower($category->name) }} <span class="fas fa-arrow-right" aria-hidden="true"></span></a>
                            </header>
                            <ul class="menu-rows">
                                @foreach ($items as $service)
                                    @php($deal = ($packages->get($service->id) ?? collect())->sortByDesc('save_percent')->first())
                                    <li class="menu-row" data-menu-name="{{ \Illuminate\Support\Str::lower($service->name) }}" @if ($service->description) title="{{ \Illuminate\Support\Str::limit($service->description, 200) }}" @endif>
                                        <div class="menu-row__name">
                                            <h3>{{ $service->short_name }}</h3>
                                            <span><i class="far fa-clock" aria-hidden="true"></i> {{ $service->duration }} min @if ($locations->count() > 1)· {{ $service->branch_name }}@endif</span>
                                        </div>
                                        @if ($deal)
                                            <form class="menu-row__deal" method="post" action="{{ $deal->cart_url }}" data-add-cart>
                                                @csrf
                                                <input type="hidden" name="type" value="package">
                                                <input type="hidden" name="id" value="{{ $deal->id }}">
                                                <button type="submit" title="Add the {{ $deal->sessions }} session package to your cart: {{ $site->money((int) $deal->price_cents) }}@if ($deal->save_percent), save {{ $deal->save_percent }}%@endif">{{ $deal->sessions }} for {{ $site->money((int) $deal->price_cents) }} <i class="far fa-shopping-bag" aria-hidden="true"></i></button>
                                            </form>
                                        @endif
                                        <b class="menu-row__price">{{ $site->money((int) $service->price_cents) }}</b>
                                        <a class="menu-row__book" href="{{ $service->book_url }}" title="Book {{ $service->name }}">Book <span class="fas fa-arrow-right" aria-hidden="true"></span></a>
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                    @endforeach

                    @if ($allPackages->isNotEmpty())
                        <div class="menu-panel" id="packages" data-menu-group="packages" hidden>
                            <header class="menu-panel__head">
                                <div>
                                    <h2>Packages</h2>
                                    <p>Save on a course of sessions. Pay at the clinic, and book each session when it suits you.</p>
                                </div>
                            </header>
                            <ul class="menu-rows">
                                @foreach ($allPackages as $offer)
                                    <li class="menu-row" data-menu-name="{{ \Illuminate\Support\Str::lower($offer->service.' '.$offer->name) }}" @if ($offer->description) title="{{ \Illuminate\Support\Str::limit($offer->description, 200) }}" @endif>
                                        <div class="menu-row__name">
                                            <h3>{{ $offer->service }}</h3>
                                            <span>{{ $offer->sessions }} sessions · {{ $site->money($offer->per_visit_cents) }} a visit · valid {{ $offer->valid_days }} days</span>
                                        </div>
                                        @if ($offer->save_percent)<span class="menu-row__save">Save {{ $offer->save_percent }}%</span>@endif
                                        <b class="menu-row__price">{{ $site->money((int) $offer->price_cents) }}@if ($offer->save_cents)<s>{{ $site->money($offer->full_cents) }}</s>@endif</b>
                                        <form method="post" action="{{ $offer->cart_url }}" data-add-cart>
                                            @csrf
                                            <input type="hidden" name="type" value="package">
                                            <input type="hidden" name="id" value="{{ $offer->id }}">
                                            <button class="menu-row__book" type="submit" title="Add {{ $offer->sessions }} sessions of {{ $offer->service }} to your cart">Add <span class="far fa-shopping-bag" aria-hidden="true"></span></button>
                                        </form>
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                    @endif

                    <p class="menu-board__none" data-menu-none hidden>No treatment matches your search. <button type="button" class="text-link" data-menu-clear>Show the menu</button></p>
                </div>
            @endif
        </div>
    </section>

    @include('site.partials.contact-band', ['categories' => $categories])
@endsection
