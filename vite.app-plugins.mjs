/*
 * Build plugins shared by the per-app vite configs. Each takes whatever app-specific
 * input it needs so the same code can serve iris, retina and anything added later.
 */

import fs from "node:fs";
import path from "node:path";
import rtlcss from "rtlcss";

/*
 * The lang/*.json files hold translations for every app (grp backoffice included).
 * An app only ever looks up keys that exist as string literals in the modules its own
 * entries reach (dynamic trans(data) keys are backend data with no entries in the lang
 * files), so its locale chunks keep only those keys. Walking the import graph rather than
 * all of resources/js keeps the other apps' keys out. Runs in both client and ssr builds
 * of a config, keeping hydration consistent.
 */
export const langFilter = (moduleGraph, extraKeys = () => []) => {
    let usedKeys = null;

    const collectSourceStrings = () => {
        const strings = new Set();
        const stringLiteral = /(['"`])((?:\\.|(?!\1).)*?)\1/g;
        /*
         * :label="ctrans('Some key')" is captured as "ctrans('Some key')"
         * now :label="ctrans('Some key')" is captured as "Some key"
         */
        const collect = (code) => {
            for (const match of code.matchAll(stringLiteral)) {
                const value = match[2].replace(/\\'/g, "'").replace(/\\"/g, '"');
                if (!value || value.length > 500 || strings.has(value)) {
                    continue;
                }
                strings.add(value);
                collect(match[2]);
                if (value !== match[2]) {
                    collect(value);
                }
            }
        };
        for (const file of moduleGraph.collectModules()) {
            if (fs.existsSync(file)) {
                collect(fs.readFileSync(file, "utf8"));
            }
        }
        for (const key of extraKeys()) {
            strings.add(key);
        }

        return strings;
    };

    return {
        name: "app-lang-filter",
        enforce: "pre",
        transform(code, id) {
            if (!/\/lang\/[A-Za-z-]+\.json$/.test(id)) {
                return null;
            }
            usedKeys ??= collectSourceStrings();
            const full = JSON.parse(code);
            const kept = Object.fromEntries(
                Object.entries(full).filter(
                    ([key, value]) => usedKeys.has(key) && typeof value === "string" && value.trim() !== ""
                )
            );

            return { code: JSON.stringify(kept), map: null };
        },
    };
};

/*
 * @fal/@fas/@far/@fad each resolve to one index.es.js holding the whole pack, so rollup
 * hoists that single module into the entry chunk along with every icon used anywhere in
 * the app. The packs also ship one file per icon: importing those instead lets each icon
 * land only in the chunks that use it. Names with no matching file (IconDefinition and
 * other types) stay on the pack import for esbuild to drop with the rest of the types,
 * and replacements keep the statement's line count so the sourcemaps still line up.
 *
 * Build only: the per-icon files are commonjs, converted by the build.commonjsOptions
 * that each config pairs with this plugin, but served raw by the dev server, which keeps
 * the already esm pack import instead.
 */
export const faPerIconImports = () => {
    const ICON_PACK_DIRS = {
        "@fal": "private/fa/pro-light-svg-icons",
        "@fas": "private/fa/pro-solid-svg-icons",
        "@far": "private/fa/pro-regular-svg-icons",
        "@fad": "private/fa/pro-duotone-svg-icons"
    };
    const PACK_IMPORT = /import\s+\{([^}]*)\}\s*from\s*(["'])(@fa[lsrd])\2\s*;?/g;
    const HAS_PACK_IMPORT = /from\s*["']@fa[lsrd]["']/;
    const SOURCE_MODULE = /\/resources\/js\/.+\.(vue|ts|js)(\?|$)/;

    const iconModuleExists = (pack, name) =>
        /^fa[A-Z0-9]/.test(name)
        && fs.existsSync(path.resolve(process.cwd(), ICON_PACK_DIRS[pack], `${name}.js`));

    return {
        name: "fa-per-icon-imports",
        enforce: "pre",
        apply: "build",
        transform(code, id) {
            if (!SOURCE_MODULE.test(id) || !HAS_PACK_IMPORT.test(code)) {
                return null;
            }
            const rewritten = code.replace(PACK_IMPORT, (statement, specifiers, _quote, pack) => {
                const perIconImports = [];
                const keptOnPack = [];
                for (const specifier of specifiers.split(",")) {
                    const trimmed = specifier.trim();
                    if (!trimmed) {
                        continue;
                    }
                    const [name, alias] = trimmed.split(/\s+as\s+/).map((part) => part.trim());
                    if (iconModuleExists(pack, name)) {
                        perIconImports.push(`import { ${name}${alias ? ` as ${alias}` : ""} } from "${pack}/${name}";`);
                    } else {
                        keptOnPack.push(trimmed);
                    }
                }
                if (!perIconImports.length) {
                    return statement;
                }
                if (keptOnPack.length) {
                    perIconImports.push(`import { ${keptOnPack.join(", ")} } from "${pack}";`);
                }

                return perIconImports.join("") + "\n".repeat((statement.match(/\n/g) ?? []).length);
            });

            return { code: rewritten, map: null };
        },
    };
};

/*
 * The per-icon files live outside node_modules, which is the only place rollup converts
 * commonjs by default, so faPerIconImports needs this alongside it. CI links private/fa to a
 * shared artifacts/fa checkout and rollup matches the resolved real path, so the pattern keys
 * on the pack directory names rather than on private/fa.
 */
export const FA_COMMONJS_OPTIONS = {
    include: [/node_modules/, /[\\/]fa[\\/]pro-[a-z]+-svg-icons[\\/]/]
};

/*
 * manualChunks giving each npm package one shared chunk, which keeps its hash across deploys,
 * but only for the modules the entry imports statically: those load on every page anyway. A
 * module only pages use is left to rollup, which puts it with the pages that use it. One chunk
 * per whole package made the first load carry what any page used from it (every date-fns
 * locale, the datatable and datepicker styles) as soon as the layout used any part of it.
 */
// A date language only reached through import() must stay out of the one-chunk-per-package date-fns file every page downloads.
export const isOnDemandDateLocale = (id, { getModuleInfo }) => {
    const [, folder, locale] = id.match(/^(.*node_modules\/date-fns\/locale\/)([^/.]+)(?:\/|\.js$)/) ?? [];
    const info = locale && locale !== "_lib" ? getModuleInfo(`${folder}${locale}.js`) : null;

    return !!info && info.importers.length === 0 && info.dynamicImporters.length > 0;
};

export const startUpVendorChunks = (excluded = []) => {
    let loadedOnStart = null;

    const walkFromEntries = ({ getModuleIds, getModuleInfo }) => {
        loadedOnStart = new Set();
        const pending = [...getModuleIds()].filter((id) => getModuleInfo(id)?.isEntry);
        while (pending.length) {
            const id = pending.pop();
            if (!loadedOnStart.has(id)) {
                loadedOnStart.add(id);
                pending.push(...(getModuleInfo(id)?.importedIds ?? []));
            }
        }
    };

    return (id, meta) => {
        if (!id.includes("node_modules") || excluded.some((part) => id.includes(part))) {
            return undefined;
        }
        if (loadedOnStart === null) {
            walkFromEntries(meta);
        }

        return loadedOnStart.has(id) ? id.split("node_modules/")[1].split("/")[0] : undefined;
    };
};

/*
 * Strings the server sends untranslated, which the browser may ctrans() on arrival: every
 * quoted string in app/ that is not already inside __() (those reach the browser translated).
 * grp shows such labels from props (enum labels, column titles), so its language files keep
 * them; a Slovak page would otherwise show "Parcel" or "Audit" in English (INI-145).
 */
export const serverPlainStrings = (directory = "app") => () => {
    const strings = new Set();
    const quoted = /(__\(\s*)?(['"])((?:\\.|(?!\2).)*?)\2/g;
    const visit = (dir) => {
        for (const entry of fs.readdirSync(dir, { withFileTypes: true })) {
            const file = path.join(dir, entry.name);
            if (entry.isDirectory()) {
                visit(file);
            } else if (entry.name.endsWith(".php")) {
                for (const match of fs.readFileSync(file, "utf8").matchAll(quoted)) {
                    if (!match[1]) {
                        strings.add(match[3].replace(/\\'/g, "'"));
                    }
                }
            }
        }
    };
    visit(path.resolve(process.cwd(), directory));

    return strings;
};

/*
 * English labels are their own keys, and ctrans falls back to the key, so lang/en.json only
 * matters where an entry says something else: 32 of 25k entries in Oct 2026. Shipping just
 * those spares every English page load parsing the whole 1.9 MB file (INI-145).
 */
export const englishOverridesOnly = () => ({
    name: "english-overrides-only",
    enforce: "pre",
    transform(code, id) {
        if (!/\/lang\/en\.json$/.test(id)) {
            return null;
        }
        const overrides = Object.fromEntries(
            Object.entries(JSON.parse(code)).filter(([key, value]) => key !== value)
        );

        return { code: JSON.stringify(overrides), map: null };
    },
});

export const withSharedLangFiles = (plugin) => {
    if (process.env.LANG_FILES_PREGENERATED) {
        delete plugin.buildStart;
        delete plugin.buildEnd;
    }

    return plugin;
};

export const mediapipeVisionWasm = () => {
    const sourceDirectory = path.resolve(process.cwd(), "node_modules/@mediapipe/tasks-vision/wasm");
    const version = JSON.parse(fs.readFileSync(path.resolve(sourceDirectory, "../package.json"), "utf8")).version;
    const files = ["vision_wasm_internal.js", "vision_wasm_internal.wasm", "vision_wasm_nosimd_internal.js", "vision_wasm_nosimd_internal.wasm"];
    const buildFolder = `mediapipe-vision-${version}`;
    const devPath = "/@aiku/mediapipe-vision";
    const virtualId = "virtual:mediapipe-vision";
    let isServe = false;
    let isSsr = false;

    return {
        name: "mediapipe-vision-wasm",
        configResolved(config) {
            isServe = config.command === "serve";
            isSsr = !!config.build.ssr;
        },
        resolveId(id) {
            return id === virtualId ? "\0" + virtualId : null;
        },
        load(id) {
            if (id !== "\0" + virtualId) {
                return null;
            }
            const folder = isServe ? devPath : `./${buildFolder}`;

            return `const folder = ${JSON.stringify(folder)};\nexport const mediapipeVisionWasmDirectory = new URL(folder, import.meta.url).href;\n`;
        },
        configureServer(server) {
            server.middlewares.use(devPath, (request, response, next) => {
                const file = (request.url ?? "").split("?")[0].replace(/^\//, "");
                if (!files.includes(file)) {
                    return next();
                }
                response.setHeader("Content-Type", file.endsWith(".wasm") ? "application/wasm" : "text/javascript");
                response.setHeader("Access-Control-Allow-Origin", "*");
                fs.createReadStream(path.join(sourceDirectory, file)).pipe(response);
            });
        },
        generateBundle() {
            if (isSsr) {
                return;
            }
            for (const file of files) {
                this.emitFile({ type: "asset", fileName: `assets/${buildFolder}/${file}`, source: fs.readFileSync(path.join(sourceDirectory, file)) });
            }
        },
    };
};

/*
 * Right-to-left languages (Arabic, INI-790) load a mirrored twin of every stylesheet:
 * x.css -> x.rtl.css, every left/right rule flipped. The twins are written beside the
 * finished files once the bundle is on disk, so the manifest and every file the other
 * languages load stay byte for byte what they were. The page picks the twins itself
 * (resources/views/partials/rtl-stylesheets.blade.php).
 */
// Tailwind keeps sideways moves, turns and slants in custom properties, which rtlcss leaves alone.
const mirrorTailwindTransforms = (css) =>
    css.replace(/(--tw-(?:translate-x|rotate|skew-x):\s*)([^;}]+)/g, (declaration, property, value) => {
        const amount = value.trim();
        if (/^-?0[a-z%]*$/.test(amount)) {
            return declaration;
        }
        if (amount.startsWith("-")) {
            return property + amount.slice(1);
        }
        return property + (/^[\d.]/.test(amount) ? `-${amount}` : `calc(-1 * (${amount}))`);
    });

export const rtlStylesheetTwins = () => {
    let isSsrBuild = false;

    return {
        name: "rtl-stylesheet-twins",
        apply: "build",
        configResolved(config) {
            isSsrBuild = Boolean(config.build.ssr);
        },
        writeBundle(options, bundle) {
            if (isSsrBuild) {
                return;
            }
            for (const fileName of Object.keys(bundle)) {
                if (fileName.endsWith(".css")) {
                    const file = path.join(options.dir, fileName);
                    fs.writeFileSync(file.replace(/\.css$/, ".rtl.css"), mirrorTailwindTransforms(rtlcss.process(fs.readFileSync(file, "utf8"))));
                }
            }
        },
    };
};
