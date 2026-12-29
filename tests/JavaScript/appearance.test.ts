import assert from "node:assert/strict"
import test from "node:test"
import { existsSync, mkdtempSync, readdirSync, readFileSync, statSync, writeFileSync } from "node:fs"
import { createRequire } from "node:module"
import { tmpdir } from "node:os"
import { dirname, join, relative, resolve } from "node:path"
import { fileURLToPath } from "node:url"
import { lightStylesheet, nightStylesheetTwins, withoutDarkView } from "../../vite.app-plugins.mjs"
import { darkAccentVariables, readableTextOn } from "../../resources/js/Composables/useAppAccent.ts"
import { asAppearance, resolveIsDark } from "../../resources/js/Composables/useAppearance.ts"
import { contrast as chartContrast, toneOnDark, type Rgb } from "../../resources/js/Composables/useChartTone.ts"

const luminance = (hex: string) => {
	const [red, green, blue] = [1, 3, 5].map((start) => {
		const channel = parseInt(hex.slice(start, start + 2), 16) / 255
		return channel <= 0.03928 ? channel / 12.92 : ((channel + 0.055) / 1.055) ** 2.4
	})
	return 0.2126 * red + 0.7152 * green + 0.0722 * blue
}

const contrast = (first: string, second: string) => {
	const [lighter, darker] = [luminance(first), luminance(second)].sort((a, b) => b - a)
	return (lighter + 0.05) / (darker + 0.05)
}

test("the choice follows the device only when it says so", () => {
	assert.equal(resolveIsDark("system", true), true)
	assert.equal(resolveIsDark("system", false), false)
	assert.equal(resolveIsDark("dark", false), true)
	assert.equal(resolveIsDark("light", true), false)
})

test("an unknown choice means same as the device", () => {
	assert.equal(asAppearance("dark"), "dark")
	assert.equal(asAppearance("light"), "light")
	assert.equal(asAppearance("sepia"), "system")
	assert.equal(asAppearance(undefined), "system")
})

test("a dark accent is lightened until it reads on the dark canvas", () => {
	for (const accent of ["#000000", "#0F1626", "#4f46e5"]) {
		const variables = darkAccentVariables(accent)
		const shown = variables["--app-accent"]
		assert.ok(contrast(shown, "#1b1d21") >= 4.5, `${accent} gave ${shown}`)
		assert.equal(variables["--app-accent-text"], readableTextOn(shown))
		assert.ok(contrast(shown, variables["--app-accent-text"]) >= 3)
		assert.equal(variables["--app-accent-soft"], `color-mix(in srgb, ${shown} 14%, #1b1d21)`)
	}
})

test("a light accent is left as it is in dark", () => {
	assert.equal(darkAccentVariables("#fde047")["--app-accent"], "#fde047")
})

const darkPage: Rgb = { r: 27, g: 29, b: 33 }
const white: Rgb = { r: 255, g: 255, b: 255 }
const rgbOf = (value: string): Rgb => {
	const [r, g, b] = value.startsWith("#") ? [1, 3, 5].map((start) => parseInt(value.slice(start, start + 2), 16)) : value.match(/[\d.]+/g)!.map(Number)
	return { r, g, b }
}
const near = (first: Rgb, second: Rgb, tolerance: number) => Math.max(Math.abs(first.r - second.r), Math.abs(first.g - second.g), Math.abs(first.b - second.b)) <= tolerance

test("chart text written in a grey gets the colour that grey text has on the dark page", () => {
	const pageText: Record<string, string> = { "#9ca3af": "#767c87", "#6b7280": "#969ca7", "#4b5563": "#b3b8c1", "#374151": "#c9cdd4", "#111827": "#e9ebee" }
	for (const [written, shown] of Object.entries(pageText)) {
		assert.ok(near(rgbOf(toneOnDark(written, "ink", darkPage)), rgbOf(shown), 8), `${written} gives ${toneOnDark(written, "ink", darkPage)}, page text is ${shown}`)
	}
})

test("what a chart draws for a white sheet is turned round on a dark one", () => {
	assert.ok(near(rgbOf(toneOnDark("#ffffff", "mark", darkPage)), darkPage, 1))
	assert.ok(near(rgbOf(toneOnDark("#e5e7eb", "mark", darkPage)), rgbOf("#2f3238"), 6))
	assert.match(toneOnDark("rgba(0,0,0,0.1)", "mark", darkPage), /^rgba\(\d+, \d+, \d+, 0\.1\)$/)
	assert.ok(near(rgbOf(toneOnDark("rgba(0,0,0,0.1)", "mark", darkPage)), rgbOf("#f1f2f4"), 2))
	assert.equal(toneOnDark("#ffffff", "ink", darkPage), "#ffffff")
})

