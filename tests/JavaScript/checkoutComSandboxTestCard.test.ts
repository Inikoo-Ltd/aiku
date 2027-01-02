import assert from "node:assert/strict"
import { mkdirSync, mkdtempSync, readFileSync, writeFileSync } from "node:fs"
import { join } from "node:path"
import test from "node:test"
import { compileScript, parse } from "@vue/compiler-sfc"
import { build } from "esbuild"
import { createSSRApp, getCurrentInstance, h } from "vue"
import { renderToString } from "vue/server-renderer"

const root = join(import.meta.dirname, "..", "..")
const source = readFileSync(join(root, "resources/js/Components/Retina/CheckoutComSandboxTestCard.vue"), "utf8")

const loadComponent = async () => {
	const { descriptor } = parse(source)
	const compiled = compileScript(descriptor, { id: "sandbox-test-card", inlineTemplate: true, templateOptions: { ssr: true } })
		.content
		.replace('import { ctrans } from "@/Composables/useTrans"', "const ctrans = (text) => text")
		.replaceAll(": any", "")
	mkdirSync(join(root, "node_modules", ".cache"), { recursive: true })
	const file = join(mkdtempSync(join(root, "node_modules", ".cache", "sandbox-test-card-")), "component.mjs")
	writeFileSync(file, compiled)

	return (await import(file)).default
}

const render = async (environment?: string) => renderToString(createSSRApp({ render: () => h(component, { environment }) }))

const component = await loadComponent()

test("warns against real cards and shows the Checkout.com test card on the sandbox", async () => {
	const html = await render("sandbox")

	assert.match(html, /do not use a real credit or debit card/)

	assert.match(html, /5385 3083 6013 5181/)
	assert.match(html, /Checkout1!/)
})

test("never shows test card details in production or when the environment is missing", async () => {
	assert.doesNotMatch(await render("production"), /5385/)
	assert.doesNotMatch(await render(undefined), /5385/)
	assert.doesNotMatch(await render("production"), /real credit/)
})

test("the card form shows a failure and sends it to Sentry only when Checkout.com's script cannot load", async () => {
	const directory = mkdtempSync(join(root, "node_modules", ".cache", "card-form-"))
	const outfile = join(directory, "flow.mjs")
	writeFileSync(join(directory, "loader.js"), "export const loadCheckoutWebComponents = (options) => globalThis.loadCardForm(options)")
	await build({
		entryPoints: [join(root, "resources/js/Composables/useCheckoutComFlow.ts")],
		bundle: true,
		format: "esm",
		outfile,
		alias: { "@checkout.com/checkout-web-components": join(directory, "loader.js"), "@": join(root, "resources/js") },
		external: ["vue"],
		logLevel: "silent",
	})
	const { useCheckoutCom } = await import(outfile)
	const reported: string[] = []
	Object.assign(globalThis, { reportError: (error: Error) => reported.push(error.message) })
	const formAfter = async (loadCardForm: () => Promise<unknown>) => {
		Object.assign(globalThis, { loadCardForm })
		const form = useCheckoutCom({ data: {}, public_key: "pk", environment: "sandbox" })
		await form.initializeCheckout()
		return [form.isLoading.value, form.hasFormFailed.value]
	}

	assert.deepEqual(await formAfter(() => Promise.reject(new Error("blocked"))), [false, true])
	assert.deepEqual(reported, ["blocked"])
	assert.deepEqual(await formAfter(() => Promise.resolve({ create: () => ({ mount: () => {} }) })), [false, false])
	assert.deepEqual(reported, ["blocked"])

	let hasMounted = false
	Object.assign(globalThis, { loadCardForm: () => Promise.resolve({ create: () => ({ mount: () => { hasMounted = true } }) }) })
	const page = { instance: null as any, form: null as any }
	await renderToString(createSSRApp({
		setup: () => {
			page.instance = getCurrentInstance()
			page.form = useCheckoutCom({ data: {}, public_key: "pk", environment: "sandbox" })
			return () => h("i")
		},
	}))
	page.instance.isUnmounted = true
	await page.form.initializeCheckout()
	assert.equal(hasMounted, false)
	assert.equal(page.form.hasFormFailed.value, false)
	page.instance.isUnmounted = false
	await page.form.initializeCheckout()
	assert.equal(hasMounted, true)
})
