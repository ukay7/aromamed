@php($photos = \App\Services\SiteCatalog::PHOTOS)
<section class="contact theme-contact" id="contact">
    <div class="contact-visual"><img src="{{ asset($photos['calm']) }}" alt="A calm moment after a facial" loading="lazy"></div>
    <div class="wrap contact-layout">
        <div class="contact-content">
            <p class="section-title__tagline">We’d love to meet you</p>
            <h2 class="section-title__title">Your next chapter<br>starts with a visit.</h2>
            <p>Tell us what you would like to change. Pick a treatment to see its open times, or ask us anything first.</p>
            @if ($categories->isNotEmpty())
                <label for="treatment-interest">I’m interested in</label>
                <select class="ignore" id="treatment-interest" data-interest>
                    <option value="" data-book="{{ $bookUrl }}">Help me choose a treatment</option>
                    @foreach ($categories as $category)
                        <option value="{{ $category->name }}" data-book="{{ $category->book_url }}">{{ $category->name }}</option>
                    @endforeach
                </select>
            @endif
            <div class="contact-actions">
                <a class="thm-btn" href="{{ $bookUrl }}" data-interest-book>See open times <span class="fas fa-arrow-right" aria-hidden="true"></span></a>
                @if ($brand['email'])
                    <a class="text-link" href="mailto:{{ $brand['email'] }}" data-interest-email data-email="{{ $brand['email'] }}" data-clinic="{{ $brand['name'] }}">Email us <span class="fas fa-arrow-right" aria-hidden="true"></span></a>
                @endif
                @if ($brand['phone'])
                    <a class="text-link" href="{{ $brand['phone_link'] }}">Call {{ $brand['phone'] }} <span class="fas fa-arrow-right" aria-hidden="true"></span></a>
                @endif
            </div>
            <ul class="contact-facts">
                @if ($brand['address'])<li><i class="far fa-map-marker-alt" aria-hidden="true"></i> {{ implode(', ', $brand['address']) }}</li>@endif
                @foreach ($hours as $row)<li><i class="far fa-clock" aria-hidden="true"></i> {{ $row['days'] }}: {{ $row['hours'] }}</li>@endforeach
            </ul>
        </div>
    </div>
</section>
