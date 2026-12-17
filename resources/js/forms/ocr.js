// In-browser OCR for the registration document (beta). Self-hosted tesseract.js: the library chunk, the worker,
// the WebAssembly core and the language data are loaded from this site only, and only after a photo was chosen.
// It never blocks the form: every failure ends in a status message and manual entry.
import { fill } from './util.js';

const VIN = /^[A-HJ-NPR-Z0-9]{17}$/;
const PLATE = /^[A-Z]{1,2}[0-9]{2,3}[A-Z]{3}$/;

/** Same extraction rules as the legacy form: first 17-char VIN token; first 1–3 consecutive words forming a plate. */
export function extract(text) {
    const words = String(text || '')
        .toUpperCase()
        .split(/[^A-Z0-9]+/)
        .filter(Boolean);

    // A VIN never contains I, O or Q, so those OCR look-alikes in a 17-character token can only be 1 / 0.
    // (Intentional improvement over the legacy rule, which simply discarded such tokens.)
    const vin =
        words
            .filter((word) => word.length === 17)
            .map((word) => word.replace(/[OQ]/g, '0').replace(/I/g, '1'))
            .find((word) => VIN.test(word) && /\d/.test(word)) || null;
    let plate = null;

    for (let i = 0; i < words.length && !plate; i += 1) {
        for (let take = 1; take <= 3 && i + take <= words.length; take += 1) {
            const candidate = words.slice(i, i + take).join('');
            if (candidate.length >= 5 && candidate.length <= 10 && PLATE.test(candidate)) {
                plate = candidate;
                break;
            }
        }
    }

    return { vin, plate };
}

/** Low-memory devices, data-saver mode or missing WebAssembly: skip OCR instead of freezing the phone. */
export function deviceConstrained() {
    const connection = navigator.connection || {};
    return (
        typeof WebAssembly !== 'object' ||
        typeof Worker !== 'function' ||
        connection.saveData === true ||
        /(^|-)2g$/.test(connection.effectiveType || '') ||
        (typeof navigator.deviceMemory === 'number' && navigator.deviceMemory < 2) ||
        (typeof navigator.hardwareConcurrency === 'number' && navigator.hardwareConcurrency < 2)
    );
}

export function initOcr(form, config) {
    const box = form.querySelector('[data-pg-ocr]');
    if (!box || !config.ocr) return null;

    const status = box.querySelector('[data-pg-ocr-status]');
    const messages = config.ocr.messages;
    const base = config.ocr.base.replace(/\/$/, '');
    const plateInput = form.querySelector('[data-pg-plate]');
    const vinInput = form.querySelector('[data-pg-vin]');
    let run = 0;
    let worker = null;

    box.hidden = false;
    const say = (text, state) => {
        status.textContent = text;
        box.dataset.state = state;
    };
    box.dataset.state = 'waiting';

    const hint = (input) => {
        const wrapper = input.closest('[data-pg-field]');
        if (!wrapper || wrapper.querySelector('[data-pg-ocr-hint]')) return;
        const note = document.createElement('p');
        note.className = 'pg-hint';
        note.setAttribute('data-pg-ocr-hint', '');
        note.textContent = messages.check_hint;
        wrapper.classList.add('is-autofilled');
        wrapper.querySelector('[data-pg-error]').before(note);
        input.addEventListener(
            'input',
            () => {
                note.remove();
                wrapper.classList.remove('is-autofilled');
            },
            { once: true },
        );
    };

    const recognise = async (file) => {
        const current = (run += 1);

        if (!file) {
            say(messages.waiting, 'waiting');
            return;
        }

        if (file.type === 'application/pdf' || /\.pdf$/i.test(file.name)) {
            say(messages.pdf, 'pdf');
            return;
        }

        if (deviceConstrained()) {
            say(messages.unavailable, 'unavailable');
            return;
        }

        say(messages.analysing, 'running');

        let text;
        try {
            if (!worker) {
                const library = await import('tesseract.js/dist/tesseract.esm.min.js');
                const createWorker = library.createWorker || library.default?.createWorker;
                worker = await createWorker('eng', 1, {
                    workerPath: `${base}/worker.min.js`,
                    corePath: base,
                    langPath: `${base}/lang`,
                    workerBlobURL: false,
                    gzip: true,
                    logger: (event) => {
                        if (event.status === 'recognizing text' && box.dataset.state === 'running') {
                            status.textContent = fill(messages.progress, { percent: Math.round((event.progress || 0) * 100) });
                        }
                    },
                });
            }
        } catch (error) {
            console.warn('[pg-forms] OCR unavailable:', error?.message || error);
            worker = null;
            if (current === run) say(messages.unavailable, 'unavailable');
            return;
        }

        try {
            const result = await worker.recognize(file);
            text = result?.data?.text || '';
        } catch {
            if (current === run) say(messages.failed, 'failed');
            return;
        }

        if (current !== run) return; // a newer document replaced this one

        const found = extract(text);
        let filled = false;

        // Only empty fields are filled – typed data is never overwritten.
        if (found.plate && plateInput && plateInput.value.trim() === '') {
            plateInput.value = found.plate;
            plateInput.dispatchEvent(new Event('input', { bubbles: true }));
            plateInput.dispatchEvent(new Event('change', { bubbles: true }));
            hint(plateInput);
            filled = true;
        }
        if (found.vin && vinInput && vinInput.value.trim() === '') {
            vinInput.value = found.vin;
            vinInput.dispatchEvent(new Event('input', { bubbles: true }));
            hint(vinInput);
            filled = true;
        }

        say(found.plate || found.vin ? messages.done : messages.not_found, filled || found.plate || found.vin ? 'done' : 'not-found');
    };

    window.addEventListener('pagehide', () => worker?.terminate?.());

    return { recognise };
}
