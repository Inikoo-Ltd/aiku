import assert from "node:assert/strict"
import test from "node:test"
import {
	blogListMobileLayout,
	isHiddenOnMobile,
	showsBlogListMobileViewMore,
} from "../../resources/js/Iris/Composables/useBlogListMobileLayout.ts"

test("blocks saved before the option existed show the carousel on mobile", () => {
	assert.equal(blogListMobileLayout(undefined), "carousel")
	assert.equal(blogListMobileLayout(null), "carousel")
	assert.equal(blogListMobileLayout("something-else"), "carousel")
})

test("keeps the layout the editor picked", () => {
	assert.equal(blogListMobileLayout("first_post"), "first_post")
	assert.equal(blogListMobileLayout("list"), "list")
	assert.equal(blogListMobileLayout("carousel"), "carousel")
})

test("first post layout hides every post after the first on mobile", () => {
	assert.equal(isHiddenOnMobile("first_post", 0), false)
	assert.equal(isHiddenOnMobile("first_post", 1), true)
	assert.equal(isHiddenOnMobile("first_post", 4), true)
})

test("carousel and full list hide no post", () => {
	assert.equal(isHiddenOnMobile("carousel", 3), false)
	assert.equal(isHiddenOnMobile("list", 3), false)
})

test("View more shows only when the first post layout hides other posts", () => {
	assert.equal(showsBlogListMobileViewMore("first_post", 3), true)
	assert.equal(showsBlogListMobileViewMore("first_post", 1), false)
	assert.equal(showsBlogListMobileViewMore("carousel", 3), false)
	assert.equal(showsBlogListMobileViewMore("list", 3), false)
})
