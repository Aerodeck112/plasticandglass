// Scan-tool demo. The server-rendered markup already shows the finished state (static fallback);
// this replays it as a sequence. All values are fictional and labelled as such in the markup.
import { calm } from './env.js';

export default function initDiagnostic(root) {
    const start = root.querySelector('[data-scan-start]');
    const status = root.querySelector('[data-scan-status]');
    const modules = Array.from(root.querySelectorAll('[data-scan-module]'));
    const codes = root.querySelector('[data-scan-codes]');
    const bar = root.querySelector('[data-scan-progress]');
    const trace = root.querySelector('[data-scan-trace]');
    const dials = Array.from(root.querySelectorAll('[data-dial]')).map((el) => ({
        min: Number(el.dataset.min),
        max: Number(el.dataset.max),
        base: Number(el.dataset.value),
        arc: el.querySelector('[data-dial-arc]'),
        out: el.querySelector('[data-dial-value]'),
        decimals: String(el.dataset.value).includes('.') ? 1 : 0,
    }));
    if (!start || !modules.length) return;

    const doneText = status ? status.textContent : '';
    const still = calm();
    let timers = [];
    let raf = 0;
    let busy = false;

    const setState = (el, name) => {
        const state = el.querySelector('[data-scan-state]');
        el.classList.remove('is-ok', 'is-fault', 'is-run');
        if (name === 'run') el.classList.add('is-run');
        if (name === 'ok') el.classList.add('is-ok');
        if (name === 'fault') el.classList.add('is-fault');
        state.textContent = { wait: state.dataset.wait, run: state.dataset.run, ok: state.dataset.ok, fault: state.dataset.faultText }[name];
    };

    const setDial = (dial, value) => {
        const frac = Math.min(1, Math.max(0, (value - dial.min) / (dial.max - dial.min)));
        dial.arc.setAttribute('stroke-dasharray', `${(frac * 100).toFixed(1)} 100`);
        dial.out.textContent = value.toFixed(dial.decimals).replace('.', ',');
    };

    function liveLoop() {
        const t0 = performance.now();
        const points = Array.from({ length: 16 }, (_, i) => 30 + Math.sin(i) * 3);
        let lastShift = 0;
        const tick = (now) => {
            const t = (now - t0) / 1000;
            dials.forEach((dial, i) => {
                const span = (dial.max - dial.min) * (i === 0 ? 0.012 : 0.01);
                setDial(dial, dial.base + Math.sin(t * (2.1 + i)) * span + Math.sin(t * 5.3 + i) * span * 0.4);
            });
            if (trace && now - lastShift > 90) {
                lastShift = now;
                points.shift();
                points.push(30 + Math.sin(t * 6) * 9 + Math.sin(t * 17) * 4);
                trace.setAttribute('points', points.map((y, i) => `${i * 20},${y.toFixed(1)}`).join(' '));
            }
            raf = requestAnimationFrame(tick);
        };
        raf = requestAnimationFrame(tick);
    }

    function finish() {
        cancelAnimationFrame(raf);
        dials.forEach((dial) => setDial(dial, dial.base));
        if (codes) codes.hidden = false;
        if (status) status.textContent = doneText;
        if (bar) bar.style.transform = 'scaleX(1)';
        start.disabled = false;
        busy = false;
    }

    function run() {
        if (busy) return;
        busy = true;
        start.disabled = true;
        timers.forEach(clearTimeout);
        timers = [];
        modules.forEach((el) => setState(el, 'wait'));
        if (codes) codes.hidden = true;
        if (status) status.textContent = statusRun;
        if (bar) bar.style.transform = 'scaleX(0)';
        if (!still) liveLoop();

        const stepMs = still ? 260 : 620;
        modules.forEach((el, i) => {
            timers.push(setTimeout(() => setState(el, 'run'), i * stepMs));
            timers.push(
                setTimeout(
                    () => {
                        setState(el, el.dataset.fault === '1' ? 'fault' : 'ok');
                        if (bar) bar.style.transform = `scaleX(${(i + 1) / modules.length})`;
                    },
                    (i + 1) * stepMs - 40,
                ),
            );
        });
        timers.push(setTimeout(finish, modules.length * stepMs + 200));
    }

    const statusRun = start.dataset.statusRun || '…';

    start.hidden = false;
    start.addEventListener('click', run);
    root.classList.add('is-live');

    // Play once when the demo scrolls into view (not with reduced motion / low-end devices).
    if (!still && 'IntersectionObserver' in window) {
        const once = new IntersectionObserver(
            (entries) => {
                if (entries.some((entry) => entry.isIntersecting)) {
                    once.disconnect();
                    run();
                }
            },
            { threshold: 0.45 },
        );
        once.observe(root);
    }
}
