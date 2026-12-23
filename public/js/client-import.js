/*
 * Uploading a contacts sheet under Clients: choose the file, look at what was read, then add the new
 * clients or discard the sheet. clinic.js hands over its helpers through ClientImport.init().
 */
(() => {
    'use strict';
    const $ = selector => document.querySelector(selector);
    const RESULTS = {new: 'New', duplicate: 'Already a client', problem: 'Problem'};
    let k;
    let view = {id: null, state: '', page: 1};
    let shown = null;

    const number = value => new Intl.NumberFormat('en-CA').format(value);
    const clientsWord = count => `${number(count)} ${count === 1 ? 'client' : 'clients'}`;
    const fieldLabel = field => k.boot().modules.clients.fields[field]?.label || k.title(field);
    /** A saved time is already on the clinic's own clock, so it is shown as written, like everywhere else. */
    const uploaded = value => `${new Intl.DateTimeFormat('en-CA', {month: 'short', day: 'numeric'}).format(new Date(`${value.slice(0, 10)}T12:00`))}, ${k.clock(value)}`;
    const back = '<a class="btn btn-light" href="/admin/clients" data-route="clients">← All clients</a>';

    /** Takes over the clients screen for one of the two import views. */
    function enter() {
        const run = k.setCurrent('clients');
        $('#breadcrumb').textContent = 'Import clients';
        document.querySelectorAll('[data-nav]').forEach(el => el.classList.toggle('active', el.dataset.nav === 'clients'));
        window.scrollTo(0, 0);
        return run;
    }

    function open(id = null) {
        history.pushState({module: 'clients', importing: id}, '', `/admin/clients/import${id ? `/${id}` : ''}`);
        return page(enter(), id);
    }

    async function page(run, id = null) {
        $('#breadcrumb').textContent = 'Import clients';
        view = {id, state: '', page: 1};
        $('#content').innerHTML = '<div class="loading-state"><span class="spinner-border"></span><p>Loading…</p></div>';
        try {
            await (id ? preview(run) : chooser(run));
        } catch (error) {
            if (run === k.run()) $('#content').innerHTML = k.heading('Import clients', 'This sheet is not here any more.', back) + k.empty('Nothing to show.', error.message);
        }
    }

    /** The first view: pick a file, and the sheets uploaded before. */
    async function chooser(run) {
        const list = await k.api('client-imports');
        if (run !== k.run()) return;
        const rows = list.map(item => `<tr><td>${k.esc(item.file_name)}</td><td>${k.esc(uploaded(item.created_at))}</td><td>${number(item.total)}</td><td>${item.status === 'waiting' ? `${number(item.new)} new` : `${number(item.added)} added`}</td><td>${k.badge(item.status)}</td><td><button type="button" class="btn btn-light btn-sm" data-import-open="${item.id}">${item.status === 'waiting' ? 'Review' : 'View'}</button></td></tr>`).join('');
        $('#content').innerHTML = k.heading('Import clients', 'Upload the sheet, check it, then add. Nothing reaches your client list before you say so.', back)
            + `<section class="panel page-card"><form id="import-form"><div class="form-error" role="alert"></div>
                <label class="sheet-drop">${k.icon('file-upload')}<strong>Choose the contacts sheet</strong><span>CSV from Google Contacts · up to 5,000 rows</span><input type="file" name="file" accept=".csv,.tsv,.txt,text/csv" required></label>
                <div class="form-actions"><button class="btn btn-primary" type="submit">Upload and preview →</button></div></form></section>`
            + (rows ? `<section class="panel page-card page-card-next"><h2 class="cp-sub">Uploaded sheets</h2><div class="table-responsive"><table class="table"><thead><tr><th>File</th><th>Uploaded</th><th>Rows</th><th>Clients</th><th>Status</th><th></th></tr></thead><tbody>${rows}</tbody></table></div></section>` : '');
        $('#import-form').addEventListener('submit', async event => {
            event.preventDefault();
            const form = event.currentTarget, button = form.querySelector('[type=submit]');
            button.disabled = true;
            button.textContent = 'Reading the sheet…';
            form.querySelector('.form-error').textContent = '';
            try {
                const result = await k.api('client-imports', {method: 'POST', body: new FormData(form)});
                k.toast(result.message);
                await open(result.id);
            } catch (error) {
                form.querySelector('.form-error').textContent = error.message;
                button.disabled = false;
                button.textContent = 'Upload and preview →';
            }
        });
    }

    /** The second view: every value as it was read, with what will happen to each row. */
    async function preview(run) {
        const data = await k.api(`client-imports/${view.id}?page=${view.page}${view.state ? `&state=${view.state}` : ''}`);
        if (run !== k.run()) return;
        shown = data;
        const waiting = data.status === 'waiting';
        const mapped = [...new Set(data.columns.map(column => column.field).filter(field => field && field !== 'name'))];
        // A second number written in the first phone cell has no column of its own in the sheet.
        if (!mapped.includes('phone_2') && data.rows.some(row => row.data.phone_2)) mapped.splice(mapped.indexOf('phone') + 1, 0, 'phone_2');
        if (data.columns.some(column => !column.field) || data.rows.some(row => row.data.other_details)) mapped.push('other_details');
        const actions = waiting
            ? `${back}<button type="button" class="btn btn-light" data-import-ask>Discard sheet</button><button type="button" class="btn btn-primary" data-import-add ${data.new ? '' : 'disabled'}>${k.icon('check')} Add ${clientsWord(data.new)}</button>`
            : `<button type="button" class="btn btn-light" data-import-open="">Upload another</button><a class="btn btn-primary" href="/admin/clients" data-route="clients">Go to clients</a>`;
        const count = (title, value, note) => `<div class="metric"><span>${title}</span><strong>${number(value)}</strong><small>${note}</small></div>`;
        const tabs = [['', 'All', data.total], ['new', waiting ? 'New' : 'Added', data.new], ['duplicate', 'Already clients', data.duplicate], ['problem', 'Problems', data.problem]];
        const result = row => `<span class="sheet-result is-${row.state}">${!waiting && row.state === 'new' ? 'Added' : RESULTS[row.state]}</span>${row.note ? `<small>${k.esc(row.note)}</small>` : ''}`;
        const value = (row, field) => {
            const text = row.data[field];
            if (!text) return '<span class="muted">—</span>';
            if (field === 'photo_url' && /^https?:\/\//i.test(text)) return `<a href="${k.esc(text)}" target="_blank" rel="noopener noreferrer">Open photo ↗</a>`;
            return `<span class="cell" title="${k.esc(text)}">${k.esc(text)}</span>`;
        };
        const body = data.rows.map(row => `<tr><td><strong class="cell" title="${k.esc(row.data.name)}">${k.esc(row.data.name || 'No name')}</strong><small>Line ${row.line}</small></td><td class="sheet-note">${result(row)}</td>${mapped.map(field => `<td>${value(row, field)}</td>`).join('')}</tr>`).join('');
        $('#content').innerHTML = k.heading(data.file_name, waiting ? 'Check the values below. Nothing is in your client list yet.' : `${clientsWord(data.added)} added from this sheet.`, actions)
            + `<div class="metrics sheet-counts">${count('Rows in the sheet', data.total, 'Empty lines left out')}${count(waiting ? 'Will be added' : 'Added', waiting ? data.new : data.added, 'New clients')}${count('Already clients', data.duplicate, 'Skipped, nothing changed')}${count('Problems', data.problem, 'Skipped')}</div>
            <details class="sheet-columns"><summary>Columns found in the sheet (${data.columns.length})</summary><ul>${data.columns.map(column => `<li><strong>${k.esc(column.heading)}</strong><span>→ ${k.esc(column.field ? fieldLabel(column.field) : 'Other details')}</span><small>${number(column.filled)} filled</small></li>`).join('')}</ul></details>
            <div class="sheet-tabs" role="group" aria-label="Show rows">${tabs.map(([state, title, total]) => `<button type="button" data-import-state="${state}" aria-pressed="${view.state === state}">${title}<b>${number(total)}</b></button>`).join('')}</div>
            <section class="panel">${body ? `<div class="table-responsive is-sheet"><table class="table"><thead><tr><th>${fieldLabel('name')}</th><th>Result</th>${mapped.map(field => `<th>${k.esc(fieldLabel(field))}</th>`).join('')}</tr></thead><tbody>${body}</tbody></table></div>` : k.empty('No rows here.', 'Choose another tab.')}
            <div class="table-footer"><span>Page ${data.page} of ${data.last_page}</span><div><button type="button" class="btn btn-light btn-sm" data-import-page="${data.page - 1}" ${data.page <= 1 ? 'disabled' : ''}>← Previous</button> <button type="button" class="btn btn-light btn-sm" data-import-page="${data.page + 1}" ${data.page >= data.last_page ? 'disabled' : ''}>Next →</button></div></div></section>`;
    }

    /** A reminder on the clients list while a sheet waits to be checked. */
    async function banner(run) {
        const waiting = (await k.api('client-imports')).filter(item => item.status === 'waiting');
        if (run !== k.run() || !waiting.length) return;
        $('#waiting-sheets')?.remove();
        $('.toolbar')?.insertAdjacentHTML('beforebegin', waiting.map(item => `<div class="note-banner sheet-waiting"><span><strong>${k.esc(item.file_name)}</strong> is waiting: ${number(item.new)} new, not added yet.</span><button type="button" class="btn btn-light btn-sm" data-import-open="${item.id}">Review</button></div>`).join(''));
    }

    const handles = target => Object.keys(target.dataset).some(key => key.startsWith('import'));

    async function click(target) {
        const data = target.dataset;
        if (data.importOpen !== undefined) { await open(Number(data.importOpen) || null); return; }
        if (data.importState !== undefined) { view.state = data.importState; view.page = 1; await preview(k.run()); return; }
        if (data.importPage !== undefined) { view.page = Number(data.importPage); await preview(k.run()); return; }
        if (data.importAsk !== undefined) {
            k.openDialog('Discard this sheet?', `<p class="list-intro">Nothing from <strong>${k.esc(shown.file_name)}</strong> is added to your clients. You can upload it again later.</p><div class="form-actions"><button type="button" class="btn btn-light" data-close>Keep it</button><button type="button" class="btn btn-primary" data-import-discard>Discard sheet</button></div>`);
            return;
        }
        if (data.importDiscard !== undefined) {
            const result = await k.api(`client-imports/${view.id}`, {method: 'DELETE'});
            k.closeDialog();
            k.toast(result.message);
            await open();
            return;
        }
        if (data.importAdd !== undefined) {
            target.disabled = true;
            target.textContent = 'Adding…';
            try {
                const result = await k.api(`client-imports/${view.id}/add`, {method: 'POST'});
                k.toast(result.message);
                await k.navigate('clients');
            } catch (error) {
                await preview(k.run());
                throw error;
            }
        }
    }

    window.ClientImport = {page, banner, handles, click, init(kit) { k = kit; }};
})();
