# Public site – browser checks

Plain Playwright scripts (no test runner, no project dependency). They run against a served copy of the site with
content in the database.

```sh
# 1. serve the site on its own database (never the default dev DB)
DB_DATABASE=/tmp/site.sqlite php artisan migrate --seed
DB_DATABASE=/tmp/site.sqlite php artisan db:seed --class='Database\Seeders\Dev\SiteDemoSeeder'   # dev photos + sample content
DB_DATABASE=/tmp/site.sqlite PLATFORM_ENFORCE_INSTALL=false APP_URL=http://127.0.0.1:8137 php artisan serve --port=8137

# 2. run the checks (Playwright from any install; axe-core only for a11y.mjs)
export PLAYWRIGHT_MODULE=/opt/node-tools/node_modules/playwright/index.mjs
export BASE_URL=http://127.0.0.1:8137
node tests/e2e/site/health.mjs          # status, console errors, 320 px overflow, h1, alt, CSP-safe markup, no third-party requests
node tests/e2e/site/interactions.mjs    # keyboard: skip link, menu, hero slider, tabs, stepper, before/after, FAQ, lightbox, map consent; reduced motion
AXE_PATH=/path/to/node_modules/axe-core/axe.min.js node tests/e2e/site/a11y.mjs   # axe-core WCAG 2.1 A/AA
node tests/e2e/site/screenshots.mjs docs/internal/screens/site                    # 390/768/1280/1920 full-page JPEGs
```

Every script exits non-zero when a check fails. `SITE_PAGES=/,/contact` limits the page list.
