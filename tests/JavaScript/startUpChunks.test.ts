import assert from "node:assert/strict"
import test from "node:test"
import { existsSync, mkdtempSync, readdirSync, readFileSync, statSync, writeFileSync } from "node:fs"
import { tmpdir } from "node:os"
import { dirname, join, relative, resolve } from "node:path"
import { fileURLToPath } from "node:url"
import { isOnDemandDateLocale, langFilter, rtlStylesheetTwins, startUpChunks } from "../../vite.app-plugins.mjs"
import { lazyComponent } from "../../resources/js/Composables/lazyComponent.ts"

const graph = {
	getModuleInfo: (id: string) => ({ isEntry: ["/app/app-grp.js", "/app/app.css"].includes(id) }),
}

const excluded = ["sentry", "node_modules/primevue/"]

test("what every page loads gets one file per package and one for our own code", () => {
	const [onStart] = startUpChunks({ excluded }).groups

	assert.deepEqual(onStart.tags, ["$initial"])
	assert.equal(onStart.name("/app/node_modules/vue/index.js", graph), "vue")
	assert.equal(onStart.name("/app/node_modules/date-fns/format.mjs", graph), "date-fns")
	assert.equal(onStart.name("/app/Layout.vue", graph), "start-up")
	assert.equal(onStart.name("/app/node_modules/floating-vue/dist/style.css", graph), "start-up")
})

test("entries and excluded packages keep their own files", () => {
	const [onStart] = startUpChunks({ excluded }).groups

	assert.equal(onStart.name("/app/app-grp.js", graph), null)
	assert.equal(onStart.name("/app/app.css", graph), null)
	assert.equal(onStart.name("/app/node_modules/@sentry/vue/index.js", graph), null)
	assert.equal(onStart.name("/app/node_modules/primevue/dialog/index.mjs", graph), null)
})

test("packages only pages use are grouped only when asked, after the start-up ones", () => {
	assert.equal(startUpChunks({ excluded }).groups.length, 1)

	const [onStart, onPages] = startUpChunks({ excluded, pagePackages: true }).groups

	assert.ok(onStart.priority > (onPages.priority ?? 0))
	assert.equal(onPages.name("/app/node_modules/swiper/index.mjs", graph), "swiper")
	assert.equal(onPages.name("/app/node_modules/@sentry/vue/index.js", graph), null)
	assert.equal(onPages.name("/app/Page.vue", graph), undefined)

	const onDemandGraph = {
		info: { importers: [], dynamicImporters: ["/app/loadDateLocale.ts"] },
		getModuleInfo() {
			return this.info
		},
	}
	assert.equal(onPages.name("/app/node_modules/date-fns/locale/ar.js", onDemandGraph), null)
	assert.equal(onPages.name("/app/node_modules/date-fns/format.js", onDemandGraph), "date-fns")
})

test("a second entry shares files with the main one instead of loading its whole start-up", () => {
	const imports: Record<string, string[]> = {
		[resolve("main.js")]: ["/app/shared.ts", "/app/Layout.vue", "/app/node_modules/vue/index.js", "/app/node_modules/axios/index.js"],
		[resolve("notes.ts")]: ["/app/shared.ts", "/app/Notes.vue", "/app/node_modules/vue/index.js"],
	}
	const twoEntries = {
		getModuleInfo: (id: string) => ({ isEntry: id in imports, importedIds: imports[id] ?? [] }),
	}
	const [shared, onStart] = startUpChunks({ excluded, entries: ["main.js", "notes.ts"] }).groups

	assert.ok(shared.priority > onStart.priority)
	assert.equal(shared.name("/app/shared.ts", twoEntries), "start-up-shared")
	assert.equal(shared.name("/app/node_modules/vue/index.js", twoEntries), "vue-shared")
	assert.equal(shared.name("/app/Layout.vue", twoEntries), null)
	assert.equal(onStart.name("/app/Layout.vue", twoEntries), "start-up")
	assert.equal(onStart.name("/app/node_modules/axios/index.js", twoEntries), "axios")
	assert.equal(shared.name("/app/Notes.vue", twoEntries), null)
	assert.equal(onStart.name("/app/Notes.vue", twoEntries), null)
	assert.equal(onStart.name(resolve("main.js"), twoEntries), null)
})

