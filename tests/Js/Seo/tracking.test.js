// node --test tests/Js/Seo/*.test.js
import { test } from 'node:test';
import assert from 'node:assert/strict';
import {
    DEFAULT_EVENTS, attributionFields, consentModeState, isAllowedEvent, looksLikePii, mergeAttribution, newEventId, scrubParams,
    tagsToLoad, touchFromLocation,
} from '../../../resources/js/entries/tracking.js';

const NONE = { preferences: false, analytics: false, marketing: false };
const ALL = { preferences: true, analytics: true, marketing: true };
const IDS = { ga4: 'G-TEST12345', gtm: 'GTM-TEST123', ads: 'AW-123456789', metaPixel: '1234567890123' };

test('Consent Mode v2 defaults to denied and follows the categories', () => {
    const denied = consentModeState(NONE);
    for (const key of ['ad_storage', 'ad_user_data', 'ad_personalization', 'analytics_storage']) {
        assert.equal(denied[key], 'denied', key);
    }
    const analyticsOnly = consentModeState({ ...NONE, analytics: true });
    assert.equal(analyticsOnly.analytics_storage, 'granted');
    assert.equal(analyticsOnly.ad_storage, 'denied');
    assert.equal(analyticsOnly.ad_user_data, 'denied');
    assert.equal(consentModeState(ALL).ad_personalization, 'granted');
});

test('no third-party tag is requested before consent', () => {
    assert.deepEqual(tagsToLoad(IDS, NONE), { gtm: false, ga4: false, ads: false, meta: false });
});

test('tags load per category and only when configured', () => {
    assert.deepEqual(tagsToLoad(IDS, { ...NONE, analytics: true }), { gtm: true, ga4: true, ads: false, meta: false });
    assert.deepEqual(tagsToLoad(IDS, { ...NONE, marketing: true }), { gtm: true, ga4: false, ads: true, meta: true });
    assert.deepEqual(tagsToLoad({}, ALL), { gtm: false, ga4: false, ads: false, meta: false });
    assert.deepEqual(tagsToLoad(null, ALL), { gtm: false, ga4: false, ads: false, meta: false });
});

test('advanced consent mode is opt-in and never loads Meta before consent', () => {
    const tags = tagsToLoad(IDS, NONE, true);
    assert.equal(tags.ga4, true);
    assert.equal(tags.meta, false);
});

test('event allow-list', () => {
    for (const name of ['generate_lead', 'form_start', 'form_step', 'form_submit', 'phone_click', 'whatsapp_click', 'appointment_request',
        'claim_request', 'service_interaction', 'b2b_lead', 'quote_accepted']) {
        assert.ok(DEFAULT_EVENTS.includes(name), name);
        assert.equal(isAllowedEvent(name), true);
    }
    assert.equal(isAllowedEvent('purchase'), false);
    assert.equal(isAllowedEvent(undefined), false);
});

test('PII detector', () => {
    for (const value of ['ion@example.com', '0724 222 024', '+40724222024', 'WVWZZZ1JZXW000001', 'MS 12 ABC', 'B-123-XYZ']) {
        assert.equal(looksLikePii(value), true, value);
    }
    for (const value of ['quote', 'reparatii-parbrize', 'header', 'step-2']) {
        assert.equal(looksLikePii(value), false, value);
    }
});

test('scrubber keeps only allow-listed, PII-free parameters', () => {
    const clean = scrubParams({
        form_key: 'quote', step: 2, has_photos: true,
        email: 'ion@example.com', name: 'Ion Popescu', phone: '0724222024', plate: 'MS12ABC',
        service: 'ion@example.com', location: '0724 222 024', item: { nested: true }, variant: 'x'.repeat(300),
    });
    assert.deepEqual(clean, { form_key: 'quote', step: 2, has_photos: true });
});

test('attribution touch keeps UTM values and only the presence of click ids', () => {
    const { touch, hasSignal } = touchFromLocation('?utm_source=google&utm_medium=cpc&utm_campaign=parbrize&gclid=SECRET123&fbclid=FB456',
        'https://www.google.com/search?q=parbriz+targu+mures', '/servicii', 'plasticandglass.ro');
    assert.equal(hasSignal, true);
    assert.equal(touch.utm_source, 'google');
    assert.equal(touch.utm_medium, 'cpc');
    assert.equal(touch.has_gclid, true);
    assert.equal(touch.has_fbclid, true);
    assert.equal(touch.referrer_host, 'google.com');
    assert.equal(touch.landing_page, '/servicii');
    assert.ok(!JSON.stringify(touch).includes('SECRET123'));
    assert.ok(!JSON.stringify(touch).includes('FB456'));
    assert.ok(!JSON.stringify(touch).includes('parbriz+targu'));
});

test('own-site referrers and PII in UTM values are ignored', () => {
    const { touch, hasSignal } = touchFromLocation('?utm_source=ion@example.com', 'https://www.plasticandglass.ro/contact', '/servicii', 'plasticandglass.ro');
    assert.equal(touch.utm_source, null);
    assert.equal(touch.referrer_host, null);
    assert.equal(hasSignal, false);
});

test('first touch is kept, last touch follows new signals', () => {
    const first = { utm_source: 'facebook' };
    const second = { utm_source: 'google' };
    let stored = mergeAttribution(null, first, true);
    assert.deepEqual(stored.first, first);
    stored = mergeAttribution(stored, second, true);
    assert.deepEqual(stored.first, first);
    assert.deepEqual(stored.last, second);
    stored = mergeAttribution(stored, { utm_source: null }, false);
    assert.deepEqual(stored.last, second, 'a direct page view does not erase the last touch');
});

test('hidden form fields carry last and first touch', () => {
    const fields = attributionFields({ first: { utm_source: 'facebook' }, last: { utm_source: 'google', utm_medium: 'cpc' } });
    assert.equal(fields.utm_source, 'google');
    assert.equal(fields.utm_medium, 'cpc');
    assert.equal(fields.ft_utm_source, 'facebook');
});

test('event ids are unique and PII-free', () => {
    const a = newEventId();
    const b = newEventId();
    assert.notEqual(a, b);
    assert.match(a, /^[A-Za-z0-9._-]{8,64}$/);
});
