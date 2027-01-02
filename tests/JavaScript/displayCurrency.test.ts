import assert from "node:assert/strict"
import { readFileSync } from "node:fs"
import test from "node:test"
import { indicativeAmount, orderSummaryTotal } from "../../resources/js/Composables/useDisplayCurrency.ts"

const source = (path: string): string => readFileSync(new URL(`../../resources/js/${path}`, import.meta.url), "utf8")

const euro = { code: "EUR", name: "Euro", rate: 1.2, fraction_digits: 2 }

test("an amount is converted only when the customer picked another currency than the shop's", () => {
	assert.equal(indicativeAmount(euro, "GBP", "GBP", 25.08), 30.1)
	assert.equal(indicativeAmount(null, "GBP", "GBP", 25.08), null)
	assert.equal(indicativeAmount({ ...euro, code: "GBP", rate: 1 }, "GBP", "GBP", 25.08), null)
	assert.equal(indicativeAmount(euro, "GBP", "USD", 25.08), null)
})

test("the order total is the first row of the last group of the summary, whatever else the summary carries", () => {
	const summary = {
		0: [{ label: "Products", price_total: 15.08 }],
		1: [{ label: "Charges", price_total: 0 }, { label: "Shipping", price_total: 10 }],
		2: [{ label: "Total", price_total: 25.08 }],
		currency: { data: { code: "GBP" } },
	}

	assert.equal(orderSummaryTotal(summary), 25.08)
	assert.equal(orderSummaryTotal([[{ price_total: 1 }], [{ price_total: "13.31" }]]), "13.31")
	assert.equal(orderSummaryTotal({ currency: { data: { code: "GBP" } } }), undefined)
	assert.equal(orderSummaryTotal(undefined), undefined)
})

test("a placed order says which currency it is charged in, except when it was cancelled", () => {
	const orderSummary = source("Components/Retina/Dropshipping/DropshippingSummaryOrder.vue")

	assert.match(orderSummary, /<IndicativeTotalNote v-if="props\.order\?\.data\?\.state !== 'cancelled'" placed[^>]*:total="orderSummaryTotal\(summary\.order_summary\)"/)
	assert.match(source("Components/Retina/Dropshipping/IndicativeTotalNote.vue"), /v-if="placed">\{\{ ctrans\("This order is in :currency and its total is :amount\./)
	assert.doesNotMatch(orderSummary, /<OrderSummary[^>]*\sindicative[\s/>]/)
})

test("browser translators are told to leave money amounts alone", () => {
	const marks = (path: string, pattern: RegExp): number => source(path).match(pattern)?.length ?? 0

	assert.equal(marks("Components/Table/Table.vue", /:translate="column\.type === 'currency' \? 'no' : undefined"/g), 4)
	assert.ok(marks("Components/Utils/IndicativePrice.vue", /translate="no"/g) >= 2)
	assert.ok(marks("Components/Summary/OrderSummary.vue", /translate="no"/g) >= 2)
	assert.match(source("Layouts/RetinaLayoutDs.vue"), /<span[^>]*translate="no"[^>]*>\s*\{\{ locale\.currencyFormat\(layout\.retina\?\.currency\?\.code, layout\.retina\?\.balance/)
})
