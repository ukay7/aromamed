<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $page->title }} · Aroma Med Spa</title>
    @include('partials.branch-theme')
    <link rel="stylesheet" href="{{ asset('css/booking.css') }}">
</head>
<body class="portal">
    @include('partials.booking-header')
    <main class="wrap">
        <article class="info-page">
            <a href="{{ url('/book/'.$branchSlug) }}">← Back to treatments</a>
            <h1>{{ $page->title }}</h1>
            <div class="terms">{{ $page->content }}</div>
            <a class="primary" href="{{ url('/book/'.$branchSlug) }}">Book a visit →</a>
        </article>
    </main>
</body>
</html>
