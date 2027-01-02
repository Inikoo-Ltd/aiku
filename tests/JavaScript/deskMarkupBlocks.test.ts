import assert from "node:assert/strict"
import { readFileSync } from "node:fs"
import test from "node:test"
import { boxTextToDoc, deskDocToSlackText, verbaTextToBox } from "../../resources/js/Components/Messaging/deskMarkup.ts"

const doc = (text: string, styled = true) => ({ type: "doc", content: boxTextToDoc(text, [], [], styled) })
const roundTrip = (text: string) => deskDocToSlackText(doc(text) as any, true)
const types = (text: string) => doc(text).content.map((node: any) => node.type)

test("INI-560: a kept draft with bold, a list and a quote opens with the same blocks", () => {
    const draft = "*INI-560 QA draft bold*\n• list item one\n• list item two\n> quoted line for Slack (draft)"
    const content = doc(draft).content as any[]

    assert.deepEqual(content.map((node) => node.type), ["paragraph", "bulletList", "blockquote"])
    assert.deepEqual(content[0].content[0].marks, [{ type: "bold" }])
    assert.equal(content[1].content.length, 2)
    assert.equal(content[1].content[1].content[0].content[0].text, "list item two")
    assert.equal(content[2].content[0].content[0].text, "quoted line for Slack (draft)")
    assert.equal(roundTrip(draft), draft)
})

test("ordered lists keep their first number", () => {
    const content = doc("3. third\n4. fourth").content as any[]
    assert.equal(content[0].type, "orderedList")
    assert.equal(content[0].attrs.start, 3)
    assert.equal(roundTrip("3. third\n4. fourth"), "3. third\n4. fourth")
})

test("nested lists, continuation lines and a list inside a quote survive the round trip", () => {
    for (const text of [
        "• one\n    • one a\n    • one b\n• two",
        "1. first\n    more about first\n2. second",
        "> • quoted item\n> plain quoted",
        "> first\n> \n> after an empty quoted line",
    ]) assert.equal(roundTrip(text), text, text)
})

test("code blocks come back as code blocks and keep their text as it was", () => {
    const text = "before\n```\n*not bold*\n• not a list\n```\nafter"
    assert.deepEqual(types(text), ["paragraph", "codeBlock", "paragraph"])
    assert.equal(roundTrip(text), text)
})

test("a lone ``` without a closing fence stays a plain paragraph", () => {
    assert.deepEqual(types("```\nnot closed"), ["paragraph", "paragraph"])
})

test("a list followed by a paragraph and a bullet list followed by a numbered list stay apart", () => {
    assert.deepEqual(types("• a\nplain"), ["bulletList", "paragraph"])
    assert.deepEqual(types("• a\n1. b"), ["bulletList", "orderedList"])
})

test("unstyled boxes keep every line as a plain paragraph", () => {
    assert.deepEqual(doc("• a\n> b", false).content.map((node: any) => node.type), ["paragraph", "paragraph"])
})

const linked = (text: string, href: string, marks: { type: string }[] = []) => ({ type: "text", text, marks: [...marks, { type: "link", attrs: { href } }] })
const verbaText = (content: any[]) => deskDocToSlackText({ type: "doc", content: [{ type: "paragraph", content }] } as any, false, true)

test("a Verba box sends words with a link as [words](address) and opens them again as a link", () => {
    const text = "see [the order](https://example.com/orders/1?a=1&b=2) today"
    const content = boxTextToDoc(text, [], [], false, true) as any[]

    assert.deepEqual(content[0].content, [
        { type: "text", text: "see " },
        { type: "text", text: "the order", marks: [{ type: "link", attrs: { href: "https://example.com/orders/1?a=1&b=2" } }] },
        { type: "text", text: " today" },
    ])
    assert.equal(deskDocToSlackText({ type: "doc", content } as any, false, true), text)
})

