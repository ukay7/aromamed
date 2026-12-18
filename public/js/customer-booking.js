(() => {
    'use strict';
    const data = window.aromaBooking;
    const one = selector => document.querySelector(selector);
    const all = selector => Array.from(document.querySelectorAll(selector));
    const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    const form = one('#book-form');
    const week = one('#week-start');
    const practitionerList = one('#practitioners');
    const staffTip = document.body.appendChild(Object.assign(document.createElement('div'), {id: 'staff-tip', className: 'staff-tip', hidden: true}));
    staffTip.setAttribute('role', 'tooltip');
    const dayStrip = one('#day-strip');
    const slotGroups = one('#slot-groups');
    const status = one('#slots-status');
    const today = week.min;
    const icons = {
        check: '<svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m5 12.5 4.5 4.5L19 7.5"/></svg>',
        sun: '<svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="12" r="4"/><path d="M12 2.5v2M12 19.5v2M4.6 4.6 6 6M18 18l1.4 1.4M2.5 12h2M19.5 12h2M4.6 19.4 6 18M18 6l1.4-1.4"/></svg>',
        sunset: '<svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" aria-hidden="true"><path d="M7 17a5 5 0 0 1 10 0M3 17h18M5 21h14M12 3v5M8.5 6.5 12 3l3.5 3.5"/></svg>',
        moon: '<svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M19.5 14.5A8 8 0 0 1 9.5 4.5a8 8 0 1 0 10 10Z"/></svg>',
    };

    let stage = 1;
    let service;
    let pack;
    let staffId = '';
    let start = '';
    let request = 0;
    let days = [];
    let activeDay = '';

    const same = (left, right) => String(left) === String(right);
    const emptyLabels = {closed: 'Closed', full: 'Fully booked', soon: 'Too soon'};
    const getById = (rows, id) => rows.find(row => same(row.id, id));
    const field = name => form.elements.namedItem(name);
    const price = cents => data.currency + ' ' + (Number(cents) / 100).toFixed(2);
    const civilDate = date => new Date(date + 'T12:00:00Z');
    const el = (tag, className, text) => {
        const node = document.createElement(tag);
        if (className) node.className = className;
        if (text !== undefined) node.textContent = text;
        return node;
    };

    function shiftDate(date, amount) {
        const value = civilDate(date);
        value.setUTCDate(value.getUTCDate() + amount);
        return value.toISOString().slice(0, 10);
    }
    function formatDay(date, options) {
        return civilDate(date).toLocaleDateString('en-CA', {timeZone: 'UTC', ...options});
    }
    function formatTime(time) {
        const [hour, minute] = time.split(':').map(Number);
        return (hour % 12 || 12) + ':' + String(minute).padStart(2, '0') + (hour < 12 ? ' am' : ' pm');
    }
    function initials(name) {
        return name.split(/\s+/).filter(Boolean).slice(0, 2).map(part => part[0].toUpperCase()).join('');
    }

    function scrollToJourney() {
        if (stage > 1) {
            window.scrollTo({top: 0, behavior: 'auto'});
            return;
        }
        const target = one('[data-stage="1"]');
        const offset = (one('.masthead')?.offsetHeight || 0) + (one('.journey-bar')?.offsetHeight || 0) + 8;
        const top = target.getBoundingClientRect().top + window.scrollY - offset;
        window.scrollTo({top: Math.max(0, top), behavior: reduceMotion ? 'auto' : 'smooth'});
    }

    function showStage(next, focus = true) {
        stage = next;
        all('[data-stage]').forEach(section => section.hidden = Number(section.dataset.stage) !== next);
        one('#later-stages').hidden = next === 1;
        one('#later-stages').dataset.current = String(next);
        one('#branch-band').hidden = next > 1;
        document.body.classList.toggle('is-booking', next > 1);
        one('.journey').style.setProperty('--progress', String((next - 1) / 2));
        all('[data-jump]').forEach(button => {
            const number = Number(button.dataset.jump);
            button.disabled = number === 2 ? !service : number === 3 && !start;
            button.classList.toggle('is-done', number < next);
            if (number === next) button.setAttribute('aria-current', 'step');
            else button.removeAttribute('aria-current');
        });
        one('#mobile-bar').hidden = next !== 2;
        requestAnimationFrame(fitSlots);
        if (focus) {
            const heading = one('[data-stage="' + next + '"] h1, [data-stage="' + next + '"] h2');
            heading.tabIndex = -1;
            heading.focus({preventScroll: true});
            scrollToJourney();
        }
    }

    function syncSummary() {
        const member = getById(data.staff, staffId);
        field('starts_at').value = start;
        field('staff_id').value = staffId;
        const when = start ? formatDay(start.slice(0, 10), {weekday: 'short', month: 'short', day: 'numeric'}) + ' · ' + formatTime(start.slice(11)) : '';
        one('#visit-staff').textContent = member?.name || 'Choose a practitioner';
        one('#visit-time').textContent = when || 'Choose a time';
        one('#visit-time').classList.toggle('is-pending', !start);
        one('#to-details').disabled = !start;
        one('#mobile-continue').disabled = !start;
        one('#mobile-time').textContent = when || 'Choose a time';
        one('[data-jump="3"]').disabled = !start;
    }

    function renderPractitioners(members) {
        practitionerList.replaceChildren();
        one('#practitioner-hint').textContent = members.length ? '· ' + members.length + ' available' : '';
        members.forEach((member, index) => {
            const card = el('button', 'practitioner');
            card.type = 'button';
            card.setAttribute('role', 'radio');
            card.dataset.staff = member.id;
            card.style.setProperty('--hue', String((Number(member.id) * 47) % 360));
            card.style.setProperty('--d', String(index));
            const avatar = el('span', 'avatar', initials(member.initials_of || member.name));
            const text = el('span', 'practitioner-text');
            text.append(el('strong', '', member.name), el('small', '', member.role));
            const tick = el('span', 'practitioner-tick');
            tick.innerHTML = icons.check;
            card.append(avatar, text, tick);
            card.setAttribute('aria-describedby', 'staff-tip');
            card.onclick = () => choosePractitioner(member.id, true);
            card.addEventListener('pointerenter', () => showStaffTip(card, member));
            card.addEventListener('focus', () => showStaffTip(card, member));
            ['pointerleave', 'blur'].forEach(type => card.addEventListener(type, hideStaffTip));
            practitionerList.append(card);
        });
    }

    /** Lists, per category, how many of the treatments on this page the practitioner does. */
    function showStaffTip(card, member) {
        const groups = new Map();
        data.services.filter(service => data.assignments.some(link => same(link.staff_id, member.id) && same(link.service_id, service.id)))
            .forEach(service => groups.set(service.category_name || 'Other', (groups.get(service.category_name || 'Other') || 0) + 1));
        staffTip.replaceChildren(el('strong', '', member.name + ' does'));
        const list = el('ul');
        groups.forEach((count, name) => {
            const row = el('li');
            row.append(el('span', '', name), el('b', '', count + (count === 1 ? ' treatment' : ' treatments')));
            list.append(row);
        });
        staffTip.append(list);
        staffTip.hidden = false;
        const box = card.getBoundingClientRect(), tip = staffTip.getBoundingClientRect();
        const left = Math.min(Math.max(8, box.left + box.width / 2 - tip.width / 2), window.innerWidth - tip.width - 8);
        const above = box.top - tip.height - 10 > 8;
        staffTip.style.left = left + 'px';
        staffTip.style.top = (above ? box.top - tip.height - 10 : box.bottom + 10) + 'px';
        staffTip.dataset.side = above ? 'top' : 'bottom';
    }

    function hideStaffTip() {
        staffTip.hidden = true;
    }

    function choosePractitioner(id, reload) {
        staffId = String(id);
        all('[data-staff]').forEach(card => card.setAttribute('aria-checked', String(same(card.dataset.staff, staffId))));
        syncSummary();
        if (reload) loadWeek();
    }

    function selectService(button, restoring = false) {
        service = getById(data.services, button.dataset.service);
        pack = getById(data.packages, button.dataset.package);
        start = '';
        week.value = today;
        field('service_id').value = service.id;
        field('package_id').value = pack?.id || '';
        one('#visit-service').textContent = service.name;
        one('#mobile-service').textContent = service.name + ' · ' + service.duration + ' min';
        one('#visit-duration').textContent = service.duration + ' minutes';
        one('#visit-img').src = button.closest('article').querySelector('img').src;
        one('#visit-package').hidden = !pack;
        one('#visit-package').textContent = pack ? pack.name + ' · ' + price(pack.price_cents) + ' for ' + pack.sessions + ' sessions. This is your first session; book the others from your account.' : '';
        one('#visit-price').textContent = price(pack ? pack.price_cents : service.price_cents);
        showAdded(false);

        const members = data.staff.filter(member => data.assignments.some(link => same(link.staff_id, member.id) && same(link.service_id, service.id)));
        renderPractitioners(members);
        const remembered = restoring && members.find(member => same(member.id, data.old.staff));
        staffId = '';
        if (remembered || members[0]) choosePractitioner((remembered || members[0]).id, false);

        const template = service.consent_form;
        one('#consent').disabled = !template;
        one('#consent').hidden = !template;
        one('#clinic-consent').hidden = !!template || !Number(service.requires_consent);
        field('consent_template_id').value = template?.id || '';
        field('consent_version').value = template?.version || '';
        one('#consent-title').textContent = template?.name || '';
        one('#consent-terms').textContent = template?.content || '';
        field('consent_accepted').checked = false;
        const sameForm = restoring && data.old.consent === [template?.id, template?.version].join(':');
        if (!sameForm) one('#consent signature-pad').clear();
        if (!restoring) {
            field('signed_name').value = '';
            field('consent_responses').value = '';
        }
        const previous = restoring && data.old.time ? String(data.old.time) : '';
        if (previous.slice(0, 10) >= today) week.value = previous.slice(0, 10);
        showStage(2, !restoring);
        loadWeek(previous);
    }

    function chooseSlot(value) {
        start = value;
        all('[data-slot]').forEach(button => button.setAttribute('aria-pressed', String(button.dataset.slot === value)));
        syncSummary();
    }

    function setMonthLabel() {
        if (!days.length) return;
        const first = days[0].date;
        const last = days[days.length - 1].date;
        const firstMonth = formatDay(first, {month: 'long', year: 'numeric'});
        const lastMonth = formatDay(last, {month: 'long', year: 'numeric'});
        one('#month-label').textContent = firstMonth === lastMonth ? firstMonth : formatDay(first, {month: 'short'}) + ' – ' + formatDay(last, {month: 'short', year: 'numeric'});
    }

    function drawDays() {
        dayStrip.replaceChildren();
        days.forEach((day, index) => {
            const count = day.slots.length;
            const empty = emptyLabels[day.reason] || 'No times';
            const button = el('button', 'day' + (count ? '' : ' is-empty'));
            button.type = 'button';
            button.setAttribute('role', 'tab');
            button.dataset.day = day.date;
            button.style.setProperty('--d', String(index));
            button.disabled = count === 0 && !day.reason;
            button.setAttribute('aria-selected', 'false');
            button.setAttribute('aria-label', formatDay(day.date, {weekday: 'long', month: 'long', day: 'numeric'}) + (count ? ', ' + count + ' times available' : ', ' + empty.toLowerCase()));
            button.append(
                el('span', 'day-name', day.date === today ? 'Today' : formatDay(day.date, {weekday: 'short'})),
                el('span', 'day-num', formatDay(day.date, {day: 'numeric'})),
                el('span', 'day-count', count ? count + (count === 1 ? ' time' : ' times') : empty),
            );
            button.onclick = () => chooseDay(day.date, true);
            dayStrip.append(button);
        });
    }

    function chooseDay(date, focusFirst = false) {
        activeDay = date;
        all('[data-day]').forEach(button => button.setAttribute('aria-selected', String(button.dataset.day === date)));
        const day = days.find(item => item.date === date);
        slotGroups.replaceChildren();
        if (!day) return;
        if (!day.slots.length) {
            slotGroups.append(emptyDay(day));
            status.textContent = formatDay(date, {weekday: 'long', month: 'long', day: 'numeric'}) + ' · ' + (emptyLabels[day.reason] || 'No times');
            fitSlots();
            return;
        }
        if (day.notice) slotGroups.append(noticeNote(day.date === today ? 'Earlier times today' : 'Earlier times on this day'));
        const groups = [
            ['Morning', icons.sun, time => time < '12:00'],
            ['Afternoon', icons.sunset, time => time >= '12:00' && time < '17:00'],
            ['Evening', icons.moon, time => time >= '17:00'],
        ];
        let order = 0;
        groups.forEach(([label, icon, matches]) => {
            const times = day.slots.filter(matches);
            const group = el('div', 'slot-group' + (times.length ? '' : ' is-empty'));
            const head = el('div', 'slot-group-head');
            const title = el('span', 'slot-group-title');
            title.innerHTML = icon;
            title.append(label);
            head.append(title, el('span', 'slot-group-count', times.length ? times.length + (times.length === 1 ? ' opening' : ' openings') : 'None'));
            const grid = el('div', 'slot-grid');
            if (!times.length) grid.append(el('p', 'slot-none', 'No openings'));
            times.forEach(time => {
                const button = el('button', 'slot', formatTime(time));
                button.type = 'button';
                button.dataset.slot = day.date + 'T' + time;
                button.style.setProperty('--d', String(Math.min(order++, 18)));
                button.setAttribute('aria-pressed', String(button.dataset.slot === start));
                button.setAttribute('aria-label', formatDay(day.date, {weekday: 'long', month: 'long', day: 'numeric'}) + ' at ' + formatTime(time));
                button.onclick = () => chooseSlot(button.dataset.slot);
                grid.append(button);
            });
            group.append(head, grid);
            slotGroups.append(group);
        });
        status.textContent = formatDay(date, {weekday: 'long', month: 'long', day: 'numeric'}) + ' · ' + day.slots.length + (day.slots.length === 1 ? ' opening' : ' openings');
        slotGroups.scrollTop = 0;
        fitSlots();
        if (focusFirst && window.matchMedia('(max-width: 760px)').matches) {
            slotGroups.scrollIntoView({block: 'nearest', behavior: reduceMotion ? 'auto' : 'smooth'});
        }
    }

    /** Why a day has no times, with what the client can do instead. */
    function emptyDay(day) {
        const who = getById(data.staff, staffId)?.name || 'This practitioner';
        const box = el('div', 'slot-empty');
        if (day.reason === 'soon') {
            box.append(el('strong', '', 'Too soon to book online'));
            box.append(noticeNote(day.date === today ? 'Times today' : 'Times on this day'));
        } else {
            const weekday = formatDay(day.date, {weekday: 'long'});
            box.append(
                el('strong', '', day.reason === 'closed' ? who + ' does not work on ' + weekday + 's' : who + ' is fully booked'),
                el('span', '', day.reason === 'closed' ? 'Choose another day.' : 'Every time that fits this treatment is taken. Choose another day.'),
            );
            if (day.notice) box.append(noticeNote(day.date === today ? 'Earlier times today' : 'Earlier times on this day'));
        }
        return box;
    }

    /** Explains the booking notice and offers the clinic's phone for anything sooner. */
    function noticeNote(subject) {
        const note = el('p', 'slot-note');
        const hours = data.noticeHours === 1 ? '1 hour’s' : data.noticeHours + ' hours’';
        note.append(subject + ' can’t be booked online. We need ' + hours + ' notice. Need one sooner? ');
        if (data.phone) {
            const call = el('a', '', 'Call ' + data.phone);
            call.href = 'tel:' + data.phone.replace(/[^0-9+]/g, '');
            note.append(call, '.');
        } else {
            note.append('Please call the clinic.');
        }
        return note;
    }

    function fitSlots() {
        if (stage !== 2 || window.matchMedia('(max-width: 920px)').matches) {
            slotGroups.style.maxHeight = '';
            slotGroups.classList.remove('is-scrollable');
            return;
        }
        const panelPadding = 28;
        const top = slotGroups.getBoundingClientRect().top + window.scrollY;
        slotGroups.style.maxHeight = Math.max(200, window.innerHeight - top - panelPadding) + 'px';
        requestAnimationFrame(() => slotGroups.classList.toggle('is-scrollable', slotGroups.scrollHeight > slotGroups.clientHeight + 4));
    }

    function drawSkeleton() {
        dayStrip.replaceChildren(...Array.from({length: 7}, () => el('span', 'day skeleton')));
        const grid = el('div', 'slot-grid');
        grid.append(...Array.from({length: 8}, () => el('span', 'slot skeleton')));
        slotGroups.replaceChildren(grid);
    }

    async function loadWeek(previous = '') {
        const token = ++request;
        start = '';
        days = [];
        syncSummary();
        one('#prev-week').disabled = !week.value || week.value <= today;
        if (!staffId) {
            dayStrip.replaceChildren();
            slotGroups.replaceChildren();
            status.textContent = 'No practitioner is available for this treatment online. Please choose another treatment.';
            return;
        }
        if (!week.value || week.value < today) {
            status.textContent = 'Choose today or a later date.';
            return;
        }
        drawSkeleton();
        status.textContent = 'Finding available times…';
        try {
            const url = new URL(data.slotsUrl);
            url.search = new URLSearchParams({service_id: service.id, staff_id: staffId, date: week.value});
            const response = await fetch(url, {headers: {Accept: 'application/json'}});
            if (!response.ok) throw new Error('request failed');
            const payload = await response.json();
            if (token !== request) return;
            days = payload.days;
            setMonthLabel();
            drawDays();
            const wanted = previous && days.find(day => day.date === previous.slice(0, 10) && day.slots.includes(previous.slice(11)));
            const firstOpen = days.find(day => day.slots.length);
            if (wanted) {
                chooseDay(wanted.date);
                chooseSlot(previous);
                if (data.old.details) showStage(3, false);
            } else if (firstOpen) {
                chooseDay(firstOpen.date);
            } else {
                slotGroups.replaceChildren();
                const empty = el('div', 'slot-empty');
                empty.append(el('strong', '', 'No openings this week'), el('span', '', 'Try the next week or another practitioner.'));
                const next = el('button', 'btn btn-ghost btn-sm', 'See next week →');
                next.type = 'button';
                next.onclick = () => one('#next-week').click();
                empty.append(next);
                slotGroups.append(empty);
                status.textContent = 'No openings between ' + formatDay(days[0].date, {month: 'short', day: 'numeric'}) + ' and ' + formatDay(days[days.length - 1].date, {month: 'short', day: 'numeric'}) + '.';
            }
        } catch {
            if (token !== request) return;
            dayStrip.replaceChildren();
            slotGroups.replaceChildren();
            status.textContent = 'Available times could not be loaded. ';
            const retry = el('button', 'link-btn', 'Try again');
            retry.type = 'button';
            retry.onclick = () => loadWeek();
            status.append(retry);
        }
    }

    function applyMenuFilter() {
        const active = one('[data-category][aria-pressed="true"]')?.dataset.category || '';
        const term = (one('#menu-search')?.value || '').trim().toLowerCase();
        let visible = 0;
        all('#services-list [data-group]').forEach(card => {
            const show = (!active || card.dataset.group === active) && (!term || card.dataset.name.includes(term));
            card.hidden = !show;
            if (show) visible++;
        });
        const cards = all('#services-list [data-group]').length;
        one('#menu-empty').hidden = !cards || visible > 0;
    }

    all('[data-tab]').forEach(button => button.addEventListener('click', () => {
        const tab = button.dataset.tab;
        one('#services-list').hidden = tab !== 'services';
        one('#packages-list').hidden = tab !== 'packages';
        if (one('#products-list')) one('#products-list').hidden = tab !== 'products';
        one('.segmented').dataset.active = tab;
        all('.segmented [data-tab]').forEach(b => b.setAttribute('aria-pressed', String(b.dataset.tab === tab)));
    }));
    /** Adds to the cart without leaving the page, and shows the new count in the header. */
    all('[data-add-cart]').forEach(form => form.addEventListener('submit', async event => {
        event.preventDefault();
        event.stopPropagation();
        const button = form.querySelector('button');
        button.classList.add('is-loading');
        try {
            const response = await fetch(form.action, {method: 'POST', body: new FormData(form), headers: {Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest'}});
            const data = await response.json().catch(() => ({}));
            if (!response.ok) throw new Error(Object.values(data.errors || {}).flat()[0] || data.message || 'Could not add this item.');
            const badge = one('[data-cart-count]');
            if (badge) { badge.textContent = data.count; badge.hidden = !data.count; }
            cartToast(data.message || 'Added to your cart.', true);
        } catch (error) {
            cartToast(error.message, false);
        } finally {
            button.classList.remove('is-loading');
        }
    }));
    function cartToast(message, added) {
        let toast = one('.cart-toast');
        if (!toast) { toast = document.createElement('div'); toast.className = 'cart-toast'; toast.setAttribute('role', 'status'); document.body.append(toast); }
        const link = one('[data-cart-link]')?.getAttribute('href');
        toast.innerHTML = `<span></span>${added && link ? `<a href="${link}">View cart</a>` : ''}`;
        toast.firstChild.textContent = message;
        toast.classList.toggle('is-error', !added);
        toast.classList.add('is-shown');
        clearTimeout(cartToast.timer);
        cartToast.timer = setTimeout(() => toast.classList.remove('is-shown'), 4200);
    }
    all('[data-category]').forEach(button => button.addEventListener('click', () => {
        all('[data-category]').forEach(b => b.setAttribute('aria-pressed', String(b === button)));
        applyMenuFilter();
    }));
    one('#menu-search')?.addEventListener('input', applyMenuFilter);
    one('#menu-reset')?.addEventListener('click', () => {
        one('#menu-search').value = '';
        one('[data-category=""]').click();
    });
    all('[data-service]').forEach(button => button.addEventListener('click', event => {
        event.stopPropagation();
        selectService(button);
    }));
    all('.treatment').forEach(card => card.addEventListener('click', event => {
        if (event.target.closest('a, button')) return;
        card.querySelector('[data-service]')?.click();
    }));
    all('[data-jump],[data-back]').forEach(button => button.addEventListener('click', () => showStage(Number(button.dataset.jump || button.dataset.back))));
    one('#to-details').onclick = () => { if (start) showStage(3); };
    one('#mobile-continue').onclick = () => { if (start) showStage(3); };
    week.onchange = () => loadWeek();
    window.addEventListener('resize', fitSlots, {passive: true});
    slotGroups.addEventListener('scroll', () => slotGroups.classList.toggle('is-end', slotGroups.scrollTop + slotGroups.clientHeight >= slotGroups.scrollHeight - 4), {passive: true});
    one('#prev-week').onclick = () => {
        const date = shiftDate(week.value || today, -7);
        week.value = date < today ? today : date;
        loadWeek();
    };
    one('#next-week').onclick = () => {
        week.value = shiftDate(week.value || today, 7);
        loadWeek();
    };
    one('.date-jump').addEventListener('click', event => {
        if (event.target === week) return;
        try { week.showPicker(); } catch { week.focus(); }
    });
    /** Me or someone else: a signed-in client booking for themselves needs no contact fields. */
    const contact = one('#contact-fields');
    function whoChanged(clear) {
        const who = form.querySelector('[name=for]:checked')?.value || 'me';
        all('[data-who]').forEach(node => { node.hidden = node.dataset.who !== who || (node.hasAttribute('data-chips') && !node.querySelector('[data-person]')); });
        const hideContact = who === 'me' && data.signedIn;
        contact.hidden = hideContact;
        contact.querySelectorAll('input').forEach(input => { input.disabled = hideContact; });
        contact.querySelectorAll('[data-label-me]').forEach(label => { label.textContent = label.dataset['label' + (who === 'me' ? 'Me' : 'Other')]; });
        field('email').required = who === 'me';
        field('email').placeholder = who === 'me' ? 'you@example.com' : 'name@example.com';
        field('phone').placeholder = who === 'me' ? 'Best number to reach you' : 'Best number to reach them';
        if (clear) {
            const person = who === 'me' ? (data.me || {}) : {};
            ['name', 'email', 'phone'].forEach(name => { field(name).value = person[name] || ''; });
        }
    }
    all('#book-form [name=for]').forEach(radio => radio.addEventListener('change', () => whoChanged(true)));
    one('[data-chips]').addEventListener('click', event => {
        const chip = event.target.closest('[data-person]');
        if (!chip) return;
        const person = JSON.parse(chip.dataset.person);
        ['name', 'email', 'phone'].forEach(name => { field(name).value = person[name] || ''; });
        all('[data-person]').forEach(other => other.classList.toggle('is-on', other === chip));
    });
    /** Remembers someone just booked for, so the next booking can pick them in one tap. */
    function rememberChip() {
        if ((form.querySelector('[name=for]:checked')?.value || 'me') !== 'other') {
            data.me = data.signedIn ? data.me : {name: field('name').value, email: field('email').value, phone: field('phone').value};
            return;
        }
        const person = {name: field('name').value.trim(), email: field('email').value.trim(), phone: field('phone').value.trim()};
        if (!person.name || all('[data-person]').some(chip => chip.textContent.trim().toLowerCase() === person.name.toLowerCase())) return;
        const chip = el('button', '', person.name);
        chip.type = 'button';
        chip.dataset.person = JSON.stringify(person);
        one('[data-chips]').append(chip);
    }
    whoChanged(false);

    function showAdded(show, line) {
        one('#added-panel').hidden = !show;
        form.hidden = show;
        one('#aside-submit').hidden = show;
        if (show) {
            one('#added-name').textContent = line?.name || service?.name || '';
            one('#added-detail').textContent = line ? line.detail + ' · ' + line.for : '';
            one('#added-panel').focus({preventScroll: true});
            scrollToJourney();
        }
    }

    /** Puts the booked visit in the cart without leaving the page. */
    const submitButtons = () => all('#book-form [type=submit], [type=submit][form="book-form"]');
    const errors = one('#book-errors');
    form.addEventListener('submit', async event => {
        event.preventDefault();
        const clicked = event.submitter;
        submitButtons().forEach(button => { button.disabled = true; });
        clicked?.classList.add('is-loading');
        errors.hidden = true;
        try {
            const response = await fetch(form.action, {method: 'POST', body: new FormData(form), headers: {Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest'}});
            const result = await response.json().catch(() => ({}));
            if (!response.ok) {
                const messages = Object.values(result.errors || {}).map(list => list[0]);
                errors.replaceChildren(...(messages.length ? messages : [result.message || 'Something went wrong. Please try again.']).map(message => el('div', '', message)));
                if (result.errors?.starts_at) {
                    const back = el('button', 'link-btn', 'Choose another time');
                    back.type = 'button';
                    back.onclick = () => { start = ''; syncSummary(); showStage(2); loadWeek(); };
                    errors.append(back);
                }
                errors.hidden = false;
                errors.scrollIntoView({block: 'center', behavior: reduceMotion ? 'auto' : 'smooth'});
                return;
            }
            const badge = one('[data-cart-count]');
            if (badge) { badge.textContent = result.count; badge.hidden = !result.count; }
            rememberChip();
            showAdded(true, result.line);
        } finally {
            submitButtons().forEach(button => { button.disabled = false; button.classList.remove('is-loading'); });
        }
    });
    one('#book-another').addEventListener('click', () => {
        showAdded(false);
        whoChanged(false);
        field('acknowledged').checked = false;
        field('consent_accepted').checked = false;
        one('#consent signature-pad')?.clear();
        field('signed_name').value = '';
        field('consent_responses').value = '';
        service = null;
        start = '';
        showStage(1);
    });
    window.addEventListener('pageshow', () => submitButtons().forEach(button => {
        button.disabled = false;
        button.classList.remove('is-loading');
    }));

    if (data.old.service) {
        const matches = all('[data-service]').filter(b => same(b.dataset.service, data.old.service));
        const previous = matches.find(b => same(b.dataset.package, data.old.package)) || matches[0];
        if (previous) selectService(previous, true);
    }
})();
