<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $page->title }} · Aroma Med Spa</title>
    @include('partials.branch-theme')
    @include('partials.booking-assets')
</head>
<body class="portal">
    @include('partials.booking-header')
    <main class="wrap">
        <article class="info-page" data-rise>
            <a class="back-link" href="{{ url('/book/'.$branchSlug) }}">@include('partials.booking-icon', ['name' => 'arrow-left']) Back to treatments</a>
            <h1 class="display display-xl">{{ $page->title }}</h1>
            <div class="terms terms-page">{{ $page->content }}</div>
            <a class="btn btn-brand btn-lg" href="{{ url('/book/'.$branchSlug) }}">Book a visit @include('partials.booking-icon', ['name' => 'arrow-right'])</a>
        </article>
    </main>
    @include('partials.booking-footer')
</body>
</html>
