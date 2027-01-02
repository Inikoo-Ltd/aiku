/*
    * Author: Vika Aqordi
    * Created on: 2026-12-31 10:41
    * Github: https://github.com/aqordeon
    * Copyright: 2026
*/

import assert from "node:assert/strict"
import { mkdtempSync, readFileSync, rmSync, writeFileSync } from "node:fs"
import { createRequire } from "node:module"
import { tmpdir } from "node:os"
import { join } from "node:path"
import test from "node:test"
import { pathToFileURL } from "node:url"
import { createSSRApp, h } from "vue"

const compiler = createRequire(import.meta.url)("@vue/compiler-sfc")
const folder = mkdtempSync(join(tmpdir(), "pure-input-"))
const stubs = join(folder, "stubs.mjs")
writeFileSync(stubs, `
export const FontAwesomeIcon = { render: () => null }
export const library = { add: () => {} }
export const useCopyText = () => {}
export const faCopy = {}, faCheck = {}, faEye = {}, faEyeSlash = {}, faTimesCircle = {}, faSpinnerThird = {}
`)
const { descriptor } = compiler.parse(readFileSync(join(import.meta.dirname, "../../resources/js/Components/Pure/PureInput.vue"), "utf8"))
const code = compiler.compileScript(descriptor, { id: "PureInput", inlineTemplate: true }).content
	.replace(/(from\s*)["']vue["']/g, `$1${JSON.stringify(import.meta.resolve("vue"))}`)
	.replace(/(from\s*)["'](?:@fal|@far|@fas|@fad|@fortawesome\/[\w-]+|@\/Composables\/useCopyText)["']/g, `$1${JSON.stringify(pathToFileURL(stubs).href)}`)
writeFileSync(join(folder, "PureInput.mts"), code)
const PureInput = (await import(pathToFileURL(join(folder, "PureInput.mts")).href)).default
rmSync(folder, { recursive: true, force: true })

const keydownOf = (type?: string) => {
	const render = PureInput.setup({ type, modelValue: "" }, { emit: () => {}, expose: () => {}, slots: {}, attrs: {} })
	let found: ((event: object) => void) | null = null
	const walk = (node: any): void => {
		if (node?.type === "input") {
			found = node.props.onKeydown
		}
		if (Array.isArray(node?.children)) {
			node.children.forEach(walk)
		}
	}
	const app = createSSRApp({ setup: () => () => { walk(render({ $slots: {} }, [])); return h("i") } })
	return { app, press: (key?: string, modifiers = {}) => {
		let isBlocked = false
		found?.({ key, preventDefault: () => { isBlocked = true }, ...modifiers })
		return isBlocked ? "blocked" : "typed"
	}, isFound: () => found !== null }
}

test("a number field refuses letters and signs that are no part of a number", async () => {
	const { renderToString } = await import("vue/server-renderer")
	const field = keydownOf("number")
	await renderToString(field.app)
	assert.equal(field.isFound(), true)

	for (const key of ["a", "e", "E", "+", " ", "/"]) {
		assert.equal(field.press(key), "blocked", key)
	}
	for (const key of ["0", "9", ".", ",", "-", "Backspace", "Enter", "Tab", "ArrowUp"]) {
		assert.equal(field.press(key), "typed", key)
	}
	assert.equal(field.press("a", { ctrlKey: true }), "typed")
	assert.equal(field.press("v", { metaKey: true }), "typed")
})

test("a keydown without a key, as browsers send when they fill a field in, is let through", async () => {
	const { renderToString } = await import("vue/server-renderer")

	for (const type of ["text", "number"]) {
		const field = keydownOf(type)
		await renderToString(field.app)
		assert.equal(field.press(undefined), "typed", type)
	}
})

test("a text field takes every key", async () => {
	const { renderToString } = await import("vue/server-renderer")
	const field = keydownOf("text")
	await renderToString(field.app)

	assert.equal(field.isFound(), true)
	assert.equal(field.press("a"), "typed")
})
