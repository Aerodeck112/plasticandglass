/**
 * Plastic and Glass – consent management (first-party, no third-party CMP).
 *
 * - Reads the configuration from the JSON island #pg-config (see TrackingConfig::forBrowser()).
 * - Stores the decision in the first-party cookie `pg_consent`:
 *     {"v": "<policy version>", "t": <unix seconds>, "c": {"p": 0|1, "a": 0|1, "m": 0|1}}   (≈6 months, SameSite=Lax)
 * - Re-prompts when the policy version changes or the cookie expires.
 * - The banner markup is server-rendered for undecided visitors (see site/partials/consent.blade.php); without JS its
 *   accept/reject buttons POST to /pg/consent, which sets the same cookie server-side.
 * - Sends a proof-of-consent record to the server (POST /pg/consent, no personal data).
 * - Announces every decision with a `pg:consent` CustomEvent on `document`
 *     detail: {decided, preferences, analytics, marketing}
 *   and exposes window.PG.consent = {get(), has(category), open(), onChange(callback)}.
 *
 * The pure helpers are exported for `node --test` (tests/Js/Seo/consent.test.js).
 */

export const CATEGORIES = ['preferences', 'analytics', 'marketing'];
const SHORT = { preferences: 'p', analytics: 'a', marketing: 'm' };

export function emptyChoices() {
    return { preferences: false, analytics: false, marketing: false };
}

/** Cookie value for a decision. */
export function serializeConsent(choices, version, nowSeconds) {
    const c = {};
    for (const category of CATEGORIES) {
        c[SHORT[category]] = choices && choices[category] === true ? 1 : 0;
    }
    return encodeURIComponent(JSON.stringify({ v: String(version), t: Math.floor(nowSeconds), c }));
}

/** Parses the cookie value; returns null for anything malformed. */
export function parseConsent(raw) {
    if (typeof raw !== 'string' || raw === '' || raw.length > 400) {
        return null;
    }
    try {
        const data = JSON.parse(decodeURIComponent(raw));
        if (!data || typeof data !== 'object' || typeof data.v !== 'string' || typeof data.t !== 'number' || !data.c || typeof data.c !== 'object') {
            return null;
        }
        const choices = emptyChoices();
        for (const category of CATEGORIES) {
            choices[category] = data.c[SHORT[category]] === 1;
        }
        return { version: data.v, timestamp: data.t, choices };
    } catch {
        return null;
    }
}

/** A stored decision is valid only for the current policy version and within its lifetime. */
export function isConsentValid(consent, version, nowSeconds, maxAgeDays) {
    if (!consent || consent.version !== String(version)) {
        return false;
    }
    const age = nowSeconds - consent.timestamp;
    return age >= 0 && age <= maxAgeDays * 86400;
}

export function readCookie(cookieString, name) {
    for (const part of String(cookieString || '').split(';')) {
        const index = part.indexOf('=');
        if (index > -1 && part.slice(0, index).trim() === name) {
            return part.slice(index + 1).trim();
        }
    }
    return null;
}

export function readConfig(doc) {
    try {
        const node = doc.getElementById('pg-config');
        return node ? JSON.parse(node.textContent || '{}') : {};
    } catch {
        return {};
    }
}

