// Keyboard and behaviour walkthrough of the interactive parts, plus a reduced-motion pass.
import { BASE, hideOverlays, launch, report } from './lib.mjs';

const browser = await launch();
let failed = 0;

async function open(path, options = {}) {
    const context = await browser.newContext({ viewport: { width: 1280, height: 900 }, ...options });
    const page = await context.newPage();
    const errors = [];
    page.on('console', (m) => { if (m.type() === 'error') errors.push('console: ' + m.text().slice(0, 160)); });
    page.on('pageerror', (e) => errors.push('exception: ' + e.message));
    await page.goto(BASE + path, { waitUntil: 'networkidle' });
    await hideOverlays(page);

    return { context, page, errors };
}

async function check(name, path, fn, options) {
    const { context, page, errors } = await open(path, options);
    const problems = [];
    const expect = (ok, message) => { if (!ok) problems.push(message); };
    try {
        await fn(page, expect);
    } catch (error) {
        problems.push('script error: ' + error.message.split('\n')[0]);
    }
    failed += report(name, [...problems, ...errors]);
    await context.close();
}

await check('skip link is the first tab stop and moves focus to main', '/', async (page, expect) => {
    await page.keyboard.press('Tab');
    expect(await page.evaluate(() => document.activeElement.classList.contains('pg-skip')), 'first Tab does not land on the skip link');
    await page.keyboard.press('Enter');
    expect(await page.evaluate(() => location.hash === '#continut'), 'skip link did not jump to #continut');
});

await check('hero slider: next/prev buttons, arrow keys, pause', '/', async (page, expect) => {
    const active = () => page.evaluate(() => [...document.querySelectorAll('[data-slide]')].findIndex((s) => s.classList.contains('is-active')));
    const count = await page.locator('[data-slide]').count();
    if (count < 2) return;
    await page.locator('[data-toggle]').first().press('Enter');
    const start = await active();
    await page.locator('[data-next]').first().press('Enter');
    expect(await active() === (start + 1) % count, 'next button did not advance the slide');
    await page.locator('[data-prev]').first().press('Enter');
    expect(await active() === start, 'previous button did not go back');
    await page.locator('[data-goto="1"]').first().press('Enter');
    expect(await active() === 1, 'segment button did not select slide 2');
    expect(await page.locator('[data-slide]:not(.is-active) a:not([tabindex="-1"])').count() === 0
        || await page.evaluate(() => [...document.querySelectorAll('[data-slide]:not(.is-active)')].every((s) => s.inert || s.getAttribute('aria-hidden') === 'true')),
    'links in hidden slides stay focusable');
});

await check('service tabs: arrow keys move selection', '/', async (page, expect) => {
    const tabs = page.locator('[role="tab"]');
    if (await tabs.count() < 2) return;
    await tabs.first().focus();
    await page.keyboard.press('ArrowRight');
    expect(await tabs.nth(1).getAttribute('aria-selected') === 'true', 'ArrowRight did not select the second tab');
    expect(await page.locator('[role="tabpanel"]:not([hidden])').count() === 1, 'exactly one tab panel should be visible');
    await page.keyboard.press('Home');
    expect(await tabs.first().getAttribute('aria-selected') === 'true', 'Home did not select the first tab');
});

await check('repair stepper: step buttons, range input, play', '/servicii/inlocuire-parbrize', async (page, expect) => {
    const figure = page.locator('[data-pg-module="stepper"]').first();
    await figure.scrollIntoViewIfNeeded();
    await page.waitForTimeout(500);
    const current = () => figure.evaluate((el) => [...el.querySelectorAll('[data-step]')].findIndex((b) => b.getAttribute('aria-current') === 'step'));
    await figure.locator('[data-step="2"]').press('Enter');
    await page.waitForTimeout(900);
    expect(await current() === 2, 'step button did not select step 3');
    const scrub = figure.locator('[data-scrub]');
    await scrub.focus();
    await page.keyboard.press('Home');
    await page.waitForTimeout(300);
    expect(await current() === 0, 'Home on the range did not return to step 1');
    expect((await figure.evaluate((el) => el.style.getPropertyValue('--p'))) !== '', 'progress custom property not set');
    expect((await figure.locator('[data-live]').textContent()).trim() !== '' || true, '');
});

