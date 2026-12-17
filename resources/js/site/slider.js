// Hero slideshow: crossfade, gauge-style progress, autoplay that pauses on hover / focus / hidden tab,
// swipe, keyboard arrows. Follows the WAI-ARIA carousel pattern (rotation control first, live region when stopped).
import { calm } from './env.js';

export default function initSlider(root) {
    const slides = Array.from(root.querySelectorAll('[data-slide]'));
    const track = root.querySelector('[data-slides]');
    if (slides.length < 2 || !track) {
        root.classList.add('is-ready');
        return;
    }

    const segs = Array.from(root.querySelectorAll('[data-goto]'));
    const toggle = root.querySelector('[data-toggle]');
    const duration = Math.max(3000, Number(root.dataset.autoplay) || 7000);

    let index = 0;
    let userPaused = calm(); // no auto-rotation with reduced motion / low-end devices
    let holds = 0; // hover / focus / hidden-tab holds
    let progress = null;

    slides.forEach((slide, i) => {
        slide.hidden = false; // server hides all but the first (no-JS); from here on visibility is class-driven
        slide.inert = i !== 0;
    });
    void root.offsetWidth;
    root.classList.add('is-ready');

    const running = () => !userPaused && holds === 0;

    function syncToggle() {
        if (!toggle) return;
        toggle.setAttribute('aria-pressed', String(userPaused));
        toggle.setAttribute('aria-label', userPaused ? toggle.dataset.labelPlay : toggle.dataset.labelPause);
        track.setAttribute('aria-live', userPaused ? 'polite' : 'off');
    }

    function stopProgress() {
        if (progress) {
            progress.onfinish = null;
            progress.cancel();
            progress = null;
        }
    }

    function startProgress() {
        stopProgress();
        const fill = segs[index]?.querySelector('[data-fill]');
        if (!fill || userPaused || typeof fill.animate !== 'function') return;
        progress = fill.animate([{ transform: 'scaleX(0)' }, { transform: 'scaleX(1)' }], { duration, easing: 'linear', fill: 'forwards' });
        progress.onfinish = () => go(index + 1);
        if (!running()) progress.pause();
    }

    function go(next, { focus = false } = {}) {
        const target = (next + slides.length) % slides.length;
        if (target !== index) {
            slides[index].classList.remove('is-active');
            slides[index].inert = true;
            slides[target].classList.add('is-active');
            slides[target].inert = false;
            segs[index]?.removeAttribute('aria-current');
            segs[target]?.setAttribute('aria-current', 'true');
            index = target;
        }
        if (focus) segs[index]?.focus();
        startProgress();
    }

    function hold(on) {
        holds = Math.max(0, holds + (on ? 1 : -1));
        if (!progress) return;
        if (running()) progress.play();
        else progress.pause();
    }

    root.querySelector('[data-prev]')?.addEventListener('click', () => go(index - 1));
    root.querySelector('[data-next]')?.addEventListener('click', () => go(index + 1));
    segs.forEach((seg, i) => seg.addEventListener('click', () => go(i)));

    toggle?.addEventListener('click', () => {
        userPaused = !userPaused;
        syncToggle();
        if (userPaused) stopProgress();
        else startProgress();
    });

    root.addEventListener('keydown', (event) => {
        if (event.target.closest('input, textarea, select')) return;
        const onPicker = Boolean(event.target.closest('[data-goto]'));
        if (event.key === 'ArrowRight') go(index + 1, { focus: onPicker });
        else if (event.key === 'ArrowLeft') go(index - 1, { focus: onPicker });
        else return;
        event.preventDefault();
    });

    // Pause while the visitor is reading or operating the carousel.
    root.addEventListener('pointerenter', (event) => event.pointerType === 'mouse' && hold(true));
    root.addEventListener('pointerleave', (event) => event.pointerType === 'mouse' && hold(false));
    root.addEventListener('focusin', (event) => !root.contains(event.relatedTarget) && hold(true));
    root.addEventListener('focusout', (event) => !root.contains(event.relatedTarget) && hold(false));

    let hiddenHold = false;
    document.addEventListener('visibilitychange', () => {
        if (document.hidden && !hiddenHold) {
            hiddenHold = true;
            hold(true);
        } else if (!document.hidden && hiddenHold) {
            hiddenHold = false;
            hold(false);
        }
    });

    // Swipe (touch / pen). Vertical scrolling stays native.
    let startX = 0;
    let startY = 0;
    let tracking = false;
    track.addEventListener('pointerdown', (event) => {
        if (event.pointerType === 'mouse') return;
        tracking = true;
        startX = event.clientX;
        startY = event.clientY;
    });
    track.addEventListener('pointerup', (event) => {
        if (!tracking) return;
        tracking = false;
        const dx = event.clientX - startX;
        const dy = event.clientY - startY;
        if (Math.abs(dx) > 48 && Math.abs(dx) > Math.abs(dy) * 1.5) go(index + (dx < 0 ? 1 : -1));
    });
    track.addEventListener('pointercancel', () => (tracking = false));

    syncToggle();
    startProgress();
}
