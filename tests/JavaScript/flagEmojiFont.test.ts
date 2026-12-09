import assert from "node:assert/strict"
import { readFileSync } from "node:fs"
import test from "node:test"
import { FLAG_EMOJI_FONT, useFlagEmojiFont } from "../../resources/js/Composables/flagEmojiFont.ts"

test("the flag font is registered from the file bundled with aiku, never a public CDN", () => {
    const calls: [string, string][] = []
    const isUsed = useFlagEmojiFont("/build/TwemojiCountryFlags.woff2", (fontName, fontUrl) => {
        calls.push([fontName, fontUrl])
        return true
    })
    assert.equal(isUsed, true)
    assert.deepEqual(calls, [[FLAG_EMOJI_FONT, "/build/TwemojiCountryFlags.woff2"]])
})

test("the staff app switches the flag font on with its bundled file", () => {
    const entry = readFileSync(new URL("../../resources/js/app-grp.js", import.meta.url), "utf8")
    assert.match(entry, /import flagFontUrl from "country-flag-emoji-polyfill\/dist\/TwemojiCountryFlags\.woff2\?url"/)
    assert.match(entry, /useFlagEmojiFont\(flagFontUrl\)/)
})

test("staff fonts try the flag font first, which only covers flag characters", () => {
    const config = readFileSync(new URL("../../tailwind.config.js", import.meta.url), "utf8")
    assert.match(config, /sans: \['Twemoji Country Flags', 'Inter'/)
    assert.match(config, /desk: \['Twemoji Country Flags', 'Lato'/)
})
