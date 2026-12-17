import { existsSync, readdirSync } from 'node:fs';
import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';

/**
 * Entry points:
 *  - resources/css/site.css + resources/js/site.js   (public site, owned by the Site team)
 *  - resources/css/entries/*.css + resources/js/entries/*.js  (dropped in by other teams: forms, portal …)
 *  - resources/css/ai-widget.css + resources/js/ai-widget.js  (AI team, optional)
 *
 * Output is hashed (public/build/manifest.json); the runtime never needs Node.
 * Reference entries from Blade with @vite('resources/js/entries/<name>.js') – never inline <script>/<style>.
 */
const glob = (dir, ext) =>
    existsSync(dir)
        ? readdirSync(dir)
              .filter((file) => file.endsWith(ext))
              .sort()
              .map((file) => `${dir}/${file}`)
        : [];

const optional = (files) => files.filter((file) => existsSync(file));

export default defineConfig({
    plugins: [
        laravel({
            input: [
                'resources/css/site.css',
                'resources/js/site.js',
                ...glob('resources/css/entries', '.css'),
                ...glob('resources/js/entries', '.js'),
                ...optional(['resources/css/ai-widget.css', 'resources/js/ai-widget.js']),
            ],
            refresh: true,
        }),
    ],
    build: {
        target: 'es2020',
        cssMinify: true,
        assetsInlineLimit: 0,
    },
    server: {
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});