test("a series colour stays itself unless it cannot be seen", () => {
	for (const series of ["#10b981", "#f97316", "#e3b341", "#94a3b8", "#7b83d9", "#fde047", "rgba(196, 181, 253, 0.8)", "#8a8a8a"]) {
		assert.equal(toneOnDark(series, "mark", darkPage), series)
	}
	for (const tooDark of ["#4f46e5", "#111827", "#404040", "#1e3a8a"]) {
		const shown = rgbOf(toneOnDark(tooDark, "mark", darkPage))
		assert.ok(chartContrast(shown, darkPage) >= 2.95 && chartContrast(shown, darkPage) < 3.3, `${tooDark} gives contrast ${chartContrast(shown, darkPage)}`)
	}
	assert.ok(chartContrast(rgbOf(toneOnDark("#4f46e5", "ink", darkPage)), darkPage) >= 4.45)
})

test("a colour that is not one, or is fully transparent, is passed on untouched", () => {
	for (const value of ["transparent", "rgba(0, 0, 0, 0)", "not-a-colour", ""]) {
		assert.equal(toneOnDark(value, "mark", darkPage), value)
	}
	assert.ok(chartContrast(white, darkPage) > 16)
})

class FakeLink {
	static all: FakeLink[] = []
	media = ""
	address: string
	listeners: Record<string, () => void> = {}
	constructor(address = "") { this.address = address }
	get href() { return this.address }
	set href(url: string) { this.address = url }
	cloneNode() { return new FakeLink(this.address) }
	setAttribute(name: string, value: string) { if (name === "href") this.address = value }
	addEventListener(type: string, listener: () => void) { this.listeners[type] = listener }
	dispatchEvent(event: Event) { this.listeners[event.type]?.() }
	after(other: FakeLink) { FakeLink.all.splice(FakeLink.all.indexOf(this) + 1, 0, other) }
	remove() { FakeLink.all = FakeLink.all.filter((link) => link !== this) }
}
const root = { dataset: {} as Record<string, string>, classes: new Set<string>() }
const onWindow: Record<string, () => void> = {}
const globals = globalThis as Record<string, unknown>
const isDarkNow = () => root.classes.has("dark")
const settled = () => new Promise((resolve) => setTimeout(resolve))

test("the saved choice starts at sign-in, follows a change, ends at sign-out and ignores previews and error pages", async () => {
	globals.document = {
		documentElement: { dataset: root.dataset, classList: { toggle: (name: string, on: boolean) => (on ? root.classes.add(name) : root.classes.delete(name)) } },
		querySelector: () => null,
		querySelectorAll: () => FakeLink.all,
		baseURI: "https://app.test/dashboard",
		cookie: "",
	}
	globals.HTMLLinkElement = FakeLink
	globals.window = { matchMedia: () => ({ matches: false, addEventListener: () => undefined }), addEventListener: (type: string, listener: () => void) => { onWindow[type] = listener } }
	const { followSavedAppearance, useAppearanceSync } = await import("../../resources/js/Composables/useAppearance.ts")

	useAppearanceSync()
	assert.equal(isDarkNow(), false, "a page printed without a choice stays light")

	followSavedAppearance("dark", "Web/PreviewWorkshop")
	followSavedAppearance("dark", "Errors/Error")
	assert.equal(isDarkNow(), false, "a preview and an error page never start it")

	followSavedAppearance("dark", "Dashboard/GrpDashboard")
	assert.equal(isDarkNow(), true, "the first answer after signing in starts it")
	assert.equal(root.dataset.appearance, "dark")

	followSavedAppearance("dark", "Dashboard/GrpDashboard")
	followSavedAppearance("light", "Dashboard/GrpDashboard")
	assert.equal(isDarkNow(), false, "a choice saved elsewhere is followed")

	followSavedAppearance("dark", "Dashboard/GrpDashboard")
	followSavedAppearance(undefined, "Errors/Error")
	assert.equal(isDarkNow(), true, "an error page without anyone signed in does not end it")

	followSavedAppearance(undefined, "SysAdmin/Login")
	assert.equal(isDarkNow(), false, "an answer without anyone signed in ends it")
	assert.equal(root.dataset.appearance, undefined)

	followSavedAppearance("dark", "Dashboard/GrpDashboard")
	assert.equal(isDarkNow(), true, "signing in again starts it again")
	assert.equal((globals.document as { cookie: string }).cookie.startsWith("aiku_device_scheme=light;"), true, "the server is told what the device shows")
})

