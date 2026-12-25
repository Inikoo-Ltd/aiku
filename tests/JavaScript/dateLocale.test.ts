import assert from "node:assert/strict"
import test from "node:test"
import { dateLocaleFor, weekdayInitials } from "../../resources/js/Composables/dateLocale.ts"

const april = (aiku: string, browser: string) => new Date(2026, 3, 9).toLocaleDateString(dateLocaleFor(aiku, browser), { month: "short" })

test("months follow the aiku language, not the browser", () => {
    assert.equal(april("ko", "en-GB"), "4월")
    assert.equal(april("es", "en-GB"), "abr")
    assert.equal(april("zh-Hans", "en-GB"), "4月")
    assert.equal(april("en", "es-ES"), "Apr")
})

test("English keeps the browser's own day and month order", () => {
    assert.equal(dateLocaleFor("en", "en-US"), undefined)
})

test("years are Gregorian and digits Western", () => {
    const year = (aiku: string) => new Date(2026, 3, 9).toLocaleDateString(dateLocaleFor(aiku, "en-GB"), { year: "numeric" })
    assert.match(year("th"), /2026/)
    assert.match(year("ne"), /2026/)
    assert.match(year("ar"), /2026/)
})

test("weekday initials stay distinct in scripts that cannot be cut to two letters", () => {
    const week = (aiku: string) => Array.from({ length: 7 }, (_, day) => weekdayInitials(new Date(2026, 3, 6 + day), dateLocaleFor(aiku, "en-GB")))
    assert.deepEqual(week("en"), ["Mo", "Tu", "We", "Th", "Fr", "Sa", "Su"])
    assert.ok(new Set(week("ar")).size > 4)
    assert.deepEqual(week("ko"), ["월", "화", "수", "목", "금", "토", "일"])
})
