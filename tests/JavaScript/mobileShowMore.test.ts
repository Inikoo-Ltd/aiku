import assert from "node:assert/strict"
import test from "node:test"
import { ref } from "vue"
import { useMobileShowMore } from "../../resources/js/Iris/Composables/useMobileShowMore.ts"

let frames: (() => void)[] = []
globalThis.requestAnimationFrame = (callback) => frames.push(() => callback(0))

const nextFrame = async () => {
	const due = frames
	frames = []
	due.forEach((run) => run())
	await new Promise((resolve) => setTimeout(resolve))
}

const shown = (isHiddenOnMobile: (index: number) => boolean, total: number) =>
	Array.from({ length: total }, (_, index) => index).filter((index) => !isHiddenOnMobile(index)).length

test("a long list starts with the first items and a button for the rest", () => {
	const { hiddenCount, isCollapsed, isHiddenOnMobile } = useMobileShowMore(() => 214, 16)

	assert.equal(isCollapsed.value, true)
	assert.equal(hiddenCount.value, 198)
	assert.equal(shown(isHiddenOnMobile, 214), 16)
})

test("a list with four or fewer extra items shows them all and has no button", () => {
	const { isCollapsed, isHiddenOnMobile } = useMobileShowMore(() => 20, 16)

	assert.equal(isCollapsed.value, false)
	assert.equal(shown(isHiddenOnMobile, 20), 20)
})

test("a press shows one batch at once and the others a batch per frame", async () => {
	frames = []
	const { isCollapsed, isHiddenOnMobile, showMore } = useMobileShowMore(() => 100, 16, 24)

	showMore()
	assert.equal(isCollapsed.value, false)
	assert.equal(shown(isHiddenOnMobile, 100), 40)

	await nextFrame()
	assert.equal(shown(isHiddenOnMobile, 100), 64)

	await nextFrame()
	assert.equal(shown(isHiddenOnMobile, 100), 88)

	await nextFrame()
	assert.equal(shown(isHiddenOnMobile, 100), 100)
	assert.equal(frames.length, 0)
})

test("a short list is shown whole by the press, with no frame to wait for", () => {
	frames = []
	const { isHiddenOnMobile, showMore } = useMobileShowMore(() => 30, 16, 24)

	showMore()
	assert.equal(shown(isHiddenOnMobile, 30), 30)
	assert.equal(frames.length, 0)
})

test("products loaded after everything was shown are not hidden again", async () => {
	frames = []
	const total = ref(30)
	const { isCollapsed, isHiddenOnMobile, showMore } = useMobileShowMore(() => total.value, 16, 24)

	showMore()
	total.value = 300

	assert.equal(isCollapsed.value, false)
	assert.equal(shown(isHiddenOnMobile, 300), 300)
})
