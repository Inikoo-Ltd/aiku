export type DateSelectionMode = "single" | "multiple" | "range"
export type DateView = "date" | "month" | "year"
export type HourFormat = "12" | "24"

export type DatePickerMode = {
	selectionMode: DateSelectionMode
	view: DateView
	timeOnly: boolean
	showTime: boolean
	showSeconds: boolean
	hourFormat: HourFormat
}

export type DatePickerNames = {
	monthNames: string[]
	monthNamesShort: string[]
	dayNames: string[]
	dayNamesShort: string[]
}

export type MonthValue = { month: number; year: number }
export type PickerStartTime = { hours: number; minutes: number }
export type TimeValue = { hours: number; minutes: number; seconds: number }

export type DatePickerModel = Date | (Date | null)[] | string | null | undefined

export const DEFAULT_DATE_FORMAT = "mm/dd/yy"

const namesCache = new Map<string, DatePickerNames>()

export const datePickerNames = (locale = "en-US"): DatePickerNames => {
	const cached = namesCache.get(locale)
	if (cached) {
		return cached
	}
	const monthName = (index: number, month: "long" | "short") => new Date(2000, index, 1).toLocaleDateString(locale, { month })
	const dayName = (index: number, weekday: "long" | "short") => new Date(2000, 0, 2 + index).toLocaleDateString(locale, { weekday })
	const names = {
		monthNames: Array.from({ length: 12 }, (_, index) => monthName(index, "long")),
		monthNamesShort: Array.from({ length: 12 }, (_, index) => monthName(index, "short")),
		dayNames: Array.from({ length: 7 }, (_, index) => dayName(index, "long")),
		dayNamesShort: Array.from({ length: 7 }, (_, index) => dayName(index, "short")),
	}
	namesCache.set(locale, names)
	return names
}

const pad = (value: number, length = 2) => String(value).padStart(length, "0")

export const startOfLocalDay = (date: Date): Date => new Date(date.getFullYear(), date.getMonth(), date.getDate())

export const isValidDate = (value: unknown): value is Date => value instanceof Date && !Number.isNaN(value.getTime())

const dayOfYear = (date: Date): number => Math.round((startOfLocalDay(date).getTime() - new Date(date.getFullYear(), 0, 1).getTime()) / 86_400_000) + 1

export const formatPickerDate = (date: Date, pattern: string, names: DatePickerNames = datePickerNames()): string => {
	let output = ""
	let literal = false
	for (let index = 0; index < pattern.length; index++) {
		const char = pattern[index]
		const repeats = (match: string) => {
			const doubled = pattern[index + 1] === match
			if (doubled) {
				index++
			}
			return doubled
		}
		if (literal) {
			if (char === "'" && pattern[index + 1] !== "'") {
				literal = false
			} else if (char === "'") {
				output += "'"
				index++
			} else {
				output += char
			}
			continue
		}
		switch (char) {
			case "d":
				output += repeats("d") ? pad(date.getDate()) : String(date.getDate())
				break
			case "D":
				output += repeats("D") ? names.dayNames[date.getDay()] : names.dayNamesShort[date.getDay()]
				break
			case "o":
				output += repeats("o") ? pad(dayOfYear(date), 3) : String(dayOfYear(date))
				break
			case "m":
				output += repeats("m") ? pad(date.getMonth() + 1) : String(date.getMonth() + 1)
				break
			case "M":
				output += repeats("M") ? names.monthNames[date.getMonth()] : names.monthNamesShort[date.getMonth()]
				break
			case "y":
				output += repeats("y") ? String(date.getFullYear()) : pad(date.getFullYear() % 100)
				break
			case "@":
				output += String(date.getTime())
				break
			case "!":
				output += String(date.getTime() * 10_000 + 621_355_968_000_000_000)
				break
			case "'":
				if (pattern[index + 1] === "'") {
					output += "'"
					index++
				} else {
					literal = true
				}
				break
			default:
				output += char
		}
	}
	return output
}

