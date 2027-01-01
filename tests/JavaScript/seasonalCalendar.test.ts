import assert from "node:assert/strict"
import { readFileSync } from "node:fs"
import test from "node:test"
import { isChristmasSeason, seasonalCalendarLastYear, seasonalDatesOf, seasonalMovingKeys, seasonalOccasionKeys, seasonalOccasionsOn } from "../../resources/js/Composables/useSeason.ts"

const timeZones = ["UTC", "Pacific/Kiritimati", "Pacific/Pago_Pago", "Asia/Jakarta", "Asia/Kathmandu", "Asia/Shanghai", "Europe/Madrid", "Europe/London"]

const inEveryTimeZone = (run: () => void) => {
    const original = process.env.TZ
    try {
        for (const timeZone of timeZones) {
            process.env.TZ = timeZone
            run()
        }
    } finally {
        process.env.TZ = original
    }
}

const on = (year: number, month: number, day: number): string[] => seasonalOccasionsOn(new Date(year, month - 1, day, 12))

const isoDay = (date: Date): string => `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, "0")}-${String(date.getDate()).padStart(2, "0")}`

const easterSunday = (year: number): Date => {
    const a = year % 19
    const b = Math.floor(year / 100)
    const c = year % 100
    const d = Math.floor(b / 4)
    const e = b % 4
    const f = Math.floor((b + 8) / 25)
    const g = Math.floor((b - f + 1) / 3)
    const h = (19 * a + b - d - g + 15) % 30
    const i = Math.floor(c / 4)
    const k = c % 4
    const l = (32 + 2 * e + 2 * i - h - k) % 7
    const m = Math.floor((a + 11 * h + 22 * l) / 451)
    const month = Math.floor((h + l - 7 * m + 114) / 31)
    const day = ((h + l - 7 * m + 114) % 31) + 1

    return new Date(year, month - 1, day, 12)
}

test("the Christmas drawing shows exactly while the snow falls", () => {
    inEveryTimeZone(() => {
        for (let offset = 0; offset < 120; offset++) {
            const date = new Date(2026, 10, 1 + offset, 12)
            assert.equal(seasonalOccasionsOn(date).includes("christmas"), isChristmasSeason(date), isoDay(date))
        }
    })
})

