// axe-core (WCAG 2.1 A/AA + best practices) on every page type, desktop and mobile.
// AXE_PATH must point at axe.min.js (axe-core is not a project dependency).
import { readFileSync } from 'node:fs';
import { BASE, PAGES, launch, settle } from './lib.mjs';

const axe = readFileSync(process.env.AXE_PATH || 'node_modules/axe-core/axe.min.js', 'utf8');
const browser = await launch();
let total = 0;
for (const width of [390, 1280]) {
    const context = await browser.newContext({ viewport: { width, height: 900 }, bypassCSP: true });
    for (const path of PAGES) {
        const page = await context.newPage();
        await page.goto(BASE + path, { waitUntil: 'networkidle' });
        await settle(page);
        await page.addScriptTag({ content: axe });
        const result = await page.evaluate(() => window.axe.run(document, {
            runOnly: { type: 'tag', values: ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'best-practice'] },
        }));
        const violations = result.violations.map((v) => `${v.id} [${v.impact}] ×${v.nodes.length}: ${v.nodes[0].target.join(' ')}`);
        total += violations.length;
        console.log(`${violations.length ? 'FAIL' : 'OK  '} ${path} @${width} (${result.passes.length} rules passed)`);
        violations.forEach((v) => console.log('     - ' + v));
        await page.close();
    }
    await context.close();
}
await browser.close();
console.log(`violations: ${total}`);
process.exit(total ? 1 : 0);
