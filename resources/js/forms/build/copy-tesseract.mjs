// Build step (chained in the npm "build" script, so it also runs where npm lifecycle hooks are disabled): copies the self-hosted OCR runtime into public/vendor/tesseract/.
// Nothing is fetched from a CDN at runtime; the browser loads these files only after a document photo is chosen.
import { copyFileSync, existsSync, mkdirSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const root = join(dirname(fileURLToPath(import.meta.url)), '..', '..', '..', '..');
const target = join(root, 'public', 'vendor', 'tesseract');

const files = [
    ['node_modules/tesseract.js/dist/worker.min.js', 'worker.min.js'],
    ['node_modules/tesseract.js/dist/worker.min.js.LICENSE.txt', 'worker.min.js.LICENSE.txt'],
    ['node_modules/tesseract.js-core/tesseract-core-lstm.wasm.js', 'tesseract-core-lstm.wasm.js'],
    ['node_modules/tesseract.js-core/tesseract-core-simd-lstm.wasm.js', 'tesseract-core-simd-lstm.wasm.js'],
    ['node_modules/tesseract.js-core/tesseract-core-relaxedsimd-lstm.wasm.js', 'tesseract-core-relaxedsimd-lstm.wasm.js'],
    ['node_modules/tesseract.js-core/LICENSE', 'LICENSE.tesseract-core.txt'],
    ['node_modules/@tesseract.js-data/eng/4.0.0_best_int/eng.traineddata.gz', 'lang/eng.traineddata.gz'],
];

let copied = 0;

for (const [from, to] of files) {
    const source = join(root, from);

    if (!existsSync(source)) {
        console.error(`[copy-tesseract] missing ${from} – run "npm ci" first`);
        process.exitCode = 1;
        continue;
    }

    const destination = join(target, to);
    mkdirSync(dirname(destination), { recursive: true });
    copyFileSync(source, destination);
    copied += 1;
}

console.log(`[copy-tesseract] ${copied}/${files.length} files → public/vendor/tesseract`);
