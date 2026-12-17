/**
 * Plastic and Glass – consent-gated tag loader, event tracking and source attribution.
 *
 * Privacy rules implemented here (mirrored server-side by App\Services\Seo\Tracking\EventPolicy):
 *  1. Google Consent Mode v2 defaults are set to "denied" before anything else happens.
 *  2. No Google / Meta script is REQUESTED before the matching consent (analytics → GA4, marketing → Ads + Meta Pixel,
 *     either → GTM). The only exception is the explicit admin opt-in `advancedConsentMode` (cookieless pings).
 *  3. Events carry only allow-listed parameter keys; values that look like an e-mail, phone number, registration plate
 *     or VIN are dropped. No form field values are ever read.
 *  4. Attribution keeps utm_* values, click-id PRESENCE flags, the referrer host and the landing path – in memory, and
 *     in the cookie `pg_attr` only after "analiză" consent. (The server keeps its own copy in the session.)
 *
 * Public API: window.PG.track(name, params), window.PG.attribution.get() / .toFields() / .fill(form).
 * Other scripts can also dispatch:  document.dispatchEvent(new CustomEvent('pg:track', {detail: {name, params}})).
 *
 * The pure helpers are exported for `node --test` (tests/Js/Seo/tracking.test.js).
 */

export const DEFAULT_EVENTS = [
    'generate_lead', 'form_start', 'form_step', 'form_submit', 'form_error',
    'phone_click', 'whatsapp_click', 'email_click', 'directions_click', 'social_click', 'cta_click',
    'appointment_request', 'claim_request', 'service_interaction', 'b2b_lead', 'quote_accepted', 'quote_rejected',
];

export const DEFAULT_PARAM_KEYS = [
    'form_key', 'form_name', 'step', 'step_name', 'service', 'service_slug', 'lead_type', 'location', 'link_type',
    'interaction', 'animation', 'item', 'position', 'variant', 'method', 'page_type', 'network', 'status',
    'has_photos', 'photo_count', 'event_id',
];

export const MAX_VALUE_LENGTH = 80;

const PII_PATTERNS = [
    /@/, // e-mail
    /(?:\+|00)?\d(?:[\s().\-/]*\d){6,}/, // phone / long digit run (7+ digits)
    /(?<![A-Za-z0-9])(?:B|[A-Za-z]{2})[\s-]?\d{2,3}[\s-]?[A-Za-z]{3}(?![A-Za-z0-9])/, // RO plate
    /(?<![A-Za-z0-9])(?=[A-HJ-NPR-Za-hj-npr-z0-9]*\d)[A-HJ-NPR-Za-hj-npr-z0-9]{17}(?![A-Za-z0-9])/, // VIN
];

export function looksLikePii(value) {
    const text = String(value);
    return PII_PATTERNS.some((pattern) => pattern.test(text));
}

/** Keeps only allow-listed keys with short, non-personal scalar values. */
export function scrubParams(params, allowedKeys = DEFAULT_PARAM_KEYS) {
    const clean = {};
    if (!params || typeof params !== 'object') {
        return clean;
    }
    for (const key of Object.keys(params)) {
        if (!allowedKeys.includes(key)) continue;
        const value = params[key];
        if (typeof value === 'boolean') {
            clean[key] = value;
        } else if (typeof value === 'number') {
            if (Number.isFinite(value) && Math.abs(value) < 1000000) clean[key] = value;
        } else if (typeof value === 'string') {
            const text = value.trim();
            if (text !== '' && text.length <= MAX_VALUE_LENGTH && !looksLikePii(text)) clean[key] = text;
        }
    }
    return clean;
}

export function isAllowedEvent(name, allowed = DEFAULT_EVENTS) {
    return typeof name === 'string' && allowed.includes(name);
}

const UTM_KEYS = ['utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content'];

function cleanUtm(value) {
    if (typeof value !== 'string') return null;
    const text = value.trim().slice(0, 100);
    if (text === '' || !/^[\p{L}\p{N} _.\-+|:()/]+$/u.test(text)) return null;
    if (/@|(?:\+?\d[\s.\-()]*){9,}|[A-Za-z0-9_-]{33,}/.test(text)) return null;
    return text;
}

function cleanHost(value, ownHost) {
    let host = String(value || '').toLowerCase();
    try {
        if (/^[a-z][a-z0-9+.-]*:\/\//.test(host)) host = new URL(host).hostname;
    } catch {
        return null;
    }
    host = host.replace(/^www\./, '');
    if (!/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,24}$/.test(host) || host.length > 100) return null;
    return ownHost && host === String(ownHost).toLowerCase().replace(/^www\./, '') ? null : host;
}

