/*
 * Writes <file>.br (Brotli quality 11) beside every .js, .css, .svg and .json file in the given
 * folders, so nginx (brotli_static) can send it instead of leaving Cloudflare to compress the plain
 * file at a low level on every cache fill.
 * Usage (deploy, after the frontend build): UV_THREADPOOL_SIZE=$(nproc) node deploy/precompress-assets.mjs public/grp/assets ...
 * A file whose .br is not older than it is left alone. Each .br is written under another name and
 * renamed, so a run that is killed never leaves half a file for nginx to send.
 */

import fs from "node:fs";
import path from "node:path";
import zlib from "node:zlib";
import { promisify } from "node:util";

const brotli = promisify(zlib.brotliCompress);
const compressible = /\.(js|css|svg|json)$/;
const parallelFiles = Number(process.env.UV_THREADPOOL_SIZE) || 4;

const needsCompressing = (file) => {
    const compressed = fs.statSync(`${file}.br`, { throwIfNoEntry: false });

    return !compressed || compressed.mtimeMs < fs.statSync(file).mtimeMs;
};

const asked = process.argv.slice(2);
const folders = asked.filter((folder) => fs.existsSync(folder));
for (const missing of asked.filter((folder) => !folders.includes(folder))) {
    console.warn(`precompress-assets: no folder ${missing}`);
}
const files = folders.flatMap((folder) =>
    fs.readdirSync(folder, { recursive: true })
        .filter((name) => compressible.test(name))
        .map((name) => path.join(folder, name))
);
const pending = files.filter(needsCompressing);

const started = Date.now();
let plainBytes = 0;
let compressedBytes = 0;

const compressNext = async () => {
    for (let file = pending.pop(); file; file = pending.pop()) {
        const plain = await fs.promises.readFile(file);
        const compressed = await brotli(plain, {
            params: {
                [zlib.constants.BROTLI_PARAM_QUALITY]: zlib.constants.BROTLI_MAX_QUALITY,
                [zlib.constants.BROTLI_PARAM_SIZE_HINT]: plain.length
            }
        });
        const unfinished = `${file}.br.${process.pid}.tmp`;
        await fs.promises.writeFile(unfinished, compressed);
        await fs.promises.rename(unfinished, `${file}.br`);
        plainBytes += plain.length;
        compressedBytes += compressed.length;
    }
};

const toCompress = pending.length;
await Promise.all(Array.from({ length: parallelFiles }, compressNext));

const megabytes = (bytes) => (bytes / 1048576).toFixed(1);
console.log(
    `precompress-assets: ${toCompress} of ${files.length} files in ${folders.length} folders compressed, `
    + `${megabytes(plainBytes)} MB -> ${megabytes(compressedBytes)} MB, ${((Date.now() - started) / 1000).toFixed(1)} s`
);
