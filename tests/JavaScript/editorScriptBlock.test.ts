import assert from "node:assert/strict"
import test from "node:test"
import { readFileSync } from "node:fs"
import { getSchema } from "@tiptap/core"
import Document from "@tiptap/extension-document"
import Paragraph from "@tiptap/extension-paragraph"
import Text from "@tiptap/extension-text"
import { ScriptBlock, SCRIPT_BLOCK_NODE } from "../../resources/js/Components/Forms/Fields/BubleTextEditor/ScriptBlock/ScriptBlockExtension.ts"
import { createContext, runInContext } from "node:vm"
import { decodeScriptBlockHtml, encodeScriptBlockHtml, repeatableScriptText, scriptTextToInject } from "../../resources/js/Composables/useHtmlWithScripts.ts"
import { buildBlogTableOfContents } from "../../resources/js/Iris/Composables/useBlogTableOfContents.ts"
import { BLOG_EDITOR_TOOLS, DEFAULT_EDITOR_TOOLS } from "../../resources/js/Components/Forms/Fields/BubleTextEditor/editorTools.ts"

const schema = getSchema([Document, Paragraph, Text, ScriptBlock])
const snippet = '<h2>Quiz</h2><div id="quiz"></div><script>document.getElementById("quiz").textContent = "1 < 2 & 3 > 2"</script>'

const renderScriptBlock = (html: string) =>
	schema.nodes[SCRIPT_BLOCK_NODE].spec.toDOM!(schema.nodes[SCRIPT_BLOCK_NODE].create({ html })) as [string, Record<string, string>]

test("only the blog editor offers the script block", () => {
	assert.ok(BLOG_EDITOR_TOOLS.includes("scriptBlock"))
	assert.ok(!DEFAULT_EDITOR_TOOLS.includes("scriptBlock"))
})

test("the script is saved encoded so no tag of it sits in the article html", () => {
	const [tag, attributes] = renderScriptBlock(snippet)

	assert.equal(tag, "div")
	assert.equal(attributes["data-script-block"], "")
	assert.ok(!/[<>"]/.test(attributes["data-html"]))
	assert.equal(decodeScriptBlockHtml(attributes["data-html"]), snippet)
})

test("a heading inside a script does not reach the table of contents", () => {
	const [, attributes] = renderScriptBlock(snippet)
	const content = `<h2>First</h2><p>a</p><div data-script-block="" data-html="${attributes["data-html"]}"></div><h2>Second</h2><p>b</p><h2>Third</h2>`

	const headings = buildBlogTableOfContents(content).headings.map((heading) => heading.text)

	assert.deepEqual(headings, ["First", "Second", "Third"])
})

test("decoding text that was never encoded keeps it as it is", () => {
	assert.equal(decodeScriptBlockHtml("100% <b>off</b>"), "100% <b>off</b>")
	assert.equal(decodeScriptBlockHtml(encodeScriptBlockHtml("100% off")), "100% off")
})

test("a page script runs again when the visitor comes back to the page", () => {
	const script = 'const ZONES = [4.95]\nfunction quote() { return ZONES[0] }\nvar embed = quote()\nruns.push(quote()) // done'
	const page = createContext({ runs: [] })

	assert.throws(() => {
		const plainPage = createContext({ runs: [] })
		runInContext(script, plainPage)
		runInContext(script, plainPage)
	}, /already been declared/)

	for (const type of [null, "", "text/javascript"]) {
		runInContext(repeatableScriptText(script, type), page)
	}

	assert.equal(runInContext("runs.join()", page), "4.95,4.95,4.95")
	assert.equal(runInContext("quote() + embed", page), 9.9)
})

test("a page script is left as it is the first time and only wrapped when it runs again", () => {
	const script = "const ZONES = [4.95]\nclass Quote { total() { return ZONES[0] } }\nruns.push(new Quote().total())"
	const page = createContext({ runs: [] })
	const injectedTexts = new Set<string>()

	const firstText = scriptTextToInject(script, null, injectedTexts)
	assert.equal(firstText, script)
	runInContext(firstText, page)
	assert.equal(runInContext("new Quote().total() + ZONES.length", page), 5.95)

	injectedTexts.add(script)
	const secondText = scriptTextToInject(script, null, injectedTexts)
	assert.equal(secondText, repeatableScriptText(script, null))
	assert.notEqual(secondText, script)
	runInContext(secondText, page)
	assert.equal(runInContext("runs.join()", page), "4.95,4.95")

	assert.equal(scriptTextToInject("const OTHER = 1", null, injectedTexts), "const OTHER = 1")
})

test("data and module scripts reach the page unchanged", () => {
	for (const type of ["application/ld+json", "application/json", "module", "importmap"]) {
		assert.equal(repeatableScriptText('{"a": 1}', type), '{"a": 1}')
	}
	assert.equal(repeatableScriptText("", null), "")
})

test("opening a dialog removes the teleported bubble menu, not the menu element tiptap detaches while hidden", () => {
	const source = readFileSync("resources/js/Components/Forms/Fields/BubleTextEditor/EditorV2.vue", "utf8")
	const bubbleMenuTag = source.match(/<BubbleMenu\b[^>]*>/)?.[0] ?? ""

	assert.match(source, /<Teleport to="body" v-if="editorInstance && !showDialog">\s*<BubbleMenu\b/)
	assert.doesNotMatch(bubbleMenuTag, /v-if=/)
})
