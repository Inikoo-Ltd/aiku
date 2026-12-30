/*
    * Author: Vika Aqordi
    * Created on: 2026-12-30 09:33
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
const folder = mkdtempSync(join(tmpdir(), "check-field-"))

const compileComponent = async (name: string) => {
	const { descriptor } = compiler.parse(readFileSync(join(scripts, `Components/Pure/${name}.vue`), "utf8"))
	const code = compiler.compileScript(descriptor, { id: name, inlineTemplate: true }).content
		.replace(/(from\s*)["']vue["']/g, `$1${JSON.stringify(import.meta.resolve("vue"))}`)
		.replace(/(from\s*)["']@\/Composables\/selectOptions["']/g, `$1${JSON.stringify(pathToFileURL(join(scripts, "Composables/selectOptions.ts")).href)}`)
	const file = join(folder, `${name}.mts`)
	writeFileSync(file, code)

	return (await import(pathToFileURL(file).href)).default
}

const Checkbox = await compileComponent("Checkbox")
const RadioButton = await compileComponent("RadioButton")
rmSync(folder, { recursive: true, force: true })

type Node = Record<string, any>

const { createApp } = createRenderer<Node, Node>({
	createElement: (tag) => ({ __v_skip: true, tag, props: {}, children: [], parent: null }),
	createText: (text) => ({ text }),
	createComment: (comment) => ({ comment }),
	insert: (child, parent) => { child.parent = parent; parent.children.push(child) },
	remove: () => {},
	setElementText: () => {},
	setText: () => {},
	parentNode: (node) => node.parent,
	nextSibling: () => null,
	patchProp: (target, key, previous, next) => { target.props[key] = next },
})

const mount = (component: any, attributes: Record<string, any> = {}) => {
	const props = reactive(attributes)
	const events: unknown[][] = []
	const app = createApp({
		render: () => h(component, {
			...props,
			"onUpdate:modelValue": (value: unknown) => { events.push(["model", value]); props.modelValue = value },
			"onUpdate:indeterminate": (value: boolean) => { events.push(["indeterminate", value]); props.indeterminate = value },
		}),
	})
	const root: Node = { children: [] }
	app.mount(root)
	const field = root.children[0]

	return {
		field,
		props,
		events,
		isChecked: () => field.props.checked === true && /\bapp-check-checked\b/.test(field.props.class),
		click: async () => {
			let blocked = false
			field.props.onClick?.({ preventDefault: () => { blocked = true } })
			if (!blocked) {
				[field.props.onChange].flat().forEach((listener) => listener({ target: field }))
			}
			await nextTick()
		},
	}
}

for (const [name, component, type] of [["Checkbox", Checkbox, "checkbox"], ["RadioButton", RadioButton, "radio"]] as const) {
	test(`${name}: the root is the native input, with inputId as its id for the label`, () => {
		const { field } = mount(component, { inputId: "agree", name: "terms", class: "mt-0.5", "aria-label": "Agree", disabled: true })

		assert.equal(field.tag, "input")
		assert.equal(field.props.type, type)
		assert.equal(field.props.id, "agree")
		assert.equal(field.props.name, "terms")
		assert.equal(field.props["aria-label"], "Agree")
		assert.equal(field.props.disabled, true)
		assert.match(field.props.class, /\bapp-check\b.*\bmt-0\.5\b/)
	})

	test(`${name}: size and invalid set their classes`, () => {
		const { field } = mount(component, { size: "small", invalid: true })

		assert.match(field.props.class, /\bapp-check-small\b/)
		assert.match(field.props.class, /\bapp-check-invalid\b/)
		assert.equal(field.props["aria-invalid"], true)
	})

	test(`${name}: a @change listener of the page runs after the model is updated`, async () => {
		const seen: unknown[] = []
		const field = mount(component, { value: "a", modelValue: null, onChange: () => seen.push(field.events.length) })
		await field.click()

		assert.deepEqual(seen, [1])
	})
}

test("a binary checkbox switches between true and false", async () => {
	const field = mount(Checkbox, { binary: "", modelValue: undefined })
	assert.equal(field.isChecked(), false)
	await field.click()
	assert.equal(field.isChecked(), true)
	await field.click()

	assert.deepEqual(field.events, [["model", true], ["model", false]])
})

test("only true ticks a binary checkbox, as in PrimeVue", () => {
	assert.equal(mount(Checkbox, { binary: true, modelValue: 1 }).isChecked(), false)
	assert.equal(mount(Checkbox, { binary: true, modelValue: "true" }).isChecked(), false)
})

test("a checkbox with a value adds and removes it in a new array", async () => {
	const list = [1, 2]
	const field = mount(Checkbox, { value: 3, modelValue: list })
	await field.click()
	assert.deepEqual(field.props.modelValue, [1, 2, 3])
	assert.equal(field.isChecked(), true)
	await field.click()

	assert.deepEqual(field.props.modelValue, [1, 2])
	assert.deepEqual(list, [1, 2])
})

test("a checkbox with a value starts an array when the model is empty", async () => {
	for (const empty of [null, undefined]) {
		const field = mount(Checkbox, { value: "a", modelValue: empty })
		assert.equal(field.isChecked(), false)
		await field.click()
		assert.deepEqual(field.props.modelValue, ["a"])
	}
})

test("a checkbox follows an array that the page changes in place", async () => {
	const field = mount(Checkbox, { value: 2, modelValue: [1] })
	field.props.modelValue.push(2)
	await nextTick()

	assert.equal(field.isChecked(), true)
})

test("objects are compared by content, numbers and texts are not mixed up", async () => {
	const field = mount(Checkbox, { value: { id: 1 }, modelValue: [{ id: 1 }, { id: 2 }] })
	assert.equal(field.isChecked(), true)
	await field.click()
	assert.deepEqual(field.props.modelValue, [{ id: 2 }])

	assert.equal(mount(Checkbox, { value: 1, modelValue: ["1"] }).isChecked(), false)
	assert.equal(mount(RadioButton, { value: { id: 1 }, modelValue: { id: 1 } }).isChecked(), true)
	assert.equal(mount(RadioButton, { value: 1, modelValue: "1" }).isChecked(), false)
})

test("an indeterminate checkbox becomes ticked with one click", async () => {
	const field = mount(Checkbox, { binary: true, indeterminate: true, modelValue: false })
	const mark = () => /\bapp-checkbox-indeterminate\b/.test(field.field.props.class)
	assert.equal(field.field.props.checked, false)
	assert.equal(mark(), true)
	await field.click()

	assert.deepEqual(field.events, [["indeterminate", false], ["model", true]])
	assert.equal(mark(), false)
	assert.equal(field.isChecked(), true)
})

test("a readonly checkbox does not change", async () => {
	const field = mount(Checkbox, { binary: true, readonly: "", modelValue: true })
	await field.click()

	assert.deepEqual(field.events, [])
	assert.equal(field.isChecked(), true)
})

test("a radio button sends its value and is on only while the model is that value", async () => {
	const field = mount(RadioButton, { value: "b", modelValue: "a" })
	assert.equal(field.isChecked(), false)
	await field.click()
	assert.deepEqual(field.events, [["model", "b"]])
	assert.equal(field.isChecked(), true)
	field.props.modelValue = "a"
	await nextTick()

	assert.equal(field.isChecked(), false)
})

test("a radio button for false or 0 is on for that value and off for an empty model", () => {
	assert.equal(mount(RadioButton, { value: false, modelValue: false }).isChecked(), true)
	assert.equal(mount(RadioButton, { value: 0, modelValue: 0 }).isChecked(), true)
	assert.equal(mount(RadioButton, { value: false, modelValue: null }).isChecked(), false)
	assert.equal(mount(RadioButton, { modelValue: undefined }).isChecked(), false)
})

test("nothing takes Checkbox or RadioButton from PrimeVue", () => {
	const offenders = readdirSync(scripts, { recursive: true, encoding: "utf8" })
		.filter((file) => /\.(vue|ts|js)$/.test(file))
		.filter((file) => {
			const source = readFileSync(join(scripts, file), "utf8")
			return /["']primevue\/(checkbox|radiobutton)["']/i.test(source)
				|| /import\s*\{[^}]*\b(Checkbox|RadioButton)\b[^}]*\}\s*from\s*["']primevue["']/.test(source)
		})
	assert.deepEqual(offenders, [])
})
