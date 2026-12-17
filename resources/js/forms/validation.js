// Accessible client-side validation. Mirrors App\Services\Forms\FormValidator (the server remains the authority).
import { controlsOf, fill, labelOf, valueOf } from './util.js';

const EMAIL = /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/;

export const normalizePlate = (value) => String(value).toUpperCase().replace(/[^A-Z0-9]/g, '');
export const normalizeVin = (value) => String(value).toUpperCase().replace(/[^A-Z0-9]/g, '');

const validPhone = (value) => {
    let digits = String(value).replace(/[^\d+]/g, '');
    if (digits.startsWith('+')) digits = `00${digits.slice(1)}`;
    digits = digits.replace(/\+/g, '');
    if (digits.startsWith('0040')) digits = `0${digits.slice(4)}`;
    else if (digits.startsWith('00')) return digits.length >= 10 && digits.length <= 17;
    else if (digits.startsWith('40') && digits.length === 11) digits = `0${digits.slice(2)}`;
    return /^0[2-9]\d{8}$/.test(digits);
};

const validPlate = (value) => {
    const plate = normalizePlate(value);
    return plate.length >= 4 && plate.length <= 10 && /\d/.test(plate);
};

const iso = (date) => `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`;
const human = (value) => value.split('-').reverse().join('.');

