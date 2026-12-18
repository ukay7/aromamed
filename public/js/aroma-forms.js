/*
 * Aroma forms: draws a clinic form from its questions, on paper-like page with the clinic's header and footer.
 * Used by the workspace (staff fill a form with a client) and the client account (clients fill their own).
 *
 *   AromaForms.render(form, {brand, prefill, date})   -> HTML of a fillable form (inputs named answers[...])
 *   AromaForms.view(form, {brand, answers, signature, signedName, signedAt})   -> read-only HTML of a signed form
 *   AromaForms.answers(formElement)   -> {fieldId: value} ready to send
 *
 * form = {name, kind, content, fields: {sections: [{id, title, fields: [{id, type, label, width, required, options, other, detail, prefill}]}]}}
 */
(() => {
    'use strict';
    const esc = value => String(value ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
    const lines = text => esc(text).replace(/\n/g, '<br>');
    const CHOICES = ['radio', 'checkbox', 'select'];
    const ANSWERLESS = ['heading', 'note'];
    const today = () => { const d = new Date(); return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`; };
    const longDate = value => value ? new Intl.DateTimeFormat('en-CA', {month: 'long', day: 'numeric', year: 'numeric'}).format(new Date(`${String(value).slice(0, 10)}T12:00`)) : '';
    const icons = {
        pin: '<path d="M12 21s-6.5-5.7-6.5-11a6.5 6.5 0 0 1 13 0c0 5.3-6.5 11-6.5 11Z"/><circle cx="12" cy="10" r="2.3"/>',
        phone: '<path d="M6.6 3.5h2.6l1.4 4-2 1.3a11 11 0 0 0 6.6 6.6l1.3-2 4 1.4v2.6a2 2 0 0 1-2.2 2A16.5 16.5 0 0 1 4.6 5.7a2 2 0 0 1 2-2.2Z"/>',
        mail: '<rect x="3.5" y="5.5" width="17" height="13" rx="2"/><path d="m4 7 8 6 8-6"/>',
        globe: '<circle cx="12" cy="12" r="8.5"/><path d="M3.5 12h17M12 3.5c2.6 2.6 3.6 5.4 3.6 8.5s-1 5.9-3.6 8.5c-2.6-2.6-3.6-5.4-3.6-8.5S9.4 6.1 12 3.5Z"/>',
        instagram: '<rect x="4" y="4" width="16" height="16" rx="4.5"/><circle cx="12" cy="12" r="3.6"/><circle cx="16.9" cy="7.1" r=".6"/>',
        facebook: '<path d="M14 8.5h2.5V5H14a3.5 3.5 0 0 0-3.5 3.5V11H8v3.5h2.5V20H14v-5.5h2.5L17 11h-3V9a.5.5 0 0 1 .5-.5Z"/>',
        tiktok: '<path d="M14 4v10.5a3.5 3.5 0 1 1-3.5-3.5M14 4c.4 2.4 2 4 4.5 4.2"/>',
        youtube: '<rect x="3" y="6" width="18" height="12" rx="4"/><path d="m10.5 9.5 4 2.5-4 2.5Z"/>',
        whatsapp: '<path d="M4.5 19.5 5.7 16A8 8 0 1 1 8.3 18.4Z"/><path d="M9.3 9.1c.3 2.2 2.3 4.4 4.9 5.1l.9-1.2 1.6.8"/>',
        google_reviews: '<path d="m12 4 2.4 5 5.4.6-4 3.7 1.1 5.4L12 16l-4.9 2.7 1.1-5.4-4-3.7 5.4-.6Z"/>',
    };
    const glyph = name => `<svg viewBox="0 0 24 24" aria-hidden="true">${icons[name] || icons.globe}</svg>`;

    function header(form, brand = {}) {
        const contact = [
            ...(brand.address?.length ? [['pin', brand.address.join(', ')]] : []),
            ...(brand.phone ? [['phone', brand.phone]] : []),
            ...(brand.email ? [['mail', brand.email]] : []),
            ...(brand.social || []).filter(s => ['instagram', 'facebook', 'tiktok'].includes(s.key)).map(s => [s.key, s.handle]),
            ...(brand.website_label ? [['globe', brand.website_label]] : []),
        ];
        return `<header class="af-head">
            <div class="af-brand">${brand.logo_url ? `<img src="${esc(brand.logo_url)}" alt="">` : ''}<div><strong>${esc(brand.name || 'Aroma Med Spa')}</strong>${brand.tagline ? `<span>${esc(brand.tagline)}</span>` : ''}<em>${esc(form.name || 'Client form')}</em></div></div>
            ${contact.length ? `<ul class="af-contact">${contact.map(([name, text]) => `<li>${glyph(name)}<span>${esc(text)}</span></li>`).join('')}</ul>` : ''}
        </header>`;
    }
    const options = field => (field.options || []).map(String).filter(Boolean);

    function input(field, value, detail, other) {
        const name = `answers[${field.id}]`, id = `af-${field.id}`, required = field.required ? 'required' : '';
        switch (field.type) {
            case 'textarea': return `<textarea id="${id}" name="${name}" rows="3" ${required}>${esc(value)}</textarea>`;
            case 'select': return `<select id="${id}" name="${name}" ${required}><option value="">Choose…</option>${options(field).map(o => `<option ${String(value) === o ? 'selected' : ''}>${esc(o)}</option>`).join('')}</select>`;
            case 'radio': case 'checkbox': {
                const picked = [value].flat().map(String), type = field.type;
                return `<div class="af-choices" role="${type === 'radio' ? 'radiogroup' : 'group'}" aria-labelledby="${id}-label">${options(field).map(o => `<label class="af-choice"><input type="${type}" name="${name}${type === 'checkbox' ? '[]' : ''}" value="${esc(o)}" ${picked.includes(o) ? 'checked' : ''} ${type === 'radio' ? required : ''}><span>${esc(o)}</span></label>`).join('')}
                    ${field.other ? `<label class="af-choice af-other"><input type="${type}" name="${name}${type === 'checkbox' ? '[]' : ''}" value="Other" ${picked.includes('Other') ? 'checked' : ''}><span>Other:</span><input type="text" name="answers[${field.id}__other]" value="${esc(other)}" aria-label="Other, please say"></label>` : ''}</div>`;
            }
            case 'yesno': {
                return `<div class="af-choices af-yesno" role="radiogroup" aria-labelledby="${id}-label">${['No', 'Yes'].map(o => `<label class="af-choice"><input type="radio" name="${name}" value="${o}" ${String(value) === o ? 'checked' : ''} ${required}><span>${o}</span></label>`).join('')}
                    ${field.detail ? `<label class="af-detail" ${String(value) === 'Yes' ? '' : 'hidden'}><span>${esc(field.detail)}</span><input type="text" name="answers[${field.id}__detail]" value="${esc(detail)}"></label>` : ''}</div>`;
            }
            case 'agree': return `<label class="af-choice af-agree-box"><input type="checkbox" name="${name}" value="Yes" ${value === 'Yes' ? 'checked' : ''} ${required}><span>${esc(field.label)}</span></label>`;
            default: {
                const type = {email: 'email', phone: 'tel', date: 'date', number: 'number'}[field.type] || 'text';
                return `<input id="${id}" type="${type}" name="${name}" value="${esc(value)}" ${required} ${type === 'tel' ? 'autocomplete="tel"' : ''}>`;
            }
        }
    }

    function fieldHtml(field, answers, prefill) {
        const width = `af-${['half', 'third'].includes(field.width) ? field.width : 'full'}`;
        if (field.type === 'heading') return `<h4 class="af-subhead af-full">${esc(field.label)}</h4>`;
        if (field.type === 'note') return `<p class="af-note af-full">${lines(field.label)}</p>`;
        const value = answers[field.id] ?? (field.prefill ? prefill[field.prefill] ?? '' : '');
        const label = field.type === 'agree' ? '' : `<span class="af-label" id="af-${field.id}-label">${esc(field.label)}${field.required ? ' <b aria-hidden="true">*</b>' : ''}</span>`;
        const tag = ['radio', 'checkbox', 'yesno', 'agree'].includes(field.type) ? 'div' : 'label';
        return `<${tag} class="af-field ${width} af-type-${esc(field.type)}" ${tag === 'label' ? `for="af-${field.id}"` : ''} data-field="${esc(field.id)}">${label}${input(field, value, answers[`${field.id}__detail`], answers[`${field.id}__other`])}</${tag}>`;
    }

    function signature(form, brand, signedName, date) {
        return `${form.content ? `<section class="af-section af-terms-section"><h3>Acknowledgment &amp; Consent</h3><div class="af-terms">${lines(form.content)}</div></section>` : ''}
            <section class="af-sign">
                <label class="af-field af-half"><span class="af-label">Client’s full name <b aria-hidden="true">*</b></span><input name="signed_name" value="${esc(signedName)}" autocomplete="name" required maxlength="255"></label>
                <div class="af-field af-half af-date"><span class="af-label">Date</span><strong>${esc(longDate(date))}</strong></div>
                <div class="af-field af-full"><span class="af-label">Client signature <b aria-hidden="true">*</b></span><signature-pad name="signature" signer="signed_name"></signature-pad></div>
                <label class="af-choice af-agree-box af-full"><input type="checkbox" name="acknowledged" value="1" required><span>I have read this form, my answers are true, and the signature above is mine.</span></label>
            </section>
            ${brand.form_footer ? `<p class="af-foot">${esc(brand.form_footer)}</p>` : ''}`;
    }

    function render(form, {brand = {}, prefill = {}, answers = {}, date = today()} = {}) {
        const sections = form.fields?.sections || [];
        return `<div class="aroma-form">${header(form, brand)}
            ${sections.map(section => `<section class="af-section">${section.title ? `<h3>${esc(section.title)}</h3>` : ''}<div class="af-grid">${(section.fields || []).map(field => fieldHtml(field, answers, prefill)).join('')}</div></section>`).join('')}
            ${signature(form, brand, prefill.name || '', date)}
        </div>`;
    }

    function shown(field, answers) {
        const value = answers[field.id];
        if (Array.isArray(value)) return value.map(v => v === 'Other' && answers[`${field.id}__other`] ? `Other: ${answers[`${field.id}__other`]}` : v).join(', ');
        if (value === 'Other' && answers[`${field.id}__other`]) return `Other: ${answers[`${field.id}__other`]}`;
        if (field.type === 'yesno' && value === 'Yes' && answers[`${field.id}__detail`]) return `Yes — ${answers[`${field.id}__detail`]}`;
        if (field.type === 'date') return longDate(value);
        return value ?? '';
    }

    function view(form, {brand = {}, answers = {}, signature = '', signedName = '', signedAt = ''} = {}) {
        const sections = form.fields?.sections || [];
        return `<div class="aroma-form is-signed">${header(form, brand)}
            ${sections.map(section => `<section class="af-section">${section.title ? `<h3>${esc(section.title)}</h3>` : ''}<div class="af-grid">${(section.fields || []).map(field => {
                const width = `af-${['half', 'third'].includes(field.width) ? field.width : 'full'}`;
                if (field.type === 'heading') return `<h4 class="af-subhead af-full">${esc(field.label)}</h4>`;
                if (field.type === 'note') return `<p class="af-note af-full">${lines(field.label)}</p>`;
                const answer = shown(field, answers);
                return `<div class="af-field ${width}"><span class="af-label">${esc(field.label)}</span><p class="af-answer ${answer === '' ? 'is-blank' : ''}">${answer === '' ? 'No answer' : lines(answer)}</p></div>`;
            }).join('')}</div></section>`).join('')}
            ${form.content ? `<section class="af-section af-terms-section"><h3>Acknowledgment &amp; Consent</h3><div class="af-terms">${lines(form.content)}</div></section>` : ''}
            <section class="af-sign">
                <div class="af-field af-half"><span class="af-label">Client signature</span>${signature ? `<signature-ink ink="${esc(signature)}" label="Signature of ${esc(signedName)}"></signature-ink>` : '<p class="af-answer is-blank">Typed name only</p>'}<p class="af-answer">${esc(signedName)}</p></div>
                <div class="af-field af-half af-date"><span class="af-label">Date</span><strong>${esc(longDate(signedAt))}</strong></div>
            </section>
            ${brand.form_footer ? `<p class="af-foot">${esc(brand.form_footer)}</p>` : ''}
        </div>`;
    }

    function answers(formElement) {
        const result = {};
        for (const [key, value] of new FormData(formElement)) {
            const match = key.match(/^answers\[([^\]]+)\](\[\])?$/);
            if (!match) continue;
            if (match[2]) (result[match[1]] ||= []).push(value);
            else result[match[1]] = value;
        }
        return result;
    }

    /** Shows the "If yes" box only after Yes is picked. */
    function bind(root) {
        root.querySelectorAll('.af-yesno').forEach(group => {
            const detail = group.querySelector('.af-detail');
            if (!detail) return;
            group.addEventListener('change', () => { detail.hidden = group.querySelector('input[type=radio]:checked')?.value !== 'Yes'; });
        });
        root.querySelectorAll('.af-other input[type=text]').forEach(text => text.addEventListener('input', () => { if (text.value) text.closest('.af-other').querySelector('input:not([type=text])').checked = true; }));
    }

    window.AromaForms = {render, view, answers, bind, header, CHOICES, ANSWERLESS};
})();
