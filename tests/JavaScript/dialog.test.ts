/*
    * Author: Vika Aqordi
    * Created on: 2026-12-28 14:00
    * Github: https://github.com/aqordeon
    * Copyright: 2026
*/

import assert from "node:assert/strict"
import { readdirSync, readFileSync } from "node:fs"
import { join } from "node:path"
import test, { beforeEach } from "node:test"
import { offsetInsideViewport, sectionAttributes, widthAtViewport } from "../../resources/js/Composables/dialogLayout.ts"
import {
	isLayerOpenAbove,
	isTopDialog,
	pushDialog,
	removeDialog,
	useIsTopModalDialog,
	zIndexAbove,
} from "../../resources/js/Composables/overlayLayers.ts"
import { lockPageScroll, unlockPageScroll } from "../../resources/js/Composables/pageScrollLock.ts"

class FakeElement {
	id = ""
	zIndex = "auto"
	isShown = true
	isClosing = false
	children: FakeElement[] = []
	owner: FakeElement | null = null
	inlineDropdown: FakeElement | null = null
	style: Record<string, string> = { overflow: "", paddingRight: "" }

	constructor(options: Partial<FakeElement> = {}) {
		Object.assign(this, options)
	}

	getClientRects() { return this.isShown ? [{}] : [] }
	contains(element: FakeElement): boolean { return element === this || this.children.some((child) => child.contains(element)) }
	closest() { return this.owner }
	querySelector() { return this.inlineDropdown }
	matches() { return this.isClosing }
}

const body = new FakeElement()
let floatingLayers: FakeElement[] = []

Object.assign(globalThis, {
	HTMLElement: FakeElement,
	Element: FakeElement,
	window: { innerWidth: 1015 },
	document: { body, documentElement: { clientWidth: 1000 }, querySelectorAll: () => floatingLayers },
	getComputedStyle: (element: FakeElement) => ({ zIndex: element.zIndex }),
})

const dialog = (id: string, options: Partial<FakeElement> = {}, isModal = true) => {
	const mask = new FakeElement({ zIndex: "1000", ...options })
	pushDialog({ id, isModal, mask: mask as any })
	return mask as any
}

beforeEach(() => {
	["a", "b", "c"].forEach(removeDialog)
	floatingLayers = []
})

test("the dialog opened last is the one on top, and closing it gives the place back", () => {
	dialog("a")
	dialog("b")
	assert.equal(isTopDialog("b"), true)
	assert.equal(isTopDialog("a"), false)
	removeDialog("b")
	assert.equal(isTopDialog("a"), true)
})

test("a floating dialog over a modal one leaves the focus trap with the modal one", () => {
	const isTopModal = useIsTopModalDialog("a")
	dialog("a")
	dialog("b", {}, false)
	assert.equal(isTopModal.value, true)
	dialog("c")
	assert.equal(isTopModal.value, false)
})

test("a dialog starts at 1000 and goes over what it was opened from", () => {
	assert.equal(zIndexAbove([]), 1000)
	assert.equal(zIndexAbove([new FakeElement({ zIndex: "1101" }) as any]), 1101)
	dialog("a", { zIndex: "1200" })
	assert.equal(zIndexAbove([]), 1200)
})

test("Escape belongs to a dropdown that is open over the dialog", () => {
	const mask = dialog("a")
	assert.equal(isLayerOpenAbove(mask, null), false)
	floatingLayers = [new FakeElement({ zIndex: "1001" })]
	assert.equal(isLayerOpenAbove(mask, null), true)
	floatingLayers = [new FakeElement({ zIndex: "1001", isClosing: true })]
	assert.equal(isLayerOpenAbove(mask, null), false)
	floatingLayers = [new FakeElement({ zIndex: "1001", isShown: false })]
	assert.equal(isLayerOpenAbove(mask, null), false)
	floatingLayers = [new FakeElement({ zIndex: "900" })]
	assert.equal(isLayerOpenAbove(mask, null), false)
})

