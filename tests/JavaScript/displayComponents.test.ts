/*
    * Author: Vika Aqordi
    * Created on: 2026-12-31 10:03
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
const folder = mkdtempSync(join(tmpdir(), "display-components-"))
const stubs = join(folder, "stubs.mjs")
writeFileSync(stubs, `
export const FontAwesomeIcon = { props: ["icon"], render: () => null }
export const faStar = "star", faChevronRight = "right", faChevronDown = "down"
export const ctrans = (text, values = {}) => text.replace(/:(\\w+)/g, (match, key) => values[key] ?? match)
`)

const compileComponent = async (name: string) => {
	const { descriptor } = compiler.parse(readFileSync(join(scripts, `Components/Pure/${name}.vue`), "utf8"))
	const code = compiler.compileScript(descriptor, { id: name, inlineTemplate: true }).content
		.replace(/(from\s*)["']vue["']/g, `$1${JSON.stringify(import.meta.resolve("vue"))}`)
		.replace(/(from\s*)["'](?:@fal|@fas|@fortawesome\/vue-fontawesome|@\/Composables\/useTrans)["']/g, `$1${JSON.stringify(pathToFileURL(stubs).href)}`)
	const file = join(folder, `${name}.mts`)
	writeFileSync(file, code)

	return (await import(pathToFileURL(file).href)).default
}

const Rating = await compileComponent("Rating")
const Slider = await compileComponent("Slider")
const ProgressBar = await compileComponent("ProgressBar")
const Skeleton = await compileComponent("Skeleton")
const Breadcrumb = await compileComponent("Breadcrumb")
const Tag = await compileComponent("Tag")
rmSync(folder, { recursive: true, force: true })

type Node = Record<string, any>

const { createApp } = createRenderer<Node, Node>({
	createElement: (tag) => ({ __v_skip: true, tag, props: {}, children: [], parent: null }),
	createText: (text) => ({ text }),
	createComment: () => ({ comment: true }),
	insert: (child, parent, anchor) => {
		child.parent = parent
		const at = anchor ? parent.children.indexOf(anchor) : -1
		parent.children.splice(at < 0 ? parent.children.length : at, 0, child)
	},
	remove: (child) => { child.parent.children = child.parent.children.filter((node: Node) => node !== child) },
	setElementText: (target, text) => { target.children = [{ text }] },
	setText: (target, text) => { target.text = text },
	parentNode: (node) => node.parent,
	nextSibling: (node) => node.parent.children[node.parent.children.indexOf(node) + 1] ?? null,
	patchProp: (target, key, previous, next) => { target.props[key] = next },
})

const nodesOf = (node: Node): Node[] => [node, ...(node.children ?? []).flatMap(nodesOf)]
const textOf = (node: Node): string => nodesOf(node).map((child) => child.text ?? "").join("")

const mount = (component: any, attributes: Record<string, any> = {}, slots = {}) => {
	const props = reactive(attributes)
	const events: unknown[][] = []
	const root: Node = { children: [] }
	createApp({
		render: () => h(component, {
			...props,
			"onUpdate:modelValue": (value: unknown) => { events.push(["model", value]); props.modelValue = value },
			onSlideend: () => events.push(["slideend"]),
		}, slots),
	}).mount(root)

	return { props, events, root: root.children[0], inputs: () => nodesOf(root).filter((node) => node.tag === "input") }
}

test("a press on a star rates, and a press on the chosen star clears the rating", async () => {
	const { inputs, events } = mount(Rating, { modelValue: 2 })
	assert.deepEqual(inputs().map((input) => input.props.checked), [false, true, false, false, false])

	inputs()[3].props.onClick()
	inputs()[3].props.onChange()
	await nextTick()
	assert.equal(inputs()[3].props.checked, true)

	inputs()[3].props.onClick()
	await nextTick()
	assert.deepEqual(events, [["model", 4], ["model", null]])
	assert.equal(inputs().some((input) => input.props.checked), false)
})

test("a read only or disabled rating is a picture that says how many stars", () => {
	for (const fixed of [{ readonly: true }, { disabled: true }]) {
		const { inputs, root } = mount(Rating, { modelValue: 4, ...fixed })
		assert.equal(inputs().length, 0)
		assert.equal(root.props.role, "img")
		assert.equal(root.props["aria-label"], "4 stars")
	}
	assert.equal(mount(Rating, { modelValue: null, readonly: true }).root.props["aria-label"], "0 stars")
})

test("two ratings on a page do not share their radio group", () => {
	const pair = mount({ render: () => h("div", [h(Rating), h(Rating)]) }).inputs()

	assert.notEqual(pair[0].props.name, pair[5].props.name)
})

test("a slider sends a number while it moves and slideend when it is let go", () => {
	const { inputs, events } = mount(Slider, { modelValue: 40, min: 10 })
	inputs()[0].props.onInput({ target: { value: "55" } })
	inputs()[0].props.onChange()

	assert.deepEqual(events, [["model", 55], ["slideend"]])
})

test("a slider without a value stands at its minimum and fills in proportion", () => {
	const filled = (props: object) => mount(Slider, props).root.children.find((node: Node) => node.tag === "span").props.style.width

	assert.equal(mount(Slider, { modelValue: null, min: -800, max: 800 }).inputs()[0].props.value, -800)
	assert.equal(filled({ modelValue: null, min: -800, max: 800 }), "0%")
	assert.equal(filled({ modelValue: 0, min: -800, max: 800 }), "50%")
	assert.equal(filled({ modelValue: 900 }), "100%")
	assert.equal(filled({ modelValue: 5, min: 5, max: 5 }), "0%")
})

test("the two handles of a range never pass each other", () => {
	const { inputs, events } = mount(Slider, { modelValue: [20, 60], range: true })
	const dragged = { value: "80" }
	inputs()[0].props.onInput({ target: dragged })
	inputs()[1].props.onInput({ target: { value: "10" } })

	assert.equal(dragged.value, "60")
	assert.deepEqual(events, [["model", [60, 60]], ["model", [60, 60]]])
})

test("a range without values spans from the minimum to the maximum", () => {
	const { inputs } = mount(Slider, { modelValue: null, min: 5, max: 90, range: true })

	assert.deepEqual(inputs().map((input) => input.props.value), [5, 90])
})

test("a progress bar shows its value, and none while the end is unknown", () => {
	const known = mount(ProgressBar, { value: 45 }).root
	assert.equal(known.props["aria-valuenow"], 45)
	assert.equal(textOf(known), "45%")
	assert.equal(textOf(mount(ProgressBar, { value: 45, showValue: false }).root), "")

	const unknown = mount(ProgressBar, { mode: "indeterminate" }).root
	assert.equal(unknown.props["aria-valuenow"], undefined)
	assert.match(unknown.props.class, /app-progress-bar-indeterminate/)
})

test("a skeleton takes one size for both sides and is a circle on request", () => {
	assert.deepEqual({ ...mount(Skeleton, { shape: "circle", size: "3rem" }).root.props.style }, { width: "3rem", height: "3rem", borderRadius: "50%" })
	assert.deepEqual({ ...mount(Skeleton, { width: "6rem", borderRadius: "16px" }).root.props.style }, { width: "6rem", height: "1rem", borderRadius: "16px" })
})

test("a breadcrumb puts a separator between items only", () => {
	const { root } = mount(Breadcrumb, { model: [{ label: "Department" }, { label: "Family" }] })

	assert.equal(nodesOf(root).filter((node) => node.tag === "li").length, 3)
	assert.equal(textOf(root), "DepartmentFamily")
	assert.equal(textOf(mount(Breadcrumb, { model: null }).root), "")
})

test("a tag shows the number 0 and nothing for an empty value", () => {
	assert.equal(textOf(mount(Tag, { value: 0 }).root), "0")
	assert.equal(textOf(mount(Tag, { value: null }).root), "")
	assert.match(mount(Tag, { value: "On", severity: "warn", rounded: true }).root.props.class, /app-tag-warn app-tag-rounded/)
})

test("nothing takes a display component from PrimeVue or styles its classes", () => {
	const names = "Avatar|Badge|Breadcrumb|Button|Card|Chip|Divider|Fieldset|Panel|Password|ProgressBar|ProgressSpinner|Rating|Skeleton|Slider|Tag"
	const offenders = readdirSync(scripts, { recursive: true, encoding: "utf8" })
		.filter((file) => /\.(vue|ts|js)$/.test(file))
		.filter((file) => {
			const source = readFileSync(join(scripts, file), "utf8")
			return new RegExp(`["']primevue/(${names})["']`, "i").test(source)
				|| new RegExp(`import\\s*\\{[^}]*\\b(${names})\\b[^}]*\\}\\s*from\\s*["']primevue["']`).test(source)
				|| /\.p-(rating|breadcrumb|tag|badge|fieldset|skeleton|slider|progressbar)\b/.test(source)
		})
	assert.deepEqual(offenders, [])
})

test("every icon a template uses is imported in that file", () => {
	const missing = readdirSync(scripts, { recursive: true, encoding: "utf8" })
		.filter((path) => path.endsWith(".vue"))
		.flatMap((path) => {
			const source = readFileSync(join(scripts, path), "utf8").replace(/<!--[\s\S]*?-->/g, "")
			const imported = (source.match(/import\s[^;]*?from\s*["'][^"']+["']/g) ?? []).join(" ")

			return [...new Set([...source.matchAll(/:icon="(fa[A-Z]\w*)"/g)].map((match) => match[1]))]
				.filter((icon) => !new RegExp(`\\b${icon}\\b`).test(imported) && !new RegExp(`(?:const|let)\\s+${icon}\\b`).test(source))
				.map((icon) => `${path}: ${icon}`)
		})
	assert.deepEqual(missing, [])
})
