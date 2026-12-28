import { readFileSync, statSync } from 'node:fs';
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

for (const [key, entry] of Object.entries(manifest)) {
    if (!entry.isEntry) continue;
    if (entry.file.endsWith('.js')) check(key + ' (gzip)', compressedSize(key), 25_000);
    if (entry.file.endsWith('.css')) check(key + ' (gzip)', compressedSize(key), 13_000);
}

const limits = { 640: 100_000, 960: 200_000, 1280: 350_000, 1920: 350_000 };
for (const [width, limit] of Object.entries(limits)) {
    for (const format of ['avif', 'webp']) {
        const path = `public/images/writing-${width}.${format}`;
        check(path, statSync(path).size, limit);
    }
}
