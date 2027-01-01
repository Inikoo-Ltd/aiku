import { transformSync } from "esbuild"
import { existsSync, readFileSync } from "node:fs"
import { registerHooks } from "node:module"
import { extname } from "node:path"
import { fileURLToPath } from "node:url"

const appRoot = new URL("../../resources/js/", import.meta.url)

const appModuleUrl = (specifier: string): string => {
	const url = new URL(specifier.slice(2), appRoot).href
	const found = ["", ".ts", ".js", "/index.ts"].map((ending) => url + ending).find((candidate) => extname(candidate) && existsSync(fileURLToPath(candidate)))
	return found ?? url
}

registerHooks({
	resolve(specifier, context, nextResolve) {
		const resolved = nextResolve(specifier.startsWith("@/") ? appModuleUrl(specifier) : specifier, context)
		return resolved.url.endsWith(".json") ? { ...resolved, importAttributes: { type: "json" } } : resolved
	},
	load(url, context, nextLoad) {
		if (!url.startsWith(appRoot.href) || !url.endsWith(".ts")) {
			return nextLoad(url, context)
		}

		const { code } = transformSync(readFileSync(fileURLToPath(url), "utf8"), { loader: "ts", target: "esnext" })
		return { format: "module", source: code, shortCircuit: true }
	},
})
