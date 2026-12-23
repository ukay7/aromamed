/**
 * Booking at the desk, around the booking box (book-one.js fills the box itself).
 * Here: choosing the client at the top, adding someone who is not a client yet, the drafts waiting in the
 * bar, the discount on the booking, and confirming, keeping or discarding the booking being filled.
 * A booking is saved as the client's draft every time something goes in or out of it, so nothing here
 * needs a save step: "Save as draft" only steps away to the next client.
 */
(() => {
    'use strict';
    const bar = document.querySelector('[data-desk-drafts]');
    if (!bar) return;
    const desk = window.aromaBooking?.desk || null;
    const pageUrl = bar.dataset.page;
    const draftsUrl = bar.dataset.url;
    const openClient = desk?.client?.id || null;
    const headers = {
        Accept: 'application/json', 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest',
        'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]')?.content || '', 'X-Clinic-Branch': bar.dataset.branch,
    };
    const cross = '<svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"/></svg>';
    const el = (tag, className, text) => {
        const node = document.createElement(tag);
        if (className) node.className = className;
        if (text !== undefined) node.textContent = text;
        return node;
    };

    /** Calls the staff booking API and gives back what it answered, or throws the message to show. */
    async function call(url, method = 'GET', body = null) {
        let response;
        try {
            response = await fetch(url, {method, headers, body: body ? JSON.stringify(body) : null});
        } catch {
            throw new Error('The clinic could not be reached. Check the connection and try again.');
        }
        const result = await response.json().catch(() => ({}));
        if (response.ok) return result;
        const first = Object.values(result.errors || {})[0]?.[0];
        throw new Error(first || (response.status === 419 ? 'This page has been open for a while. Refresh it and try again.'
            : response.status === 403 ? 'You do not have access to do this.'
            : response.status === 409 ? 'The branch was changed in another tab. Refresh this page.'
            : result.message || 'Something went wrong. Please try again.'));
    }

    /** A short message at the bottom of the screen. One left for the next page shows after it loads. */
    function toast(message, problem = false) {
        let node = document.querySelector('.cart-toast');
        if (!node) {
            node = el('div', 'cart-toast');
            node.setAttribute('role', 'status');
            document.body.append(node);
        }
        node.textContent = message;
        node.classList.toggle('is-error', problem);
        node.classList.add('is-shown');
        clearTimeout(toast.timer);
        toast.timer = setTimeout(() => node.classList.remove('is-shown'), 4200);
    }
    function leaveWith(message, url) {
        try { sessionStorage.setItem('desk.flash', message); } catch { /* the message is a nicety */ }
        location.href = url;
    }
    try {
        const waiting = sessionStorage.getItem('desk.flash');
        if (waiting) {
            sessionStorage.removeItem('desk.flash');
            setTimeout(() => toast(waiting), 250);
        }
    } catch { /* private mode: no message */ }

    /**
     * A button that throws something away asks once more first: the first press arms it and changes its
     * words, the second within a few seconds does it.
     */
    function twice(button, words, act) {
        if (button.dataset.armed) {
            delete button.dataset.armed;
            act();
            return;
        }
        const before = button.innerHTML;
        const title = button.title;
        button.dataset.armed = '1';
        button.classList.add('is-armed');
        button.textContent = words;
        button.title = 'Press again to confirm';
        setTimeout(() => {
            if (!button.isConnected || !button.dataset.armed) return;
            delete button.dataset.armed;
            button.classList.remove('is-armed');
            button.innerHTML = before;
            button.title = title;
        }, 4000);
    }

    /** The page of a client's booking, keeping the treatment being looked at. */
    function bookingOf(clientId) {
        const url = new URL(pageUrl);
        if (clientId) url.searchParams.set('client', clientId);
        const looking = document.querySelector('#bk-service')?.value;
        if (clientId && looking) url.searchParams.set('service', looking);
        return url.toString();
    }

    /* ---------- Drafts in the bar ---------- */

    function drawDrafts(drafts) {
        const label = el('span', 'desk-drafts-label', 'Drafts');
        label.hidden = !drafts.length;
        bar.replaceChildren(label, ...drafts.map(draft => {
            const chip = el('span', 'desk-draft' + (draft.client_id === openClient ? ' is-open' : ''));
            const link = el('a', '', draft.name + ' ');
            link.href = pageUrl + '?client=' + draft.client_id;
            link.title = draft.name + ' · ' + draft.count + (draft.count === 1 ? ' item' : ' items') + ' · ' + draft.total + ' · saved ' + draft.updated + (draft.by ? ' by ' + draft.by : '');
            link.append(el('b', '', String(draft.count)));
            const remove = el('button');
            remove.type = 'button';
            remove.dataset.draftDiscard = draft.client_id;
            remove.dataset.name = draft.name;
            remove.title = 'Discard this draft';
            remove.setAttribute('aria-label', 'Discard the draft of ' + draft.name);
            remove.innerHTML = cross;
            chip.append(link, remove);
            return chip;
        }));
    }

    async function refreshDrafts() {
        try {
            drawDrafts((await call(draftsUrl)).drafts);
        } catch { /* the bar keeps what it showed */ }
    }

    bar.addEventListener('click', event => {
        const button = event.target.closest('[data-draft-discard]');
        if (!button) return;
        twice(button, 'Discard?', async () => {
            const clientId = Number(button.dataset.draftDiscard);
            button.disabled = true;
            try {
                const result = await call(draftsUrl + '/' + clientId, 'DELETE');
                if (clientId === openClient) leaveWith('Draft discarded.', bookingOf(clientId));
                else {
                    drawDrafts(result.drafts);
                    toast('Draft of ' + button.dataset.name + ' discarded.');
                }
            } catch (error) {
                button.disabled = false;
                toast(error.message, true);
            }
        });
    });

    if (!desk) return;

    /* ---------- The client being booked ---------- */

    const picker = document.querySelector('#bk-client');
    picker?.addEventListener('change', () => { location.href = bookingOf(picker.value); });
    picker?.addEventListener('pick:search', async event => {
        const url = new URL(desk.clientsUrl);
        url.search = new URLSearchParams({search: event.detail, ...(openClient ? {keep: openClient} : {})});
        try {
            const rows = await call(url);
            const kept = picker.value;
            picker.replaceChildren(picker.options[0], ...rows.map(row => {
                const option = el('option', '', row.label);
                option.value = row.id;
                return option;
            }));
            picker.value = kept;
        } catch { /* the list keeps what it showed */ }
    });

    const dialog = document.querySelector('[data-desk-client-dialog]');
    if (dialog) {
        const form = dialog.querySelector('form');
        const error = dialog.querySelector('[data-desk-client-error]');
        const submit = form.querySelector('[type=submit]');
        document.querySelector('[data-desk-new]')?.addEventListener('click', () => {
            form.reset();
            error.hidden = true;
            dialog.showModal();
            form.elements.namedItem('name').focus();
        });
        dialog.querySelectorAll('[data-desk-client-close]').forEach(button => button.addEventListener('click', () => dialog.close()));
        form.addEventListener('submit', async event => {
            event.preventDefault();
            const value = name => form.elements.namedItem(name).value.trim();
            const gap = !value('name') ? 'Add the client’s full name.' : !value('phone') ? 'Add a phone number for the client.'
                : value('email') && !form.elements.namedItem('email').checkValidity() ? 'That email does not look right.' : '';
            error.textContent = gap;
            error.hidden = !gap;
            if (gap) return;
            submit.disabled = true;
            try {
                const result = await call(desk.clientsUrl, 'POST', {name: value('name'), phone: value('phone'), email: value('email') || null});
                leaveWith(result.message, bookingOf(result.id));
            } catch (problem) {
                error.textContent = problem.message;
                error.hidden = false;
                submit.disabled = false;
            }
        });
    }

    /* ---------- Confirm, keep as a draft, discard ---------- */

    const errors = document.querySelector('[data-desk-errors]');
    const actions = document.querySelector('[data-desk-actions]');
    const note = document.querySelector('[data-desk-note]');
    const confirmButtons = Array.from(document.querySelectorAll('[data-desk-confirm]'));
    const showError = message => {
        errors.textContent = message;
        errors.hidden = !message;
        if (message) errors.scrollIntoView({block: 'nearest'});
    };

    /**
     * The discount on the booking: an amount or a percent, typed under the totals. It is saved with the draft
     * a moment after typing stops, and the totals are drawn again from what the clinic answers.
     */
    const discount = (() => {
        const box = document.querySelector('[data-desk-discount]');
        if (!box) return null;
        const input = box.querySelector('input');
        const kinds = Array.from(box.querySelectorAll('[data-discount-kind]'));
        const hint = document.querySelector('[data-desk-discount-hint]');
        const row = document.querySelector('[data-cart-discount-row]');
        const typed = () => input.value.trim().replace(',', '.');
        const kind = () => kinds.find(button => button.getAttribute('aria-pressed') === 'true')?.dataset.discountKind || 'amount';
        const state = () => kind() + ':' + (Number(typed()) || 0);
        const choose = which => kinds.forEach(button => button.setAttribute('aria-pressed', String(button.dataset.discountKind === which)));
        let saved = state();
        let note = hint.textContent.trim();
        let timer = null;
        let run = 0;
        const say = message => {
            hint.textContent = message || '';
            hint.hidden = !message;
            input.classList.toggle('is-wrong', !!message);
        };
        /** What is typed, ready to send, or the words to show when it is not a discount. */
        const read = () => {
            const value = typed();
            if (value !== '' && !/^\d+(\.\d{1,2})?$/.test(value)) return {problem: 'Type the discount as a number, like 10 or 12.50.'};
            return {discount_type: kind(), discount_value: value === '' ? 0 : Number(value)};
        };
        async function save() {
            clearTimeout(timer);
            if (!openClient) return;
            const sending = read();
            if (sending.problem) {
                say(sending.problem);
                return;
            }
            if (state() === saved) {
                say(note);
                return;
            }
            const mine = ++run;
            const asked = state();
            try {
                const result = await call(desk.discountUrl, 'POST', {client_id: openClient, ...sending});
                if (mine !== run) return;
                saved = asked;
                say('');
                document.dispatchEvent(new CustomEvent('bk:cart:show', {detail: result.cart}));
            } catch (problem) {
                if (mine === run) say(problem.message);
            }
        }
        input.addEventListener('input', () => {
            /* "10%" or "$10" typed with its sign chooses percent or dollars. */
            const sign = /%\s*$/.test(input.value) ? 'percent' : /^\s*\$/.test(input.value) ? 'amount' : null;
            if (sign) {
                choose(sign);
                input.value = input.value.replace(/[%$\s]/g, '');
            }
            clearTimeout(timer);
            timer = setTimeout(save, 500);
        });
        input.addEventListener('change', save);
        input.addEventListener('keydown', event => {
            if (event.key !== 'Enter') return;
            event.preventDefault();
            save();
        });
        kinds.forEach(button => button.addEventListener('click', () => {
            choose(button.dataset.discountKind);
            save();
        }));
        return {
            read,
            say,
            /**
             * Shows the discount the clinic has for this booking. The field follows it too, unless staff are
             * typing in it right now. An emptied booking has no discount, so the field is cleared.
             */
            show(summary) {
                const some = summary.lines.length > 0;
                const kept = some ? summary.discount_input : {type: 'amount', value: ''};
                box.hidden = !some;
                row.hidden = !summary.discount;
                row.querySelector('[data-cart-discount-label]').textContent = summary.discount_label || 'Discount';
                row.querySelector('[data-cart-discount]').textContent = '−' + (summary.discount || '');
                if (kept && (!some || document.activeElement !== input)) {
                    clearTimeout(timer);
                    if (!some) run++;
                    input.value = kept.value;
                    choose(kept.type);
                    saved = state();
                }
                note = some ? summary.discount_note || '' : '';
                if (document.activeElement !== input || !hint.textContent || note) say(note);
            },
        };
    })();

    document.addEventListener('bk:cart', event => {
        const some = event.detail.lines.length > 0;
        actions.hidden = !some;
        if (note) note.hidden = !some;
        discount?.show(event.detail);
        showError('');
        refreshDrafts();
    });

    confirmButtons.forEach(button => button.addEventListener('click', async () => {
        if (!openClient) {
            showError('Choose the client at the top first.');
            return;
        }
        const given = discount?.read() || {};
        if (given.problem) {
            discount.say(given.problem);
            showError(given.problem);
            return;
        }
        confirmButtons.forEach(other => { other.disabled = true; });
        button.classList.add('is-loading');
        try {
            const result = await call(desk.confirmUrl, 'POST', {client_id: openClient, notes: note?.querySelector('input')?.value.trim() || null, ...given});
            location.href = result.redirect;
        } catch (problem) {
            showError(problem.message);
            confirmButtons.forEach(other => { other.disabled = false; });
            button.classList.remove('is-loading');
        }
    }));

    document.querySelector('[data-desk-draft]')?.addEventListener('click', () => {
        leaveWith('Draft saved for ' + desk.client.name + '. Open it again from the bar at the top.', pageUrl);
    });

    document.querySelector('[data-desk-discard]')?.addEventListener('click', event => {
        const button = event.currentTarget;
        twice(button, 'Discard this booking?', async () => {
            button.disabled = true;
            try {
                await call(draftsUrl + '/' + openClient, 'DELETE');
                leaveWith('Booking discarded.', bookingOf(openClient));
            } catch (problem) {
                button.disabled = false;
                showError(problem.message);
            }
        });
    });
})();
