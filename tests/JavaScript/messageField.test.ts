/*
    * Author: Vika Aqordi
    * Created on: 2026-12-31 09:36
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
import { createRenderer, h, nextTick } from "vue"

const compiler = createRequire(import.meta.url)("@vue/compiler-sfc")
const scripts = join(import.meta.dirname, "../../resources/js")
const folder = mkdtempSync(join(tmpdir(), "message-field-"))

const stubs = join(folder, "stubs.mjs")
writeFileSync(stubs, `export * from ${JSON.stringify(import.meta.resolve("vue"))}; export const Transition = (props, { slots }) => slots.default(); export const FontAwesomeIcon = () => null; export const faTimes = {}; export const ctrans = (text) => text`)

const compileComponent = async (name: string) => {
	const { descriptor } = compiler.parse(readFileSync(join(scripts, `Components/Pure/${name}.vue`), "utf8"))
	const code = (descriptor.scriptSetup
		? compiler.compileScript(descriptor, { id: name, inlineTemplate: true }).content
		: `${compiler.compileTemplate({ source: descriptor.template.content, filename: name, id: name }).code}\nexport default { render }`)
		.replace(/(from\s*)["'](vue|@fortawesome\/vue-fontawesome|@fal|@\/Composables\/useTrans)["']/g, `$1${JSON.stringify(pathToFileURL(stubs).href)}`)
	const file = join(folder, `${name}.mts`)
	writeFileSync(file, code)

	return (await import(pathToFileURL(file).href)).default
}

const Message = await compileComponent("Message")
const wrappers = {
	IconField: ["div", "app-icon-field"],
	InputIcon: ["span", "app-input-icon"],
	InputGroup: ["div", "app-input-group"],
	InputGroupAddon: ["div", "app-input-group-addon"],
}
const wrapperComponents = Object.fromEntries(await Promise.all(Object.keys(wrappers).map(async (name) => [name, await compileComponent(name)])))
rmSync(folder, { recursive: true, force: true })

type Node = Record<string, any>

const { createApp } = createRenderer<Node, Node>({
	createElement: (tag) => ({ __v_skip: true, tag, props: {}, children: [], parent: null }),
	createText: (text) => ({ text }),
	createComment: (comment) => ({ comment }),
	insert: (child, parent) => { child.parent = parent; parent.children.push(child) },
	remove: (child) => { child.parent.children.splice(child.parent.children.indexOf(child), 1) },
	setElementText: () => {},
	setText: () => {},
	parentNode: (node) => node.parent,
	nextSibling: () => null,
	patchProp: (target, key, previous, next) => { target.props[key] = next },
})

const find = (node: Node, name: string): Node | undefined =>
	node.props?.class?.split(" ").includes(name) ? node : (node.children ?? []).map((child: Node) => find(child, name)).find(Boolean)

const mount = (component: any, attributes: Record<string, any> = {}, slots: Record<string, any> = { default: () => "Text" }) => {
	const root: Node = { children: [] }
	createApp({ render: () => h(component, attributes, slots) }).mount(root)

	return root
}

test("a message is an alert that takes the page's class and attributes", () => {
	const box = find(mount(Message, { severity: "warn", size: "small", class: "mt-8", "data-test": "notice" }), "app-message")
	assert.equal(box?.props.role, "alert")
	assert.equal(box?.props["data-test"], "notice")
	assert.match(box?.props.class, /\bapp-message-warn\b.*\bapp-message-small\b.*\bmt-8\b/)
})

test("a message is info unless told otherwise, and simple only when asked", () => {
	assert.match(find(mount(Message), "app-message")?.props.class, /\bapp-message-info\b/)
	assert.doesNotMatch(find(mount(Message), "app-message")?.props.class, /\bapp-message-simple\b/)
	assert.match(find(mount(Message, { variant: "simple" }), "app-message")?.props.class, /\bapp-message-simple\b/)
})

test("only a closable message has a close button", () => {
	assert.equal(find(mount(Message), "app-message-close"), undefined)
	assert.equal(find(mount(Message, { closable: false }), "app-message-close"), undefined)
	assert.equal(find(mount(Message, { closable: true }), "app-message-close")?.props["aria-label"], "Close")
})

test("closing hides the message and tells the page once", async () => {
	let closed = 0
	const root = mount(Message, { closable: true, onClose: () => { closed++ } })
	find(root, "app-message-close")?.props.onClick()
	await nextTick()
	assert.equal(closed, 1)
	assert.equal(find(root, "app-message"), undefined)
})

test("the icon stands beside the text, and there is no empty text box", () => {
	const root = mount(Message, {}, { icon: () => h("i", { class: "sign" }) })
	assert.ok(find(root, "sign"))
	assert.equal(find(root, "app-message-text"), undefined)
})

test("the field wrappers keep their class and take the page's", () => {
	Object.entries(wrappers).forEach(([name, [tag, className]]) => {
		const box = find(mount(wrapperComponents[name], { class: "w-64" }), className)
		assert.equal(box?.tag, tag, name)
		assert.match(box?.props.class, /\bw-64\b/, name)
	})
})

test("no page goes back to PrimeVue's Message, IconField, InputIcon or InputGroup", () => {
	const offenders = readdirSync(join(scripts, ".."), { recursive: true, encoding: "utf8" })
		.filter((path) => /\.(vue|ts|js|css|scss)$/.test(path))
		.filter((path) => {
			const source = readFileSync(join(scripts, "..", path), "utf8")

			return /primevue\/(message|iconfield|inputicon|inputgroup|inputgroupaddon)\b/i.test(source)
				|| /import\s*(type\s*)?\{[^}]*\b(Message|IconField|InputIcon|InputGroup|InputGroupAddon)\b[^}]*\}\s*from\s*["']primevue["']/.test(source)
				|| /\.p-(message|iconfield|inputicon|inputgroup)/.test(source)
		})
	assert.deepEqual(offenders, [])
})
