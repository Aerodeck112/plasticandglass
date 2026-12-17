/*
 * Public chat widget (AI team). Self-contained, no dependencies, no third-party requests.
 *
 * Only the launcher exists in the page markup; the panel is built on first interaction and nothing is
 * requested from the server until the visitor sends a message. Every piece of server text is rendered with
 * textContent – never innerHTML – and links are created only from server-approved segments.
 */
(() => {
    const root = document.getElementById('pg-ai-widget');

    if (!root || root.dataset.ready) {
        return;
    }

    root.dataset.ready = '1';

    let config;

    try {
        config = JSON.parse(root.dataset.config || '{}');
    } catch (e) {
        return;
    }

    const t = (key) => (config.i18n && config.i18n[key]) || key;
    const launcher = root.querySelector('.pg-ai__launcher');
    const STORAGE_KEY = 'pg-ai-chat';
    const POLL_MS = 5000;
    const reducedMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    const state = {
        built: false,
        open: false,
        busy: false,
        session: null, // { conversation, token, lastId, status, log: [{role, segments}] }
        caps: null, // capabilities from the server (ai, photo, forms, greeting, max_chars)
        pollTimer: null,
    };

    const ui = {};

    // ---- storage -------------------------------------------------------------------------------------------

    const load = () => {
        try {
            const raw = window.sessionStorage.getItem(STORAGE_KEY);
            const data = raw ? JSON.parse(raw) : null;

            return data && data.conversation && data.token ? data : null;
        } catch (e) {
            return null;
        }
    };

    const save = () => {
        try {
            if (state.session) {
                state.session.log = (state.session.log || []).slice(-60);
                window.sessionStorage.setItem(STORAGE_KEY, JSON.stringify({ ...state.session, caps: state.caps }));
            } else {
                window.sessionStorage.removeItem(STORAGE_KEY);
            }
        } catch (e) {
            /* storage unavailable: the chat still works for this page view */
        }
    };

    // ---- http ----------------------------------------------------------------------------------------------

    const request = async (method, path, body, isForm, retried) => {
        const headers = { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' };

        if (config.csrf) {
            headers['X-CSRF-TOKEN'] = config.csrf;
        }

        if (state.session && state.session.token) {
            headers['X-Chat-Token'] = state.session.token;
        }

        const init = { method, headers, credentials: 'same-origin' };

        if (body && isForm) {
            init.body = body;
        } else if (body) {
            headers['Content-Type'] = 'application/json';
            init.body = JSON.stringify(body);
        }

        const response = await fetch(config.base + path, init);
        let data = {};

        try {
            data = await response.json();
        } catch (e) {
            data = {};
        }

        // Expired CSRF token / challenge (cached page): refresh both once and retry.
        if (response.status === 419 && !retried) {
            await refreshConfig();

            if (body && !isForm && Object.prototype.hasOwnProperty.call(body, 'challenge')) {
                body.challenge = config.challenge;
            }

            return request(method, path, body, isForm, true);
        }

        return { ok: response.ok, status: response.status, data };
    };

    const refreshConfig = async () => {
        try {
            const response = await fetch(config.base + '/config', {
                headers: { Accept: 'application/json' },
                credentials: 'same-origin',
            });
            const data = await response.json();

            if (data.challenge) {
                config.challenge = data.challenge;
            }

            if (data.csrf) {
                config.csrf = data.csrf;
            }
        } catch (e) {
            /* keep the old values */
        }
    };

    // ---- dom helpers ---------------------------------------------------------------------------------------

    const el = (tag, className, text) => {
        const node = document.createElement(tag);

        if (className) {
            node.className = className;
        }

        if (text !== undefined && text !== null) {
            node.textContent = text;
        }

        return node;
    };

    const safeHref = (url) => {
        if (typeof url !== 'string') {
            return null;
        }

        if (/^\/(?!\/)/.test(url)) {
            return url;
        }

        try {
            const parsed = new URL(url, window.location.origin);

            return parsed.protocol === 'https:' || parsed.protocol === 'http:' ? parsed.href : null;
        } catch (e) {
            return null;
        }
    };

    const renderSegments = (target, segments) => {
        (segments || []).forEach((segment) => {
            if (segment.type === 'link') {
                const href = safeHref(segment.url);

                if (href) {
                    const link = el('a', '', segment.label || segment.url);
                    link.href = href;
                    link.rel = 'noopener';
                    target.appendChild(link);

                    return;
                }
            }

            target.appendChild(document.createTextNode(segment.value || segment.label || ''));
        });
    };

    const scrollDown = () => {
        ui.log.scrollTop = ui.log.scrollHeight;
    };

    const addMessage = (role, segments, remember) => {
        const item = el('div', 'pg-ai__msg pg-ai__msg--' + role);

        if (role === 'assistant' || role === 'operator' || role === 'user') {
            const who = { assistant: t('title'), operator: t('operator'), user: '' }[role];

            if (who) {
                item.appendChild(el('span', 'pg-ai__who', who));
            } else {
                item.appendChild(el('span', 'pg-ai__sr', t('you') + ': '));
            }
        }

        renderSegments(item, segments);
        ui.log.insertBefore(item, ui.typing);
        scrollDown();

        if (remember !== false && state.session) {
            state.session.log = state.session.log || [];
            state.session.log.push({ role, segments });
            save();
        }

        return item;
    };

    const say = (role, text, remember) => addMessage(role, [{ type: 'text', value: text }], remember);

    const setBusy = (busy) => {
        state.busy = busy;
        ui.typing.hidden = !busy;
        ui.send.disabled = busy;

        if (busy) {
            scrollDown();
        }
    };

    // ---- actions suggested by the server (allow-listed there; rendered as buttons here) ----------------------

    const clearActions = () => {
        while (ui.actions.firstChild) {
            ui.actions.removeChild(ui.actions.firstChild);
        }
    };

    const renderActions = (action) => {
        clearActions();

        const closed = state.session && state.session.status === 'closed';

        if (closed) {
            const fresh = el('button', 'pg-ai__chip', t('new_conversation'));
            fresh.type = 'button';
            fresh.addEventListener('click', resetConversation);
            ui.actions.appendChild(fresh);

            return;
        }

        if (action && action.type === 'show_form' && safeHref(action.url)) {
            const link = el('a', 'pg-ai__chip', action.label || t('open_form'));
            link.href = safeHref(action.url);
            ui.actions.appendChild(link);
        }

        const leadSaved = state.session && state.session.leadSaved;

        if (!leadSaved) {
            const contact = el('button', 'pg-ai__chip', t('contact_open'));
            contact.type = 'button';
            contact.addEventListener('click', () => toggleContact(true));
            ui.actions.appendChild(contact);
        }

        const status = state.session ? state.session.status : 'open';

        if (status === 'open') {
            const handoff = el('button', 'pg-ai__chip', t('handoff'));
            handoff.type = 'button';
            handoff.addEventListener('click', requestHandoff);
            ui.actions.appendChild(handoff);
        }

        if (state.caps && state.caps.photo && status === 'open') {
            const photo = el('button', 'pg-ai__chip', t('photo'));
            photo.type = 'button';
            photo.title = t('photo_hint');
            photo.addEventListener('click', () => ui.file.click());
            ui.actions.appendChild(photo);
        }

        if (action && action.type === 'collect_contact' && !leadSaved) {
            toggleContact(true);
        }
    };

    // ---- conversation ----------------------------------------------------------------------------------------

    const ensureConversation = async () => {
        if (state.session) {
            return true;
        }

        const result = await request('POST', '/conversatii', { challenge: config.challenge, website: ui.trap.value });

        if (!result.ok) {
            say('system', result.data.message || t('error'), false).classList.add('pg-ai__msg--error');

            return false;
        }

        state.caps = result.data;
        state.session = {
            conversation: result.data.conversation,
            token: result.data.token,
            status: result.data.status,
            lastId: 0,
            log: [],
        };
        save();
        applyCaps();

        return true;
    };

    const handleTurn = (result) => {
        if (!result.ok) {
            say('system', result.data.message || t('error'), false).classList.add('pg-ai__msg--error');

            if (result.status === 404) {
                // Unknown / expired conversation: start over on the next message.
                state.session = null;
                save();
            }

            return;
        }

        applyStatus(result.data.status);

        (result.data.messages || []).forEach((message) => {
            state.session.lastId = Math.max(state.session.lastId || 0, message.id || 0);
            addMessage(message.role, message.segments);
        });

        save();
        renderActions(result.data.action);
    };

    const sendMessage = async () => {
        const text = ui.input.value.trim();

        if (!text || state.busy) {
            return;
        }

        setBusy(true);

        try {
            if (!(await ensureConversation())) {
                return;
            }

            ui.input.value = '';
            say('user', text);
            handleTurn(await request('POST', '/conversatii/' + state.session.conversation + '/mesaje', { text }));
        } catch (e) {
            say('system', t('error'), false).classList.add('pg-ai__msg--error');
        } finally {
            setBusy(false);
            ui.input.focus();
        }
    };

    const sendPhoto = async () => {
        const file = ui.file.files && ui.file.files[0];
        ui.file.value = '';

        if (!file || state.busy) {
            return;
        }

        setBusy(true);

        try {
            if (!(await ensureConversation())) {
                return;
            }

            const form = new FormData();
            form.append('photo', file);

            if (ui.input.value.trim()) {
                form.append('note', ui.input.value.trim().slice(0, 500));
                ui.input.value = '';
            }

            say('user', '📷 ' + file.name);
            handleTurn(await request('POST', '/conversatii/' + state.session.conversation + '/fotografie', form, true));
        } catch (e) {
            say('system', t('error'), false).classList.add('pg-ai__msg--error');
        } finally {
            setBusy(false);
        }
    };

    const requestHandoff = async () => {
        if (state.busy) {
            return;
        }

        setBusy(true);

        try {
            if (!(await ensureConversation())) {
                return;
            }

            const result = await request('POST', '/conversatii/' + state.session.conversation + '/operator');

            if (result.ok) {
                applyStatus(result.data.status);
                say('system', result.data.message);
                renderActions(result.data.action);
            } else {
                say('system', result.data.message || t('error'), false).classList.add('pg-ai__msg--error');
            }
        } catch (e) {
            say('system', t('error'), false).classList.add('pg-ai__msg--error');
        } finally {
            setBusy(false);
        }
    };

    const poll = async () => {
        if (!state.session || !state.open || state.busy) {
            return;
        }

        try {
            const result = await request('GET', '/conversatii/' + state.session.conversation + '/mesaje?after=' + (state.session.lastId || 0));

            if (!result.ok) {
                return;
            }

            const before = state.session.status;

            (result.data.messages || []).forEach((message) => {
                state.session.lastId = Math.max(state.session.lastId || 0, message.id || 0);
                addMessage(message.role, message.segments);
            });

            applyStatus(result.data.status);

            if (before !== result.data.status) {
                if (result.data.status === 'handed_off') {
                    say('system', t('operator_joined'));
                } else if (result.data.status === 'closed') {
                    say('system', t('closed'));
                }

                renderActions(null);
            }

            save();
        } catch (e) {
            /* transient network error: try again on the next tick */
        }
    };

    const applyStatus = (status) => {
        if (!state.session || !status) {
            return;
        }

        state.session.status = status;

        const waiting = status === 'handoff_requested' || status === 'handed_off';

        if (waiting && state.open && !state.pollTimer) {
            state.pollTimer = window.setInterval(poll, POLL_MS);
        } else if ((!waiting || !state.open) && state.pollTimer) {
            window.clearInterval(state.pollTimer);
            state.pollTimer = null;
        }

        const closed = status === 'closed';
        ui.input.disabled = closed;
        ui.send.disabled = closed || state.busy;
    };

    const resetConversation = () => {
        state.session = null;
        save();

        Array.from(ui.log.querySelectorAll('.pg-ai__msg')).forEach((node) => node.remove());
        ui.input.disabled = false;
        ui.send.disabled = false;
        greet();
        renderActions(null);
        ui.input.focus();
    };

    // ---- contact form (explicit, visitor-typed; the only way a lead is created) ------------------------------

    const toggleContact = (show) => {
        ui.contact.hidden = !show;
        ui.composer.hidden = show;
        ui.actions.hidden = show;

        if (show) {
            ui.contactError.textContent = '';
            ui.contactName.focus();
        } else {
            ui.input.focus();
        }
    };

    const submitContact = async (event) => {
        event.preventDefault();

        if (state.busy) {
            return;
        }

        ui.contactError.textContent = '';
        ui.contactSubmit.disabled = true;

        try {
            if (!(await ensureConversation())) {
                toggleContact(false);

                return;
            }

            const result = await request('POST', '/conversatii/' + state.session.conversation + '/contact', {
                name: ui.contactName.value,
                phone: ui.contactPhone.value,
                email: ui.contactEmail.value,
                message: ui.contactMessage.value,
                type: ui.contactType.value,
                consent: ui.contactConsent.checked,
                website: ui.contactTrap.value,
            });

            if (result.ok) {
                state.session.leadSaved = true;
                save();
                toggleContact(false);
                say('system', result.data.message);
                renderActions(null);
            } else {
                ui.contactError.textContent = result.data.message || t('error');
                ui.contactError.focus();
            }
        } catch (e) {
            ui.contactError.textContent = t('error');
        } finally {
            ui.contactSubmit.disabled = false;
        }
    };

    // ---- panel -----------------------------------------------------------------------------------------------

    const field = (labelText, control) => {
        const label = el('label', 'pg-ai__field');
        label.appendChild(el('span', '', labelText));
        label.appendChild(control);

        return label;
    };

    const input = (type, name, autocomplete, maxLength) => {
        const node = document.createElement(type === 'textarea' ? 'textarea' : 'input');

        if (type !== 'textarea') {
            node.type = type;
        } else {
            node.rows = 3;
        }

        node.name = name;
        node.maxLength = maxLength;

        if (autocomplete) {
            node.autocomplete = autocomplete;
        }

        return node;
    };

    const build = () => {
        const panel = el('section', 'pg-ai__panel');
        panel.id = 'pg-ai-panel';
        panel.setAttribute('role', 'dialog');
        panel.setAttribute('aria-modal', 'true');
        panel.setAttribute('aria-labelledby', 'pg-ai-title');
        panel.hidden = true;

        // header
        const header = el('header', 'pg-ai__header');
        const titles = el('div', 'pg-ai__titles');
        const title = el('h2', 'pg-ai__title', t('title'));
        title.id = 'pg-ai-title';
        ui.subtitle = el('p', 'pg-ai__subtitle', t('subtitle_guided'));
        titles.appendChild(title);
        titles.appendChild(ui.subtitle);
        ui.close = el('button', 'pg-ai__close', '×');
        ui.close.type = 'button';
        ui.close.setAttribute('aria-label', t('close'));
        header.appendChild(titles);
        header.appendChild(ui.close);

        // log
        ui.log = el('div', 'pg-ai__log');
        ui.log.setAttribute('role', 'log');
        ui.log.setAttribute('aria-live', 'polite');
        ui.log.setAttribute('aria-relevant', 'additions');
        ui.log.tabIndex = 0;
        ui.log.setAttribute('aria-label', t('title'));
        ui.log.appendChild(el('p', 'pg-ai__notice', t('ai_notice')));

        ui.typing = el('div', 'pg-ai__typing');
        ui.typing.hidden = true;
        ui.typing.appendChild(el('span', '', t('typing')));

        if (!reducedMotion) {
            const dots = el('span', 'pg-ai__typing-dots');
            dots.setAttribute('aria-hidden', 'true');
            dots.appendChild(el('span'));
            dots.appendChild(el('span'));
            dots.appendChild(el('span'));
            ui.typing.appendChild(dots);
        }

        ui.log.appendChild(ui.typing);

        // actions
        ui.actions = el('div', 'pg-ai__actions');

        // composer
        ui.composer = el('form', 'pg-ai__composer');
        ui.composer.noValidate = true;
        ui.input = el('textarea', 'pg-ai__input');
        ui.input.rows = 1;
        ui.input.maxLength = 1000;
        ui.input.placeholder = t('placeholder');
        ui.input.setAttribute('aria-label', t('placeholder'));
        ui.send = el('button', 'pg-ai__btn pg-ai__btn--primary', t('send'));
        ui.send.type = 'submit';
        ui.trap = input('text', 'website', 'off', 100);
        ui.trap.className = 'pg-ai__hp';
        ui.trap.tabIndex = -1;
        ui.trap.setAttribute('aria-hidden', 'true');
        ui.file = document.createElement('input');
        ui.file.type = 'file';
        ui.file.accept = 'image/jpeg,image/png,image/webp';
        ui.file.className = 'pg-ai__hp';
        ui.file.tabIndex = -1;
        ui.file.setAttribute('aria-hidden', 'true');
        ui.composer.appendChild(ui.input);
        ui.composer.appendChild(ui.send);
        ui.composer.appendChild(ui.trap);
        ui.composer.appendChild(ui.file);

        // contact form
        ui.contact = el('form', 'pg-ai__form');
        ui.contact.hidden = true;
        ui.contact.noValidate = true;
        ui.contact.appendChild(el('h3', '', t('contact_title')));
        ui.contactError = el('p', 'pg-ai__form-error');
        ui.contactError.setAttribute('role', 'alert');
        ui.contactError.tabIndex = -1;
        ui.contact.appendChild(ui.contactError);
        ui.contactName = input('text', 'name', 'name', 120);
        ui.contactName.required = true;
        ui.contactPhone = input('tel', 'phone', 'tel', 32);
        ui.contactEmail = input('email', 'email', 'email', 190);
        ui.contactMessage = input('textarea', 'message', '', 2000);
        ui.contactType = document.createElement('select');
        ui.contactType.name = 'type';
        [
            ['contact', t('contact_type_contact')],
            ['quote', t('contact_type_quote')],
        ].forEach(([value, label]) => {
            const option = el('option', '', label);
            option.value = value;
            ui.contactType.appendChild(option);
        });
        ui.contactTrap = input('text', 'website', 'off', 100);
        ui.contactTrap.className = 'pg-ai__hp';
        ui.contactTrap.tabIndex = -1;
        ui.contactTrap.setAttribute('aria-hidden', 'true');
        ui.contact.appendChild(field(t('contact_name'), ui.contactName));
        ui.contact.appendChild(field(t('contact_phone'), ui.contactPhone));
        ui.contact.appendChild(field(t('contact_email'), ui.contactEmail));
        ui.contact.appendChild(field(t('contact_type'), ui.contactType));
        ui.contact.appendChild(field(t('contact_message'), ui.contactMessage));
        ui.contact.appendChild(ui.contactTrap);

        const consent = el('label', 'pg-ai__consent');
        ui.contactConsent = document.createElement('input');
        ui.contactConsent.type = 'checkbox';
        ui.contactConsent.name = 'consent';
        ui.contactConsent.required = true;
        const consentText = el('span', '', t('contact_consent') + ' ');
        const privacy = safeHref(config.privacyUrl);

        if (privacy) {
            const link = el('a', '', t('contact_privacy'));
            link.href = privacy;
            link.target = '_blank';
            link.rel = 'noopener';
            consentText.appendChild(link);
        }

        consent.appendChild(ui.contactConsent);
        consent.appendChild(consentText);
        ui.contact.appendChild(consent);

        const buttons = el('div', 'pg-ai__form-buttons');
        ui.contactSubmit = el('button', 'pg-ai__btn pg-ai__btn--primary', t('contact_submit'));
        ui.contactSubmit.type = 'submit';
        const cancel = el('button', 'pg-ai__btn', t('contact_cancel'));
        cancel.type = 'button';
        cancel.addEventListener('click', () => toggleContact(false));
        buttons.appendChild(ui.contactSubmit);
        buttons.appendChild(cancel);
        ui.contact.appendChild(buttons);

        panel.appendChild(header);
        panel.appendChild(ui.log);
        panel.appendChild(ui.actions);
        panel.appendChild(ui.composer);
        panel.appendChild(ui.contact);
        root.appendChild(panel);
        ui.panel = panel;

        // events
        ui.close.addEventListener('click', close);
        ui.composer.addEventListener('submit', (event) => {
            event.preventDefault();
            sendMessage();
        });
        ui.input.addEventListener('keydown', (event) => {
            if (event.key === 'Enter' && !event.shiftKey && !event.isComposing) {
                event.preventDefault();
                sendMessage();
            }
        });
        ui.file.addEventListener('change', sendPhoto);
        ui.contact.addEventListener('submit', submitContact);
        panel.addEventListener('keydown', onKeydown);

        state.built = true;

        // restore a conversation started on a previous page of this tab
        const stored = load();

        if (stored) {
            state.caps = stored.caps || null;
            state.session = stored;
            delete state.session.caps;
            (stored.log || []).forEach((entry) => addMessage(entry.role, entry.segments, false));
            applyCaps();
        } else {
            greet();
        }

        renderActions(null);
    };

    const greet = () => {
        say('assistant', (state.caps && state.caps.greeting) || t('greeting'), false);
    };

    const applyCaps = () => {
        if (!state.caps) {
            return;
        }

        ui.subtitle.textContent = state.caps.ai ? t('subtitle_ai') : t('subtitle_guided');

        if (state.caps.max_chars) {
            ui.input.maxLength = state.caps.max_chars;
        }
    };

    // ---- open / close, focus trap ----------------------------------------------------------------------------

    const focusable = () =>
        Array.from(
            ui.panel.querySelectorAll('a[href], button:not([disabled]), textarea:not([disabled]), input:not([disabled]), select:not([disabled]), [tabindex="0"]'),
        ).filter((node) => node.tabIndex !== -1 && node.offsetParent !== null);

    const onKeydown = (event) => {
        if (event.key === 'Escape') {
            event.preventDefault();

            if (!ui.contact.hidden) {
                toggleContact(false);
            } else {
                close();
            }

            return;
        }

        if (event.key !== 'Tab') {
            return;
        }

        const nodes = focusable();

        if (!nodes.length) {
            return;
        }

        const first = nodes[0];
        const last = nodes[nodes.length - 1];

        if (event.shiftKey && document.activeElement === first) {
            event.preventDefault();
            last.focus();
        } else if (!event.shiftKey && document.activeElement === last) {
            event.preventDefault();
            first.focus();
        }
    };

    const open = async () => {
        if (!state.built) {
            // The greeting depends on whether AI is available; ask the server once, lazily.
            if (!load()) {
                try {
                    const response = await fetch(config.base + '/config', {
                        headers: { Accept: 'application/json' },
                        credentials: 'same-origin',
                    });
                    const data = await response.json();

                    if (data.enabled === false) {
                        root.hidden = true;

                        return;
                    }

                    state.caps = data;
                    config.challenge = data.challenge || config.challenge;
                    config.csrf = data.csrf || config.csrf;
                } catch (e) {
                    /* offline: the panel still opens and reports the error on send */
                }
            }

            build();
            applyCaps();
        }

        state.open = true;
        ui.panel.hidden = false;
        root.classList.add('pg-ai--open');
        launcher.setAttribute('aria-expanded', 'true');
        ui.input.focus();
        scrollDown();

        if (state.session) {
            applyStatus(state.session.status);
            poll();
        }
    };

    function close() {
        state.open = false;
        ui.panel.hidden = true;
        root.classList.remove('pg-ai--open');
        launcher.setAttribute('aria-expanded', 'false');

        if (state.pollTimer) {
            window.clearInterval(state.pollTimer);
            state.pollTimer = null;
        }

        launcher.focus();
    }

    launcher.addEventListener('click', open);
})();