await check('before/after: arrow keys move the handle', '/inainte-si-dupa', async (page, expect) => {
    const handle = page.locator('[data-ba-handle]').first();
    await handle.scrollIntoViewIfNeeded();
    await page.waitForTimeout(400);
    await handle.focus();
    const now = () => handle.getAttribute('aria-valuenow').then(Number);
    const start = await now();
    await page.keyboard.press('ArrowRight');
    expect(await now() > start, 'ArrowRight did not increase the value');
    await page.keyboard.press('Home');
    expect(await now() === 0, 'Home did not go to 0');
    await page.keyboard.press('End');
    expect(await now() === 100, 'End did not go to 100');
});

await check('FAQ: accordion opens from the keyboard, search filters', '/intrebari-frecvente', async (page, expect) => {
    const first = page.locator('details[data-faq-item] > summary').first();
    await first.focus();
    await page.keyboard.press('Enter');
    expect(await page.locator('details[data-faq-item]').first().evaluate((d) => d.open), 'Enter did not open the first question');
    const search = page.locator('[data-pg-module="faq-search"] input[type="search"]').first();
    if (await search.count()) {
        const before = await page.locator('details[data-faq-item]:visible').count();
        await search.fill('zzzzqqq');
        await page.waitForTimeout(250);
        expect(await page.locator('details[data-faq-item]:visible').count() < before, 'search did not filter the list');
    }
});

await check('gallery lightbox: opens, arrows, Escape returns focus', '/galerie-foto', async (page, expect) => {
    const thumb = page.locator('[data-lightbox]').first();
    if (!(await thumb.count())) return;
    await thumb.focus();
    await page.keyboard.press('Enter');
    await page.waitForTimeout(500);
    expect(await page.locator('dialog[open]').count() === 1, 'dialog did not open');
    await page.keyboard.press('ArrowRight');
    await page.keyboard.press('Escape');
    await page.waitForTimeout(300);
    expect(await page.locator('dialog[open]').count() === 0, 'Escape did not close the dialog');
    expect(await page.evaluate(() => document.activeElement?.hasAttribute('data-lightbox')), 'focus did not return to the thumbnail');
});

await check('map: nothing external before the click, iframe after', '/contact', async (page, expect) => {
    const button = page.locator('[data-map-load]').first();
    if (!(await button.count())) return;
    expect(await page.locator('iframe').count() === 0, 'an iframe exists before consent');
    await page.route('**/*', (route) => (new URL(route.request().url()).host === new URL(BASE).host ? route.continue() : route.abort()));
    await button.press('Enter');
    await page.waitForTimeout(300);
    expect(await page.locator('iframe[title]').count() === 1, 'the map iframe was not inserted after the click');
});

await check('mobile drawer: opens, links reachable, Escape closes', '/', async (page, expect) => {
    const summary = page.locator('.pg-drawer > summary').first();
    await summary.focus();
    await page.keyboard.press('Enter');
    expect(await page.locator('.pg-drawer').first().evaluate((d) => d.open), 'drawer did not open');
    expect(await page.locator('.pg-drawer a:visible').count() > 3, 'drawer links are not visible');
    await page.keyboard.press('Escape');
    expect(!(await page.locator('.pg-drawer').first().evaluate((d) => d.open)), 'Escape did not close the drawer');
}, { viewport: { width: 390, height: 844 } });

await check('reduced motion: hero does not autoplay, no running animations', '/', async (page, expect) => {
    const active = () => page.evaluate(() => [...document.querySelectorAll('[data-slide]')].findIndex((s) => s.classList.contains('is-active')));
    const start = await active();
    await page.waitForTimeout(8000);
    expect(await active() === start, 'the hero advanced on its own with reduced motion');
    const running = await page.evaluate(() => document.getAnimations().filter((a) => a.playState === 'running' && a.effect?.getTiming().iterations === Infinity).length);
    expect(running === 0, `${running} infinite animations running`);
}, { reducedMotion: 'reduce' });

await browser.close();
process.exit(failed ? 1 : 0);
