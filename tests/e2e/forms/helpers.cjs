// Helpers: synthetic images rendered by the browser itself (no real documents, no fixtures in the repo)
// and read-only database checks through PHP's PDO (the app's own runtime, no extra node modules).
const { execFileSync } = require('node:child_process');
const fs = require('node:fs');
const path = require('node:path');

const WORK = process.env.E2E_WORKDIR || '/tmp/pg-forms-e2e';
const SCREENS = process.env.E2E_SCREENS || path.join(__dirname, '..', '..', '..', 'docs', 'internal', 'screens', 'forms');

/** Renders HTML to a PNG file and returns its path. */
async function renderImage(browser, name, html, size = { width: 1200, height: 800 }) {
    const file = path.join(WORK, name);
    if (fs.existsSync(file)) return file;
    const context = await browser.newContext({ viewport: size, deviceScaleFactor: 1 });
    const page = await context.newPage();
    await page.setContent(`<body style="margin:0;background:#fff;font-family:Arial,Helvetica,sans-serif">${html}</body>`);
    await page.screenshot({ path: file, type: name.endsWith('.jpg') ? 'jpeg' : 'png', ...(name.endsWith('.jpg') ? { quality: 85 } : {}) });
    await context.close();
    return file;
}

/** A synthetic "registration document": invented plate and VIN in large print. Not a real document. */
const registrationDocument = (browser, plate = 'B 123 ABC', vin = 'WVWZZZ3CZ8E234567') =>
    renderImage(
        browser,
        `talon-sintetic-${plate.replace(/\s+/g, '')}-${vin}.png`,
        `<div style="padding:60px;font-size:64px;line-height:1.7;letter-spacing:1px;color:#000">
            <div>DOCUMENT DE TEST</div><div>${plate}</div><div>${vin}</div></div>`,
    );

/** A synthetic "damage photo": coloured shapes, different per index so the files are not identical. */
const photo = (browser, index) =>
    renderImage(
        browser,
        `poza-${index}.jpg`,
        `<div style="width:2400px;height:1600px;background:linear-gradient(${index * 47}deg,#3a5f8a,#c9d2d9)">
            <div style="position:absolute;left:${200 + index * 130}px;top:300px;width:900px;height:600px;border-radius:40px;background:#8a1f1f"></div>
            <div style="position:absolute;left:80px;top:80px;font-size:120px;color:#fff">Foto ${index}</div></div>`,
        { width: 2400, height: 1600 },
    );

/** Runs one read-only SQL query against the E2E database; returns rows as objects. */
function query(sql, params = []) {
    const code = `
        $pdo = new PDO('sqlite:' . getenv('E2E_DB'));
        $stmt = $pdo->prepare($argv[1]);
        $stmt->execute(json_decode($argv[2], true));
        echo json_encode($stmt->fetchAll(PDO::FETCH_ASSOC));`;
    return JSON.parse(execFileSync('php', ['-r', code, '--', sql, JSON.stringify(params)], { encoding: 'utf8' }));
}

const shot = (page, testInfo, name) =>
    page.screenshot({ path: path.join(SCREENS, `${testInfo.project.name}-${name}.png`), fullPage: true });

module.exports = { registrationDocument, photo, query, shot };
