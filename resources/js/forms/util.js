// Small shared helpers for the public forms (no dependencies).

export const csrf = (form) => form.querySelector('input[name="_token"]')?.value || '';

export const fill = (template, vars = {}) =>
    String(template ?? '').replace(/:([a-z_]+)/g, (match, key) => (key in vars ? vars[key] : match));

export const labelOf = (wrapper) => {
    const node = wrapper.querySelector('legend, label.pg-label, .pg-check > span');
    if (!node) return wrapper.dataset.pgField || '';
    const clone = node.cloneNode(true);
    clone.querySelectorAll('.pg-label__req, .pg-hint').forEach((el) => el.remove());
    return clone.textContent.replace(/\s+/g, ' ').replace(/\s*\(opțional\)\s*$/i, '').trim();
};

export const controlsOf = (wrapper) =>
    Array.from(wrapper.querySelectorAll('input, select, textarea')).filter((el) => el.type !== 'hidden');

/** Current value of a field wrapper: string, or array for checkbox groups. */
export const valueOf = (wrapper) => {
    const controls = controlsOf(wrapper);
    const type = wrapper.dataset.type;
    if (type === 'chips') return controls.filter((c) => c.checked).map((c) => c.value);
    if (type === 'radio') return controls.find((c) => c.checked)?.value ?? '';
    if (type === 'consent' || type === 'marketing') return controls[0]?.checked ? '1' : '';
    return (controls[0]?.value ?? '').trim();
};

export const debounce = (fn, wait) => {
    let timer;
    return (...args) => {
        clearTimeout(timer);
        timer = setTimeout(() => fn(...args), wait);
    };
};

export const formatSize = (bytes) => `${(bytes / 1048576).toFixed(1).replace('.', ',')} MB`;
