/*
 * Aroma workspace screens added on top of clinic.js: the form builder, filling and viewing signed forms,
 * the client profile page with tabs, follow-ups, orders and gift cards.
 * clinic.js hands over its helpers through ClinicPlus.init().
 */
(() => {
    'use strict';
    const $ = selector => document.querySelector(selector);
    let k;
    const pages = {};
    let profile = null;
    let formsData = null;

    const day = value => value ? new Intl.DateTimeFormat('en-CA', {weekday: 'short', month: 'short', day: 'numeric', year: 'numeric'}).format(new Date(`${String(value).slice(0, 10)}T12:00`)) : '';
    const shortDay = value => value ? new Intl.DateTimeFormat('en-CA', {month: 'short', day: 'numeric'}).format(new Date(`${String(value).slice(0, 10)}T12:00`)) : '';
    /** A date with its year, for dates that may fall in another year, like when a package or card runs out. */
    const longDay = value => value ? new Intl.DateTimeFormat('en-CA', {month: 'short', day: 'numeric', year: 'numeric'}).format(new Date(`${String(value).slice(0, 10)}T12:00`)) : '';
    const when = value => value ? `${day(value)}, ${k.clock(value)}` : '';
    const today = () => k.dateOnly();
    const dueLabel = date => {
        const d = String(date).slice(0, 10), t = today();
        if (d < t) return `<span class="is-late">Overdue · ${shortDay(d)}</span>`;
        if (d === t) return '<span class="is-today">Today</span>';
        return `Due ${shortDay(d)}`;
    };
    const session = s => s ? `Session ${s.number} of ${s.total}` : '';
    const can = (module, action = 'view') => !!k.boot().modules[module] && (action === 'view' || k.boot().modules[module][`can_${action}`]);
    const wide = (on = true) => { $('#editor').classList.toggle('is-wide', on); if (on) $('#editor').addEventListener('close', () => $('#editor').classList.remove('is-wide'), {once: true}); };
    const actionButton = (attrs, glyph, hint) => `<button type="button" class="row-action" ${attrs} data-hint="${k.esc(hint)}" aria-label="${k.esc(hint)}">${k.icon(glyph)}</button>`;

    /* ---------------------------------------------------------------- Forms & consent */

    pages.form_templates = async run => {
        const data = await k.api('forms');
        if (run !== k.run()) return;
        formsData = data;
        const kinds = {intake: 'Intake', consent: 'Consent', aftercare: 'Aftercare', other: 'Other'};
        const cards = data.forms.map(form => `<article class="form-card ${form.status === 'active' ? '' : 'is-off'}">
            <header><span class="form-kind kind-${k.esc(form.kind)}">${k.esc(kinds[form.kind] || form.kind)}</span>${form.status === 'active' ? '' : '<span class="form-kind">Off</span>'}</header>
            <h2>${k.esc(form.name)}</h2>
            <p>${form.questions} ${form.questions === 1 ? 'question' : 'questions'} in ${form.sections} ${form.sections === 1 ? 'section' : 'sections'}${form.has_terms ? ' · agreement text' : ''}</p>
            <small>${form.signed} signed${form.used_by.length ? ` · Signed when booking ${k.esc(form.used_by.join(', '))}` : ''}</small>
            <footer>${can('form_templates', 'edit') ? `<button class="btn btn-light btn-sm" data-form-edit="${form.id}">${k.icon('pen')} Edit</button>` : ''}<button class="btn btn-light btn-sm" data-form-preview="${form.id}">${k.icon('eye')} Preview</button></footer>
        </article>`).join('');
        $('#content').innerHTML = k.heading('Forms & consent', 'Build intake and consent forms. Clients fill them at the clinic or in their account.', can('form_templates', 'create') ? `<button class="btn btn-primary" data-form-new>${k.icon('plus')} New form</button>` : '')
            + k.subnav('form_templates')
            + `<section class="panel page-card">${data.forms.length ? `<div class="form-cards">${cards}</div>` : k.empty('No forms yet.', 'Start from the clinic intake form, a consent form, or a blank page.')}</section>`;
    };

    function starterPicker() {
        const starters = formsData.starters;
        k.openDialog('New form', `<p class="list-intro">Start from a ready form and change anything you like.</p><div class="starter-list">
            <button type="button" class="starter" data-starter="intake">${k.icon('clipboard-list')}<strong>Client intake & consent</strong><small>Client details, medical history, treatment type, signature. Like the paper form.</small></button>
            <button type="button" class="starter" data-starter="consent">${k.icon('file-signature')}<strong>Treatment consent</strong><small>Short form signed before a treatment.</small></button>
            <button type="button" class="starter" data-starter="blank">${k.icon('file')}<strong>Blank form</strong><small>Add your own sections and questions.</small></button>
        </div>`);
        document.querySelectorAll('[data-starter]').forEach(button => button.addEventListener('click', () => {
            const start = JSON.parse(JSON.stringify(starters[button.dataset.starter]));
            k.closeDialog();
            builder({...start, status: 'active'});
        }));
    }

    function builder(form) {
        const draft = {id: form.id || null, name: form.name || '', kind: form.kind || 'other', status: form.status || 'active', content: form.content || '', fields: form.fields?.sections ? form.fields : {sections: [{title: '', fields: []}]}};
        const types = formsData.types, prefill = formsData.prefill;
        const choice = type => ['radio', 'checkbox', 'select'].includes(type);
        const textish = type => ['text', 'textarea', 'email', 'phone', 'date'].includes(type);
        const tool = (action, glyph, hint, extra = '') => `<button type="button" class="fb-tool ${extra}" data-fb="${action}" data-hint="${hint}" aria-label="${hint}">${k.icon(glyph)}</button>`;
        const question = (q, s, i) => `<li class="fb-q" data-s="${s}" data-q="${i}">
            <div class="fb-q-main">
                <input class="form-control fb-label" data-prop="label" value="${k.esc(q.label)}" placeholder="${q.type === 'note' ? 'Text the client reads' : 'Question'}" aria-label="Question ${i + 1}">
                <select class="form-control" data-prop="type" aria-label="Answer type">${Object.entries(types).map(([key, label]) => `<option value="${key}" ${q.type === key ? 'selected' : ''}>${k.esc(label)}</option>`).join('')}</select>
                <select class="form-control fb-width" data-prop="width" aria-label="Width">${[['full', 'Full width'], ['half', 'Half'], ['third', 'Third']].map(([key, label]) => `<option value="${key}" ${(q.width || 'full') === key ? 'selected' : ''}>${label}</option>`).join('')}</select>
                <div class="fb-q-tools">${tool('up', 'arrow-up', 'Move up')}${tool('down', 'arrow-down', 'Move down')}${tool('copy', 'clone', 'Copy')}${tool('del', 'trash-alt', 'Remove', 'is-danger')}</div>
            </div>
            <div class="fb-q-more">
                ${['heading', 'note'].includes(q.type) ? '' : `<label class="check-label"><input type="checkbox" data-prop="required" ${q.required ? 'checked' : ''}> Must answer</label>`}
                ${choice(q.type) ? `<label class="fb-options">Choices, one per line<textarea class="form-control" data-prop="options" rows="3">${k.esc((q.options || []).join('\n'))}</textarea></label>${q.type === 'select' ? '' : `<label class="check-label"><input type="checkbox" data-prop="other" ${q.other ? 'checked' : ''}> Add “Other: ____”</label>`}` : ''}
                ${q.type === 'yesno' ? `<label class="fb-inline">If Yes, ask<input class="form-control" data-prop="detail" value="${k.esc(q.detail || '')}" placeholder="e.g. If yes, for what?"></label>` : ''}
                ${textish(q.type) ? `<label class="fb-inline">Fill in from<select class="form-control" data-prop="prefill"><option value="">Nothing, leave blank</option>${Object.entries(prefill).map(([key, label]) => `<option value="${key}" ${q.prefill === key ? 'selected' : ''}>${k.esc(label)}</option>`).join('')}</select></label>` : ''}
            </div>
        </li>`;
        const section = (sec, s) => `<section class="fb-section" data-s="${s}">
            <header><input class="form-control fb-section-title" data-section-title="${s}" value="${k.esc(sec.title)}" placeholder="Section title, e.g. Medical history" aria-label="Section ${s + 1} title">
                <div class="fb-q-tools">${tool('sec-up', 'arrow-up', 'Move section up')}${tool('sec-down', 'arrow-down', 'Move section down')}${tool('sec-del', 'trash-alt', 'Remove section', 'is-danger')}</div></header>
            <ol class="fb-questions">${sec.fields.map((q, i) => question(q, s, i)).join('') || '<li class="fb-empty">No questions yet.</li>'}</ol>
            <button type="button" class="btn btn-light btn-sm" data-fb="add-q" data-s="${s}">${k.icon('plus')} Add question</button>
        </section>`;
        const draw = () => {
            $('#fb-sections').innerHTML = draft.fields.sections.map(section).join('');
            preview();
        };
        let timer;
        const preview = () => { clearTimeout(timer); timer = setTimeout(() => { const box = $('#fb-preview'); if (box) box.innerHTML = AromaForms.render(draft, {brand: formsData.brand, prefill: {}}); }, 120); };
        const run = k.setCurrent('form_templates');
        $('#content').innerHTML = `<div class="fb">
            <div class="fb-edit">
                <a href="/admin/form_templates" data-route="form_templates" class="back-link">${k.icon('arrow-left')} All forms</a>
                <h1>${draft.id ? 'Edit form' : 'New form'}</h1>
                <div class="form-error" role="alert" id="fb-error"></div>
                <div class="fb-top form-grid">
                    <label class="full">Form name<input class="form-control" id="fb-name" value="${k.esc(draft.name)}" required maxlength="255" placeholder="e.g. Client Intake & Consent Form"></label>
                    <label>Type<select class="form-control" id="fb-kind">${[['intake', 'Intake'], ['consent', 'Consent'], ['aftercare', 'Aftercare'], ['other', 'Other']].map(([key, label]) => `<option value="${key}" ${draft.kind === key ? 'selected' : ''}>${label}</option>`).join('')}</select></label>
                    <label>Status<select class="form-control" id="fb-status"><option value="active" ${draft.status === 'active' ? 'selected' : ''}>On, can be filled</option><option value="inactive" ${draft.status !== 'active' ? 'selected' : ''}>Off</option></select></label>
                </div>
                <div id="fb-sections"></div>
                <button type="button" class="btn btn-light" data-fb="add-section">${k.icon('plus')} Add section</button>
                <label class="fb-terms">Agreement text, shown above the signature<textarea class="form-control" id="fb-content" rows="6" placeholder="I confirm that all information provided is true…">${k.esc(draft.content)}</textarea></label>
                <p class="form-hint">Every form ends with the client’s name, signature and today’s date. The clinic’s logo, name and contact details come from Clinic settings.</p>
            </div>
            <aside class="fb-preview" aria-label="Preview"><div class="fb-preview-head">${k.icon('eye')} Preview</div><div id="fb-preview" inert></div></aside>
            <div class="fb-bar"><button type="button" class="btn btn-light" data-route="form_templates">Cancel</button><button type="button" class="btn btn-primary" id="fb-save">Save form →</button></div>
        </div>`;
        draw();
        const root = $('.fb');
        root.addEventListener('input', event => {
            const target = event.target;
            if (target.id === 'fb-name') draft.name = target.value;
            else if (target.id === 'fb-content') draft.content = target.value;
            else if (target.dataset.sectionTitle !== undefined) draft.fields.sections[Number(target.dataset.sectionTitle)].title = target.value;
            else if (target.dataset.prop && target.type !== 'checkbox' && target.tagName !== 'SELECT') {
                const item = target.closest('.fb-q'), q = draft.fields.sections[Number(item.dataset.s)].fields[Number(item.dataset.q)];
                q[target.dataset.prop] = target.dataset.prop === 'options' ? target.value.split('\n').map(line => line.trim()).filter(Boolean) : target.value;
            } else return;
            preview();
        });
        root.addEventListener('change', event => {
            const target = event.target;
            if (target.id === 'fb-kind') { draft.kind = target.value; return; }
            if (target.id === 'fb-status') { draft.status = target.value; return; }
            if (!target.dataset.prop || !(target.type === 'checkbox' || target.tagName === 'SELECT')) return;
            const item = target.closest('.fb-q'), q = draft.fields.sections[Number(item.dataset.s)].fields[Number(item.dataset.q)];
            q[target.dataset.prop] = target.type === 'checkbox' ? target.checked : target.value;
            if (target.dataset.prop === 'type') {
                if (choice(q.type) && !(q.options || []).length) q.options = ['Option 1', 'Option 2'];
                if (q.type === 'yesno' && q.width === 'third') q.width = 'full';
                draw();
            } else preview();
        });
        root.addEventListener('click', event => {
            const button = event.target.closest('[data-fb]');
            if (!button) return;
            const sections = draft.fields.sections, action = button.dataset.fb;
            const item = button.closest('.fb-q'), box = button.closest('.fb-section');
            const s = Number(item?.dataset.s ?? box?.dataset.s ?? button.dataset.s), q = Number(item?.dataset.q);
            const move = (list, from, to) => { if (to < 0 || to >= list.length) return; list.splice(to, 0, list.splice(from, 1)[0]); };
            if (action === 'add-section') sections.push({title: '', fields: []});
            else if (action === 'add-q') sections[s].fields.push({id: '', type: 'text', label: '', width: 'full', required: false});
            else if (action === 'up') move(sections[s].fields, q, q - 1);
            else if (action === 'down') move(sections[s].fields, q, q + 1);
            else if (action === 'copy') sections[s].fields.splice(q + 1, 0, {...JSON.parse(JSON.stringify(sections[s].fields[q])), id: ''});
            else if (action === 'del') sections[s].fields.splice(q, 1);
            else if (action === 'sec-up') move(sections, s, s - 1);
            else if (action === 'sec-down') move(sections, s, s + 1);
            else if (action === 'sec-del') { if (sections[s].fields.length && !confirm('Remove this section and its questions?')) return; sections.splice(s, 1); if (!sections.length) sections.push({title: '', fields: []}); }
            draw();
            if (action === 'add-q') root.querySelector(`.fb-q[data-s="${s}"][data-q="${sections[s].fields.length - 1}"] .fb-label`)?.focus();
        });
        $('#fb-save').addEventListener('click', async event => {
            const button = event.currentTarget;
            button.disabled = true;
            $('#fb-error').textContent = '';
            try {
                const payload = {name: draft.name, kind: draft.kind, status: draft.status, content: draft.content, fields: draft.fields};
                const result = await k.api(draft.id ? `forms/${draft.id}` : 'forms', {method: draft.id ? 'PUT' : 'POST', body: JSON.stringify(payload)});
                k.toast(result.message);
                if (run === k.run()) await k.navigate('form_templates');
            } catch (error) {
                $('#fb-error').textContent = error.message;
                $('#fb-error').scrollIntoView({block: 'center'});
                button.disabled = false;
            }
        });
    }

    async function previewForm(id) {
        const {form} = await k.api(`forms/${id}`);
        wide();
        k.openDialog(form.name, `<div inert>${AromaForms.render(form, {brand: formsData?.brand || {}, prefill: {}})}</div><div class="form-actions"><button type="button" class="btn btn-light" data-close>Close</button></div>`);
    }

    /** Fills a form with a client at the clinic. Without a form chosen, asks which one first. */
    async function fillForm({client_id: clientId = null, appointment_id: appointmentId = null, template_id: templateId = null} = {}) {
        if (!templateId || !clientId) {
            const [forms, clients] = await Promise.all([k.api('forms'), clientId ? Promise.resolve(null) : k.api('modules/consents/lookup/client_id?search=')]);
            const active = forms.forms.filter(form => form.status === 'active');
            if (!active.length) throw new Error('There are no forms switched on. Create one under Forms & consent.');
            k.openDialog('Fill a form', `<form id="pick-form"><div class="form-error" role="alert"></div><div class="form-grid">
                ${clientId ? '' : `<label class="full">Client<select class="form-control" name="client_id" required data-remote><option value="">Select…</option>${clients.map(c => `<option value="${c.id}">${k.esc(c.label)}</option>`).join('')}</select></label>`}
                <label class="full">Form<select class="form-control" name="template_id" required>${active.map(form => `<option value="${form.id}" ${form.id === Number(templateId) ? 'selected' : ''}>${k.esc(form.name)}</option>`).join('')}</select></label>
            </div><div class="form-actions"><button type="button" class="btn btn-light" data-close>Cancel</button><button type="submit" class="btn btn-primary">Open form →</button></div></form>`);
            $('#pick-form').addEventListener('submit', event => {
                event.preventDefault();
                const values = Object.fromEntries(new FormData(event.currentTarget));
                fillForm({client_id: clientId || Number(values.client_id), appointment_id: appointmentId, template_id: Number(values.template_id)}).catch(error => { event.currentTarget.querySelector('.form-error').textContent = error.message; });
            });
            return;
        }
        const data = await k.api(`forms/${templateId}/fill?client_id=${clientId}${appointmentId ? `&appointment_id=${appointmentId}` : ''}`);
        wide();
        k.openDialog(data.form.name, `<form id="fill-form"><div class="form-error" role="alert"></div>${AromaForms.render(data.form, {brand: data.brand, prefill: data.prefill})}
            <div class="form-actions"><button type="button" class="btn btn-light" data-close>Cancel</button>${can('consents', 'create') ? `<button type="button" class="btn btn-light" id="send-form">${k.icon('paper-plane')} Send to client’s account</button>` : ''}<button type="submit" class="btn btn-primary">Save signed form →</button></div></form>`);
        const form = $('#fill-form');
        AromaForms.bind(form);
        $('#send-form')?.addEventListener('click', async () => {
            try {
                const result = await k.api(`forms/${templateId}/ask`, {method: 'POST', body: JSON.stringify({client_id: clientId, appointment_id: appointmentId})});
                k.closeDialog(); k.toast(result.message); await k.reloadCurrent();
            } catch (error) { form.querySelector('.form-error').textContent = error.message; }
        });
        form.addEventListener('submit', async event => {
            event.preventDefault();
            const button = form.querySelector('[type=submit]'), error = form.querySelector('.form-error');
            button.disabled = true; error.textContent = '';
            try {
                const payload = {client_id: clientId, appointment_id: appointmentId, version: data.form.version, answers: AromaForms.answers(form), signed_name: form.elements.signed_name.value, signature: form.elements.signature?.value || '', acknowledged: form.elements.acknowledged.checked ? 1 : 0};
                const result = await k.api(`forms/${templateId}/sign`, {method: 'POST', body: JSON.stringify(payload)});
                k.closeDialog(); k.toast(result.message); await k.reloadCurrent();
            } catch (failure) {
                error.textContent = failure.message; error.scrollIntoView({block: 'center'}); button.disabled = false;
            }
        });
    }

    async function signedForm(id) {
        const d = await k.api(`signed-forms/${id}`);
        wide();
        const old = d.responses ? `<section class="af-section"><h3>Answers</h3><p class="af-answer">${k.esc(d.responses).replace(/\n/g, '<br>')}</p></section>` : '';
        k.openDialog(d.form.name, AromaForms.view(d.form, {brand: d.brand, answers: d.answers, signature: d.signature, signedName: d.signed_name, signedAt: d.signed_at})
            + (old ? `<div class="aroma-form af-extra">${old}</div>` : '')
            + `<p class="form-hint">Signed ${d.online ? 'online by the client' : 'at the clinic'} · Form version ${d.version}</p><div class="form-actions"><a class="btn btn-light" href="/api/signed-forms/${id}/pdf" target="_blank" rel="noopener">${k.icon('file-pdf')} PDF</a><button type="button" class="btn btn-light" onclick="window.print()">${k.icon('print')} Print</button><button type="button" class="btn btn-primary" data-close>Close</button></div>`);
    }

    /* ---------------------------------------------------------------- Client profile */

    const TABS = [
        ['overview', 'Overview', 'home'], ['treatments', 'Treatment history', 'notes-medical'], ['visits', 'Visits', 'calendar-alt'],
        ['money', 'Orders & invoices', 'file-invoice-dollar'], ['packages', 'Packages', 'layer-group'], ['forms', 'Forms', 'file-signature'],
        ['photos', 'Photos', 'images'], ['follow', 'Follow-ups', 'phone-alt'], ['details', 'Details', 'id-card'],
    ];

    async function clientPage(id, push = true, tab = null) {
        const run = k.setCurrent('clients');
        if (push) history.pushState({module: 'clients', client: id}, '', `/admin/clients/${id}`);
        document.querySelectorAll('[data-nav]').forEach(el => el.classList.toggle('active', el.dataset.nav === 'clients'));
        if (!profile || profile.id !== id) $('#content').innerHTML = '<div class="loading-state"><span class="spinner-border"></span><p>Opening the client’s file…</p></div>';
        const data = await k.api(`clients/${id}/overview`);
        if (run !== k.run()) return;
        profile = {id, tab: tab || (profile?.id === id ? profile.tab : 'overview'), data};
        $('#breadcrumb').textContent = data.client.name;
        k.setRows(data.visits.map(v => ({...v, client_id_label: data.client.name, service_id_label: v.service, staff_id_label: v.practitioner || 'At check-in'})));
        drawProfile();
    }

    /** What staff read about a client's online account. Without an email service the clinic confirms accounts itself. */
    function accountState(account, byEmail) {
        if (account.email_verified_at) return byEmail ? 'Online account · email verified' : 'Online account · confirmed';
        if (!byEmail) return 'Signed up online · waiting for the clinic to confirm';
        return account.waiting ? 'Signed up online · email not verified yet' : 'Online account · email not verified';
    }

    /** The button that stands in for a code the client cannot get: confirm the account, or give a password code. */
    function accountHelp(account, can, byEmail) {
        if (!account.email_verified_at) return can.edit ? `<button class="btn btn-light btn-sm" data-verify-email>${byEmail ? 'Mark email verified' : 'Confirm account'}</button>` : '';
        return can.account_code ? '<button class="btn btn-light btn-sm" data-account-code title="For a client who forgot their password">Password code</button>' : '';
    }

    /** A reminder on the clients list while online sign-ups wait for the clinic to confirm them. */
    async function waitingAccounts(run) {
        const waiting = await k.api('client-accounts/waiting');
        if (run !== k.run()) return;
        $('#waiting-accounts')?.remove();
        if (!waiting.length) return;
        const one = waiting.length === 1;
        $('.toolbar')?.insertAdjacentHTML('beforebegin', `<div class="note-banner accounts-waiting" id="waiting-accounts"><span><strong>${waiting.length} online ${one ? 'sign-up is' : 'sign-ups are'} waiting</strong> for the clinic to confirm ${one ? 'it' : 'them'}. ${one ? 'This client' : 'These clients'} cannot use the website account until then.</span><button type="button" class="btn btn-light btn-sm" data-waiting-accounts>Review</button></div>`);
    }

    /** The waiting sign-ups, each with buttons to confirm or remove it. Closes itself when none is left. */
    async function reviewAccounts() {
        const waiting = await k.api('client-accounts/waiting');
        if (!waiting.length) { k.closeDialog(); return; }
        const phoneNote = w => w.phone_matches === null ? '' : `<span class="cp-chip ${w.phone_matches ? 'is-ok' : 'is-warn'}">${w.phone_matches ? 'Phone matches their file' : 'Phone is not the one on their file'}</span>`;
        const rows = waiting.map(w => `<tr><td><strong>${k.esc(w.name)}</strong><div class="text-muted small">${k.esc(w.email)}${w.phone ? ` · ${k.esc(w.phone)}` : ''}</div>${phoneNote(w)}</td><td>${k.esc(day(w.signed_up))}</td><td class="waiting-actions">${w.client_id ? `<button type="button" class="btn btn-light btn-sm" data-client="${w.client_id}">Open client</button>` : ''}<button type="button" class="btn btn-light btn-sm" data-remove-account="${w.id}">Remove</button><button type="button" class="btn btn-primary btn-sm" data-confirm-account="${w.id}">Confirm</button></td></tr>`).join('');
        k.openDialog('Online sign-ups waiting', `<p class="list-intro">These people signed up on the website with details the clinic already has. <strong>Confirm</strong> one only when you are sure it is the client, for example after a call to the number on their file: their earlier visits then show in the account. If the client says it was not them, or forgot the password they chose, <strong>Remove</strong> it and they can sign up again.</p><div class="table-responsive"><table class="table waiting-list"><thead><tr><th>Signed up as</th><th>When</th><th></th></tr></thead><tbody>${rows}</tbody></table></div><div class="form-actions"><button type="button" class="btn btn-light" data-close>Close</button></div>`);
    }

    function drawProfile() {
        const {data, tab} = profile, c = data.client;
        const unpaid = (data.invoices || []).filter(i => i.balance_cents > 0);
        const upcoming = data.visits.filter(v => ['confirmed', 'checked_in'].includes(v.status) && v.starts_at.slice(0, 10) >= today()).reverse();
        const pending = data.forms?.pending || [];
        const openCalls = data.follow_ups.filter(f => ['open', 'contacted'].includes(f.status));
        const counts = {money: unpaid.length, forms: pending.length, follow: openCalls.length};
        const a = data.account;
        const byEmail = data.codes_by_email !== false;
        const people = a?.people?.length ? `<span class="cp-chip" title="People this client booked for on the website">${k.icon('users')} Books for ${a.people.map(p => `<button class="link-button" data-client="${p.id}">${k.esc(p.name)}</button>`).join(', ')}</span>` : '';
        const visitSplit = a?.counts ? `<span class="cp-chip" title="Visits on the website account, not counting cancelled ones">${k.icon('calendar-check')} ${a.counts.own} own ${a.counts.own === 1 ? 'visit' : 'visits'} · ${a.counts.others} booked for others</span>` : '';
        const bookers = (data.booked_by || []).filter(b => !a || a.own || b.id !== a.owner?.id);
        const bookedBy = bookers.length && (!a || a.own) ? `<span class="cp-chip" title="Someone booked a visit for this client in their online order">${k.icon('user-friends')} Booked online by ${bookers.map(b => `<button class="link-button" data-client="${b.id}">${k.esc(b.name)}</button>`).join(', ')}</span>` : '';
        const noEmail = !c.email && !a?.own;
        const askEmail = noEmail ? `<span class="cp-chip is-warn">${k.icon('envelope')} No email · can’t log in — ask for it</span>${data.can.edit ? '<button class="btn btn-light btn-sm" data-cp-edit="email">Add email</button>' : ''}` : '';
        const account = !a ? `${noEmail ? '' : '<span class="cp-chip">No online account</span>'}${bookedBy}`
            : !a.own ? `<span class="cp-chip" title="Booked on the website from someone else’s account">${k.icon('user-friends')} Booked online by ${a.owner ? `<button class="link-button" data-client="${a.owner.id}">${k.esc(a.name)}</button>` : k.esc(a.name)} · ${k.esc(a.email)}</span>`
            : `<span class="cp-chip ${a.email_verified_at ? 'is-ok' : 'is-warn'}">${k.icon(a.email_verified_at ? 'check-circle' : 'envelope')} ${accountState(a, byEmail)}</span>${accountHelp(a, data.can, byEmail)}${visitSplit}${people}${bookedBy}`;
        const quick = [
            data.can.book ? `<button class="btn btn-primary" data-cp-book>${k.icon('calendar-plus')} Book visit</button>` : '',
            data.can.forms ? `<button class="btn btn-light" data-fill-form>${k.icon('file-signature')} Fill a form</button>` : '',
            data.can.photos ? `<button class="btn btn-light" data-cp-photo>${k.icon('camera')} Add photo</button>` : '',
            data.can.invoice ? `<button class="btn btn-light" data-cp-invoice>${k.icon('file-invoice-dollar')} Invoice</button>` : '',
            data.can.follow_ups ? `<button class="btn btn-light" data-cp-follow>${k.icon('phone-alt')} Follow-up</button>` : '',
        ].join('');
        $('#content').innerHTML = `<div class="cp">
            <a href="/admin/clients" data-route="clients" class="back-link">${k.icon('arrow-left')} All clients</a>
            <header class="cp-head">
                <span class="avatar client-avatar cp-avatar">${k.esc(c.name.split(' ').map(n => n[0]).slice(0, 2).join(''))}</span>
                <div class="cp-who"><h1>${k.esc(c.name)}</h1>
                    <p>${c.client_number ? `<span>${k.icon('id-card')} Client no. ${k.esc(c.client_number)}</span>` : ''}${c.phone ? `<a href="tel:${k.esc(c.phone)}">${k.icon('phone')} ${k.esc(c.phone)}</a>` : ''}${c.email ? `<a href="mailto:${k.esc(c.email)}">${k.icon('envelope')} ${k.esc(c.email)}</a>` : ''}${c.birth_date ? `<span>${k.icon('birthday-cake')} ${k.esc(day(c.birth_date))}</span>` : ''}</p>
                    <div class="cp-account">${askEmail}${account}</div></div>
                <div class="cp-quick">${quick}</div>
            </header>
            ${c.alerts ? `<div class="cp-alert" role="note">${k.icon('exclamation-triangle')}<span><strong>Allergies & alerts</strong>${k.esc(c.alerts)}</span></div>` : ''}
            <section class="cp-stats">
                <div><span>Visits</span><strong>${data.visits.filter(v => v.status === 'completed').length}</strong><small>completed</small></div>
                <div><span>Next visit</span><strong>${upcoming[0] ? shortDay(upcoming[0].starts_at) : '—'}</strong><small>${upcoming[0] ? k.esc(upcoming[0].service) : 'Nothing booked'}</small></div>
                <div><span>Balance due</span><strong>${k.money(unpaid.reduce((sum, i) => sum + i.balance_cents, 0))}</strong><small>${unpaid.length} unpaid ${unpaid.length === 1 ? 'invoice' : 'invoices'}</small></div>
                <div><span>Forms to sign</span><strong>${pending.length}</strong><small>${(data.forms?.signed || []).length} signed</small></div>
            </section>
            <nav class="cp-tabs" role="tablist">${TABS.filter(([key]) => tabVisible(key)).map(([key, label, glyph]) => `<button role="tab" aria-selected="${tab === key}" data-cp-tab="${key}">${k.icon(glyph)} ${label}${counts[key] ? `<b>${counts[key]}</b>` : ''}</button>`).join('')}</nav>
            <div class="cp-panel ${['overview', 'treatments', 'packages', 'photos'].includes(tab) ? '' : 'is-card'}" role="tabpanel">${tabHtml(tab, {unpaid, upcoming, pending, openCalls})}</div>
        </div>`;
    }

    function tabVisible(key) {
        const d = profile.data;
        return ({money: 'invoices' in d, packages: 'packages' in d, forms: 'forms' in d, photos: 'photos' in d}[key]) ?? true;
    }

    function visitRow(v) {
        return `<tr><td><button class="link-button" data-booking="${v.id}">${k.esc(v.reference)}</button></td><td>${when(v.starts_at)}</td><td>${k.esc(v.service)}${v.session ? `<small>${session(v.session)}</small>` : ''}</td><td>${k.esc(v.practitioner || 'At check-in')}</td><td>${k.badge(v.status)}</td></tr>`;
    }

    function tabHtml(tab, {unpaid, upcoming, pending, openCalls}) {
        const d = profile.data, c = d.client;
        const table = (head, body, emptyText) => body ? `<div class="table-responsive"><table class="table"><thead><tr>${head.map(h => `<th>${h}</th>`).join('')}</tr></thead><tbody>${body}</tbody></table></div>` : `<p class="cp-empty">${emptyText}</p>`;
        if (tab === 'overview') {
            const attention = [
                ...unpaid.map(i => `<li>${k.icon('file-invoice-dollar')}<span><strong>Invoice ${k.esc(i.number)}</strong> has ${k.money(i.balance_cents)} to pay</span><button class="btn btn-light btn-sm" data-payment="${i.id}">Take payment</button></li>`),
                ...pending.map(f => `<li>${k.icon('file-signature')}<span><strong>${k.esc(f.name)}</strong> is not signed${f.visit ? ` · ${k.esc(f.visit)}` : ''}</span><button class="btn btn-light btn-sm" data-fill-form="${f.template_id}" data-visit="${f.appointment_id || ''}">Fill now</button></li>`),
                ...openCalls.map(f => `<li>${k.icon('phone-alt')}<span><strong>${k.esc(f.reason)}</strong> · ${dueLabel(f.due_on)}</span><button class="btn btn-light btn-sm" data-follow-up="${f.id}">Open</button></li>`),
            ];
            return `<div class="cp-grid"><section class="cp-card"><h2>Needs attention</h2>${attention.length ? `<ul class="cp-todo">${attention.join('')}</ul>` : '<p class="cp-empty">Nothing waiting. All paid, signed and followed up.</p>'}</section>
                <section class="cp-card"><h2>Coming up</h2>${upcoming.length ? `<ul class="cp-list">${upcoming.slice(0, 5).map(v => `<li><button class="link-button" data-booking="${v.id}">${when(v.starts_at)}</button><span>${k.esc(v.service)}${v.session ? ` · ${session(v.session)}` : ''} · ${k.esc(v.practitioner || 'At check-in')}</span></li>`).join('')}</ul>` : '<p class="cp-empty">No upcoming visits.</p>'}</section>
                ${(d.packages || []).filter(p => p.sessions_used < p.sessions_total).length ? `<section class="cp-card"><h2>Packages</h2>${packagesHtml(d.packages.filter(p => p.sessions_used < p.sessions_total))}</section>` : ''}
                ${c.notes ? `<section class="cp-card"><h2>Notes</h2><p class="cp-notes">${k.esc(c.notes)}</p></section>` : ''}</div>`;
        }
        if (tab === 'treatments') {
            if (!d.treatments.length) return '<p class="cp-empty">No treatments yet. Each treatment gets its own file here after the first visit.</p>';
            return d.treatments.map((t, index) => `<details class="tx-file" ${index === 0 ? 'open' : ''}><summary><span class="tx-name">${k.esc(t.service)}</span><span class="tx-meta">${t.done} of ${t.visits} ${t.visits === 1 ? 'visit' : 'visits'} done · last ${shortDay(t.last)}${t.next ? ` · next ${shortDay(t.next)}` : ''}</span>${t.packages.map(p => `<span class="tx-pack">${k.esc(p.name)} · ${p.used}/${p.total}</span>`).join('')}</summary>
                <ol class="tx-timeline">${t.timeline.map(v => `<li class="is-${k.esc(v.status)}">
                    <div class="tx-when"><strong>${k.esc(shortDay(v.starts_at))}</strong><small>${k.clock(v.starts_at)}</small></div>
                    <div class="tx-body"><header><button class="link-button" data-booking="${v.id}">${k.esc(v.reference)}</button>${v.session ? `<span class="tx-pack">${session(v.session)}</span>` : ''}${v.from_follow_up ? '<span class="tx-link">Booked from a follow-up</span>' : ''}${k.badge(v.status)}<span class="muted">${k.esc(v.practitioner || '')}</span></header>
                        ${v.record ? `<dl class="tx-record"><div><dt>Assessment</dt><dd>${k.esc(v.record.assessment)}</dd></div><div><dt>Treatment done</dt><dd>${k.esc(v.record.treatment)}</dd></div>${v.record.aftercare ? `<div><dt>Aftercare</dt><dd>${k.esc(v.record.aftercare)}</dd></div>` : ''}</dl>
                            ${v.record.notes.map(n => `<p class="tx-note">${k.icon('sticky-note')} ${k.esc(n.note)} <small>${k.esc(n.author || '')} · ${shortDay(n.at)}</small></p>`).join('')}
                            <p class="tx-actions"><small>${v.record.status === 'finalized' ? `Record finalized by ${k.esc(v.record.author || 'staff')}` : 'Record is a draft'}</small>${v.record.status === 'finalized' && can('treatment_records', 'edit') ? `<button class="btn btn-light btn-sm" data-record-note="${v.record.id}">${k.icon('plus')} Add note</button>` : ''}</p>`
                        : `<p class="tx-actions"><small>No treatment record yet.</small>${can('treatment_records', 'create') && !['cancelled', 'no_show'].includes(v.status) ? `<button class="btn btn-light btn-sm" data-document="${v.id}">Write record</button>` : ''}</p>`}
                        ${v.photos.length ? `<div class="tx-photos">${v.photos.map(p => photoThumb(p)).join('')}</div>` : ''}
                        ${v.follow_ups.map(f => `<button class="tx-follow is-${k.esc(f.status)}" data-follow-up="${f.id}">${k.icon('phone-alt')} ${k.esc(f.reason)} · ${f.status === 'booked' ? 'booked' : dueLabel(f.due_on)}</button>`).join('')}
                    </div></li>`).join('')}</ol></details>`).join('');
        }
        if (tab === 'visits') {
            return table(['Booking', 'When', 'Treatment', 'Practitioner', 'Status'], d.visits.map(visitRow).join(''), 'No visits yet.');
        }
        if (tab === 'money') {
            const orders = (d.orders || []).map(o => `<tr><td><button class="link-button" data-order="${o.id}">${k.esc(o.number)}</button></td><td>${day(o.created_at)}</td><td>${k.esc(o.items.join(', '))}</td><td>${k.money(o.total_cents)}</td><td>${k.badge(o.status)}</td></tr>`).join('');
            const invoices = (d.invoices || []).map(i => `<tr><td><button class="link-button" data-invoice="${i.id}">${k.esc(i.number)}</button></td><td>${day(i.created_at)}</td><td>${k.money(i.total_cents)}</td><td>${k.money(i.paid_cents)}</td><td>${i.balance_cents > 0 ? `<strong class="is-late">${k.money(i.balance_cents)}</strong>` : k.badge('paid')}</td><td>${i.balance_cents > 0 && can('invoices', 'edit') ? actionButton(`data-payment="${i.id}"`, 'cash-register', 'Take payment') : ''}</td></tr>`).join('');
            const cards = (d.gift_cards || []).map(g => `<tr><td><button class="link-button" data-gift="${g.id}">${k.esc(g.code)}</button></td><td>${k.esc(g.recipient_name)}</td><td>${g.kind === 'package' ? 'Package' : k.money(g.balance_cents) + ' left'}</td><td>${g.holder_client_id === c.id ? 'Used by this client' : 'Bought by this client'}</td><td>${k.badge(g.status)}</td></tr>`).join('');
            return `<h2 class="cp-sub">Orders</h2>${table(['Order', 'Placed', 'Items', 'Total', 'Status'], orders, 'No orders.')}<h2 class="cp-sub">Invoices</h2>${table(['Invoice', 'Date', 'Total', 'Paid', 'Balance', ''], invoices, 'No invoices.')}${cards ? `<h2 class="cp-sub">Gift cards</h2>${table(['Code', 'For', 'Value', '', 'Status'], cards, '')}` : ''}`;
        }
        if (tab === 'packages') {
            return d.packages.length ? packagesHtml(d.packages) : '<p class="cp-empty">No packages. Sell one on an invoice or online, and its sessions show here.</p>';
        }
        if (tab === 'forms') {
            const signed = d.forms.signed.map(f => `<tr><td><button class="link-button" data-signed-form="${f.id}">${k.esc(f.name)}</button></td><td>${day(f.signed_at)}</td><td>${f.recorded_by ? 'At the clinic' : 'Online'}</td><td>${f.appointment_id ? `<button class="link-button" data-booking="${f.appointment_id}">AM-${String(f.appointment_id).padStart(6, '0')}</button>` : '—'}</td><td>${actionButton(`data-signed-form="${f.id}"`, 'eye', 'Open')}<a class="row-action" href="/api/signed-forms/${f.id}/pdf" target="_blank" rel="noopener" data-hint="PDF" aria-label="PDF">${k.icon('file-pdf')}</a></td></tr>`).join('');
            const waiting = pending.map(f => `<li>${k.icon('file-signature')}<span><strong>${k.esc(f.name)}</strong>${f.visit ? ` · ${k.esc(f.visit)}` : f.request_id ? ' · sent to the client’s account' : ''}</span>${d.can.forms ? `<button class="btn btn-light btn-sm" data-fill-form="${f.template_id}" data-visit="${f.appointment_id || ''}">Fill now</button>` : ''}</li>`).join('');
            return `<h2 class="cp-sub">Waiting for a signature</h2>${waiting ? `<ul class="cp-todo">${waiting}</ul>` : '<p class="cp-empty">Nothing waiting.</p>'}<h2 class="cp-sub">Signed</h2>${table(['Form', 'Signed', 'Where', 'Visit', ''], signed, 'No signed forms yet.')}`;
        }
        if (tab === 'photos') {
            return d.photos.length ? `<div class="cp-photos">${d.photos.map(p => `<figure>${photoThumb(p, true)}<figcaption><strong>${k.esc(p.caption)}</strong><small>${k.esc(p.stage)} · ${shortDay(p.taken_on)}${p.appointment_id ? ` · AM-${String(p.appointment_id).padStart(6, '0')}` : ''}</small></figcaption></figure>`).join('')}</div>` : '<p class="cp-empty">No photos yet. Add before and after photos from here or from a visit.</p>';
        }
        if (tab === 'follow') {
            return d.follow_ups.length ? `<ul class="cp-todo">${d.follow_ups.map(f => `<li class="is-${k.esc(f.status)}">${k.icon('phone-alt')}<span><strong>${k.esc(f.reason)}</strong> · ${['booked', 'closed'].includes(f.status) ? k.badge(f.status) : dueLabel(f.due_on)}${f.assigned ? ` · ${k.esc(f.assigned)}` : ''}</span><button class="btn btn-light btn-sm" data-follow-up="${f.id}">Open</button></li>`).join('')}</ul>` : '<p class="cp-empty">No follow-ups. They are added from a treatment record or with the Follow-up button.</p>';
        }
        const fields = k.boot().modules.clients.fields;
        return `<dl class="cp-details">${Object.entries(fields).filter(([key]) => !['marketing_consent'].includes(key)).map(([key, f]) => `<div><dt>${k.esc(f.label)}</dt><dd>${key === 'status' ? k.badge(c[key]) : key === 'photo_url' && /^https?:\/\//i.test(c[key] || '') ? `<a href="${k.esc(c[key])}" target="_blank" rel="noopener noreferrer">Open photo ↗</a>` : k.esc(key === 'birth_date' ? day(c[key]) : c[key] ?? '') || '<span class="muted">—</span>'}</dd></div>`).join('')}</dl>${d.can.edit ? '<div class="form-actions"><button class="btn btn-primary" data-cp-edit>Edit details</button></div>' : ''}`;
    }

    function photoThumb(photo, large = false) {
        const src = `/api/photos/${photo.id}/file`;
        return String(photo.mime || '').startsWith('image/')
            ? `<a href="${src}" target="_blank" rel="noopener" class="${large ? 'cp-photo' : 'tx-photo'}"><img src="${src}" alt="${k.esc(photo.caption)}" loading="lazy"></a>`
            : `<a href="${src}" target="_blank" rel="noopener" class="${large ? 'cp-photo' : 'tx-photo'} is-file">${k.icon('file-pdf')}</a>`;
    }

    function packagesHtml(list) {
        return `<div class="pk-list">${list.map(p => {
            const left = p.sessions_total - p.sessions_used;
            return `<article class="pk"><header><strong>${k.esc(p.name)}</strong><span>${p.sessions_used} of ${p.sessions_total} used</span></header>
                <div class="pk-dots" role="img" aria-label="${p.sessions_used} of ${p.sessions_total} sessions used">${Array.from({length: p.sessions_total}, (_, i) => `<i class="${i < p.sessions_used ? 'is-used' : i < p.sessions_used + p.booked ? 'is-booked' : ''}"></i>`).join('')}</div>
                <small>${left ? `${left} left${p.booked ? `, ${p.booked} booked` : ''}` : 'All sessions used'}${p.expires_on ? ` · use by ${longDay(p.expires_on)}` : ''}</small>
                ${left > p.booked && profile.data.can.book ? `<button class="btn btn-light btn-sm" data-pk-book="${p.id}" data-service="${p.service_id}">${k.icon('calendar-plus')} Book session ${p.sessions_used + p.booked + 1}</button>` : ''}</article>`;
        }).join('')}</div>`;
    }

    /* ---------------------------------------------------------------- Follow-ups */

    pages.follow_ups = async run => {
        const until = new Date(); until.setFullYear(until.getFullYear() + 1);
        const [open, all] = await Promise.all([k.api(`follow-ups/calendar?from=2000-01-01&to=${until.toISOString().slice(0, 10)}`), k.api('modules/follow_ups?per_page=100')]);
        if (run !== k.run()) return;
        const t = today(), week = new Date(); week.setDate(week.getDate() + 7);
        const weekEnd = `${week.getFullYear()}-${String(week.getMonth() + 1).padStart(2, '0')}-${String(week.getDate()).padStart(2, '0')}`;
        const groups = [
            ['Overdue', open.filter(f => f.due_on.slice(0, 10) < t)],
            ['Today', open.filter(f => f.due_on.slice(0, 10) === t)],
            ['Next 7 days', open.filter(f => f.due_on.slice(0, 10) > t && f.due_on.slice(0, 10) <= weekEnd)],
            ['Later', open.filter(f => f.due_on.slice(0, 10) > weekEnd)],
        ];
        const done = all.rows.filter(f => ['booked', 'closed'].includes(f.status)).slice(0, 20);
        const card = f => `<li class="fu"><button class="fu-main" data-follow-up="${f.id}"><strong>${k.esc(f.client)}</strong><span>${k.esc(f.reason)}</span><small>${dueLabel(f.due_on)}${f.status === 'contacted' ? ' · called, waiting' : ''}</small></button>${f.phone ? `<a class="row-action" href="tel:${k.esc(f.phone)}" data-hint="Call ${k.esc(f.phone)}" aria-label="Call ${k.esc(f.client)}">${k.icon('phone')}</a>` : ''}${can('appointments', 'create') ? actionButton(`data-follow-book="${f.id}"`, 'calendar-plus', 'Book next visit') : ''}</li>`;
        $('#content').innerHTML = k.heading('Follow-ups', 'Clients to call about their next visit. They show on the calendar as reminders, not bookings.', k.newButton('follow_ups', 'Add follow-up'))
            + `<section class="panel page-card"><div class="fu-board">${groups.map(([name, list]) => `<section class="fu-col ${name === 'Overdue' && list.length ? 'is-late' : ''}"><h2>${name}<b>${list.length}</b></h2>${list.length ? `<ul>${list.map(card).join('')}</ul>` : '<p class="cp-empty">Nothing here.</p>'}</section>`).join('')}</div></section>`
            + (done.length ? `<section class="panel page-card page-card-next"><h2 class="cp-sub">Recently done</h2><ul class="cp-todo">${done.map(f => `<li>${k.icon(f.status === 'booked' ? 'calendar-check' : 'check')}<span><strong>${k.esc(f.client_id_label)}</strong> · ${k.esc(f.reason)} · ${k.badge(f.status)}</span><button class="btn btn-light btn-sm" data-follow-up="${f.id}">Open</button></li>`).join('')}</ul></section>` : '');
    };

    async function followUp(id) {
        const {follow_up: f, chain, next} = await k.api(`follow-ups/${id}`);
        const done = ['booked', 'closed'].includes(f.status);
        const tree = [...chain.map(v => `<li class="is-${k.esc(v.status)}"><strong>${k.esc(v.reference)}</strong> ${k.esc(v.service)} · ${shortDay(v.starts_at)}${v.session ? ` · ${session(v.session)}` : ''}</li>`),
            `<li class="is-follow">${k.icon('phone-alt')} This follow-up · ${f.status === 'booked' ? 'booked' : dueLabel(f.due_on)}</li>`,
            ...(next ? [`<li class="is-${k.esc(next.status)}"><strong>${k.esc(next.reference)}</strong> ${k.esc(next.service)} · ${shortDay(next.starts_at)}</li>`] : [])].join('');
        k.openDialog(`Follow-up · ${f.client}`, `<div class="form-error" role="alert"></div>
            <dl class="booking-facts"><div><dt>Client</dt><dd><button class="link-button" data-client="${f.client_id}">${k.esc(f.client)}</button></dd></div><div><dt>Phone</dt><dd>${f.phone ? `<a href="tel:${k.esc(f.phone)}">${k.esc(f.phone)}</a>` : '—'}</dd></div>
            <div><dt>Why</dt><dd>${k.esc(f.reason)}</dd></div><div><dt>When</dt><dd>${done ? k.badge(f.status) : dueLabel(f.due_on)}</dd></div>${f.assigned ? `<div><dt>Who calls</dt><dd>${k.esc(f.assigned)}</dd></div>` : ''}</dl>
            ${f.notes ? `<h3 class="section-label">Call log</h3><ul class="fu-log">${f.notes.split('\n').filter(Boolean).map(line => `<li>${k.esc(line)}</li>`).join('')}</ul>` : ''}
            <h3 class="section-label">Visit chain</h3><ol class="fu-chain">${tree}</ol>
            ${done || !can('follow_ups', 'edit') ? '' : `<label class="full fu-note">Note from the call<textarea class="form-control" id="fu-note" rows="2" placeholder="e.g. Left a message, call again Friday"></textarea></label>`}
            <div class="form-actions">${done || !can('follow_ups', 'edit') ? '<button class="btn btn-light" data-close>Close</button>' : `<button class="btn btn-light" data-fu-status="closed" data-id="${f.id}">Close, no visit</button><button class="btn btn-light" data-fu-status="contacted" data-id="${f.id}">${k.icon('phone')} Called</button>`}${!done && can('appointments', 'create') ? `<button class="btn btn-primary" data-follow-book="${f.id}">${k.icon('calendar-plus')} Book next visit</button>` : ''}</div>`);
    }

    async function bookFromFollowUp(id) {
        const {follow_up: f} = await k.api(`follow-ups/${id}`);
        k.closeDialog();
        await k.editRecord('appointments', {}, {client_id: f.client_id, service_id: f.service_id || '', client_package_id: f.client_package_id || '', follow_up_id: f.id, starts_at: `${String(f.due_on).slice(0, 10) < today() ? today() : String(f.due_on).slice(0, 10)}T10:00`});
    }

    function dashCalls(d) {
        if (!d.follow_ups) return '';
        return `<section class="dash-panel"><div class="dash-panel-head"><h2>Calls to make</h2><a href="/admin/follow_ups" data-route="follow_ups">All follow-ups</a></div>
            ${d.follow_ups.length ? `<ul class="todo calls">${d.follow_ups.map(f => `<li><button class="link-button" data-follow-up="${f.id}"><strong>${k.esc(f.client)}</strong></button><small>${k.esc(f.reason)} · ${dueLabel(f.due_on)}</small>${f.phone ? `<a href="tel:${k.esc(f.phone)}" class="call-link" aria-label="Call ${k.esc(f.client)}">${k.icon('phone')}</a>` : ''}</li>`).join('')}</ul>` : '<div class="dash-empty"><strong>No calls due in the next 3 days</strong></div>'}
            ${d.new_messages ? `<a class="stock-note" href="/admin/website_messages" data-route="website_messages">${k.icon('envelope-open-text')}<span>${d.new_messages} new website ${d.new_messages === 1 ? 'message' : 'messages'} to answer</span></a>` : ''}
            ${d.new_orders ? `<a class="stock-note" href="/admin/orders" data-route="orders">${k.icon('shopping-bag')}<span>${d.new_orders} new ${d.new_orders === 1 ? 'order' : 'orders'} to invoice</span></a>` : ''}
            ${d.unscheduled ? `<a class="stock-note" href="/admin/orders" data-route="orders">${k.icon('calendar-plus')}<span>${d.unscheduled} bought ${d.unscheduled === 1 ? 'treatment has' : 'treatments have'} no time yet</span></a>` : ''}</section>`;
    }

    /* ---------------------------------------------------------------- Orders */

    const orderState = {status: 'open', search: ''};
    const orderSource = {clinic: 'At the clinic', staff: 'Booked at the desk'};
    const itemStatus = {to_schedule: 'Time not chosen', scheduled: 'Booked', done: 'Done', to_collect: 'To pick up', collected: 'Picked up', active: 'Active', pending: 'Active once paid', cancelled: 'Cancelled'};
    const filterBar = (state, options, search) => `<div class="list-filters"><div class="seg-filter" role="group" aria-label="Show">${options.map(([value, label]) => `<button type="button" data-filter="${value}" aria-pressed="${state.status === value}">${label}</button>`).join('')}</div><label class="filter-search">${k.icon('search')}<input type="search" data-list-search value="${k.esc(state.search)}" placeholder="${k.esc(search)}" aria-label="${k.esc(search)}"></label></div>`;

    pages.orders = async run => {
        const result = await k.api(`orders?status=${orderState.status}&search=${encodeURIComponent(orderState.search)}`);
        if (run !== k.run()) return;
        const rows = result.data;
        $('#content').innerHTML = k.heading('Orders', 'Every sale: website orders, bookings made at the desk and invoices made at the clinic. An order gets its invoice when the client comes in.')
            + filterBar(orderState, [['open', 'Open'], ['paid', 'Paid'], ['cancelled', 'Cancelled'], ['all', 'All']], 'Search order, client or email')
            + '<section class="panel">' + (rows.length ? `<div class="table-responsive"><table class="table order-table"><thead><tr><th>Order</th><th>Client</th><th>What</th><th>Discount</th><th>Total</th><th>Status</th><th></th></tr></thead><tbody>${rows.map(o => `<tr>
                <td><strong>${k.esc(o.number)}</strong><small class="muted d-block">${shortDay(o.created_at)} · ${orderSource[o.source] || 'Online'}</small></td>
                <td><button class="link-button" data-client="${o.client_id}">${k.esc(o.client)}</button>${o.phone ? `<small class="muted d-block">${k.esc(o.phone)}</small>` : ''}</td>
                <td>${k.esc(o.items.slice(0, 3).join(', '))}${o.items.length > 3 ? ` +${o.items.length - 3}` : ''}${o.to_schedule ? `<small class="flag">${o.to_schedule} without a time</small>` : ''}${o.to_collect ? `<small class="flag">${o.to_collect} to pick up</small>` : ''}</td>
                <td>${o.discount_cents > 0 ? `−${k.money(o.discount_cents)}` : '<span class="muted">—</span>'}</td>
                <td>${k.money(o.total_cents)}</td><td>${k.badge(o.status)}</td>
                <td class="text-right">${actionButton(`data-order="${o.id}"`, 'eye', 'Open order')}</td></tr>`).join('')}</tbody></table></div>`
                : k.empty('No orders here.', 'Website orders, desk bookings and clinic invoices show up here.')) + '</section>';
        const asked = Number(new URLSearchParams(location.search).get('open'));
        if (asked) {
            history.replaceState(history.state, '', '/admin/orders');
            await orderDetail(asked).catch(error => k.toast(error.message, true));
        }
    };
    pages.orders.click = async target => {
        if (target.dataset.filter) { orderState.status = target.dataset.filter; await k.reloadCurrent(); return true; }
        return false;
    };

    async function orderDetail(id) {
        const {data: o} = await k.api(`orders/${id}`);
        const balance = o.invoice ? o.invoice.total_cents - o.invoice.paid_cents : 0;
        const items = o.items.map(item => `<li><span><strong>${k.esc(item.description)}${item.quantity > 1 ? ` × ${item.quantity}` : ''}</strong><small>${[
            item.for && item.for.client_id !== o.client_id ? `for <button class="link-button" data-client="${item.for.client_id}">${k.esc(item.for.name || 'client')}</button>` : '',
            item.visit ? `${item.visit.reference} · ${when(item.visit.starts_at)}` : '',
            item.package ? `${item.package.sessions_used} of ${item.package.sessions_total} sessions used` : '',
            item.card ? `${item.card.code} · for ${k.esc(item.card.recipient)}` : '',
        ].filter(Boolean).join(' · ')}</small></span><span>${k.money(item.total_cents)}</span><span class="status-pill status-${k.esc(item.status)}">${k.esc(itemStatus[item.status] || item.status)}</span>${item.status === 'to_collect' && o.can.update ? actionButton(`data-collected="${item.id}" data-order-id="${o.id}"`, 'check', 'Mark picked up') : ''}</li>`).join('');
        const actions = [
            '<button class="btn btn-light" data-close>Close</button>',
            o.status !== 'cancelled' && !o.invoice && o.can.update ? `<button class="btn btn-light" data-order-cancel="${o.id}">${k.icon('times')} Cancel order</button>` : '',
            o.invoice ? `<button class="btn btn-light" data-invoice-open="${o.invoice.id}">${k.icon('file-invoice')} Invoice ${k.esc(o.invoice.number)}</button>` : '',
            o.invoice && balance > 0 && can('invoices', 'edit') ? `<button class="btn btn-primary" data-payment="${o.invoice.id}">${k.icon('money-bill-wave')} Take payment</button>` : '',
            !o.invoice && o.status !== 'cancelled' && o.can.invoice ? `<button class="btn btn-primary" data-order-invoice="${o.id}">${k.icon('file-invoice-dollar')} Make invoice</button>` : '',
        ].join('');
        k.openDialog(`Order ${o.number}`, `<div class="form-error" role="alert"></div>
            <dl class="booking-facts"><div><dt>Client</dt><dd><button class="link-button" data-client="${o.client_id}">${k.esc(o.client)}</button></dd></div><div><dt>Contact</dt><dd>${k.esc([o.phone, o.email].filter(Boolean).join(' · '))}</dd></div>
            <div><dt>Placed</dt><dd>${when(o.created_at)}</dd></div><div><dt>Status</dt><dd>${k.badge(o.status)}</dd></div>
            ${o.account ? `<div><dt>Online account</dt><dd>${k.esc(o.account.name)} · ${k.esc(o.account.email)}</dd></div>` : ''}
            ${o.gift_card ? `<div><dt>Gift card to use</dt><dd><button class="link-button" data-card="${o.gift_card.id}">${k.esc(o.gift_card.code)}</button> · ${o.gift_card.status === 'active' ? `${k.money(o.gift_card.balance_cents)} left` : k.esc(o.gift_card.status)}</dd></div>` : ''}</dl>
            ${o.notes ? `<p class="booking-notes"><strong>${{clinic: 'Invoice note', staff: 'Booking note'}[o.source] || 'Client note'}</strong>${k.esc(o.notes)}</p>` : ''}
            <ul class="order-items">${items}</ul>
            <div class="invoice-summary">Subtotal ${k.money(o.subtotal_cents)}${o.discount_cents > 0 ? ` · ${o.discount_percent ? `Discount (${Number(o.discount_percent)}%)` : 'Discount'} −${k.money(o.discount_cents)}` : ''} · Tax ${k.money(o.tax_cents)}<br><strong>Total ${k.money(o.total_cents)}${o.invoice ? ` · ${balance > 0 ? `Balance ${k.money(balance)}` : 'Paid'}` : ''}</strong></div>
            <p class="form-hint">${o.invoice ? 'The invoice holds the price. Take the payment from it.' : `Make the invoice when the client comes in. Products are marked picked up when invoiced.${o.gift_card ? ' The gift card is taken as a payment on the invoice by itself.' : ''}`}</p>
            <div class="form-actions">${actions}</div>`);
    }

    /* ---------------------------------------------------------------- Gift cards */

    const cardState = {status: 'all', search: ''};

    pages.gift_cards = async run => {
        const result = await k.api(`gift-cards?status=${cardState.status}&search=${encodeURIComponent(cardState.search)}`);
        if (run !== k.run()) return;
        const value = c => c.kind === 'package' ? k.esc(c.package || 'Package') : `${k.money(c.balance_cents)}<small class="muted"> of ${k.money(c.initial_cents)}</small>`;
        $('#content').innerHTML = k.heading('Gift cards', 'Cards for an amount or a package. A sold card turns on when its invoice is paid.',
            `<button class="btn btn-light" data-card-check>${k.icon('search')} Check a code</button>${can('gift_cards', 'create') ? `<button class="btn btn-primary" data-card-new>${k.icon('plus')} New gift card</button>` : ''}`)
            + filterBar(cardState, [['all', 'All'], ['active', 'Active'], ['pending', 'Not paid'], ['used', 'Used'], ['void', 'Cancelled']], 'Search code or name')
            + '<section class="panel">' + (result.data.length ? `<div class="table-responsive"><table class="table"><thead><tr><th>Code</th><th>For</th><th>Value</th><th>Bought by</th><th>Used by</th><th>Status</th><th>Expires</th><th></th></tr></thead><tbody>${result.data.map(c => `<tr>
                <td><code class="gift-code-text">${k.esc(c.code)}</code></td><td>${k.esc(c.recipient_name)}${c.recipient_email ? `<small class="muted d-block">${k.esc(c.recipient_email)}</small>` : ''}</td>
                <td>${value(c)}</td><td>${k.esc(c.buyer || 'The clinic')}</td><td>${k.esc(c.holder || '—')}</td><td>${k.badge(c.expired && c.status === 'active' ? 'expired' : c.status)}</td><td>${day(c.expires_on)}</td>
                <td class="text-right">${actionButton(`data-card="${c.id}"`, 'eye', 'Open card')}</td></tr>`).join('')}</tbody></table></div>`
                : k.empty('No gift cards yet.', 'Sell one at the desk, or clients buy them on the website.')) + '</section>';
    };
    pages.gift_cards.click = async target => {
        if (target.dataset.filter) { cardState.status = target.dataset.filter; await k.reloadCurrent(); return true; }
        return false;
    };

    function cardDialog(c) {
        const redeem = c.kind === 'package' && c.status === 'active' && !c.expired && can('gift_cards', 'edit');
        const uses = c.uses.length ? `<ul class="cp-todo">${c.uses.map(u => `<li>${k.icon(u.amount_cents ? 'money-bill-wave' : 'gift')}<span><strong>${k.esc(u.client || '')}</strong> · ${k.esc(u.note || '')}${u.amount_cents ? ` · ${k.money(-u.amount_cents)}` : ''}<small class="muted d-block">${when(u.created_at)}${u.by ? ` · ${k.esc(u.by)}` : ''}</small></span></li>`).join('')}</ul>` : '<p class="cp-empty">Not used yet.</p>';
        k.openDialog(`Gift card ${c.code}`, `<div class="form-error" role="alert"></div>
            <div class="gift-face"><span>${k.icon('gift')} ${k.esc(k.boot().settings.clinic_name)}</span><strong>${c.kind === 'package' ? k.esc(c.package || 'Package') : k.money(c.initial_cents)}</strong><code>${k.esc(c.code)}</code><small>For ${k.esc(c.recipient_name)}${c.expires_on ? ` · use by ${day(c.expires_on)}` : ''}</small></div>
            <dl class="booking-facts"><div><dt>Status</dt><dd>${k.badge(c.expired && c.status === 'active' ? 'expired' : c.status)}</dd></div>${c.kind === 'amount' ? `<div><dt>Left</dt><dd>${k.money(c.balance_cents)}</dd></div>` : ''}
            <div><dt>Bought by</dt><dd>${k.esc(c.buyer || 'The clinic (free)')}</dd></div><div><dt>Used by</dt><dd>${k.esc(c.holder || '—')}</dd></div>${c.invoice ? `<div><dt>Invoice</dt><dd><button class="link-button" data-invoice-open="${c.invoice.id}">${k.esc(c.invoice.number)}</button></dd></div>` : ''}
            ${c.recipient_phone || c.recipient_email ? `<div><dt>Send to</dt><dd>${k.esc([c.recipient_email, c.recipient_phone].filter(Boolean).join(' · '))}</dd></div>` : ''}</dl>
            ${c.message ? `<p class="booking-notes"><strong>Message</strong>${k.esc(c.message)}</p>` : ''}
            <h3 class="section-label">History</h3>${uses}
            ${c.kind === 'amount' && c.status === 'active' ? '<p class="form-hint">To use it: open the client’s invoice, choose Record payment, pick “Gift card” and type this code.</p>' : ''}
            ${redeem ? `<form id="redeem-form" class="form-grid"><label class="full">Give the package to<select class="form-control" name="client_id" required><option value="">Choose the client</option></select></label></form>` : ''}
            <div class="form-actions"><button class="btn btn-light" data-close>Close</button>${['active', 'pending'].includes(c.status) && !c.uses.length && can('gift_cards', 'edit') ? `<button class="btn btn-light" data-card-void="${c.id}">${k.icon('times')} Cancel card</button>` : ''}${redeem ? `<button class="btn btn-primary" data-card-redeem="${c.id}">${k.icon('gift')} Redeem package</button>` : ''}</div>`);
        if (redeem) k.api('billing/options').then(o => { const select = $('#redeem-form [name=client_id]'); if (select) select.insertAdjacentHTML('beforeend', o.clients.map(x => `<option value="${x.id}">${k.esc(x.name)}</option>`).join('')); }).catch(() => {});
    }

    async function newCard() {
        const o = await k.api('billing/options');
        const year = new Date(); year.setFullYear(year.getFullYear() + 1);
        k.openDialog('New gift card', `<form id="card-form"><div class="form-error" role="alert"></div>
            <div class="choice-row" role="radiogroup" aria-label="Card type"><label><input type="radio" name="kind" value="amount" checked> An amount</label><label><input type="radio" name="kind" value="package"> A package</label></div>
            <div class="form-grid">
                <label data-kind="amount">Amount<input class="form-control" type="number" name="amount" min="5" max="5000" step="5" value="100"></label>
                <label data-kind="package" hidden>Package<select class="form-control" name="package_id">${o.packages.map(p => `<option value="${p.id}">${k.esc(p.name)} · ${k.money(p.price_cents)}</option>`).join('')}</select></label>
                <label>Use by<input class="form-control" type="date" name="expires_on" value="${year.toISOString().slice(0, 10)}"></label>
                <label>For (name)<input class="form-control" name="recipient_name" required maxlength="100"></label>
                <label>Their email<input class="form-control" type="email" name="recipient_email"></label>
                <label>Their phone<input class="form-control" name="recipient_phone"></label>
                <label class="full">Message<textarea class="form-control" name="message" rows="2" maxlength="300"></textarea></label>
            </div>
            <h3 class="section-label">How</h3>
            <div class="choice-row" role="radiogroup" aria-label="How"><label><input type="radio" name="how" value="sell" checked> Sell it to a client</label><label><input type="radio" name="how" value="free"> Free, from the clinic</label></div>
            <div class="form-grid"><label class="full" data-how="sell">Bought by<select class="form-control" name="purchaser_client_id"><option value="">Choose the client</option>${o.clients.map(c => `<option value="${c.id}">${k.esc(c.name)}</option>`).join('')}</select></label></div>
            <p class="form-hint" data-hint-how></p>
            <div class="form-actions"><button type="button" class="btn btn-light" data-close>Cancel</button><button class="btn btn-primary">Make gift card →</button></div></form>`);
        const form = $('#card-form');
        const sync = () => {
            const kind = form.elements.kind.value, how = form.elements.how.value;
            form.querySelectorAll('[data-kind]').forEach(label => { label.hidden = label.dataset.kind !== kind; });
            form.querySelector('[data-how]').hidden = how !== 'sell';
            form.elements.purchaser_client_id.required = how === 'sell';
            form.querySelector('[data-hint-how]').textContent = how === 'sell' ? 'An invoice is made for the buyer. The card turns on once it is paid.' : 'The card is on at once. Use this for gifts and giveaways.';
        };
        form.addEventListener('change', sync); sync();
        form.addEventListener('submit', async event => {
            event.preventDefault();
            const button = form.querySelector('.btn-primary'); button.disabled = true;
            try {
                const payload = Object.fromEntries(new FormData(form));
                const result = await k.api('gift-cards', {method: 'POST', body: JSON.stringify(payload)});
                k.closeDialog(); k.toast(result.message); await k.reloadCurrent();
                if (result.invoice_id) await k.invoiceDetail(result.invoice_id); else cardDialog((await k.api(`gift-cards/${result.id}`)).data);
            } catch (error) { form.querySelector('.form-error').textContent = error.message; button.disabled = false; }
        });
    }

    function checkCode() {
        k.openDialog('Check a gift card', `<form id="check-form"><div class="form-error" role="alert"></div><label class="full">Code<input class="form-control" name="code" placeholder="AROMA-XXXX-XXXX" required autocomplete="off"></label><div class="form-actions"><button type="button" class="btn btn-light" data-close>Cancel</button><button class="btn btn-primary">Check</button></div></form>`);
        $('#check-form').addEventListener('submit', async event => {
            event.preventDefault();
            try { cardDialog((await k.api(`gift-cards/lookup?code=${encodeURIComponent(event.currentTarget.elements.code.value)}`)).data); }
            catch (error) { event.currentTarget.querySelector('.form-error').textContent = error.message; }
        });
    }

    async function listClick(target) {
        const data = target.dataset;
        if (data.order) { await orderDetail(Number(data.order)); return true; }
        if (data.orderInvoice) {
            const result = await k.api(`orders/${data.orderInvoice}/invoice`, {method: 'POST'});
            k.closeDialog(); k.toast(result.message); await k.reloadCurrent(); await k.invoiceDetail(result.invoice_id);
            return true;
        }
        if (data.orderCancel) {
            if (!confirm('Cancel this order? Its booked times are freed and its packages and gift cards removed.')) return true;
            const result = await k.api(`orders/${data.orderCancel}/cancel`, {method: 'POST'});
            k.closeDialog(); k.toast(result.message); await k.reloadCurrent();
            return true;
        }
        if (data.collected) { const result = await k.api(`order-items/${data.collected}/collected`, {method: 'POST'}); k.toast(result.message); await orderDetail(Number(data.orderId)); return true; }
        if (data.invoiceOpen) { await k.invoiceDetail(Number(data.invoiceOpen)); return true; }
        if (data.card) { cardDialog((await k.api(`gift-cards/${data.card}`)).data); return true; }
        if (data.cardNew !== undefined) { await newCard(); return true; }
        if (data.cardCheck !== undefined) { checkCode(); return true; }
        if (data.cardVoid) {
            if (!confirm('Cancel this gift card? It can no longer be used.')) return true;
            const result = await k.api(`gift-cards/${data.cardVoid}/void`, {method: 'POST'});
            k.closeDialog(); k.toast(result.message); await k.reloadCurrent();
            return true;
        }
        if (data.cardRedeem) {
            const select = $('#redeem-form [name=client_id]');
            if (!select?.value) { $('#editor .form-error').textContent = 'Choose the client who gets the package.'; return true; }
            try {
                const result = await k.api(`gift-cards/${data.cardRedeem}/redeem`, {method: 'POST', body: JSON.stringify({client_id: Number(select.value)})});
                k.closeDialog(); k.toast(result.message); await k.reloadCurrent();
            } catch (error) { $('#editor .form-error').textContent = error.message; }
            return true;
        }
        return false;
    }

    let searchTimer;
    document.addEventListener('input', event => {
        const input = event.target.closest?.('[data-list-search]');
        if (!input) return;
        const state = k.current() === 'orders' ? orderState : k.current() === 'gift_cards' ? cardState : null;
        if (!state) return;
        clearTimeout(searchTimer);
        searchTimer = setTimeout(async () => { state.search = input.value; await k.reloadCurrent(); const again = $('[data-list-search]'); if (again) { again.focus(); again.setSelectionRange(again.value.length, again.value.length); } }, 350);
    });

    /* ---------------------------------------------------------------- Clicks */

    async function click(target) {
        const data = target.dataset;
        if (data.client) { k.closeDialog(); await clientPage(Number(data.client)); return true; }
        if (data.cpTab) { profile.tab = data.cpTab; drawProfile(); return true; }
        if (data.formNew !== undefined) { starterPicker(); return true; }
        if (data.formEdit) { const {form} = await k.api(`forms/${data.formEdit}`); builder(form); return true; }
        if (data.formPreview) { await previewForm(data.formPreview); return true; }
        if (data.new === 'form_templates') { if (!formsData) formsData = await k.api('forms'); starterPicker(); return true; }
        if (data.new === 'consents') { await fillForm(); return true; }
        if (data.detail && k.current() === 'consents') { await signedForm(Number(data.detail)); return true; }
        if (data.signedForm) { await signedForm(Number(data.signedForm)); return true; }
        if (data.consent) { await fillForm({client_id: Number(data.clientId), appointment_id: Number(data.consent)}); return true; }
        if (data.fillForm !== undefined && profile) { await fillForm({client_id: profile.id, template_id: data.fillForm ? Number(data.fillForm) : null, appointment_id: data.visit ? Number(data.visit) : null}); return true; }
        if (await listClick(target)) return true;
        if (data.followUp) { await followUp(Number(data.followUp)); return true; }
        if (data.followBook) { await bookFromFollowUp(Number(data.followBook)); return true; }
        if (data.fuStatus) {
            const note = $('#fu-note')?.value || '';
            const result = await k.api(`follow-ups/${data.id}`, {method: 'PUT', body: JSON.stringify({status: data.fuStatus, note})});
            k.closeDialog(); k.toast(result.message); await k.reloadCurrent();
            return true;
        }
        if (data.verifyEmail !== undefined) { const result = await k.api(`clients/${profile.id}/verify-email`, {method: 'POST'}); k.toast(result.message); await clientPage(profile.id, false); return true; }
        if (data.accountCode !== undefined) {
            const result = await k.api(`clients/${profile.id}/account-code`, {method: 'POST'});
            k.openDialog('Password code', `<p class="list-intro">Read this code to <strong>${k.esc(profile.data.client.name)}</strong> and to nobody else. If they are not in front of you, call the number on their file. It works for ${result.minutes} minutes, and a new code replaces it.</p><p class="account-code">${k.esc(result.code)}</p><p class="list-intro">They open <strong>Sign in</strong>, then <strong>Forgot password</strong>, and enter <strong>${k.esc(result.email)}</strong>, this code and a new password.</p><div class="form-actions"><button type="button" class="btn btn-primary" data-close>Done</button></div>`);
            return true;
        }
        if (data.waitingAccounts !== undefined) { await reviewAccounts(); return true; }
        if (data.confirmAccount || data.removeAccount) {
            if (data.removeAccount && !confirm('Remove this sign-up? The person can sign up again.')) return true;
            const result = data.removeAccount ? await k.api(`client-accounts/${data.removeAccount}`, {method: 'DELETE'}) : await k.api(`client-accounts/${data.confirmAccount}/confirm`, {method: 'POST'});
            k.toast(result.message);
            await k.reloadCurrent();
            await reviewAccounts();
            return true;
        }
        if (data.recordNote) {
            k.openDialog('Add a note to the record', `<form id="note-form"><div class="form-error" role="alert"></div><p class="list-intro">The record stays as it was signed off. Your note is added under it with your name and today’s date.</p><label class="full">Note<textarea class="form-control" name="note" rows="4" required maxlength="5000"></textarea></label><div class="form-actions"><button type="button" class="btn btn-light" data-close>Cancel</button><button class="btn btn-primary">Add note →</button></div></form>`);
            $('#note-form').addEventListener('submit', async event => {
                event.preventDefault();
                try { const result = await k.api(`treatment-records/${data.recordNote}/notes`, {method: 'POST', body: JSON.stringify({note: event.currentTarget.elements.note.value})}); k.closeDialog(); k.toast(result.message); await k.reloadCurrent(); }
                catch (error) { event.currentTarget.querySelector('.form-error').textContent = error.message; }
            });
            return true;
        }
        if (profile && k.current() === 'clients' && location.pathname === `/admin/clients/${profile.id}`) {
            const c = profile.data.client;
            if (data.cpBook !== undefined) { location.assign(`/admin/book?client=${c.id}`); return true; }
            if (data.pkBook) { location.assign(`/admin/book?client=${c.id}&service=${Number(data.service)}&use=${Number(data.pkBook)}`); return true; }
            if (data.cpPhoto !== undefined) { await k.editRecord('photos', {}, {client_id: c.id}); return true; }
            if (data.cpInvoice !== undefined) { await k.invoiceForm({client_id: c.id}); return true; }
            if (data.cpFollow !== undefined) { await k.editRecord('follow_ups', {}, {client_id: c.id, status: 'open'}); return true; }
            if (data.cpEdit !== undefined) { await k.editRecord('clients', c); if (data.cpEdit === 'email') document.querySelector('#field-email')?.focus(); return true; }
        }
        if (pages[k.current()]?.click) return pages[k.current()].click(target);

        return false;
    }

    function reload() {
        if (profile && k.current() === 'clients' && location.pathname === `/admin/clients/${profile.id}`) {
            clientPage(profile.id, false).catch(error => k.toast(error.message, true));
            return true;
        }
        if (!location.pathname.startsWith('/admin/clients/')) profile = null;
        return false;
    }

    window.ClinicPlus = {
        pages, click, reload, clientPage, followUp, dashCalls, fillForm, signedForm, waitingAccounts,
        init(kit) { k = kit; },
        kit: () => k,
    };
})();
