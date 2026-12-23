/* Aroma Med Spa website: hero video, add to cart, treatment filters and the contact helpers.
   The header's menu is in aroma-chrome.js, which the booking pages share.
   The PureGlow script.js owns WOW reveals, GSAP headings, the gallery, lightbox and back-to-top. */
(() => {
    const one = (selector, root = document) => root.querySelector(selector);
    const all = (selector, root = document) => [...root.querySelectorAll(selector)];
    const reducedMotion = matchMedia('(prefers-reduced-motion: reduce)').matches;

    /* Hero video: plays muted while in view, with a pause button, and stays still for reduced motion */
    const video = one('#hero-spa-video');
    const videoButton = one('.hero-video-toggle');
    if (video && videoButton) {
        let userPaused = reducedMotion;
        let inView = true;
        video.muted = true;
        const update = () => {
            const paused = video.paused;
            videoButton.setAttribute('aria-label', paused ? 'Play background video' : 'Pause background video');
            one('.hero-video-toggle-text', videoButton).textContent = paused ? 'Play video' : 'Pause video';
            one('.hero-video-toggle-icon', videoButton).textContent = paused ? '▶' : 'Ⅱ';
        };
        const play = () => { video.play().catch(update); };
        videoButton.addEventListener('click', () => {
            userPaused = !video.paused;
            if (userPaused) video.pause(); else play();
        });
        video.addEventListener('playing', update);
        video.addEventListener('pause', update);
        new IntersectionObserver(entries => {
            inView = entries[0].isIntersecting;
            if (inView && !userPaused && !document.hidden) play(); else video.pause();
        }, {threshold: .15}).observe(video);
        document.addEventListener('visibilitychange', () => {
            if (document.hidden) video.pause(); else if (inView && !userPaused) play();
        });
        update();
    }

    /* Entrance for the hero copy, and calm pages for reduced motion */
    if (!reducedMotion && window.gsap) {
        gsap.from('.banner-one__sub-title, .banner-one__title, .banner-one__text, .banner-one__btn-and-trusted-client, .hero-facts', {
            y: 35, opacity: 0, duration: 1, stagger: .14, delay: .25, ease: 'power2.out', clearProps: 'transform,opacity'
        });
    }
    if (reducedMotion) {
        all('.sec-title-animation').forEach(el => el.classList.remove('sec-title-animation'));
        all('.wow').forEach(el => { el.style.visibility = 'visible'; });
    }

    /* Add to cart without leaving the page */
    const toast = one('.site-toast');
    let toastTimer;
    const showToast = (message, cartUrl, failed = false) => {
        if (!toast) return;
        one('[data-toast-text]', toast).textContent = message;
        const link = one('[data-toast-cart]', toast);
        link.hidden = failed;
        if (cartUrl) link.href = cartUrl;
        toast.classList.toggle('is-error', failed);
        toast.hidden = false;
        requestAnimationFrame(() => toast.classList.add('is-shown'));
        clearTimeout(toastTimer);
        toastTimer = setTimeout(() => {
            toast.classList.remove('is-shown');
            setTimeout(() => { toast.hidden = true; }, 300);
        }, failed ? 6000 : 4500);
    };
    const setCount = count => {
        all('[data-cart-count]').forEach(badge => {
            badge.textContent = count;
            badge.hidden = !count;
        });
        all('[data-cart-link]').forEach(link => link.setAttribute('aria-label', `Cart, ${count} ${count === 1 ? 'item' : 'items'}`));
    };
    all('form[data-add-cart]').forEach(form => form.addEventListener('submit', async event => {
        event.preventDefault();
        const button = one('button[type="submit"], button:not([type])', form);
        if (button?.disabled) return;
        button && (button.disabled = true);
        form.classList.add('is-busy');
        try {
            const response = await fetch(form.action, {
                method: 'POST', body: new FormData(form),
                headers: {Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest'},
            });
            const result = await response.json().catch(() => ({}));
            if (response.status === 419) {
                showToast('This page was open for a while. Please refresh it and try again.', null, true);
                return;
            }
            if (!response.ok) {
                const errors = Object.values(result.errors || {}).flat();
                showToast(errors[0] || result.message || 'Sorry, that could not be added. Please try again.', null, true);
                return;
            }
            const current = Number(one('[data-cart-count]')?.textContent || 0);
            setCount(document.body.dataset.locations === '1' ? Number(result.count) : current + 1);
            all('[data-cart-link]').forEach(link => { link.href = form.action; });
            showToast(result.message || 'Added to your cart.', form.action);
            if (button) {
                button.classList.add('is-added');
                setTimeout(() => button.classList.remove('is-added'), 1600);
            }
        } catch (error) {
            showToast('No connection. Please check your internet and try again.', null, true);
        } finally {
            button && (button.disabled = false);
            form.classList.remove('is-busy');
        }
    }));

    /* "I'm interested in": the booking button opens that menu, and the email says what it is about */
    const interest = one('[data-interest]');
    const interestBook = one('[data-interest-book]');
    const interestEmail = one('[data-interest-email]');
    const mailto = (email, subject, body) => `mailto:${email}?subject=${encodeURIComponent(subject)}&body=${encodeURIComponent(body)}`;
    const updateInterest = () => {
        if (!interest) return;
        const option = interest.selectedOptions[0];
        if (interestBook && option?.dataset.book) interestBook.href = option.dataset.book;
        if (interestEmail) {
            const topic = interest.value || 'choosing the right treatment';
            interestEmail.href = mailto(interestEmail.dataset.email, `Question about ${topic}`,
                `Hello ${interestEmail.dataset.clinic},\n\nI would like to know more about ${topic}.\n\nThank you.`);
        }
    };
    interest?.addEventListener('change', updateInterest);
    updateInterest();

    /* Contact page: the message goes to the clinic's workspace, and the thanks show in place of the form */
    const contactForm = one('[data-contact-form]');
    contactForm?.addEventListener('submit', async event => {
        event.preventDefault();
        const sent = one('[data-contact-sent]'), problem = one('[data-contact-error]'), button = one('button[type="submit"]', contactForm);
        const fail = message => { problem.textContent = message; problem.hidden = false; problem.scrollIntoView({block: 'nearest', behavior: reducedMotion ? 'auto' : 'smooth'}); };
        problem.hidden = true;
        if (!contactForm.elements.phone.value.trim() && !contactForm.elements.email.value.trim()) {
            fail('Add a phone number or an email, so we can answer you.');
            contactForm.elements.phone.focus();
            return;
        }
        button.disabled = true;
        contactForm.classList.add('is-busy');
        try {
            const response = await fetch(contactForm.action, {
                method: 'POST', body: new FormData(contactForm),
                headers: {Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest'},
            });
            const result = await response.json().catch(() => ({}));
            if (response.status === 419) return fail('This page was open for a while. Please refresh it and try again.');
            if (response.status === 429) return fail('Too many messages in a short time. Please wait a minute and try again.');
            if (!response.ok) return fail(Object.values(result.errors || {}).flat()[0] || result.message || 'Sorry, your message was not sent. Please try again.');
            sent.textContent = result.message;
            sent.hidden = false;
            contactForm.reset();
            contactForm.hidden = true;
            one('.contact-hint')?.remove();
            sent.scrollIntoView({block: 'nearest', behavior: reducedMotion ? 'auto' : 'smooth'});
        } catch (error) {
            fail('No connection. Please check your internet and try again.');
        } finally {
            button.disabled = false;
            contactForm.classList.remove('is-busy');
        }
    });

    /* Treatments page: one area of care shows at a time, and the search looks through all of them */
    const board = one('[data-menu-board]');
    if (board) {
        const filters = all('[data-menu-filter]', board);
        const groups = all('[data-menu-group]', board);
        const menuSearch = one('[data-menu-search]', board);
        const none = one('[data-menu-none]', board);
        let chosen = filters[0]?.dataset.menuFilter;
        const draw = () => {
            const query = menuSearch.value.trim().toLowerCase();
            let found = 0;
            groups.forEach(group => {
                let rows = 0;
                all('[data-menu-name]', group).forEach(row => {
                    row.hidden = !!query && !row.dataset.menuName.includes(query);
                    if (!row.hidden) rows++;
                });
                group.hidden = query ? rows === 0 : group.dataset.menuGroup !== chosen;
                if (!group.hidden) found += rows;
            });
            board.classList.toggle('is-searching', !!query);
            filters.forEach(button => {
                const on = !query && button.dataset.menuFilter === chosen;
                button.classList.toggle('selected', on);
                button.setAttribute('aria-pressed', String(on));
            });
            none.hidden = found > 0;
            if (window.ScrollTrigger) ScrollTrigger.refresh();
        };
        const choose = slug => {
            if (!groups.some(group => group.dataset.menuGroup === slug)) return false;
            chosen = slug;
            menuSearch.value = '';
            draw();
            return true;
        };
        filters.forEach(button => button.addEventListener('click', () => choose(button.dataset.menuFilter)));
        menuSearch.addEventListener('input', draw);
        one('[data-menu-clear]', board).addEventListener('click', () => { menuSearch.value = ''; draw(); menuSearch.focus(); });
        const openFromLink = () => choose(decodeURIComponent(location.hash.slice(1)));
        addEventListener('hashchange', openFromLink);
        openFromLink();
    }

    /* Shop: search by name */
    const search = one('[data-product-search]');
    search?.addEventListener('input', () => {
        const query = search.value.trim().toLowerCase();
        let count = 0;
        all('[data-product-name]').forEach(card => {
            card.hidden = !!query && !card.dataset.productName.includes(query);
            if (!card.hidden) { count++; card.style.visibility = 'visible'; }
        });
        one('[data-product-count]').textContent = `Showing ${count} product${count === 1 ? '' : 's'}`;
        one('[data-product-empty]').hidden = count !== 0;
    });
})();
