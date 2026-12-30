/*
    * Author: Vika Aqordi
    * Created on: 2026-12-30 09:09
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
const folder = mkdtempSync(join(tmpdir(), "text-field-"))

const compileComponent = async (name: string) => {
	const { descriptor } = compiler.parse(readFileSync(join(scripts, `Components/Pure/${name}.vue`), "utf8"))
	const code = compiler.compileScript(descriptor, { id: name, inlineTemplate: true }).content
		.replace(/(from\s*)["']vue["']/g, `$1${JSON.stringify(import.meta.resolve("vue"))}`)
		.replace(/(from\s*)["']@\/Composables\/useTextField["']/g, `$1${JSON.stringify(pathToFileURL(join(scripts, "Composables/useTextField.ts")).href)}`)
	const file = join(folder, `${name}.mts`)
	writeFileSync(file, code)

	return (await import(pathToFileURL(file).href)).default
}

const InputText = await compileComponent("InputText")
const Textarea = await compileComponent("Textarea")
rmSync(folder, { recursive: true, force: true })

const observers: { observed: unknown, connected: boolean, notify: () => void }[] = []
Object.assign(globalThis, {
	requestAnimationFrame: (callback: () => void) => callback(),
	ResizeObserver: class {
		record = { observed: null as unknown, connected: false, notify: () => {} }
		constructor(callback: () => void) { this.record.notify = callback; observers.push(this.record) }
		observe(target: unknown) { this.record.observed = target; this.record.connected = true }
		disconnect() { this.record.connected = false }
	},
})

type Node = Record<string, any>

const lineHeight = 20
const borders = 2
const element = (tag: string): Node => ({
	__v_skip: true, tag, props: {}, children: [], parent: null, value: "", style: {}, offsetParent: {},
	get scrollHeight() { return Math.max(this.value.split("\n").length * lineHeight, (parseInt(this.style.height) || 0) - borders) },
})

const { createApp } = createRenderer<Node, Node>({
	createElement: element,
	createText: (text) => ({ text }),
	createComment: (comment) => ({ comment }),
	insert: (child, parent) => { child.parent = parent; parent.children.push(child) },
	remove: (child) => { child.parent?.children.splice(child.parent.children.indexOf(child), 1) },
	setElementText: () => {},
	setText: () => {},
	parentNode: (node) => node.parent,
	nextSibling: () => null,
	patchProp: (target, key, previous, next) => {
		target.props[key] = next
		if (key === "value" && target.value !== (next ?? "")) {
			target.value = String(next ?? "")
		}
	},
})

const mount = (component: any, attributes: Record<string, any> = {}) => {
	const props = reactive(attributes)
	const updates: unknown[] = []
	let instance: any
	const app = createApp({
		render: () => h(component, {
			...props,
			ref: (value: unknown) => { instance = value },
			"onUpdate:modelValue": (value: unknown) => {
				updates.push(value)
				if ("modelValue" in props) {
					props.modelValue = value
				}
			},
		}),
	})
	const root = element("root")
	app.mount(root)
	const field = root.children[0]
	const type = async (value: string) => {
		field.value = value
		const listeners = [field.props.onInput].flat()
		listeners.forEach((listener) => listener({ target: field }))
		await nextTick()
	}

	return { app, field, props, updates, type, instance: () => instance }
}

for (const [name, component, tag] of [["InputText", InputText, "input"], ["Textarea", Textarea, "textarea"]] as const) {
	test(`${name}: the root is the native element, so attributes and $el reach it`, () => {
		const { field, instance } = mount(component, { id: "code", maxlength: "20", class: "w-full", "aria-label": "Code" })

		assert.equal(field.tag, tag)
		assert.equal(instance().$el, field)
		assert.equal(field.props.id, "code")
		assert.equal(field.props.maxlength, "20")
		assert.equal(field.props["aria-label"], "Code")
		assert.match(field.props.class, /\bapp-text-field\b.*\bw-full\b/)
	})

	test(`${name}: typing updates the model and clearing gives an empty string, never null`, async () => {
		const { updates, type, props } = mount(component, { modelValue: null })
		await type("abc")
		await type("")

		assert.deepEqual(updates, ["abc", ""])
		assert.equal(props.modelValue, "")
	})

	test(`${name}: null and undefined show as an empty field`, () => {
		assert.equal(mount(component, { modelValue: null }).field.value, "")
		assert.equal(mount(component).field.value, "")
	})

	test(`${name}: a change of the model from outside shows in the field`, async () => {
		const { field, props } = mount(component, { modelValue: "old" })
		props.modelValue = "new"
		await nextTick()

		assert.equal(field.value, "new")
	})

	test(`${name}: v-model.number and v-model.trim keep what is being typed`, async () => {
		const number = mount(component, { modelValue: 1, modelModifiers: { number: true } })
		await number.type("12.")
		number.props.title = "render again"
		await nextTick()
		assert.equal(number.props.modelValue, 12)

		const trimmed = mount(component, { modelValue: "hi", modelModifiers: { trim: true } })
		await trimmed.type("hi ")
		trimmed.props.title = "render again"
		await nextTick()
		assert.equal(trimmed.props.modelValue, "hi")
		assert.equal(trimmed.field.value, "hi ")
	})

	test(`${name}: defaultValue starts the field and typing survives a new render`, async () => {
		const { field, type, props } = mount(component, { defaultValue: "Area 1" })
		assert.equal(field.value, "Area 1")
		await type("Area 2")
		props.title = "render again"
		await nextTick()

		assert.equal(field.value, "Area 2")
	})

	test(`${name}: an @input listener of the page still gets the native event`, async () => {
		const seen: string[] = []
		const { type, updates } = mount(component, { modelValue: "", onInput: (event: any) => seen.push(event.target.value) })
		await type("a")

		assert.deepEqual(seen, ["a"])
		assert.deepEqual(updates, ["a"])
	})

	test(`${name}: size, fluid and invalid set their classes, unstyled leaves only the page's own`, () => {
		const styled = mount(component, { size: "small", fluid: "", invalid: true }).field
		for (const modifier of ["small", "fluid", "invalid"]) {
			assert.match(styled.props.class, new RegExp(`\\bapp-text-field-${modifier}\\b`))
		}
		assert.equal(styled.props["aria-invalid"], true)
		assert.equal("size" in styled.props, false)

		const unstyled = mount(component, { unstyled: "", class: "border-0" }).field
		assert.equal(unstyled.props.class.trim(), "border-0")
		assert.equal(mount(component).field.props["aria-invalid"], undefined)
	})
}

test("InputText is a text input unless the page gives another type", () => {
	assert.equal(mount(InputText).field.props.type, "text")
	assert.equal(mount(InputText, { type: "email" }).field.props.type, "email")
})

test("Textarea with autoResize grows and shrinks with its text", async () => {
	const { field, type } = mount(Textarea, { modelValue: "a", autoResize: "" })
	observers.at(-1)?.notify()
	assert.equal(field.style.height, "20px")
	await type("a\nb\nc")
	assert.equal(field.style.height, "60px")
	await type("a")
	assert.equal(field.style.height, "20px")
})

test("Textarea with autoResize waits until it is visible and stops watching when removed", () => {
	const { app, field } = mount(Textarea, { modelValue: "a\nb", autoResize: true })
	const observer = observers.at(-1)!
	assert.equal(observer.observed, field)

	field.offsetParent = null
	observer.notify()
	assert.equal(field.style.height, undefined)

	field.offsetParent = {}
	observer.notify()
	assert.equal(field.style.height, "40px")

	app.unmount()
	assert.equal(observer.connected, false)
})

test("Textarea without autoResize keeps its height", async () => {
	const before = observers.length
	const { field, type } = mount(Textarea, { modelValue: "" })
	await type("a\nb\nc")

	assert.equal(observers.length, before)
	assert.equal(field.style.height, undefined)
})

test("nothing takes InputText or Textarea from PrimeVue", () => {
	const offenders = readdirSync(scripts, { recursive: true, encoding: "utf8" })
		.filter((file) => /\.(vue|ts|js)$/.test(file))
		.filter((file) => {
			const source = readFileSync(join(scripts, file), "utf8")
			return /["']primevue\/(inputtext|textarea)["']/i.test(source)
				|| /import\s*\{[^}]*\b(InputText|Textarea)\b[^}]*\}\s*from\s*["']primevue["']/.test(source)
				|| /\.p-(inputtext|textarea)\b/.test(source)
		})
	assert.deepEqual(offenders, [])
})
