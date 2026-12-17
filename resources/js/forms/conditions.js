// show_if / required_if: conditional fields. A hidden field is disabled (so it is NOT submitted) and its value is
// cleared, mirroring the server, which ignores values of fields whose condition does not hold.
import { controlsOf, valueOf } from './util.js';

const parse = (raw) => {
    try {
        return JSON.parse(raw);
    } catch {
        return null;
    }
};

export function initConditions(form, onChange) {
    const wrappers = Array.from(form.querySelectorAll('[data-pg-field]'));
    const byName = new Map(wrappers.map((w) => [w.dataset.pgField, w]));

    const holds = (rule) => {
        const source = rule && byName.get(rule.field);
        if (!source || source.hidden) return false;
        const value = valueOf(source);
        const values = Array.isArray(value) ? value : [value];
        return values.some((v) => (rule.in || []).includes(v));
    };

    const apply = () => {
        let changed = false;

        wrappers.forEach((wrapper) => {
            const showIf = wrapper.dataset.showIf ? parse(wrapper.dataset.showIf) : null;

            if (showIf) {
                const visible = holds(showIf);
                if (wrapper.hidden === visible) {
                    changed = true;
                    wrapper.hidden = !visible;
                    controlsOf(wrapper).forEach((control) => {
                        control.disabled = !visible;
                        if (!visible) {
                            if (control.type === 'checkbox' || control.type === 'radio') control.checked = false;
                            else control.value = '';
                            control.removeAttribute('aria-invalid');
                        }
                    });
                    if (!visible) {
                        wrapper.classList.remove('pg-field--invalid');
                        const error = wrapper.querySelector('[data-pg-error]');
                        if (error) error.textContent = '';
                    }
                }
            }

            const requiredIf = wrapper.dataset.requiredIf ? parse(wrapper.dataset.requiredIf) : null;

            if (requiredIf) {
                const required = holds(requiredIf);
                wrapper.toggleAttribute('data-required-now', required);
                controlsOf(wrapper).forEach((control) => {
                    if (required) control.setAttribute('aria-required', 'true');
                    else control.removeAttribute('aria-required');
                });
            }
        });

        // A change may cascade (a field depending on a field that just got hidden).
        if (changed) apply();
    };

    form.addEventListener('change', () => {
        apply();
        onChange?.();
    });
    apply();

    return { apply, isRequired: (wrapper) => wrapper.hasAttribute('data-required') || wrapper.hasAttribute('data-required-now') };
}
