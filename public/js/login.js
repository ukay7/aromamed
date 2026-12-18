(() => {
    const now = new Date();
    const hour = now.getHours();
    document.querySelector('[data-greeting]').textContent = hour < 5 || hour >= 17 ? 'Good evening' : hour < 12 ? 'Good morning' : 'Good afternoon';
    document.querySelector('[data-today]').textContent = now.toLocaleDateString('en-CA', { weekday: 'long', month: 'long', day: 'numeric' });

    const password = document.getElementById('login-password');
    const toggle = document.getElementById('password-toggle');
    toggle.addEventListener('click', () => {
        const show = password.type === 'password';
        password.type = show ? 'text' : 'password';
        toggle.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
        toggle.setAttribute('aria-pressed', String(show));
        password.focus();
    });
    const capsNote = document.getElementById('caps-lock-note');
    password.addEventListener('keyup', event => { capsNote.hidden = !event.getModifierState?.('CapsLock'); });
    password.addEventListener('blur', () => { capsNote.hidden = true; });

    const form = document.querySelector('[data-login-form]');
    const label = document.querySelector('[data-submit-label]');
    const setBusy = busy => {
        form.classList.toggle('is-busy', busy);
        label.textContent = busy ? 'Opening your workspace…' : 'Sign in';
    };
    form.addEventListener('submit', event => {
        if (form.classList.contains('is-busy')) {
            event.preventDefault();
            return;
        }
        setBusy(true);
    });
    window.addEventListener('pageshow', () => setBusy(false));
})();
