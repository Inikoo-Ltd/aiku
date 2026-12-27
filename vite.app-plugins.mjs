/*
 * Build plugins shared by the per-app vite configs. Each takes whatever app-specific
 * input it needs so the same code can serve iris, retina and anything added later.
 */

import fs from "node:fs";
import { createRequire } from "node:module";
import path from "node:path";
import postcss from "postcss";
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
 * Build only: the per-icon files are commonjs, which the bundler converts but the dev server
 * serves raw, so it keeps the already esm pack import instead.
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

export const BROWSER_TARGET = ["es2020", "edge88", "firefox78", "chrome87", "safari14"];

// A date language only reached through import() must stay out of the one-chunk-per-package date-fns file every page downloads.
export const isOnDemandDateLocale = (id, graph) => {
    const [, folder, locale] = id.match(/^(.*node_modules\/date-fns\/locale\/)([^/.]+)(?:\/|\.js$)/) ?? [];
    const info = locale && locale !== "_lib" ? graph.getModuleInfo(`${folder}${locale}.js`) : null;

    return !!info && info.importers.length === 0 && info.dynamicImporters.length > 0;
};

/*
 * Gives what loads on every page anyway its own files: one per npm package, which mostly keeps its hash
 * across deploys, and one for our own code and all styles, which then keep their import order.
 * A module only pages use is left to the bundler, which puts it with the pages that use it,
 * unless pagePackages asks for one file per whole package there too. For the back office that
 * made the first load carry what any page used from a package (every date-fns locale, the
 * datatable and datepicker styles) as soon as the layout used any part of it.
 * An app with more than one entry names them, the main one first: what they share gets files of
 * its own, so that the small window of a second entry does not download the main app's start-up.
 * The main entry must then import app.css first, or Tailwind loads after the component styles.
 */