test("a linked word in a Verba box keeps its spaces and its formatting outside the link", () => {
    assert.equal(verbaText([{ type: "text", text: "open " }, linked("the page ", "https://example.com/a"), { type: "text", text: "now" }]), "open [the page](https://example.com/a) now")
    assert.equal(verbaText([linked("bold", "https://example.com/a", [{ type: "bold" }])]), "*[bold](https://example.com/a)*")
})

test("brackets in the words and in the address cannot break the link", () => {
    assert.equal(verbaText([linked("order [draft]", "HTTPS://example.com/a_(b)")]), "[order draft](https://example.com/a_%28b%29)")
})

test("a bare address and an address that is not a web page stay as they were", () => {
    assert.equal(verbaText([linked("https://example.com/a", "https://example.com/a")]), "https://example.com/a")
    assert.equal(verbaText([linked("write to us", "mailto:someone@example.com")]), "write to us (mailto:someone@example.com)")
})

test("a Slack box still sends words with a link as words (address)", () => {
    const content = [{ type: "paragraph", content: [linked("the order", "https://example.com/orders/1")] }]
    assert.equal(deskDocToSlackText({ type: "doc", content } as any, true), "the order (https://example.com/orders/1)")
    assert.deepEqual((boxTextToDoc("[the order](https://example.com/orders/1)") as any[])[0].content, [{ type: "text", text: "[the order](https://example.com/orders/1)" }])
})

test("Verba text v1: a mention chip is written as <@id> and an <@id> opens as a chip, markers kept (.ai/rules/verba-text.md)", () => {
    const people = [{ id: "12", label: "louis" }]
    const stored = "Ask <@12> about *bay 4*\n• check <@12>. too"
    const content = boxTextToDoc(verbaTextToBox(stored), people, [], true) as any[]

    assert.deepEqual(content[0].content[1], { type: "mention", attrs: { id: "12", label: "louis", mentionSuggestionChar: "@" } })
    assert.equal(deskDocToSlackText({ type: "doc", content } as any, "verba"), stored)
    assert.equal(verbaTextToBox("Slack <@U123ABC> stays"), "Slack <@U123ABC> stays")
})

test("a style opens at the start or after a character that is no letter, digit or the same marker", () => {
    const styles = (text: string) => (doc(text).content as any[])[0].content.map((node: any) => [node.text, ...(node.marks ?? []).map((mark: any) => mark.type)])

    for (const [marker, type] of [["*", "bold"], ["_", "italic"], ["~", "strike"]]) {
        const styled = (word: string) => `${marker}${word}${marker}`
        assert.deepEqual(styles(styled("a")), [["a", type]])
        assert.deepEqual(styles(`x ${styled("a")}`), [["x "], ["a", type]])
        assert.deepEqual(styles(`${styled("a")} ${styled("b")}`), [["a", type], [" "], ["b", type]])
        for (const refused of [`x${styled("a")}`, `2${styled("a")}`, `_${styled("a")}`, `${marker}${styled("a")}`]) assert.deepEqual(styles(refused), [[refused]], refused)
        assert.deepEqual(styles(`x${styled("a")} ${styled("b")}`), [[`x${styled("a")} `], ["b", type]])
    }
    assert.deepEqual(styles("*a*~b~"), [["a", "bold"], ["b", "strike"]])
    assert.deepEqual(styles("x`a`"), [["x"], ["a", "code"]])
    assert.deepEqual(styles("x*a _b_ c*"), [["x*a "], ["b", "italic"], [" c*"]])
    assert.deepEqual(styles("*a _b_*"), [["a ", "bold"], ["b", "bold", "italic"]])
})

test("the message box markup uses no lookbehind, which Safari older than 16.4 refuses", () => {
    for (const file of ["resources/js/Components/Messaging/deskMarkup.ts", "apps/verba-desktop/src/state/verbaMarkup.ts"]) {
        assert.doesNotMatch(readFileSync(file, "utf8"), /\(\?<[=!]/)
    }
})