export const parsePickerDate = (text: string, pattern: string, names: DatePickerNames = datePickerNames()): Date | null => {
	const value = text.trim()
	if (!value) {
		return null
	}
	let position = 0
	let year: number | null = null
	let month: number | null = null
	let day: number | null = null
	let ordinal: number | null = null

	const readNumber = (maxLength: number): number | null => {
		const match = value.slice(position).match(new RegExp(`^\\d{1,${maxLength}}`))
		if (!match) {
			return null
		}
		position += match[0].length
		return Number(match[0])
	}
	const readName = (list: string[]): number | null => {
		const rest = value.slice(position).toLowerCase()
		const ordered = list.map((name, index) => ({ name: name.toLowerCase(), index })).sort((first, second) => second.name.length - first.name.length)
		const found = ordered.find(({ name }) => rest.startsWith(name))
		if (!found) {
			return null
		}
		position += found.name.length
		return found.index
	}

	let literal = false
	for (let index = 0; index < pattern.length; index++) {
		const char = pattern[index]
		const doubled = pattern[index + 1] === char
		if (literal) {
			if (char === "'" && !doubled) {
				literal = false
				continue
			}
			if (char === "'") {
				index++
			}
			if (value[position] !== char) {
				return null
			}
			position++
			continue
		}
		switch (char) {
			case "d":
				day = readNumber(2)
				if (doubled) index++
				break
			case "D":
				if (readName(doubled ? names.dayNames : names.dayNamesShort) === null) return null
				if (doubled) index++
				break
			case "o":
				ordinal = readNumber(3)
				if (doubled) index++
				break
			case "m":
				month = readNumber(2)
				if (month !== null) month -= 1
				if (doubled) index++
				break
			case "M":
				month = readName(doubled ? names.monthNames : names.monthNamesShort)
				if (doubled) index++
				break
			case "y": {
				const digits = readNumber(doubled ? 4 : 2)
				if (digits !== null) {
					year = doubled || digits >= 100 ? digits : 2000 + digits - (2000 + digits > new Date().getFullYear() + 10 ? 100 : 0)
				}
				if (doubled) index++
				break
			}
			case "@": {
				const stamp = value.slice(position).match(/^-?\d+/)
				if (!stamp) return null
				position += stamp[0].length
				const fromStamp = new Date(Number(stamp[0]))
				year = fromStamp.getFullYear()
				month = fromStamp.getMonth()
				day = fromStamp.getDate()
				break
			}
			case "'":
				if (doubled) {
					if (value[position] !== "'") return null
					position++
					index++
				} else {
					literal = true
				}
				break
			default:
				if (value[position] !== char) {
					return null
				}
				position++
		}
		if ((char === "d" && day === null) || (char === "m" && month === null) || (char === "M" && month === null) || (char === "y" && year === null) || (char === "o" && ordinal === null)) {
			return null
		}
	}
	if (position !== value.length) {
		return null
	}

	const resolvedYear = year ?? new Date().getFullYear()
	if (ordinal !== null) {
		const fromOrdinal = new Date(resolvedYear, 0, ordinal)
		month = fromOrdinal.getMonth()
		day = fromOrdinal.getDate()
	}
	const resolvedMonth = month ?? 0
	const resolvedDay = day ?? 1
	const date = new Date(resolvedYear, resolvedMonth, resolvedDay)
	if (date.getFullYear() !== resolvedYear || date.getMonth() !== resolvedMonth || date.getDate() !== resolvedDay) {
		return null
	}
	return date
}

export const formatPickerTime = (date: Date, hourFormat: HourFormat = "24", showSeconds = false): string => {
	const hours = date.getHours()
	const displayHours = hourFormat === "12" ? (hours % 12 === 0 ? 12 : hours % 12) : hours
	const seconds = showSeconds ? `:${pad(date.getSeconds())}` : ""
	const meridiem = hourFormat === "12" ? (hours < 12 ? " AM" : " PM") : ""
	return `${pad(displayHours)}:${pad(date.getMinutes())}${seconds}${meridiem}`
}

export const parsePickerTime = (text: string, base: Date | null, hourFormat: HourFormat = "24"): Date | null => {
	const match = text.trim().match(/^(\d{1,2}):(\d{2})(?::(\d{2}))?\s*([AaPp][Mm])?$/)
	if (!match) {
		return null
	}
	let hours = Number(match[1])
	const minutes = Number(match[2])
	const seconds = match[3] ? Number(match[3]) : 0
	const meridiem = match[4]?.toUpperCase()
	if (hourFormat === "12" || meridiem) {
		if (hours < 1 || hours > 12) return null
		if (meridiem === "PM" && hours !== 12) hours += 12
		if (meridiem !== "PM" && hours === 12) hours = 0
	}
	if (hours > 23 || minutes > 59 || seconds > 59) {
		return null
	}
	const day = base ?? new Date()
	return new Date(day.getFullYear(), day.getMonth(), day.getDate(), hours, minutes, seconds)
}

export const formatPickerValue = (date: Date, mode: DatePickerMode, dateFormat: string, names?: DatePickerNames): string => {
	if (mode.timeOnly) {
		return formatPickerTime(date, mode.hourFormat, mode.showSeconds)
	}
	const day = formatPickerDate(date, dateFormat, names)
	return mode.showTime ? `${day} ${formatPickerTime(date, mode.hourFormat, mode.showSeconds)}` : day
}

