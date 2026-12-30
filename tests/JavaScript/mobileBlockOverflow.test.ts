import assert from "node:assert/strict"
import test from "node:test"
import { readFileSync } from "node:fs"
import { fixedBannerHeight, limitPercentHeight } from "../../resources/js/Composables/bannerDimension.ts"

test("a percentage banner height is ignored, so the banner cannot hang over the next block", () => {
	assert.equal(fixedBannerHeight("120%"), null)
	assert.equal(fixedBannerHeight("100%"), null)
	assert.equal(fixedBannerHeight(" 5% "), null)
})

test("a fixed banner height is kept", () => {
	assert.equal(fixedBannerHeight("400px"), "400px")
	assert.equal(fixedBannerHeight("50vh"), "50vh")
})

test("a banner without a height has no fixed height", () => {
	assert.equal(fixedBannerHeight(null), null)
	assert.equal(fixedBannerHeight(undefined), null)
})

for (const file of [
	"resources/js/Iris/Components/IrisBlocks/WowsbarBannerIris.vue",
	"resources/js/Components/CMS/Webpage/WowsbarBanner/WowsbarBannerWorkshop.vue",
]) {
	test(`${file} takes its height through fixedBannerHeight`, () => {
		assert.match(readFileSync(file, "utf8"), /fixedBannerHeight\((dimensions|styles)\.height\)/)
	})
}

test("a long word in a family name wraps instead of widening the page", () => {
	const source = readFileSync("resources/js/Iris/Components/Families1Render.vue", "utf8")
	const nameClasses = source.match(/class="([^"]*)">\s*\{\{ data\?\.name \}\}/)?.[1].split(/\s+/) ?? []

	assert.ok(nameClasses.includes("[overflow-wrap:anywhere]"), nameClasses.join(" "))
	assert.ok(nameClasses.includes("hyphens-auto"), nameClasses.join(" "))
})

test("a percentage height is limited, other heights are not", () => {
	assert.equal(limitPercentHeight(120, "%", 100), 100)
	assert.equal(limitPercentHeight(80, "%", 100), 80)
	assert.equal(limitPercentHeight(120, undefined, 100), 100)
	assert.equal(limitPercentHeight(400, "px", 100), 400)
	assert.equal(limitPercentHeight(120, "%"), 120)
	assert.equal(limitPercentHeight(null, "%", 100), null)
})

test("the banner height field allows no more than 100%", () => {
	const source = readFileSync("resources/js/Components/CMS/Webpage/WowsbarBanner/Blueprint.ts", "utf8")

	assert.match(source, /type: "dimension",[^}]*props_data: \{\s*maxPercentHeight: 100,/)
})

for (const file of [
	"resources/js/Iris/Components/IrisBlocks/FamiliesIris1.vue",
	"resources/js/Iris/Components/IrisBlocks/FamiliesOverviewIris1.vue",
	"resources/js/Components/CMS/Webpage/Families1/Families1Workshop.vue",
	"resources/js/Components/CMS/Webpage/Families1Overview/Families1OverviewWorkshop.vue",
]) {
	test(`${file} lets its family grid items shrink`, () => {
		const itemTag = readFileSync(file, "utf8").match(/<(?:LinkIris|div)\s[^<]*?v-for="\(item, index\)[\s\S]*?<Family1Render/)?.[0] ?? ""

		assert.match(itemTag, /class="[^"]*min-w-0/)
	})
}

test("a square banner on mobile is never wider than its parent", () => {
	const source = readFileSync("resources/js/Components/Banners/Slider/SliderSquare.vue", "utf8")

	assert.match(source, /props\.view === 'mobile'\s*\? \{ width: `min\(100%, \$\{bannerHeight\.value\}px\)` \}/)
	assert.doesNotMatch(source, /height: bannerHeight \+ 'px'/)
})
