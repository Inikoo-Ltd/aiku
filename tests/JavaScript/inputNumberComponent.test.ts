import assert from "node:assert/strict"
import { mkdtempSync, readFileSync, rmSync, writeFileSync } from "node:fs"
import { createRequire } from "node:module"
import { tmpdir } from "node:os"
import { join } from "node:path"
import test from "node:test"
import { pathToFileURL } from "node:url"

const require = createRequire(import.meta.url)
const compiler = require("@vue/compiler-sfc")
const { createRenderer, h, nextTick, ref } = await import(pathToFileURL(require.resolve("@vue/runtime-core/dist/runtime-core.cjs.js")).href).then((module) => module.default)

const folder = mkdtempSync(join(tmpdir(), "input-number-"))
const runtimeUrl = pathToFileURL(require.resolve("@vue/runtime-core/dist/runtime-core.cjs.js")).href
const vueUrl = pathToFileURL(join(folder, "vue.mjs")).href
writeFileSync(join(folder, "vue.mjs"), `import runtime from ${JSON.stringify(runtimeUrl)}\nexport const { ${Object.keys(require("@vue/runtime-core")).filter((name) => /^[A-Za-z_$][\w$]*$/.test(name)).join(", ")} } = runtime\n`)

const compileComponent = async (path: string, name: string, stubs: Record<string, string>, modules: Record<string, string>) => {
	const { descriptor } = compiler.parse(readFileSync(new URL(`../../resources/js/${path}`, import.meta.url), "utf8"))
	let code: string = compiler.compileScript(descriptor, { id: name, inlineTemplate: true }).content
	for (const [source, stub] of Object.entries(stubs)) {
		code = code.replace(new RegExp(`^import .*["']${source}["'];?$`, "m"), stub)
	}
	for (const [source, url] of Object.entries({ vue: vueUrl, ...modules })) {
		code = code.replace(new RegExp(`(from\\s*)["']${source}["']`, "g"), `$1${JSON.stringify(url)}`)
	}
	writeFileSync(join(folder, name), code)

	return (await import(pathToFileURL(join(folder, name)).href)).default
}

const InputNumber = await compileComponent(
	"Components/Pure/InputNumber.vue",
	"InputNumber.mts",
	{ "@fortawesome/vue-fontawesome": "const FontAwesomeIcon = () => null", "@far": "const faAngleDown = 1, faAngleUp = 2" },
	{ "@/Composables/numberInputValue": new URL("../../resources/js/Composables/numberInputValue.ts", import.meta.url).href },
)
const QuantityInput = await compileComponent(
	"Components/Utils/QuantityInput.vue",
	"QuantityInput.mjs",
	{
		"@fortawesome/vue-fontawesome": "const FontAwesomeIcon = () => null",
		"@/Components/Pure/InputGroup.vue": "const InputGroup = (props, { slots }) => slots.default?.()",
		"@/Components/Pure/InputGroupAddon.vue": "const InputGroupAddon = (props, { slots }) => slots.default?.()",
	},
	{ "@/Components/Pure/InputNumber.vue": pathToFileURL(join(folder, "InputNumber.mts")).href },
)
rmSync(folder, { recursive: true, force: true })
const fakeDocument: { activeElement: unknown } = { activeElement: null }
Object.assign(globalThis, { document: fakeDocument })

type Node = Record<string, any>

const element = (tag: string): Node => ({
	__v_skip: true, tag, props: {}, children: [], parent: null, value: "", selectionStart: 0, selectionEnd: 0,
	setSelectionRange(start: number, end: number) { this.selectionStart = start; this.selectionEnd = end },
	select() { this.selectionStart = 0; this.selectionEnd = this.value.length },
	focus() { if (fakeDocument.activeElement !== this) { fakeDocument.activeElement = this; this.props.onFocus?.({ type: "focus" }) } },
	blur() { fakeDocument.activeElement = null; this.props.onBlur?.({ type: "blur" }) },
})

