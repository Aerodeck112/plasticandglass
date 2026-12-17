// Playwright configuration for the public-forms E2E suite (see run.sh).
const { defineConfig } = require('playwright/test');

module.exports = defineConfig({
    testDir: __dirname,
    testMatch: /.*\.spec\.cjs$/,
    outputDir: `${process.env.E2E_WORKDIR || '/tmp/pg-forms-e2e'}/results`,
    workers: 1, // one visitor at a time: the forms are rate limited per IP
    fullyParallel: false,
    retries: 0,
    timeout: 180000,
    expect: { timeout: 15000 },
    reporter: [['list']],
    use: {
        baseURL: process.env.E2E_BASE_URL || 'http://127.0.0.1:8419',
        locale: 'ro-RO',
        timezoneId: 'Europe/Bucharest',
        trace: 'off',
    },
    projects: [
        { name: 'mobile', use: { browserName: 'chromium', viewport: { width: 390, height: 844 }, isMobile: true, hasTouch: true, deviceScaleFactor: 2 } },
        { name: 'desktop', use: { browserName: 'chromium', viewport: { width: 1280, height: 900 } } },
    ],
});
