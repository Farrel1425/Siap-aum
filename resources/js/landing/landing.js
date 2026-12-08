import { initLandingFx } from './fx.js';

const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

if (document.querySelector('.siap-aum-landing')) {
    document.readyState === 'loading' ? document.addEventListener('DOMContentLoaded', initLandingFx, { once: true }) : initLandingFx();
}

$('.btn-toggle-password').on('click', function () {
    var $this = $(this);
    var $input = $this.closest('.input-group, .sa-login-field').find('input');
    var type = $input.attr('type') === 'password' ? 'text' : 'password';
    $input.attr('type', type);
    $this.toggleClass('isax-eye-slash isax-eye');
});

// Landing chat: Google-only identity, with lightweight polling for the first release.
const chatWidget = document.querySelector('[data-chat-widget]');

if (chatWidget) {
    const panel = chatWidget.querySelector('[data-chat-panel]');
    const toggle = chatWidget.querySelector('[data-chat-toggle]');
    const close = chatWidget.querySelector('[data-chat-close]');
    const intro = chatWidget.querySelector('[data-chat-intro]');
    const messages = chatWidget.querySelector('[data-chat-messages]');
    const form = chatWidget.querySelector('[data-chat-form]');
    const status = chatWidget.querySelector('[data-chat-status]');
    const input = form?.querySelector('input[name="message"]');
    let pollingTimer = null;
    let drag = null;
    let suppressClick = false;
    let moved = false;
    const clamp = (value, min, max) => Math.max(min, Math.min(value, Math.max(min, max)));
    const viewport = () => {
        const view = window.visualViewport;
        return { left: view?.offsetLeft || 0, top: view?.offsetTop || 0,
            width: view?.width || window.innerWidth, height: view?.height || window.innerHeight };
    };
    const bottomLimit = () => {
        const view = viewport();
        const nav = document.querySelector('.navbar.fixed-bottom');
        const rect = nav?.getBoundingClientRect();
        return rect && rect.width && rect.height && rect.top < view.top + view.height
            ? Math.min(view.top + view.height - 12, rect.top - 12)
            : view.top + view.height - 12;
    };
    const placeToggle = (x, y) => {
        const view = viewport();
        const rect = toggle.getBoundingClientRect();
        chatWidget.style.setProperty('--chat-left', `${clamp(x, view.left + 12, view.left + view.width - rect.width - 12)}px`);
        chatWidget.style.setProperty('--chat-top', `${clamp(y, view.top + 12, bottomLimit() - rect.height)}px`);
        chatWidget.style.setProperty('--chat-right', 'auto');
        chatWidget.style.setProperty('--chat-bottom', 'auto');
    };
    const placePanel = () => {
        if (panel.hidden) return;
        const view = viewport();
        const rect = toggle.getBoundingClientRect();
        panel.style.setProperty('--chat-panel-height', `${Math.max(80, bottomLimit() - view.top - 12)}px`);
        panel.style.right = 'auto';
        panel.style.bottom = 'auto';
        panel.style.left = `${clamp(rect.right - panel.offsetWidth, view.left + 12, view.left + view.width - panel.offsetWidth - 12)}px`;
        panel.style.top = `${clamp(rect.top - panel.offsetHeight - 12, view.top + 12, bottomLimit() - panel.offsetHeight)}px`;
    };
    toggle.addEventListener('pointerdown', (event) => {
        if (!event.isPrimary || event.button !== 0) return;
        suppressClick = false;
        const rect = toggle.getBoundingClientRect();
        drag = { id: event.pointerId, x: event.clientX, y: event.clientY, left: rect.left, top: rect.top, active: false };
        toggle.setPointerCapture(event.pointerId);
    });
    toggle.addEventListener('pointermove', (event) => {
        if (!drag || event.pointerId !== drag.id) return;
        const dx = event.clientX - drag.x;
        const dy = event.clientY - drag.y;
        if (!drag.active && Math.hypot(dx, dy) < 8) return;
        drag.active = true;
        moved = true;
        suppressClick = true;
        chatWidget.classList.add('is-dragging');
        placeToggle(drag.left + dx, drag.top + dy);
        placePanel();
    });
    const endDrag = () => {
        drag = null;
        chatWidget.classList.remove('is-dragging');
    };
    toggle.addEventListener('pointerup', endDrag);
    toggle.addEventListener('pointercancel', endDrag);
    toggle.addEventListener('lostpointercapture', endDrag);
    const resizeChat = () => {
        if (moved) {
            const rect = toggle.getBoundingClientRect();
            placeToggle(rect.left, rect.top);
        }
        placePanel();
    };
    window.addEventListener('resize', resizeChat);
    window.visualViewport?.addEventListener('resize', resizeChat);
    window.visualViewport?.addEventListener('scroll', resizeChat);

    const escapeHtml = (value) => String(value).replace(/[&<>'"]/g, (character) => ({
        '&': '&amp;', '<': '&lt;', '>': '&gt;', "'": '&#039;', '"': '&quot;',
    }[character]));

    const loadMessages = async () => {
        try {
            const response = await fetch('/chat/messages', { headers: { Accept: 'application/json' } });
            if (!response.ok) return;
            const data = await response.json();
            messages.innerHTML = data.length
                ? data.map((item) => `<div class="sa-chat__message sa-chat__message--${escapeHtml(item.sender_type)}">${escapeHtml(item.message)}</div>`).join('')
                : '<p class="sa-chat__status">Belum ada pesan. Silakan mulai percakapan.</p>';
            messages.scrollTop = messages.scrollHeight;
        } catch (error) {
            status.textContent = 'Chat sedang tidak tersedia.';
        }
    };

    const showAuthenticatedChat = () => {
        intro.hidden = true;
        messages.hidden = false;
        form.hidden = false;
        loadMessages();
        if (!pollingTimer) pollingTimer = window.setInterval(loadMessages, 5000);
    };

    toggle?.addEventListener('click', () => {
        if (suppressClick) { suppressClick = false; return; }
        const isOpen = !panel.hidden;
        panel.hidden = isOpen;
        toggle.setAttribute('aria-expanded', String(!isOpen));
        if (!isOpen && chatWidget.dataset.chatAuthenticated === 'true') showAuthenticatedChat();
        placePanel();
    });
    close?.addEventListener('click', () => {
        panel.hidden = true;
        toggle.setAttribute('aria-expanded', 'false');
    });

    form?.addEventListener('submit', async (event) => {
        event.preventDefault();
        const message = input.value.trim();
        if (!message) return;
        input.disabled = true;
        try {
            const response = await fetch('/chat/messages', {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
                },
                body: JSON.stringify({ message }),
            });
            if (!response.ok) throw new Error('send failed');
            input.value = '';
            await loadMessages();
        } catch (error) {
            status.textContent = 'Pesan gagal dikirim. Coba lagi.';
        } finally {
            input.disabled = false;
            input.focus();
        }
    });

    if (chatWidget.dataset.chatAuthenticated === 'true') showAuthenticatedChat();
}