test("a page with light stylesheets fetches their dark twins before it turns dark", async () => {
	const { followSavedAppearance, nightStylesheetsOnTheirWay } = await import("../../resources/js/Composables/useAppearance.ts")
	const addresses = () => FakeLink.all.map((link) => link.href)

	followSavedAppearance(undefined, "SysAdmin/Login")
	FakeLink.all = [new FakeLink("https://app.test/grp/assets/app-1.css"), new FakeLink("https://fonts.test/inter.css")]
	followSavedAppearance("dark", "Dashboard/GrpDashboard")
	assert.equal(isDarkNow(), false, "not dark before the twin has arrived")
	assert.deepEqual(addresses(), ["https://app.test/grp/assets/app-1.css", "https://app.test/grp/assets/app-1.night.css", "https://fonts.test/inter.css"])
	assert.ok(nightStylesheetsOnTheirWay() instanceof Promise, "the next page waits for them")

	FakeLink.all[1].listeners.load()
	await settled()
	assert.equal(isDarkNow(), true)
	assert.equal(nightStylesheetsOnTheirWay(), undefined)
	assert.deepEqual(addresses(), ["https://app.test/grp/assets/app-1.night.css", "https://fonts.test/inter.css"], "the twin takes the place of the light stylesheet")

	const later = new FakeLink()
	later.href = "/grp/assets/Page-2.css"
	assert.equal(later.href, "https://app.test/grp/assets/Page-2.night.css", "a stylesheet added with the code of a page comes as its twin")
	assert.equal(later.media, "")
	const again = new FakeLink()
	again.href = "https://app.test/grp/assets/app-1.css"
	assert.deepEqual([again.href, again.media], ["https://app.test/grp/assets/app-1.night.css", ""], "one the page already has is applied a second time, as on a light page")
	const elsewhere = new FakeLink()
	elsewhere.href = "https://fonts.test/lato.css"
	assert.deepEqual([elsewhere.href, elsewhere.media], ["https://fonts.test/lato.css", ""])
	const mirrored = new FakeLink()
	mirrored.href = "/grp/assets/app-1.rtl.css"
	assert.equal(mirrored.href, "https://app.test/grp/assets/app-1.rtl.css", "a right-to-left twin carries both already")

	followSavedAppearance(undefined, "SysAdmin/Login")
	FakeLink.all = [new FakeLink("https://app.test/grp/assets/app-3.css")]
	followSavedAppearance("dark", "Dashboard/GrpDashboard")
	FakeLink.all[1].listeners.error()
	await settled()
	assert.equal(isDarkNow(), false, "a twin that cannot be fetched leaves the page light")
	assert.deepEqual(addresses(), ["https://app.test/grp/assets/app-3.css"], "and as it was")

	followSavedAppearance("light", "Dashboard/GrpDashboard")
	followSavedAppearance("dark", "Dashboard/GrpDashboard")
	FakeLink.all[1].listeners.load()
	await settled()
	assert.equal(isDarkNow(), true, "and it is tried again the next time")

	followSavedAppearance(undefined, "SysAdmin/Login")
	const onItsWay = new FakeLink("https://app.test/grp/assets/Dock-4.css")
	let heardOf = 0
	onItsWay.addEventListener("load", () => heardOf++)
	FakeLink.all = [onItsWay]
	followSavedAppearance("dark", "Dashboard/GrpDashboard")
	FakeLink.all[1].listeners.load()
	await settled()
	assert.deepEqual(addresses(), ["https://app.test/grp/assets/Dock-4.night.css"])
	assert.equal(heardOf, 1, "a stylesheet replaced while still on its way is said to have arrived, or the page waiting for it would wait for ever")

	followSavedAppearance(undefined, "SysAdmin/Login")
	FakeLink.all = [new FakeLink("https://app.test/grp/assets/app-5.css")]
	onWindow.beforeprint()
	followSavedAppearance("dark", "Dashboard/GrpDashboard")
	assert.deepEqual(addresses(), ["https://app.test/grp/assets/app-5.css", "https://app.test/grp/assets/app-5.night.css"], "the twins are fetched while something holds the page light")
	FakeLink.all[1].listeners.load()
	await settled()
	assert.equal(isDarkNow(), false, "light for as long as it is held")
	onWindow.afterprint()
	assert.equal(isDarkNow(), true, "and dark at once when it ends, with nothing left to fetch")
})

const repository = resolve(dirname(fileURLToPath(import.meta.url)), "../..")
const scripts = join(repository, "resources/js")
const requireFromRepository = createRequire(join(repository, "package.json"))

const filesUnder = (directory: string): string[] => readdirSync(directory).flatMap((name) => {
	const file = join(directory, name)
	return statSync(file).isDirectory() ? filesUnder(file) : [file]
})