test("Escape belongs to an open multiselect inside the dialog, and to another dialog that has the focus", () => {
	const mask = dialog("a", { inlineDropdown: new FakeElement() })
	assert.equal(isLayerOpenAbove(mask, null), true)
	mask.inlineDropdown = null
	assert.equal(isLayerOpenAbove(mask, new FakeElement({ owner: new FakeElement() }) as any), true)
	const panel = new FakeElement()
	mask.children = [panel]
	assert.equal(isLayerOpenAbove(mask, new FakeElement({ owner: panel }) as any), false)
})

test("the page scrolls again only when the last dialog is closed", () => {
	body.style = { overflow: "auto", paddingRight: "4px" }
	lockPageScroll()
	lockPageScroll()
	assert.deepEqual(body.style, { overflow: "hidden", paddingRight: "15px" })
	unlockPageScroll()
	assert.equal(body.style.overflow, "hidden")
	unlockPageScroll()
	unlockPageScroll()
	assert.deepEqual(body.style, { overflow: "auto", paddingRight: "4px" })
})

test("breakpoints: the last matching one in the list wins, as in PrimeVue", () => {
	const breakpoints = { "1280px": "70vw", "992px": "80vw", "640px": "95vw" }
	assert.equal(widthAtViewport(breakpoints, 1400), null)
	assert.equal(widthAtViewport(breakpoints, 1280), "70vw")
	assert.equal(widthAtViewport(breakpoints, 700), "80vw")
	assert.equal(widthAtViewport(breakpoints, 400), "95vw")
	assert.equal(widthAtViewport(undefined, 400), null)
})

test("a dragged dialog stays inside the window", () => {
	const box = { left: 100, top: 50, right: 500, bottom: 350 }
	const viewport = { width: 1000, height: 800 }
	assert.deepEqual(offsetInsideViewport({ x: 20, y: 30 }, box, viewport), { x: 20, y: 30 })
	assert.deepEqual(offsetInsideViewport({ x: -900, y: -900 }, box, viewport), { x: -100, y: -50 })
	assert.deepEqual(offsetInsideViewport({ x: 900, y: 900 }, box, viewport), { x: 500, y: 450 })
})

test("pt sections are a class string or an object", () => {
	assert.deepEqual(sectionAttributes("p-0"), { class: "p-0" })
	assert.deepEqual(sectionAttributes({ class: "p-0" }), { class: "p-0" })
	assert.deepEqual(sectionAttributes(undefined), {})
})

test("nothing takes Dialog from PrimeVue", () => {
	const root = join(import.meta.dirname, "../../resources/js")
	const offenders = readdirSync(root, { recursive: true, encoding: "utf8" })
		.filter((file) => /\.(vue|ts|js)$/.test(file))
		.filter((file) => {
			const source = readFileSync(join(root, file), "utf8")
			return /["']primevue\/dialog["']/.test(source) || /import\s*\{[^}]*\bDialog\b[^}]*\}\s*from\s*["']primevue["']/.test(source)
		})
	assert.deepEqual(offenders, [])
})

const dialogSource = () => readFileSync(join(import.meta.dirname, "../../resources/js/Components/Utils/Dialog.vue"), "utf8")

test("the dialog keeps Tab inside but never takes the focus back from a click outside", () => {
	assert.doesNotMatch(dialogSource(), /FocusLock/)
	assert.match(dialogSource(), /focusMayGoAnywhereByClick = \(\) => \[document\.body\]/)
})

test("a dialog can be dragged by its header unless the caller says it cannot, as in PrimeVue", () => {
	assert.match(dialogSource(), /draggable: true,/)
})

test("Escape still closes the dialog when a closed dropdown inside it marked the key as handled", () => {
	assert.doesNotMatch(dialogSource(), /defaultPrevented/)
})