function cleanPath(pathname) {
    const path = `/${String(pathname || '/').split('?')[0].split('#')[0].replace(/^\/+/, '')}`.slice(0, 200);
    if (looksLikePii(decodeURIComponentSafe(path))) return null;
    return path.replace(/^\/(portal|oferta|dezabonare)\/.+$/, '/$1');
}

function decodeURIComponentSafe(value) {
    try {
        return decodeURIComponent(value);
    } catch {
        return value;
    }
}

/**
 * Touch described by a page view. Click ids are reduced to presence flags; the referrer to its host.
 * Returns {touch, hasSignal}.
 */
export function touchFromLocation(search, referrer, pathname, ownHost) {
    const query = new URLSearchParams(search || '');
    const touch = {};
    for (const key of UTM_KEYS) {
        touch[key] = cleanUtm(query.get(key));
    }
    touch.has_gclid = query.has('gclid') || query.has('gbraid') || query.has('wbraid');
    touch.has_fbclid = query.has('fbclid');
    touch.referrer_host = referrer ? cleanHost(referrer, ownHost) : null;
    touch.landing_page = cleanPath(pathname);

    const hasSignal = Boolean(touch.utm_source || touch.utm_medium || touch.utm_campaign || touch.has_gclid || touch.has_fbclid || touch.referrer_host);
    return { touch, hasSignal };
}

/** First touch is written once; last touch is replaced only by a page view that carries a signal. */
export function mergeAttribution(stored, current, hasSignal) {
    const first = stored && stored.first ? stored.first : current;
    const last = hasSignal || !(stored && stored.last) ? current : stored.last;
    return { first, last };
}

/** Flat map for hidden form fields: last touch as-is, first touch prefixed with "ft_". */
export function attributionFields(attribution) {
    const fields = {};
    const put = (prefix, touch) => {
        if (!touch) return;
        for (const key of [...UTM_KEYS, 'referrer_host', 'landing_page']) {
            if (touch[key]) fields[prefix + key] = touch[key];
        }
        if (touch.has_gclid) fields[`${prefix}has_gclid`] = '1';
        if (touch.has_fbclid) fields[`${prefix}has_fbclid`] = '1';
    };
    put('', attribution.last);
    put('ft_', attribution.first);
    return fields;
}

export function newEventId() {
    if (typeof crypto !== 'undefined' && typeof crypto.randomUUID === 'function') {
        return crypto.randomUUID();
    }
    return `${Date.now().toString(36)}-${Math.random().toString(36).slice(2, 12)}`;
}

/** Google Consent Mode v2 state for a set of choices. */
export function consentModeState(choices) {
    const granted = (flag) => (flag ? 'granted' : 'denied');
    return {
        ad_storage: granted(choices.marketing),
        ad_user_data: granted(choices.marketing),
        ad_personalization: granted(choices.marketing),
        analytics_storage: granted(choices.analytics),
        functionality_storage: granted(choices.preferences),
        personalization_storage: granted(choices.preferences),
        security_storage: 'granted',
    };
}

/** Which third-party tags may be requested for a consent state. */
export function tagsToLoad(integrations, choices, advancedConsentMode = false) {
    const i = integrations || {};
    const analytics = choices.analytics === true;
    const marketing = choices.marketing === true;
    return {
        gtm: Boolean(i.gtm) && (analytics || marketing || advancedConsentMode),
        ga4: Boolean(i.ga4) && (analytics || advancedConsentMode),
        ads: Boolean(i.ads) && (marketing || advancedConsentMode),
        meta: Boolean(i.metaPixel) && marketing, // Meta has no cookieless mode: never before consent
    };
}

const META_EVENTS = { generate_lead: 'Lead', b2b_lead: 'Lead', appointment_request: 'Schedule', phone_click: 'Contact', whatsapp_click: 'Contact' };

