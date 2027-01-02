import assert from "node:assert/strict"
import { mkdtempSync, readFileSync, rmSync, writeFileSync } from "node:fs"
import { tmpdir } from "node:os"
import { join } from "node:path"
import test from "node:test"
import { pathToFileURL } from "node:url"
import { createRenderer, h } from "vue"

const shop = "http://shop.test"
const noListeners = { addEventListener: () => {}, removeEventListener: () => {} }
const browser: Record<string, any> = {
	...noListeners,
	location: new URL(`${shop}/app/basket`),
	history: {
		state: null,
		pushState(state: unknown) { this.state = state as null },
		replaceState(state: unknown) { this.state = state as null },
	},
	performance: { now: () => 0, mark: () => {}, measure: () => {}, clearMarks: () => {}, clearMeasures: () => {}, getEntriesByType: () => [{ type: "navigate" }] },
	navigator: { userAgent: "" },
	sessionStorage: { getItem: () => null, setItem: () => {}, removeItem: () => {} },
	requestAnimationFrame: (callback: () => void) => setTimeout(callback, 0),
	scrollTo: () => {},
	scrollX: 0,
	scrollY: 0,
}
browser.window = browser
Object.assign(globalThis, {
	window: browser,
	location: browser.location,
	history: browser.history,
	sessionStorage: browser.sessionStorage,
	route: (name: string, parameters: { transaction: number }) => `${shop}/${name}/${parameters.transaction}`,
	document: Object.assign(new EventTarget(), {
		querySelectorAll: () => [],
		querySelector: () => null,
		getElementById: () => null,
		documentElement: { scrollTop: 0, scrollLeft: 0 },
		body: {},
		head: {},
	}),
})

const inertiaCore = import.meta.resolve("@inertiajs/core")
const { router, http, HttpCancelledError } = await import(inertiaCore)

const folder = mkdtempSync(join(tmpdir(), "basket-lines-"))
const file = join(folder, "useBasketLines.mts")
const queueFile = join(folder, "queueBasketVisit.mts")
writeFileSync(queueFile, readFileSync(new URL("../../resources/js/Composables/queueBasketVisit.ts", import.meta.url), "utf8")
	.replace('"@inertiajs/vue3"', JSON.stringify(inertiaCore))
	.replace('"vue"', JSON.stringify(import.meta.resolve("vue")))
	.replace("SECONDS_TO_ANSWER = 20", "SECONDS_TO_ANSWER = 1"))
writeFileSync(file, readFileSync(new URL("../../resources/js/Composables/useBasketLines.ts", import.meta.url), "utf8")
	.replace('"@inertiajs/vue3"', JSON.stringify(inertiaCore))
	.replace('"vue"', JSON.stringify(import.meta.resolve("vue")))
	.replace('"@/Composables/queueBasketVisit"', JSON.stringify(pathToFileURL(queueFile).href))
	.replace('import { ctrans } from "@/Composables/useTrans"', "const ctrans = (text: string) => text")
	.replace('import { routeType } from "@/types/route"', "type routeType = { name: string, parameters: any }"))
const { useBasketLines } = await import(pathToFileURL(file).href)
const { isBasketSaving } = await import(pathToFileURL(queueFile).href)
rmSync(folder, { recursive: true, force: true })

type Answer = { refusal?: string, connectionLost?: boolean, neverAnswered?: boolean, status?: number }

let basket: Record<number, number> = {}
let sent: string[] = []
let answers: Answer[] = []

const page = (errors: Record<string, string> = {}) => ({
	component: "Basket", url: "/app/basket", version: "1", flash: {}, rememberedState: {}, props: { errors, basket: { ...basket } },
})

