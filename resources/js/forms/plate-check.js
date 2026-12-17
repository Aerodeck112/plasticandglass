// Early, throttled duplicate-plate check for the quote form. The endpoint answers only yes / no.
import { csrf } from './util.js';
import { normalizePlate } from './validation.js';

export function initPlateCheck(form, config) {
    const input = form.querySelector('[data-pg-plate]');
    const template = form.querySelector('[data-pg-duplicate-template]');
    if (!config.plateCheckUrl || !input || !template) return;

    let last = '';

    const check = async () => {
        const plate = normalizePlate(input.value);
        if (plate === last) return;
        last = plate;
        form.querySelector('[data-pg-duplicate-notice][data-live]')?.remove();
        if (plate.length < 5 || !/\d/.test(plate)) return;

        try {
            const body = new FormData();
            body.append('_token', csrf(form));
            body.append('plate', plate);
            const response = await fetch(config.plateCheckUrl, { method: 'POST', body, headers: { Accept: 'application/json' }, credentials: 'same-origin' });
            if (!response.ok) return; // throttled or offline: the server checks again at submit
            const data = await response.json();
            if (data.duplicate !== true || normalizePlate(input.value) !== plate) return;

            const notice = template.content.firstElementChild.cloneNode(true);
            notice.setAttribute('data-live', '');
            input.closest('[data-pg-field]').after(notice);
            notice.classList.add('pg-form__full');
        } catch {
            /* silent: not essential */
        }
    };

    input.addEventListener('change', check);
    if (input.value.trim() !== '') check();
}