test("a special day shows on its own days, and from the Friday before when it begins at the weekend; days already begun come first", () => {
    inEveryTimeZone(() => {
        assert.deepEqual(on(2026, 12, 24), ["christmas"])
        assert.deepEqual(on(2026, 12, 30), ["christmas"])
        assert.deepEqual(on(2026, 12, 31), ["christmas"])
        assert.deepEqual(on(2027, 1, 1), ["new-year"])
        assert.deepEqual(on(2027, 1, 2), [])
        assert.deepEqual(on(2027, 1, 5), [])
        assert.deepEqual(on(2027, 1, 6), ["three-kings"])
        assert.deepEqual(on(2027, 1, 7), [])
        assert.deepEqual(on(2027, 1, 12), [])
        assert.deepEqual(on(2027, 1, 13), ["galungan"])
        assert.deepEqual(on(2027, 1, 14), ["galungan"])
        assert.deepEqual(on(2027, 1, 15), [])
        assert.deepEqual(on(2027, 2, 1), [])
        assert.deepEqual(on(2027, 2, 2), ["candlemas"])
        assert.deepEqual(on(2027, 2, 3), [])
        assert.deepEqual(on(2027, 2, 4), ["fat-thursday"])
        assert.deepEqual(on(2027, 2, 5), ["carnival", "chinese-new-year"])
        assert.deepEqual(on(2027, 2, 6), ["carnival", "chinese-new-year"])
        assert.deepEqual(on(2027, 2, 8), ["carnival", "chinese-new-year"])
        assert.deepEqual(on(2027, 2, 9), ["pancake-day", "carnival"])
        assert.deepEqual(on(2027, 2, 10), [])
        assert.deepEqual(on(2027, 2, 11), [])
        assert.deepEqual(on(2027, 2, 12), ["valentines-day"])
        assert.deepEqual(on(2027, 2, 13), ["valentines-day"])
        assert.deepEqual(on(2027, 2, 14), ["valentines-day"])
        assert.deepEqual(on(2027, 2, 15), [])
        assert.deepEqual(on(2027, 3, 1), ["martisor"])
        assert.deepEqual(on(2027, 3, 2), [])
        assert.deepEqual(on(2027, 3, 4), [])
        assert.deepEqual(on(2027, 3, 5), ["mothers-day"])
        assert.deepEqual(on(2027, 3, 7), ["mothers-day"])
        assert.deepEqual(on(2027, 3, 8), ["nyepi"])
        assert.deepEqual(on(2027, 3, 9), ["nyepi"])
        assert.deepEqual(on(2027, 3, 10), ["eid-al-fitr"])
        assert.deepEqual(on(2027, 3, 11), ["eid-al-fitr"])
        assert.deepEqual(on(2027, 3, 12), [])
        assert.deepEqual(on(2027, 3, 14), [])
        assert.deepEqual(on(2027, 3, 15), ["revolution-day"])
        assert.deepEqual(on(2027, 3, 16), [])
        assert.deepEqual(on(2027, 3, 18), [])
        assert.deepEqual(on(2027, 3, 19), ["holi"])
        assert.deepEqual(on(2027, 3, 23), ["holi"])
        assert.deepEqual(on(2027, 3, 24), [])
        assert.deepEqual(on(2027, 3, 25), [])
        assert.deepEqual(on(2027, 3, 26), ["easter"])
        assert.deepEqual(on(2027, 3, 29), ["easter"])
        assert.deepEqual(on(2027, 3, 30), [])
        assert.deepEqual(on(2027, 4, 22), [])
        assert.deepEqual(on(2027, 4, 23), ["st-george", "freedom-day"])
        assert.deepEqual(on(2027, 4, 24), ["freedom-day"])
        assert.deepEqual(on(2027, 4, 25), ["freedom-day"])
        assert.deepEqual(on(2027, 4, 26), [])
        assert.deepEqual(on(2027, 4, 29), [])
        assert.deepEqual(on(2027, 4, 30), ["witches-night", "orthodox-easter", "mothers-day"])
        assert.deepEqual(on(2027, 5, 1), ["orthodox-easter", "mothers-day"])
        assert.deepEqual(on(2027, 5, 2), ["mothers-day", "orthodox-easter"])
        assert.deepEqual(on(2027, 5, 3), ["orthodox-easter"])
        assert.deepEqual(on(2027, 5, 4), [])
        assert.deepEqual(on(2027, 5, 9), [])
        assert.deepEqual(on(2027, 5, 10), ["mothers-day"])
        assert.deepEqual(on(2027, 5, 11), [])
        assert.deepEqual(on(2027, 5, 26), [])
        assert.deepEqual(on(2027, 6, 1), [])
        assert.deepEqual(on(2027, 6, 2), ["republic-day"])
        assert.deepEqual(on(2027, 6, 3), [])
        assert.deepEqual(on(2027, 6, 8), [])
        assert.deepEqual(on(2027, 6, 9), ["dragon-boat"])
        assert.deepEqual(on(2027, 6, 10), [])
        assert.deepEqual(on(2027, 6, 22), [])
        assert.deepEqual(on(2027, 6, 23), ["midsummer"])
        assert.deepEqual(on(2027, 6, 24), ["midsummer"])
        assert.deepEqual(on(2027, 6, 25), ["swedish-midsummer"])
        assert.deepEqual(on(2027, 6, 26), ["swedish-midsummer"])
        assert.deepEqual(on(2027, 6, 27), [])
        assert.deepEqual(on(2027, 7, 1), [])
        assert.deepEqual(on(2027, 7, 29), [])
        assert.deepEqual(on(2027, 7, 30), ["yorkshire-day"])
        assert.deepEqual(on(2027, 8, 1), ["yorkshire-day"])
        assert.deepEqual(on(2027, 8, 2), [])
        assert.deepEqual(on(2027, 8, 12), ["galungan"])
        assert.deepEqual(on(2027, 8, 13), ["ferragosto"])
        assert.deepEqual(on(2027, 8, 15), ["ferragosto"])
        assert.deepEqual(on(2027, 8, 16), [])
        assert.deepEqual(on(2027, 8, 19), [])
        assert.deepEqual(on(2027, 8, 20), ["st-stephen"])
        assert.deepEqual(on(2027, 8, 21), [])
        assert.deepEqual(on(2027, 8, 23), [])
        assert.deepEqual(on(2027, 8, 24), ["ukraine-independence"])
        assert.deepEqual(on(2027, 8, 25), [])
        assert.deepEqual(on(2027, 9, 14), [])
        assert.deepEqual(on(2027, 9, 15), ["mexico-independence", "mid-autumn"])
        assert.deepEqual(on(2027, 9, 16), ["mexico-independence"])
        assert.deepEqual(on(2027, 9, 17), [])
        assert.deepEqual(on(2027, 10, 6), [])
        assert.deepEqual(on(2027, 10, 7), ["dashain"])
        assert.deepEqual(on(2027, 10, 10), ["dashain"])
        assert.deepEqual(on(2027, 10, 11), [])
        assert.deepEqual(on(2027, 10, 26), [])
        assert.deepEqual(on(2027, 10, 27), ["tihar"])
        assert.deepEqual(on(2027, 10, 28), ["tihar"])
        assert.deepEqual(on(2027, 10, 29), ["diwali", "tihar", "halloween"])
        assert.deepEqual(on(2027, 10, 30), ["tihar", "halloween"])
        assert.deepEqual(on(2027, 10, 31), ["halloween", "tihar"])
        assert.deepEqual(on(2027, 11, 1), ["day-of-the-dead"])
        assert.deepEqual(on(2027, 11, 2), ["day-of-the-dead"])
        assert.deepEqual(on(2027, 11, 3), [])
        assert.deepEqual(on(2027, 11, 4), [])
        assert.deepEqual(on(2027, 11, 5), ["bonfire-night"])
        assert.deepEqual(on(2027, 11, 6), [])
        assert.deepEqual(on(2027, 11, 30), [])
        assert.deepEqual(on(2027, 12, 12), ["christmas"])
        assert.deepEqual(on(2027, 12, 13), ["lucia", "christmas"])
        assert.deepEqual(on(2027, 12, 14), ["christmas"])
        assert.deepEqual(on(2027, 12, 22), ["christmas"])
        assert.deepEqual(on(2028, 4, 16), ["easter", "orthodox-easter"])
        assert.deepEqual(on(2028, 4, 27), [])
        assert.deepEqual(on(2028, 4, 28), ["witches-night"])
        assert.deepEqual(on(2028, 4, 30), ["witches-night"])
        assert.deepEqual(on(2028, 5, 1), [])
        assert.deepEqual(on(2028, 5, 25), [])
        assert.deepEqual(on(2028, 5, 26), ["dragon-boat"])
        assert.deepEqual(on(2028, 5, 28), ["dragon-boat"])
        assert.deepEqual(on(2028, 5, 29), [])
        assert.deepEqual(on(2029, 3, 15), ["revolution-day", "nyepi"])
    })
})

