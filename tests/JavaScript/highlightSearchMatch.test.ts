import assert from "node:assert/strict"
import { readFileSync } from "node:fs"
import test from "node:test"
import { highlightSearchMatch } from "../../resources/js/Iris/Composables/highlightSearchMatch.ts"

const mark = (text: string) => `<mark class="lb-search-highlight">${text}</mark>`

test("each searched word is marked where a word of the text starts with it", () => {
	assert.equal(highlightSearchMatch("Lavender Soap", "soap"), `Lavender ${mark("Soap")}`)
	assert.equal(highlightSearchMatch("Soap dish, soap-bar", "soap"), `${mark("Soap")} dish, ${mark("soap")}-bar`)
	assert.equal(highlightSearchMatch("soap soap", "soap"), `${mark("soap")} ${mark("soap")}`)
	assert.equal(highlightSearchMatch("Soapstone", "soap stone"), `${mark("Soap")}stone`)
	assert.equal(highlightSearchMatch("Soaps and soap", "soap soaps"), `${mark("Soaps")} and ${mark("soap")}`)
	assert.equal(highlightSearchMatch("Crème brûlée été", "ét"), `Crème brûlée ${mark("ét")}é`)
	assert.equal(highlightSearchMatch("ACEBL-01", "01"), `ACEBL-${mark("01")}`)
})

test("the text is escaped and the escapes are never marked", () => {
	assert.equal(highlightSearchMatch("Tom & Amp's <b>", "amp 39"), `Tom &amp; ${mark("Amp")}&#39;s &lt;b&gt;`)
	assert.equal(highlightSearchMatch("<b>", ""), "&lt;b&gt;")
	assert.equal(highlightSearchMatch(null, "soap"), "")
	assert.equal(highlightSearchMatch("soap", ".*"), "soap")
})

test("the search results use no lookbehind, which Safari older than 16.4 refuses", () => {
	for (const file of ["Composables/highlightSearchMatch.ts", "Components/SearchResultCatalogue.vue", "Components/SearchResultCatalogueMobile.vue"]) {
		assert.doesNotMatch(readFileSync(`resources/js/Iris/${file}`, "utf8"), /\(\?<[=!]/, file)
	}
})
