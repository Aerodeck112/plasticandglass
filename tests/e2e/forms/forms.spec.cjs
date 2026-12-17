// E2E: the two rebuilt legacy forms (quote + insurance claim) on mobile (390px) and desktop, plus the no-JS path.
const { test, expect } = require('playwright/test');
const { registrationDocument, photo, query, shot } = require('./helpers.cjs');

const unique = (testInfo, tag) => `${tag}.${testInfo.project.name}.${Date.now()}@example.com`;
const field = (page, name) => page.locator(`[data-pg-field="${name}"]`);
const next = (page) => page.locator('[data-pg-step]:not([hidden]) [data-pg-next]').click();
const uploaded = (page, name) => field(page, name).locator('.pg-upload__item.is-done');

test.describe('Cerere de ofertă (formular A)', () => {
    test('multi-step, validation, upload, OCR, conditional phone, success + lead in DB', async ({ page, browser }, testInfo) => {
        const plate = testInfo.project.name === 'mobile' ? 'B 123 ABC' : 'CJ 45 XYZ';
        const vin = testInfo.project.name === 'mobile' ? 'WVWZZZ1JZXW000001' : 'VF1RFB00X56789012';
        const email = unique(testInfo, 'oferta');

        await page.goto('/cerere-oferta');
        const form = page.locator('form[data-pg-form="cerere-oferta"]');
        await expect(form).toHaveClass(/is-enhanced/);
        await expect(page.locator('[data-pg-progress]')).toBeVisible();
        await expect(page.locator('[data-pg-step]:visible')).toHaveCount(1);

        // Step validation: cannot continue without choosing a service; the summary receives focus.
        await next(page);
        await expect(page.locator('[data-pg-summary]')).toBeVisible();
        await expect(page.locator('[data-pg-summary]')).toBeFocused();
        await expect(field(page, 'services')).toHaveAttribute('aria-invalid', 'true');
        await shot(page, testInfo, 'oferta-1-eroare-pas');

        await field(page, 'services').getByText('Tinichigerie', { exact: true }).click();
        await field(page, 'services').getByText('Vopsitorie', { exact: true }).click();
        await next(page);
        await expect(page.locator('[data-pg-summary]')).toBeHidden();

        // Step 2: the registration document is mandatory.
        await next(page);
        await expect(field(page, 'car_doc').locator('[data-pg-error]')).not.toBeEmpty();

        await field(page, 'car_doc').locator('[data-pg-upload-input]').setInputFiles(await registrationDocument(browser, plate, vin));
        await expect(uploaded(page, 'car_doc')).toHaveCount(1, { timeout: 30000 });

        // OCR (self-hosted tesseract.js) on a synthetic image: fills the empty plate + VIN fields.
        const ocr = page.locator('[data-pg-ocr]');
        await expect(ocr).toBeVisible();
        await expect(ocr).toHaveAttribute('data-state', /done|not-found|failed|unavailable/, { timeout: 120000 });
        await expect(ocr).toHaveAttribute('data-state', 'done');
        await expect(page.locator('[data-pg-plate]')).toHaveValue(plate.replace(/\s+/g, ''));
        await expect(page.locator('[data-pg-vin]')).toHaveValue(vin);
        await expect(field(page, 'car_plate').locator('[data-pg-ocr-hint]')).toBeVisible();
        await shot(page, testInfo, 'oferta-2-ocr');

        await page.locator('[name="car_make"]').fill('Volkswagen');
        await page.locator('[name="car_year"]').fill('1900');
        await next(page);
        await expect(field(page, 'car_year').locator('[data-pg-error]')).toContainText('Anul fabricației');
        await page.locator('[name="car_year"]').fill('2018');
        await next(page);

        // Step 3: description + photos (compressed in the browser, uploaded asynchronously).
        await page.locator('[name="request_desc"]').fill('Test automat: zgârietură pe aripa stângă față.');
        await field(page, 'photos').locator('[data-pg-upload-input]').setInputFiles([await photo(browser, 1), await photo(browser, 2)]);
        await expect(uploaded(page, 'photos')).toHaveCount(2, { timeout: 30000 });
        await expect(field(page, 'photos').locator('.pg-upload__thumb img')).toHaveCount(2);
        // Remove one and add another: the list follows.
        await field(page, 'photos').locator('[data-remove]').first().click();
        await expect(uploaded(page, 'photos')).toHaveCount(1);
        await field(page, 'photos').locator('[data-pg-upload-input]').setInputFiles(await photo(browser, 3));
        await expect(uploaded(page, 'photos')).toHaveCount(2, { timeout: 30000 });
        await shot(page, testInfo, 'oferta-3-poze');
        await next(page);

        // Step 4: phone becomes mandatory only when the visitor asks to be called.
        await page.locator('[name="last_name"]').fill('Testescu');
        await page.locator('[name="first_name"]').fill('Ana');
        await page.locator('[name="email"]').fill(email);
        await field(page, 'contact_method').getByText('Telefon', { exact: true }).click();
        await page.locator('[data-pg-submit]').click();
        await expect(field(page, 'phone').locator('[data-pg-error]')).not.toBeEmpty();
        await expect(field(page, 'gdpr').locator('[data-pg-error]')).not.toBeEmpty();
        await page.locator('[name="phone"]').fill('0721 000 111');
        await page.locator('[name="gdpr"]').check();
        await expect(page.locator('[name="marketing"]')).not.toBeChecked();
        await shot(page, testInfo, 'oferta-4-contact');

        // Draft autosave lives in sessionStorage only.
        await page.waitForTimeout(600);
        expect(await page.evaluate(() => Object.keys(window.sessionStorage).filter((k) => k.startsWith('pg-form-draft:')).length)).toBe(1);
        expect(await page.evaluate(() => Object.keys(window.localStorage).filter((k) => k.startsWith('pg-form-draft:')).length)).toBe(0);

        await page.locator('[data-pg-submit]').click();
        await page.waitForURL('**/solicitare-trimisa');
        const reference = (await page.getByTestId('request-reference').innerText()).trim();
        expect(reference).toMatch(/^PG-C-\d{4}-\d{6}$/);
        expect(await page.evaluate(() => Object.keys(window.sessionStorage).filter((k) => k.startsWith('pg-form-draft:')).length)).toBe(0);
        await shot(page, testInfo, 'oferta-5-succes');

        // Database: submission → lead (quote) → customer, vehicle, attachments on the private disk.
        const [submission] = query('select * from form_submissions where reference = ?', [reference]);
        expect(submission.lead_id).toBeTruthy();
        const [lead] = query('select l.type, c.email, v.plate, v.vin from leads l join customers c on c.id = l.customer_id left join vehicles v on v.id = l.vehicle_id where l.id = ?', [submission.lead_id]);
        expect(lead.type).toBe('quote');
        expect(lead.email).toBe(email);
        expect(lead.plate).toBe(plate.replace(/\s+/g, ''));
        expect(lead.vin).toBe(vin);
        const files = query("select category, disk, mime from attachments where attachable_id = ? and attachable_type like '%ead'", [submission.lead_id]);
        expect(files).toHaveLength(3);
        expect(files.every((f) => f.disk === 'private')).toBe(true);
        expect(files.filter((f) => f.category === 'registration')).toHaveLength(1);
    });
});

