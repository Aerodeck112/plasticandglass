// Client portal: compress photos in the browser before the (plain, no-AJAX) upload form is sent.
import { compressImage } from '../forms/compress.js';

document.querySelectorAll('[data-portal-upload]').forEach((form) => {
    const input = form.querySelector('input[type="file"]');
    const status = form.querySelector('[data-portal-upload-status]');
    if (!input || typeof DataTransfer !== 'function') return;

    input.addEventListener('change', async () => {
        const files = Array.from(input.files || []);
        if (!files.some((file) => file.type.startsWith('image/'))) return;

        const button = form.querySelector('button[type="submit"]');
        if (button) button.disabled = true;
        if (status) status.textContent = status.dataset.busy || '';

        try {
            const transfer = new DataTransfer();
            for (const file of files) {
                transfer.items.add(await compressImage(file, { maxEdge: 2000, quality: 0.8 }));
            }
            input.files = transfer.files;
        } catch {
            /* keep the original files */
        } finally {
            if (button) button.disabled = false;
            if (status) status.textContent = '';
        }
    });
});
