// Public forms – progressive enhancement of the schema-driven Blade partial (forms.partials.form).
// Everything works without this file (stacked steps, native file inputs, full server validation).
import { initConditions } from '../forms/conditions.js';
import { clearDrafts, initDraft } from '../forms/draft.js';
import { initOcr } from '../forms/ocr.js';
import { initPlateCheck } from '../forms/plate-check.js';
import { initUploads } from '../forms/uploader.js';
import { createValidator } from '../forms/validation.js';
import { initWizard } from '../forms/wizard.js';

function enhance(form) {
    let config;
    try {
        config = JSON.parse(form.querySelector('[data-pg-form-config]').textContent);
    } catch {
        return; // no config → leave the plain HTML form alone
    }

    form.noValidate = true;
    form.classList.add('is-enhanced');

    let draft = null;
    const conditions = initConditions(form, () => draft?.save?.());
    const validator = createValidator(form, config, conditions);
    const counter = form.querySelector('[data-pg-step-count]');
    if (counter) counter.dataset.template = config.messages.step_count || '';
    const wizard = initWizard(form, validator, {});
    const ocr = initOcr(form, config);

    initUploads(form, config, {
        onChange: (wrapper) => {
            if ((wrapper.classList.contains('pg-field--invalid') || !form.querySelector('[data-pg-summary]').hidden) && !wrapper.pgUpload.pending() && wrapper.pgUpload.count() > 0) validator.validate(wrapper);
        },
        onFile: (wrapper, file) => ocr?.recognise(file),
    });

    draft = initDraft(form, config, {
        step: () => wizard.current(),
        onRestore: (step) => {
            conditions.apply();
            // Never jump past a step that is not valid yet.
            let target = 0;
            while (target < step && validator.validateAll(wizard.steps[target]).length === 0) target += 1;
            wizard.steps.forEach((s) => s.querySelectorAll('.pg-field--invalid').forEach((w) => validator.validate(w)));
            form.querySelectorAll('.pg-field--invalid').forEach((w) => {
                w.classList.remove('pg-field--invalid');
                const error = w.querySelector('[data-pg-error]');
                if (error) error.textContent = '';
                w.querySelectorAll('[aria-invalid]').forEach((el) => el.removeAttribute('aria-invalid'));
                w.removeAttribute('aria-invalid');
            });
            wizard.go(target, false);

            const note = document.createElement('p');
            note.className = 'pg-form__draft';
            note.setAttribute('role', 'status');
            note.textContent = config.messages.draft_restored;
            const reset = document.createElement('button');
            reset.type = 'button';
            reset.className = 'pg-btn pg-btn--quiet pg-btn--sm';
            reset.textContent = config.messages.draft_clear;
            reset.addEventListener('click', () => {
                draft.clear();
                window.location.reload();
            });
            note.append(' ', reset);
            form.querySelector('.pg-form__legend')?.before(note);
        },
    });

    initPlateCheck(form, config);

    // Server-side errors: move focus to the summary so screen-reader users hear them first.
    if (form.hasAttribute('data-has-errors')) form.querySelector('[data-pg-summary]')?.focus();

    let sending = false;

    form.addEventListener('submit', (event) => {
        // No-JS "remove file" buttons post elsewhere on purpose.
        if (event.submitter?.hasAttribute('formaction')) return;

        if (sending) {
            event.preventDefault();
            return;
        }

        const invalid = validator.validateAll(form);

        if (invalid.length > 0) {
            event.preventDefault();
            const first = wizard.stepOf(invalid[0].wrapper);
            if (first >= 0 && first !== wizard.current()) wizard.go(first, false);
            validator.showSummary(invalid);
            return;
        }

        sending = true;
        draft.clear();
        const button = form.querySelector('[data-pg-submit]');
        if (button) {
            button.setAttribute('aria-disabled', 'true');
            if (button.dataset.sending) button.textContent = button.dataset.sending;
        }
    });

    // Back/forward cache: allow sending again if the visitor returns to the page.
    window.addEventListener('pageshow', (event) => {
        if (event.persisted) sending = false;
    });
}

function thanks(node) {
    clearDrafts();
    node.querySelector('[data-pg-thanks-title]')?.focus();

    // Conversion signal for the tracking layer: form key + lead type only, never personal data.
    if (node.dataset.pgTrack) {
        let detail = null;
        try {
            detail = JSON.parse(node.dataset.pgTrack);
        } catch {
            /* ignore malformed payload */
        }

        // Contract of the tracking layer: {name, params}. Fired once every script had the chance to subscribe.
        const fire = () => document.dispatchEvent(new CustomEvent('pg:track', { detail, bubbles: true }));
        if (detail && document.readyState === 'complete') fire();
        else if (detail) window.addEventListener('load', fire, { once: true });
    }
}

const boot = () => {
    document.querySelectorAll('form[data-pg-form]').forEach(enhance);
    document.querySelectorAll('[data-pg-thanks]').forEach(thanks);
};

if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot);
else boot();
