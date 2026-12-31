/*
    * Author: Vika Aqordi
    * Created on: 2026-12-31 09:03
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
const folder = mkdtempSync(join(tmpdir(), "segment-field-"))

const compileComponent = async (name: string) => {
	const { descriptor } = compiler.parse(readFileSync(join(scripts, `Components/Pure/${name}.vue`), "utf8"))
	const code = compiler.compileScript(descriptor, { id: name, inlineTemplate: true }).content
		.replace(/(from\s*)["']vue["']/g, `$1${JSON.stringify(import.meta.resolve("vue"))}`)
		.replace(/(from\s*)["']@\/Composables\/selectOptions["']/g, `$1${JSON.stringify(pathToFileURL(join(scripts, "Composables/selectOptions.ts")).href)}`)
	const file = join(folder, `${name}.mts`)
	writeFileSync(file, code)

	return (await import(pathToFileURL(file).href)).default
}

const SelectButton = await compileComponent("SelectButton")
const ToggleButton = await compileComponent("ToggleButton")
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

const buttonsOf = (node: Node): Node[] => (node.tag === "button" ? [node] : (node.children ?? []).flatMap(buttonsOf))

const mount = (component: any, attributes: Record<string, any> = {}, followsModel = true) => {
	const props = reactive(attributes)
	const events: unknown[] = []
	const app = createApp({
		render: () => h(component, {
			...props,
			"onUpdate:modelValue": (value: unknown) => {
				events.push(value)
				if (followsModel) {
					props.modelValue = value
				}
			},
		}),
	})
	const root: Node = { children: [] }
	app.mount(root)
	const field = root.children.find((node: Node) => node.tag)

	return {
		field,
		props,
		events,
		buttons: () => buttonsOf(field),
		pressed: () => buttonsOf(field).map((button) => button.props["aria-pressed"]),
		press: async (index: number) => {
			buttonsOf(field)[index].props.onClick()
			await nextTick()
		},
	}
}

const options = [{ label: "Daily", value: "day" }, { label: "Weekly", value: "week" }, { label: "Monthly", value: "month", locked: true }]
const fields = { options, optionLabel: "label", optionValue: "value" }

test("the group and its buttons can be read by assistive technology", () => {
	const { field, buttons, pressed } = mount(SelectButton, { ...fields, modelValue: "week", "aria-label": "Interval", class: "w-full" })
	assert.equal(field.props.role, "group")
	assert.equal(field.props["aria-label"], "Interval")
	assert.match(field.props.class, /\bapp-segments\b.*\bw-full\b/)
	assert.deepEqual(pressed(), [false, true, false])
	assert.ok(buttons().every((button) => button.props.type === "button"))
	assert.match(buttons()[1].props.class, /\bapp-segment-checked\b/)
})

test("a press selects, and a second press empties unless allowEmpty is off", async () => {
	const free = mount(SelectButton, { ...fields, modelValue: "day" })
	await free.press(1)
	await free.press(1)
	assert.deepEqual(free.events, ["week", null])

	const required = mount(SelectButton, { ...fields, modelValue: "day", allowEmpty: false })
	await required.press(0)
	await required.press(1)
	assert.deepEqual(required.events, ["week"])
})

test("multiple keeps a list, and at least one when allowEmpty is off", async () => {
	const free = mount(SelectButton, { ...fields, multiple: true })
	await free.press(0)
	await free.press(1)
	await free.press(0)
	await free.press(1)
	assert.deepEqual(free.events, [["day"], ["day", "week"], ["week"], []])

	const required = mount(SelectButton, { ...fields, multiple: true, allowEmpty: false, modelValue: ["day"] })
	await required.press(0)
	assert.deepEqual(required.events, [])
	assert.deepEqual(required.pressed(), [true, false, false])
})

test("options can be plain text, booleans, null or whole objects", async () => {
	const text = mount(SelectButton, { options: ["left", "right"], modelValue: "left" })
	await text.press(1)
	assert.deepEqual(text.events, ["right"])

	const choices = mount(SelectButton, { options: [{ label: "All", value: null }, { label: "No", value: false }], optionLabel: "label", optionValue: "value", modelValue: null })
	assert.deepEqual(choices.pressed(), [true, false])
	await choices.press(1)
	assert.deepEqual(choices.pressed(), [false, true])

	const objects = mount(SelectButton, { options: [{ id: 1, name: "a" }, { id: 2, name: "b" }], optionLabel: "name", dataKey: "id", modelValue: { id: 2 } })
	assert.deepEqual(objects.pressed(), [false, true])
})

test("disabled reaches every button, optionDisabled only its own", () => {
	const disabled = (attributes: Record<string, any>) => mount(SelectButton, { ...fields, ...attributes }).buttons().map((button) => !!button.props.disabled)
	assert.deepEqual(disabled({ disabled: true }), [true, true, true])
	assert.deepEqual(disabled({ optionDisabled: "locked" }), [false, false, true])
	assert.deepEqual(disabled({}), [false, false, false])
})

test("a press shows at once, and a later value from the page wins", async () => {
	const { props, pressed, press } = mount(SelectButton, { ...fields, modelValue: "day" }, false)
	await press(1)
	assert.deepEqual(pressed(), [false, true, false])
	props.modelValue = "month"
	await nextTick()
	assert.deepEqual(pressed(), [false, false, true])
})

test("ToggleButton flips a boolean", async () => {
	const { events, press, pressed, field } = mount(ToggleButton, { modelValue: undefined, onLabel: "Active", offLabel: "Inactive", disabled: true })
	assert.equal(field.props.disabled, true)
	assert.deepEqual(pressed(), [false])
	await press(0)
	await press(0)
	assert.deepEqual(events, [true, false])
})

test("no page goes back to PrimeVue's SelectButton or ToggleButton", () => {
	const offenders = readdirSync(join(scripts, ".."), { recursive: true, encoding: "utf8" })
		.filter((path) => /\.(vue|ts|js|css|scss)$/.test(path))
		.filter((path) => {
			const source = readFileSync(join(scripts, "..", path), "utf8")

			return /primevue\/(selectbutton|togglebutton)\b/i.test(source)
				|| /import\s*(type\s*)?\{[^}]*\b(SelectButton|ToggleButton)\b[^}]*\}\s*from\s*["']primevue["']/.test(source)
				|| /\.p-(selectbutton|togglebutton)\b/.test(source)
		})
	assert.deepEqual(offenders, [])
})