export const startUpChunks = ({ excluded = [], pagePackages = false, entries = [] } = {}) => {
    let loadedByEntry = null;
    const loadedBy = (entry, graph) => {
        const loaded = new Set([path.resolve(process.cwd(), entry)]);
        for (const id of loaded) {
            graph.getModuleInfo(id)?.importedIds.forEach((imported) => loaded.add(imported));
        }

        return loaded;
    };
    const entriesLoading = (id, graph) => {
        loadedByEntry ??= entries.map((entry) => loadedBy(entry, graph));

        return loadedByEntry.map((loaded) => loaded.has(id));
    };
    const isExcluded = (id) => excluded.some((part) => id.includes(part));
    const packageName = (id) => id.split("node_modules/")[1]?.split("/")[0];
    const nameOnStart = (id, graph) => {
        if (isExcluded(id) || graph.getModuleInfo(id)?.isEntry || entriesLoading(id, graph)[0] === false) {
            return null;
        }

        return id.endsWith(".css") ? "start-up" : packageName(id) ?? "start-up";
    };
    const nameOnEveryStart = (id, graph) => {
        const name = entriesLoading(id, graph).every(Boolean) ? nameOnStart(id, graph) : null;

        return name && `${name}-shared`;
    };
    const nameOnPages = (id, graph) => isExcluded(id) || isOnDemandDateLocale(id, graph) ? null : packageName(id);

    return {
        groups: [
            ...(entries.length > 1 ? [{ name: nameOnEveryStart, tags: ["$initial"], priority: 2 }] : []),
            { name: nameOnStart, tags: ["$initial"], priority: 1 },
            ...(pagePackages ? [{ name: nameOnPages }] : [])
        ]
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

/*
 * Dark view of the back office (INI-791). tailwind.grp.config.js writes every colour with its
 * light and its dark value, rgb(var(--_l,<light>)var(--_d,<dark>)/<alpha>), which makes the
 * stylesheet bigger and slower to apply for every page, dark or not. So the build keeps what
 * it wrote as x.night.css and puts back in x.css what Tailwind itself would have written:
 * the light value alone, and no rule that needs html.dark. A light page loads the same
 * stylesheet as before the dark view existed; only a dark page loads the twins
 * (resources/views/app-grp.blade.php for the first paint, useAppearance.ts afterwards).
 * Must come after rtlStylesheetTwins in a config: the right-to-left twins are made from the
 * stylesheet that still carries both values, so a right-to-left page can be dark as it is.
 */
const TWO_VALUES = /rgb\(var\(--_l,\s*(\d+) (\d+) (\d+)\)\s*var\(--_d,[^()]*\)\s*\/\s*((?:[^()]|\([^()]*\))*)\)/g;
const SWITCHES = new Set(["--_l", "--_d", "--_zl", "--_zd"]);
const TONES = "canvas|subtle|fill-strong|fill|line-strong|line|ink-body|ink-soft|ink-faint|ink";
const TONE_WITH_LIGHT_VALUE = new RegExp(`(?<!\\[[^\\s[\\]]*)var\\(--tone-(?:${TONES})\\s*,\\s*((?:[^()]|\\([^()]*\\))*)\\)`, "g");
const INK_WITH_LIGHT_VALUE = /(?<!\[[^\s[\]]*)var\(--theme-color-\d-ink\s*,\s*((?:[^()]|\([^()]*\))*)\)/g;
const lightValueOnly = (value) => value.replace(TONE_WITH_LIGHT_VALUE, (wrapped, light) => light.trim()).replace(INK_WITH_LIGHT_VALUE, (wrapped, light) => light.trim());
const LEFT_OVER = new RegExp(`--_(?:l|d|zl|zd)\\b|var\\(--tone-(?:${TONES})\\s*\\)`);

const hexPair = (amount) => Math.round(amount).toString(16).padStart(2, "0");

/* The notation the same colour has when Tailwind writes it alone: the minifier turns a plain
 * alpha into hex and leaves a custom property as it finds it. */
const lightValue = (isCustomProperty) => (both, red, green, blue, alpha) => {
    const amount = /^[\d.]+%?$/.test(alpha) ? parseFloat(alpha) / (alpha.endsWith("%") ? 100 : 1) : null;
    if (amount === null || (isCustomProperty && amount !== 1)) {
        return `rgb(${red} ${green} ${blue}${isCustomProperty ? " / " : "/"}${alpha})`;
    }
    const pairs = [red, green, blue, ...(amount === 1 ? [] : [amount * 255])].map(hexPair);

    return `#${pairs.every((pair) => pair[0] === pair[1]) ? pairs.map((pair) => pair[0]).join("") : pairs.join("")}`;
};

/* :not(), :has() and a list of alternatives prove nothing, so they are dropped before looking;
 * a rule kept by mistake only costs bytes, one dropped by mistake would change a light page. */
const needsDark = (selector) => {
    let rest = selector;
    for (let reduced; (reduced = rest.replace(/:([\w-]+)\(([^()]*)\)/, (pseudo, name, inner) => ((name === "is" || name === "where") && !inner.includes(",") ? ` ${inner} ` : " "))) !== rest;) {
        rest = reduced;
    }

    return /(^|[^\\])\.dark(?![\w\\-])/.test(rest);
};

export const lightStylesheet = (css) => {
    const root = postcss.parse(css);
    root.walkRules((rule) => {
        if (rule.selectors.every(needsDark)) {
            rule.remove();
        }
    });
    root.walkDecls((declaration) => {
        if (SWITCHES.has(declaration.prop)) {
            declaration.remove();
        } else if (/--_l|--tone-|-ink\b/.test(declaration.value)) {
            declaration.value = lightValueOnly(declaration.value.replace(TWO_VALUES, lightValue(declaration.prop.startsWith("--"))));
        }
    });
    for (let emptied = true; emptied;) {
        emptied = false;
        root.walk((node) => {
            if ((node.type === "rule" || node.type === "atrule") && node.nodes && node.nodes.length === 0) {
                node.remove();
                emptied = true;
            }
        });
    }
    const light = root.toString();
    if (LEFT_OVER.test(light)) {
        throw new Error("night-stylesheet-twins: a colour kept both its values, or a --tone-* variable has no light value (write var(--tone-line, #e5e7eb)), so light pages would show it wrong. The build is stopped; see lightStylesheet in vite.app-plugins.mjs.");
    }

    return light;
};

export const nightStylesheetTwins = () => {
    let isSsrBuild = false;

    return {
        name: "night-stylesheet-twins",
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
                    const night = fs.readFileSync(file, "utf8");
                    fs.writeFileSync(file.replace(/\.css$/, ".night.css"), night);
                    fs.writeFileSync(file, lightStylesheet(night));
                }
            }
        },
    };
};

/*
 * The dark view is the back office's alone (INI-791), but the back office shares components
 * with the shops, the customer area and the widgets. Their builds read those files without it,
 * so that what they ship is what they shipped before it existed: no night: class and no zone
 * class, a tone or an ink as the light value written with it, themeInk() as the colour it was
 * given, and isDark as false with its dark branch cut where the cut cannot change the meaning.
 * isDark used any other way than isDark.value or "isDark ? dark : light" is left whole, import
 * included. An import that goes leaves its line empty, so the source maps still point at the
 * right line. A <style> block asked for on its own, as a hot update does, is read the way its
 * component was, or the names Vue gives its v-bind() values would no longer match.
 *
 * It is text that is rewritten, in every file of every customer app, so each rule leaves alone
 * what it cannot be sure of: night:… goes only when it is a class the back office's Tailwind
 * writes a rule for (an object key, an event name or a sentence with "night:" in it stays), a
 * tone inside a Tailwind class stays because Tailwind reads the file as written and the class
 * and its rule must keep the same name, a method called themeInk on something else stays, and
 * a dark branch is cut only where the whole condition is isDark.
 */