export function createValidator(form, config, conditions) {
    const messages = config.validation || {};

    const summary = form.querySelector('[data-pg-summary]');
    const list = summary?.querySelector('[data-pg-summary-list]');

    const check = (wrapper) => {
        if (wrapper.hidden || wrapper.closest('[hidden]:not([data-pg-step])')) return null;

        const type = wrapper.dataset.type;
        const label = labelOf(wrapper);
        const required = conditions.isRequired(wrapper);
        const control = controlsOf(wrapper)[0];

        if (type === 'file') {
            const state = wrapper.pgUpload;
            if (!state) return null;
            const count = state.count();
            const min = Number(wrapper.dataset.min || 0);
            if (state.pending()) return config.messages.uploads_pending;
            if (min > 0 && count === 0) return config.messages.required_file;
            if (count < min) return fill(config.messages.min_files, { min });
            return null;
        }

        const value = valueOf(wrapper);
        const empty = Array.isArray(value) ? value.length === 0 : value === '';

        if (empty) {
            if (!required) return null;
            if (wrapper.dataset.requiredMessage) return wrapper.dataset.requiredMessage;
            if (type === 'consent') return messages.accepted;
            if (['chips', 'radio', 'select'].includes(type)) return fill(messages.choose, { attribute: label });
            return fill(messages.required, { attribute: label });
        }

        if (Array.isArray(value)) return null;

        const max = Number(control?.getAttribute('maxlength') || 0);
        if (max && value.length > max) return fill(messages.max, { attribute: label, max });
        if (type === 'email' && !EMAIL.test(value)) return messages.email;

        switch (wrapper.dataset.format) {
            case 'phone':
                return validPhone(value) ? null : messages.phone;
            case 'plate':
                return validPlate(value) ? null : messages.plate;
            case 'vin':
                return /^[A-HJ-NPR-Z0-9]{17}$/.test(normalizeVin(value)) ? null : messages.vin;
            case 'cui':
                return /^(RO)?\s*\d{2,10}$/i.test(value.replace(/\s+/g, '')) ? null : messages.cui;
            case 'year': {
                const min = Number(control.dataset.min);
                const maxYear = Number(control.dataset.max);
                const year = Number(value);
                return /^\d{4}$/.test(value) && year >= min && year <= maxYear ? null : fill(messages.year, { min, max: maxYear });
            }
            case 'future_workday': {
                if (!/^\d{4}-\d{2}-\d{2}$/.test(value)) return messages.date;
                if ((control.min && value < control.min) || (control.max && value > control.max)) {
                    return fill(messages.date_range, { min: human(control.min), max: human(control.max) });
                }
                const closed = (control.dataset.closedWeekdays || '').split(',').filter(Boolean).map(Number);
                const [y, m, d] = value.split('-').map(Number);
                return closed.includes(new Date(y, m - 1, d).getDay()) ? messages.workday : null;
            }
            case 'past_date':
                if (!/^\d{4}-\d{2}-\d{2}$/.test(value)) return messages.date;
                return value > iso(new Date()) ? messages.past_date : null;
            default:
                return type === 'date' && !/^\d{4}-\d{2}-\d{2}$/.test(value) ? messages.date : null;
        }
    };

    const show = (wrapper, message) => {
        const error = wrapper.querySelector('[data-pg-error]');
        wrapper.classList.toggle('pg-field--invalid', Boolean(message));
        if (error) error.textContent = message || '';
        const targets = ['chips', 'radio'].includes(wrapper.dataset.type) ? [wrapper] : controlsOf(wrapper).slice(0, 1);
        targets.forEach((el) => {
            if (message) el.setAttribute('aria-invalid', 'true');
            else el.removeAttribute('aria-invalid');
        });
    };

    const validate = (wrapper) => {
        const message = check(wrapper);
        show(wrapper, message);

        // Keep the error summary honest: a corrected field leaves the list; an empty list hides the summary.
        if (!message && summary && !summary.hidden) {
            list.querySelectorAll('li').forEach((item) => {
                if (item.dataset.field === wrapper.dataset.pgField) item.remove();
            });
            if (list.children.length === 0) summary.hidden = true;
        }

        return message;
    };

    /** Validates the wrappers inside `scope`; returns [{wrapper, message}] for the invalid ones. */
    const validateAll = (scope) =>
        Array.from(scope.querySelectorAll('[data-pg-field]'))
            .map((wrapper) => ({ wrapper, message: validate(wrapper) }))
            .filter((result) => result.message);

    const focusTarget = (wrapper) =>
        ['chips', 'radio'].includes(wrapper.dataset.type)
            ? wrapper.querySelector('input')
            : wrapper.querySelector('[data-pg-upload-pick]:not([hidden])') || controlsOf(wrapper)[0];

    const showSummary = (invalid, { focus = true } = {}) => {
        if (!summary || !list) return;
        list.textContent = '';

        if (invalid.length === 0) {
            summary.hidden = true;
            return;
        }

        invalid.forEach(({ wrapper, message }) => {
            const item = document.createElement('li');
            item.dataset.field = wrapper.dataset.pgField;
            const link = document.createElement('a');
            link.href = `#${focusTarget(wrapper)?.id || wrapper.id || ''}`;
            link.textContent = message;
            link.addEventListener('click', (event) => {
                event.preventDefault();
                form.dispatchEvent(new CustomEvent('pg:goto-field', { detail: { wrapper } }));
                focusTarget(wrapper)?.focus();
            });
            item.append(link);
            list.append(item);
        });

        summary.hidden = false;
        if (focus) summary.focus();
    };

    // Real-time: validate on blur, re-validate while typing once a field is marked invalid.
    form.addEventListener('focusout', (event) => {
        const wrapper = event.target.closest?.('[data-pg-field]');
        if (!wrapper || wrapper.dataset.type === 'file') return;
        // Leaving a group for another control of the same group is not "leaving the field".
        if (event.relatedTarget && wrapper.contains(event.relatedTarget)) return;
        const value = valueOf(wrapper);
        if ((Array.isArray(value) ? value.length : value !== '') || wrapper.classList.contains('pg-field--invalid')) validate(wrapper);
    });

    const revalidate = (event) => {
        const wrapper = event.target.closest?.('[data-pg-field]');
        if (wrapper && wrapper.classList.contains('pg-field--invalid')) validate(wrapper);
    };
    form.addEventListener('input', revalidate);
    form.addEventListener('change', revalidate);

    // Friendly formatting for plate / VIN on blur.
    form.addEventListener('change', (event) => {
        const input = event.target;
        if (input.matches?.('[data-pg-plate], [data-pg-vin]')) input.value = input.value.toUpperCase().trim();
    });

    return { validate, validateAll, showSummary, focusTarget };
}
