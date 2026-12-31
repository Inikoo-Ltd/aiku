import assert from "node:assert/strict"
import { readFileSync } from "node:fs"
import { join } from "node:path"
import test from "node:test"
import postcss from "postcss"
import chatWidgetConfig from "../../vite.chat-widget.config.mjs"
import appointmentWidgetConfig from "../../vite.appointment-widget.config.mjs"
import { keepPageLanguage } from "../../resources/js/Composables/keepPageLanguage.ts"

const widgetPluginsOf = (config: any) => config.css.postcss.plugins.filter((plugin: any) => plugin.postcssPlugin?.startsWith("chat-widget-"))
const built = async (config: any, css: string) => (await postcss(widgetPluginsOf(config)).process(css, { from: undefined })).css

test("the storefront chat widget sizes its launcher in pixels so the host root font size cannot shrink it", async () => {
	assert.equal(await built(chatWidgetConfig, ".w-14{width:3.5rem}.h-14{height:3.5rem}"), ".w-14{width:56px}.h-14{height:56px}")
})

test("the appointment widget is built with the same pixel sizing", async () => {
	assert.equal(await built(appointmentWidgetConfig, ".p-4{padding:1rem 0.25rem}"), ".p-4{padding:16px 4px}")
})

test("sizes that are not in rem are left as they are", async () => {
	assert.equal(await built(chatWidgetConfig, ".a{width:50%;margin:-0.5rem auto;font-size:14px}"), ".a{width:50%;margin:-8px auto;font-size:14px}")
})

test("sizes set on :root also reach the widgets, which live in a shadow root", async () => {
	for (const config of [chatWidgetConfig, appointmentWidgetConfig]) {
		assert.match(await built(config, ":root{--dp-button-icon-height:20px}"), /^:root,\s*:host\{--dp-button-icon-height:20px\}$/)
		assert.equal(await built(config, ":root,:host{--a:1px}"), ":root,:host{--a:1px}")
		assert.equal(await built(config, ".dp__menu{padding:1px}"), ".dp__menu{padding:1px}")
	}
})

test("the storefront chat widget gives the host page back the language it declared", () => {
	for (const declared of ["ar", "en-GB", null]) {
		const attributes = new Map(declared === null ? [] : [["lang", declared]])
		const page = {
			getAttribute: (name: string) => attributes.get(name) ?? null,
			setAttribute: (name: string, value: string) => attributes.set(name, value),
			removeAttribute: (name: string) => attributes.delete(name),
		} as unknown as HTMLElement
		const restore = keepPageLanguage(page)

		page.setAttribute("lang", "en")
		restore()

		assert.equal(page.getAttribute("lang"), declared)
	}
})

test("the appointment widget installs Pinia, which its date picker reads the language from", () => {
	const scripts = join(import.meta.dirname, "../../resources/js")
	const picker = readFileSync(join(scripts, "Components/CMS/Webpage/Appointment/AppointmentSlotPicker.vue"), "utf8")
	const widget = readFileSync(join(scripts, "appointment-widget.ts"), "utf8")

	assert.match(picker, /useLocaleStore\(\)/)
	assert.match(widget, /app\.use\(createPinia\(\)\)[\s\S]*app\.mount\(root\)/)
})
