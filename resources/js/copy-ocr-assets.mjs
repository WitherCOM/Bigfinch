/**
 * Copies the client side OCR engine (Tesseract.js) and its language data from node_modules into
 * public/js/vendor/tesseract, where the quick-add PWA and its service worker serve them from.
 * Runs on `npm install` (postinstall); the output is git ignored.
 *
 * Another language = another `@tesseract.js-data/<code>` devDependency, it is picked up automatically.
 */
import { copyFileSync, existsSync, mkdirSync, readdirSync, rmSync } from 'node:fs';
import { dirname, join, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

const root = resolve(dirname(fileURLToPath(import.meta.url)), '../..');
const modules = join(root, 'node_modules');
const target = join(root, 'public/js/vendor/tesseract');

const engine = join(modules, 'tesseract.js');
const core = [join(modules, 'tesseract.js-core'), join(engine, 'node_modules/tesseract.js-core')].find(existsSync);

if (!existsSync(engine) || !core) {
    throw new Error('tesseract.js or tesseract.js-core is not installed, run npm install first.');
}

const copy = (from, to) => {
    mkdirSync(dirname(to), { recursive: true });
    copyFileSync(from, to);
};

rmSync(target, { recursive: true, force: true });

for (const file of ['tesseract.min.js', 'tesseract.min.js.LICENSE.txt', 'worker.min.js', 'worker.min.js.LICENSE.txt']) {
    copy(join(engine, 'dist', file), join(target, file));
}
copy(join(engine, 'LICENSE.md'), join(target, 'LICENSE-tesseract.js.md'));
copy(join(core, 'LICENSE'), join(target, 'LICENSE-tesseract.js-core'));

// Compact (int quantised) models, about 3 MB per language.

// Only the LSTM builds are needed, the engine picks the best one the browser supports.
for (const file of readdirSync(core).filter((name) => /^tesseract-core.*-lstm\.wasm\.js$/.test(name))) {
    copy(join(core, file), join(target, 'core', file));
}

const dataRoot = join(modules, '@tesseract.js-data');
const languages = existsSync(dataRoot) ? readdirSync(dataRoot) : [];

for (const language of languages) {
    const file = `${language}.traineddata.gz`;
    copy(join(dataRoot, language, '4.0.0_best_int', file), join(target, 'lang', file));
}

console.log(`OCR assets copied to ${target} (${languages.join(', ') || 'no languages'})`);
