import assert from "node:assert/strict"
import test from "node:test"
import { renderStaffMarkdown, type StaffMarkdownStyle } from "../../resources/js/Components/Messaging/staffMarkdown.ts"

const style: StaffMarkdownStyle = { link: "l", code: "c", pre: "p", quote: "q", heading: "h", rule: "r", item: "i", marker: "m" }
const item = (marker: string, html: string, level = 0) => `<span class="i" style="margin-left: ${level * 1.25}em"><span class="m">${marker}</span><span>${html}</span></span>`
const render = (text: string, decorate?: (html: string) => string) => renderStaffMarkdown(text, style, decorate)

test("headings, bold, strike, bullets, rules and labelled links are formatted, as Verba Desktop shows them (HELP-5305)", () => {
    assert.equal(
        render("# Heading one\nThis is **bold** and __bold too__ and *slack* and _it_\n~~struck~~\n- first bullet\n---\n[our site](https://shop.test/a_b?x=1&y=2)"),
        "<span class=\"h\">Heading one</span>\n"
            + "This is <strong>bold</strong> and <strong>bold too</strong> and <strong>slack</strong> and <em>it</em>\n"
            + "<del>struck</del>\n"
            + item("•", "first bullet")
            + "<hr class=\"r\">"
            + "<a href=\"https://shop.test/a_b?x=1&amp;y=2\" title=\"https://shop.test/a_b?x=1&amp;y=2\" target=\"_blank\" rel=\"noopener noreferrer\" class=\"break-all l\">our site</a>",
    )
})

test("code, code blocks and links keep their text as typed, and snake_case or 2*3*4 open nothing", () => {
    assert.equal(
        render("see `a*b*c` and https://x.test/a_b_c_. snake_case_name 2*3*4\n```\n**not bold**\n```\nafter"),
        "see <code class=\"c\">a*b*c</code> and <a href=\"https://x.test/a_b_c_\" target=\"_blank\" rel=\"noopener noreferrer\" class=\"break-all l\">https://x.test/a_b_c_</a>. snake_case_name 2*3*4"
            + "<pre class=\"p\">**not bold**</pre>"
            + "after",
    )
})

test("quoted lines become one quote, and nothing typed reaches the page as HTML", () => {
    assert.equal(render("> one\n> **two**\nrest"), "<blockquote class=\"q\">one\n<strong>two</strong></blockquote>rest")
    assert.equal(
        render("<script>alert(1)</script> <img src=x onerror=alert(1)> [x](javascript:alert(1)) \"q\""),
        "&lt;script&gt;alert(1)&lt;/script&gt; &lt;img src=x onerror=alert(1)&gt; [x](javascript:alert(1)) &quot;q&quot;",
    )
})

test("mentions and references are added to the text only, never inside a link", () => {
    const decorate = (html: string) => html.replace(/@(\w+)/g, "<b>@$1</b>")
    assert.equal(
        render("**@ann** see https://x.test/@bob", decorate),
        "<strong><b>@ann</b></strong> see <a href=\"https://x.test/@bob\" target=\"_blank\" rel=\"noopener noreferrer\" class=\"break-all l\">https://x.test/@bob</a>",
    )
})

test("a www address is a link too, as it was in V·Desks", () => {
    assert.equal(
        render("go to www.shop.test, then"),
        "go to <a href=\"https://www.shop.test\" target=\"_blank\" rel=\"noopener noreferrer\" class=\"break-all l\">www.shop.test</a>, then",
    )
})

test("a message typed with Windows line endings is formatted the same", () => {
    assert.equal(render("# Title\r\n* one\r\n**bold**"), `<span class="h">Title</span>\n${item("•", "one")}<strong>bold</strong>`)
})

test("numbered lines are list items that keep the numbers typed, nested ones indented, and a wrapped line stays beside its number", () => {
    assert.equal(
        render("Steps:\n1. first **one**\n2) second\n   1. nested\n    - four spaces\n        - eight spaces\n10. tenth\n\nafter\n2026 was good"),
        "Steps:\n"
            + item("1.", "first <strong>one</strong>")
            + item("2)", "second")
            + item("1.", "nested", 1)
            + item("•", "four spaces", 1)
            + item("•", "eight spaces", 2)
            + item("10.", "tenth")
            + "\nafter\n2026 was good",
    )
})

test("a known custom emoji becomes its image, an unknown name, a time and code stay as typed (HELP-5340)", () => {
    const urls: Record<string, string> = { party_parrot: "https://app.test/media/1?inline=1&x=2", my_emoji: "https://app.test/media/2", 30: "https://app.test/media/3" }
    const image = (name: string, url: string) => `<img src="${url}" alt=":${name}:" title=":${name}:" class="inline-block h-[1.35em] w-[1.35em] object-contain align-text-bottom">`
    assert.equal(
        renderStaffMarkdown("well done :party_parrot: and :nope: at 10:30:45 `:my_emoji:` :my_emoji:", style, undefined, (name) => urls[name] ?? null),
        `well done ${image("party_parrot", "https://app.test/media/1?inline=1&amp;x=2")} and :nope: at 10:30:45 <code class="c">:my_emoji:</code> ${image("my_emoji", "https://app.test/media/2")}`,
    )
})