const { createApp } = createRenderer({
	createElement: element,
	createText: (text: string) => ({ text }),
	createComment: (comment: string) => ({ comment }),
	insert: (child: Node, parent: Node, anchor?: Node) => {
		child.parent = parent
		const index = anchor ? parent.children.indexOf(anchor) : -1
		parent.children.splice(index < 0 ? parent.children.length : index, 0, child)
	},
	remove: (child: Node) => child.parent?.children.splice(child.parent.children.indexOf(child), 1),
	setElementText: () => {},
	setText: () => {},
	parentNode: (node: Node) => node.parent,
	nextSibling: (node: Node) => node.parent?.children[node.parent.children.indexOf(node) + 1] ?? null,
	patchProp: (target: Node, key: string, previous: unknown, next: any) => {
		target.props[key] = next
		if (key === "value" && target.value !== next) {
			target.value = next ?? ""
			target.selectionStart = target.selectionEnd = target.value.length
		}
	},
})

const find = (node: Node, tag: string, found: Node[] = []): Node[] => {
	if (node.tag === tag) {
		found.push(node)
	}
	(node.children ?? []).forEach((child: Node) => find(child, tag, found))

	return found
}

const mount = (props: Record<string, any>, parent: (value: number | null) => unknown = (value) => value) => {
	const model = ref(props.modelValue ?? null)
	const events: [string, unknown, unknown?][] = []
	const app = createApp({
		render: () => h(InputNumber, {
			...props,
			modelValue: model.value,
			"onUpdate:modelValue": (value: number | null) => { events.push(["update", value]); model.value = parent(value) },
			onChange: (value: number | null) => events.push(["change", value]),
			onBlur: (event: { value: string }) => events.push(["blur", event.value, model.value]),
		}),
	})
	const root = element("root")
	app.mount(root)
	const input = find(root, "input")[0]

	const enter = async (inserted: string, deleteBefore = 0) => {
		let blocked = false
		input.props.onBeforeinput?.({ data: inserted || null, cancelable: true, preventDefault: () => { blocked = true } })
		if (blocked) {
			return
		}
		const start = input.selectionStart === input.selectionEnd ? input.selectionStart - deleteBefore : input.selectionStart
		input.value = input.value.slice(0, start) + inserted + input.value.slice(input.selectionEnd)
		input.selectionStart = input.selectionEnd = start + inserted.length
		input.props.onInput({ type: "input" })
		await nextTick()
	}
	const type = async (keys: string) => { for (const key of keys) await enter(key) }
	const focus = async () => { input.focus(); await nextTick(); await nextTick() }
	const blur = async () => { input.blur(); await nextTick(); await nextTick() }
	const paste = async (text: string) => { input.props.onPaste({ preventDefault() {}, clipboardData: { getData: () => text } }); await nextTick() }
	const select = () => input.select()
	const key = async (name: string) => { input.props.onKeydown({ key: name, preventDefault() {} }); await nextTick() }

	return { input, model, events, type, enter, focus, blur, paste, select, key, buttons: find(root, "button") }
}

const money = { mode: "currency", currency: "GBP", locale: "en-GB", minFractionDigits: 2, maxFractionDigits: 2 }
const percentage = { min: -100, max: 900, minFractionDigits: 0, maxFractionDigits: 2, allowEmpty: false, suffix: "%", highlightOnFocus: true, modelValue: 10 }

test("a negative percentage can be typed over a field that does not allow empty", async () => {
	const field = mount(percentage)
	await field.focus()
	await field.type("-10")
	await field.blur()

	assert.equal(field.model.value, -10)
})

test("a field that does not allow empty can be cleared and typed again", async () => {
	const field = mount({ ...money, allowEmpty: false, modelValue: 5 })
	await field.focus()
	field.select()
	await field.enter("")
	await field.type("12")
	await field.blur()

	assert.equal(field.model.value, 12)
})

test("a parent that turns an empty value into 0 does not overwrite what is being typed", async () => {
	const field = mount({ min: -360, modelValue: 0 }, (value) => value ?? 0)
	await field.focus()
	field.select()
	await field.type("-45")
	await field.blur()

	assert.equal(field.model.value, -45)
})

test("such a parent shows its 0 again once the field is left empty", async () => {
	const field = mount({ modelValue: 7 }, (value) => value ?? 0)
	await field.focus()
	field.select()
	await field.enter("")
	await field.blur()

	assert.equal(field.model.value, 0)
	assert.equal(field.input.value, "0")
})

test("a return quantity emptied by its parent to 0 goes back to its minimum of 1, as with PrimeVue", async () => {
	const field = mount({ min: 1, modelValue: 3 }, (value) => (typeof value === "number" ? value : 0))
	await field.focus()
	field.select()
	await field.enter("")
	await field.blur()

	assert.equal(field.model.value, 1)
	assert.equal(field.input.value, "1")
	assert.deepEqual(field.events.filter(([name]) => name === "change").at(-1), ["change", 1])
})

