import assert from "node:assert/strict"
import test from "node:test"
import {
	dateToIso,
	formatPickerDate,
	formatPickerValue,
	fromInternalValue,
	isoDayToDate,
	isAllowedDate,
	isoToDate,
	isSameModelValue,
	latestPickedDate,
	parsePickerDate,
	parsePickerValue,
	parseTypedModel,
	toInternalValue,
	type DatePickerMode,
} from "../../resources/js/Composables/datePickerValue.ts"

const timeZones = ["UTC", "Pacific/Kiritimati", "Pacific/Pago_Pago", "Asia/Jakarta", "America/Los_Angeles", "Asia/Kathmandu", "Europe/London"]

const inEveryTimeZone = (run: (timeZone: string) => void) => {
	const original = process.env.TZ
	try {
		for (const timeZone of timeZones) {
			process.env.TZ = timeZone
			run(timeZone)
		}
	} finally {
		process.env.TZ = original
	}
}

const mode = (overrides: Partial<DatePickerMode> = {}): DatePickerMode => ({
	selectionMode: "single",
	view: "date",
	timeOnly: false,
	showTime: false,
	showSeconds: false,
	hourFormat: "24",
	...overrides,
})

test("a server date string comes back as the same server date in every time zone", () => {
	inEveryTimeZone((timeZone) => {
		for (const iso of ["2026-01-01", "2026-03-29", "2026-10-25", "2026-12-31", "2024-02-29"]) {
			assert.equal(dateToIso(isoToDate(iso)), iso, `${iso} in ${timeZone}`)
		}
	})
})

test("a picked day is sent as that day even where local midnight is the previous day in UTC", () => {
	inEveryTimeZone((timeZone) => {
		const clicked = new Date(2026, 11, 22, 15, 47, 12)
		const sent = fromInternalValue(clicked, mode(), null, "d M yy") as Date
		assert.equal(sent.getHours(), 0, timeZone)
		assert.equal(sent.getMinutes(), 0, timeZone)
		assert.equal(dateToIso(sent), "2026-12-22", timeZone)
	})
})

test("the picker shows the day the server sent", () => {
	inEveryTimeZone((timeZone) => {
		const internal = toInternalValue(isoToDate("2026-06-01"), mode(), "d M yy") as Date
		assert.equal(formatPickerDate(internal, "d M yy"), "1 Jun 2026", timeZone)
	})
})

test("dates are written in PrimeVue format tokens", () => {
	const date = new Date(2026, 0, 5)
	assert.equal(formatPickerDate(date, "dd/mm/yy"), "05/01/2026")
	assert.equal(formatPickerDate(date, "d M yy"), "5 Jan 2026")
	assert.equal(formatPickerDate(date, "yy-mm-dd"), "2026-01-05")
	assert.equal(formatPickerDate(date, "MM yy"), "January 2026")
	assert.equal(formatPickerDate(date, "D, d M y"), "Mon, 5 Jan 26")
	assert.equal(formatPickerDate(date, "DD 'the' o"), "Monday the 5")
	assert.equal(formatPickerDate(date, "mm/dd/yy"), "01/05/2026")
	assert.equal(formatPickerDate(date, "'it''s' d"), "it's 5")
})

test("month names follow the locale", () => {
	assert.equal(formatPickerDate(new Date(2026, 2, 1), "MM yy", undefined), "March 2026")
	const spanish = formatPickerDate(new Date(2026, 2, 1), "MM yy", { monthNames: ["", "", "marzo", "", "", "", "", "", "", "", "", ""], monthNamesShort: [], dayNames: [], dayNamesShort: [] })
	assert.equal(spanish, "marzo 2026")
})

test("a typed date is read with the same format it is shown in", () => {
	inEveryTimeZone((timeZone) => {
		assert.equal(dateToIso(parsePickerDate("05/01/2026", "dd/mm/yy")), "2026-01-05", timeZone)
		assert.equal(dateToIso(parsePickerDate("5 Jan 2026", "d M yy")), "2026-01-05", timeZone)
		assert.equal(dateToIso(parsePickerDate("5 jan 2026", "d M yy")), "2026-01-05", timeZone)
		assert.equal(dateToIso(parsePickerDate("2026-01-05", "yy-mm-dd")), "2026-01-05", timeZone)
		assert.equal(dateToIso(parsePickerDate("January 2026", "MM yy")), "2026-01-01", timeZone)
		assert.equal(dateToIso(parsePickerDate("12/31/2026", "mm/dd/yy")), "2026-12-31", timeZone)
	})
})

