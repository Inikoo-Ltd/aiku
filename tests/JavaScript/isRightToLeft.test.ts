import assert from "node:assert/strict"
import { readFileSync } from "node:fs"
import { test } from "node:test"
import { isRightToLeft, leftToRightBlockStyle, leftToRightText } from "../../resources/js/Composables/isRightToLeft.ts"

test("the browser and the server agree on which languages are right to left", () => {
    const list = readFileSync("app/Helpers/WebsiteLanguage.php", "utf8").match(/RIGHT_TO_LEFT_LOCALES = \[([^\]]*)\]/)?.[1] ?? ""
    const serverLocales = [...list.matchAll(/'([^']+)'/g)].map(([, code]) => code)
    const activeCodes = ["en", "es", "fr", "zh-Hant", "ar", "he", "ur", "hi", "bn"]

    assert.ok(serverLocales.length > 0)
    assert.ok(serverLocales.every(isRightToLeft))
    assert.deepEqual(activeCodes.filter(isRightToLeft).sort(), [...serverLocales].sort())
})

test("the reading-order helpers change nothing on a left-to-right page and keep Latin data in order on a right-to-left one", () => {
    const page = (dir: string | undefined) => {
        if (dir === undefined) {
            delete (globalThis as Record<string, unknown>).document
        } else {
            (globalThis as Record<string, unknown>).document = { documentElement: { dir } }
        }
    }

    for (const dir of [undefined, "", "ltr"]) {
        page(dir)
        assert.equal(leftToRightText("1 Sample Street"), "1 Sample Street")
        assert.equal(leftToRightText(""), "")
        assert.equal(leftToRightBlockStyle(), undefined)
    }

    page("rtl")
    assert.equal(leftToRightText("1 Sample Street"), "\u200E1 Sample Street\u200E")
    assert.equal(leftToRightText(""), "")
    assert.deepEqual(leftToRightBlockStyle(), { direction: "ltr", textAlign: "right" })

    page(undefined)
})

test("the side panel reserves its room on the side the panel is on", () => {
    const source = readFileSync("resources/js/Iris/Composables/useSidePanel.ts", "utf8")

    assert.match(source, /document\.body\.style\.paddingInlineEnd = /)
    assert.doesNotMatch(source, /document\.body\.style\.padding(Right|Left)/)
})
