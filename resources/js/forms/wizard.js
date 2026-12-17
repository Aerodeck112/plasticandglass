// Multi-step navigation with progress. Without JS every step is simply stacked.
import { fill } from './util.js';

export function initWizard(form, validator, { onStep } = {}) {
    const steps = Array.from(form.querySelectorAll('[data-pg-step]'));
    const progress = form.querySelector('[data-pg-progress]');
    const counter = form.querySelector('[data-pg-step-count]');
    const multi = steps.length > 1;
    let current = 0;

    const render = (focus) => {
        steps.forEach((step, index) => {
            step.hidden = multi && index !== current;
        });

        if (progress) {
            progress.querySelectorAll('[data-pg-progress-item]').forEach((item, index) => {
                item.classList.toggle('is-done', index < current);
                if (index === current) item.setAttribute('aria-current', 'step');
                else item.removeAttribute('aria-current');
            });
        }

        if (counter) {
            const title = steps[current].querySelector('.pg-form__step-title')?.childNodes;
            const name = title ? Array.from(title).filter((n) => n.nodeType === 3).map((n) => n.textContent.trim()).join(' ').trim() : '';
            counter.textContent = fill(counter.dataset.template || 'Pasul :current din :total: :title', { current: current + 1, total: steps.length, title: name });
        }

        if (focus) {
            const heading = steps[current].querySelector('.pg-form__step-title');
            heading?.focus({ preventScroll: true });
            const card = form.closest('.pg-form-card') || form;
            if (card.getBoundingClientRect().top < 0) card.scrollIntoView({ block: 'start' });
        }

        onStep?.(current);
    };

    const go = (index, focus = true) => {
        current = Math.max(0, Math.min(steps.length - 1, index));
        render(focus);
    };

    const stepOf = (wrapper) => steps.indexOf(wrapper.closest('[data-pg-step]'));

    if (multi) {
        if (progress) progress.hidden = false;
        if (counter) counter.hidden = false;
        form.querySelectorAll('[data-pg-prev], [data-pg-next]').forEach((button) => {
            button.hidden = false;
        });

        form.addEventListener('click', (event) => {
            if (event.target.closest('[data-pg-prev]')) {
                go(current - 1);
                return;
            }

            if (event.target.closest('[data-pg-next]')) {
                const invalid = validator.validateAll(steps[current]);
                validator.showSummary(invalid);
                if (invalid.length === 0) go(current + 1);
            }
        });

        // Enter in a text input of an intermediate step moves on instead of submitting a half-filled form.
        form.addEventListener('keydown', (event) => {
            if (event.key !== 'Enter' || current === steps.length - 1) return;
            if (event.target.matches('input:not([type=checkbox]):not([type=radio]):not([type=file]), select')) {
                event.preventDefault();
                steps[current].querySelector('[data-pg-next]')?.click();
            }
        });
    }

    form.addEventListener('pg:goto-field', (event) => {
        const index = stepOf(event.detail.wrapper);
        if (index >= 0 && index !== current) go(index, false);
    });

    const start = Number(form.dataset.startStep || 0);
    current = Number.isFinite(start) ? Math.max(0, Math.min(steps.length - 1, start)) : 0;
    render(false);

    return { go, stepOf, steps, current: () => current };
}
