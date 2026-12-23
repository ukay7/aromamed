/**
 * Searchable dropdowns for every <select> in the workspace.
 * The original select stays in the form with its name, options, value and change events,
 * so the code that reads or fills it does not need to know about this.
 */
(() => {
    'use strict';
    if (!HTMLElement.prototype.showPopover) return;
    const nativeValue = Object.getOwnPropertyDescriptor(HTMLSelectElement.prototype, 'value');
    const pickers = new WeakMap(), SEARCH_FROM = 6, SERVER_PAGE = 500;
    let serial = 0, opened = null;

    function element(tag, className, attributes = {}) {
        const node = document.createElement(tag);
        node.className = className;
        Object.entries(attributes).forEach(([name, value]) => node.setAttribute(name, value));
        return node;
    }
    function nameOf(select) {
        const own = Array.from(select.labels?.[0]?.childNodes || []).filter(node => node.nodeType === Node.TEXT_NODE).map(node => node.textContent.trim()).join(' ').trim();
        return select.getAttribute('aria-label') || own || 'Choose';
    }

    function enhance(select) {
        if (pickers.has(select)) return;
        const id = `pick-${++serial}`, name = nameOf(select), multiple = select.multiple;
        const wrapper = element('span', 'pick');
        const button = element('button', 'pick-button' + (select.classList.contains('form-control') ? ' form-control' : ''), {type: 'button', 'aria-haspopup': 'listbox', 'aria-expanded': 'false'});
        const text = element('span', 'pick-text');
        const panel = element('div', 'pick-panel', {popover: 'manual'});
        const search = element('input', 'pick-search', {type: 'search', placeholder: 'Search…', autocomplete: 'off', spellcheck: 'false', role: 'combobox', 'aria-expanded': 'true', 'aria-controls': id, 'aria-label': `Search ${name.toLowerCase()}`});
        const list = element('ul', 'pick-list', {id, role: 'listbox', 'aria-label': name, ...(multiple ? {'aria-multiselectable': 'true'} : {})});
        let shown = [], active = -1, short = false, remote = false, timer;

        button.append(text);
        panel.append(search, list);
        select.before(wrapper);
        wrapper.append(select, button, panel);
        select.classList.add('pick-native');
        select.tabIndex = -1;
        select.setAttribute('aria-hidden', 'true');

        const isOpen = () => opened === picker;
        const isBlank = option => option.value === '' && !multiple && (option.hasAttribute('data-blank') || ['Select…', 'None'].includes(option.textContent.trim()));

        function sync() {
            const chosen = Array.from(select.selectedOptions).filter(option => !isBlank(option)).map(option => option.textContent.trim());
            const blank = Array.from(select.options).find(isBlank);
            text.textContent = chosen.join(', ') || blank?.textContent.trim() || (select.options.length ? 'Select…' : 'Nothing to choose yet');
            button.classList.toggle('is-blank', !chosen.length);
            button.disabled = select.disabled;
            button.setAttribute('aria-label', `${name}: ${text.textContent}`);
            if (isOpen()) render();
        }
        function render() {
            const term = short ? '' : search.value.trim().toLowerCase();
            shown = Array.from(select.options).filter(option => isBlank(option) ? !select.required && !term : option.textContent.toLowerCase().includes(term));
            list.replaceChildren(...shown.map((option, index) => {
                const item = element('li', 'pick-option' + (isBlank(option) ? ' is-none' : ''), {id: `${id}-${index}`, role: 'option', 'aria-selected': String(option.selected)});
                item.textContent = isBlank(option) ? 'None' : option.textContent;
                item.dataset.index = index;
                return item;
            }));
            if (!shown.length) {
                const none = element('li', 'pick-none', {role: 'presentation'});
                none.textContent = term ? `No match for “${search.value.trim()}”` : 'Nothing to choose yet';
                list.append(none);
            }
            const selected = shown.findIndex(option => option.selected);
            activate(multiple && active >= 0 && active < shown.length ? active : term ? 0 : Math.max(0, selected));
        }
        function activate(index) {
            active = shown.length ? Math.max(0, Math.min(index, shown.length - 1)) : -1;
            list.querySelector('.is-active')?.classList.remove('is-active');
            const item = list.children[active];
            if (active < 0) { search.removeAttribute('aria-activedescendant'); return; }
            item.classList.add('is-active');
            search.setAttribute('aria-activedescendant', item.id);
            const top = item.offsetTop - list.offsetTop;
            if (top < list.scrollTop) list.scrollTop = top;
            else if (top + item.offsetHeight > list.scrollTop + list.clientHeight) list.scrollTop = top + item.offsetHeight - list.clientHeight;
        }
        function place() {
            const box = button.getBoundingClientRect();
            panel.style.width = Math.min(Math.max(box.width, 210), innerWidth - 24) + 'px';
            const below = innerHeight - box.bottom - 18, above = box.top - 18, up = below < Math.min(panel.scrollHeight, 250) && above > below;
            panel.style.maxHeight = Math.max(150, Math.min(340, up ? above : below)) + 'px';
            panel.style.left = Math.max(12, Math.min(box.left, innerWidth - panel.offsetWidth - 12)) + 'px';
            panel.style.top = (up ? box.top - panel.offsetHeight - 6 : box.bottom + 6) + 'px';
        }
        function open(term = '') {
            if (button.disabled || isOpen()) return;
            opened?.close();
            remote ||= select.hasAttribute('data-remote') && select.options.length >= SERVER_PAGE;
            short = !select.hasAttribute('data-remote') && select.options.length < SEARCH_FROM;
            search.value = short ? '' : term;
            search.inputMode = short ? 'none' : 'search';
            panel.classList.toggle('is-short', short);
            opened = picker; active = -1;
            panel.showPopover();
            render(); place(); activate(active);
            button.setAttribute('aria-expanded', 'true');
            if (short || !matchMedia('(pointer: coarse)').matches) search.focus({preventScroll: true});
        }
        function close(refocus = false) {
            if (!isOpen()) return;
            opened = null; clearTimeout(timer);
            if (panel.isConnected && panel.matches(':popover-open')) panel.hidePopover();
            button.setAttribute('aria-expanded', 'false');
            if (remote && search.value) askServer('');
            if (refocus) button.focus({preventScroll: true});
        }
        function askServer(term) { select.dispatchEvent(new CustomEvent('pick:search', {detail: term})); }
        function choose(index) {
            const option = shown[index];
            if (!option) return;
            const changed = multiple || !option.selected;
            option.selected = multiple ? !option.selected : true;
            if (multiple) active = index; else close(true);
            sync();
            if (changed) { select.dispatchEvent(new Event('input', {bubbles: true})); select.dispatchEvent(new Event('change', {bubbles: true})); }
        }

        button.addEventListener('click', () => isOpen() ? close() : open());
        button.addEventListener('keydown', event => {
            if (['ArrowDown', 'ArrowUp'].includes(event.key)) { event.preventDefault(); open(); }
            else if (event.key.length === 1 && event.key !== ' ' && !event.ctrlKey && !event.metaKey && !event.altKey) { event.preventDefault(); event.stopPropagation(); open(event.key); }
        });
        search.addEventListener('input', event => {
            event.stopPropagation();
            clearTimeout(timer);
            if (short) {
                const hit = shown.findIndex(option => option.textContent.trim().toLowerCase().startsWith(search.value.toLowerCase()));
                if (hit >= 0) activate(hit);
                timer = setTimeout(() => { search.value = ''; }, 700);
                return;
            }
            active = -1; render();
            if (remote) timer = setTimeout(() => askServer(search.value.trim()), 250);
        });
        search.addEventListener('change', event => event.stopPropagation());
        panel.addEventListener('keydown', event => {
            const move = {ArrowDown: active + 1, ArrowUp: active - 1, PageDown: active + 8, PageUp: active - 8}[event.key];
            if (move !== undefined) { event.preventDefault(); activate(move); }
            else if (event.key === 'Enter') { event.preventDefault(); choose(active); }
            else if (event.key === ' ' && short) { event.preventDefault(); choose(active); }
            else if (event.key === 'Escape') { event.preventDefault(); event.stopPropagation(); close(true); }
        });
        list.addEventListener('mousemove', event => { const item = event.target.closest('.pick-option'); if (item && Number(item.dataset.index) !== active) activate(Number(item.dataset.index)); });
        list.addEventListener('mousedown', event => event.preventDefault());
        list.addEventListener('click', event => { event.preventDefault(); const item = event.target.closest('.pick-option'); if (item) choose(Number(item.dataset.index)); });
        wrapper.addEventListener('focusout', event => { if (isOpen() && event.relatedTarget && !wrapper.contains(event.relatedTarget)) close(); });
        select.addEventListener('focus', () => button.focus());
        select.addEventListener('change', sync);
        select.form?.addEventListener('reset', () => setTimeout(sync));
        Object.defineProperty(select, 'value', {configurable: true, get() { return nativeValue.get.call(this); }, set(value) { nativeValue.set.call(this, value); sync(); }});

        const picker = {wrapper, sync, place, close};
        pickers.set(select, picker);
        sync();
    }

    document.addEventListener('pointerdown', event => { if (opened && !opened.wrapper.contains(event.target)) opened.close(); }, true);
    document.addEventListener('scroll', event => { if (opened && !opened.wrapper.contains(event.target)) opened.place(); }, true);
    window.addEventListener('resize', () => opened?.place());
    new MutationObserver(changes => {
        const stale = new Set();
        for (const change of changes) {
            const select = change.target.closest?.('select');
            if (select) { stale.add(select); continue; }
            change.addedNodes.forEach(node => {
                if (node.nodeType !== Node.ELEMENT_NODE) return;
                if (node.matches('select')) enhance(node);
                else node.querySelectorAll('select').forEach(enhance);
            });
        }
        stale.forEach(select => pickers.get(select)?.sync());
        if (opened && !opened.wrapper.isConnected) opened = null;
    }).observe(document.body, {childList: true, subtree: true, attributes: true, attributeFilter: ['disabled']});
    document.querySelectorAll('select').forEach(enhance);
})();
