import assert from "node:assert/strict"
import test from "node:test"
import { existsSync, mkdtempSync, readdirSync, readFileSync, statSync, writeFileSync } from "node:fs"
import { tmpdir } from "node:os"
import { dirname, join, relative, resolve } from "node:path"
import { fileURLToPath } from "node:url"
import { langFilter, startUpVendorChunks } from "../../vite.app-plugins.mjs"
import { lazyComponent } from "../../resources/js/Composables/lazyComponent.ts"

const graph: Record<string, { isEntry?: boolean, importedIds: string[] }> = {
	"/app/app-grp.js"                         : { isEntry: true, importedIds: ["/app/Layout.vue", "/app/node_modules/vue/index.js"] },
	"/app/Layout.vue"                         : { importedIds: ["/app/node_modules/date-fns/format.mjs", "/app/Layout.vue"] },
	"/app/Page.vue"                           : { importedIds: ["/app/node_modules/date-fns/locale/cs.mjs", "/app/node_modules/swiper/index.mjs"] },
	"/app/node_modules/vue/index.js"          : { importedIds: [] },
	"/app/node_modules/date-fns/format.mjs"   : { importedIds: [] },
	"/app/node_modules/date-fns/locale/cs.mjs": { importedIds: [] },
	"/app/node_modules/swiper/index.mjs"      : { importedIds: [] },
	"/app/node_modules/@sentry/vue/index.js"  : { importedIds: [] },
}

const meta = {
	getModuleIds : () => Object.keys(graph)[Symbol.iterator](),
	getModuleInfo: (id: string) => graph[id] ?? null,
}

test("vendor code the entry loads gets its package chunk", () => {
	const manualChunks = startUpVendorChunks()

	assert.equal(manualChunks("/app/node_modules/vue/index.js", meta), "vue")
	assert.equal(manualChunks("/app/node_modules/date-fns/format.mjs", meta), "date-fns")
})

test("vendor code only pages use is left with the pages", () => {
	const manualChunks = startUpVendorChunks()

	assert.equal(manualChunks("/app/node_modules/date-fns/locale/cs.mjs", meta), undefined)
	assert.equal(manualChunks("/app/node_modules/swiper/index.mjs", meta), undefined)
})

test("app code and excluded packages are never put in a vendor chunk", () => {
	graph["/app/app-grp.js"].importedIds.push("/app/node_modules/@sentry/vue/index.js")
	const manualChunks = startUpVendorChunks(["sentry"])

	assert.equal(manualChunks("/app/Layout.vue", meta), undefined)
	assert.equal(manualChunks("/app/node_modules/@sentry/vue/index.js", meta), undefined)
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