function scrollProgress() {
    if (!document.querySelector('.siap-aum-landing')) return;
    const bar = document.createElement('div');
    bar.className = 'tb-progress';
    bar.setAttribute('aria-hidden', 'true');
    document.body.append(bar);
    const update = () => {
        const max = document.documentElement.scrollHeight - window.innerHeight;
        bar.style.transform = `scaleX(${max > 0 ? Math.min(1, window.scrollY / max) : 0})`;
    };
    window.addEventListener('scroll', update, { passive: true });
    update();
}

function parallax() {
    const items = Array.from(document.querySelectorAll('[data-parallax]'));
    if (!items.length || reduceMotion) return;
    const update = () => {
        items.forEach((el) => {
            const r = el.parentElement.getBoundingClientRect();
            const center = r.top + r.height / 2 - window.innerHeight / 2;
            el.style.setProperty('--py', `${(-center * Number(el.dataset.parallax)).toFixed(1)}px`);
        });
    };
    window.addEventListener('scroll', () => requestAnimationFrame(update), { passive: true });
    update();
}

function heroSpotlight() {
    const hero = document.querySelector('[data-hero-effect]');
    const finePointer = window.matchMedia('(hover: hover) and (pointer: fine)').matches;
    if (!hero || !finePointer || reduceMotion) return;

    let frame = null;
    const move = (event) => {
        if (frame) cancelAnimationFrame(frame);
        frame = requestAnimationFrame(() => {
            const bounds = hero.getBoundingClientRect();
            const localX = event.clientX - bounds.left;
            const localY = event.clientY - bounds.top;
            const normalizedX = Math.max(-1, Math.min(1, (localX / bounds.width - 0.5) * 2));
            const normalizedY = Math.max(-1, Math.min(1, (localY / bounds.height - 0.5) * 2));

            hero.style.setProperty('--hero-x', `${localX}px`);
            hero.style.setProperty('--hero-y', `${localY}px`);
            hero.style.setProperty('--hero-bg-x', `${50 + normalizedX * 1.4}%`);
            hero.style.setProperty('--hero-bg-y', `${44 + normalizedY * 1.1}%`);
            hero.style.setProperty('--hero-shift-x', `${normalizedX * 15}px`);
            hero.style.setProperty('--hero-shift-y', `${normalizedY * 11}px`);
            hero.style.setProperty('--hero-shift-x-reverse', `${normalizedX * -13}px`);
            hero.style.setProperty('--hero-shift-y-reverse', `${normalizedY * -9}px`);
            hero.style.setProperty('--hero-shift-x-soft', `${normalizedX * 7}px`);
            hero.style.setProperty('--hero-shift-y-soft', `${normalizedY * 5}px`);
        });
    };

    hero.addEventListener('pointermove', move, { passive: true });
    hero.addEventListener('pointerleave', () => {
        hero.style.setProperty('--hero-x', '68%');
        hero.style.setProperty('--hero-y', '34%');
        hero.style.setProperty('--hero-bg-x', '50%');
        hero.style.setProperty('--hero-bg-y', '44%');
        hero.style.setProperty('--hero-shift-x', '0px');
        hero.style.setProperty('--hero-shift-y', '0px');
        hero.style.setProperty('--hero-shift-x-reverse', '0px');
        hero.style.setProperty('--hero-shift-y-reverse', '0px');
        hero.style.setProperty('--hero-shift-x-soft', '0px');
        hero.style.setProperty('--hero-shift-y-soft', '0px');
    });
}

