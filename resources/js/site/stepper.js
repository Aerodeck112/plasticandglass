// Step-by-step illustrations (windshield, bumper, paint layers).
// One engine: progress p ∈ [0, steps-1] is exposed to CSS as --p and --t1…--tn (each 0→1 during its own step);
// the SVG states are pure CSS (resources/css/site/feature-anim.css). Scrubbable by scroll, step buttons, range input, play.
import { calm, clamp } from './env.js';

export default function initStepper(root) {
    const count = Number(root.dataset.steps) || 0;
    const last = count - 1;
    if (last < 1) return;

    const items = Array.from(root.querySelectorAll('[data-step-item]'));
    const buttons = Array.from(root.querySelectorAll('[data-step]'));
    const range = root.querySelector('[data-scrub]');
    const play = root.querySelector('[data-play]');
    const live = root.querySelector('[data-live]');
    const still = calm();

    let p = 0;
    let current = -1;
    let raf = 0;
    let playing = false;
    let manual = false; // the visitor took over → stop following the scroll position

    function render(announce = false) {
        root.style.setProperty('--p', p.toFixed(3));
        for (let k = 1; k <= last; k += 1) {
            root.style.setProperty(`--t${k}`, clamp(p - (k - 1), 0, 1).toFixed(3));
        }
        if (range) {
            range.value = String(Math.round(p * 100));
            range.style.setProperty('--fill', `${(p / last) * 100}%`);
            range.setAttribute('aria-valuetext', buttons[Math.round(p)]?.textContent.trim().replace(/\s+/g, ' ') || '');
        }
        const step = Math.round(p);
        if (step !== current) {
            current = step;
            items.forEach((item, i) => item.classList.toggle('is-current', i === step));
            buttons.forEach((button, i) => {
                if (i === step) button.setAttribute('aria-current', 'step');
                else button.removeAttribute('aria-current');
            });
            if (announce && live) {
                const item = items[step];
                live.textContent = item ? item.textContent.trim().replace(/\s+/g, ' ') : '';
            }
        }
        syncPlay();
    }

    function syncPlay() {
        if (!play) return;
        const state = playing ? 'pause' : p >= last - 0.001 ? 'replay' : 'play';
        play.querySelectorAll('[data-icon]').forEach((icon) => (icon.hidden = icon.dataset.icon !== state));
        play.setAttribute('aria-label', play.dataset[`label${state[0].toUpperCase()}${state.slice(1)}`]);
    }

    function stop() {
        cancelAnimationFrame(raf);
        playing = false;
    }

    function tweenTo(target, msPerStep, onDone) {
        cancelAnimationFrame(raf);
        if (still) {
            p = target;
            render(true);
            onDone?.();
            return;
        }
        const from = p;
        const duration = Math.max(200, Math.abs(target - from) * msPerStep);
        const start = performance.now();
        const tick = (now) => {
            const k = clamp((now - start) / duration, 0, 1);
            p = from + (target - from) * k;
            render(true);
            if (k < 1) raf = requestAnimationFrame(tick);
            else onDone?.();
        };
        raf = requestAnimationFrame(tick);
    }

    buttons.forEach((button, i) =>
        button.addEventListener('click', () => {
            manual = true;
            stop();
            // replay the chosen step from its beginning so its action is visible
            if (!still && i > 0 && Math.abs(p - i) < 0.01) p = i - 1;
            tweenTo(i, 900);
        }),
    );

    if (range) {
        range.hidden = false;
        range.addEventListener('input', () => {
            manual = true;
            stop();
            p = clamp(Number(range.value) / 100, 0, last);
            render(true);
        });
    }

    if (play && !still) {
        play.hidden = false;
        play.addEventListener('click', () => {
            manual = true;
            if (playing) {
                stop();
                render();
                return;
            }
            if (p >= last - 0.001) p = 0;
            playing = true;
            tweenTo(last, 1700, () => {
                playing = false;
                render();
            });
            syncPlay();
        });
    }

    // Scroll scrubbing: progress follows the figure's travel through the viewport until the visitor takes over.
    if (!still && 'IntersectionObserver' in window) {
        const stage = root.querySelector('.pg-anim__stage') || root;
        let ticking = false;
        const onScroll = () => {
            if (manual || ticking) return;
            ticking = true;
            requestAnimationFrame(() => {
                ticking = false;
                if (manual) return;
                const rect = stage.getBoundingClientRect();
                const vh = window.innerHeight || 1;
                const centre = rect.top + rect.height / 2;
                // 0 when the stage centre is at 85% of the viewport, 1 when it reaches 35%
                p = clamp((vh * 0.85 - centre) / (vh * 0.5), 0, 1) * last;
                render();
            });
        };
        new IntersectionObserver((entries) => {
            entries.forEach((entry) => {
                if (entry.isIntersecting) window.addEventListener('scroll', onScroll, { passive: true });
                else window.removeEventListener('scroll', onScroll);
            });
        }).observe(stage);
        onScroll();
    }

    root.classList.add('is-live');
    render();
}