function init() {
    const config = readConfig(document);
    const settings = config.consent || {};
    const cookieName = settings.cookie || 'pg_consent';
    const maxAgeDays = settings.maxAgeDays || 182;
    const version = String(config.policyVersion || '1');
    const root = document.querySelector('[data-pg-consent]');
    const listeners = [];
    const now = () => Date.now() / 1000;

    let stored = parseConsent(readCookie(document.cookie, cookieName));
    let decided = isConsentValid(stored, version, now(), maxAgeDays);
    let choices = decided ? stored.choices : emptyChoices();
    let returnFocus = null;

    const banner = root ? root.querySelector('[data-consent-banner]') : null;
    const overlay = root ? root.querySelector('[data-consent-overlay]') : null;
    const dialog = root ? root.querySelector('[data-consent-dialog]') : null;
    const form = root ? root.querySelector('[data-consent-form]') : null;

    const detail = () => ({ decided, ...choices });

    function announce() {
        document.dispatchEvent(new CustomEvent('pg:consent', { detail: detail() }));
        for (const callback of listeners) {
            try {
                callback(detail());
            } catch {
                /* a failing listener must not block the others */
            }
        }
    }

    function persist(next, action) {
        choices = { ...emptyChoices(), ...next };
        decided = true;
        const secure = location.protocol === 'https:' ? '; Secure' : '';
        document.cookie = `${cookieName}=${serializeConsent(choices, version, now())}; Max-Age=${maxAgeDays * 86400}; Path=/; SameSite=Lax${secure}`;

        if (settings.endpoint && typeof fetch === 'function') {
            fetch(settings.endpoint, {
                method: 'POST',
                credentials: 'same-origin',
                keepalive: true,
                headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': config.csrf || '', 'X-Requested-With': 'XMLHttpRequest' },
                body: JSON.stringify({ version, action, choices }),
            }).catch(() => {});
        }

        closeDialog(false);
        if (banner) banner.hidden = true;
        if (root) root.hidden = true;
        announce();
    }

    function syncForm() {
        if (!form) return;
        for (const input of form.querySelectorAll('[data-consent-category]')) {
            input.checked = choices[input.dataset.consentCategory] === true;
        }
    }

    function focusable() {
        return dialog ? Array.from(dialog.querySelectorAll('a[href], button:not([disabled]), input:not([disabled]), [tabindex]:not([tabindex="-1"])')) : [];
    }

    function openDialog() {
        if (!root || !overlay || !dialog) return;
        returnFocus = document.activeElement instanceof HTMLElement ? document.activeElement : null;
        syncForm();
        root.hidden = false;
        overlay.hidden = false;
        document.documentElement.classList.add('pg-consent-open');
        dialog.focus();
    }

    function closeDialog(restoreFocus = true) {
        if (!overlay || overlay.hidden) return;
        overlay.hidden = true;
        document.documentElement.classList.remove('pg-consent-open');
        if (root && decided) root.hidden = true;
        if (restoreFocus && returnFocus && document.contains(returnFocus)) {
            returnFocus.focus();
        }
        returnFocus = null;
    }

    function showBanner() {
        if (!root || !banner) return;
        root.hidden = false;
        banner.hidden = false;
    }

    if (root) {
        root.addEventListener('click', (event) => {
            const button = event.target instanceof Element ? event.target.closest('[data-consent-action]') : null;
            if (!button) {
                if (event.target === overlay) closeDialog();
                return;
            }
            const action = button.dataset.consentAction;
            // The first-layer buttons are submit buttons of the no-JS fallback form: with JS the choice is stored here.
            event.preventDefault();
            if (action === 'accept_all') {
                persist({ preferences: true, analytics: true, marketing: true }, 'accept_all');
            } else if (action === 'reject_all') {
                persist(emptyChoices(), 'reject_all');
            } else if (action === 'customize') {
                openDialog();
            } else if (action === 'close') {
                closeDialog();
            }
        });

        if (form) {
            form.addEventListener('submit', (event) => {
                event.preventDefault();
                const next = emptyChoices();
                for (const input of form.querySelectorAll('[data-consent-category]')) {
                    next[input.dataset.consentCategory] = input.checked;
                }
                persist(next, 'custom');
            });
        }

        root.addEventListener('keydown', (event) => {
            if (!overlay || overlay.hidden) return;
            if (event.key === 'Escape') {
                event.preventDefault();
                closeDialog();
                return;
            }
            if (event.key !== 'Tab') return;
            const items = focusable();
            if (items.length === 0) return;
            const first = items[0];
            const last = items[items.length - 1];
            if (event.shiftKey && (document.activeElement === first || document.activeElement === dialog)) {
                event.preventDefault();
                last.focus();
            } else if (!event.shiftKey && document.activeElement === last) {
                event.preventDefault();
                first.focus();
            }
        });
    }

    // Any [data-consent-open] element, or a link to "#setari-cookie" (footer menu item), re-opens the preferences.
    document.addEventListener('click', (event) => {
        const opener = event.target instanceof Element ? event.target.closest('[data-consent-open], a[href$="#setari-cookie"]') : null;
        if (opener) {
            event.preventDefault();
            openDialog();
        }
    });

    window.PG = window.PG || {};
    window.PG.consent = {
        get: detail,
        has: (category) => decided && choices[category] === true,
        open: openDialog,
        onChange: (callback) => {
            if (typeof callback === 'function') listeners.push(callback);
        },
    };

    if (!decided && settings.enabled !== false) {
        showBanner();
    }
    announce();
}

if (typeof document !== 'undefined' && typeof window !== 'undefined') {
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init, { once: true });
    } else {
        init();
    }
}