test("impossible or incomplete typed dates are refused", () => {
	assert.equal(parsePickerDate("31/02/2026", "dd/mm/yy"), null)
	assert.equal(parsePickerDate("05/01", "dd/mm/yy"), null)
	assert.equal(parsePickerDate("05/01/2026x", "dd/mm/yy"), null)
	assert.equal(parsePickerDate("", "dd/mm/yy"), null)
	assert.equal(parsePickerDate("Foo 2026", "MM yy"), null)
})

test("date and time pickers keep the time and drop the milliseconds", () => {
	const picked = new Date(2026, 4, 3, 9, 15, 42, 500)
	const sent = fromInternalValue(picked, mode({ showTime: true }), null, "dd/mm/yy") as Date
	assert.deepEqual([sent.getHours(), sent.getMinutes(), sent.getSeconds(), sent.getMilliseconds()], [9, 15, 0, 0])
	const withSeconds = fromInternalValue(picked, mode({ showTime: true, showSeconds: true }), null, "dd/mm/yy") as Date
	assert.equal(withSeconds.getSeconds(), 42)
	assert.equal(formatPickerValue(sent, mode({ showTime: true }), "dd/mm/yy"), "03/05/2026 09:15")
	assert.equal(formatPickerValue(sent, mode({ showTime: true, hourFormat: "12" }), "dd/mm/yy"), "03/05/2026 09:15 AM")
	assert.equal(dateToIso(parsePickerValue("03/05/2026 21:40", mode({ showTime: true }), "dd/mm/yy")), "2026-05-03")
	assert.equal(parsePickerValue("03/05/2026 09:40 PM", mode({ showTime: true, hourFormat: "12" }), "dd/mm/yy")?.getHours(), 21)
})

test("a time-only picker keeps the day it already had and changes the time", () => {
	const previous = new Date(2026, 7, 14, 8, 0)
	const sent = fromInternalValue({ hours: 17, minutes: 30, seconds: 0 }, mode({ timeOnly: true }), previous, "dd/mm/yy") as Date
	assert.equal(dateToIso(sent), "2026-08-14")
	assert.deepEqual([sent.getHours(), sent.getMinutes()], [17, 30])
	assert.deepEqual(toInternalValue(previous, mode({ timeOnly: true }), "dd/mm/yy"), { hours: 8, minutes: 0, seconds: 0 })
	assert.equal(formatPickerValue(sent, mode({ timeOnly: true }), "dd/mm/yy"), "17:30")
	assert.equal(parsePickerValue("7:05", mode({ timeOnly: true }), "dd/mm/yy", previous)?.getMinutes(), 5)
	assert.equal(parsePickerValue("12:05 AM", mode({ timeOnly: true, hourFormat: "12" }), "", previous)?.getHours(), 0)
	assert.equal(parsePickerValue("25:00", mode({ timeOnly: true }), "", previous), null)
})

test("ranges arrive as start and end days, with an open end while only one day is picked", () => {
	inEveryTimeZone((timeZone) => {
		const range = mode({ selectionMode: "range" })
		const both = fromInternalValue([new Date(2026, 0, 1, 13), new Date(2026, 0, 31, 23, 59)], range, null, "yy-mm-dd") as Date[]
		assert.deepEqual(both.map(dateToIso), ["2026-01-01", "2026-01-31"], timeZone)
		const open = fromInternalValue([new Date(2026, 0, 1)], range, null, "yy-mm-dd") as (Date | null)[]
		assert.equal(open.length, 2)
		assert.equal(open[1], null)
		assert.deepEqual(toInternalValue([new Date(2026, 0, 1), null], range, "yy-mm-dd"), [new Date(2026, 0, 1)])
	})
})

test("several dates arrive as a list of days", () => {
	const several = mode({ selectionMode: "multiple" })
	const sent = fromInternalValue([new Date(2026, 1, 2, 10), new Date(2026, 1, 9, 11)], several, null, "dd/mm/yy") as Date[]
	assert.deepEqual(sent.map(dateToIso), ["2026-02-02", "2026-02-09"])
	assert.equal(dateToIso(latestPickedDate(sent, [new Date(2026, 1, 2)], several, "dd/mm/yy")), "2026-02-09")
})