const NIGHT_TOKEN = "night:(?:\\[[^\\s\\]]*\\]|[^\\s\"'`;[\\]])+";
const NIGHT_CLASS = new RegExp(`[ \\t]${NIGHT_TOKEN}|(?<=^|["'\`\\n])${NIGHT_TOKEN}[ \\t]?`, "g");
let backOfficeClasses;
const isBackOfficeClass = (name) => {
    if (!backOfficeClasses) {
        const require = createRequire(import.meta.url);
        backOfficeClasses = require("tailwindcss/lib/lib/setupContextUtils").createContext(require("tailwindcss/resolveConfig")(require("./tailwind.grp.config.js")));
    }

    return backOfficeClasses.getClassOrder([name])[0][1] !== null;
};
const withoutNightClasses = (text) => text.replace(NIGHT_CLASS, (found) => (isBackOfficeClass(found.trim()) ? "" : found));
const ZONE_CLASS = /[ \t](?:tone-light|tone-dark|authored)(?=$|[\s'`])|(?<=^|['`\n])(?:tone-light|tone-dark|authored)(?:[ \t]|(?=$|['`]))/g;
const CLASS_ATTRIBUTE = /(\s:?class=")([^"]*)"/g;
const THEME_INK = /(?<![.\w$])themeInk\(([^(),]+)(?:,\s*[\d.]+)?\)/g;
const THEME_INK_IMPORT = /^[ \t]*import \{ themeInk \} from ["'][^"']*\/useNavigationTheme(?:\.ts)?["'];?[ \t]*$/m;
const IS_DARK_IMPORT = /^[ \t]*import \{ isDark(?: as (\w+))? \} from ["'][^"']*\/isDark(?:\.ts)?["'];?[ \t]*$/m;
const DARK_BRANCH = /(?<=(?:[(:,{"`]|(?<![=!<>])=|\$\{|=>|\breturn)\s*)false \? (?:'[^'\n]*'|"[^"\n]*"|[\w.]+\((?:[^()\n]|\([^()\n]*\))*\)) : /g;
const QUOTED_IN_TEMPLATE = /\$\{'([^'`${}\n]*)'\}|\$\{"([^"`${}\n]*)"\}/g;

export const withoutDarkView = () => ({
    name: "without-dark-view",
    enforce: "pre",
    transform(code, id) {
        const [file, query] = id.split("?");
        const isStyleBlock = query !== undefined && /(?:^|&)vue&type=style\b/.test(query);
        if (!/\/resources\/(?:js|css)\/.+\.(?:vue|ts|js|css)$/.test(file) || (query !== undefined && !isStyleBlock && !file.endsWith(".css"))) {
            return null;
        }
        const component = isStyleBlock ? fs.readFileSync(file, "utf8") : code;
        const isDark = component.match(IS_DARK_IMPORT)?.[1] ?? (IS_DARK_IMPORT.test(component) ? "isDark" : null);
        const isDarkCanGo = isDark !== null && !new RegExp(`(?<![.\\w$])${isDark}\\b(?!\\.value\\b| \\?)`).test(component.replace(IS_DARK_IMPORT, ""));
        let light = code
            .replace(CLASS_ATTRIBUTE, (attribute, opening, classes) => {
                const kept = withoutNightClasses(classes).replace(ZONE_CLASS, "");

                return kept.trim() === "" && kept !== classes && opening.trim() === 'class="' ? "" : `${opening}${kept}"`;
            });
        light = lightValueOnly(withoutNightClasses(light)).replace(THEME_INK, (call, colour) => (/^[\w$.?[\]]+$/.test(colour.trim()) ? colour.trim() : `(${colour})`));
        if (light.match(/\bthemeInk\b/g)?.length === 1) {
            light = light.replace(THEME_INK_IMPORT, "");
        }
        if (isDarkCanGo) {
            light = light
                .replace(IS_DARK_IMPORT, "")
                .replace(new RegExp(`(?<![.\\w$])${isDark}\\b(?:\\.value\\b)?`, "g"), "false")
                .replace(DARK_BRANCH, "")
                .replace(QUOTED_IN_TEMPLATE, "$1$2");
        }

        return light === code ? null : { code: light, map: null };
    },
});
