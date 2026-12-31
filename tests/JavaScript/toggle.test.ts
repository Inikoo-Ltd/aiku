/*
    * Author: Vika Aqordi
    * Created on: 2026-12-31 08:50
    * Github: https://github.com/aqordeon
    * Copyright: 2026
*/

import assert from "node:assert/strict"
import { mkdtempSync, readdirSync, readFileSync, rmSync, writeFileSync } from "node:fs"
import { createRequire } from "node:module"
import { tmpdir } from "node:os"
import { join } from "node:path"
import test from "node:test"
import { pathToFileURL } from "node:url"
import { createRenderer, h, nextTick, reactive } from "vue"

const compiler = createRequire(import.meta.url)("@vue/compiler-sfc")
const scripts = join(import.meta.dirname, "../../resources/js")
const folder = mkdtempSync(join(tmpdir(), "toggle-"))
const stubs = join(folder, "stubs.mjs")
writeFileSync(stubs, `
export const FontAwesomeIcon = { inheritAttrs: false, props: ["icon"], render() { return this.icon } }
export default { inheritAttrs: false, render: () => "loading" }
export const faTimes = {}
export const faCheck = {}
export const library = { add: () => {} }
`)

const { descriptor } = compiler.parse(readFileSync(join(scripts, "Components/Pure/Toggle.vue"), "utf8"))
const code = compiler.compileScript(descriptor, { id: "Toggle", inlineTemplate: true }).content
	.replace(/(from\s*)["']vue["']/g, `$1${JSON.stringify(import.meta.resolve("vue"))}`)
	.replace(/(from\s*)["'](?:@fortawesome\/[^"']+|@fal|@far|\.\.\/Utils\/LoadingIcon\.vue)["']/g, `$1${JSON.stringify(pathToFileURL(stubs).href)}`)
const file = join(folder, "Toggle.mts")
writeFileSync(file, code)
const Toggle = (await import(pathToFileURL(file).href)).default
rmSync(folder, { recursive: true, force: true })

type Node = Record<string, any>

const { createApp } = createRenderer<Node, Node>({
	createElement: (tag) => ({ __v_skip: true, tag, props: {}, children: [], parent: null }),
	createText: (text) => ({ text, parent: null }),
	createComment: (comment) => ({ comment, parent: null }),
	insert: (child, parent, anchor) => {
		child.parent = parent
		const at = anchor ? parent.children.indexOf(anchor) : -1
		parent.children.splice(at < 0 ? parent.children.length : at, 0, child)
	},
	remove: (child) => { child.parent.children.splice(child.parent.children.indexOf(child), 1) },
	setElementText: (node, text) => { node.children = [{ text, parent: node }] },
	setText: (node, text) => { node.text = text },
	parentNode: (node) => node.parent,
	nextSibling: (node) => node.parent?.children[node.parent.children.indexOf(node) + 1] ?? null,
	patchProp: (target, key, previous, next) => { target.props[key] = next },
})

const textOf = (node: Node): string => node.text ?? (node.children ?? []).map(textOf).join("")

const mount = (attributes: Record<string, any> = {}, isSaved = true) => {
	const props = reactive(attributes)
	const events: unknown[] = []
	const root: Node = { children: [], parent: null }
	createApp({
		render: () => h(Toggle, {
			...props,
			"onUpdate:modelValue": (value: unknown) => {
				events.push(value)
				if (isSaved) {
					props.modelValue = value
				}
			},
		}),
	}).mount(root)
	const button = () => root.children.find((child: Node) => child.tag === "button")!

	return {
		props,
		events,
		button,
		press: async () => { button().props.onClick({}); await nextTick() },
	}
}

test("a press gives the other value", async () => {
	const toggle = mount({ modelValue: false })
	await toggle.press()
	await toggle.press()

	assert.deepEqual(toggle.events, [true, false])
})

test("on is green and says so to a screen reader", () => {
	const on = mount({ modelValue: true }).button()
	const off = mount({ modelValue: false }).button()

	assert.equal(on.props.role, "switch")
	assert.equal(on.props.type, "button")
	assert.equal(on.props["aria-checked"], true)
	assert.match(on.props.class, /bg-green-500/)
	assert.equal(off.props["aria-checked"], false)
	assert.doesNotMatch(off.props.class, /bg-green-500/)
})

test("it keeps the value of the page until the page changes it", async () => {
	const toggle = mount({ modelValue: false }, false)
	await toggle.press()

	assert.deepEqual(toggle.events, [true])
	assert.equal(toggle.button().props["aria-checked"], false)

	toggle.props.modelValue = true
	await nextTick()
	assert.equal(toggle.button().props["aria-checked"], true)
})

test("a missing value is off", async () => {
	for (const modelValue of [undefined, null]) {
		const toggle = mount({ modelValue })
		assert.equal(toggle.button().props["aria-checked"], false)
		await toggle.press()
		assert.deepEqual(toggle.events, [true])
	}
})

test("trueValue and falseValue replace true and false", async () => {
	const toggle = mount({ modelValue: "closed", trueValue: "open", falseValue: "closed" })
	assert.equal(toggle.button().props["aria-checked"], false)

	await toggle.press()
	assert.equal(toggle.button().props["aria-checked"], true)
	await toggle.press()

	assert.deepEqual(toggle.events, ["open", "closed"])
})

test("a press while it saves is ignored", async () => {
	const toggle = mount({ modelValue: false, loading: true })
	await toggle.press()

	assert.deepEqual(toggle.events, [])
	assert.equal(toggle.button().props["aria-busy"], true)
	assert.equal(textOf(toggle.button()), "loading")
})

test("inputId, disabled, aria-label and class reach the button", () => {
	const { props } = mount({ modelValue: true, inputId: "is-active", disabled: true, "aria-label": "Active", class: "order-1" }).button()

	assert.equal(props.id, "is-active")
	assert.equal(props.disabled, true)
	assert.equal(props["aria-label"], "Active")
	assert.match(props.class, /order-1/)
})

test("the knob shows a check or a cross, and nothing with hideIcon", () => {
	assert.equal(textOf(mount({ modelValue: true }).button()), "far fa-check")
	assert.equal(textOf(mount({ modelValue: false }).button()), "fal fa-times")
	assert.equal(textOf(mount({ modelValue: true, hideIcon: true }).button()), "")
})

test("no page uses the PrimeVue switch or its class names", () => {
	const offenders = readdirSync(scripts, { recursive: true, encoding: "utf8" })
		.filter((path) => /\.(vue|ts|js)$/.test(path))
		.filter((path) => {
			const source = readFileSync(join(scripts, path), "utf8")

			return /primevue\/(toggleswitch|inputswitch)["']/.test(source)
				|| /import\s*\{[^}]*\b(ToggleSwitch|InputSwitch)\b[^}]*\}\s*from\s*["']primevue["']/.test(source)
				|| /p-(toggleswitch|inputswitch)/.test(source)
		})

	assert.deepEqual(offenders, [])
})