test("month and year pickers send the first day of the month or year", () => {
	inEveryTimeZone((timeZone) => {
		const month = mode({ view: "month" })
		assert.equal(dateToIso(fromInternalValue({ month: 10, year: 2026 }, month, null, "MM yy") as Date), "2026-11-01", timeZone)
		assert.deepEqual(toInternalValue(new Date(2026, 10, 1), month, "MM yy"), { month: 10, year: 2026 })
		const monthRange = mode({ view: "month", selectionMode: "range" })
		const months = fromInternalValue([{ month: 0, year: 2026 }, { month: 2, year: 2026 }], monthRange, null, "MM yy") as Date[]
		assert.deepEqual(months.map(dateToIso), ["2026-01-01", "2026-03-01"], timeZone)
		assert.equal(dateToIso(fromInternalValue(2027, mode({ view: "year" }), null, "yy") as Date), "2027-01-01", timeZone)
	})
})

test("string model values are read with the date format first, then as ISO", () => {
	assert.equal(dateToIso(toInternalValue("05/01/2026", mode(), "dd/mm/yy") as Date), "2026-01-05")
	assert.equal(dateToIso(toInternalValue("2026-01-05", mode(), "dd/mm/yy") as Date), "2026-01-05")
	assert.equal(toInternalValue("", mode(), "dd/mm/yy"), null)
	assert.equal(toInternalValue(null, mode(), "dd/mm/yy"), null)
	assert.equal(fromInternalValue(null, mode(), new Date(), "dd/mm/yy"), null)
})

test("a value equal to the current one is recognised so the picker does not emit it again", () => {
	const range = mode({ selectionMode: "range" })
	assert.equal(isSameModelValue([new Date(2026, 0, 1), new Date(2026, 0, 31)], [new Date(2026, 0, 1), new Date(2026, 0, 31)], range, "yy-mm-dd"), true)
	assert.equal(isSameModelValue([new Date(2026, 0, 1), null], [new Date(2026, 0, 1), new Date(2026, 0, 31)], range, "yy-mm-dd"), false)
	assert.equal(isSameModelValue([new Date(2026, 0, 1), null], [new Date(2026, 0, 1)], range, "yy-mm-dd"), true)
	assert.equal(isSameModelValue(new Date(2026, 0, 1), "2026-01-01", mode(), "yy-mm-dd"), true)
	assert.equal(isSameModelValue(null, new Date(2026, 0, 1), mode(), "yy-mm-dd"), false)
	assert.equal(isSameModelValue(null, null, mode(), "yy-mm-dd"), true)
})

test("a date the server sends with a midnight UTC time is shown as that day in every time zone (QA, INI-777 row 3)", () => {
	inEveryTimeZone((timeZone) => {
		for (const laravelDate of ["2026-11-10T00:00:00.000000Z", "2026-11-10T00:00:00Z", "2026-11-10T00:00:00+00:00"]) {
			const shown = toInternalValue(laravelDate, mode(), "d M yy") as Date
			assert.equal(dateToIso(shown), "2026-11-10", `${laravelDate} in ${timeZone}`)
			assert.equal(formatPickerDate(shown, "d M yy"), "10 Nov 2026", `${laravelDate} in ${timeZone}`)
			assert.equal(dateToIso(isoDayToDate(laravelDate)), "2026-11-10", `${laravelDate} in ${timeZone}`)
		}
		const range = toInternalValue(["2026-11-10T00:00:00.000000Z", "2026-11-12T00:00:00.000000Z"] as never, mode({ selectionMode: "range" }), "d M yy") as Date[]
		assert.deepEqual(range.map(dateToIso), ["2026-11-10", "2026-11-12"], timeZone)
	})
})

test("a picker with a time keeps the exact moment the server sent", () => {
	inEveryTimeZone((timeZone) => {
		const sent = "2026-11-10T09:30:00.000000Z"
		const shown = toInternalValue(sent, mode({ showTime: true }), "d M yy") as Date
		assert.equal(shown.toISOString(), "2026-11-10T09:30:00.000Z", timeZone)
	})
})