test("the back office imports Tailwind first, so that component styles come after it", () => {
	const [firstImport] = readFileSync(join(jsRoot, "app-grp.js"), "utf8").match(/^import .*$/m)!

	assert.equal(firstImport, 'import "../css/app.css";')
})

test("the language filter keeps a text whose apostrophe is escaped inside a template attribute", () => {
	const page = join(mkdtempSync(join(tmpdir(), "lang-filter-")), "Page.vue")
	writeFileSync(page, `<Card :hint="ctrans('Sessions in the site\\'s property')" :label="ctrans('Sessions')" />`)
	const lang = { "Sessions in the site's property": "a", Sessions: "b", "Used nowhere": "c" }

	const kept = langFilter({ collectModules: () => [page] }).transform(JSON.stringify(lang), "/app/lang/sk.json")

	assert.deepEqual(Object.keys(JSON.parse(kept!.code)), ["Sessions in the site's property", "Sessions"])
})

const jsRoot = fileURLToPath(new URL("../../resources/js/", import.meta.url))
const sourceFile = /\.(vue|ts|js|mjs)$/
const staticImport = /(?:^|[\n;])\s*(?:import|export)\s+(?!type\s)(?:[^"'()]*?\sfrom\s*)?["']([^"']+)["']/g
const aliases: Record<string, string> = { "@/": "", "@iris/": "Iris/", "@common/": "Common/" }

function resolveImport(specifier: string, importer: string): string | undefined {
	const alias = Object.keys(aliases).find((prefix) => specifier.startsWith(prefix))
	if (!alias && !specifier.startsWith(".")) {
		return undefined
	}
	const base = alias ? resolve(jsRoot, aliases[alias] + specifier.slice(alias.length)) : resolve(dirname(importer), specifier)

	return ["", ".ts", ".js", ".vue", "/index.ts", "/index.js"]
		.map((suffix) => base + suffix)
		.concat(base.replace(/\.js$/, ".ts"))
		.find((candidate) => existsSync(candidate) && statSync(candidate).isFile())
}

function staticImportChain(entry: string, target: RegExp): string[] | null {
	const start = resolve(jsRoot, entry)
	const seen = new Set([start])
	const queue = [[start]]

	for (const chain of queue) {
		const importer = chain[chain.length - 1]
		for (const [, specifier] of readFileSync(importer, "utf8").matchAll(staticImport)) {
			if (target.test(specifier)) {
				return [...chain.map((file) => relative(jsRoot, file)), specifier]
			}
			const imported = resolveImport(specifier, importer)
			if (!imported || seen.has(imported)) {
				continue
			}
			seen.add(imported)
			if (target.test(imported)) {
				return [...chain, imported].map((file) => relative(jsRoot, file))
			}
			if (sourceFile.test(imported)) {
				queue.push([...chain, imported])
			}
		}
	}

	return null
}

test("no source file imports the whole lodash package", () => {
	const wholeLodash = /(?:\bfrom\s*|\bimport\s*\(?\s*|\brequire\(\s*)["']lodash(?:\/[^"']*)?["']/
	const offenders = readdirSync(jsRoot, { recursive: true, encoding: "utf8" })
		.filter((file) => sourceFile.test(file) && wholeLodash.test(readFileSync(join(jsRoot, file), "utf8")))

	assert.deepEqual(offenders, [])
})

const datePickerCode = /Components\/Pure\/PureDatePicker\.vue$|^@vuepic\/vue-datepicker(?!\/dist\/main\.css$)(?:\/|$)/

test("the staff app does not load the date picker at start-up", () => {
	assert.equal(staticImportChain("app-grp.js", datePickerCode), null)
})

test("a table does not load the date picker until a date filter needs it", () => {
	assert.equal(staticImportChain("Components/Table/Table.vue", datePickerCode), null)
})

test("the staff chat dock does not load the date picker until a time is picked", () => {
	assert.equal(staticImportChain("Components/Messaging/MessagingDock.vue", datePickerCode), null)
})

const settle = () => new Promise((resolve) => setImmediate(resolve))

test("a lazy component whose download fails is tried again, three times at most", async (t) => {
	t.mock.timers.enable({ apis: ["setTimeout"] })
	let downloads = 0
	const recovering = lazyComponent(() => {
		downloads++

		return downloads < 3 ? Promise.reject(new Error("offline")) : Promise.resolve({ name: "Loaded" })
	}) as any
	const loaded = recovering.__asyncLoader()
	await settle()
	t.mock.timers.tick(1000)
	await settle()
	t.mock.timers.tick(2000)

	assert.equal((await loaded).name, "Loaded")
	assert.equal(downloads, 3)

	downloads = 0
	const offline = lazyComponent(() => {
		downloads++

		return Promise.reject(new Error("offline"))
	}) as any
	const failed = assert.rejects(offline.__asyncLoader(), /offline/)
	await settle()
	t.mock.timers.tick(1000)
	await settle()
	t.mock.timers.tick(2000)

	await failed
	assert.equal(downloads, 3)
})

test("every built stylesheet gets a mirrored twin beside it and nothing else changes", () => {
	const dir = mkdtempSync(join(tmpdir(), "rtl-twins-"))
	const css =
		".pl-4{padding-left:1rem}.pr-2{padding-right:.5rem}.left-0{left:0}.text-left{text-align:left}" +
		"*{--tw-translate-x: 0;--tw-rotate: 0}.-translate-x-1\\/2{--tw-translate-x: -50%}.translate-x-full{--tw-translate-x: 100%}" +
		".rotate-90{--tw-rotate: 90deg}.translate-x-\\[var\\(--w\\)\\]{--tw-translate-x: var(--w)}.translate-y-2{--tw-translate-y: .5rem}"
	writeFileSync(join(dir, "app-abc.css"), css)
	writeFileSync(join(dir, "app-abc.js"), "export default 1")
	const bundle = { "app-abc.css": {}, "app-abc.js": {} }

	const serverBuild = rtlStylesheetTwins()
	serverBuild.configResolved({ build: { ssr: true } })
	serverBuild.writeBundle({ dir }, bundle)
	assert.deepEqual(readdirSync(dir).sort(), ["app-abc.css", "app-abc.js"])

	const browserBuild = rtlStylesheetTwins()
	browserBuild.configResolved({ build: { ssr: false } })
	browserBuild.writeBundle({ dir }, bundle)

	assert.deepEqual(readdirSync(dir).sort(), ["app-abc.css", "app-abc.js", "app-abc.rtl.css"])
	assert.equal(readFileSync(join(dir, "app-abc.css"), "utf8"), css)
	assert.equal(
		readFileSync(join(dir, "app-abc.rtl.css"), "utf8"),
		".pl-4{padding-right:1rem}.pr-2{padding-left:.5rem}.left-0{right:0}.text-left{text-align:right}" +
			"*{--tw-translate-x: 0;--tw-rotate: 0}.-translate-x-1\\/2{--tw-translate-x: 50%}.translate-x-full{--tw-translate-x: -100%}" +
			".rotate-90{--tw-rotate: -90deg}.translate-x-\\[var\\(--w\\)\\]{--tw-translate-x: calc(-1 * (var(--w)))}.translate-y-2{--tw-translate-y: .5rem}"
	)
})

test("a date language loaded on demand stays out of the date-fns file every page downloads", () => {
	const modules: Record<string, { importers: string[]; dynamicImporters: string[] }> = {
		"/app/node_modules/date-fns/locale/ar.js": { importers: [], dynamicImporters: ["/app/resources/js/Composables/loadDateLocale.ts"] },
		"/app/node_modules/date-fns/locale/de.js": { importers: ["/app/resources/js/Composables/useFormatTime.ts"], dynamicImporters: [] },
	}
	const meta = { getModuleInfo: (id: string) => modules[id] ?? null }
	const onDemand = (path: string) => isOnDemandDateLocale(`/app/node_modules/${path}`, meta)

	assert.deepEqual(
		["date-fns/locale/ar.js", "date-fns/locale/ar/_lib/localize.js", "date-fns/locale/de.js", "date-fns/locale/de/_lib/localize.js", "date-fns/locale/_lib/buildLocalizeFn.js", "date-fns/format.js", "vue/index.js"].map(onDemand),
		[true, true, false, false, false, false, false],
	)
})