export const parsePickerValue = (text: string, mode: DatePickerMode, dateFormat: string, base: Date | null = null, names?: DatePickerNames, startTime?: PickerStartTime): Date | null => {
	const value = text.trim()
	if (mode.timeOnly) {
		return parsePickerTime(value, base, mode.hourFormat)
	}
	if (!mode.showTime) {
		return parsePickerDate(value, dateFormat, names)
	}
	const timeMatch = value.match(/\s+(\d{1,2}:\d{2}(?::\d{2})?(?:\s*[AaPp][Mm])?)$/)
	if (!timeMatch) {
		const typedDay = parsePickerDate(value, dateFormat, names)
		if (typedDay && startTime) {
			typedDay.setHours(base?.getHours() ?? startTime.hours, base?.getMinutes() ?? startTime.minutes)
		}
		return typedDay
	}
	const day = parsePickerDate(value.slice(0, timeMatch.index), dateFormat, names)
	return day ? parsePickerTime(timeMatch[1], day, mode.hourFormat) : null
}

export const isoToDate = (iso: string | null | undefined): Date | null => {
	if (!iso) {
		return null
	}
	const dayOnly = iso.match(/^(\d{4})-(\d{2})-(\d{2})$/)
	if (dayOnly) {
		return new Date(Number(dayOnly[1]), Number(dayOnly[2]) - 1, Number(dayOnly[3]))
	}
	const parsed = new Date(iso)
	return isValidDate(parsed) ? parsed : null
}

export const isoDayToDate = (iso: string | null | undefined): Date | null => isoToDate(iso?.match(/^\d{4}-\d{2}-\d{2}/)?.[0] ?? iso)

export const dateToIso = (date: Date | null | undefined): string | null => (isValidDate(date) ? `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}` : null)

const readIncomingDate = (value: unknown, mode: DatePickerMode, dateFormat: string): Date | null => {
	if (isValidDate(value)) {
		return value
	}
	if (typeof value === "string" && value) {
		return parsePickerValue(value, mode, dateFormat) ?? (mode.timeOnly || mode.showTime ? isoToDate(value) : isoDayToDate(value))
	}
	if (typeof value === "number") {
		return new Date(value)
	}
	return null
}

export const readModelDates = (value: DatePickerModel, mode: DatePickerMode, dateFormat: string): (Date | null)[] => {
	if (Array.isArray(value)) {
		return value.map((item) => readIncomingDate(item, mode, dateFormat))
	}
	const single = readIncomingDate(value, mode, dateFormat)
	return single ? [single] : []
}

const toMonthValue = (date: Date): MonthValue => ({ month: date.getMonth(), year: date.getFullYear() })
const toTimeValue = (date: Date): TimeValue => ({ hours: date.getHours(), minutes: date.getMinutes(), seconds: date.getSeconds() })

export type InternalPickerValue = Date | Date[] | MonthValue | MonthValue[] | number | number[] | TimeValue | TimeValue[] | null

export const toInternalValue = (value: DatePickerModel, mode: DatePickerMode, dateFormat: string): InternalPickerValue => {
	const dates = readModelDates(value, mode, dateFormat)
	const present = dates.filter(isValidDate)
	if (!present.length) {
		return null
	}
	const convert = (date: Date) => {
		if (mode.timeOnly) return toTimeValue(date)
		if (mode.view === "month") return toMonthValue(date)
		if (mode.view === "year") return date.getFullYear()
		return date
	}
	if (mode.selectionMode === "single") {
		return convert(present[0]) as InternalPickerValue
	}
	return present.map(convert) as InternalPickerValue
}

const settle = (date: Date, mode: DatePickerMode): Date => {
	if (mode.view === "month") {
		return new Date(date.getFullYear(), date.getMonth(), 1)
	}
	if (mode.view === "year") {
		return new Date(date.getFullYear(), 0, 1)
	}
	if (mode.timeOnly || mode.showTime) {
		const settled = new Date(date)
		settled.setMilliseconds(0)
		if (!mode.showSeconds) {
			settled.setSeconds(0)
		}
		return settled
	}
	return startOfLocalDay(date)
}

const readInternalItem = (item: unknown, mode: DatePickerMode, base: Date | null): Date | null => {
	if (item === null || item === undefined) {
		return null
	}
	if (isValidDate(item)) {
		return settle(item, mode)
	}
	if (typeof item === "number") {
		return new Date(item, 0, 1)
	}
	if (typeof item === "object" && "month" in item && "year" in item) {
		const { month, year } = item as MonthValue
		return new Date(Number(year), Number(month), 1)
	}
	if (typeof item === "object" && "hours" in item) {
		const { hours, minutes, seconds } = item as TimeValue
		const day = base ?? new Date()
		return settle(new Date(day.getFullYear(), day.getMonth(), day.getDate(), Number(hours), Number(minutes ?? 0), Number(seconds ?? 0)), mode)
	}
	return null
}

