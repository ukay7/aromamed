@extends('account.layout')
@section('title', 'Choose a time')
@section('content')
<div class="acct-head"><div><p class="eyebrow">{{ $what['from'] }}</p><h1 class="display display-sm">Choose a <em>time</em></h1><p class="box-muted">{{ $what['label'] }} · {{ $service->duration }} min · {{ $branch->name }}</p></div></div>
<form method="post" action="{{ url('/account/schedule') }}" class="box" data-schedule data-slots="{{ url('/account/slots') }}">
    @csrf
    @isset($what['order_item_id'])<input type="hidden" name="order_item_id" value="{{ $what['order_item_id'] }}">@endisset
    @isset($what['client_package_id'])<input type="hidden" name="client_package_id" value="{{ $what['client_package_id'] }}">@endisset
    <input type="hidden" name="starts_at" required>
    @if ($staff->isEmpty())
        <p class="box-muted">No practitioner offers this treatment online right now. Please call the clinic to book.</p>
    @else
        <h3>Who would you like to see?</h3>
        <div class="staff-pick">@foreach ($staff as $member)<label><input type="radio" name="staff_id" value="{{ $member['id'] }}" @checked($loop->first)> {{ $member['name'] }}</label>@endforeach</div>
        <div class="acct-head" style="margin:18px 0 0">
            <div class="month-nav"><button type="button" class="mast-icon" data-week="-1" aria-label="Earlier week">@include('partials.booking-icon', ['name' => 'arrow-left'])</button><h2 data-week-label style="font-size:1.25rem"></h2><button type="button" class="mast-icon" data-week="1" aria-label="Later week">@include('partials.booking-icon', ['name' => 'arrow-right'])</button></div>
        </div>
        <div class="slot-days" data-days aria-live="polite"></div>
        <p class="box-muted" style="font-size:.85rem">Online booking needs at least {{ $notice }} hours notice.</p>
        <button class="btn btn-brand btn-lg" data-book disabled>Book this time @include('partials.booking-icon', ['name' => 'arrow-right'])</button>
    @endif
</form>
@endsection
@push('scripts')
<script>
(() => {
    const form = document.querySelector('[data-schedule]');
    const days = form?.querySelector('[data-days]');
    if (!days) return;
    const pad = n => String(n).padStart(2, '0');
    const iso = d => `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`;
    let start = new Date(); start.setHours(0, 0, 0, 0);
    const today = new Date(start);
    const label = form.querySelector('[data-week-label]');
    const book = form.querySelector('[data-book]');
    const reasons = { closed: 'Closed', full: 'Fully booked', soon: 'Too soon' };
    const time = t => { const [h, m] = t.split(':').map(Number); return `${(h % 12) || 12}:${pad(m)} ${h < 12 ? 'AM' : 'PM'}`; };
    async function load() {
        form.elements.starts_at.value = ''; book.disabled = true;
        const end = new Date(start); end.setDate(end.getDate() + 6);
        label.textContent = `${start.toLocaleDateString(undefined, { month: 'short', day: 'numeric' })} – ${end.toLocaleDateString(undefined, { month: 'short', day: 'numeric' })}`;
        form.querySelector('[data-week="-1"]').disabled = start <= today;
        days.innerHTML = '<p class="box-muted">Finding free times…</p>';
        const params = new URLSearchParams({ staff_id: form.querySelector('[name=staff_id]:checked').value, date: iso(start) });
        ['order_item_id', 'client_package_id'].forEach(name => { if (form.elements[name]) params.set(name, form.elements[name].value); });
        const response = await fetch(`${form.dataset.slots}?${params}`, { headers: { Accept: 'application/json' } });
        const data = await response.json().catch(() => ({}));
        if (!response.ok) { days.innerHTML = `<p class="err">${Object.values(data.errors || {}).flat()[0] || 'Could not load times. Please try again.'}</p>`; return; }
        days.innerHTML = data.days.map(day => {
            const date = new Date(`${day.date}T00:00:00`);
            const head = `<header>${date.toLocaleDateString(undefined, { weekday: 'short' })}<b>${date.getDate()}</b></header>`;
            const body = day.slots.length ? day.slots.map(slot => `<button type="button" data-slot="${day.date}T${slot}" aria-pressed="false">${time(slot)}</button>`).join('') : `<p>${reasons[day.reason] || 'No times'}</p>`;
            return `<div class="slot-day">${head}${body}</div>`;
        }).join('');
    }
    days.addEventListener('click', event => {
        const slot = event.target.closest('[data-slot]');
        if (!slot) return;
        days.querySelectorAll('[aria-pressed="true"]').forEach(b => b.setAttribute('aria-pressed', 'false'));
        slot.setAttribute('aria-pressed', 'true');
        form.elements.starts_at.value = slot.dataset.slot; book.disabled = false;
    });
    form.querySelectorAll('[data-week]').forEach(button => button.addEventListener('click', () => { start.setDate(start.getDate() + 7 * Number(button.dataset.week)); if (start < today) start = new Date(today); load(); }));
    form.addEventListener('change', event => { if (event.target.name === 'staff_id') load(); });
    form.addEventListener('submit', () => { book.classList.add('is-loading'); });
    load();
})();
</script>
@endpush
