// Shared helpers for the public-site browser checks. Playwright is not a project dependency:
// point PLAYWRIGHT_MODULE at an installed copy (see README.md).
import { pathToFileURL } from 'node:url';

export const BASE = (process.env.BASE_URL || 'http://127.0.0.1:8137').replace(/\/$/, '');

export const PAGES = (process.env.SITE_PAGES || [
    '/', '/servicii', '/servicii/inlocuire-parbrize', '/despre-noi', '/reparatii-prin-asigurare', '/dosare-de-dauna',
    '/solutii-pentru-companii', '/flote-auto', '/portofoliu', '/galerie-foto', '/inainte-si-dupa', '/blog',
    '/intrebari-frecvente', '/contact', '/termeni-si-conditii', '/pagina-care-nu-exista',
].join(',')).split(',');

export async function launch() {
    const spec = process.env.PLAYWRIGHT_MODULE || 'playwright';
    const mod = await import(spec.startsWith('/') ? pathToFileURL(spec).href : spec);
    const chromium = mod.chromium || mod.default.chromium;

    return chromium.launch();
}

export function slug(path) {
    return path === '/' ? 'home' : path.replace(/^\//, '').replace(/[\/?=&]/g, '_');
}

/** Remove overlays owned by other modules (cookie banner, AI launcher) so they do not cover the page under test. */
export async function hideOverlays(page) {
    await page.evaluate(() => document
        .querySelectorAll('.pg-consent, [data-pg-consent], #pg-consent, .pg-ai, [data-pg-ai-widget], #pg-ai-widget')
        .forEach((el) => el.remove()));
}

/** Scroll through the page so lazy images and in-view modules load. */
export async function settle(page) {
    await page.evaluate(async () => {
        const step = window.innerHeight * 0.8;
        for (let y = 0; y < document.documentElement.scrollHeight; y += step) {
            window.scrollTo(0, y);
            await new Promise((r) => setTimeout(r, 120));
        }
        window.scrollTo(0, 0);
        await new Promise((r) => setTimeout(r, 200));
    });
}

export function report(name, problems) {
    if (problems.length === 0) {
        console.log(`OK   ${name}`);

        return 0;
    }
    console.log(`FAIL ${name}`);
    problems.forEach((p) => console.log('     - ' + p));

    return 1;
}
