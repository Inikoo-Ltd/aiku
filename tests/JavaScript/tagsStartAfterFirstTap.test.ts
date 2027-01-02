import assert from "node:assert/strict"
import { readFileSync } from "node:fs"
import test from "node:test"
import vm from "node:vm"

const blade = readFileSync(new URL("../../resources/views/app-iris.blade.php", import.meta.url), "utf8")
const loaderStart = blade.indexOf("<script>", blade.indexOf("Third parties (GTM)")) + "<script>".length
const tagLoaderScript = blade
	.slice(loaderStart, blade.indexOf("</script>", loaderStart))
	.replace(/^\s*@(if|endif).*$/gm, "")
	.replace(/\{\{[^}]*google_tag_gateway_path[^}]*\}\}/g, "https://tags.test")
	.replace(/\{\{[^}]*google_tag_id[^}]*\}\}/g, "GTM-TEST")

const openPage = ({ isLoadedByGateway = true } = {}) => {
	const listeners: Record<string, Function[]> = {}
	const frames: Function[] = []
	const timers: { run: Function, delay: number }[] = []
	const scripts: { src?: string }[] = []
	const window: Record<string, any> = {
		google_tags_first_party: isLoadedByGateway ? ["GTM-TEST"] : [],
		dataLayer: [],
		addEventListener: (type: string, listener: Function) => (listeners[type] ??= []).push(listener),
		removeEventListener: (type: string, listener: Function) => { listeners[type] = (listeners[type] ?? []).filter((kept) => kept !== listener) },
	}

	vm.runInNewContext(tagLoaderScript, {
		window,
		document: { readyState: "complete", createElement: () => ({}), head: { appendChild: (script: { src?: string }) => scripts.push(script) } },
		requestAnimationFrame: (run: Function) => frames.push(run),
		setTimeout: (run: Function, delay: number) => timers.push({ run, delay }),
	})

	const hasStarted = () => (window.gtmDataLayer as { event?: string }[]).filter((entry) => entry.event === "gtm.js").length

	return {
		scripts,
		hasStarted,
		interact: (type: string) => (listeners[type] ?? []).slice().forEach((listener) => listener({ type })),
		paint: () => frames.splice(0).forEach((run) => run()),
		runTimers: (delay: number) => timers.filter((timer) => timer.delay === delay).forEach((timer) => timers.splice(timers.indexOf(timer), 1)[0].run()),
	}
}

test("pressing down starts nothing, so the tags cannot run while the finger is still on the screen", () => {
	const page = openPage()

	page.interact("pointerdown")
	page.interact("touchstart")
	page.interact("keydown")
	page.paint()
	page.runTimers(0)

	assert.equal(page.hasStarted(), 0)
})

test("the end of the first tap does not start the tags itself: they start after the page has been drawn again", () => {
	const page = openPage()

	page.interact("pointerup")
	assert.equal(page.hasStarted(), 0)

	page.runTimers(0)
	assert.equal(page.hasStarted(), 0)

	page.paint()
	assert.equal(page.hasStarted(), 0)

	page.runTimers(0)
	assert.equal(page.hasStarted(), 1)
})

test("the tags start once, whatever follows the first tap", () => {
	const page = openPage()

	page.interact("pointerup")
	page.interact("keyup")
	page.interact("scroll")
	page.paint()
	page.runTimers(0)
	page.runTimers(3500)

	assert.equal(page.hasStarted(), 1)
})

test("a visitor who touches nothing gets the tags straight from the timer after load", () => {
	const page = openPage()

	page.runTimers(3500)

	assert.equal(page.hasStarted(), 1)
})

test("without the gateway the Tag Manager script is added after the first tap has been drawn", () => {
	const page = openPage({ isLoadedByGateway: false })

	page.interact("keyup")
	assert.equal(page.scripts.length, 0)

	page.paint()
	page.runTimers(0)

	assert.equal(page.scripts.length, 1)
	assert.equal(page.scripts[0].src, "https://tags.test/gtm.js?id=GTM-TEST&l=gtmDataLayer")
})
