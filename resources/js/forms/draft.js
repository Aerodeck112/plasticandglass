// Draft autosave in sessionStorage (NOT localStorage: personal data must not outlive the browser tab).
// Cleared when the form is submitted and on the thank-you page. Files are kept server-side, not here.
import { debounce } from './util.js';

const PREFIX = 'pg-form-draft:';
const SKIP = new Set(['_token', 'draft', '_service', '_form']);

const storage = () => {
    try {
        const probe = `${PREFIX}probe`;
        window.sessionStorage.setItem(probe, '1');
        window.sessionStorage.removeItem(probe);
        return window.sessionStorage;
    } catch {
        return null;
    }
};

export function clearDrafts() {
    const store = storage();
    if (!store) return;
    Object.keys(store)
        .filter((key) => key.startsWith(PREFIX))
        .forEach((key) => store.removeItem(key));
}

export function initDraft(form, config, { step, onRestore } = {}) {
    const store = storage();
    if (!store) return { clear() {} };

    const key = PREFIX + config.key;
    const controls = () =>
        Array.from(form.elements).filter(
            (el) => el.name && !SKIP.has(el.name) && !el.name.startsWith('_pg') && !['hidden', 'file', 'submit', 'button', 'password'].includes(el.type) && !el.closest('.pg-form__hp'),
        );

    const save = () => {
        const values = {};
        controls().forEach((el) => {
            if (el.type === 'checkbox') {
                // Consent boxes are never restored: consent must be given again, explicitly.
                if (el.closest('[data-type="consent"], [data-type="marketing"]')) return;
                (values[el.name] ||= []).push(...(el.checked ? [el.value] : []));
            } else if (el.type === 'radio') {
                if (el.checked) values[el.name] = el.value;
            } else if (el.value !== '') {
                values[el.name] = el.value;
            }
        });

        try {
            store.setItem(key, JSON.stringify({ values, step: step?.() ?? 0, at: Date.now() }));
        } catch {
            /* quota: autosave is best effort */
        }
    };

    const restore = () => {
        // After a server round-trip the server-rendered values are the truth.
        if (form.hasAttribute('data-has-errors')) return false;

        let saved;
        try {
            saved = JSON.parse(store.getItem(key) || 'null');
        } catch {
            saved = null;
        }
        if (!saved || typeof saved.values !== 'object' || Date.now() - (saved.at || 0) > 24 * 3600 * 1000) return false;

        let restored = false;
        controls().forEach((el) => {
            const value = saved.values[el.name];
            if (value === undefined) return;
            if (el.type === 'checkbox') {
                const checked = Array.isArray(value) && value.includes(el.value);
                if (checked !== el.checked) restored = true;
                el.checked = checked;
            } else if (el.type === 'radio') {
                if (el.value === value && !el.checked) restored = true;
                el.checked = el.value === value;
            } else if (typeof value === 'string' && el.value === '') {
                el.value = value;
                restored = true;
            }
        });

        if (restored) onRestore?.(Number(saved.step) || 0);
        return restored;
    };

    const clear = () => store.removeItem(key);

    const restored = restore();
    const lazy = debounce(save, 400);
    form.addEventListener('input', lazy);
    form.addEventListener('change', lazy);

    return { clear, save, restored };
}
