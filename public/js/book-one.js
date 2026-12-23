/**
 * The booking page on one screen.
 * The client picks an area of care from the tabs, a treatment from the searchable list, a day and a time,
 * says who the visit is for and adds it to the cart. The cart beside the box updates in place.
 * Packages, skin care and gift cards are added from their own tabs of the same box.
 *
 * Staff use the same box at the desk (data.desk): the client is chosen at the top of the page instead of
 * typed in, staff may choose the practitioner or use a package the client already has, nothing is signed
 * here, and the cart is that client's draft. book-desk.js adds the client picker, the drafts and Confirm.
 */
(() => {
    'use strict';
    const data = window.aromaBooking;
    const root = document.querySelector('[data-book]');
    if (!data || !root) return;
    const desk = data.desk || null;

    const one = (selector, scope = root) => scope.querySelector(selector);
    const all = (selector, scope = root) => Array.from(scope.querySelectorAll(selector));
    const same = (left, right) => String(left) === String(right);
    const byId = (rows, id) => rows.find(row => same(row.id, id));
    const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    const stacked = window.matchMedia('(max-width: 900px)');
    const asJson = {Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', ...(desk ? {'X-Clinic-Branch': String(desk.branch)} : {})};
    const svg = path => `<svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">${path}</svg>`;
    const icons = {
        x: svg('<path d="M6 6l12 12M18 6 6 18"/>'),
        Morning: svg('<circle cx="12" cy="12" r="4"/><path d="M12 2.5v2M12 19.5v2M4.6 4.6 6 6M18 18l1.4 1.4M2.5 12h2M19.5 12h2M4.6 19.4 6 18M18 6l1.4-1.4"/>'),
        Afternoon: svg('<path d="M7 17a5 5 0 0 1 10 0M3 17h18M5 21h14M12 3v5M8.5 6.5 12 3l3.5 3.5"/>'),
        Evening: svg('<path d="M19.5 14.5A8 8 0 0 1 9.5 4.5a8 8 0 1 0 10 10Z"/>'),
    };
    const el = (tag, className, text) => {
        const node = document.createElement(tag);
        if (className) node.className = className;
        if (text !== undefined) node.textContent = text;
        return node;
    };
    const civilDate = date => new Date(date + 'T12:00:00Z');
    const formatDay = (date, options) => civilDate(date).toLocaleDateString('en-CA', {timeZone: 'UTC', ...options});
    function shiftDate(date, amount) {
        const value = civilDate(date);
        value.setUTCDate(value.getUTCDate() + amount);
        return value.toISOString().slice(0, 10);
    }
    function formatTime(time) {
        const [hour, minute] = time.split(':').map(Number);
        return (hour % 12 || 12) + ':' + String(minute).padStart(2, '0') + (hour < 12 ? ' am' : ' pm');
    }

    /** A short message at the bottom of the screen, for the rare thing that goes wrong away from a form. */
    function toast(message) {
        let node = document.querySelector('.cart-toast');
        if (!node) {
            node = el('div', 'cart-toast');
            node.setAttribute('role', 'status');
            document.body.append(node);
        }
        node.textContent = message;
        node.classList.add('is-shown', 'is-error');
        clearTimeout(toast.timer);
        toast.timer = setTimeout(() => node.classList.remove('is-shown'), 4200);
    }

    /** Sends a form to the cart and says what came back: the new cart, or the messages to show. */
    async function send(form, body, button) {
        button.disabled = true;
        button.classList.add('is-loading');
        try {
            const response = await fetch(form.action, {method: 'POST', body, headers: asJson});
            const result = await response.json().catch(() => ({}));
            if (response.ok && result.cart) return {ok: true, result};
            const messages = Object.values(result.errors || {}).map(list => list[0]);
            const fallback = response.status === 419 ? 'This page has been open for a while. Refresh it and try again.'
                : response.status === 429 ? 'Too many tries. Please wait a moment and try again.'
                : result.message || 'Something went wrong. Please try again.';
            return {ok: false, errors: result.errors || {}, messages: messages.length ? messages : [fallback]};
        } catch {
            return {ok: false, errors: {}, messages: ['We could not reach the clinic. Check your connection and try again.']};
        } finally {
            button.disabled = false;
            button.classList.remove('is-loading');
        }
    }

    function showErrors(box, messages) {
        box.replaceChildren(...messages.map(message => el('div', '', message)));
        box.hidden = !messages.length;
    }

    /* ---------- The cart beside the box ---------- */

    const cart = (() => {
        const list = one('[data-cart-lines]');
        const bar = document.querySelector('[data-cart-bar]');
        const token = one('input[name=_token]')?.value || '';
        const hooks = {visitRemoved: () => {}};

        function draw(summary, added = false) {
            const known = new Set(all('[data-cart-remove]', list).map(button => button.dataset.cartRemove));
            list.replaceChildren(...summary.lines.map(line => {
                const item = el('li', 'bk-line' + (added && !known.has(line.key) ? ' is-new' : ''));
                const text = el('div');
                text.append(el('strong', '', line.name + (line.quantity > 1 ? ' × ' + line.quantity : '')), el('small', '', line.detail));
                if (line.for) text.append(el('em', '', line.for));
                if (line.stale) {
                    item.classList.add('is-stale');
                    text.append(el('span', 'bk-stale', 'This time is no longer free. Remove it and choose another.'));
                }
                const remove = el('button');
                remove.type = 'button';
                remove.title = 'Remove';
                remove.dataset.cartRemove = line.key;
                remove.dataset.type = line.type;
                remove.setAttribute('aria-label', 'Remove ' + line.name);
                remove.innerHTML = icons.x;
                item.append(text, el('b', '', line.price), remove);
                return item;
            }));
            const some = summary.lines.length > 0;
            const items = summary.count + (summary.count === 1 ? ' item' : ' items');
            one('[data-cart-items]').textContent = items;
            one('[data-cart-empty]').hidden = some;
            one('[data-cart-totals]').hidden = !some;
            one('[data-cart-checkout]').hidden = !some;
            one('[data-cart-subtotal]').textContent = summary.subtotal;
            one('[data-cart-tax-label]').textContent = summary.tax_label;
            one('[data-cart-tax]').textContent = summary.tax;
            one('[data-cart-total]').textContent = summary.total;
            if (bar) {
                bar.hidden = !some;
                one('[data-cart-bar-text]', bar).textContent = items + ' · ' + summary.total;
            }
            const badge = document.querySelector('[data-cart-count]');
            if (badge) {
                badge.textContent = summary.count;
                badge.hidden = !summary.count;
            }
            document.querySelector('[data-cart-link]')?.setAttribute('aria-label', 'Cart, ' + items);
            if (added) list.scrollTop = list.scrollHeight;
            document.dispatchEvent(new CustomEvent('bk:cart', {detail: summary}));
        }

        list.addEventListener('click', async event => {
            const button = event.target.closest('[data-cart-remove]');
            if (!button || button.disabled) return;
            const item = button.closest('.bk-line');
            button.disabled = true;
            item.classList.add('is-leaving');
            try {
                const whose = desk ? '?client_id=' + encodeURIComponent(desk.client?.id ?? '') : '';
                const response = await fetch(data.cartUrl + '/' + encodeURIComponent(button.dataset.cartRemove) + whose, {method: 'DELETE', headers: {...asJson, 'X-CSRF-TOKEN': token}});
                const result = await response.json().catch(() => ({}));
                if (!response.ok || !result.cart) throw new Error('not removed');
                if (desk && result.owned) desk.owned = result.owned;
                draw(result.cart);
                if (button.dataset.type === 'service') hooks.visitRemoved();
            } catch {
                item.classList.remove('is-leaving');
                button.disabled = false;
                toast('That could not be removed. Refresh the page and try again.');
            }
        });

        /* Another script on the page hands over a fresh cart, such as the desk after a discount is given. */
        document.addEventListener('bk:cart:show', event => draw(event.detail));

        return {draw, hooks};
    })();

    /* ---------- A visit: treatment, time, details ---------- */

    const visit = (() => {
        const form = one('#book-form');
        if (!form) return null;
        const field = name => form.elements.namedItem(name);
        const select = one('#bk-service');
        const blank = select.options[0];
        const options = Array.from(select.options).filter(option => option.value);
        const about = one('[data-service-about]', form);
        const aboutDefault = about.textContent;
        const optionBox = one('[data-price-options]', form);
        const week = one('#week-start');
        const today = week.min;
        const previous = one('#prev-week');
        const dayStrip = one('#day-strip');
        const slotBox = one('#slot-groups');
        const periods = one('[data-periods]', form);
        const status = one('#slots-status');
        const month = one('[data-month]', form);
        const contact = one('[data-contact]', form);
        const chips = one('[data-chips]', form);
        const consentRow = one('[data-consent]', form);
        const consentOpen = one('[data-consent-open]', form);
        const consentFields = one('[data-consent-fields]', form);
        const consentError = one('[data-consent-error]', form);
        const dialog = one('[data-consent-dialog]', form);
        const pad = one('signature-pad', form);
        const practitioner = one('#bk-practitioner', form);
        const summary = one('[data-summary]', form);
        const errors = one('[data-errors]', form);
        const submit = one('[type=submit]', form);
        const emptyShort = {closed: 'None', full: 'Full', soon: desk ? 'None' : 'Soon'};
        const emptyWords = {closed: 'Not offered', full: 'Fully booked', soon: desk ? 'No times left' : 'Too soon'};
        const dayParts = [['Morning', time => time < '12:00'], ['Afternoon', time => time >= '12:00' && time < '17:00'], ['Evening', time => time >= '17:00']];
        const typed = {me: data.me || {}, other: {}};

        let category = null;
        let service = null;
        let pack = null;
        let owned = null;
        let start = '';
        let days = [];
        let activeDay = '';
        let dayPart = '';
        let request = 0;
        let who = 'me';
        let consentKey = '';

        const longDay = date => formatDay(date, {weekday: 'long', month: 'long', day: 'numeric'});
        const whenText = value => formatDay(value.slice(0, 10), {weekday: 'short', month: 'short', day: 'numeric'}) + ' · ' + formatTime(value.slice(11));
        const isSigned = () => !dialog || (!!field('signed_name').value.trim() && !!pad?.enough && field('consent_accepted').checked);
        const ownAccount = () => !!desk || (who === 'me' && data.signedIn);
        const readPerson = () => desk ? {} : {name: field('name').value.trim(), email: field('email').value.trim(), phone: field('phone').value.trim()};
        const fillPerson = person => ['name', 'email', 'phone'].forEach(name => { field(name).value = person?.[name] || ''; });

        /** Ticks a step's number once that step is complete. */
        function mark(part, done) {
            const column = one('[data-part="' + part + '"]', form);
            column.classList.toggle('is-done', done);
            one('h2 b', column).textContent = done ? '✓' : part;
        }

        function detailsReady() {
            if (desk) return !!desk.client;
            const person = readPerson();
            const known = ownAccount() || (person.name && person.phone && (who === 'other' || person.email));
            return !!known && field('acknowledged').checked && (!service?.consent_form || isSigned());
        }

        /** Keeps the hidden fields, the line above the button and the step ticks in step with what is chosen. */
        function sync() {
            field('starts_at').value = start;
            field('package_id').value = pack ? pack.id : '';
            if (desk) field('client_package_id').value = owned ? owned.id : '';
            const price = owned ? 'from their package' : pack ? pack.price : service?.price;
            summary.classList.remove('is-added');
            summary.classList.toggle('is-ready', !!(service && start));
            summary.textContent = !service ? 'Choose a treatment and a time.'
                : !start ? service.short + ' · ' + price + '. Now pick a time.'
                : service.short + ' · ' + whenText(start) + ' · ' + price;
            mark(1, !!service);
            mark(2, !!start);
            mark(3, detailsReady());
        }

        /* Treatment */

        /** Shows the treatments of one area of care in the list. A treatment already chosen from it stays chosen. */
        function showCategory(name, image) {
            all('[data-zoom-image]', form).forEach(picture => { picture.src = image; });
            if (category === name) return;
            category = name;
            const keep = service && service.category === name;
            select.replaceChildren(blank, ...options.filter(option => option.dataset.category === name));
            select.value = keep ? String(service.id) : '';
            if (!keep) choose(null);
        }

        /**
         * One visit, or the same visit as the first session of a package. At the desk a package the client
         * already has for this treatment comes first and is chosen, so its session is not charged twice.
         */
        function drawPriceOptions() {
            const offers = service ? data.packages.filter(offer => same(offer.service_id, service.id)) : [];
            const theirs = desk && service ? desk.owned.filter(item => same(item.service_id, service.id)) : [];
            owned = theirs.find(item => same(item.id, desk.open.use)) || theirs[0] || null;
            optionBox.hidden = !offers.length && !theirs.length;
            optionBox.replaceChildren();
            if (optionBox.hidden) return;
            const first = owned ? 'own:' + owned.id : '';
            const row = (value, title, note, price) => {
                const label = el('label', 'bk-option');
                const input = el('input');
                input.type = 'radio';
                input.name = 'price_choice';
                input.value = value;
                input.checked = value === first;
                const body = el('span');
                const words = el('span');
                words.append(el('b', '', title), el('small', '', note));
                body.append(words, el('strong', '', price));
                label.append(input, body);
                return label;
            };
            optionBox.append(
                ...theirs.map(item => row('own:' + item.id, 'Use their package', item.name + ' · ' + item.left + (item.left === 1 ? ' session left' : ' sessions left'), 'Included')),
                row('', 'One visit', service.duration + ' min', service.price),
                ...offers.map(offer => row(String(offer.id), offer.sessions + ' sessions', offer.per_visit + ' per visit' + (offer.save ? ' · Save ' + offer.save : ''), offer.price)),
            );
        }

        /**
         * At the desk: who does the chosen treatment. Once a time is chosen only the people free for all of it
         * are listed; before that, choosing someone greys out the times they are not free.
         */
        function drawTeam() {
            if (!practitioner) return;
            const kept = practitioner.value;
            const does = service ? desk.does[service.id] || [] : [];
            const free = start ? days.find(day => day.date === start.slice(0, 10))?.team?.[start.slice(11)] || [] : null;
            const blank = el('option', '', 'Choose at check-in');
            blank.value = '';
            practitioner.replaceChildren(blank, ...desk.team.filter(member => does.includes(member.id) && (!free || free.includes(member.id))).map(member => {
                const option = el('option', '', member.name);
                option.value = member.id;
                return option;
            }));
            practitioner.value = Array.from(practitioner.options).some(option => option.value === kept) ? kept : '';
        }

        function choose(next) {
            service = next;
            pack = null;
            start = '';
            about.textContent = service ? service.about : aboutDefault;
            drawPriceOptions();
            drawTeam();
            setConsent();
            showErrors(errors, []);
            loadWeek();
        }

        /** Opens a treatment from a link, in the tab of its area of care. */
        function pick(item) {
            select.value = String(item.id);
            choose(item);
        }

        select.addEventListener('change', () => choose(byId(data.services, select.value) || null));
        optionBox.addEventListener('change', event => {
            const value = event.target.value;
            owned = desk && value.startsWith('own:') ? desk.owned.find(item => same(item.id, value.slice(4))) || null : null;
            pack = owned ? null : byId(data.packages, value) || null;
            sync();
        });
        practitioner?.addEventListener('change', () => {
            const day = days.find(item => item.date === activeDay);
            if (!day) return;
            const top = slotBox.scrollTop;
            drawSlots(day);
            slotBox.scrollTop = top;
        });

        /* Time */

        function setMonth(first, last) {
            const from = formatDay(first, {month: 'long', year: 'numeric'});
            const to = formatDay(last, {month: 'long', year: 'numeric'});
            month.textContent = from === to ? from : formatDay(first, {month: 'short'}) + ' – ' + formatDay(last, {month: 'short', year: 'numeric'});
        }

        function dayButton(date, lines, label) {
            const button = el('button', 'bk-day');
            button.type = 'button';
            button.setAttribute('role', 'tab');
            button.setAttribute('aria-selected', 'false');
            button.setAttribute('aria-label', label);
            button.append(...lines.map(line => el('span', '', line)));
            button.dataset.day = date;
            return button;
        }

        /** The week before a treatment is chosen: the days are shown, with nothing to pick yet. */
        function blankWeek() {
            days = [];
            const first = week.value;
            dayStrip.replaceChildren(...Array.from({length: 7}, (unused, index) => {
                const date = shiftDate(first, index);
                const button = dayButton(date, [date === today ? 'Today' : formatDay(date, {weekday: 'short'}), formatDay(date, {day: 'numeric'}), '·'], longDay(date));
                button.classList.add('is-idle');
                button.disabled = true;
                return button;
            }));
            setMonth(first, shiftDate(first, 6));
            periods.hidden = true;
            const wait = el('div', 'bk-wait');
            wait.append(el('strong', '', 'Pick a treatment first'), el('span', '', 'Its open days and times show here.'));
            slotBox.replaceChildren(wait);
            status.textContent = 'Choose a treatment to see its open times.';
        }

        function drawDays() {
            dayStrip.replaceChildren(...days.map(day => {
                const count = day.slots.length;
                const button = dayButton(
                    day.date,
                    [day.date === today ? 'Today' : formatDay(day.date, {weekday: 'short'}), formatDay(day.date, {day: 'numeric'}), count ? count + (count === 1 ? ' time' : ' times') : emptyShort[day.reason] || 'None'],
                    longDay(day.date) + (count ? ', ' + count + ' times open' : ', ' + (emptyWords[day.reason] || 'no times').toLowerCase()),
                );
                button.classList.toggle('is-empty', !count);
                button.onclick = () => chooseDay(day.date);
                return button;
            }));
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

        /** Why a day has no times, with what the client can do instead. */
        function emptyDay(day) {
            const box = el('div', 'bk-wait');
            if (day.reason === 'soon' && desk) {
                box.append(el('strong', '', 'No times left on this day'), el('span', '', 'Choose another day.'));
                return box;
            }
            if (day.reason === 'soon') {
                box.append(el('strong', '', 'Too soon to book online'), noticeNote(day.date === today ? 'Times today' : 'Times on this day'));
                return box;
            }
            box.append(
                el('strong', '', day.reason === 'closed' ? 'Not offered on ' + formatDay(day.date, {weekday: 'long'}) + 's' : day.reason === 'full' ? 'Fully booked' : 'No times on this day'),
                el('span', '', day.reason === 'full' ? 'Every time that fits this treatment is taken. Choose another day.' : 'Choose another day.'),
            );
            if (day.notice && !desk) box.append(noticeNote(day.date === today ? 'Earlier times today' : 'Earlier times on this day'));
            return box;
        }

        /** The times of one day. A long day is split into morning, afternoon and evening so it fits without scrolling. */
        function drawSlots(day) {
            slotBox.replaceChildren();
            periods.hidden = true;
            if (!day.slots.length) {
                slotBox.append(emptyDay(day));
                status.textContent = longDay(day.date) + ' · ' + (emptyWords[day.reason] || 'No times');
                return;
            }
            const groups = dayParts.map(([name, matches]) => ({name, times: day.slots.filter(matches)})).filter(group => group.times.length);
            const split = day.slots.length > 15 && groups.length > 1;
            if (split) {
                if (!groups.some(group => group.name === dayPart)) dayPart = groups[0].name;
                periods.replaceChildren(...groups.map(group => {
                    const button = el('button');
                    button.type = 'button';
                    button.setAttribute('role', 'tab');
                    button.setAttribute('aria-selected', String(group.name === dayPart));
                    button.innerHTML = icons[group.name];
                    button.append(group.name, el('small', '', String(group.times.length)));
                    button.onclick = () => {
                        dayPart = group.name;
                        drawSlots(day);
                    };
                    return button;
                }));
                periods.hidden = false;
            }
            (split ? groups.filter(group => group.name === dayPart) : groups).forEach(group => {
                const block = el('div', 'bk-slot-group');
                if (!split) {
                    const heading = el('h3');
                    heading.innerHTML = icons[group.name];
                    heading.append(group.name);
                    block.append(heading);
                }
                const grid = el('div', 'bk-slot-grid');
                const wanted = practitioner?.value ? Number(practitioner.value) : 0;
                group.times.forEach(time => {
                    const button = el('button', 'bk-slot', formatTime(time));
                    button.type = 'button';
                    button.dataset.slot = day.date + 'T' + time;
                    button.setAttribute('aria-pressed', String(button.dataset.slot === start));
                    button.setAttribute('aria-label', longDay(day.date) + ' at ' + formatTime(time));
                    button.onclick = () => chooseSlot(button.dataset.slot);
                    if (wanted && day.team && !(day.team[time] || []).includes(wanted) && button.dataset.slot !== start) {
                        button.disabled = true;
                        button.title = practitioner.selectedOptions[0].textContent + ' is not free at this time';
                    }
                    grid.append(button);
                });
                block.append(grid);
                slotBox.append(block);
            });
            if (day.notice && !desk) slotBox.append(noticeNote(day.date === today ? 'Earlier times today' : 'Earlier times on this day'));
            status.textContent = longDay(day.date) + ' · ' + day.slots.length + (day.slots.length === 1 ? ' open time' : ' open times');
            slotBox.scrollTop = 0;
        }

        function chooseDay(date) {
            const day = days.find(item => item.date === date);
            if (!day) return;
            activeDay = date;
            all('[data-day]', dayStrip).forEach(button => button.setAttribute('aria-selected', String(button.dataset.day === date)));
            if (start.slice(0, 10) !== date) start = '';
            drawSlots(day);
            drawTeam();
            sync();
        }

        function chooseSlot(value) {
            start = value;
            all('[data-slot]', slotBox).forEach(button => button.setAttribute('aria-pressed', String(button.dataset.slot === value)));
            drawTeam();
            showErrors(errors, []);
            sync();
            if (stacked.matches) one('[data-part="3"]', form).scrollIntoView({block: 'start', behavior: reduceMotion ? 'auto' : 'smooth'});
        }

        function drawSkeleton() {
            dayStrip.replaceChildren(...Array.from({length: 7}, () => el('span', 'bk-day skeleton')));
            const grid = el('div', 'bk-slot-grid');
            grid.append(...Array.from({length: 10}, () => el('span', 'bk-slot skeleton')));
            slotBox.replaceChildren(grid);
            periods.hidden = true;
        }

        /** Loads the open times of the chosen treatment for the week shown, and opens the day last looked at when it has times. */
        async function loadWeek() {
            const ticket = ++request;
            start = '';
            if (!week.value || week.value < today) week.value = today;
            previous.disabled = week.value <= today;
            drawTeam();
            sync();
            if (!service) {
                blankWeek();
                return;
            }
            drawSkeleton();
            status.textContent = 'Finding open times…';
            try {
                const url = new URL(data.slotsUrl);
                url.search = new URLSearchParams({service_id: service.id, date: week.value, ...(desk?.client ? {client_id: desk.client.id} : {})});
                const response = await fetch(url, {headers: desk ? asJson : {Accept: 'application/json'}});
                if (!response.ok) throw new Error('request failed');
                const payload = await response.json();
                if (ticket !== request) return;
                days = payload.days;
                setMonth(days[0].date, days[days.length - 1].date);
                drawDays();
                const open = days.find(day => day.date === activeDay && day.slots.length) || days.find(day => day.slots.length);
                if (open) {
                    chooseDay(open.date);
                    return;
                }
                const none = el('div', 'bk-wait');
                const next = el('button', 'btn btn-ghost btn-sm', 'See next week →');
                next.type = 'button';
                next.onclick = () => one('#next-week').click();
                none.append(el('strong', '', 'No open times this week'), el('span', '', 'Try the week after.'), next);
                slotBox.replaceChildren(none);
                status.textContent = 'Nothing open from ' + formatDay(days[0].date, {month: 'short', day: 'numeric'}) + ' to ' + formatDay(days[days.length - 1].date, {month: 'short', day: 'numeric'}) + '.';
            } catch {
                if (ticket !== request) return;
                dayStrip.replaceChildren();
                slotBox.replaceChildren();
                periods.hidden = true;
                status.textContent = 'Open times could not be loaded. ';
                const retry = el('button', 'bk-link', 'Try again');
                retry.type = 'button';
                retry.onclick = () => loadWeek();
                status.append(retry);
            }
        }

        week.addEventListener('change', () => {
            activeDay = week.value;
            loadWeek();
        });
        previous.addEventListener('click', () => {
            const date = shiftDate(week.value || today, -7);
            week.value = date < today ? today : date;
            loadWeek();
        });
        one('#next-week').addEventListener('click', () => {
            week.value = shiftDate(week.value || today, 7);
            loadWeek();
        });
        one('.bk-date', form).addEventListener('click', event => {
            if (event.target === week) return;
            event.preventDefault();
            try { week.showPicker(); } catch { week.focus(); }
        });

        /* Details */

        /** Me or someone else. A signed-in client booking for themselves needs no contact fields. */
        function applyWho() {
            if (desk) return;
            all('[data-who]', form).forEach(node => { node.hidden = node.dataset.who !== who || (node === chips && !one('[data-person]', chips)); });
            const own = ownAccount();
            contact.hidden = own;
            all('input', contact).forEach(input => { input.disabled = own; });
            all('[data-label-me]', contact).forEach(label => { label.textContent = who === 'me' ? label.dataset.labelMe : label.dataset.labelOther; });
            field('email').placeholder = who === 'me' ? 'you@example.com' : 'name@example.com';
        }

        all('[name=for]', form).forEach(radio => radio.addEventListener('change', () => {
            if (!ownAccount()) typed[who] = readPerson();
            who = field('for').value;
            applyWho();
            if (!ownAccount()) fillPerson(typed[who]);
            all('[data-person]', chips).forEach(chip => chip.classList.remove('is-on'));
            showErrors(errors, []);
            sync();
        }));

        chips?.addEventListener('click', event => {
            const chip = event.target.closest('[data-person]');
            if (!chip) return;
            fillPerson(JSON.parse(chip.dataset.person));
            all('[data-person]', chips).forEach(other => other.classList.toggle('is-on', other === chip));
            sync();
        });

        /** Keeps the person just booked for, so the next visit can use the same details in one tap. */
        function rememberPerson() {
            if (desk) return;
            const person = readPerson();
            if (who === 'me') {
                if (!data.signedIn) typed.me = person;
                return;
            }
            typed.other = person;
            if (!person.name || all('[data-person]', chips).some(chip => chip.textContent.trim().toLowerCase() === person.name.toLowerCase())) return;
            const chip = el('button', 'is-on', person.name);
            chip.type = 'button';
            chip.dataset.person = JSON.stringify(person);
            chips.append(chip);
            chips.hidden = false;
        }

        /* Consent, when the treatment has a form to sign online */

        function resetConsent() {
            field('consent_accepted').checked = false;
            field('signed_name').value = '';
            field('consent_responses').value = '';
            pad?.clear?.();
            showSigned();
        }

        function showSigned() {
            const done = isSigned();
            consentRow.classList.toggle('is-signed', done);
            consentOpen.textContent = done ? 'Signed · change' : 'Read and sign';
        }

        function setConsent() {
            const template = service?.consent_form || null;
            const key = template ? template.id + ':' + template.version : '';
            one('[data-clinic-consent]', form).hidden = !!template || !service?.requires_consent;
            if (!dialog) return;
            consentRow.hidden = !template;
            consentFields.disabled = !template;
            if (key === consentKey) return;
            consentKey = key;
            field('consent_template_id').value = template?.id || '';
            field('consent_version').value = template?.version || '';
            all('[data-consent-name]', form).forEach(node => { node.textContent = template?.name || ''; });
            one('[data-consent-terms]', form).textContent = template?.content || '';
            resetConsent();
        }

        consentOpen?.addEventListener('click', () => {
            consentError.hidden = true;
            if (!field('signed_name').value && who === 'me') field('signed_name').value = ownAccount() ? '' : field('name').value.trim();
            dialog.showModal();
        });
        all('[data-consent-close]', form).forEach(button => button.addEventListener('click', () => dialog.close()));
        one('[data-consent-done]', form)?.addEventListener('click', () => {
            const missing = !field('signed_name').value.trim() ? 'Type your full name to sign the form.'
                : !pad?.enough ? 'Draw your signature in the box.'
                : !field('consent_accepted').checked ? 'Tick the box to confirm you have read the form.' : '';
            consentError.textContent = missing;
            consentError.hidden = !missing;
            if (!missing) dialog.close();
        });
        dialog?.addEventListener('close', () => {
            showSigned();
            sync();
        });
        dialog?.addEventListener('keydown', event => {
            if (event.key === 'Enter' && event.target.matches('input')) event.preventDefault();
        });

        /* Adding the visit to the cart */

        /** The first thing still missing, as [message, what to focus, step], or null when the visit can be added. */
        function missing() {
            if (!service) return ['Choose a treatment first.', one('.pick-button', form) || select, 1];
            if (!start) return ['Choose a day and a time for ' + service.short + '.', null, 2];
            if (desk && !desk.client) return ['Choose the client at the top first.', document.querySelector('.bk-client .pick-button'), 3];
            if (!ownAccount()) {
                const person = readPerson();
                if (!person.name) return [who === 'me' ? 'Add your full name.' : 'Add the full name of the person visiting.', field('name'), 3];
                if (!person.phone) return [who === 'me' ? 'Add your phone number.' : 'Add a phone number for the person visiting.', field('phone'), 3];
                if (who === 'me' && !person.email) return ['Add your email. Your account will use it.', field('email'), 3];
                if (person.email && !field('email').checkValidity()) return ['That email does not look right.', field('email'), 3];
            }
            if (service.consent_form && !isSigned()) return ['Please read and sign the consent form.', consentOpen, 3];
            if (!desk && !field('acknowledged').checked) return ['Please tick the box to agree.', field('acknowledged'), 3];
            return null;
        }

        function nudge(part) {
            const column = one('[data-part="' + part + '"]', form);
            column.classList.remove('is-nudged');
            void column.offsetWidth;
            column.classList.add('is-nudged');
            if (stacked.matches) column.scrollIntoView({block: 'start', behavior: reduceMotion ? 'auto' : 'smooth'});
        }

        form.addEventListener('input', () => {
            if (!errors.hidden) showErrors(errors, []);
            sync();
        });

        form.addEventListener('submit', async event => {
            event.preventDefault();
            const gap = missing();
            if (gap) {
                showErrors(errors, [gap[0]]);
                nudge(gap[2]);
                gap[1]?.focus({preventScroll: !stacked.matches});
                return;
            }
            const body = new FormData(form);
            body.delete('price_choice');
            const answer = await send(form, body, submit);
            if (!answer.ok) {
                showErrors(errors, answer.messages);
                if (answer.errors.starts_at || answer.errors.staff_id) {
                    nudge(2);
                    loadWeek();
                }
                return;
            }
            const added = (pack ? pack.sessions + ' sessions of ' : '') + service.short + ' · ' + whenText(start);
            cart.draw(answer.result.cart, true);
            rememberPerson();
            if (desk) {
                desk.owned = answer.result.owned || desk.owned;
                field('notes').value = '';
            }
            select.value = '';
            choose(null);
            summary.textContent = desk ? '✓ Added: ' + added + '. Add another, or confirm the booking.' : '✓ In your cart: ' + added + '. Add another, or check out.';
            summary.classList.add('is-added');
            if (stacked.matches) root.scrollIntoView({block: 'start', behavior: reduceMotion ? 'auto' : 'smooth'});
            else one('.pick-button', form)?.focus({preventScroll: true});
        });

        cart.hooks.visitRemoved = () => {
            if (!service) return;
            if (desk) {
                pack = null;
                drawPriceOptions();
            }
            loadWeek();
        };

        applyWho();
        return {showCategory, pick};
    })();

    /* ---------- Packages, skin care and gift cards ---------- */

    all('form[data-simple]').forEach(form => {
        const kind = form.dataset.simple;
        const field = name => form.elements.namedItem(name);
        const summary = one('[data-summary]', form);
        const summaryDefault = summary.textContent;
        const errors = one('[data-errors]', form);
        const submit = one('[type=submit]', form);
        const validEmail = name => !field(name).value.trim() || field(name).checkValidity();
        let describe = () => summaryDefault;
        let missing = () => null;
        let afterAdd = () => {};

        if (kind === 'package') {
            const select = field('id');
            const about = one('[data-package-about]', form);
            const aboutDefault = about.textContent;
            const chosen = () => byId(data.packages, select.value);
            const forOther = () => field('for').value === 'other';
            const draw = () => {
                const item = chosen();
                all('[data-package-card]', form).forEach(card => { card.hidden = !item || !same(card.dataset.packageCard, item.id); });
                about.textContent = item ? item.about || item.sessions + ' sessions of ' + (item.treatment || 'this treatment') + '.' : aboutDefault;
                if (item?.image) all('[data-zoom-image]', form).forEach(picture => { picture.src = item.image; });
                all('[data-who]', form).forEach(node => {
                    node.hidden = node.dataset.who !== field('for').value;
                    all('input', node).forEach(input => { input.disabled = node.hidden; });
                });
            };
            select.addEventListener('change', draw);
            all('[name=for]', form).forEach(radio => radio.addEventListener('change', draw));
            describe = () => {
                const item = chosen();
                return item ? item.name + ' · ' + item.price + (forOther() ? ' · as a gift' : '') : summaryDefault;
            };
            missing = () => !chosen() ? ['Choose a package first.', one('.pick-button', form) || select]
                : forOther() && !field('recipient_name').value.trim() ? ['Who is the package for? Add their name.', field('recipient_name')]
                : forOther() && !validEmail('recipient_email') ? ['That email does not look right.', field('recipient_email')] : null;
            afterAdd = () => {
                select.value = '';
                ['recipient_name', 'recipient_email', 'recipient_phone', 'message'].forEach(name => { field(name).value = ''; });
                draw();
            };
            draw();
        }

        if (kind === 'product') {
            const select = field('id');
            const about = one('[data-product-about]', form);
            const aboutDefault = about.textContent;
            select.addEventListener('change', () => { about.textContent = select.selectedOptions[0]?.dataset.about || aboutDefault; });
            describe = () => select.value ? select.selectedOptions[0].textContent.trim() + (Number(field('quantity').value) > 1 ? ' × ' + field('quantity').value : '') : summaryDefault;
            missing = () => !select.value ? ['Choose a product first.', one('.pick-button', form) || select]
                : !(Number(field('quantity').value) >= 1 && Number(field('quantity').value) <= 20) ? ['Choose a quantity from 1 to 20.', field('quantity')] : null;
            afterAdd = () => {
                select.value = '';
                field('quantity').value = 1;
                about.textContent = aboutDefault;
            };
        }

        if (kind === 'gift') {
            const amount = field('gift_amount');
            const packs = field('gift_package_id');
            const card = one('.bk-giftcard', root);
            const isPackage = () => field('gift_kind').value === 'package';
            const draw = () => {
                all('[data-gift]', form).forEach(block => {
                    block.hidden = block.dataset.gift !== field('gift_kind').value;
                    all('input, select', block).forEach(input => { input.disabled = block.hidden; });
                });
                all('[data-amount]', form).forEach(button => button.setAttribute('aria-pressed', String(same(button.dataset.amount, amount.value))));
                const name = field('recipient_name').value.trim();
                if (card) {
                    one('[data-gift-value]', card).textContent = isPackage() ? packs.selectedOptions[0]?.dataset.price || '' : '$' + (Number(amount.value) || 0);
                    one('[data-gift-for]', card).textContent = 'For ' + (name || 'someone special');
                }
            };
            all('[data-amount]', form).forEach(button => button.addEventListener('click', () => {
                amount.value = button.dataset.amount;
                amount.dispatchEvent(new Event('input', {bubbles: true}));
            }));
            form.addEventListener('input', draw);
            form.addEventListener('change', draw);
            describe = () => 'Gift card · ' + (isPackage() ? packs.selectedOptions[0]?.textContent.trim() || '' : '$' + (Number(amount.value) || 0));
            missing = () => !isPackage() && !(Number(amount.value) >= 25 && Number(amount.value) <= 1000) ? ['A gift card can be worth $25 to $1,000.', amount]
                : !field('recipient_name').value.trim() ? ['Who is the gift card for? Add their name.', field('recipient_name')]
                : !validEmail('recipient_email') ? ['That email does not look right.', field('recipient_email')] : null;
            afterAdd = () => {
                ['recipient_name', 'recipient_email', 'recipient_phone', 'message'].forEach(name => { field(name).value = ''; });
                draw();
            };
            draw();
        }

        const refresh = () => {
            if (!errors.hidden) showErrors(errors, []);
            summary.classList.remove('is-added');
            summary.textContent = describe();
            summary.classList.toggle('is-ready', summary.textContent !== summaryDefault);
        };
        form.addEventListener('input', refresh);
        form.addEventListener('change', refresh);

        form.addEventListener('submit', async event => {
            event.preventDefault();
            const gap = desk && !desk.client ? ['Choose the client at the top first.', document.querySelector('.bk-client .pick-button')] : missing();
            if (gap) {
                showErrors(errors, [gap[0]]);
                gap[1]?.focus();
                return;
            }
            const body = new FormData(form);
            if (kind === 'package') {
                if (body.get('for') === 'other') {
                    body.set('type', 'gift_card');
                    body.set('gift_kind', 'package');
                    body.set('gift_package_id', body.get('id'));
                    body.delete('id');
                }
                body.delete('for');
            }
            const label = describe();
            const answer = await send(form, body, submit);
            if (!answer.ok) {
                showErrors(errors, answer.messages);
                return;
            }
            cart.draw(answer.result.cart, true);
            afterAdd();
            summary.textContent = (desk ? '✓ Added: ' : '✓ In your cart: ') + label + '.';
            summary.classList.remove('is-ready');
            summary.classList.add('is-added');
        });
    });

    /* ---------- Tabs, the picture and links from the website ---------- */

    const tabs = all('.bk-tab');
    const panels = all('[data-panel]');

    function openTab(tab, focus = false) {
        tabs.forEach(other => {
            other.setAttribute('aria-selected', String(other === tab));
            other.tabIndex = other === tab ? 0 : -1;
        });
        panels.forEach(panel => { panel.hidden = panel.dataset.panel !== tab.dataset.tab; });
        if (tab.dataset.tab === 'visit') visit?.showCategory(tab.dataset.category, tab.dataset.image);
        const strip = tab.parentElement;
        if (strip.scrollWidth > strip.clientWidth) strip.scrollLeft = tab.offsetLeft - strip.offsetLeft - 16;
        if (focus) tab.focus();
    }
    tabs.forEach(tab => tab.addEventListener('click', () => openTab(tab)));
    one('.bk-tabs').addEventListener('keydown', event => {
        const at = tabs.indexOf(document.activeElement);
        const to = {ArrowRight: at + 1, ArrowLeft: at - 1, Home: 0, End: tabs.length - 1}[event.key];
        if (at < 0 || to === undefined) return;
        event.preventDefault();
        openTab(tabs[(to + tabs.length) % tabs.length], true);
    });

    all('[data-zoom]').forEach(button => button.addEventListener('click', event => {
        event.stopPropagation();
        const open = !button.classList.contains('is-open');
        all('[data-zoom].is-open').forEach(other => other.classList.remove('is-open'));
        button.classList.toggle('is-open', open);
    }));
    document.addEventListener('click', () => all('[data-zoom].is-open').forEach(button => button.classList.remove('is-open')));
    document.addEventListener('keydown', event => {
        if (event.key === 'Escape') all('[data-zoom].is-open').forEach(button => button.classList.remove('is-open'));
    });

    /** Links from the website: #service=ID opens that treatment, #category=Name its area of care, #packages and #gift their tabs. */
    function openFromLink() {
        let wanted = location.hash.slice(1);
        try { wanted = decodeURIComponent(wanted); } catch { return false; }
        if (wanted.startsWith('service=')) {
            const item = byId(data.services, wanted.slice(8));
            const tab = item && tabs.find(other => other.dataset.category === item.category);
            if (!tab) return false;
            openTab(tab);
            visit?.pick(item);
            return true;
        }
        const tab = wanted.startsWith('category=') ? tabs.find(other => other.dataset.category === wanted.slice(9)) : tabs.find(other => other.dataset.tab !== 'visit' && other.dataset.tab === wanted);
        if (tab) openTab(tab);
        return !!tab;
    }

    /* From a client's profile staff arrive with the treatment to book, and the package to use for it. */
    const asked = desk?.open.service ? byId(data.services, desk.open.service) : null;
    const askedTab = asked && tabs.find(tab => tab.dataset.category === asked.category);
    if (askedTab) {
        openTab(askedTab);
        visit?.pick(asked);
    } else if (!openFromLink()) {
        openTab(tabs.find(tab => tab.getAttribute('aria-selected') === 'true') || tabs[0]);
    }
    /* A link on this page itself, such as "Gift cards" in the footer, also brings the box back into view. */
    window.addEventListener('hashchange', () => {
        if (openFromLink()) window.scrollTo(0, 0);
    });
})();
