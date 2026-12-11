(() => {
    'use strict';
    const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    const root = document.documentElement;
    root.classList.add('js');

    const masthead = document.querySelector('[data-masthead]');
    if (masthead) {
        const onScroll = () => masthead.classList.toggle('is-scrolled', window.scrollY > 8);
        onScroll();
        window.addEventListener('scroll', onScroll, {passive: true});
    }

    const revealables = document.querySelectorAll('[data-reveal]');
    if (reduceMotion || !('IntersectionObserver' in window)) {
        revealables.forEach(el => el.classList.add('is-in'));
    } else {
        const observer = new IntersectionObserver(entries => {
            entries.forEach(entry => {
                if (entry.isIntersecting) {
                    entry.target.classList.add('is-in');
                    observer.unobserve(entry.target);
                }
            });
        }, {rootMargin: '0px 0px -8% 0px', threshold: 0.12});
        revealables.forEach(el => observer.observe(el));
    }

    const video = document.querySelector('[data-hero-video]');
    if (video) {
        if (reduceMotion) {
            video.removeAttribute('autoplay');
            video.pause();
        } else if ('IntersectionObserver' in window) {
            new IntersectionObserver(([entry]) => {
                if (entry.isIntersecting) { video.play().catch(() => {}); } else { video.pause(); }
            }).observe(video);
        }
    }
})();