function init() {
    let config = {};
    try {
        const node = document.getElementById('pg-config');
        config = node ? JSON.parse(node.textContent || '{}') : {};
    } catch {
        config = {};
    }

    const integrations = config.integrations || {};
    const eventsConfig = config.events || {};
    const allowedEvents = Array.isArray(eventsConfig.allowed) ? eventsConfig.allowed : DEFAULT_EVENTS;
    const allowedParams = Array.isArray(eventsConfig.params) ? eventsConfig.params : DEFAULT_PARAM_KEYS;
    const advanced = config.advancedConsentMode === true;
    const loaded = { gtm: false, gtag: false, ga4: false, ads: false, meta: false };
    let choices = { preferences: false, analytics: false, marketing: false };

    // 1. Consent Mode v2 defaults – before any tag can exist.
    window.dataLayer = window.dataLayer || [];
    function gtag() {
        window.dataLayer.push(arguments); // eslint-disable-line prefer-rest-params
    }
    gtag('consent', 'default', { ...consentModeState(choices), wait_for_update: 500 });

    function loadScript(src) {
        const script = document.createElement('script');
        script.async = true;
        script.src = src;
        document.head.appendChild(script);
    }

    function loadGtagLibrary(id) {
        if (loaded.gtag) return;
        loaded.gtag = true;
        gtag('js', new Date());
        loadScript(`https://www.googletagmanager.com/gtag/js?id=${encodeURIComponent(id)}`);
    }

    function applyTags() {
        const tags = tagsToLoad(integrations, choices, advanced);

        if (tags.gtm && !loaded.gtm) {
            loaded.gtm = true;
            window.dataLayer.push({ 'gtm.start': Date.now(), event: 'gtm.js' });
            loadScript(`https://www.googletagmanager.com/gtm.js?id=${encodeURIComponent(integrations.gtm)}`);
        }
        if (tags.ga4 && !loaded.ga4) {
            loaded.ga4 = true;
            loadGtagLibrary(integrations.ga4);
            gtag('config', integrations.ga4, { anonymize_ip: true, allow_google_signals: choices.marketing === true });
        }
        if (tags.ads && !loaded.ads) {
            loaded.ads = true;
            loadGtagLibrary(integrations.ads);
            gtag('config', integrations.ads);
        }
        if (tags.meta && !loaded.meta) {
            loaded.meta = true;
            if (!window.fbq) {
                const fbq = function () {
                    fbq.callMethod ? fbq.callMethod.apply(fbq, arguments) : fbq.queue.push(arguments); // eslint-disable-line prefer-rest-params
                };
                fbq.push = fbq;
                fbq.loaded = true;
                fbq.version = '2.0';
                fbq.queue = [];
                window.fbq = fbq;
                window._fbq = window._fbq || fbq;
            }
            window.fbq('consent', 'grant');
            window.fbq('init', integrations.metaPixel);
            window.fbq('track', 'PageView');
            loadScript('https://connect.facebook.net/en_US/fbevents.js');
        }
    }

    function expireCookies(prefixes) {
        const host = location.hostname.replace(/^www\./, '');
        for (const part of document.cookie.split(';')) {
            const name = part.split('=')[0].trim();
            if (prefixes.some((prefix) => name === prefix || name.startsWith(prefix))) {
                for (const domain of ['', `; Domain=${host}`, `; Domain=.${host}`]) {
                    document.cookie = `${name}=; Max-Age=0; Path=/${domain}`;
                }
            }
        }
    }

    function onConsent(detail) {
        const previous = choices;
        choices = {
            preferences: Boolean(detail && detail.decided && detail.preferences),
            analytics: Boolean(detail && detail.decided && detail.analytics),
            marketing: Boolean(detail && detail.decided && detail.marketing),
        };
        gtag('consent', 'update', consentModeState(choices));

        // Withdrawal: stop the pixel and remove the third-party cookies already set.
        if (previous.marketing && !choices.marketing) {
            if (window.fbq) window.fbq('consent', 'revoke');
            expireCookies(['_fbp', '_fbc', '_gcl_']);
        }
        if (previous.analytics && !choices.analytics) {
            expireCookies(['_ga', '_gid', '_gat', attributionCookie]);
        }

        applyTags();
        persistAttribution();
    }

    // 2. Attribution -------------------------------------------------------------------------------------------
    const attributionConfig = config.attribution || {};
    const attributionCookie = attributionConfig.cookie || 'pg_attr';
    const current = touchFromLocation(location.search, document.referrer, location.pathname, attributionConfig.ownHost || location.hostname);
    let attribution = mergeAttribution(null, current.touch, current.hasSignal);

    function readAttributionCookie() {
        for (const part of document.cookie.split(';')) {
            const index = part.indexOf('=');
            if (index > -1 && part.slice(0, index).trim() === attributionCookie) {
                try {
                    const data = JSON.parse(decodeURIComponent(part.slice(index + 1).trim()));
                    return data && typeof data === 'object' ? data : null;
                } catch {
                    return null;
                }
            }
        }
        return null;
    }

    function persistAttribution() {
        if (!choices.analytics) return;
        attribution = mergeAttribution(readAttributionCookie(), current.touch, current.hasSignal);
        const secure = location.protocol === 'https:' ? '; Secure' : '';
        const maxAge = (attributionConfig.maxAgeDays || 90) * 86400;
        document.cookie = `${attributionCookie}=${encodeURIComponent(JSON.stringify(attribution))}; Max-Age=${maxAge}; Path=/; SameSite=Lax${secure}`;
    }

    function fillForm(form) {
        if (!(form instanceof HTMLFormElement)) return;
        const fields = attributionFields(attribution);
        for (const [key, value] of Object.entries(fields)) {
            const name = `attribution[${key}]`;
            let input = form.querySelector(`input[type="hidden"][name="${name}"]`);
            if (!input) {
                input = document.createElement('input');
                input.type = 'hidden';
                input.name = name;
                form.appendChild(input);
            }
            input.value = value;
        }
    }

    document.addEventListener('submit', (event) => {
        if (event.target instanceof HTMLFormElement && event.target.hasAttribute('data-pg-attribution')) {
            fillForm(event.target);
        }
    }, true);

    // 3. Events ------------------------------------------------------------------------------------------------
    function track(name, params) {
        if (!isAllowedEvent(name, allowedEvents)) return null;
        const clean = scrubParams(params, allowedParams);
        if (!clean.event_id) clean.event_id = newEventId();

        // First-party, cookieless server event (no consent needed: no device storage, no personal data).
        if (eventsConfig.endpoint && typeof fetch === 'function') {
            fetch(eventsConfig.endpoint, {
                method: 'POST',
                credentials: 'same-origin',
                keepalive: true,
                headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': config.csrf || '', 'X-Requested-With': 'XMLHttpRequest' },
                body: JSON.stringify({ name, params: clean, path: location.pathname }),
            }).catch(() => {});
        }

        if (choices.analytics || choices.marketing || advanced) {
            window.dataLayer.push({ event: name, ...clean });
        }
        if (loaded.ga4 && !loaded.gtm && (choices.analytics || advanced)) {
            gtag('event', name, clean);
        }
        const label = integrations.adsLabels ? integrations.adsLabels[name] : null;
        if (loaded.ads && choices.marketing && label) {
            gtag('event', 'conversion', { send_to: `${integrations.ads}/${label}` });
        }
        if (loaded.meta && choices.marketing && window.fbq) {
            const { event_id: eventID, ...custom } = clean;
            if (META_EVENTS[name]) {
                window.fbq('track', META_EVENTS[name], custom, { eventID });
            } else {
                window.fbq('trackCustom', name, custom, { eventID });
            }
        }
        return clean.event_id;
    }

    function paramsFromDataset(element) {
        const params = {};
        for (const [key, value] of Object.entries(element.dataset)) {
            if (key.startsWith('track') && key.length > 5) {
                // data-track-service-slug → trackServiceSlug → service_slug
                const name = key.slice(5).replace(/[A-Z]/g, (letter, index) => (index === 0 ? '' : '_') + letter.toLowerCase());
                params[name] = value;
            }
        }
        return params;
    }

    document.addEventListener('click', (event) => {
        if (!(event.target instanceof Element)) return;
        const tracked = event.target.closest('[data-track]');
        if (tracked) {
            track(tracked.dataset.track, paramsFromDataset(tracked));
            return;
        }
        const link = event.target.closest('a[href]');
        if (!link) return;
        const href = link.getAttribute('href') || '';
        // The number / address itself is never sent – only the fact that the link was used.
        if (href.startsWith('tel:')) track('phone_click', { location: 'content' });
        else if (/^https?:\/\/(wa\.me|api\.whatsapp\.com)\//i.test(href)) track('whatsapp_click', { location: 'content' });
        else if (href.startsWith('mailto:')) track('email_click', { location: 'content' });
    });

    window.addEventListener('pg:track', (event) => {
        const detail = event.detail || {};
        track(detail.name, detail.params || {});
    });

    window.PG = window.PG || {};
    window.PG.track = track;
    window.PG.attribution = {
        get: () => JSON.parse(JSON.stringify(attribution)),
        toFields: () => attributionFields(attribution),
        fill: fillForm,
    };

    // 4. Consent wiring ----------------------------------------------------------------------------------------
    document.addEventListener('pg:consent', (event) => onConsent(event.detail));
    if (window.PG.consent && typeof window.PG.consent.get === 'function') {
        onConsent(window.PG.consent.get());
    } else {
        applyTags(); // only does something in advanced consent mode
    }
}

if (typeof document !== 'undefined' && typeof window !== 'undefined') {
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init, { once: true });
    } else {
        init();
    }
}
