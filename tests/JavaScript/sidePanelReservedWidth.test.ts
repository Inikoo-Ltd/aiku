import assert from "node:assert/strict"
import { readFileSync } from "node:fs"
import test from "node:test"
import vm from "node:vm"

const blade = readFileSync(new URL("../../resources/views/app-iris.blade.php", import.meta.url), "utf8")
const firstPaintScript = blade.slice(blade.indexOf("<script>") + "<script>".length, blade.indexOf("</script>"))

type Visit = { cookie?: string, rightbasket?: string | null, lastVisit?: object | null, width?: number, isStorageBlocked?: boolean }

const classesAtFirstPaint = ({ cookie = "iris_vua=1", rightbasket = "true", lastVisit = { is_logged_in: true, iris_variables: { cart_count: 3 } }, width = 1440, isStorageBlocked = false }: Visit = {}) => {
	const classes = new Set<string>()
	const stored: Record<string, string | null> = { rightbasket, iris: lastVisit ? JSON.stringify(lastVisit) : null }

	vm.runInNewContext(firstPaintScript, {
		document: { cookie, documentElement: { classList: { add: (name: string) => classes.add(name) } } },
		localStorage: {
			getItem: (key: string) => {
				if (isStorageBlocked) {
					throw new Error("storage is blocked")
				}

				return stored[key] ?? null
			},
		},
		window: { innerWidth: width },
	})

	return classes
}

test("a logged-in customer who left the side basket open gets its width kept free before the page is drawn", () => {
	assert.ok(classesAtFirstPaint().has("iris-side-reserved"))
	assert.ok(classesAtFirstPaint({ lastVisit: null }).has("iris-side-reserved"))
})

test("nothing is kept free when the side basket will not open", () => {
	assert.ok(!classesAtFirstPaint({ rightbasket: "false" }).has("iris-side-reserved"))
	assert.ok(!classesAtFirstPaint({ rightbasket: null }).has("iris-side-reserved"))
	assert.ok(!classesAtFirstPaint({ cookie: "other=1" }).has("iris-side-reserved"))
	assert.ok(!classesAtFirstPaint({ lastVisit: { is_logged_in: true, iris_variables: { cart_count: 0 } } }).has("iris-side-reserved"))
	assert.ok(!classesAtFirstPaint({ width: 1279 }).has("iris-side-reserved"))
})

test("a browser that blocks storage still gets the logged-in look from the cookie, and no width kept free", () => {
	const classes = classesAtFirstPaint({ isStorageBlocked: true })

	assert.ok(classes.has("iris-logged-in"))
	assert.ok(!classes.has("iris-side-reserved"))
})

test("the basket count of an earlier visit only counts when that visit was logged in", () => {
	assert.ok(classesAtFirstPaint({ lastVisit: { is_logged_in: false, iris_variables: { cart_count: 0 } } }).has("iris-side-reserved"))
})

test("the logged-in look is still set from the cookie or from the last visit", () => {
	assert.ok(classesAtFirstPaint({ rightbasket: null }).has("iris-logged-in"))
	assert.ok(classesAtFirstPaint({ cookie: "", rightbasket: null }).has("iris-logged-in"))
	assert.ok(!classesAtFirstPaint({ cookie: "", rightbasket: null, lastVisit: null }).has("iris-logged-in"))
})

test("the width kept free is the width of the side panel", () => {
	const panel = readFileSync(new URL("../../resources/js/Iris/Components/SidePanel.vue", import.meta.url), "utf8")
	const panelWidth = panel.match(/--iris-basket-width:\s*([^;]+);/)?.[1]
	const reserved = blade.match(/html\.iris-side-reserved body\s*{\s*padding-inline-end:\s*([^;]+);/)?.[1]

	assert.ok(panelWidth)
	assert.equal(reserved, panelWidth)
})
