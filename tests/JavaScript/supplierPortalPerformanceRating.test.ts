/*
    * Author: Vika Aqordi
    * Created on: 2026-12-18 14:12
    * Github: https://github.com/aqordeon
    * Copyright: 2026
*/

import assert from "node:assert/strict"
import { mkdirSync, mkdtempSync, readFileSync, rmSync, writeFileSync } from "node:fs"
import { stripTypeScriptTypes } from "node:module"
import { join } from "node:path"
import test from "node:test"
import { compileScript, parse } from "@vue/compiler-sfc"
import { createSSRApp, h } from "vue"
import { renderToString } from "vue/server-renderer"

const root = join(import.meta.dirname, "..", "..")
const source = readFileSync(join(root, "resources/js/Components/Procurement/SupplierPortalHome.vue"), "utf8")

const stubs = `
import { h } from "vue"
const ctrans = (text, replacements = {}) => text.replace(/:([a-z]+)/g, (placeholder, key) => replacements[key] ?? placeholder)
const useFormatTime = (date) => String(date)
const useLocaleStore = () => ({ currencyFormat: (currency, amount) => currency + amount })
const supplierPortalBrandLogos = []
const Empty = { render: () => null }
const Button = Empty, InformationIcon = Empty, ZoomableImage = Empty, FontAwesomeIcon = Empty
const SupplierPortalStatCard = {
	inheritAttrs: false,
	props: ["label", "loading"],
	setup: (props, { slots }) => () => h("article", { "data-card": props.label }, props.loading ? "loading" : [slots.default?.(), slots.note?.()]),
}
`

const loadComponent = async () => {
	const { descriptor } = parse(source)
	const compiled = stripTypeScriptTypes(compileScript(descriptor, { id: "supplier-portal-home", inlineTemplate: true, templateOptions: { ssr: true } }).content)
		.replace(/^import .* from "(?!vue)[^"]+"$/gm, "")
		.replace(/^library\.add\(.*\)$/m, "")
	const cache = join(root, "node_modules", ".cache")
	mkdirSync(cache, { recursive: true })
	const directory = mkdtempSync(join(cache, "supplier-portal-home-"))
	try {
		const file = join(directory, "component.mjs")
		writeFileSync(file, stubs + compiled)

		return (await import(file)).default
	} finally {
		rmSync(directory, { recursive: true })
	}
}

const component = await loadComponent()

const production = { target: 45, start: "production start", average: 40.5, orders: 4, minimum: 3, position: 2, of: 7 }
const summaryWith = (changes: object | null) => ({
	currency: "USD", from: "2025-12-01", to: "2026-11-30", as_of: "2026-12-18", sales: 100, previous: 50, change: 100,
	country: { code: "ID", name: "Indonesia" },
	ranking: null,
	production: changes && { ...production, ...changes },
})
const customers = (rating: number | null, reviews: number) => ({ customers: { rating, reviews, refund_percent: null, recent: [] } })

const card = async (label: string, props: object) => {
	const html = await renderToString(createSSRApp({
		render: () => h(component, {
			supplier: { code: "SUP", name: "Supplier" },
			group: "AW Group",
			openOrders: 0,
			theme: { background: "#000", text: "#fff", soft: "#eee", badge: "#333" },
			accent: { colour: "#000", tint: "#eee" },
			...props,
		}),
	}))
	const found = html.match(new RegExp(`<article data-card="${label}">(.*?)</article>`, "s"))
	assert.ok(found, `the ${label} card is shown`)

	return { html: found[1], text: found[1].replace(/<!--.*?-->/gs, "").replace(/<[^>]+>/g, " ").replace(/\s+/g, " ").trim() }
}

const performanceCard = (props: object) => card("Performance rating", props)
const speedCard = (production: object | null) => card("Speed rating", { summary: summaryWith(production) })

test("shows the customer rating and the average delivery rating, without the CHO time", async () => {
	const { text } = await performanceCard({
		summary: summaryWith({}),
		feedback: customers(4.67, 6),
		deliveryFeedback: [{ rating: 5 }, { rating: 4 }, { rating: 4 }],
	})

	assert.match(text, /Customer feedback ★ 4\.67 \/ 5 \(6\)/)
	assert.match(text, /Delivery feedback ★ 4\.33 \/ 5 \(3\)/)
	assert.doesNotMatch(text, /CHO/)
})

test("a delivery card with only item notes does not count in the delivery rating", async () => {
	const { text } = await performanceCard({ feedback: customers(null, 0), deliveryFeedback: [{ rating: 4 }, { rating: null }] })

	assert.match(text, /Delivery feedback ★ 4\.00 \/ 5 \(1\)/)
})

test("says there is no feedback instead of showing a zero rating", async () => {
	const { text } = await performanceCard({ feedback: customers(null, 0), deliveryFeedback: [] })

	assert.match(text, /No public reviews yet/)
	assert.match(text, /No delivery feedback yet/)
	assert.doesNotMatch(text, /★|NaN/)
})

test("each rating loads on its own, so a slow one does not hide the other", async () => {
	const { html, text } = await performanceCard({ feedback: customers(4.5, 2) })

	assert.match(text, /Customer feedback ★ 4\.50/)
	assert.equal(html.match(/skeleton/g)?.length, 1)
	assert.doesNotMatch(text, /No delivery feedback yet/)
})

test("the speed rating shows the CHO time, the gap to the target and the position in the country", async () => {
	const { html, text } = await speedCard({})

	assert.match(text, /Production time to CHO 40\.5 days/)
	assert.match(text, /4\.5 days below the 45 day target/)
	assert.match(text, /#2 of 7 suppliers in Indonesia/)
	assert.match(html, /bg-green-50/)
})

test("a supplier slower than the target and with too few orders is told so and not ranked", async () => {
	const { html, text } = await speedCard({ average: 50, position: null })

	assert.match(text, /\+5 days above the 45 day target/)
	assert.match(html, /bg-amber-50/)
	assert.match(text, /Not enough data to rank/)
	assert.doesNotMatch(text, /suppliers in Indonesia/)
})

test("the speed rating says there is not enough data without handed over orders or without a country", async () => {
	for (const production of [{ average: null, orders: 0, position: null }, null]) {
		const { text } = await speedCard(production)

		assert.match(text, /Not enough data to rank/)
		assert.doesNotMatch(text, /NaN|null|target/)
	}
})

test("the speed rating waits for the summary", async () => {
	const { text } = await card("Speed rating", {})

	assert.equal(text, "loading")
})
