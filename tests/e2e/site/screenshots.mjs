// Full-page screenshots of every page type at 390, 768, 1280 and 1920 px.
// Usage: node tests/e2e/site/screenshots.mjs [outDir]
import { mkdirSync } from 'node:fs';
import { BASE, PAGES, hideOverlays, launch, settle, slug } from './lib.mjs';

const out = process.argv[2] || 'docs/internal/screens/site';
const widths = (process.env.WIDTHS || '390,768,1280,1920').split(',').map(Number);
mkdirSync(out, { recursive: true });

const browser = await launch();
for (const width of widths) {
    const context = await browser.newContext({ viewport: { width, height: width < 500 ? 844 : width < 900 ? 1024 : 900 } });
    const page = await context.newPage();
    for (const path of PAGES) {
        await page.goto(BASE + path, { waitUntil: 'networkidle' });
        await hideOverlays(page);
        await settle(page);
        // A sticky header is painted mid-page in stitched full-page captures: pin it to the top for the picture.
        await page.evaluate(() => document.querySelectorAll('.pg-header').forEach((el) => el.style.setProperty('position', 'static')));
        await page.screenshot({ path: `${out}/${slug(path)}-${width}.jpg`, fullPage: true, type: 'jpeg', quality: 72 });
    }
    await context.close();
    console.log(`width ${width}: ${PAGES.length} pages`);
}
await browser.close();