test("an A/B test length emptied through Number() goes back to its minimum of 7 days", async () => {
	const field = mount({ min: 7, max: 180, useGrouping: false, modelValue: 14 }, (value) => Number(value))
	await field.focus()
	field.select()
	await field.enter("")
	await field.blur()

	assert.equal(field.model.value, 7)
	assert.equal(field.input.value, "7")
})

test("a traffic share with a suffix emptied to 0 goes back to 1%", async () => {
	const field = mount({ min: 1, max: 99, suffix: "%", useGrouping: false, modelValue: 50 }, (value) => Number(value))
	await field.focus()
	field.select()
	await field.enter("")
	await field.blur()

	assert.equal(field.model.value, 1)
	assert.equal(field.input.value, "1%")
})

test("a field without a minimum that is emptied keeps the parent's 0", async () => {
	const field = mount({ modelValue: 4 }, (value) => (typeof value === "number" ? value : 0))
	await field.focus()
	field.select()
	await field.enter("")
	await field.blur()

	assert.equal(field.model.value, 0)
})

test("a product not yet added, at 0 with a minimum of 1, that is emptied stays empty and sends nothing, as with PrimeVue", async () => {
	const field = mount({ min: 1, modelValue: 0 }, (value) => (typeof value === "number" ? value : 0))
	await field.focus()
	field.select()
	await field.enter("")
	await field.blur()

	assert.equal(field.model.value, 0)
	assert.equal(field.input.value, "")
	assert.equal(field.events.some(([name, value]) => (name === "update" || name === "change") && value === 1), false)
})

test("a field at 0 without a minimum that is emptied, whose parent keeps its 0, stays empty", async () => {
	const field = mount({ min: 0, modelValue: 0 }, (value) => (typeof value === "number" ? value : 0))
	await field.focus()
	field.select()
	await field.enter("")
	await field.blur()

	assert.equal(field.model.value, 0)
	assert.equal(field.input.value, "")
})

test("the blur event comes after the value has been clamped", async () => {
	const field = mount({ min: 10 })
	await field.focus()
	await field.type("5")
	await field.blur()

	assert.deepEqual(field.events.at(-1), ["blur", "5", 10])
})

test("currency sign and suffix stay while the field is focused", async () => {
	const cost = mount({ ...money, minFractionDigits: 0, modelValue: 12.5 })
	await cost.focus()
	assert.equal(cost.input.value, "£12.5")

	const packed = mount({ suffix: "/12", modelValue: 7 })
	await packed.focus()
	assert.equal(packed.input.value, "7/12")
})

test("typing, deleting and replacing keep the sign outside the number", async () => {
	const field = mount({ ...money, minFractionDigits: 0, modelValue: 12 })
	await field.focus()
	field.input.setSelectionRange(3, 3)
	await field.type("3")
	assert.equal(field.input.value, "£123")
	await field.enter("", 1)
	assert.equal(field.input.value, "£12")
	field.select()
	await field.type("8")
	assert.equal(field.input.value, "£8")
	assert.equal(field.input.selectionStart, 2)
	await field.blur()
	assert.equal(field.model.value, 8)
	assert.equal(field.input.value, "£8")
})

test("typing next to a suffix, and backspace over the suffix, stay inside the number", async () => {
	const field = mount({ suffix: " kg", maxFractionDigits: 3, modelValue: 4 })
	await field.focus()
	field.input.setSelectionRange(field.input.value.length, field.input.value.length)
	await field.type("2")
	assert.equal(field.input.value, "42 kg")
	field.input.setSelectionRange(field.input.value.length, field.input.value.length)
	await field.enter("", 1)
	assert.equal(field.input.value, "42 kg")
	assert.equal(field.model.value, 42)
})

test("a pasted amount replaces the selection and keeps the sign", async () => {
	const field = mount({ ...money, modelValue: 1 })
	await field.focus()
	field.select()
	await field.paste("1.234,56 €")

	assert.equal(field.input.value, "£1234.56")
	assert.equal(field.model.value, 1234.56)
})

