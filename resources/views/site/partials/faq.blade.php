{{-- The questions come from Website FAQs in the workspace. With none active, the block is left out. --}}
@if ($faqs)
    <section class="section faq" id="faq">
        <div class="wrap faq-grid">
            <div>
                <p class="section-title__tagline">Good to know</p>
                <h2 class="section-title__title">Questions,<br>answered.</h2>
                <p>Something else on your mind?<br>We are a call or an email away.</p>
                @if ($brand['phone'])
                    <a class="text-link" href="{{ $brand['phone_link'] }}">Call {{ $brand['phone'] }} <span aria-hidden="true">↗</span></a>
                @endif
            </div>
            <div class="faq-list">
                @foreach ($faqs as $faq)
                    <details @if ($loop->first) open @endif>
                        <summary>{{ $faq['question'] }}</summary>
                        <p>{{ $faq['answer'] }}</p>
                    </details>
                @endforeach
            </div>
        </div>
    </section>
@endif
