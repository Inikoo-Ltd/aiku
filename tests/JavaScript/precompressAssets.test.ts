import assert from "node:assert/strict"
import test, { after } from "node:test"
import fs from "node:fs"
import os from "node:os"
import path from "node:path"
import zlib from "node:zlib"
import { spawnSync } from "node:child_process"

const script = path.resolve(import.meta.dirname, "../../deploy/precompress-assets.mjs")
const precompress = (...folders: string[]) => {
	const run = spawnSync("node", [script, ...folders], { encoding: "utf8" })
	assert.equal(run.status, 0, run.stderr)

	return run.stdout + run.stderr
}
const decoded = (file: string) => zlib.brotliDecompressSync(fs.readFileSync(`${file}.br`)).toString()

const scratch = fs.mkdtempSync(path.join(os.tmpdir(), "precompress-assets-"))
after(() => fs.rmSync(scratch, { recursive: true, force: true }))

const build = () => {
	const folder = fs.mkdtempSync(path.join(scratch, "build-"))
	const contents: Record<string, string> = {
		"app-abc123.js": "export const greeting = 'hello';\n".repeat(200),
		"app-abc123.css": ".button { color: red; }\n".repeat(200),
		"logo-abc123.svg": "<svg xmlns='http://www.w3.org/2000/svg'><rect width='10' height='10'/></svg>".repeat(20),
		"animation-abc123.json": JSON.stringify({ frames: Array.from({ length: 200 }, (_, frame) => ({ frame })) }),
		"photo-abc123.png": "not really a picture",
		"app-abc123.js.map": "{\"version\":3}",
	}
	for (const [name, content] of Object.entries(contents)) {
		fs.writeFileSync(path.join(folder, name), content)
	}

	return { folder, contents, file: (name: string) => path.join(folder, name) }
}

test("every script, style, svg and json gets a .br that decodes back to it, and nothing else does", () => {
	const { folder, contents, file } = build()

	const report = precompress(folder)

	for (const name of ["app-abc123.js", "app-abc123.css", "logo-abc123.svg", "animation-abc123.json"]) {
		assert.equal(decoded(file(name)), contents[name])
		assert.ok(fs.statSync(`${file(name)}.br`).size < contents[name].length)
	}
	assert.deepEqual(
		fs.readdirSync(folder).filter((name) => !(name in contents)).sort(),
		["animation-abc123.json.br", "app-abc123.css.br", "app-abc123.js.br", "logo-abc123.svg.br"]
	)
	assert.match(report, /4 of 4 files in 1 folders compressed/)
})

test("a file that already has its .br is left alone, and one that changed since is compressed again", () => {
	const { folder, file } = build()
	precompress(folder)
	const carriedForward = fs.statSync(`${file("app-abc123.css")}.br`).mtimeMs

	assert.match(precompress(folder), /0 of 4 files/)

	const rebuilt = "export const greeting = 'goodbye';\n".repeat(200)
	fs.writeFileSync(file("app-abc123.js"), rebuilt)
	const later = new Date(Date.now() + 60_000)
	fs.utimesSync(file("app-abc123.js"), later, later)

	assert.match(precompress(folder), /1 of 4 files/)
	assert.equal(decoded(file("app-abc123.js")), rebuilt)
	assert.equal(fs.statSync(`${file("app-abc123.css")}.br`).mtimeMs, carriedForward)
})

test("a folder the build did not make is named and the others are still compressed", () => {
	const { folder, contents, file } = build()

	const report = precompress(path.join(folder, "missing"), folder)

	assert.match(report, /no folder .*missing/)
	assert.match(report, /4 of 4 files in 1 folders compressed/)
	assert.equal(decoded(file("app-abc123.js")), contents["app-abc123.js"])
})

test("every folder the deploy compresses is in the Cloudflare rule that keeps a Cache Reserve zone asking for Brotli", () => {
	const root = path.resolve(import.meta.dirname, "../..")
	const deploy = fs.readFileSync(path.join(root, "deploy/deploy.php"), "utf8")
	const command = deploy.match(/precompress-assets\.mjs '([\s\S]*?)timeout:/)?.[1] ?? ""
	const folders = [...command.matchAll(/public\/([\w\/-]+)/g)].map((match) => match[1])
	const rule = JSON.parse(fs.readFileSync(path.join(root, "devops/cloudflare/asset-brotli-rules.json"), "utf8"))
		.http_request_cache_settings.rules[0]

	assert.ok(folders.length >= 7, `folders found in deploy.php: ${folders.join(", ")}`)
	for (const folder of folders) {
		assert.ok(
			rule.expression.includes(`starts_with(http.request.uri.path, "/${folder}/")`),
			`/${folder}/ is compressed by the deploy but missing from devops/cloudflare/asset-brotli-rules.json`
		)
	}
	assert.match(rule.expression, /extension in \{"js" "css" "svg"\}/)
	assert.deepEqual(rule.action_parameters, { cache: true, cache_reserve: { eligible: false } })
})

test("the deploy hands rsync the previous release as a path the shell expands, so old assets are linked and not copied", () => {
	const deploy = fs.readFileSync(path.resolve(import.meta.dirname, "../../deploy/deploy.php"), "utf8")
	const commands = deploy.split("\n").filter((line) => line.includes("rsync -a") && line.includes("--link-dest"))

	assert.equal(commands.length, 2, "one for a deploy with frontend changes, one for a deploy without")
	for (const command of commands) {
		assert.doesNotMatch(command, /--link-dest=/, "a ~ after = is not expanded by the shell: rsync then copies every file")
		assert.match(command, /--link-dest \{\{previous_release\}\}\/public\/\$dir\//)
	}
})