http.setClient({
	request: ({ method, url, data, signal }: any) => new Promise((resolve, reject) => {
		const [action, id] = new URL(url, shop).pathname.slice(1).split("/")
		const answer = method === "get" ? {} : answers.shift() ?? {}
		sent.push([method, id, data?.quantity_ordered].filter((part) => part !== undefined).join(" "))
		signal?.addEventListener("abort", () => reject(new HttpCancelledError("cancelled", url)))
		if (answer.neverAnswered) {
			return
		}
		setTimeout(() => {
			if (answer.status) {
				resolve({ status: answer.status, headers: {}, data: "Bad gateway" })
				return
			}
			if (answer.connectionLost) {
				reject(new Error("connection lost"))
				return
			}
			if (!answer.refusal && action === "update") {
				basket[Number(id)] = data.quantity_ordered
			}
			if (!answer.refusal && action === "delete") {
				delete basket[Number(id)]
			}
			resolve({ status: 200, headers: { "x-inertia": "true" }, data: JSON.stringify(page(answer.refusal ? { message: answer.refusal } : {})) })
		}, 200)
	}),
})

router.init({ initialPage: page(), resolveComponent: async (name: string) => name, swapComponent: async () => {} })

const { createApp } = createRenderer<any, any>({
	createElement: () => ({}), createText: () => ({}), createComment: () => ({}), insert: () => {}, remove: () => {},
	setElementText: () => {}, setText: () => {}, parentNode: () => null, nextSibling: () => null, patchProp: () => {},
})

const openBasket = (quantities: Record<number, number>, givenAnswers: Answer[] = []) => {
	basket = { ...quantities }
	sent = []
	answers = givenAnswers
	const saved: string[] = []
	let lines: any
	const app = createApp({
		setup() {
			lines = useBasketLines(["basket"], { onQuantitySaved: (line: any, change: number) => saved.push(`${line.id}: ${change}`) })

			return () => h("div")
		},
	})
	app.mount({})
	const line = (id: number) => ({
		id,
		quantity_ordered: basket[id],
		updateRoute: { name: "update", parameters: { transaction: id } },
		deleteRoute: { name: "delete", parameters: { transaction: id } },
	})

	return { app, lines, line, saved }
}

const wait = (milliseconds: number) => new Promise((resolve) => setTimeout(resolve, milliseconds))

test("Inertia alone never tells that the first of two quick changes was refused", async () => {
	openBasket({ 1: 2, 2: 2 }, [{ refusal: "Out of stock" }])
	const told: string[] = []
	const change = (id: number) => router.patch(`${shop}/update/${id}`, { quantity_ordered: 9 }, {
		onError: () => told.push(`${id} refused`), onSuccess: () => told.push(`${id} saved`),
	})
	change(1)
	await wait(50)
	change(2)
	await wait(500)

	assert.deepEqual(told, ["2 saved"])
})

test("of two quick changes on different lines, the refusal of the first is shown and the second is saved", async () => {
	const { lines, line, saved } = openBasket({ 1: 2, 2: 2 }, [{ refusal: "Mug is out of stock" }])
	const fieldOfTheFirst = lines.quantityFieldKey(line(1))

	lines.changeQuantity(line(1), 9)
	await wait(60)
	lines.changeQuantity(line(2), 5)
	await wait(1200)

	assert.deepEqual(sent, ["patch 1 9", "patch 2 5"])
	assert.equal(lines.errorOf(line(1)), "Mug is out of stock")
	assert.notEqual(lines.quantityFieldKey(line(1)), fieldOfTheFirst, "the field goes back to the saved quantity")
	assert.equal(lines.errorOf(line(2)), undefined)
	assert.deepEqual(basket, { 1: 2, 2: 5 })
	assert.deepEqual(saved, ["2: 3"])
})

test("a lost connection is shown on its line, the basket is read again and the next change still goes out", async () => {
	const { lines, line } = openBasket({ 1: 2, 2: 2 }, [{ connectionLost: true }])

	lines.changeQuantity(line(1), 3)
	lines.changeQuantity(line(2), 4)
	await wait(1500)

	assert.deepEqual(sent, ["patch 1 3", "get basket", "patch 2 4"])
	assert.match(lines.errorOf(line(1)), /Could not reach the server/)
	assert.deepEqual(basket, { 1: 2, 2: 4 })
})

