import assert from "node:assert/strict"
import { readFileSync } from "node:fs"
import { test } from "node:test"
import { isRightToLeft } from "../../resources/js/Composables/isRightToLeft.ts"

test("the browser and the server agree on which languages are right to left", () => {
    const list = readFileSync("app/Helpers/WebsiteLanguage.php", "utf8").match(/RIGHT_TO_LEFT_LOCALES = \[([^\]]*)\]/)?.[1] ?? ""
    const serverLocales = [...list.matchAll(/'([^']+)'/g)].map(([, code]) => code)
    const activeCodes = ["en", "es", "fr", "zh-Hant", "ar", "he", "ur", "hi", "bn"]

    assert.ok(serverLocales.length > 0)
    assert.ok(serverLocales.every(isRightToLeft))
    assert.deepEqual(activeCodes.filter(isRightToLeft).sort(), [...serverLocales].sort())
})
