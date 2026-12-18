{{-- The gift card popup: adds a new card to the cart, or changes one already in it. Needs $branch, $giftPackages and $money. --}}
@php
    $giftFields = ['gift_kind', 'gift_amount', 'gift_package_id', 'recipient_name', 'recipient_email', 'recipient_phone', 'message', 'key'];
    $giftErrors = collect($giftFields)->flatMap(fn (string $field): array => $errors->get($field))->all();
@endphp
<dialog class="gift-dialog" data-gift-dialog @if ($giftErrors) data-open @endif aria-labelledby="gift-dialog-title">
    <form method="post" action="{{ url('/book/'.$branch->slug.'/cart') }}" data-gift-form @if ($ajax ?? false) data-ajax @endif>
        @csrf
        <input type="hidden" name="type" value="gift_card">
        <input type="hidden" name="key" value="{{ old('key') }}">
        <header class="gift-head">
            <span class="gift-badge">@include('partials.booking-icon', ['name' => 'gift'])</span>
            <div><h2 id="gift-dialog-title" data-gift-title>{{ old('key') ? 'Change gift card' : 'Give a gift card' }}</h2><p>An amount or a package, for someone special.</p></div>
            <button type="button" class="gift-x" data-gift-close aria-label="Close">@include('partials.booking-icon', ['name' => 'x'])</button>
        </header>
        <div class="gift-body">
            <div class="note" role="alert" data-gift-error @unless ($giftErrors) hidden @endunless>@foreach ($giftErrors as $error)<div>{{ $error }}</div>@endforeach</div>
            <div class="gift-kind" role="radiogroup" aria-label="Gift card type">
                <label><input type="radio" name="gift_kind" value="amount" @checked(old('gift_kind', 'amount') === 'amount')> An amount</label>
                @if ($giftPackages->isNotEmpty())<label><input type="radio" name="gift_kind" value="package" @checked(old('gift_kind') === 'package')> A package</label>@endif
            </div>
            <div data-gift="amount">
                <div class="chip-row">@foreach ([50, 100, 150, 250] as $amount)<button type="button" data-amount="{{ $amount }}">${{ $amount }}</button>@endforeach</div>
                <label class="field">Amount ($25 to $1,000)<input type="number" name="gift_amount" min="25" max="1000" step="5" value="{{ old('gift_amount', 100) }}"></label>
            </div>
            <div data-gift="package" hidden>
                <label class="field">Package<select name="gift_package_id">@foreach ($giftPackages as $package)<option value="{{ $package->id }}" @selected((string) old('gift_package_id') === (string) $package->id)>{{ $package->name }} · {{ $money($package->price_cents) }}</option>@endforeach</select></label>
            </div>
            <div class="field-row">
                <label class="field">For (name)<input name="recipient_name" value="{{ old('recipient_name') }}" maxlength="100" required></label>
                <label class="field">Their email (optional)<input type="email" name="recipient_email" value="{{ old('recipient_email') }}"></label>
            </div>
            <label class="field">Their phone (optional)<input type="tel" name="recipient_phone" value="{{ old('recipient_phone') }}" maxlength="40"></label>
            <label class="field">Message (optional)<textarea name="message" rows="2" maxlength="300">{{ old('message') }}</textarea></label>
            <p class="box-muted gift-small">The card is ready once it is paid at the clinic. The code shows in your account, to give to the person it is for.</p>
        </div>
        <footer class="gift-foot">
            <button type="button" class="btn btn-ghost" data-gift-close>Cancel</button>
            <button class="btn btn-brand" data-gift-submit>{{ old('key') ? 'Save changes' : 'Add to cart' }}</button>
        </footer>
    </form>
</dialog>
<script>
(() => {
    const dialog = document.querySelector('[data-gift-dialog]');
    if (!dialog) return;
    const form = dialog.querySelector('[data-gift-form]');
    const errorBox = form.querySelector('[data-gift-error]');
    const show = () => { const kind = form.querySelector('[name=gift_kind]:checked')?.value || 'amount'; form.querySelectorAll('[data-gift]').forEach(box => { box.hidden = box.dataset.gift !== kind; }); };
    const setMode = editing => {
        form.querySelector('[data-gift-title]').textContent = editing ? 'Change gift card' : 'Give a gift card';
        form.querySelector('[data-gift-submit]').textContent = editing ? 'Save changes' : 'Add to cart';
    };
    function open(gift) {
        form.reset();
        errorBox.hidden = true;
        form.elements.key.value = gift?.key || '';
        if (gift) {
            const kind = form.querySelector(`[name=gift_kind][value="${gift.kind}"]`);
            if (kind) kind.checked = true;
            if (gift.amount) form.elements.gift_amount.value = gift.amount;
            if (gift.package_id) form.elements.gift_package_id.value = gift.package_id;
            ['recipient_name', 'recipient_email', 'recipient_phone', 'message'].forEach(name => { form.elements[name].value = gift[name] || ''; });
        } else {
            form.elements.gift_amount.value = 100;
            ['recipient_name', 'recipient_email', 'recipient_phone', 'message'].forEach(name => { form.elements[name].value = ''; });
        }
        setMode(!!gift);
        show();
        dialog.showModal();
        form.elements.recipient_name.focus();
    }
    document.addEventListener('click', event => {
        const opener = event.target.closest('[data-gift-open],[data-gift-edit]');
        if (!opener) return;
        event.preventDefault();
        event.stopPropagation();
        open(opener.dataset.giftEdit ? JSON.parse(opener.dataset.giftEdit) : null);
    });
    dialog.querySelectorAll('[data-gift-close]').forEach(button => button.addEventListener('click', () => dialog.close()));
    dialog.addEventListener('click', event => { if (event.target === dialog) dialog.close(); });
    form.addEventListener('change', show);
    form.querySelectorAll('[data-amount]').forEach(button => button.addEventListener('click', () => { form.elements.gift_amount.value = button.dataset.amount; }));
    form.addEventListener('submit', async event => {
        if (!form.hasAttribute('data-ajax')) return;
        event.preventDefault();
        const submit = form.querySelector('[data-gift-submit]');
        submit.classList.add('is-loading');
        try {
            const response = await fetch(form.action, {method: 'POST', body: new FormData(form), headers: {Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest'}});
            const data = await response.json().catch(() => ({}));
            if (!response.ok) {
                errorBox.textContent = Object.values(data.errors || {}).flat()[0] || data.message || 'Could not add the gift card.';
                errorBox.hidden = false;
                return;
            }
            dialog.close();
            const badge = document.querySelector('[data-cart-count]');
            if (badge) { badge.textContent = data.count; badge.hidden = !data.count; }
            let toast = document.querySelector('.cart-toast');
            if (!toast) { toast = document.createElement('div'); toast.className = 'cart-toast'; toast.setAttribute('role', 'status'); document.body.append(toast); }
            const link = document.querySelector('[data-cart-link]')?.getAttribute('href');
            toast.innerHTML = `<span></span>${link ? `<a href="${link}">View cart</a>` : ''}`;
            toast.firstChild.textContent = data.message || 'Gift card added to your cart.';
            toast.classList.remove('is-error');
            toast.classList.add('is-shown');
            setTimeout(() => toast.classList.remove('is-shown'), 4200);
        } finally {
            submit.classList.remove('is-loading');
        }
    });
    show();
    if (dialog.hasAttribute('data-open')) { setMode(!!form.elements.key.value); dialog.showModal(); }
})();
</script>
