import assert from "node:assert/strict"
import test from "node:test"
import {
    colorHandleOffset,
    fromHsb,
    hexToRgb,
    hsbToHex,
    hueAt,
    hueHandleOffset,
    rgbToHsb,
    saturationBrightnessAt,
    toHsb,
} from "../../resources/js/Composables/colorPickerValue.ts"
import { isChipLimitReached, withChip, withoutChipAt, withPastedChips } from "../../resources/js/Composables/chipValues.ts"

test("hex colours go to hue, saturation and brightness and back, with or without the hash", () => {
    assert.deepEqual(hexToRgb("#ff8000"), { r: 255, g: 128, b: 0 })
    assert.deepEqual(hexToRgb("ff8000"), { r: 255, g: 128, b: 0 })
    assert.equal(hexToRgb("not a colour"), null)
    for (const hex of ["ff0000", "00ff00", "0000ff", "ffffff", "000000", "808080", "ff8000"]) {
        assert.equal(hsbToHex(rgbToHsb(hexToRgb(hex)!)), hex)
    }
    assert.equal(fromHsb({ h: 120, s: 100, b: 100 }, "hex"), "00ff00")
    assert.deepEqual(fromHsb({ h: 0, s: 0, b: 100 }, "rgb"), { r: 255, g: 255, b: 255 })
})

test("an empty or unreadable value starts from the default colour", () => {
    assert.equal(hsbToHex(toHsb(null, "hex")), "ff0000")
    assert.equal(hsbToHex(toHsb("zz", "hex", "00ff00")), "00ff00")
    assert.equal(hsbToHex(toHsb({ r: 0, g: 0, b: 255 }, "rgb")), "0000ff")
})

test("a point on the 150 px square and hue bar picks the same values as before, clamped to the edges", () => {
    assert.deepEqual(saturationBrightnessAt(0, 0), { s: 0, b: 100 })
    assert.deepEqual(saturationBrightnessAt(150, 150), { s: 100, b: 0 })
    assert.deepEqual(saturationBrightnessAt(75, 30), { s: 50, b: 80 })
    assert.deepEqual(saturationBrightnessAt(-20, 400), { s: 0, b: 0 })
    assert.equal(hueAt(0), 360)
    assert.equal(hueAt(75), 180)
    assert.equal(hueAt(150), 0)
    assert.deepEqual(colorHandleOffset({ h: 0, s: 50, b: 80 }), { left: 75, top: 30 })
    assert.equal(hueHandleOffset({ h: 180, s: 0, b: 0 }), 75)
})

test("a chip is added once when duplicates are refused, never past the maximum and never blank", () => {
    assert.deepEqual(withChip(["a"], "b"), ["a", "b"])
    assert.deepEqual(withChip(["a"], "a"), ["a", "a"])
    assert.equal(withChip(["a"], "a", { allowDuplicate: false }), null)
    assert.equal(withChip(["a"], "   "), null)
    assert.equal(withChip(["a", "b"], "c", { max: 2 }), null)
    assert.deepEqual(withChip(null, "first"), ["first"])
    assert.equal(isChipLimitReached(["a", "b"], 2), true)
    assert.equal(isChipLimitReached(["a", "b"], null), false)
    assert.deepEqual(withoutChipAt(["a", "b", "c"], 1), ["a", "c"])
})

test("pasted text is split on the separator, without blanks, duplicates or going past the maximum", () => {
    assert.deepEqual(withPastedChips(["a"], "a,b,,c", ",", { allowDuplicate: false }), ["a", "b", "c"])
    assert.deepEqual(withPastedChips([], "x\ny", "\\n"), ["x", "y"])
    assert.deepEqual(withPastedChips(["a"], "b,c,d", ",", { max: 3 }), ["a", "b", "c"])
})
