import assert from "node:assert/strict"
import { mkdtempSync, readFileSync, rmSync, writeFileSync } from "node:fs"
import { createRequire } from "node:module"
import { tmpdir } from "node:os"
import { join } from "node:path"
import test from "node:test"
import { pathToFileURL } from "node:url"
import { createHydrationRenderer, defineAsyncComponent, h, inject, nextTick, provide, reactive } from "vue"

const irisFolder = join(import.meta.dirname, "../../resources/js/Iris")
const folder = mkdtempSync(join(tmpdir(), "iris-block-"))
writeFileSync(join(folder, "blocks.mjs"), "export const blocks = {}\nexport const getIrisComponent = (type) => blocks[type]\n")
const blocksUrl = pathToFileURL(join(folder, "blocks.mjs")).href
const compiler = createRequire(import.meta.url)("@vue/compiler-sfc")
const { descriptor } = compiler.parse(readFileSync(join(irisFolder, "Components/IrisBlockRenderer.vue"), "utf8"))
const code = compiler.compileScript(descriptor, { id: "IrisBlockRenderer", inlineTemplate: true }).content
	.replace(/(from\s*)["']vue["']/g, `$1${JSON.stringify(import.meta.resolve("vue"))}`)
	.replace('"@/Iris/Composables/getIrisComponents"', JSON.stringify(blocksUrl))
	.replace('"@/Iris/Composables/holdLoggedOutUntil"', JSON.stringify(pathToFileURL(join(irisFolder, "Composables/holdLoggedOutUntil.ts")).href))
writeFileSync(join(folder, "IrisBlockRenderer.mts"), code)
const { blocks } = await import(blocksUrl)
const IrisBlockRenderer = (await import(pathToFileURL(join(folder, "IrisBlockRenderer.mts")).href)).default
rmSync(folder, { recursive: true, force: true })

class FakeNode {
	childNodes: FakeNode[] = []
	parentNode: FakeNode | null = null
	isConnected = true
	namespaceURI = ""
	nodeType: number
	tagName: string
	data: string
	constructor(nodeType: number, tagName = "", data = "", children: FakeNode[] = []) {
		this.nodeType = nodeType
		this.tagName = tagName
		this.data = data
		children.forEach((child) => this.insert(child))
	}
	insert(child: FakeNode, before: FakeNode | null = null) {
		child.parentNode?.remove(child)
		child.parentNode = this
		this.childNodes.splice(before ? this.childNodes.indexOf(before) : this.childNodes.length, 0, child)
	}
	remove(child: FakeNode) {
		this.childNodes.splice(this.childNodes.indexOf(child), 1)
		child.parentNode = null
	}
	hasChildNodes() { return this.childNodes.length > 0 }
	hasAttribute() { return false }
	getAttribute() { return null }
	get firstChild() { return this.childNodes[0] ?? null }
	get nextSibling(): FakeNode | null { return this.parentNode?.childNodes[this.parentNode.childNodes.indexOf(this) + 1] ?? null }
	get textContent(): string { return this.nodeType === 3 ? this.data : this.childNodes.map((child) => child.textContent).join("") }
	set textContent(text: string) { this.childNodes = []; this.insert(textNode(text)) }
}
const element = (tagName: string, ...children: FakeNode[]) => new FakeNode(1, tagName.toUpperCase(), "", children)
const textNode = (data: string) => new FakeNode(3, "", data)
const comment = (data: string) => new FakeNode(8, "", data)

Object.assign(globalThis, { HTMLElement: class {}, SVGElement: class {}, MathMLElement: class {} })

const { createApp } = createHydrationRenderer<any, any>({
	patchProp: () => {},
	insert: (child, parent, anchor) => parent.insert(child, anchor),
	remove: (child) => child.parentNode?.remove(child),
	createElement: (tag) => element(tag),
	createText: textNode,
	createComment: comment,
	setText: (node, text) => { node.data = text },
	setElementText: (node, text) => { node.textContent = text },
	parentNode: (node) => node.parentNode,
	nextSibling: (node) => node.nextSibling,
} as any)

const settle = async () => { for (let turn = 0; turn < 10; turn++) { await nextTick() } }

const openPage = (layout: any, cachedHtml: FakeNode | null) => {
	let chunkArrives: (block: object) => void = () => {}
	const seen: boolean[] = []
	const block = {
		setup: () => {
			const blockLayout = inject<any>("layout")
			blockLayout.buttonBasket = "written by the block"
			return () => {
				seen.push(blockLayout.iris.is_logged_in)
				return h("section", blockLayout.iris.is_logged_in ? [h("b", "£4.20"), h("i", blockLayout.iris.shop)] : [h("a", "See wholesale prices")])
			}
		},
	}
	blocks["family-2"] = defineAsyncComponent(() => new Promise<any>((resolve) => { chunkArrives = resolve }))
	const complaints: string[] = []
	const { warn, error } = console
	console.warn = console.error = (...message) => { complaints.push(message.join(" ")) }
	const container = element("div", ...(cachedHtml ? [cachedHtml] : []))
	const app = createApp({
		setup: () => {
			provide("layout", layout)
			return () => h("main", [h(IrisBlockRenderer, { type: "family-2", code: "family-2", fieldValue: {}, indexBlock: 0, screenType: "desktop" })])
		},
	})
	app.mount(container, Boolean(cachedHtml))

	return {
		seen,
		complaints,
		shown: () => container.textContent,
		chunkArrives: async () => { chunkArrives(block); await settle() },
		close: () => { Object.assign(console, { warn, error }) },
	}
}

const loggedOutHtml = () => element("main", comment("["), comment(""), element("section", element("a", textNode("See wholesale prices"))), comment("]"))

test("a block whose code arrives after the login is known matches the logged-out HTML first, then shows the login", async () => {
	const layout = reactive<any>({ iris: { is_logged_in: false, shop: "UK" } })
	const page = openPage(layout, loggedOutHtml())
	try {
		layout.iris = { ...layout.iris, is_logged_in: true }
		await settle()
		assert.equal(page.shown(), "See wholesale prices")

		await page.chunkArrives()
	} finally {
		page.close()
	}

	assert.deepEqual(page.complaints, [])
	assert.deepEqual(page.seen, [false, true])
	assert.equal(page.shown(), "£4.20UK")
	assert.equal(layout.iris.is_logged_in, true)
	assert.equal(layout.buttonBasket, "written by the block")
})

test("a logged-out visitor keeps the HTML as it came and the block is drawn once", async () => {
	const page = openPage(reactive<any>({ iris: { is_logged_in: false } }), loggedOutHtml())
	try {
		await page.chunkArrives()
	} finally {
		page.close()
	}

	assert.deepEqual(page.complaints, [])
	assert.deepEqual(page.seen, [false])
	assert.equal(page.shown(), "See wholesale prices")
})

test("a page opened from inside the shop is drawn logged in straight away", async () => {
	const page = openPage(reactive<any>({ iris: { is_logged_in: true, shop: "UK" } }), null)
	try {
		await page.chunkArrives()
	} finally {
		page.close()
	}

	assert.equal(page.seen.includes(false), false)
	assert.equal(page.shown(), "£4.20UK")
})
