/**
 * <signature-pad name="signature" signer="signed_name"> collects a drawn signature inside a form.
 * <signature-ink ink="{...}"> shows a saved one, written out stroke by stroke.
 * Ink is {"w", "h", "strokes": [[x, y, x, y, ...], ...]} in whole tenths of a pixel, as App\Services\SignatureInk expects.
 */
(() => {
    const UNIT = 10;
    const MIN_INK = 800;
    const MAX_NUMBERS = 9000;
    const GAP = 1.4 * UNIT;
    const INK = '#1f2a55';
    const FLOURISH = 'M14 64C30 30 50 10 58 18C68 30 36 72 48 72C62 72 74 28 88 31C98 34 78 66 91 66C103 66 108 40 119 41C128 42 113 64 125 64C139 64 146 38 158 40C167 42 152 66 166 66C186 66 194 46 216 42C246 37 284 46 308 30';
    const still = matchMedia('(prefers-reduced-motion: reduce)');

    function readInk(text) {
        try {
            const ink = JSON.parse(text);
            return ink?.w && ink.h && Array.isArray(ink.strokes) && ink.strokes.length ? ink : null;
        } catch {
            return null;
        }
    }

    function inkLength(strokes) {
        let length = 0;
        strokes.forEach(stroke => {
            for (let i = 2; i < stroke.length; i += 2) length += Math.hypot(stroke[i] - stroke[i - 2], stroke[i + 1] - stroke[i - 1]);
        });
        return length;
    }

    /** Fits the canvas to its box at the screen's own sharpness. Returns false while the box is hidden. */
    function fit(canvas) {
        const {clientWidth: width, clientHeight: height} = canvas, ratio = Math.min(devicePixelRatio || 1, 3);
        if (!width || !height) return false;
        if (canvas.width !== Math.round(width * ratio) || canvas.height !== Math.round(height * ratio)) {
            canvas.width = Math.round(width * ratio);
            canvas.height = Math.round(height * ratio);
        }
        return true;
    }

    /** How ink coordinates map onto the visible box. */
    function placement(canvas, ink) {
        const scale = Math.min(canvas.clientWidth / ink.w, canvas.clientHeight / ink.h);
        return {scale, x: (canvas.clientWidth - ink.w * scale) / 2, y: (canvas.clientHeight - ink.h * scale) / 2};
    }

    /** Draws the first `limit` points. A fast pen leaves a thinner line, a slow one a fuller line. */
    function paint(canvas, ink, limit = Infinity) {
        if (!fit(canvas)) return;
        const pen = canvas.getContext('2d'), ratio = canvas.width / canvas.clientWidth;
        pen.setTransform(1, 0, 0, 1, 0, 0);
        pen.clearRect(0, 0, canvas.width, canvas.height);
        if (!ink) return;
        const {scale, x: left, y: top} = placement(canvas, ink), nib = UNIT * Math.min(1.4, Math.max(1, .8 / (scale * UNIT)));
        pen.setTransform(ratio * scale, 0, 0, ratio * scale, ratio * left, ratio * top);
        pen.lineCap = pen.lineJoin = 'round';
        pen.strokeStyle = pen.fillStyle = INK;
        for (const stroke of ink.strokes) {
            if (limit <= 0) return;
            const points = Math.min(stroke.length / 2, limit);
            limit -= stroke.length / 2;
            if (points < 2) {
                pen.beginPath();
                pen.arc(stroke[0], stroke[1], 1.7 * nib, 0, Math.PI * 2);
                pen.fill();
                continue;
            }
            let width = 2.4, fromX = stroke[0], fromY = stroke[1];
            for (let i = 1; i < points; i++) {
                const x = stroke[i * 2], y = stroke[i * 2 + 1], lastX = stroke[i * 2 - 2], lastY = stroke[i * 2 - 1];
                const speed = Math.hypot(x - lastX, y - lastY) / UNIT, end = i === points - 1;
                width = width * .74 + Math.max(1.15, Math.min(3.5, 3.9 - speed * .16)) * .26;
                const toX = end ? x : (x + lastX) / 2, toY = end ? y : (y + lastY) / 2;
                pen.beginPath();
                pen.moveTo(fromX, fromY);
                pen.quadraticCurveTo(lastX, lastY, toX, toY);
                pen.lineWidth = width * nib;
                pen.stroke();
                fromX = toX;
                fromY = toY;
            }
        }
    }

    class SignaturePad extends HTMLElement {
        connectedCallback() {
            if (this.canvas) return;
            const initial = this.getAttribute('value') || '';
            this.innerHTML = `<div class="sign-paper">
                    <svg class="sign-ghost" viewBox="0 0 320 90" fill="none" aria-hidden="true"><path pathLength="1" d="${FLOURISH}"/></svg>
                    <p class="sign-prompt" aria-hidden="true">${matchMedia('(pointer: coarse)').matches ? 'Sign here with your finger' : 'Sign here with your mouse or finger'}</p>
                    <span class="sign-line" aria-hidden="true"></span>
                    <canvas role="img" aria-label="Signature box. Draw your signature here with a finger, pen or mouse."></canvas>
                    <span class="sign-stamp" aria-hidden="true">Signed</span>
                    <input class="sign-value" type="text" inputmode="none" autocomplete="off" tabindex="-1" aria-label="Signature" required>
                </div>
                <div class="sign-foot"><p class="sign-caption"><strong></strong><span></span></p>
                    <div class="sign-tools"><button type="button" data-sign="undo">Undo</button><button type="button" data-sign="clear">Clear</button></div></div>
                <p class="sign-status" role="status"></p>`;
            this.canvas = this.querySelector('canvas');
            this.input = this.querySelector('input');
            this.input.name = this.getAttribute('name');
            this.ink = readInk(initial);
            this.signer = this.closest('form')?.elements[this.getAttribute('signer')];
            this.signer?.addEventListener('input', () => this.caption());
            this.input.addEventListener('beforeinput', event => event.preventDefault());
            this.canvas.addEventListener('pointerdown', event => this.begin(event));
            this.canvas.addEventListener('pointermove', event => this.move(event));
            ['pointerup', 'pointercancel'].forEach(type => this.canvas.addEventListener(type, event => this.finish(event)));
            this.querySelector('[data-sign=undo]').addEventListener('click', () => this.undo());
            this.querySelector('[data-sign=clear]').addEventListener('click', () => this.clear());
            new ResizeObserver(() => paint(this.canvas, this.ink)).observe(this.canvas);
            this.save();
            this.settle();
        }

        point(event) {
            const box = this.canvas.getBoundingClientRect(), {scale, x, y} = placement(this.canvas, this.ink);
            const within = (value, max) => Math.max(0, Math.min(max, Math.round(value)));
            return [within((event.clientX - box.left - x) / scale, this.ink.w), within((event.clientY - box.top - y) / scale, this.ink.h)];
        }

        begin(event) {
            if (event.button || !event.isPrimary || this.full()) return;
            event.preventDefault();
            this.canvas.setPointerCapture(event.pointerId);
            this.ink ||= {w: Math.round(this.canvas.clientWidth * UNIT), h: Math.round(this.canvas.clientHeight * UNIT), strokes: []};
            this.stroke = this.point(event);
            this.ink.strokes.push(this.stroke);
            clearTimeout(this.timer);
            this.dataset.state = 'writing';
            paint(this.canvas, this.ink);
        }

        move(event) {
            if (!this.stroke) return;
            const events = event.getCoalescedEvents?.() || [];
            (events.length ? events : [event]).forEach(step => {
                const [x, y] = this.point(step), [lastX, lastY] = this.stroke.slice(-2);
                if (!this.full() && Math.hypot(x - lastX, y - lastY) >= GAP) this.stroke.push(x, y);
            });
            this.frame ||= requestAnimationFrame(() => {
                this.frame = 0;
                paint(this.canvas, this.ink);
            });
        }

        finish() {
            if (!this.stroke) return;
            this.stroke = null;
            this.save();
            this.timer = setTimeout(() => this.settle(), 650);
        }

        full() {
            return !!this.ink && (this.ink.strokes.length > 290 || this.ink.strokes.reduce((total, stroke) => total + stroke.length, 0) > MAX_NUMBERS);
        }

        save() {
            const enough = !!this.ink && inkLength(this.ink.strokes) >= MIN_INK;
            this.input.value = this.ink ? JSON.stringify(this.ink) : '';
            this.input.setCustomValidity(enough ? '' : this.ink ? 'That is too short for a signature. Please sign in full.' : 'Draw your signature in this box.');
            this.enough = enough;
            this.input.dispatchEvent(new Event('change', {bubbles: true}));
        }

        settle() {
            this.dataset.state = this.enough ? 'signed' : this.ink ? 'writing' : 'empty';
            this.querySelector('.sign-status').textContent = this.enough ? 'Signature added.' : '';
            this.querySelectorAll('[data-sign]').forEach(button => { button.disabled = !this.ink; });
            this.caption();
        }

        caption() {
            const [name, day] = this.querySelector('.sign-caption').children;
            name.textContent = this.signer?.value.trim() || '';
            day.textContent = this.enough ? new Date().toLocaleDateString('en-CA', {day: 'numeric', month: 'long', year: 'numeric'}) : '';
        }

        undo() {
            if (!this.ink) return;
            this.ink.strokes.pop();
            if (!this.ink.strokes.length) this.ink = null;
            paint(this.canvas, this.ink);
            this.save();
            this.settle();
        }

        clear() {
            if (!this.ink) return;
            const wipe = () => paint(this.canvas, this.ink);
            this.ink = null;
            this.save();
            this.settle();
            if (still.matches || !this.canvas.clientWidth) return wipe();
            this.canvas.animate([{opacity: 1, filter: 'blur(0)'}, {opacity: 0, filter: 'blur(7px)'}], {duration: 240, easing: 'ease-out'}).finished.then(wipe, wipe);
        }
    }

    class SignatureInk extends HTMLElement {
        connectedCallback() {
            const ink = readInk(this.getAttribute('ink'));
            if (this.canvas || !ink) return;
            this.canvas = this.appendChild(document.createElement('canvas'));
            this.canvas.setAttribute('role', 'img');
            this.canvas.setAttribute('aria-label', this.getAttribute('label') || 'Signature');
            this.canvas.style.aspectRatio = `${ink.w} / ${ink.h}`;
            const total = ink.strokes.reduce((points, stroke) => points + stroke.length / 2, 0), duration = Math.min(1700, Math.max(700, total * 7));
            let shown = still.matches ? total : 0;
            new ResizeObserver(() => paint(this.canvas, ink, shown)).observe(this.canvas);
            if (shown) return;
            let began;
            const write = now => {
                if (!this.isConnected) return;
                began ??= now;
                const part = Math.min(1, (now - began) / duration);
                shown = Math.ceil(total * (1 - (1 - part) ** 2));
                paint(this.canvas, ink, shown);
                if (part < 1) requestAnimationFrame(write);
            };
            setTimeout(() => requestAnimationFrame(write), 250);
        }
    }

    customElements.define('signature-pad', SignaturePad);
    customElements.define('signature-ink', SignatureInk);
})();