// Animasi muncul diputar ulang setiap kali elemen masuk/keluar layar.
function reveals() {
    const targets = document.querySelectorAll(
        '.sa-survey, [data-reveal], .fx-heading, .fx-footer__grid > *, .tb-reveal'
    );
    if (reduceMotion || !('IntersectionObserver' in window)) return;
    targets.forEach((element, index) => {
        element.classList.add('sa-reveal');
        element.style.setProperty('--sa-reveal-delay', (index % 4) * 70 + 'ms');
    });
    const observer = new IntersectionObserver((entries) => {
        entries.forEach((entry) => entry.target.classList.toggle('is-visible', entry.isIntersecting));
    }, { threshold: 0.1 });
    targets.forEach((element) => observer.observe(element));
}

document.addEventListener('DOMContentLoaded', function () {
    var navbar = document.querySelector('.sa-navbar-wrap');
    var navbarHoverZone = document.querySelector('.sa-navbar-hover-zone');
    var mobileNavbar = document.querySelector('.navbar.fixed-bottom');
    var navLinks = Array.from(document.querySelectorAll('.sa-navbar__links a[href*="#"]'));
    var lastScrollY = window.scrollY;
    var ticking = false;

    scrollProgress();
    parallax();
    heroSpotlight();
    reveals();

    if (navbar) {
        var revealNavbar = function () { navbar.classList.remove('is-hidden'); };
        var updateNavbar = function () {
            var currentScrollY = Math.max(window.scrollY, 0);
            var movingDown = currentScrollY > lastScrollY;
            navbar.classList.toggle('is-scrolled', currentScrollY > 90);
            navbar.classList.toggle('is-hidden', movingDown && currentScrollY > 180);
            if (mobileNavbar) mobileNavbar.classList.toggle('is-hidden', movingDown && currentScrollY > 180);
            lastScrollY = currentScrollY;
            ticking = false;
        };
        window.addEventListener('scroll', function () {
            if (!ticking) {
                window.requestAnimationFrame(updateNavbar);
                ticking = true;
            }
        }, { passive: true });
        document.addEventListener('mousemove', function (event) {
            if (event.clientY <= 90) revealNavbar();
        }, { passive: true });
        if (navbarHoverZone) navbarHoverZone.addEventListener('mouseenter', revealNavbar);
        navbar.addEventListener('mouseleave', function () {
            if (window.scrollY > 180) navbar.classList.add('is-hidden');
        });
    }

    var sections = Array.from(document.querySelectorAll('.siap-aum-landing section[id], .sa-footer[id]'));
    if ('IntersectionObserver' in window && navLinks.length) {
        var sectionObserver = new IntersectionObserver(function (entries) {
            entries.forEach(function (entry) {
                if (!entry.isIntersecting) return;
                navLinks.forEach(function (link) {
                    link.classList.toggle('is-active', link.hash === '#' + entry.target.id);
                });
            });
        }, { rootMargin: '-35% 0px -55% 0px' });
        sections.forEach(function (section) { sectionObserver.observe(section); });
        window.addEventListener('scroll', function () {
            if (window.innerHeight + window.scrollY >= document.documentElement.scrollHeight - 4) {
                navLinks.forEach(function (link) { link.classList.toggle('is-active', link.hash === '#kontak'); });
            }
        }, { passive: true });
    }

    var carousel = document.querySelector('.tb-services');
    if (carousel) {
        var slides = Array.from(carousel.querySelectorAll('.tb-services__slide'));
        var tabs = Array.from(carousel.querySelectorAll('.tb-services__tab'));
        var media = carousel.querySelector('[data-services-media]');
        var counter = carousel.querySelector('[data-services-no]');
        var previousButton = carousel.querySelector('[data-carousel-prev]');
        var nextButton = carousel.querySelector('[data-carousel-next]');
        var activeSlide = 0;
        var autoplayTimer = null;
        var pointerStartX = null;

        var showSlide = function (index) {
            activeSlide = (index + slides.length) % slides.length;
            slides.forEach(function (slide, i) {
                slide.classList.toggle('is-active', i === activeSlide);
                slide.setAttribute('aria-hidden', i === activeSlide ? 'false' : 'true');
            });
            tabs.forEach(function (tab, i) {
                tab.classList.remove('is-active');
                tab.setAttribute('aria-selected', i === activeSlide ? 'true' : 'false');
            });
            void carousel.offsetWidth;
            tabs[activeSlide].classList.add('is-active');
            counter.textContent = String(activeSlide + 1).padStart(2, '0');
        };
        var stopAutoplay = function () {
            if (autoplayTimer) window.clearInterval(autoplayTimer);
            autoplayTimer = null;
            carousel.classList.add('is-paused');
        };
        var startAutoplay = function () {
            stopAutoplay();
            carousel.classList.remove('is-paused');
            if (!reduceMotion && !document.hidden) {
                autoplayTimer = window.setInterval(function () { showSlide(activeSlide + 1); }, 5600);
            }
        };

        tabs.forEach(function (tab, index) {
            tab.addEventListener('click', function () { showSlide(index); startAutoplay(); });
        });
        previousButton.addEventListener('click', function () { showSlide(activeSlide - 1); startAutoplay(); });
        nextButton.addEventListener('click', function () { showSlide(activeSlide + 1); startAutoplay(); });
        media.addEventListener('mouseenter', stopAutoplay);
        media.addEventListener('mouseleave', function () { showSlide(activeSlide); startAutoplay(); });
        media.addEventListener('pointerdown', function (event) { pointerStartX = event.clientX; });
        media.addEventListener('pointerup', function (event) {
            if (pointerStartX === null) return;
            var distance = event.clientX - pointerStartX;
            if (Math.abs(distance) > 55) { showSlide(activeSlide + (distance < 0 ? 1 : -1)); startAutoplay(); }
            pointerStartX = null;
        });
        media.addEventListener('pointercancel', function () { pointerStartX = null; });
        document.addEventListener('visibilitychange', function () { document.hidden ? stopAutoplay() : startAutoplay(); });
        showSlide(0);
        startAutoplay();
    }
});