test("in light every colour of the back office is Tailwind's own", () => {
	const palette = requireFromRepository("tailwindcss/colors")
	const roles = requireFromRepository("./tailwind.grp.config.js").theme.extend
	const channelsOf = (hex: string) => {
		const digits = hex.replace("#", "")
		const full = digits.length === 3 ? digits.split("").map((digit) => digit + digit).join("") : digits
		return [0, 2, 4].map((start) => parseInt(full.slice(start, start + 2), 16)).join(" ")
	}
	const lightOf = (colour: unknown, alpha: string) => {
		const written = String(typeof colour === "function" ? colour({ opacityValue: alpha }) : colour)
		const dual = /rgb\(var\(--_l,(\d+ \d+ \d+)\)/.exec(written)
		const plain = /rgb\((\d+ \d+ \d+)\//.exec(written)
		return dual?.[1] ?? plain?.[1] ?? channelsOf(written)
	}
	let checked = 0
	for (const role of ["textColor", "placeholderColor", "textDecorationColor", "caretColor", "accentColor", "fill", "stroke", "backgroundColor", "gradientColorStops", "ringOffsetColor", "boxShadowColor", "borderColor", "ringColor", "outlineColor"]) {
		for (const [family, shades] of Object.entries(roles[role] as Record<string, unknown>)) {
			const own = family === "white" ? { "": "#fff" } : family === "black" ? { "": "#000" } : palette[family]
			if (family === "DEFAULT" || !own) continue
			for (const [shade, colour] of Object.entries(typeof shades === "object" ? shades as Record<string, unknown> : { "": shades })) {
				for (const alpha of ["1", "0.05"]) {
					assert.equal(lightOf(colour, alpha), channelsOf(own[shade]), `${role} ${family} ${shade} at ${alpha}`)
					checked++
				}
			}
		}
	}
	assert.ok(checked > 5000, `only ${checked} colours checked`)
})

test("nothing of the dark view reaches the shops, the customer area or the widgets", () => {
	const found = (from: string, specifier: string) => {
		const alias = ([["@iris/", "Iris/"], ["@common/", "Common/"], ["@/", ""]] as const).find(([prefix]) => specifier.startsWith(prefix))
		const start = alias ? join(scripts, alias[1], specifier.slice(alias[0].length)) : specifier.startsWith(".") ? resolve(dirname(from), specifier) : null
		return start ? ["", ".ts", ".js", ".vue", "/index.ts", "/index.js"].map((ending) => start.split("?")[0] + ending).find((file) => existsSync(file) && statSync(file).isFile()) : undefined
	}
	const globbed = (from: string, pattern: string) => {
		const absolute = pattern.startsWith("@/") ? join(scripts, pattern.slice(2)) : resolve(dirname(from), pattern)
		const fixed = absolute.split("*")[0].replace(/[^/]*$/, "")
		const shape = new RegExp("^" + absolute.replace(/[.+^${}()|[\]\\]/g, "\\$&").replace(/\*\*\//g, "(?:.*/)?").replace(/\*/g, "[^/]*") + "$")
		return existsSync(fixed) ? filesUnder(fixed).filter((file) => shape.test(file)) : []
	}
	const reached = new Set<string>()
	const importedStyles = new Set<string>()
	const queue = ["app-iris.js", "ssr-iris.js", "app-retina.js", "ssr-retina.js", "app-pupil.js", "ssr-pupil.js", "app-aiku-public.js", "ssr-aiku-public.js", "chat-widget.ts", "appointment-widget.ts"].map((entry) => join(scripts, entry))
	while (queue.length) {
		const file = queue.pop() as string
		if (reached.has(file) || !existsSync(file)) continue
		reached.add(file)
		if (!/\.(vue|ts|js|mjs|css)$/.test(file)) continue
		const source = readFileSync(file, "utf8")
		for (const match of /\.(vue|css)$/.test(file) ? source.matchAll(/@import\s+(?:url\(\s*)?["']([^"')]+)["']/g) : []) {
			const target = resolve(dirname(file), match[1])
			if (existsSync(target)) {
				importedStyles.add(target)
				queue.push(target)
			}
		}
		for (const match of source.matchAll(/(?:from\s+|import\s*\(\s*|import\s+)["'`]([^"'`]+)["'`]/g)) {
			const target = found(file, match[1])
			if (target) queue.push(target)
		}
		for (const match of source.matchAll(/import\.meta\.glob\(\s*(\[[^\]]*\]|["'`][^"'`]+["'`])/g)) {
			for (const pattern of match[1].matchAll(/["'`]([^"'`]+)["'`]/g)) {
				if (!pattern[1].startsWith("!")) queue.push(...globbed(file, pattern[1]))
			}
		}
	}
	assert.ok(reached.size > 500, `only ${reached.size} files reached`)

	const customerBuild = withoutDarkView()
	const trace = /night:[^\s"'`]+|--tone-(?:canvas|subtle|fill-strong|fill|line-strong|line|ink-body|ink-soft|ink-faint|ink)\b|--theme-color-\d-ink|(?:from\s+|import\s*\(\s*)["'][^"']*\/(?:isDark|useAppearance|useChartTone)(?:\.ts)?["']|\bthemeInk\(|\btone-(?:light|dark)\b|(?<=\sclass="[^"]*)\bauthored\b/g
	const carried = [...reached].filter((file) => /\.(vue|ts|js|css)$/.test(file)).flatMap((file) => {
		const source = readFileSync(file, "utf8")
		const found = (customerBuild.transform(source, file)?.code ?? source).match(trace)
		return found ? [`${relative(scripts, file)}: ${[...new Set(found)].join(" ")}`] : []
	})
	assert.deepEqual(carried, [], "the builds of the shops, the customer area and the widgets read shared files without the dark view (withoutDarkView): write it so that it can be taken out")
	const asWritten = [...importedStyles].filter((file) => readFileSync(file, "utf8").match(trace)).map((file) => relative(repository, file))
	assert.deepEqual(asWritten, [], "a stylesheet that another one @imports is built as written: nothing of the dark view can be taken out of it")
	for (const config of ["vite.iris.config.mjs", "vite.retina.config.mjs", "vite.pupil.config.mjs", "vite.chat-widget.config.mjs", "vite.aiku-public.config.js"]) {
		assert.match(readFileSync(join(repository, config), "utf8"), /plugins: \[\s*withoutDarkView\(\),/, `${config} reads shared files without the dark view`)
	}
	assert.match(readFileSync(join(repository, "vite.appointment-widget.config.mjs"), "utf8"), /mergeConfig\(chatWidgetConfig,/, "the appointment widget builds with the chat widget's plugins")
	assert.equal(readFileSync(join(repository, "vite.grp.config.mjs"), "utf8").includes("withoutDarkView"), false, "the back office keeps it")

	const darkRule = /(^|[\s,(>+~])(html)?\.dark\b/m
	const styled = [...reached].filter((file) => file.endsWith(".vue")).filter((file) => [...readFileSync(file, "utf8").matchAll(/<style[^>]*>([\s\S]*?)<\/style>/g)].some((block) => darkRule.test(block[1])))
	assert.deepEqual(styled.map((file) => relative(scripts, file)), [], "a dark-only rule in a shared component belongs in resources/css/grp-dark.css")

	const shared = readFileSync(join(repository, "resources/css/app.css"), "utf8")
	assert.equal(/\.dark\b|--tone-|--_[ld]\b/.test(shared), false, "app.css is loaded by every app")

	const classic = filesUnder(scripts).filter((file) => /\.(vue|ts|js)$/.test(file)).filter((file) => /(^|[^a-zA-Z.\-])dark:[a-z[!-]/m.test(readFileSync(file, "utf8"))).map((file) => relative(scripts, file)).sort()
	assert.deepEqual(classic, ["Components/Forms/Fields/MailshotRecipients.vue", "Components/Retina/Storage/RetinaBoxStatsReturn.vue", "Layouts/Iris/Footer.vue", "Pages/Grp/Org/Web/SnapshotWebpageShowcase.vue"], "dark-only classes are written night:, which only the back office builds")

	for (const config of ["tailwind.config.js", "tailwind.iris.config.js", "tailwind.retina.config.js", "tailwind.pupil.config.js"]) {
		assert.equal(/night|tone-light|--_l/.test(readFileSync(join(repository, config), "utf8")), false, `${config} must not know the dark view`)
	}
})

test("a page with a look of its own is printed without the dark view", () => {
	const blade = readFileSync(join(repository, "resources/views/app-grp.blade.php"), "utf8")
	const ownLook = new RegExp(/preg_match\('#(.+?)#', \$page\['component'\]/.exec(blade)?.[1] ?? "$^")
	const pages = filesUnder(join(scripts, "Pages/Grp")).filter((file) => file.endsWith(".vue") && /Layouts\/(GrpAuth|Grp2FA|WebPreview)\.vue/.test(readFileSync(file, "utf8")))
	assert.ok(pages.length >= 9, `only ${pages.length} pages found`)
	for (const page of pages) {
		const component = relative(join(scripts, "Pages/Grp"), page).replace(/\.vue$/, "")
		assert.equal(ownLook.test(component), true, `${component} is missing from the list in app-grp.blade.php`)
	}
	for (const layout of ["GrpAuth", "Grp2FA", "WebPreview"]) {
		assert.match(readFileSync(join(scripts, `Layouts/${layout}.vue`), "utf8"), /useLightOnly\(\)/)
	}
})

test("the stylesheet a light page loads is the one Tailwind writes without the dark view", async () => {
	const postcss = requireFromRepository("postcss")
	const tailwind = requireFromRepository("tailwindcss")
	const classes = [
		"bg-white", "bg-gray-50", "bg-gray-100", "bg-gray-800", "bg-red-500", "bg-green-100", "bg-black", "bg-black/5", "bg-black/40", "bg-white/60", "bg-white/[2%]", "bg-gray-900/10",
		"hover:bg-gray-50", "md:bg-white", "group-hover:bg-gray-100", "focus:bg-indigo-600", "!bg-gray-200",
		"text-gray-700", "text-gray-400", "text-green-500", "text-amber-600", "text-red-700", "text-black", "text-white", "text-gray-900/70", "hover:text-gray-900", "placeholder-gray-400", "placeholder:text-gray-300",
		"border", "border-gray-200", "border-gray-300/50", "border-l-red-500", "divide-y", "divide-gray-200", "ring-1", "ring-gray-300", "ring-black/5", "ring-offset-white", "outline-gray-300",
		"decoration-gray-400", "accent-gray-600", "caret-gray-600", "fill-gray-400", "stroke-gray-300", "shadow-lg", "shadow-gray-200",
		"bg-gradient-to-r", "from-amber-300", "from-yellow-300/50", "via-gray-100", "to-white",
		"night:bg-gray-50", "night:text-green-400", "dark", "tone-light", "tone-dark",
	].join(" ")
	const built = async (config: string) => {
		const options = { ...requireFromRepository(`./${config}`), content: [{ raw: classes, extension: "html" }] }
		return (await postcss([tailwind(options)]).process("@tailwind base;@tailwind components;@tailwind utilities;", { from: undefined })).css
	}
	const pair = (amount: number) => Math.round(amount).toString(16).padStart(2, "0")
	const sameNotation = (value: string) => value
		.replace(/#([0-9a-f]{3,8})\b/gi, (hex, digits) => {
			const full = digits.length <= 4 ? digits.split("").map((digit: string) => digit + digit).join("") : digits
			return full.length === 8 && full.endsWith("00") ? "transparent" : `#${full.toLowerCase()}`
		})
		.replace(/rgb\((\d+) (\d+) (\d+)\s*\/\s*([\d.]+%?)\)/g, (rgb, red, green, blue, alpha) => {
			const amount = parseFloat(alpha) / (alpha.endsWith("%") ? 100 : 1)
			return amount === 0 ? "transparent" : `#${pair(red)}${pair(green)}${pair(blue)}${amount === 1 ? "" : pair(amount * 255)}`
		})
		.replace(/\s*\/\s*/g, "/")
	const rules = (css: string) => {
		const found: string[] = []
		postcss.parse(css).walkRules((rule: { selector: string, parent: { type: string, name: string, params: string }, nodes: { type: string, prop: string, value: string, important: boolean }[] }) => {
			const media = rule.parent.type === "atrule" ? `@${rule.parent.name} ${rule.parent.params} ` : ""
			found.push(`${media}${rule.selector} { ${rule.nodes.filter((node) => node.type === "decl").map((node) => `${node.prop}: ${sameNotation(node.value)}${node.important ? " !important" : ""}`).join("; ")} }`)
		})
		return found
	}

	const withBothValues = await built("tailwind.grp.config.js")
	const light = rules(lightStylesheet(withBothValues))
	const withoutTheDarkView = rules(await built("tailwind.config.js"))

	assert.ok(withBothValues.includes("var(--_l,255 255 255)var(--_d,"), "the back office config writes both values")
	assert.equal(/--_|\.dark\b|night|--tone-/.test(lightStylesheet(withBothValues)), false, "nothing of the dark view is left")
	assert.ok(light.length > 100, `only ${light.length} rules compared`)
	assert.deepEqual(light, withoutTheDarkView)
})

test("only a rule that cannot match without html.dark leaves the light stylesheet", () => {
	const kept = [".a:not(.dark *){color:red}", ":is(.dark,.plain) .b{color:red}", ".dark\\:c{color:red}", ".darker{color:red}", ".dark .d,.e{color:red}", "@media print{.f{color:red}}"]
	const dropped = [".dark .g{color:red}", "html.dark .h{color:red}", ".night\\:i:is(.dark *){color:red}", ":where(.dark) input{color:red}", ".dark{--_l: ;--_d:initial}", ":root{--_d: }", "@media (min-width:1px){.dark .j{color:red}}"]

	assert.equal(lightStylesheet([...kept, ...dropped].join("")), kept.join(""))
	assert.equal(lightStylesheet(".k{color:rgb(var(--_l,17 24 39)var(--_d,233 235 238)/var(--tw-text-opacity, 1));--tw-ring-color:rgb(var(--_l,0 0 0)var(--_d,255 255 255)/.05);fill:rgb(var(--_l,255 255 255)var(--_d,27 29 33)/1)}"), ".k{color:rgb(17 24 39/var(--tw-text-opacity, 1));--tw-ring-color:rgb(0 0 0 / .05);fill:#fff}")
	assert.throws(() => lightStylesheet(".l{color:rgb(var(--_l, 1 2 3, 4)var(--_d,5 6 7)/1)}"), /kept both its values/, "a colour it cannot read stops the build instead of reaching light pages")
	assert.equal(
		lightStylesheet(".m{border:1px solid var(--tone-line, #e5e7eb);color:var(--tone-ink-body, rgb(55 65 81));background:var(--tone-fill-strong,#e5e7eb) var(--tone-bg);box-shadow:0 0 0 1px var(--tone-line-strong, rgb(209 213 219 / .5))}"),
		".m{border:1px solid #e5e7eb;color:rgb(55 65 81);background:#e5e7eb var(--tone-bg);box-shadow:0 0 0 1px rgb(209 213 219 / .5)}",
		"a tone is only set in the dark view, so a light page gets the light value it is written with"
	)
	assert.throws(() => lightStylesheet(".n{color:var(--tone-ink)}"), /no light value/, "a tone without a light value would leave a light page without that colour")
	assert.equal(lightStylesheet(".dark .o{color:var(--tone-ink)}.p{color:red}"), ".p{color:red}", "the same tone in a rule only the dark view uses is fine")
})

test("the build leaves the light stylesheet in place and keeps the one with both values as its twin", () => {
	const dir = mkdtempSync(join(tmpdir(), "night-twins-"))
	const css = ":root{--_d: }.dark{--_l: ;--_d:initial}.bg-white{background-color:rgb(var(--_l,255 255 255)var(--_d,27 29 33)/var(--tw-bg-opacity, 1))}.p-2{padding:.5rem}"
	writeFileSync(join(dir, "app-abc.css"), css)
	writeFileSync(join(dir, "app-abc.js"), "export default 1")
	const bundle = { "app-abc.css": {}, "app-abc.js": {} }

	const serverBuild = nightStylesheetTwins()
	serverBuild.configResolved({ build: { ssr: true } })
	serverBuild.writeBundle({ dir }, bundle)
	assert.deepEqual(readdirSync(dir).sort(), ["app-abc.css", "app-abc.js"])

	const browserBuild = nightStylesheetTwins()
	browserBuild.configResolved({ build: { ssr: false } })
	browserBuild.writeBundle({ dir }, bundle)
	assert.deepEqual(readdirSync(dir).sort(), ["app-abc.css", "app-abc.js", "app-abc.night.css"])
	assert.equal(readFileSync(join(dir, "app-abc.night.css"), "utf8"), css)
	assert.equal(readFileSync(join(dir, "app-abc.css"), "utf8"), ".bg-white{background-color:rgb(255 255 255/var(--tw-bg-opacity, 1))}.p-2{padding:.5rem}")

	const backOfficeBuild = readFileSync(join(repository, "vite.grp.config.mjs"), "utf8")
	assert.match(backOfficeBuild, /rtlStylesheetTwins\(\),\s*nightStylesheetTwins\(\)/, "the right-to-left twins are made first, from the stylesheet that still has both values")
	for (const config of ["vite.iris.config.mjs", "vite.retina.config.mjs", "vite.pupil.config.mjs", "vite.chat-widget.config.mjs", "vite.appointment-widget.config.mjs"]) {
		assert.equal(readFileSync(join(repository, config), "utf8").includes("nightStylesheetTwins"), false, `${config} has no dark view`)
	}
})

test("a build without the dark view reads a shared file as it was before the dark view", () => {
	const read = (code: string, id = "/aiku/resources/js/Components/Shared.vue") => withoutDarkView().transform(code, id)?.code ?? code

	assert.equal(
		read(`<Editor class="tone-light night:bg-white night:text-gray-900" @click="go" /><div class="a b authored" v-html="x" /><p :class="['night:flex', on ? 'm night:hover:bg-gray-800/60 night:ring-[color:var(--tone-line)]' : '']">authored by tone-light</p>`),
		`<Editor @click="go" /><div class="a b" v-html="x" /><p :class="['', on ? 'm' : '']">authored by tone-light</p>`
	)
	assert.equal(
		read(`<path fill="#ffffff" class="night:fill-[var(--tone-canvas)]" />\n<style>\n.a { @apply bg-white night:bg-gray-50; color: var(--tone-ink-body, rgb(55 65 81)); border-color: var(--theme-color-4-ink, var(--theme-color-4)); }\n</style>`),
		`<path fill="#ffffff" />\n<style>\n.a { @apply bg-white; color: rgb(55 65 81); border-color: var(--theme-color-4); }\n</style>`
	)
	assert.equal(
		read([
			`import { isDark } from "@/Composables/isDark"`,
			`import { themeInk } from "@/Composables/useNavigationTheme"`,
			"color: v-bind(\"isDark ? 'var(--tone-ink-soft)' : `${theme[0]}99`\");",
			"color: v-bind(\"`color-mix(in srgb, ${themeInk(layout?.app?.theme[4])} 50%, ${isDark ? 'white' : 'black'})`\");",
			"const a = ready && isDark.value ? 1 : 2",
			"const b = { colour: themeInk(first || second, 7), other: props.isDark }",
			`:style="isDark ? wallpaperStyle({ pattern: null, colour: c === 'none' ? null : hex }) : { backgroundColor: hex }"`,
		].join("\n")),
		[
			"",
			"",
			"color: v-bind(\"`${theme[0]}99`\");",
			"color: v-bind(\"`color-mix(in srgb, ${layout?.app?.theme[4]} 50%, black)`\");",
			"const a = ready && false ? 1 : 2",
			"const b = { colour: (first || second), other: props.isDark }",
			`:style="{ backgroundColor: hex }"`,
		].join("\n")
	)
	assert.equal(read(`import { isDark as isDarkView } from "@/Composables/isDark"\nconst isDark = (colour) => colour\nif (isDarkView.value) return dark()`, "/aiku/resources/js/shared.ts"), "\nconst isDark = (colour) => colour\nif (false) return dark()")
	assert.equal(read(`import { themeInk } from "@/Composables/useNavigationTheme"\nconst ink = themeInk`), `import { themeInk } from "@/Composables/useNavigationTheme"\nconst ink = themeInk`, "an import still in use stays")

	assert.equal(read(`<i class="relative bg-white night:before:content-['*'] night:bg-[url('/x.png')] p-2" />`), `<i class="relative bg-white p-2" />`, "a class with a quote in it goes whole")
	for (const notAClass of ["const rota = { day: dayRota, night:nightRota, }", `ctrans("Open day and night:24/7")`, "bus.emit('night:shift-change')", `const key = "night:mode"`]) {
		assert.equal(read(notAClass), notAClass, "night: that is not a class of the back office is nobody's to remove")
	}
	assert.equal(read(`<b class="bg-[var(--tone-canvas,#ffffff)] border-[color:var(--theme-color-4-ink,var(--theme-color-4))]" style="color: var(--tone-ink, #111827)" />`), `<b class="bg-[var(--tone-canvas,#ffffff)] border-[color:var(--theme-color-4-ink,var(--theme-color-4))]" style="color: #111827" />`, "a tone inside a Tailwind class stays, Tailwind writes its rule from the file as written; the test above names the file")
	assert.equal(read("const ink = palette.themeInk(accent)"), "const ink = palette.themeInk(accent)", "somebody else's themeInk")
	assert.equal(
		read(`import { isDark } from "@/Composables/isDark"\nconst a = props.dark === isDark.value ? 'none' : '2px solid'\nconst b = on && isDark.value ? 'x' : 'y'\nconst c = isDark.value ? 'x' : 'y'\nconst d = props.dark !== isDark.value ? 1 : 2`),
		`\nconst a = props.dark === false ? 'none' : '2px solid'\nconst b = on && false ? 'x' : 'y'\nconst c = 'y'\nconst d = props.dark !== false ? 1 : 2`,
		"a dark branch is cut only where isDark is the whole condition"
	)
	for (const id of ["/aiku/resources/css/chat-widget.css?inline", "/aiku/resources/css/app.css?direct"]) {
		assert.equal(read(".a { color: var(--tone-ink, #111827) }", id), ".a { color: #111827 }", "a stylesheet is read the same however it is asked for")
	}
	assert.equal(read(`const a = "x night:bg-gray-800"`, "/aiku/resources/js/shared.ts?raw"), `const a = "x night:bg-gray-800"`)
	const handedOn = `import { isDark } from "@/Composables/isDark"\nwatch(isDark, repaint)\nconst a = isDark.value ? 1 : 2`
	assert.equal(read(handedOn), handedOn, "isDark used in a way that cannot be taken out stays whole, and the test above names the file")

	const styleBlocks = (source: string) => [...source.matchAll(/<style[^>]*>([\s\S]*?)<\/style>/g)].map((block) => block[1])
	for (const name of ["Components/Navigation/Tabs.vue", "Components/Navigation/Breadcrumbs.vue", "Components/SelectQuery.vue"]) {
		const file = join(scripts, name)
		const source = readFileSync(file, "utf8")
		const whole = styleBlocks(read(source, file))
		const alone = styleBlocks(source).map((block) => read(block, `${file}?vue&type=style&index=0&lang.css`))
		assert.ok(whole.length > 0 && whole.some((block, index) => block !== styleBlocks(source)[index]), `${name} has a style the dark view changes`)
		assert.deepEqual(alone, whole, `${name}: a style block read on its own after a hot update is the one the component was built with`)
	}
	assert.equal(read(`const a = "night:x"`, "/aiku/node_modules/package/index.js"), `const a = "night:x"`, "only our own files")
	assert.equal(withoutDarkView().transform("const untouched = 1", "/aiku/resources/js/plain.ts"), null)
})

