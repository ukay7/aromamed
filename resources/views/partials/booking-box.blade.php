{{--
    The one-page booking box with the cart beside it. The website shows it to clients; staff use the same box at
    the desk, where $desk carries the client being booked and what only staff may choose. Needs $branch, $services,
    $packages, $products, $settings, $account, $people and $cart; $desk is null on the website.
--}}
            {{--
                The whole booking on one screen: a box with a tab for each area of care, packages and gift cards,
                where the client picks a treatment, a time and who it is for, and the cart beside it fills as they add.
            --}}
            @php
                $currency = $settings['currency'] ?? $branch->currency;
                $money = fn (int $cents): string => \App\Services\BookingDocuments::shortMoney($cents, $currency);
                $groups = $services->groupBy(fn (object $service): string => $service->category_name ?: 'Treatments');
                $shortName = fn (object $service): string => trim((string) preg_replace('/^'.preg_quote((string) $service->category_name, '/').'\s*[–-]\s*/u', '', $service->name)) ?: $service->name;
                $optionLabel = fn (object $service): string => $shortName($service).(str_contains($service->name, $service->duration.' min') ? '' : ' · '.$service->duration.' min').' · '.$money((int) $service->price_cents);
                $cartUrl = $desk ? url('/api/staff-booking/cart') : url('/book/'.$branch->slug.'/cart');
                $deskClient = $desk['client'] ?? null;
                $today = now($branch->timezone)->toDateString();
                $phone = filled($settings['phone'] ?? null) ? $settings['phone'] : null;
                $firstTab = $groups->isNotEmpty() ? 'visit' : 'gift';
                $firstImage = $groups->first()?->first()->category_image ?? asset(\App\Services\BookingImagery::GIFT);
            @endphp

            <div class="wrap bk" data-book>
                <section class="bk-box" aria-labelledby="bk-title">
                    <header class="bk-head{{ $desk ? ' is-desk' : '' }}">
                        @if ($desk)
                            <h1 id="bk-title">Book for <em>{{ $deskClient['name'] ?? 'a client' }}</em></h1>
                            <div class="bk-client">
                                <select id="bk-client" aria-label="Client" data-remote>
                                    <option value="" data-blank>Choose a client…</option>
                                    @foreach ($desk['clients'] as $option)
                                        <option value="{{ $option['id'] }}" @selected($deskClient && $deskClient['id'] === $option['id'])>{{ $option['label'] }}</option>
                                    @endforeach
                                </select>
                                @if ($desk['canAddClient'])
                                    <button type="button" class="btn btn-ghost btn-sm" data-desk-new title="Add someone who is not a client yet">@include('partials.booking-icon', ['name' => 'plus']) New client</button>
                                @endif
                            </div>
                            @if ($deskClient && filled($deskClient['alerts']))
                                <p class="bk-alert" title="Allergies and alerts on this client’s file">@include('partials.booking-icon', ['name' => 'shield']) <span>{{ $deskClient['alerts'] }}</span></p>
                            @endif
                            @if ($deskClient && blank($deskClient['email']))
                                <p class="bk-alert" title="No email on this client’s file, so they cannot log in">@include('partials.booking-icon', ['name' => 'mail']) <span>No email · can’t log in. <a href="{{ url('/admin/clients/'.$deskClient['id']) }}">Add it</a></span></p>
                            @endif
                        @else
                        <h1 id="bk-title">Book your <em>visit</em></h1>
                        <p>@include('partials.booking-icon', ['name' => 'pin']) {{ $branch->name }} · {{ $branch->location }}</p>
                        <p class="bk-live"><i aria-hidden="true"></i> Live availability</p>
                        @endif
                    </header>

                    <div class="bk-tabs" role="tablist" aria-label="What would you like to book?">
                        @foreach ($groups as $name => $items)
                            <button type="button" class="bk-tab" role="tab" data-tab="visit" data-category="{{ $name }}" data-image="{{ $items->first()->category_image }}" aria-selected="{{ $loop->first ? 'true' : 'false' }}" @unless ($loop->first) tabindex="-1" @endunless>
                                <img src="{{ $items->first()->category_image }}" alt="">
                                <span>{{ $name }}</span>
                                <small>{{ $items->count() }}</small>
                            </button>
                        @endforeach
                        @if ($packages->isNotEmpty())
                            <button type="button" class="bk-tab" role="tab" data-tab="packages" aria-selected="false" tabindex="-1">
                                <i>@include('partials.booking-icon', ['name' => 'layers'])</i><span>Packages</span><small>{{ $packages->count() }}</small>
                            </button>
                        @endif
                        @if ($products->isNotEmpty())
                            <button type="button" class="bk-tab" role="tab" data-tab="products" aria-selected="false" tabindex="-1">
                                <i>@include('partials.booking-icon', ['name' => 'leaf'])</i><span>Skin care</span><small>{{ $products->count() }}</small>
                            </button>
                        @endif
                        <button type="button" class="bk-tab" role="tab" data-tab="gift" aria-selected="{{ $firstTab === 'gift' ? 'true' : 'false' }}" @if ($firstTab !== 'gift') tabindex="-1" @endif>
                            <i>@include('partials.booking-icon', ['name' => 'gift'])</i><span>Gift card</span>
                        </button>
                    </div>

                    @if ($errors->any())
                        <div class="bk-note is-error" role="alert">
                            <strong>Please check your booking.</strong>
                            @foreach ($errors->all() as $error)<div>{{ $error }}</div>@endforeach
                        </div>
                    @endif
                    <noscript><p class="bk-note is-error">Turn on JavaScript to see appointment times and book online.</p></noscript>

                    @if ($groups->isEmpty())
                        <p class="bk-none" data-panel="visit" hidden>@if ($desk) No treatment can be booked yet. Tick treatments for someone under Users → Services &amp; hours. @else This location has no treatments to book online yet.@if ($phone) Call <a href="tel:{{ preg_replace('/[^0-9+]/', '', $phone) }}">{{ $phone }}</a> to book.@endif @endif</p>
                    @else
                        {{-- A visit, left to right: the treatment, its time, and who it is for. --}}
                        <form class="bk-panel" id="book-form" data-panel="visit" method="post" action="{{ $cartUrl }}" novalidate>
                            @csrf
                            <input type="hidden" name="type" value="service">
                            <input type="hidden" name="starts_at">
                            <input type="hidden" name="package_id">
                            @if ($desk)
                                <input type="hidden" name="client_id" value="{{ $deskClient['id'] ?? '' }}">
                                <input type="hidden" name="client_package_id">
                            @endif

                            <section class="bk-col" data-part="1" aria-labelledby="bk-part-treatment">
                                <div class="bk-col-head">
                                    <h2 id="bk-part-treatment"><b>1</b> Treatment</h2>
                                    <button type="button" class="bk-zoom" data-zoom aria-label="See the picture larger" title="See the picture larger">
                                        <img src="{{ $firstImage }}" alt="" data-zoom-image>
                                        <span class="bk-zoom-big" aria-hidden="true"><img src="{{ $firstImage }}" alt="" data-zoom-image></span>
                                    </button>
                                </div>
                                <select name="service_id" id="bk-service" aria-label="Treatment" required>
                                    <option value="" data-blank>Choose a treatment…</option>
                                    @foreach ($services as $service)
                                        <option value="{{ $service->id }}" data-category="{{ $service->category_name ?: 'Treatments' }}" title="{{ $service->name }}">{{ $optionLabel($service) }}</option>
                                    @endforeach
                                </select>
                                <p class="bk-about" data-service-about>Search the list or scroll it, then choose a day and a time.</p>
                                <div class="bk-options" data-price-options role="radiogroup" aria-label="One visit or a package" hidden></div>
                                <p class="bk-hint bk-more">@include('partials.booking-icon', ['name' => 'plus']) <span>{{ $desk ? 'More than one treatment? Add each with its own time. They all go in this booking.' : 'Booking more than one? Add each treatment with its own time. They all go in your cart.' }}</span></p>
                            </section>

                            <section class="bk-col bk-time" data-part="2" aria-labelledby="bk-part-time">
                                <div class="bk-col-head">
                                    <h2 id="bk-part-time"><b>2</b> Time</h2>
                                    <div class="bk-week">
                                        <span data-month></span>
                                        <label class="bk-date" title="Jump to a date">
                                            @include('partials.booking-icon', ['name' => 'calendar'])
                                            <span class="sr-only">Week starting</span>
                                            <input type="date" id="week-start" min="{{ $today }}" value="{{ $today }}">
                                        </label>
                                        <button type="button" class="icon-btn" id="prev-week" aria-label="Previous week" title="Previous week">@include('partials.booking-icon', ['name' => 'arrow-left'])</button>
                                        <button type="button" class="icon-btn" id="next-week" aria-label="Next week" title="Next week">@include('partials.booking-icon', ['name' => 'arrow-right'])</button>
                                    </div>
                                </div>
                                <div class="bk-days" id="day-strip" role="tablist" aria-label="Choose a day"></div>
                                <p class="bk-status" id="slots-status" role="status">Choose a treatment to see its open times.</p>
                                <div class="bk-periods" data-periods role="tablist" aria-label="Time of day" hidden></div>
                                <div class="bk-slots" id="slot-groups"></div>
                                <p class="bk-foot">@include('partials.booking-icon', ['name' => 'user']) {{ $desk ? 'Choose the practitioner under Details, or leave it for check-in.' : 'Your practitioner is chosen when you check in.' }}</p>
                            </section>

                            <section class="bk-col" data-part="3" aria-labelledby="bk-part-details">
                                <div class="bk-col-head">
                                    <h2 id="bk-part-details"><b>3</b> Details</h2>
                                </div>
                                @if ($desk)
                                    @if ($deskClient)
                                        <p class="bk-as">Booking for <strong>{{ $deskClient['name'] }}</strong><br>{{ collect([$deskClient['phone'], $deskClient['email']])->filter()->implode(' · ') ?: 'No phone or email on file' }}</p>
                                    @else
                                        <p class="bk-as is-missing">Choose the client at the top first. You can still look at treatments and times.</p>
                                    @endif
                                    <div class="bk-fields">
                                        <label class="bk-field">
                                            <span>Practitioner</span>
                                            <select name="staff_id" id="bk-practitioner" aria-label="Practitioner">
                                                <option value="">Choose at check-in</option>
                                            </select>
                                        </label>
                                        <label class="bk-field">
                                            <span>Note for this visit <small>(optional)</small></span>
                                            <input name="notes" maxlength="500" autocomplete="off" placeholder="Anything the practitioner should know">
                                        </label>
                                    </div>
                                    <p class="bk-hint" data-clinic-consent hidden>@include('partials.booking-icon', ['name' => 'shield']) <span>This treatment needs consent. Sign the form with the client at the visit.</span></p>
                                    <div class="bk-submit">
                                        <div class="bk-note is-error" role="alert" data-errors hidden></div>
                                        <p data-summary>Choose a treatment and a time.</p>
                                        <button type="submit" class="btn btn-brand">@include('partials.booking-icon', ['name' => 'plus']) Add to booking</button>
                                    </div>
                                @else
                                <div class="bk-who" role="radiogroup" aria-label="Who is this visit for">
                                    <label><input type="radio" name="for" value="me" checked><span>@include('partials.booking-icon', ['name' => 'user']) For me</span></label>
                                    <label><input type="radio" name="for" value="other"><span>@include('partials.booking-icon', ['name' => 'plus']) Someone else</span></label>
                                </div>
                                @if ($account)
                                    <p class="bk-as" data-who="me">Booking as <strong>{{ $account->name }}</strong><br>{{ $account->email }}@if ($account->phone) · {{ $account->phone }}@endif</p>
                                @endif
                                <div class="bk-chips" data-who="other" data-chips hidden>
                                    <span>Same as before:</span>
                                    @foreach ($people['others'] as $person)
                                        <button type="button" data-person="{{ json_encode($person) }}">{{ $person['name'] }}</button>
                                    @endforeach
                                </div>
                                <div class="bk-fields is-pairs" data-contact>
                                    <label class="bk-field">
                                        <span data-label-me="Full name" data-label-other="Their full name">Full name</span>
                                        <input autocomplete="name" name="name" maxlength="100" value="{{ $people['me']['name'] ?? '' }}" placeholder="First and last">
                                    </label>
                                    <label class="bk-field">
                                        <span data-label-me="Phone" data-label-other="Their phone">Phone</span>
                                        <input type="tel" autocomplete="tel" name="phone" maxlength="40" value="{{ $people['me']['phone'] ?? '' }}" placeholder="Best number">
                                    </label>
                                    <label class="bk-field is-wide">
                                        <span data-label-me="Email" data-label-other="Their email (optional)">Email</span>
                                        <input type="email" autocomplete="email" name="email" maxlength="255" value="{{ $people['me']['email'] ?? '' }}" placeholder="you@example.com">
                                    </label>
                                </div>
                                <div class="bk-consent" data-consent hidden>
                                    <span>@include('partials.booking-icon', ['name' => 'shield']) <b data-consent-name></b></span>
                                    <button type="button" class="bk-link" data-consent-open>Read and sign</button>
                                </div>
                                <p class="bk-hint" data-clinic-consent hidden>@include('partials.booking-icon', ['name' => 'shield']) <span>Your clinic will take you through treatment consent at your visit.</span></p>
                                <label class="check bk-ack">
                                    <input type="checkbox" name="acknowledged" value="1">
                                    <span class="check-box">@include('partials.booking-icon', ['name' => 'check', 'stroke' => 2.4])</span>
                                    <span>I agree to be contacted about this booking and will verify my details at the clinic.</span>
                                </label>
                                <div class="bk-submit">
                                    <div class="bk-note is-error" role="alert" data-errors hidden></div>
                                    <p data-summary>Choose a treatment and a time.</p>
                                    <button type="submit" class="btn btn-brand">@include('partials.booking-icon', ['name' => 'bag']) Add to cart</button>
                                </div>

                                <dialog class="bk-dialog" data-consent-dialog aria-labelledby="bk-consent-title">
                                    <header>
                                        <h3 id="bk-consent-title" data-consent-name></h3>
                                        <button type="button" class="icon-btn" data-consent-close aria-label="Close" title="Close">@include('partials.booking-icon', ['name' => 'x'])</button>
                                    </header>
                                    <div class="bk-dialog-body">
                                        <fieldset data-consent-fields disabled>
                                            <legend class="sr-only">Treatment consent</legend>
                                            <div class="terms" tabindex="0" data-consent-terms></div>
                                            <input type="hidden" name="consent_template_id">
                                            <input type="hidden" name="consent_version">
                                            <div class="bk-fields">
                                                <label class="bk-field"><span>Your responses <small>(if applicable)</small></span><textarea name="consent_responses" rows="2" maxlength="20000"></textarea></label>
                                                <label class="bk-field"><span>Your full name</span><input name="signed_name" maxlength="255" autocomplete="off"></label>
                                                <div class="bk-field"><span>Your signature</span><signature-pad name="signature" signer="signed_name"></signature-pad></div>
                                            </div>
                                            <label class="check">
                                                <input name="consent_accepted" type="checkbox" value="1">
                                                <span class="check-box">@include('partials.booking-icon', ['name' => 'check', 'stroke' => 2.4])</span>
                                                <span>I have read this form, and the signature above is mine.</span>
                                            </label>
                                        </fieldset>
                                    </div>
                                    <div class="bk-note is-error" role="alert" data-consent-error hidden></div>
                                    <footer>
                                        <button type="button" class="btn btn-ghost btn-sm" data-consent-close>Not now</button>
                                        <button type="button" class="btn btn-brand btn-sm" data-consent-done>Done</button>
                                    </footer>
                                </dialog>
                                @endif
                            </section>
                        </form>
                    @endif

                    @if ($packages->isNotEmpty())
                        {{-- A package: for the client's own account, or as a gift for someone else. --}}
                        <form class="bk-panel" data-panel="packages" data-simple="package" method="post" action="{{ $cartUrl }}" novalidate hidden>
                            @csrf
                            <input type="hidden" name="type" value="package">
                            @if ($desk)<input type="hidden" name="client_id" value="{{ $deskClient['id'] ?? '' }}">@endif
                            <section class="bk-col" aria-labelledby="bk-part-package">
                                <div class="bk-col-head">
                                    <h2 id="bk-part-package"><b>1</b> Package</h2>
                                    <button type="button" class="bk-zoom" data-zoom aria-label="See the picture larger" title="See the picture larger">
                                        <img src="{{ $firstImage }}" alt="" data-zoom-image>
                                        <span class="bk-zoom-big" aria-hidden="true"><img src="{{ $firstImage }}" alt="" data-zoom-image></span>
                                    </button>
                                </div>
                                <select name="id" id="bk-package" aria-label="Package" required>
                                    <option value="" data-blank>Choose a package…</option>
                                    @foreach ($packages as $package)
                                        <option value="{{ $package->id }}">{{ $package->name }} · {{ $money((int) $package->price_cents) }}</option>
                                    @endforeach
                                </select>
                                <p class="bk-about" data-package-about>Several sessions of one treatment, at a lower price for each visit.</p>
                                @foreach ($packages as $package)
                                    @php
                                        $included = $services->firstWhere('id', $package->service_id);
                                        $sessions = max(1, (int) $package->sessions);
                                        $saving = $included ? $sessions * (int) $included->price_cents - (int) $package->price_cents : 0;
                                    @endphp
                                    <ul class="bk-facts" data-package-card="{{ $package->id }}" hidden>
                                        <li><b>{{ $sessions }}</b> sessions</li>
                                        <li><b>{{ $money((int) round($package->price_cents / $sessions)) }}</b> per visit</li>
                                        @if ($saving > 0)<li class="is-save">Save {{ $money($saving) }}</li>@endif
                                        <li>Valid {{ $package->valid_days }} days</li>
                                    </ul>
                                @endforeach
                            </section>
                            <section class="bk-col" aria-labelledby="bk-part-package-who">
                                <div class="bk-col-head">
                                    <h2 id="bk-part-package-who"><b>2</b> Who is it for?</h2>
                                </div>
                                <div class="bk-who" role="radiogroup" aria-label="Who is the package for">
                                    <label><input type="radio" name="for" value="me" checked><span>@include('partials.booking-icon', ['name' => 'user']) {{ $desk ? 'For this client' : 'For me' }}</span></label>
                                    <label><input type="radio" name="for" value="other"><span>@include('partials.booking-icon', ['name' => 'gift']) A gift for someone</span></label>
                                </div>
                                <p class="bk-hint" data-who="me">@include('partials.booking-icon', ['name' => 'calendar']) <span>{{ $desk ? 'Book each session from here or from the client’s profile, one at a time.' : 'You book each session from your account, whenever it suits you.' }}</span></p>
                                <div class="bk-fields is-pairs" data-who="other" hidden>
                                    <label class="bk-field is-wide"><span>Their name</span><input name="recipient_name" maxlength="100" autocomplete="off"></label>
                                    <label class="bk-field"><span>Their email (optional)</span><input type="email" name="recipient_email" maxlength="255" autocomplete="off"></label>
                                    <label class="bk-field"><span>Their phone (optional)</span><input type="tel" name="recipient_phone" maxlength="40" autocomplete="off"></label>
                                    <label class="bk-field is-wide"><span>Message (optional)</span><input name="message" maxlength="300" autocomplete="off"></label>
                                </div>
                                <div class="bk-submit">
                                    <div class="bk-note is-error" role="alert" data-errors hidden></div>
                                    <p data-summary>Choose a package.</p>
                                    <button type="submit" class="btn btn-brand">@include('partials.booking-icon', ['name' => 'bag']) {{ $desk ? 'Add to booking' : 'Add to cart' }}</button>
                                </div>
                            </section>
                            <aside class="bk-col">
                                <div class="bk-info">
                                    <h3>How a package works</h3>
                                    @if ($desk)
                                        <ol>
                                            <li><b>1</b><span>Add it to the booking and confirm. It is paid on the order’s invoice.</span></li>
                                            <li><b>2</b><span>Book each session from here or from the client’s profile.</span></li>
                                            <li><b>3</b><span>The client’s profile shows how many sessions are left.</span></li>
                                        </ol>
                                        <p>First session today? Choose the treatment in its own tab, then pick the package price there.</p>
                                    @else
                                    <ol>
                                        <li><b>1</b><span>Add it to your cart and check out. You pay at the clinic.</span></li>
                                        <li><b>2</b><span>Book each session from your account, one at a time.</span></li>
                                        <li><b>3</b><span>Your account shows how many sessions are left.</span></li>
                                    </ol>
                                    <p>Want the first session now? Choose the treatment in its own tab, then pick the package price there.</p>
                                    @endif
                                </div>
                            </aside>
                        </form>
                    @endif

                    @if ($products->isNotEmpty())
                        <form class="bk-panel" data-panel="products" data-simple="product" method="post" action="{{ $cartUrl }}" novalidate hidden>
                            @csrf
                            <input type="hidden" name="type" value="product">
                            @if ($desk)<input type="hidden" name="client_id" value="{{ $deskClient['id'] ?? '' }}">@endif
                            <section class="bk-col" aria-labelledby="bk-part-product">
                                <div class="bk-col-head">
                                    <h2 id="bk-part-product"><b>1</b> Skin care</h2>
                                </div>
                                <select name="id" id="bk-product" aria-label="Product" required>
                                    <option value="" data-blank>Choose a product…</option>
                                    @foreach ($products as $product)
                                        <option value="{{ $product->id }}" data-about="{{ $product->description }}">{{ $product->name }} · {{ $money((int) $product->price_cents) }}</option>
                                    @endforeach
                                </select>
                                <p class="bk-about" data-product-about>{{ $desk ? 'Handed over at the desk. It goes on the order’s invoice.' : 'Pick it up at the clinic at your next visit.' }}</p>
                            </section>
                            <section class="bk-col" aria-labelledby="bk-part-product-count">
                                <div class="bk-col-head">
                                    <h2 id="bk-part-product-count"><b>2</b> How many?</h2>
                                </div>
                                <label class="bk-field bk-qty"><span>Quantity</span><input type="number" name="quantity" min="1" max="20" value="1"></label>
                                <div class="bk-submit">
                                    <div class="bk-note is-error" role="alert" data-errors hidden></div>
                                    <p data-summary>Choose a product.</p>
                                    <button type="submit" class="btn btn-brand">@include('partials.booking-icon', ['name' => 'bag']) {{ $desk ? 'Add to booking' : 'Add to cart' }}</button>
                                </div>
                            </section>
                            <aside class="bk-col">
                                <div class="bk-info">
                                    <h3>Skin care to take home</h3>
                                    <p>{{ $desk ? 'Add what the client takes home. It is charged with the rest of the order, and marked picked up when the invoice is made.' : 'The products our practitioners use and recommend. Nothing is charged online: you pay when you pick them up at the clinic.' }}</p>
                                </div>
                            </aside>
                        </form>
                    @endif

                    {{-- A gift card: an amount or a full package, for someone else. --}}
                    <form class="bk-panel" data-panel="gift" data-simple="gift" method="post" action="{{ $cartUrl }}" novalidate @if ($firstTab !== 'gift') hidden @endif>
                        @csrf
                        <input type="hidden" name="type" value="gift_card">
                        @if ($desk)<input type="hidden" name="client_id" value="{{ $deskClient['id'] ?? '' }}">@endif
                        <section class="bk-col" aria-labelledby="bk-part-gift">
                            <div class="bk-col-head">
                                <h2 id="bk-part-gift"><b>1</b> Gift card</h2>
                            </div>
                            <div class="bk-who" role="radiogroup" aria-label="Gift card type">
                                <label><input type="radio" name="gift_kind" value="amount" checked><span>@include('partials.booking-icon', ['name' => 'wallet']) An amount</span></label>
                                @if ($packages->isNotEmpty())
                                    <label><input type="radio" name="gift_kind" value="package"><span>@include('partials.booking-icon', ['name' => 'layers']) A package</span></label>
                                @endif
                            </div>
                            <div class="bk-amounts" data-gift="amount">
                                @foreach ([50, 100, 150, 250] as $amount)
                                    <button type="button" data-amount="{{ $amount }}" aria-pressed="{{ $amount === 100 ? 'true' : 'false' }}">${{ $amount }}</button>
                                @endforeach
                                <label class="bk-amount" title="Any amount from $25 to $1,000"><span>$</span><input type="number" name="gift_amount" min="25" max="1000" step="5" value="100" aria-label="Amount, $25 to $1,000"></label>
                            </div>
                            @if ($packages->isNotEmpty())
                                <div data-gift="package" hidden>
                                    <select name="gift_package_id" id="bk-gift-package" aria-label="Package to give" disabled>
                                        @foreach ($packages as $package)
                                            <option value="{{ $package->id }}" data-price="{{ $money((int) $package->price_cents) }}">{{ $package->name }} · {{ $money((int) $package->price_cents) }}</option>
                                        @endforeach
                                    </select>
                                </div>
                            @endif
                            <p class="bk-hint bk-more">@include('partials.booking-icon', ['name' => 'gift']) <span>{{ $desk ? 'The card turns on once its invoice is paid. Its code shows on the order.' : 'The card is ready once it is paid at the clinic. Its code shows in your account.' }}</span></p>
                        </section>
                        <section class="bk-col" aria-labelledby="bk-part-gift-who">
                            <div class="bk-col-head">
                                <h2 id="bk-part-gift-who"><b>2</b> Who is it for?</h2>
                            </div>
                            <div class="bk-fields is-pairs">
                                <label class="bk-field is-wide"><span>Their name</span><input name="recipient_name" maxlength="100" autocomplete="off"></label>
                                <label class="bk-field"><span>Their email (optional)</span><input type="email" name="recipient_email" maxlength="255" autocomplete="off"></label>
                                <label class="bk-field"><span>Their phone (optional)</span><input type="tel" name="recipient_phone" maxlength="40" autocomplete="off"></label>
                                <label class="bk-field is-wide"><span>Message (optional)</span><input name="message" maxlength="300" autocomplete="off"></label>
                            </div>
                            <div class="bk-submit">
                                <div class="bk-note is-error" role="alert" data-errors hidden></div>
                                <p data-summary>An amount or a package, for someone special.</p>
                                <button type="submit" class="btn btn-brand">@include('partials.booking-icon', ['name' => 'bag']) {{ $desk ? 'Add to booking' : 'Add to cart' }}</button>
                            </div>
                        </section>
                        <aside class="bk-col">
                            <div class="bk-giftcard" aria-hidden="true">
                                <small>Aroma Med Spa · Gift card</small>
                                <strong data-gift-value>$100</strong>
                                <span data-gift-for>For someone special</span>
                            </div>
                        </aside>
                    </form>
                </section>

                <aside class="bk-cart" aria-labelledby="bk-cart-title" data-cart>
                    <header>
                        <h2 id="bk-cart-title">@include('partials.booking-icon', ['name' => 'bag']) {{ $desk ? 'This booking' : 'Your cart' }}</h2>
                        <span data-cart-items>{{ $cart['count'] }} {{ $cart['count'] === 1 ? 'item' : 'items' }}</span>
                    </header>
                    <ul class="bk-lines" data-cart-lines>
                        @foreach ($cart['lines'] as $line)
                            <li class="bk-line{{ empty($line['stale']) ? '' : ' is-stale' }}">
                                <div>
                                    <strong>{{ $line['name'] }}@if ($line['quantity'] > 1) × {{ $line['quantity'] }}@endif</strong>
                                    <small>{{ $line['detail'] }}</small>
                                    @if ($line['for'])<em>{{ $line['for'] }}</em>@endif
                                    @if (! empty($line['stale']))<span class="bk-stale">This time is no longer free. Remove it and choose another.</span>@endif
                                </div>
                                <b>{{ $line['price'] }}</b>
                                <button type="button" data-cart-remove="{{ $line['key'] }}" data-type="{{ $line['type'] }}" aria-label="Remove {{ $line['name'] }}" title="Remove">@include('partials.booking-icon', ['name' => 'x'])</button>
                            </li>
                        @endforeach
                    </ul>
                    <p class="bk-empty" data-cart-empty @if ($cart['lines']) hidden @endif>
                        @include('partials.booking-icon', ['name' => 'sparkle'])
                        <span>Nothing here yet. Add a treatment with its time, a package or a gift card.</span>
                    </p>
                    <dl class="bk-totals" data-cart-totals @unless ($cart['lines']) hidden @endunless>
                        <div><dt>Subtotal</dt><dd data-cart-subtotal>{{ $cart['subtotal'] }}</dd></div>
                        @if ($desk)
                            <div class="is-discount" data-cart-discount-row @unless ($cart['discount']) hidden @endunless><dt data-cart-discount-label>{{ $cart['discount_label'] }}</dt><dd data-cart-discount>−{{ $cart['discount'] }}</dd></div>
                        @endif
                        <div><dt data-cart-tax-label>{{ $cart['tax_label'] }}</dt><dd data-cart-tax>{{ $cart['tax'] }}</dd></div>
                        <div class="is-grand"><dt>Total</dt><dd data-cart-total>{{ $cart['total'] }}</dd></div>
                    </dl>
                    @if ($desk)
                        {{-- A discount staff may give on this booking: an amount, or a percent of the subtotal. It comes off before tax. --}}
                        <div class="bk-desk-discount" data-desk-discount @unless ($cart['lines']) hidden @endunless>
                            <label for="bk-discount">Discount</label>
                            <input id="bk-discount" inputmode="decimal" maxlength="9" autocomplete="off" placeholder="0" value="{{ $cart['discount_input']['value'] }}" title="Money off this booking, before tax">
                            <span class="bk-desk-discount-kind" role="group" aria-label="Discount in dollars or percent">
                                <button type="button" data-discount-kind="amount" aria-pressed="{{ $cart['discount_input']['type'] === 'percent' ? 'false' : 'true' }}" title="An amount of money off" aria-label="Dollars off">$</button>
                                <button type="button" data-discount-kind="percent" aria-pressed="{{ $cart['discount_input']['type'] === 'percent' ? 'true' : 'false' }}" title="A percent off the subtotal" aria-label="Percent off">%</button>
                            </span>
                        </div>
                        <p class="bk-desk-discount-hint" role="alert" data-desk-discount-hint @unless ($cart['discount_note']) hidden @endunless>{{ $cart['discount_note'] }}</p>
                        <label class="bk-desk-note" data-desk-note @unless ($cart['lines']) hidden @endunless>
                            <span class="sr-only">Note for the order</span>
                            <input maxlength="1000" autocomplete="off" placeholder="Note for the order (optional)">
                        </label>
                        <div class="bk-note is-error" role="alert" data-desk-errors hidden></div>
                        <button type="button" class="btn btn-brand bk-checkout" data-cart-checkout data-desk-confirm @unless ($cart['lines']) hidden @endunless>@include('partials.booking-icon', ['name' => 'check', 'stroke' => 2.4]) Confirm booking</button>
                        <div class="bk-desk-actions" data-desk-actions @unless ($cart['lines']) hidden @endunless>
                            <button type="button" class="bk-link" data-desk-draft title="Keep this booking for later and serve the next client">Save as draft</button>
                            <button type="button" class="bk-link is-quiet" data-desk-discard title="Empty this booking">Discard</button>
                        </div>
                        <p class="bk-pay">@include('partials.booking-icon', ['name' => 'wallet']) Nothing is charged here. Make the invoice from the order.</p>
                    @else
                    <a class="btn btn-brand bk-checkout" href="{{ $cartUrl }}" data-cart-checkout @unless ($cart['lines']) hidden @endunless>Checkout @include('partials.booking-icon', ['name' => 'arrow-right'])</a>
                    <p class="bk-pay">@include('partials.booking-icon', ['name' => 'wallet']) No payment online. You pay at the clinic.</p>
                    @endif
                </aside>
            </div>

            <div class="bk-bar" data-cart-bar @unless ($cart['lines']) hidden @endunless>
                <span data-cart-bar-text>{{ $cart['count'] }} {{ $cart['count'] === 1 ? 'item' : 'items' }} · {{ $cart['total'] }}</span>
                @if ($desk)
                    <button type="button" class="btn btn-brand btn-sm" data-desk-confirm>Confirm @include('partials.booking-icon', ['name' => 'arrow-right'])</button>
                @else
                <a class="btn btn-brand btn-sm" href="{{ $cartUrl }}">Checkout @include('partials.booking-icon', ['name' => 'arrow-right'])</a>
                @endif
            </div>

            @php
                $bookingData = [
                    'services' => $services->map(fn (object $service): array => [
                        'id' => $service->id, 'name' => $service->name, 'short' => $shortName($service), 'category' => $service->category_name ?: 'Treatments',
                        'duration' => (int) $service->duration, 'price' => $money((int) $service->price_cents),
                        'about' => \App\Services\BookingCatalogCopy::description($service->name, $service->description),
                        'requires_consent' => (bool) $service->requires_consent, 'consent_form' => $service->consent_form,
                    ])->values(),
                    'packages' => $packages->map(function (object $package) use ($services, $money): array {
                        $included = $services->firstWhere('id', $package->service_id);
                        $sessions = max(1, (int) $package->sessions);
                        $saving = $included ? $sessions * (int) $included->price_cents - (int) $package->price_cents : 0;

                        return [
                            'id' => $package->id, 'name' => $package->name, 'service_id' => $package->service_id, 'sessions' => $sessions,
                            'price' => $money((int) $package->price_cents), 'per_visit' => $money((int) round($package->price_cents / $sessions)),
                            'save' => $saving > 0 ? $money($saving) : null, 'about' => $package->description,
                            'treatment' => $included?->name, 'image' => $included?->category_image,
                        ];
                    })->values(),
                    'slotsUrl' => $desk ? url('/api/staff-booking/slots') : url('/book/'.$branch->slug.'/slots'),
                    'cartUrl' => $cartUrl,
                    'phone' => $phone,
                    'noticeHours' => (int) ($settings['booking_notice_hours'] ?? 0),
                    'signedIn' => (bool) $account,
                    'me' => $people['me'],
                ] + ($desk ? ['desk' => [
                    'client' => $deskClient, 'owned' => $desk['owned'], 'team' => $desk['team'], 'does' => $desk['does'], 'open' => $desk['open'], 'branch' => (int) $branch->id,
                    'pageUrl' => url('/admin/book'), 'clientsUrl' => url('/api/staff-booking/clients'), 'draftsUrl' => url('/api/staff-booking/drafts'), 'confirmUrl' => url('/api/staff-booking/confirm'), 'discountUrl' => url('/api/staff-booking/discount'),
                ]] : []);
            @endphp
            <script>window.aromaBooking = {{ Illuminate\Support\Js::from($bookingData) }};</script>
            <script src="{{ asset('js/searchable-select.js') }}?v={{ filemtime(public_path('js/searchable-select.js')) }}" defer></script>
            @unless ($desk)
            <script src="{{ asset('js/signature-pad.js') }}?v={{ filemtime(public_path('js/signature-pad.js')) }}" defer></script>
            @endunless
            <script src="{{ asset('js/book-one.js') }}?v={{ filemtime(public_path('js/book-one.js')) }}" defer></script>
            @if ($desk)
                <script src="{{ asset('js/book-desk.js') }}?v={{ filemtime(public_path('js/book-desk.js')) }}" defer></script>
            @endif
