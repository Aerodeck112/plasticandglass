// Per page: HTTP status, console errors, uncaught exceptions, failed requests, horizontal overflow at 320 px and
// at 1280 px, exactly one <h1>, images with alt, no inline style/handler attributes (CSP).
import { BASE, PAGES, launch, report, settle } from './lib.mjs';

const browser = await launch();
let failed = 0;
for (const width of [320, 1280]) {
    const context = await browser.newContext({ viewport: { width, height: 800 } });
    for (const path of PAGES) {
        const page = await context.newPage();
        const problems = [];
        const expected = path.includes('nu-exista') ? 404 : 200;
        page.on('console', (m) => {
            // The browser logs the expected 404 document itself as a console error.
            if (m.type() === 'error' && !(expected === 404 && m.text().includes('status of 404'))) problems.push('console: ' + m.text().slice(0, 200));
        });
        page.on('pageerror', (e) => problems.push('exception: ' + e.message));
        page.on('requestfailed', (r) => problems.push('request failed: ' + r.url()));
        const response = await page.goto(BASE + path, { waitUntil: 'networkidle' });
        if (response.status() !== expected) problems.push(`status ${response.status()} (expected ${expected})`);
        await settle(page);
        const facts = await page.evaluate(() => ({
            overflow: document.documentElement.scrollWidth - document.documentElement.clientWidth,
            h1: document.querySelectorAll('h1').length,
            noAlt: [...document.querySelectorAll('main img, header img, footer img')].filter((i) => !i.hasAttribute('alt')).length,
            inlineStyle: document.querySelectorAll('main [style], header [style], footer [style]').length,
            thirdParty: performance.getEntriesByType('resource').map((r) => new URL(r.name).host).filter((h) => h !== location.host),
        }));
        if (facts.overflow > 0) problems.push(`horizontal overflow ${facts.overflow}px`);
        if (facts.h1 !== 1) problems.push(`${facts.h1} h1 elements`);
        if (facts.noAlt) problems.push(`${facts.noAlt} images without alt`);
        if (response.status() === 200 && facts.thirdParty.length) problems.push('third-party requests: ' + [...new Set(facts.thirdParty)].join(', '));
        // Elements whose style attribute was present in the HTML source (JS-set custom properties are allowed).
        const html = await response.text();
        if (/<[^>]+\sstyle\s*=/.test(html)) problems.push('inline style attribute in HTML source');
        if (/<[^>]+\son[a-z]+\s*=\s*["']/.test(html)) problems.push('inline event handler in HTML source');
        failed += report(`${path} @${width}`, problems);
        await page.close();
    }
    await context.close();
}
await browser.close();
process.exit(failed ? 1 : 0);
