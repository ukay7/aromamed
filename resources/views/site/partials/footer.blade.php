{{--
    The foot of every public page: the clinic in a line, the pages, where to find it with its hours, and how
    to reach it. Shown by the website's own pages and by the booking, cart and account pages.
    While the website's own pages are closed ($website is false) the "Explore" list of pages is left out.
    Needs what SiteCatalog::chrome() gives. $top is where "Back to top" leads, the page's main part unless told.
--}}
<footer class="site-foot">
    <div class="wrap">
        <div @class(['footer-main', 'footer-main--booking' => ! $website])>
            <div>
                @include('site.partials.wordmark')
                <p>{{ $brand['tagline'] ?: 'Laser, skin and body care.' }}<br>Book online, pay at the clinic.</p>
                <span class="footer-tag">LASER · SKIN · BODY</span>
                @if ($brand['social'])
                    <div class="footer-social">
                        @foreach ($brand['social'] as $social)
                            <a href="{{ $social['url'] }}" target="_blank" rel="noopener" title="{{ $social['label'] }}" aria-label="{{ $social['label'] }}">
                                <i class="fab fa-{{ ['instagram' => 'instagram', 'facebook' => 'facebook-f', 'tiktok' => 'tiktok', 'youtube' => 'youtube', 'whatsapp' => 'whatsapp', 'google_reviews' => 'google'][$social['key']] ?? 'link' }}" aria-hidden="true"></i>
                            </a>
                        @endforeach
                    </div>
                @endif
            </div>
            @if ($website)
                <div>
                    <h3>Explore</h3>
                    <a href="{{ url('/about') }}">About us</a>
                    <a href="{{ url('/treatments') }}">Treatments &amp; prices</a>
                    <a href="{{ url('/treatments') }}#packages">Packages</a>
                    <a href="{{ $giftUrl }}">Gift cards</a>
                    @if ($hasShop)<a href="{{ url('/shop') }}">Shop</a>@endif
                    <a href="{{ url('/contact') }}">Contact</a>
                    <a href="{{ $accountLink['url'] }}">{{ $accountLink['label'] }}</a>
                </div>
            @endif
            <div>
                <h3>Visit us</h3>
                @if ($brand['address'])
                    <p>@foreach ($brand['address'] as $line){{ $line }}@if (! $loop->last)<br>@endif @endforeach</p>
                    @if ($directions)<a class="footer-direction" href="{{ $directions }}" target="_blank" rel="noopener noreferrer">Get directions ↗</a>@endif
                @endif
                @foreach ($hours as $row)
                    <p class="footer-hours"><span>{{ $row['days'] }}</span> {{ $row['hours'] }}</p>
                @endforeach
            </div>
            <div>
                <h3>Let’s connect</h3>
                @if ($brand['phone'])<a href="{{ $brand['phone_link'] }}">{{ $brand['phone'] }}</a>@endif
                @if ($brand['email'])<a href="mailto:{{ $brand['email'] }}">{{ $brand['email'] }}</a>@endif
                <p>Book any time online. Pay at the clinic after your visit.</p>
                <a class="thm-btn footer-book" href="{{ $bookUrl }}">Book a visit <span class="fas fa-arrow-right" aria-hidden="true"></span></a>
            </div>
        </div>
        <div class="footer-bottom">
            <p>© {{ now()->year }} {{ $brand['legal_name'] }}. All rights reserved.</p>
            <div class="footer-bottom-links">
                @foreach ($pages as $sitePage)
                    <a href="{{ $sitePage->url }}">{{ $sitePage->title }}</a>
                @endforeach
                <a href="{{ $top ?? '#main' }}">Back to top ↑</a>
            </div>
        </div>
    </div>
</footer>
