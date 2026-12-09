import assert from "node:assert/strict"
import { readFileSync } from "node:fs"
import test from "node:test"
import { buildCatalogue, findEmoji, skinsOf, standardForm, withTone, type CompactEmoji, type Shortcodes } from "../../resources/js/Composables/emojiCatalogue.ts"

const data = (file: string) => JSON.parse(readFileSync(new URL(`../../node_modules/emojibase-data/en/${file}`, import.meta.url), "utf8"))
const catalogue = buildCatalogue(data("compact.json") as CompactEmoji[], data("shortcodes/iamcal.json") as Shortcodes, data("shortcodes/github.json") as Shortcodes)

const OLD_PICKER = [
    "😀", "😃", "😄", "😁", "😆", "😅", "🤣", "😂", "🙂", "😉", "😊", "😇", "🥰", "😍", "😘", "😋", "😜", "🤪", "🤨", "🧐", "😎", "🥳", "😏", "😒", "😞", "😔", "😢", "😭", "😤", "😠", "🤯", "😳", "🥶", "😱", "🤗", "🤔", "🤫", "😴", "🤤", "🙄",
    "👍", "👎", "👏", "🙌", "🙏", "👀", "💪", "🤝", "✌️", "🤞", "👌", "🤙", "👋", "🫡", "✋", "🤷", "🤦", "🫶",
    "✅", "❌", "⚠️", "🔥", "💯", "🎉", "📦", "🚚", "🏷️", "📋", "🔧", "🧹", "⏰", "📞", "💬", "🛒", "✍️", "🔍", "🚀", "⭐", "💡", "🧠", "😮‍💨", "☕",
    "❤️", "🧡", "💛", "💚", "💙", "💜", "🖤", "🤍", "💔", "💕",
]

test("every emoji the old picker offered is still offered, in exactly the form it sent", () => {
    const offered = new Set(catalogue.map((entry) => entry.emoji))
    const missing = OLD_PICKER.filter((emoji) => !offered.has(emoji))
    assert.deepEqual(missing, [])
})

test("emoji are sent in their standard form: no needless variation selector, kept where it is needed", () => {
    assert.equal(standardForm("\u{1F44D}\u{FE0F}"), "\u{1F44D}")
    assert.equal(standardForm("\u{2705}\u{FE0F}"), "\u{2705}")
    assert.equal(standardForm("\u{2764}\u{FE0F}"), "\u{2764}\u{FE0F}")
    assert.equal(standardForm("\u{263A}\u{FE0F}"), "\u{263A}\u{FE0F}")
    assert.equal(standardForm("\u{1F44D}\u{1F3FB}"), "\u{1F44D}\u{1F3FB}")
})

test("every emoji with skin tones gets all five, people pairs included", () => {
    const toned = catalogue.filter((entry) => entry.skins.length)
    assert.equal(toned.length, data("compact.json").filter((entry: CompactEmoji) => entry.skins).length)
    const thumbs = catalogue.find((entry) => entry.emoji === "\u{1F44D}")!
    assert.equal(withTone(thumbs, 0), "\u{1F44D}")
    assert.equal(withTone(thumbs, 4), "\u{1F44D}\u{1F3FE}")
    assert.deepEqual(skinsOf([{ hexcode: "1F44D-1F3FB", unicode: "a" }]), [])
})

test("the component group is left out and the rest keep the standard order", () => {
    assert.equal(catalogue.some((entry) => entry.group === 2), false)
    assert.ok(catalogue.every((entry, index) => index === 0 || catalogue[index - 1].order <= entry.order))
})

test("searching by a short name finds the usual matches first", () => {
    assert.deepEqual(findEmoji(catalogue, ":cry", 4).map((entry) => entry.emoji), ["\u{1F622}", "\u{1F63F}", "\u{1F52E}", "\u{1F62D}"])
    assert.equal(findEmoji(catalogue, "thumbsup", 1)[0].emoji, "\u{1F44D}")
    assert.deepEqual(findEmoji(catalogue, "   "), [])
})