test.describe('Daună auto (formular B)', () => {
    test('3 steps, conditional insurer fields, 3–8 photos enforced, success + claim lead in DB', async ({ page, browser }, testInfo) => {
        const email = unique(testInfo, 'dauna');

        await page.goto('/reparatii-prin-asigurare/solicitare');
        await expect(page.locator('form[data-pg-form="dauna-auto"]')).toHaveClass(/is-enhanced/);

        await next(page);
        await expect(page.locator('[data-pg-summary]')).toBeVisible();
        await page.locator('[name="last_name"]').fill('Testescu');
        await page.locator('[name="first_name"]').fill('Mihai');
        await page.locator('[name="email"]').fill(email);
        await page.locator('[name="phone"]').fill('0722 000 222');
        await page.locator('[name="car_make"]').fill('Dacia');
        await page.locator('[name="car_model"]').fill('Logan');
        await page.locator('[name="car_plate"]').fill(testInfo.project.name === 'mobile' ? 'IF 01 TST' : 'TM 02 TST');
        await page.locator('[name="vin"]').fill('123'); // invalid VIN is reported, then cleared (optional field)
        await next(page);
        await expect(field(page, 'vin').locator('[data-pg-error]')).toContainText('17 caractere');
        await page.locator('[name="vin"]').fill('');
        await next(page);

        // Conditional fields: insurer + claim number only when a claim file is open.
        await expect(field(page, 'insurer')).toBeHidden();
        await page.locator('[name="claim_open"]').selectOption('Da');
        await expect(field(page, 'insurer')).toBeVisible();
        await expect(field(page, 'claim_number')).toBeVisible();
        await page.locator('[name="insurer"]').fill('Asigurator de test');
        await page.locator('[name="claim_open"]').selectOption('Nu');
        await expect(field(page, 'insurer')).toBeHidden();
        await expect(page.locator('[name="insurer"]')).toBeDisabled();
        await expect(page.locator('[name="insurer"]')).toHaveValue('');
        await page.locator('[name="claim_open"]').selectOption('Da');
        await page.locator('[name="claim_number"]').fill('TEST-0001');
        await shot(page, testInfo, 'dauna-2-conditional');

        await field(page, 'damage_area').getByText('Față', { exact: true }).click();
        await page.locator('[name="drivable"]').selectOption('Da');
        await field(page, 'insurance_type').getByText('CASCO', { exact: true }).click();
        await page.locator('[name="damage_desc"]').fill('Test automat: lovitură bară față.');
        await next(page);

        await field(page, 'request_type').getByText('Programare reparație', { exact: true }).click();
        await page.locator('[name="time_window"]').selectOption({ index: 1 });
        await page.locator('[name="urgent"]').selectOption('Nu');
        await page.locator('[name="gdpr"]').check();

        // Two photos are not enough.
        await field(page, 'photos').locator('[data-pg-upload-input]').setInputFiles([await photo(browser, 4), await photo(browser, 5)]);
        await expect(uploaded(page, 'photos')).toHaveCount(2, { timeout: 30000 });
        await page.locator('[data-pg-submit]').click();
        await expect(field(page, 'photos').locator('[data-pg-error]')).toContainText('cel puțin 3');
        await expect(page).toHaveURL(/reparatii-prin-asigurare/);
        await shot(page, testInfo, 'dauna-3-minim-poze');

        await field(page, 'photos').locator('[data-pg-upload-input]').setInputFiles(await photo(browser, 6));
        await expect(uploaded(page, 'photos')).toHaveCount(3, { timeout: 30000 });
        await page.locator('[data-pg-submit]').click();
        await page.waitForURL('**/solicitare-trimisa');
        const reference = (await page.getByTestId('request-reference').innerText()).trim();
        expect(reference).toMatch(/^PG-C-\d{4}-\d{6}$/);
        await shot(page, testInfo, 'dauna-4-succes');

        const [submission] = query('select * from form_submissions where reference = ?', [reference]);
        const [lead] = query('select type, via_insurance from leads where id = ?', [submission.lead_id]);
        expect(lead.type).toBe('claim');
        expect(Number(lead.via_insurance)).toBe(1);
        const payload = JSON.parse(submission.payload);
        expect(payload.claim_number).toBe('TEST-0001');
        expect(query('select count(*) as n from claims')[0].n).toBe(0); // no Claim record is pre-created
        expect(query("select count(*) as n from attachments where attachable_id = ? and attachable_type like '%ead'", [submission.lead_id])[0].n).toBe(3);
    });
});

