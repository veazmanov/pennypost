import { readFileSync, statSync, writeFileSync } from 'node:fs';
import { gzipSync } from 'node:zlib';

const manifest = JSON.parse(readFileSync('public/build/manifest.json', 'utf8'));

function check(label, bytes, limit) {
    const ok = bytes <= limit;
    console.log(`${ok ? 'OK' : 'OVER'}  ${label}: ${bytes.toLocaleString('en-US')} / ${limit.toLocaleString('en-US')} bytes`);
    if (!ok) process.exitCode = 1;
}

// Compress each request separately. Count a shared import only once per entry.
function compressedSize(key, seen = new Set()) {
    const { file, imports = [] } = manifest[key];
    if (seen.has(file)) return 0;
    seen.add(file);
    return gzipSync(readFileSync('public/build/' + file)).length
        + imports.reduce((sum, dependency) => sum + compressedSize(dependency, seen), 0);
}

const jsBudget = 25_000;
const cssBudget = 13_000;
for (const [key, entry] of Object.entries(manifest)) {
    if (!entry.isEntry) continue;
    if (entry.file.endsWith('.js')) check(key + ' (gzip)', compressedSize(key), jsBudget);
    if (entry.file.endsWith('.css')) check(key + ' (gzip)', compressedSize(key), cssBudget);
}

const paintingSizes = [];
const limits = { 640: 100_000, 960: 200_000, 1280: 350_000, 1920: 350_000 };
for (const [width, limit] of Object.entries(limits)) {
    for (const format of ['avif', 'webp']) {
        const path = `public/images/writing-${width}.${format}`;
        const bytes = statSync(path).size;
        paintingSizes.push(bytes);
        check(path, bytes, limit);
    }
}

// Faces used by the English About page. Recheck the browser requests if its typography changes.
const aboutFonts = [
    'et-book/et-book-roman-line-figures.woff2',
    'et-book/et-book-bold-line-figures.woff2',
    'et-book/et-book-display-italic-old-style-figures.woff2',
    'space-mono/space-mono-latin-400-normal.woff2',
];
const stats = {
    cssGzip: compressedSize('resources/css/app.css'),
    fonts: aboutFonts.reduce((sum, font) => sum + statSync('public/build/' + manifest['resources/fonts/' + font].file).size, 0),
    paintingMin: Math.min(...paintingSizes),
    paintingMax: Math.max(...paintingSizes),
    cssBudget,
    jsBudget,
};

if (!process.exitCode) {
    writeFileSync('public/build/about-stats.json', JSON.stringify(stats, null, 2) + '\n');
}