export const fromInternalValue = (internal: unknown, mode: DatePickerMode, previous: DatePickerModel, dateFormat: string): Date | (Date | null)[] | null => {
	const previousDates = readModelDates(previous, mode, dateFormat)
	if (internal === null || internal === undefined) {
		return null
	}
	if (mode.selectionMode === "single") {
		const item = Array.isArray(internal) ? internal[0] : internal
		return readInternalItem(item, mode, previousDates[0] ?? null)
	}
	const items = Array.isArray(internal) ? internal : [internal]
	const dates = items.map((item, index) => readInternalItem(item, mode, previousDates[index] ?? null))
	if (mode.selectionMode === "range") {
		return [dates[0] ?? null, dates[1] ?? null]
	}
	return dates.filter(isValidDate)
}

export type DateLimits = {
	minDate?: Date | null
	maxDate?: Date | null
	disabledDates?: Date[] | null
	disabledDays?: number[] | null
}

export const RANGE_SEPARATOR = " - "
export const MULTIPLE_SEPARATOR = ", "

const periodStart = (date: Date, mode: DatePickerMode): number => {
	if (mode.view === "month") {
		return new Date(date.getFullYear(), date.getMonth(), 1).getTime()
	}
	if (mode.view === "year") {
		return new Date(date.getFullYear(), 0, 1).getTime()
	}
	return startOfLocalDay(date).getTime()
}

export const isAllowedDate = (date: Date, mode: DatePickerMode, limits: DateLimits = {}): boolean => {
	if (mode.timeOnly) {
		return true
	}
	const period = periodStart(date, mode)
	if (limits.minDate && period < periodStart(limits.minDate, mode)) {
		return false
	}
	if (limits.maxDate && period > periodStart(limits.maxDate, mode)) {
		return false
	}
	if (mode.view !== "date") {
		return true
	}
	if (limits.disabledDates?.some((disabled) => isValidDate(disabled) && startOfLocalDay(disabled).getTime() === period)) {
		return false
	}
	return !limits.disabledDays?.includes(date.getDay())
}

const splitMultipleText = (text: string, readOne: (part: string) => Date | null): Date[] | undefined => {
	const dates: Date[] = []
	let pending = ""
	for (const piece of text.split(MULTIPLE_SEPARATOR)) {
		pending = pending ? `${pending}${MULTIPLE_SEPARATOR}${piece}` : piece
		const date = readOne(pending)
		if (date) {
			dates.push(date)
			pending = ""
		}
	}
	return pending.trim() ? undefined : dates
}

export const parseTypedModel = (
	text: string,
	mode: DatePickerMode,
	dateFormat: string,
	limits: DateLimits = {},
	names?: DatePickerNames,
	base: Date | null = null,
	startTime?: PickerStartTime,
): Date | (Date | null)[] | null | undefined => {
	const value = text.trim()
	if (!value) {
		return null
	}
	const readOne = (part: string): Date | null => {
		const date = parsePickerValue(part, mode, dateFormat, base, names, startTime)
		return date && isAllowedDate(date, mode, limits) ? settle(date, mode) : null
	}
	if (mode.selectionMode === "single") {
		return readOne(value) ?? undefined
	}
	if (mode.selectionMode === "multiple") {
		return splitMultipleText(value, readOne)
	}
	const parts = value.split(/\s+-\s+|\s+-$/).map((part) => part.trim())
	if (parts.length > 2) {
		return undefined
	}
	const start = readOne(parts[0])
	if (!start) {
		return undefined
	}
	if (!parts[1]) {
		return [start, null]
	}
	const end = readOne(parts[1])
	if (!end || end.getTime() < start.getTime()) {
		return undefined
	}
	return [start, end]
}

export const latestPickedDate =(next: Date | (Date | null)[] | null, previous: DatePickerModel, mode: DatePickerMode, dateFormat: string): Date | null => {
	if (!Array.isArray(next)) {
		return next
	}
	const before = readModelDates(previous, mode, dateFormat).filter(isValidDate).map((date) => date.getTime())
	const added = next.filter(isValidDate).find((date) => !before.includes(date.getTime()))
	return added ?? next.filter(isValidDate).at(-1) ?? null
}

export const isSameModelValue = (next: DatePickerModel, current: DatePickerModel, mode: DatePickerMode, dateFormat: string): boolean => {
	const times = (value: DatePickerModel) => readModelDates(value, mode, dateFormat).map((date) => (isValidDate(date) ? date.getTime() : null))
	const nextTimes = times(next)
	const currentTimes = times(current)
	const length = Math.max(nextTimes.length, currentTimes.length)
	return Array.from({ length }, (_, index) => (nextTimes[index] ?? null) === (currentTimes[index] ?? null)).every(Boolean)
}
