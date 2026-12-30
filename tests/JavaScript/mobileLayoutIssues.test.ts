import assert from "node:assert/strict"
import test from "node:test"
import { intersect, isOutside, isTransparent } from "../../resources/js/Composables/mobileLayoutIssues.ts"

const box = (left: number, top: number, right: number, bottom: number) => ({ left, top, right, bottom })

test("text inside its box, or a few pixels over it, is not reported", () => {
	assert.equal(isOutside(box(10, 10, 90, 40), box(0, 0, 100, 50)), false)
	assert.equal(isOutside(box(10, 10, 103, 53), box(0, 0, 100, 50)), false)
})

test("text past the bottom or the side of its box is reported", () => {
	assert.equal(isOutside(box(10, 10, 90, 80), box(0, 0, 100, 50)), true)
	assert.equal(isOutside(box(10, 10, 140, 40), box(0, 0, 100, 50)), true)
})

test("only the part a scrolling or hidden container shows counts", () => {
	assert.deepEqual(intersect(box(0, 0, 900, 40), box(0, 0, 390, 40)), box(0, 0, 390, 40))
	assert.deepEqual(intersect(box(0, 0, 900, 40), null), box(0, 0, 900, 40))
})

test("only a background without any colour is transparent", () => {
	for (const color of ["transparent", "rgba(0, 0, 0, 0)", "rgba(255, 255, 255, 0.0)", "color(srgb 1 1 1 / 0)", "oklab(0.5 0 0 / 0%)"]) {
		assert.equal(isTransparent(color), true, color)
	}
	for (const color of ["rgb(0, 0, 0)", "rgb(255, 255, 0)", "rgba(0, 0, 0, 0.05)", "color(srgb 1 1 0)", "color(srgb 1 1 1 / 0.5)"]) {
		assert.equal(isTransparent(color), false, color)
	}
})