test("Easter runs from Good Friday to Easter Monday of the calculated Easter Sunday", () => {
    const easterDates = seasonalDatesOf("easter")
    assert.ok(easterDates.length > 0)
    easterDates.forEach(([from, to]) => {
        const sunday = easterSunday(Number(from.slice(0, 4)))
        assert.equal(from, isoDay(new Date(sunday.getFullYear(), sunday.getMonth(), sunday.getDate() - 2, 12)))
        assert.equal(to, isoDay(new Date(sunday.getFullYear(), sunday.getMonth(), sunday.getDate() + 1, 12)))
    })
})

const orthodoxEasterSunday = (year: number): Date => {
    const d = (19 * (year % 19) + 15) % 30
    const e = (2 * (year % 4) + 4 * (year % 7) - d + 34) % 7
    const month = Math.floor((d + e + 114) / 31)
    const day = ((d + e + 114) % 31) + 1

    return new Date(year, month - 1, day + 13, 12)
}

const shifted = (date: Date, days: number): string => isoDay(new Date(date.getFullYear(), date.getMonth(), date.getDate() + days, 12))

test("Orthodox Easter, Fat Thursday and Pancake Day follow their calculated dates", () => {
    seasonalDatesOf("orthodox-easter").forEach(([from, to]) => {
        const sunday = orthodoxEasterSunday(Number(from.slice(0, 4)))
        assert.equal(from, shifted(sunday, -2))
        assert.equal(to, shifted(sunday, 1))
    })
    seasonalDatesOf("fat-thursday").forEach(([from, to]) => {
        const thursday = shifted(easterSunday(Number(from.slice(0, 4))), -52)
        assert.equal(from, thursday)
        assert.equal(to, thursday)
    })
    seasonalDatesOf("pancake-day").forEach(([from, to]) => {
        const tuesday = shifted(easterSunday(Number(from.slice(0, 4))), -47)
        assert.equal(from, tuesday)
        assert.equal(to, tuesday)
    })
    assert.equal(seasonalDatesOf("pancake-day").length, 3)
    seasonalDatesOf("carnival").forEach(([from, to]) => {
        const sunday = easterSunday(Number(from.slice(0, 4)))
        assert.equal(from, shifted(sunday, -50))
        assert.equal(to, shifted(sunday, -47))
    })
    assert.equal(seasonalDatesOf("carnival").length, 3)
    seasonalDatesOf("swedish-midsummer").forEach(([from, to]) => {
        const year = Number(from.slice(0, 4))
        const saturday = Array.from({ length: 7 }, (_, index) => new Date(year, 5, 20 + index, 12)).find((date) => date.getDay() === 6)!
        assert.equal(from, shifted(saturday, -1))
        assert.equal(to, shifted(saturday, 0))
    })
    assert.equal(seasonalDatesOf("swedish-midsummer").length, 3)
    assert.equal(seasonalDatesOf("orthodox-easter").length, 3)
    assert.equal(seasonalDatesOf("fat-thursday").length, 3)
})

