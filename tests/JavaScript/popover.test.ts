/*
    * Author: Vika Aqordi
    * Created on: 2026-12-28 20:00
    * Github: https://github.com/aqordeon
    * Copyright: 2026
*/

import assert from "node:assert/strict"
import { readdirSync, readFileSync } from "node:fs"
import { join } from "node:path"
import test, { beforeEach } from "node:test"
import rtlcss from "rtlcss"
import { anchorOf, toElement } from "../../resources/js/Composables/floatingAnchor.ts"
import { focusEdge } from "../../resources/js/Composables/focusEdge.ts"
import { DROPDOWN_LAYERS, MODAL_LAYERS } from "../../resources/js/Composables/overlayLayers.ts"
import { isLayerOpenedFrom, isPressOutside, openLayers, popoverZIndex, triggerOf } from "../../resources/js/Composables/popoverLayers.ts"

class FakeElement {
	zIndex = "auto"
	isShown = true
	isClosing = false
	parentElement: FakeElement | null = null
	children: FakeElement[] = []
	dropdown: FakeElement | null = null
	inlineDropdown: FakeElement | null = null

	constructor(options: Partial<FakeElement> = {}) {
		Object.assign(this, options)
	}

	getClientRects() { return this.isShown ? [{}] : [] }
	matches() { return this.isClosing }
	contains(element: FakeElement): boolean { return element === this || this.children.some((child) => child.contains(element)) }
	closest() { return this.dropdown }
	querySelector() { return this.inlineDropdown }
}

const fake = (options: Partial<FakeElement> = {}) => new FakeElement(options) as any
let layers: any[] = []

Object.assign(globalThis, {
	document: { querySelectorAll: () => layers },
	getComputedStyle: (element: FakeElement) => ({ zIndex: element.zIndex }),
})

beforeEach(() => {
	layers = []
})

test("a popover goes over the dialog, drawer or modal its button is in", () => {
	assert.equal(popoverZIndex(null), 1000)
	const dialog = fake({ zIndex: "1101" })
	assert.equal(popoverZIndex(fake({ parentElement: fake({ zIndex: "5", parentElement: dialog }) })), 1101)
	assert.equal(popoverZIndex(fake({ zIndex: "22" })), 1000)
})

test("a layer that is hidden or closing is not open", () => {
	const open = fake()
	layers = [open, fake({ isShown: false }), fake({ isClosing: true })]
	assert.deepEqual(openLayers(), [open])
})

test("Escape belongs to a dropdown opened from the popover, not to what was open before it", () => {
	const panel = fake()
	const dialogBelow = fake()
	layers = [panel, dialogBelow]
	assert.equal(isLayerOpenedFrom(panel, [dialogBelow]), false)
	layers = [panel, dialogBelow, fake()]
	assert.equal(isLayerOpenedFrom(panel, [dialogBelow]), true)
	layers = [panel]
	assert.equal(isLayerOpenedFrom(fake({ inlineDropdown: fake() }), []), true)
})

test("a press in the popover or in a dropdown opened from it is not outside", () => {
	const button = fake()
	const panel = fake({ children: [button] })
	const dropdown = fake()
	assert.equal(isPressOutside(panel, button, []), false)
	assert.equal(isPressOutside(panel, fake({ dropdown }), []), false)
	assert.equal(isPressOutside(panel, fake({ dropdown }), [dropdown]), true)
	assert.equal(isPressOutside(panel, fake(), []), true)
})

test("the trigger is still known when the popover is shown after the click has finished", () => {
	const button = fake()
	const other = fake()
	assert.equal(triggerOf({ currentTarget: button }, other), button)
	assert.equal(triggerOf({ currentTarget: null }, button), button)
	assert.equal(triggerOf(null, button), null)
})

test("a popover opens beside whatever element opened it, an SVG icon included", () => {
	const box = { left: 200, top: 100 }
	const icon = { isConnected: true, getClientRects: () => [box], getBoundingClientRect: () => box } as any
	assert.equal(anchorOf(icon).getBoundingClientRect(), box)
	assert.equal(anchorOf(icon).element, icon)
	assert.equal(toElement(icon), icon)
	assert.equal(toElement(null), null)
	assert.equal(toElement({}), null)
})

test("the script overrides the side that the right-to-left stylesheet pins", () => {
	const source = readFileSync(join(import.meta.dirname, "../../resources/js/Components/Utils/AnchoredPopover.vue"), "utf8")
	const mirrored = rtlcss.process(source.split("<style>")[1].split("</style>")[0])
	assert.match(mirrored, /\.aiku-popover \{[^}]*\bright: 0;/)
	assert.match(source, /Object\.assign\(panel\.style, .*\bright: "auto"/)
})

test("Tab goes round to the first or last element that takes the focus, past the hidden ones", () => {
	const page = globalThis.document as any
	const focusable = (isHidden = false) => {
		const element = { focus: () => { page.activeElement = isHidden ? page.activeElement : element } }
		return element
	}
	const first = focusable()
	const last = focusable()
	const panel = { querySelectorAll: () => [focusable(true), first, focusable(), last, focusable(true)] } as any
	focusEdge(panel, "first")
	assert.equal(page.activeElement, first)
	focusEdge(panel, "last")
	assert.equal(page.activeElement, last)
})

test("opening a popover leaves the focus alone: Headless UI's FocusTrap gives it to the last clicked element", () => {
	const source = readFileSync(join(import.meta.dirname, "../../resources/js/Components/Utils/AnchoredPopover.vue"), "utf8")
	assert.doesNotMatch(source, /@headlessui\/vue/)
	assert.equal(source.match(/<span data-focus-guard /g)?.length, 2)
})

test("a popover knows every layer a dialog knows, and only a dropdown counts as part of it", () => {
	let layerSelector = ""
	let dropdownSelector = ""
	const page = globalThis.document as any
	const { querySelectorAll } = page
	page.querySelectorAll = (selector: string) => {
		layerSelector = selector
		return []
	}
	openLayers()
	page.querySelectorAll = querySelectorAll
	isPressOutside(fake(), { closest: (selector: string) => { dropdownSelector = selector; return null } } as any, [])
	const layers = layerSelector.split(", ")
	const dropdowns = dropdownSelector.split(", ")
	assert.deepEqual([...DROPDOWN_LAYERS, ...MODAL_LAYERS].filter((layer) => !layers.includes(layer)), [])
	assert.deepEqual(DROPDOWN_LAYERS.filter((layer) => !dropdowns.includes(layer)), [])
	assert.deepEqual(MODAL_LAYERS.filter((layer) => dropdowns.includes(layer)), [])
})

test("nothing takes Popover from PrimeVue", () => {
	const root = join(import.meta.dirname, "../../resources/js")
	const offenders = readdirSync(root, { recursive: true, encoding: "utf8" })
		.filter((file) => /\.(vue|ts|js)$/.test(file))
		.filter((file) => {
			const source = readFileSync(join(root, file), "utf8")
			return /["']primevue\/popover["']/.test(source) || /import\s*\{[^}]*\bPopover\b[^}]*\}\s*from\s*["']primevue["']/.test(source)
		})
	assert.deepEqual(offenders, [])
})
