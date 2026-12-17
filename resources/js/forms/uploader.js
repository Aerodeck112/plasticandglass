// Async uploads: drag & drop, camera capture, previews, remove / reorder, progress and retry.
// Files go one by one to the temporary endpoint (session-bound bucket); the form itself then carries no files.
import { compressImage } from './compress.js';
import { csrf, fill, formatSize } from './util.js';

export function initUploads(form, config, { onChange, onFile } = {}) {
    if (!config.uploadUrl) return;

    const draft = () => form.querySelector('input[name="draft"]')?.value || '';
    const m = config.messages;

    form.querySelectorAll('[data-pg-upload]').forEach((wrapper) => {
        const field = wrapper.dataset.pgField;
        const max = Number(wrapper.dataset.max || 1);
        const sizeLimit = Number(wrapper.dataset.size || 10) * 1048576;
        const accept = (wrapper.dataset.accept || 'image,pdf').split(',');
        const input = wrapper.querySelector('[data-pg-upload-input]');
        const list = wrapper.querySelector('[data-pg-upload-list]');
        const zone = wrapper.querySelector('[data-pg-dropzone]');
        const counter = wrapper.querySelector('[data-pg-upload-count]');
        const error = wrapper.querySelector('[data-pg-error]');
        const validation = config.uploadMessages || {};
        let camera = null;

        // The server keeps the files: the native input must not block or duplicate them.
        input.required = false;
        input.removeAttribute('name');
        wrapper.querySelector('[data-pg-dropzone-text]').hidden = false;
        wrapper.querySelector('[data-pg-upload-buttons]').hidden = false;
        wrapper.querySelector('[data-pg-upload-saved]').hidden = false;

        const items = () => Array.from(list.children);
        const done = () => items().filter((item) => item.classList.contains('is-done'));
        const busy = () => items().filter((item) => item.classList.contains('is-busy'));

        const setError = (message) => {
            error.textContent = message || '';
            wrapper.classList.toggle('pg-field--invalid', Boolean(message));
        };

        const refresh = () => {
            list.hidden = items().length === 0;
            counter.hidden = false;
            counter.textContent = fill(m.file_count, { count: done().length, max });
            items().forEach((item, index) => {
                const up = item.querySelector('[data-up]');
                const down = item.querySelector('[data-down]');
                if (up) up.disabled = index === 0;
                if (down) down.disabled = index === items().length - 1;
            });
            onChange?.(wrapper);
        };

        wrapper.pgUpload = { count: () => done().length, pending: () => busy().length > 0 };

        const saveOrder = () => {
            if (!config.orderUrl) return;
            const body = new FormData();
            body.append('_token', csrf(form));
            body.append('draft', draft());
            body.append('field', field);
            done().forEach((item) => body.append('ids[]', item.dataset.id));
            fetch(config.orderUrl, { method: 'POST', body, headers: { Accept: 'application/json' }, credentials: 'same-origin' }).catch(() => {});
        };

        const button = (label, attrs = {}) => {
            const node = document.createElement('button');
            node.type = 'button';
            node.className = attrs.icon ? 'pg-upload__icon-btn' : 'pg-btn pg-btn--quiet pg-btn--sm';
            node.textContent = attrs.icon || label;
            if (attrs.icon) node.setAttribute('aria-label', label);
            if (attrs.data) node.setAttribute(attrs.data, '');
            return node;
        };

        /** Adds reorder / remove controls to a list item (also for the ones rendered by the server). */
        const decorate = (item) => {
            item.querySelector('[data-pg-upload-remove]')?.remove();
            let actions = item.querySelector('.pg-upload__actions');
            if (!actions) {
                actions = document.createElement('span');
                actions.className = 'pg-upload__actions';
                item.append(actions);
            }
            actions.textContent = '';
            const name = item.querySelector('.pg-upload__name')?.textContent || '';

            if (max > 1) {
                const up = button(`${m.move_up}: ${name}`, { icon: '↑', data: 'data-up' });
                const down = button(`${m.move_down}: ${name}`, { icon: '↓', data: 'data-down' });
                up.addEventListener('click', () => {
                    item.previousElementSibling?.before(item);
                    refresh();
                    saveOrder();
                    up.disabled ? down.focus() : up.focus();
                });
                down.addEventListener('click', () => {
                    item.nextElementSibling?.after(item);
                    refresh();
                    saveOrder();
                    down.disabled ? up.focus() : down.focus();
                });
                actions.append(up, down);
            }

            const remove = button(config.removeLabel || 'Elimină');
            remove.setAttribute('aria-label', `${config.removeLabel || 'Elimină'}: ${name}`);
            remove.setAttribute('data-remove', '');
            remove.addEventListener('click', () => removeItem(item));
            actions.append(remove);
        };

        const removeItem = (item) => {
            item.pgXhr?.abort();
            const id = item.dataset.id;
            const thumb = item.querySelector('img');
            if (thumb?.src.startsWith('blob:')) URL.revokeObjectURL(thumb.src);
            item.remove();
            setError('');
            refresh();
            (wrapper.querySelector('[data-pg-upload-pick]') || input).focus();

            if (id && config.deleteUrl) {
                fetch(config.deleteUrl.replace('__ID__', id), {
                    method: 'DELETE',
                    headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf(form), 'X-Draft-Token': draft() },
                    credentials: 'same-origin',
                }).catch(() => {});
            }

            if (wrapper.hasAttribute('data-ocr-source')) onFile?.(wrapper, null);
        };

        const send = (item, file) => {
            const meta = item.querySelector('.pg-upload__meta');
            const bar = item.querySelector('progress');
            item.classList.remove('is-error');
            item.classList.add('is-busy');
            item.querySelector('[data-retry]')?.remove();
            bar.hidden = false;
            bar.value = 0;
            meta.textContent = m.uploading;

            const body = new FormData();
            body.append('_token', csrf(form));
            body.append('draft', draft());
            body.append('field', field);
            body.append('file', file, file.name);

            const xhr = new XMLHttpRequest();
            item.pgXhr = xhr;
            xhr.open('POST', config.uploadUrl);
            xhr.setRequestHeader('Accept', 'application/json');
            xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
            xhr.upload.addEventListener('progress', (event) => {
                if (event.lengthComputable) bar.value = Math.round((event.loaded / event.total) * 100);
            });

            const fail = (message, retry) => {
                item.classList.remove('is-busy');
                item.classList.add('is-error');
                bar.hidden = true;
                meta.textContent = message;

                if (retry) {
                    const again = button(config.retryLabel || 'Reîncearcă');
                    again.setAttribute('data-retry', '');
                    again.addEventListener('click', () => send(item, file));
                    item.querySelector('.pg-upload__actions').prepend(again);
                }
                refresh();
            };

            xhr.addEventListener('load', () => {
                let payload = null;
                try {
                    payload = JSON.parse(xhr.responseText);
                } catch {
                    /* non-JSON error page */
                }

                if (xhr.status === 201 && payload?.file?.id) {
                    item.dataset.id = payload.file.id;
                    item.classList.remove('is-busy');
                    item.classList.add('is-done');
                    bar.hidden = true;
                    meta.textContent = `${formatSize(payload.file.size)} · ${m.upload_done}`;
                    setError('');
                    refresh();
                    return;
                }

                // 429 / 5xx can be retried; a rejected file (422) cannot.
                fail(payload?.message || m.upload_failed, xhr.status === 429 || xhr.status >= 500 || xhr.status === 0);
            });
            xhr.addEventListener('error', () => fail(m.network, true));
            xhr.addEventListener('abort', () => {});
            xhr.send(body);
        };

        const add = async (file) => {
            const isImage = file.type.startsWith('image/') || /\.(jpe?g|png|webp|heic|heif)$/i.test(file.name);
            const isPdf = file.type === 'application/pdf' || /\.pdf$/i.test(file.name);

            if (!((isImage && accept.includes('image')) || (isPdf && accept.includes('pdf')))) {
                setError(`${file.name}: ${validation.type || m.upload_failed}`);
                return;
            }

            const item = document.createElement('li');
            item.className = 'pg-upload__item is-busy';
            item.dataset.image = isImage ? '1' : '0';

            const thumb = document.createElement('span');
            thumb.className = 'pg-upload__thumb';
            thumb.setAttribute('aria-hidden', 'true');
            thumb.textContent = isImage ? 'IMG' : 'PDF';
            const name = document.createElement('span');
            name.className = 'pg-upload__name';
            name.textContent = file.name;
            const meta = document.createElement('span');
            meta.className = 'pg-upload__meta';
            meta.setAttribute('role', 'status');
            meta.textContent = isImage ? m.compressing : m.uploading;
            const bar = document.createElement('progress');
            bar.className = 'pg-upload__bar';
            bar.max = 100;
            bar.value = 0;
            bar.setAttribute('aria-label', `${m.uploading} ${file.name}`);
            item.append(thumb, name, meta, bar);
            list.append(item);
            decorate(item);
            refresh();

            let ready = file;
            if (isImage) {
                ready = await compressImage(file, config.image || {});
                if (!item.isConnected) return; // removed while compressing

                if (/^image\/(jpeg|png|webp)$/.test(ready.type)) {
                    const image = document.createElement('img');
                    image.alt = '';
                    image.src = URL.createObjectURL(ready);
                    thumb.textContent = '';
                    thumb.append(image);
                }
            }

            if (ready.size > sizeLimit) {
                item.classList.remove('is-busy');
                item.classList.add('is-error');
                bar.hidden = true;
                meta.textContent = fill(validation.too_large || m.upload_failed, { max: wrapper.dataset.size });
                refresh();
                return;
            }

            if (wrapper.hasAttribute('data-ocr-source')) onFile?.(wrapper, ready);
            send(item, ready);
        };

        const addMany = (files) => {
            setError('');
            let room = max - items().filter((item) => !item.classList.contains('is-error')).length;

            // Single-file fields: choosing a new file replaces the previous one.
            if (max === 1 && files.length > 0 && room <= 0) {
                items().forEach((item) => removeItem(item));
                room = 1;
            }

            Array.from(files).forEach((file) => {
                if (room <= 0) {
                    setError(fill(validation.too_many || '', { max }));
                    return;
                }
                room -= 1;
                add(file);
            });
        };

        input.addEventListener('change', () => {
            addMany(input.files);
            input.value = '';
        });

        wrapper.querySelector('[data-pg-upload-pick]')?.addEventListener('click', () => input.click());
        wrapper.querySelector('[data-pg-upload-camera]')?.addEventListener('click', () => {
            if (!camera) {
                camera = document.createElement('input');
                camera.type = 'file';
                camera.accept = 'image/*';
                camera.setAttribute('capture', 'environment');
                camera.hidden = true;
                camera.addEventListener('change', () => {
                    addMany(camera.files);
                    camera.value = '';
                });
                wrapper.append(camera);
            }
            camera.click();
        });

        ['dragenter', 'dragover'].forEach((type) =>
            zone.addEventListener(type, (event) => {
                event.preventDefault();
                zone.classList.add('is-dragover');
            }),
        );
        ['dragleave', 'drop'].forEach((type) =>
            zone.addEventListener(type, (event) => {
                event.preventDefault();
                zone.classList.remove('is-dragover');
            }),
        );
        zone.addEventListener('drop', (event) => addMany(event.dataTransfer?.files || []));

        items().forEach(decorate);
        refresh();
    });
}
