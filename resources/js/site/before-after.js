// Before/after comparison: drag anywhere on the stage, or use the keyboard on the role=slider handle.
import { clamp } from './env.js';

export default function initBeforeAfter(root) {
    const stage = root.querySelector('[data-ba-stage]');
    const handle = root.querySelector('[data-ba-handle]');
    if (!stage || !handle) return;

    const template = handle.dataset.valuetext || ':n%';
    let value = 50;

    function set(next) {
        value = clamp(Math.round(next), 0, 100);
        root.style.setProperty('--pos', `${value}%`);
        handle.setAttribute('aria-valuenow', String(value));
        handle.setAttribute('aria-valuetext', template.replace(':n', String(value)));
    }

    function fromPointer(event) {
        const rect = stage.getBoundingClientRect();
        set(((event.clientX - rect.left) / rect.width) * 100);
    }

    let dragging = false;
    stage.addEventListener('pointerdown', (event) => {
        if (event.button !== undefined && event.button !== 0) return;
        const onHandle = Boolean(event.target.closest('[data-ba-handle]'));
        // On touch, only the handle starts a drag so the page can still be scrolled over the image.
        if (event.pointerType !== 'mouse' && !onHandle) return;
        dragging = true;
        stage.setPointerCapture?.(event.pointerId);
        fromPointer(event);
        event.preventDefault();
    });
    stage.addEventListener('pointermove', (event) => dragging && fromPointer(event));
    const stop = () => (dragging = false);
    stage.addEventListener('pointerup', stop);
    stage.addEventListener('pointercancel', stop);

    handle.addEventListener('keydown', (event) => {
        const step = event.shiftKey ? 10 : 2;
        const next = {
            ArrowLeft: value - step,
            ArrowDown: value - step,
            ArrowRight: value + step,
            ArrowUp: value + step,
            PageDown: value - 10,
            PageUp: value + 10,
            Home: 0,
            End: 100,
        }[event.key];
        if (next === undefined) return;
        event.preventDefault();
        set(next);
    });

    root.classList.add('is-live');
    set(50);
}
