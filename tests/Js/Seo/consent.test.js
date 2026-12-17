// node --test tests/Js/Seo/*.test.js
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { CATEGORIES, emptyChoices, isConsentValid, parseConsent, readCookie, serializeConsent } from '../../../resources/js/entries/consent.js';

test('default choices deny every optional category', () => {
    assert.deepEqual(CATEGORIES, ['preferences', 'analytics', 'marketing']);
    assert.deepEqual(emptyChoices(), { preferences: false, analytics: false, marketing: false });
});

test('cookie value round-trips with version and timestamp', () => {
    const raw = serializeConsent({ preferences: false, analytics: true, marketing: false }, '1.0', 1_800_000_000.9);
    const parsed = parseConsent(raw);
    assert.equal(parsed.version, '1.0');
    assert.equal(parsed.timestamp, 1_800_000_000);
    assert.deepEqual(parsed.choices, { preferences: false, analytics: true, marketing: false });
});

test('only an explicit true grants a category', () => {
    const parsed = parseConsent(serializeConsent({ analytics: 'yes', marketing: 1, preferences: true }, '1.0', 10));
    assert.deepEqual(parsed.choices, { preferences: true, analytics: false, marketing: false });
});

test('malformed cookies are rejected', () => {
    for (const raw of ['', 'abc', '%7B%7D', encodeURIComponent('{"v":1,"t":1,"c":{}}'), 'x'.repeat(500), null, undefined]) {
        assert.equal(parseConsent(raw), null);
    }
});

test('consent expires after its lifetime and on a policy version change', () => {
    const consent = parseConsent(serializeConsent(emptyChoices(), '1.0', 1000));
    assert.equal(isConsentValid(consent, '1.0', 1000 + 181 * 86400, 182), true);
    assert.equal(isConsentValid(consent, '1.0', 1000 + 183 * 86400, 182), false);
    assert.equal(isConsentValid(consent, '2.0', 1001, 182), false, 'new policy version → ask again');
    assert.equal(isConsentValid(consent, '1.0', 999, 182), false, 'timestamp in the future');
    assert.equal(isConsentValid(null, '1.0', 1000, 182), false);
});

test('readCookie finds the exact cookie name', () => {
    assert.equal(readCookie('a=1; pg_consent=abc; xpg_consent=zzz', 'pg_consent'), 'abc');
    assert.equal(readCookie('xpg_consent=zzz', 'pg_consent'), null);
    assert.equal(readCookie('', 'pg_consent'), null);
});