test.describe('Fără JavaScript', () => {
    test.use({ javaScriptEnabled: false });

    test('quote form works as a plain HTML form', async ({ page, browser }, testInfo) => {
        test.skip(testInfo.project.name !== 'desktop', 'one run is enough');
        const email = unique(testInfo, 'nojs');

        await page.goto('/cerere-oferta');
        await expect(page.locator('[data-pg-step]:visible')).toHaveCount(4); // all steps stacked
        await page.locator('[data-pg-field="services"]').getByText('Mecanică', { exact: true }).click();
        await page.locator('[name="car_doc"]').setInputFiles(await registrationDocument(browser, 'B 123 ABC', 'WVWZZZ1JZXW000001'));
        await page.locator('[name="car_plate"]').fill('SB 77 NJS');
        await page.locator('[name="request_desc"]').fill('Test automat fără JavaScript.');
        await page.locator('[name="last_name"]').fill('Testescu');
        await page.locator('[name="first_name"]').fill('Ioana');
        await page.locator('[name="email"]').fill(email);
        await page.locator('[name="gdpr"]').check();
        await page.waitForTimeout(3500); // the signed time-trap needs a human-like delay
        await page.locator('[data-pg-submit]').click();
        await page.waitForURL('**/solicitare-trimisa');
        const reference = (await page.getByTestId('request-reference').innerText()).trim();
        const [submission] = query('select lead_id from form_submissions where reference = ?', [reference]);
        expect(submission.lead_id).toBeTruthy();
        await shot(page, testInfo, 'oferta-fara-js-succes');
    });
});