test("a field that takes either decimal sign keeps the decimals", async () => {
	const british = mount({ locale: "en-GB", maxFractionDigits: 3, anyDecimalSign: true })
	await british.focus()
	await british.type("12,5")
	assert.equal(british.input.value, "12.5")
	assert.equal(british.model.value, 12.5)

	const german = mount({ locale: "de-DE", maxFractionDigits: 3, anyDecimalSign: true })
	await german.focus()
	await german.type("12.3456")
	assert.equal(german.input.value, "12,345")
	assert.equal(german.model.value, 12.345)
})

test("a zero followed by the other sign is never read as thousands", async () => {
	const field = mount({ ...money, currency: "PLN", locale: "pl-PL" })
	await field.focus()
	await field.type("0.125")
	await field.blur()

	assert.equal(field.model.value, 0.12)
})

test("a refused key leaves the selected value alone", async () => {
	for (const [props, key] of [[money, "e"], [{ min: 0 }, "-"], [{ min: 0 }, "."], [{ locale: "de-DE", maxFractionDigits: 2 }, "."], [{ allowEmpty: false }, " "]] as const) {
		const field = mount({ ...props, modelValue: 250 })
		await field.focus()
		field.select()
		await field.type(key)
		await field.blur()

		assert.equal(field.model.value, 250, key)
	}
})

test("a zero followed by the thousands sign is a decimal", async () => {
	const german = mount({ locale: "de-DE", maxFractionDigits: 2 })
	await german.focus()
	await german.type("0.125")
	assert.equal(german.input.value, "0,12")
	assert.equal(german.model.value, 0.12)

	const grouped = mount({ locale: "de-DE", maxFractionDigits: 2 })
	await grouped.focus()
	await grouped.type("10.000")
	assert.equal(grouped.model.value, 10000)
})

test("a digit typed after Enter on an emptied field replaces the parent's 0", async () => {
	const field = mount({ ...money, modelValue: 7 }, (value) => value ?? 0)
	await field.focus()
	field.select()
	await field.enter("")
	await field.key("Enter")
	await nextTick()
	await nextTick()
	await field.type("5")

	assert.equal(field.model.value, 5)
})

test("amounts typed key by key, with either grouping style, reach the model", async () => {
	const cases = [
		["fr-FR", 2, "1234.56", 1234.56], ["fr-FR", 2, "1.234,56", 1234.56], ["fr-FR", 2, "1.234", 1234], ["fr-FR", 2, "12,5", 12.5], ["fr-FR", 2, "12.5", 12.5],
		["pl-PL", 2, "1234.56", 1234.56], ["pl-PL", 2, "1.234,56", 1234.56], ["pl-PL", 2, "1.234", 1234], ["pl-PL", 2, "12,5", 12.5], ["pl-PL", 2, "12.5", 12.5],
		["fr-FR", 4, "0.0825", 0.0825], ["fr-FR", 4, "1.234", 1.234], ["en-GB", 4, "0.0825", 0.0825], ["de-DE", 2, "1.234,56", 1234.56], ["en-GB", 2, "1,234.56", 1234.56], ["en-GB", 2, "-12.34", -12.34],
	] as const
	for (const [locale, maxFractionDigits, keys, expected] of cases) {
		const field = mount({ locale, maxFractionDigits })
		await field.focus()
		await field.type(keys)
		await field.blur()

		assert.equal(field.model.value, expected, `${locale} ${keys}`)
	}
})

test("the buttons answer the mouse only, so a swipe over them changes nothing", () => {
	const field = mount({ showButtons: true, modelValue: 1 })

	assert.ok(field.buttons.length === 2)
	for (const button of field.buttons) {
		assert.ok(button.props.onMousedown)
		assert.equal(button.props.onTouchstart, undefined)
	}
})

test("the plus button of a basket line is still there when its click arrives", async () => {
	const line = ref({ quantity_ordered: 0, inputTriggered: false })
	const events: string[] = []
	const root = element("root")
	createApp({
		render: () => h(QuantityInput, {
			data: line.value,
			action: {},
			onUpdate: () => { events.push("update"); line.value.inputTriggered = true },
		}),
	}).mount(root)
	const plus = find(root, "button")[0]

	plus.props.onMousedown({ preventDefault() {} })
	plus.props.onMouseup()
	await nextTick()

	assert.equal(line.value.quantity_ordered, 1)
	assert.deepEqual(events, [])
	assert.ok(find(root, "button").includes(plus))
})