test("only the last quantity of a line that waits is sent, and going back to the saved one sends nothing", async () => {
	const { lines, line } = openBasket({ 1: 2, 2: 2, 3: 2 })

	lines.changeQuantity(line(1), 3)
	lines.changeQuantity(line(2), 7)
	await wait(100)
	lines.changeQuantity(line(2), 8)
	lines.changeQuantity(line(3), 4)
	lines.changeQuantity(line(3), 2)
	await wait(1400)

	assert.deepEqual(sent, ["patch 1 3", "patch 2 8"])
})

test("putting the old quantity back while the new one is being saved saves the old one", async () => {
	const { lines, line, saved } = openBasket({ 1: 2 })
	const beforeTheSave = line(1)

	lines.changeQuantity(beforeTheSave, 5)
	await wait(550)
	lines.changeQuantity(beforeTheSave, 2)
	await wait(1100)

	assert.deepEqual(sent, ["patch 1 5", "patch 1 2"])
	assert.deepEqual(saved, ["1: 3", "1: -3"])
})

test("removing a line drops its waiting change, and a refused removal is shown", async () => {
	const { lines, line } = openBasket({ 1: 2, 2: 2 }, [{}, { refusal: "The order was already sent" }])

	lines.changeQuantity(line(1), 6)
	lines.removeLine(line(1))
	lines.removeLine(line(2))
	assert.equal(lines.isRemoving(line(2)), true)
	await wait(900)

	assert.deepEqual(sent, ["delete 1", "delete 2"])
	assert.equal(lines.errorOf(line(2)), "The order was already sent")
	assert.equal(lines.isRemoving(line(2)), false)
})

test("a change that is cancelled puts the field back and reads the basket again", async () => {
	const { lines, line } = openBasket({ 1: 2 })
	const field = lines.quantityFieldKey(line(1))

	lines.changeQuantity(line(1), 6)
	await wait(600)
	router.cancelAll({ async: false })
	await wait(500)

	assert.notEqual(lines.quantityFieldKey(line(1)), field)
	assert.deepEqual(sent, ["patch 1 6", "get basket"])
})

test("going to the checkout and another change wait until the basket is saved", async () => {
	const { lines, line } = openBasket({ 1: 2, 2: 2 })
	const finished: string[] = []

	lines.changeQuantity(line(1), 3)
	lines.changeQuantity(line(2), 4)
	router.patch(`${shop}/premium/7`, {}, { onSuccess: () => finished.push("premium") })
	router.visit(`${shop}/app/checkout`, { onFinish: () => finished.push("checkout") })
	await wait(1700)

	assert.deepEqual(sent, ["patch 1 3", "patch 2 4", "patch 7", "get checkout"])
	assert.deepEqual(finished, ["premium", "checkout"])
})

test("the customer stays in the basket when a change is refused on the way to the checkout", async () => {
	const { lines, line } = openBasket({ 1: 2 }, [{ refusal: "Mug is out of stock" }])

	lines.changeQuantity(line(1), 3)
	router.visit(`${shop}/app/checkout`)
	await wait(1100)

	assert.deepEqual(sent, ["patch 1 3"])
	assert.equal(lines.errorOf(line(1)), "Mug is out of stock")

	router.visit(`${shop}/app/checkout`)
	await wait(300)
	assert.deepEqual(sent, ["patch 1 3", "get checkout"])
})

test("a change that breaks does not stop the next one", async (context) => {
	context.mock.method(console, "error", () => {})
	const { lines, line } = openBasket({ 1: 2, 2: 2 })

	lines.changeQuantity({ ...line(1), updateRoute: null }, 3)
	lines.changeQuantity(line(2), 4)
	await wait(1000)

	assert.deepEqual(sent, ["patch 2 4"])
})

