import assert from "node:assert/strict"
import test from "node:test"
import { router } from "@inertiajs/vue3"
import { nextTick, reactive, ref } from "vue"
import { useServerTab } from "../../resources/js/Composables/tab-change.ts"

const openPage = (rows: Record<string, unknown>) => {
	const props = reactive<Record<string, any>>({ tabs: { current: "pending_items" }, ...rows })
	const currentTab = ref("pending_items")
	const reloads: any[] = []
	router.reload = (options: any) => { reloads.push(options) }
	useServerTab(props, currentTab)

	return { props, currentTab, reloads }
}

test("a tab whose rows have not arrived is fetched before it is shown", async () => {
	const { props, currentTab, reloads } = openPage({ pending_items: { data: [] } })

	props.tabs = { current: "items" }
	await nextTick()

	assert.equal(currentTab.value, "pending_items")
	assert.deepEqual(reloads.map((reload) => reload.only), [["items"]])

	props.items = { data: [{ id: 1 }] }
	reloads[0].onSuccess()

	assert.equal(currentTab.value, "items")
})

test("rows left from an earlier look at the tab are fetched again", async () => {
	const { props, currentTab, reloads } = openPage({ pending_items: { data: [] }, items: { data: [{ id: 1 }] } })

	props.tabs = { current: "items" }
	await nextTick()

	assert.equal(currentTab.value, "pending_items")
	assert.deepEqual(reloads.map((reload) => reload.only), [["items"]])
})

test("a full response shows its tab at once", async () => {
	const { props, currentTab, reloads } = openPage({ pending_items: { data: [] } })

	Object.assign(props, { tabs: { current: "items" }, pending_items: undefined, items: { data: [] } })
	await nextTick()

	assert.equal(currentTab.value, "items")
	assert.equal(reloads.length, 0)
})

test("a reload that stays on the same tab changes nothing", async () => {
	const { props, currentTab, reloads } = openPage({ pending_items: { data: [] } })

	props.tabs = { current: "pending_items" }
	await nextTick()

	assert.equal(currentTab.value, "pending_items")
	assert.equal(reloads.length, 0)
})

test("a full response without the rows of a tab opened by hand goes back to the server's tab", async () => {
	const { props, currentTab, reloads } = openPage({ pending_items: { data: [] }, done_items: { data: [] } })
	currentTab.value = "done_items"
	await nextTick()

	Object.assign(props, { done_items: undefined, pending_items: { data: [{ id: 1 }] } })
	await nextTick()

	assert.equal(currentTab.value, "pending_items")
	assert.equal(reloads.length, 0)
})

test("new rows for a tab opened by hand do not take the user off it", async () => {
	const { props, currentTab, reloads } = openPage({ pending_items: { data: [] }, done_items: { data: [] } })
	currentTab.value = "done_items"
	await nextTick()

	props.done_items = { data: [{ id: 1 }] }
	await nextTick()

	assert.equal(currentTab.value, "done_items")
	assert.equal(reloads.length, 0)
})