const sundayOfMay = (year: number, which: number): Date => Array.from({ length: 31 }, (_, index) => new Date(year, 4, index + 1, 12)).filter((date) => date.getDay() === 0)[which]

test("Mother's Day shows on the UK, Spanish and Mexican dates and never twice at once", () => {
    for (const year of [2027, 2028, 2029]) {
        const easter = easterSunday(year)
        const days = [
            new Date(easter.getFullYear(), easter.getMonth(), easter.getDate() - 21, 12),
            sundayOfMay(year, 0),
            new Date(year, 4, 10, 12),
        ]
        days.forEach((date) => assert.ok(seasonalOccasionsOn(date).includes("mothers-day"), isoDay(date)))
        assert.equal(seasonalDatesOf("mothers-day").filter(([from]) => from.startsWith(String(year))).length, 3)
        for (let offset = 0; offset < 366; offset++) {
            const occasions = seasonalOccasionsOn(new Date(year, 0, 1 + offset, 12))
            assert.equal(new Set(occasions).size, occasions.length, `${year} +${offset}`)
        }
    }
})

test("every day in the calendar has a drawing, and the moving dates run in order with no year skipped", () => {
    const corner = readFileSync(new URL("../../resources/js/Components/Seasonal/SeasonalCorner.vue", import.meta.url), "utf8")
    assert.ok(seasonalOccasionKeys().length >= 38)
    seasonalOccasionKeys().forEach((key) => assert.ok(corner.includes(`"${key}":`), key))
    seasonalMovingKeys().forEach((key) => {
        const dates = seasonalDatesOf(key)
        assert.ok(dates.length > 0, key)
        dates.forEach(([from, to], index) => {
            assert.ok(from <= to, key)
            if (index > 0) {
                assert.ok(dates[index - 1][1] < from, key)
                assert.ok(Number(from.slice(0, 4)) - Number(dates[index - 1][0].slice(0, 4)) <= 1, key)
            }
        })
    })
})

test("the moving dates are written down for at least the next year", () => {
    assert.ok(seasonalCalendarLastYear() >= new Date().getFullYear() + 1)
})