test("a typed range is read as start and end days in every time zone (QA, INI-777 row 8)", () => {
	const range = mode({ selectionMode: "range" })
	inEveryTimeZone((timeZone) => {
		const typed = parseTypedModel("2026-03-10 - 2026-03-20", range, "yy-mm-dd") as Date[]
		assert.deepEqual(typed.map(dateToIso), ["2026-03-10", "2026-03-20"], timeZone)
		const open = parseTypedModel("10 Mar 2026 -", range, "d M yy") as (Date | null)[]
		assert.deepEqual(open.map((date) => dateToIso(date)), ["2026-03-10", null], timeZone)
		const months = parseTypedModel("02/2026 - 04/2026", mode({ selectionMode: "range", view: "month" }), "mm/yy") as Date[]
		assert.deepEqual(months.map(dateToIso), ["2026-02-01", "2026-04-01"], timeZone)
	})
	assert.equal(parseTypedModel("", range, "yy-mm-dd"), null)
	assert.equal(parseTypedModel("2026-03-20 - 2026-03-10", range, "yy-mm-dd"), undefined)
	assert.equal(parseTypedModel("2026-03-10 - 2026-13-40", range, "yy-mm-dd"), undefined)
	assert.equal(parseTypedModel("2026-03-10 - 2026-03-12 - 2026-03-14", range, "yy-mm-dd"), undefined)
})

test("several typed dates are read as a list, also when the format has a comma", () => {
	const multiple = mode({ selectionMode: "multiple" })
	assert.deepEqual((parseTypedModel("2026-03-10, 2026-03-12", multiple, "yy-mm-dd") as Date[]).map(dateToIso), ["2026-03-10", "2026-03-12"])
	assert.deepEqual((parseTypedModel("Mar 10, 2026, Mar 12, 2026", multiple, "M d, yy") as Date[]).map(dateToIso), ["2026-03-10", "2026-03-12"])
	assert.equal(parseTypedModel("2026-03-10, nonsense", multiple, "yy-mm-dd"), undefined)
})

test("a typed date outside the minimum, maximum or disabled dates is refused", () => {
	const limits = { minDate: new Date(2026, 2, 5, 15), maxDate: new Date(2026, 2, 25), disabledDates: [new Date(2026, 2, 15)], disabledDays: [0] }
	const range = mode({ selectionMode: "range" })
	assert.deepEqual((parseTypedModel("2026-03-05 - 2026-03-25", range, "yy-mm-dd", limits) as Date[]).map(dateToIso), ["2026-03-05", "2026-03-25"])
	assert.equal(parseTypedModel("2026-03-04 - 2026-03-10", range, "yy-mm-dd", limits), undefined)
	assert.equal(parseTypedModel("2026-03-10 - 2026-03-26", range, "yy-mm-dd", limits), undefined)
	assert.equal(parseTypedModel("2026-03-15 - 2026-03-20", range, "yy-mm-dd", limits), undefined)
	assert.equal(parseTypedModel("2026-03-08 - 2026-03-20", range, "yy-mm-dd", limits), undefined)
	assert.equal(isAllowedDate(new Date(2026, 2, 1), mode({ view: "month" }), limits), true)
	assert.equal(isAllowedDate(new Date(2026, 1, 1), mode({ view: "month" }), limits), false)
})

test("a day typed without a time takes the start time of an empty field and keeps the time already set", () => {
	const withTime = mode({ showTime: true })
	const typed = (text: string, base: Date | null, startTime?: { hours: number; minutes: number }) =>
		formatPickerValue(parsePickerValue(text, withTime, "dd/mm/yy", base, undefined, startTime) as Date, withTime, "dd/mm/yy")
	const endOfDay = { hours: 23, minutes: 59 }

	assert.equal(typed("03/01/2027", null, endOfDay), "03/01/2027 23:59")
	assert.equal(typed("03/01/2027", new Date(2027, 0, 4, 8, 30), endOfDay), "03/01/2027 08:30")
	assert.equal(typed("03/01/2027 12:15", new Date(2027, 0, 4, 8, 30), endOfDay), "03/01/2027 12:15")
	assert.equal(typed("03/01/2027", new Date(2027, 0, 4, 8, 30)), "03/01/2027 00:00")
	assert.deepEqual(parseTypedModel("03/01/2027", withTime, "dd/mm/yy", {}, undefined, null, endOfDay), new Date(2027, 0, 3, 23, 59))
	assert.deepEqual(parseTypedModel("03/01/2027", withTime, "dd/mm/yy", {}, undefined, new Date(2027, 0, 4, 8, 30), endOfDay), new Date(2027, 0, 3, 8, 30))
})
