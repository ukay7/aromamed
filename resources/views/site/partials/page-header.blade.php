<section class="page-header @if ($slim ?? false) page-header--slim @endif">
    <div class="page-header__bg" style="background-image: url({{ asset(\App\Services\SiteCatalog::PHOTOS[$photo ?? 'facial']) }});"></div>
    <div class="shape1 float-bob-y"><img src="{{ asset('site/images/shapes/page-header-shape1.png') }}" alt=""></div>
    <div class="shape2 float-bob-y"><img src="{{ asset('site/images/shapes/page-header-shape2.png') }}" alt=""></div>
    <div class="container">
        <div class="page-header__inner">
            <h1 class="page-header__title">{{ $title }}</h1>
            @isset($lede)<p class="page-header__lede">{{ $lede }}</p>@endisset
            <div class="thm-breadcrumb__inner">
                <ul class="thm-breadcrumb">
                    <li><a href="{{ url('/') }}">Home</a></li>
                    <li><span>//</span></li>
                    <li>{{ $title }}</li>
                </ul>
            </div>
        </div>
    </div>
</section>