test("an order is not placed while a change is being saved, nor by itself once the change is refused", async () => {
	const { lines, line } = openBasket({ 1: 2 }, [{ refusal: "Mug is out of stock" }])
	const placeOrder = () => router.patch(`${shop}/pay/7`, {}, { onBefore: () => !isBasketSaving.value })

	lines.changeQuantity(line(1), 20)
	placeOrder()
	await wait(600)
	placeOrder()
	await wait(600)

	assert.deepEqual(sent, ["patch 1 20"])
	assert.equal(lines.errorOf(line(1)), "Mug is out of stock")
	assert.equal(isBasketSaving.value, false)

	placeOrder()
	await wait(300)
	assert.deepEqual(sent, ["patch 1 20", "patch 7"])
})

test("a save that is never answered is given up, shown on its line, and the page can be used again", async () => {
	const { lines, line } = openBasket({ 1: 2, 2: 2 }, [{ neverAnswered: true }])

	lines.changeQuantity(line(1), 3)
	lines.changeQuantity(line(2), 4)
	router.visit(`${shop}/app/checkout`)
	await wait(2600)

	assert.deepEqual(sent, ["patch 1 3", "get basket", "patch 2 4"])
	assert.match(lines.errorOf(line(1)), /Could not reach the server/)

	router.visit(`${shop}/app/checkout`)
	await wait(300)
	assert.equal(sent.at(-1), "get checkout")
})

test("an error page from the server is shown on the line, which can be used again", async () => {
	const { lines, line } = openBasket({ 1: 2, 2: 2 }, [{ status: 502 }, { status: 502 }])

	lines.changeQuantity(line(1), 3)
	lines.removeLine(line(2))
	router.visit(`${shop}/app/checkout`)
	await wait(1900)

	assert.equal(lines.errorOf(line(1)), "Failed to update product quantity in basket")
	assert.equal(lines.errorOf(line(2)), "Failed to remove item")
	assert.equal(lines.isSaving(line(1)), false)
	assert.equal(lines.isRemoving(line(2)), false)
	assert.ok(!sent.includes("get checkout"))
})

test("a held click whose own code breaks does not hold the next ones", async (context) => {
	context.mock.method(console, "error", () => {})
	const runnerListeners = process.listeners("unhandledRejection")
	const ignore = () => {}
	process.removeAllListeners("unhandledRejection")
	process.on("unhandledRejection", ignore)
	const { lines, line } = openBasket({ 1: 2 })

	lines.changeQuantity(line(1), 3)
	router.patch(`${shop}/premium/7`, {}, { onFinish: () => { throw new Error("broken") } })
	router.patch(`${shop}/premium/8`, {}, { onStart: () => { throw new Error("broken") } })
	await wait(2600)
	router.visit(`${shop}/app/checkout`)
	await wait(300)
	process.off("unhandledRejection", ignore)
	runnerListeners.forEach((listener) => process.on("unhandledRejection", listener))

	assert.equal(sent.at(-1), "get checkout")
	assert.equal(isBasketSaving.value, false)
})

test("after a refusal the next saved quantity is counted from the one in the basket", async () => {
	const { lines, line, saved } = openBasket({ 1: 2 }, [{ refusal: "Mug is out of stock" }])
	const beforeTheSave = line(1)

	lines.changeQuantity(beforeTheSave, 5)
	await wait(550)
	lines.changeQuantity(beforeTheSave, 4)
	await wait(1100)

	assert.deepEqual(sent, ["patch 1 5", "patch 1 4"])
	assert.deepEqual(saved, ["1: 2"])
})

test("nothing is sent once the customer left the basket", async () => {
	const { app, lines, line } = openBasket({ 1: 2 })

	lines.changeQuantity(line(1), 6)
	app.unmount()
	await wait(700)

	assert.deepEqual(sent, [])
})
