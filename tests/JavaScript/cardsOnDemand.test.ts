import assert from "node:assert/strict"
import test from "node:test"
import "./appModuleHooks.ts"

const { lightCard, nextBatchSize, nextCardCount } = await import("../../resources/js/Iris/Composables/useCardsOnDemand.ts")

test("a light row links to the product's own page, not to a short address", () => {
	assert.equal(lightCard({ name: "Soap", url: "https://www.awgifts.eu/bathroomheaven/soap-flowers/csfh/csfh-01" }).href, "/bathroomheaven/soap-flowers/csfh/csfh-01")
	assert.equal(lightCard({ name: "Soap", url: "bathroomheaven/csfh-01?locale=fr" }).href, "/bathroomheaven/csfh-01?locale=fr")
	assert.equal(lightCard({ name: "Soap", url: null }).href, null)
})

test("an address that cannot be read leaves the row without a link instead of breaking the page", () => {
	assert.equal(lightCard({ name: "Soap", url: "https://" }).href, null)
	assert.equal(lightCard({ name: "Soap", url: "http://exa mple.com/soap" }).href, null)
})

test("a light row writes the name as the shop card does", () => {
	assert.equal(lightCard({ name: "Craft Soap Flower", units: 25 }).name, "25x Craft Soap Flower")
	assert.equal(lightCard({ name: "Bouquet Petite Basket", units: 1 }).name, "Bouquet Petite Basket")
	assert.equal(lightCard({ name: "T-shirt", units: 6, variant_title: "T-shirt Blue", variant_sizes: ["S", "M"] }).name, "T-shirt Blue")
})

test("a light row asks for the same pictures as the card, so they are loaded once", () => {
	const gallery = {
		_cig: { u: "https://media.aiku.io", b: "bG9jYWw" },
		v: { avif: "sigA/rs::300:300|.avif", avif_2x: "sigB/rs::600:600|.avif", original: "sigC/rs::300:300|", original_2x: "sigD/rs::600:600|" },
	}
	const card = lightCard({ name: "Soap", web_images: { main: { gallery } } })

	assert.equal(card.src, "https://media.aiku.io/sigC/rs::300:300/bG9jYWw")
	assert.equal(card.srcset, "https://media.aiku.io/sigC/rs::300:300/bG9jYWw 1x, https://media.aiku.io/sigD/rs::600:600/bG9jYWw 2x")
	assert.equal(card.avif, "https://media.aiku.io/sigA/rs::300:300/bG9jYWw.avif 1x, https://media.aiku.io/sigB/rs::600:600/bG9jYWw.avif 2x")
})

test("a product without a picture shows the placeholder", () => {
	const card = lightCard({ name: "Soap" })

	assert.equal(card.src, "/fallback/fallback.svg")
	assert.equal(card.srcset, undefined)
	assert.equal(card.avif, undefined)
})

test("light rows become cards a batch at a time, and the last batch leaves none", () => {
	assert.equal(nextCardCount(48, 214, 24), 72)
	assert.equal(nextCardCount(192, 214, 24), Infinity)
	assert.equal(nextCardCount(48, 72, 24), Infinity)
})

test("a slow device turns fewer rows into cards per frame, a fast one more, within limits", () => {
	assert.equal(nextBatchSize(4, 200, 24), 1)
	assert.equal(nextBatchSize(1, 90, 24), 1)
	assert.equal(nextBatchSize(4, 30, 24), 3)
	assert.equal(nextBatchSize(4, 8, 24), 10)
	assert.equal(nextBatchSize(12, 2, 24), 24)
	assert.equal(nextBatchSize(4, 0, 24), 24)
})
