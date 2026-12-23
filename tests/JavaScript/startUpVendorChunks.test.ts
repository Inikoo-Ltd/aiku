import assert from "node:assert/strict"
import test from "node:test"
import { mkdtempSync, writeFileSync } from "node:fs"
import { tmpdir } from "node:os"
import { join } from "node:path"
import { langFilter, startUpVendorChunks } from "../../vite.app-plugins.mjs"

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
