(() => {
    'use strict';
    const data = window.aromaBooking;
    const one = selector => document.querySelector(selector);
    const all = selector => Array.from(document.querySelectorAll(selector));
    const form = one('#book-form');
    const practitioner = one('#practitioner');
    const week = one('#week-start');
    const table = one('#slot-table');
    const status = one('#slots-status');
    const today = week.min;
    let stage = 1;
    let service;
    let pack;
    let start = '';
    let request = 0;

    const same = (left, right) => String(left) === String(right);
    const getById = (rows, id) => rows.find(row => same(row.id, id));
    const field = name => form.elements.namedItem(name);
    const price = cents => data.currency + ' ' + (Number(cents) / 100).toFixed(2);
    const civilDate = date => new Date(date + 'T12:00:00Z');
    function shiftDate(date, days) {
        const value = civilDate(date);
        value.setUTCDate(value.getUTCDate() + days);
        return value.toISOString().slice(0,10);
    }
    function formatDay(date, options) {
        return civilDate(date).toLocaleDateString('en-CA', {timeZone:'UTC', ...options});
    }
    function formatTime(time) {
        const [hour, minute] = time.split(':').map(Number);
        return (hour % 12 || 12) + ':' + String(minute).padStart(2, '0') + (hour < 12 ? ' am' : ' pm');
    }
    function showStage(next, focus = true) {
        stage = next;
        all('[data-stage]').forEach(el => el.hidden = Number(el.dataset.stage) !== next);
        one('#later-stages').hidden = next === 1;
        all('[data-jump]').forEach(button => {
            const number = Number(button.dataset.jump);
            button.disabled = number === 2 ? !service : number === 3 && !start;
            if (number === next) button.setAttribute('aria-current', 'step');
            else button.removeAttribute('aria-current');
        });
        if (focus) {
            const heading = one('[data-stage="' + next + '"] h1');
            heading.tabIndex = -1;
            heading.focus({preventScroll:true});
            one('.journey').scrollIntoView({block:'start'});
        }
    }
    function syncSummary() {
        const member = getById(data.staff, practitioner.value);
        field('starts_at').value = start;
        field('staff_id').value = practitioner.value;
        one('#visit-staff').textContent = member?.name || 'Choose a practitioner';
        one('#visit-time').textContent = start ? formatDay(start.slice(0,10), {weekday:'short',month:'short',day:'numeric'}) + ' · ' + formatTime(start.slice(11)) : 'Choose a time';
        one('#to-details').disabled = !start;
        one('[data-jump="3"]').disabled = !start;
    }
    function selectService(button, restoring = false) {
        service = getById(data.services, button.dataset.service);
        pack = getById(data.packages, button.dataset.package);
        start = '';
        week.value = today;
        field('service_id').value = service.id;
        field('package_id').value = pack?.id || '';
        one('#visit-service').textContent = service.name;
        one('#visit-duration').textContent = service.duration + ' min';
        one('#visit-price').textContent = price(service.price_cents);
        one('#visit-img').src = button.closest('article').querySelector('img').src;
        one('#visit-package').hidden = !pack;
        one('#visit-package').textContent = pack ? pack.name + ' · ' + price(pack.price_cents) + ' for ' + pack.sessions + ' sessions. This booking reserves one visit. Discuss the package at the clinic.' : '';
        const members = data.staff.filter(member => data.assignments.some(link => same(link.staff_id, member.id) && same(link.service_id, service.id)));
        practitioner.replaceChildren(...members.map(member => new Option(member.name + (member.specialty ? ' · ' + member.specialty : ''), member.id)));
        const template = service.consent_form;
        one('#consent').disabled = !template;
        one('#consent').hidden = !template;
        one('#clinic-consent').hidden = !!template || !Number(service.requires_consent);
        field('consent_template_id').value = template?.id || '';
        field('consent_version').value = template?.version || '';
        one('#consent-title').textContent = template?.name || '';
        one('#consent-terms').textContent = template?.content || '';
        field('consent_accepted').checked = false;
        if (!restoring) {
            field('signed_name').value = '';
            field('consent_responses').value = '';
        }
        if (restoring && members.some(m => same(m.id, data.old.staff))) practitioner.value = String(data.old.staff);
        const previous = restoring && data.old.time ? String(data.old.time) : '';
        if (previous.slice(0,10) >= today) week.value = previous.slice(0,10);
        showStage(2, !restoring);
        loadWeek(previous);
    }
    function chooseSlot(value) {
        start = value;
        all('[data-slot]').forEach(button => button.setAttribute('aria-pressed', String(button.dataset.slot === value)));
        syncSummary();
    }
    function drawWeek(days) {
        table.replaceChildren();
        const header = table.createTHead().insertRow();
        days.forEach(day => {
            const th = document.createElement('th');
            th.scope = 'col';
            th.textContent = formatDay(day.date,{weekday:'short'});
            const date = document.createElement('span');
            date.textContent = formatDay(day.date,{month:'short',day:'numeric'});
            th.append(date);
            header.append(th);
        });
        const times = [...new Set(days.flatMap(day => day.slots))].sort();
        const body = table.createTBody();
        times.forEach(time => {
            const row = body.insertRow();
            days.forEach(day => {
                const cell = row.insertCell();
                if (!day.slots.includes(time)) { cell.textContent = '—'; return; }
                const button = document.createElement('button');
                button.type = 'button';
                button.className = 'slot';
                button.textContent = formatTime(time);
                button.dataset.slot = day.date + 'T' + time;
                button.setAttribute('aria-pressed','false');
                button.setAttribute('aria-label', formatDay(day.date,{weekday:'long',month:'long',day:'numeric'}) + ' at ' + formatTime(time));
                button.onclick = () => chooseSlot(button.dataset.slot);
                cell.append(button);
            });
        });
        return times.length;
    }
    async function loadWeek(previous = '') {
        const token = ++request;
        start = '';
        syncSummary();
        table.replaceChildren();
        one('#prev-week').disabled = !week.value || week.value <= today;
        if (!practitioner.value) { status.textContent = 'No practitioner is available for this treatment. Please choose another service.'; return; }
        if (!week.value || week.value < today) { status.textContent = 'Choose today or a later date.'; return; }
        status.textContent = 'Loading available times…';
        try {
            const url = new URL(data.slotsUrl);
            url.search = new URLSearchParams({service_id:service.id,staff_id:practitioner.value,date:week.value});
            const response = await fetch(url, {headers:{Accept:'application/json'}});
            if (!response.ok) throw new Error('request failed');
            const {days} = await response.json();
            if (token !== request) return;
            const count = drawWeek(days);
            status.textContent = count ? 'Select a start time below.' : 'No openings this week. Try another week or practitioner.';
            if (previous && all('[data-slot]').some(button => button.dataset.slot === previous)) {
                chooseSlot(previous);
                if (data.old.details) showStage(3, false);
            }
        } catch {
            if (token !== request) return;
            status.textContent = 'Available times could not be loaded. ';
            const retry = document.createElement('button');
            retry.type = 'button'; retry.className = 'text-btn'; retry.textContent = 'Try again';
            retry.onclick = () => loadWeek();
            status.append(retry);
        }
    }
    all('[data-tab]').forEach(button => button.onclick = () => {
        const tab = button.dataset.tab;
        one('#services-list').hidden = tab !== 'services';
        one('#packages-list').hidden = tab !== 'packages';
        all('.switcher [data-tab]').forEach(b => b.setAttribute('aria-pressed',String(b.dataset.tab === tab)));
    });
    all('[data-category]').forEach(button => button.onclick = () => {
        all('[data-group]').forEach(card => card.hidden = !!button.dataset.category && card.dataset.group !== button.dataset.category);
        all('[data-category]').forEach(b => b.setAttribute('aria-pressed',String(b === button)));
    });
    all('[data-service]').forEach(b => b.onclick = () => selectService(b));
    all('[data-jump],[data-back]').forEach(b => b.onclick = () => showStage(Number(b.dataset.jump || b.dataset.back)));
    one('#to-details').onclick = () => { if (start) showStage(3); };
    practitioner.onchange = week.onchange = () => loadWeek();
    one('#prev-week').onclick = () => { const date = shiftDate(week.value || today,-7); week.value = date < today ? today : date; loadWeek(); };
    one('#next-week').onclick = () => { week.value = shiftDate(week.value || today,7); loadWeek(); };
    form.onsubmit = () => { form.querySelector('[type=submit]').disabled = true; };
    window.addEventListener('pageshow', () => { form.querySelector('[type=submit]').disabled = false; });
    if (data.old.service) {
        const matches = all('[data-service]').filter(b => same(b.dataset.service,data.old.service));
        const previous = matches.find(b => same(b.dataset.package,data.old.package)) || matches[0];
        if (previous) selectService(previous,true);
    }
})();
