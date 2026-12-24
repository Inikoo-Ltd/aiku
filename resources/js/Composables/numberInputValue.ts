export type NumberInputRoundingMode = "ceil" | "floor" | "expand" | "trunc" | "halfCeil" | "halfFloor" | "halfExpand" | "halfTrunc" | "halfEven"

export type NumberInputOptions = {
	locale?: string
	localeMatcher?: "lookup" | "best fit"
	mode?: "decimal" | "currency"
	currency?: string
	currencyDisplay?: "symbol" | "narrowSymbol" | "code" | "name"
	useGrouping?: boolean
	minFractionDigits?: number
	maxFractionDigits?: number
	roundingMode?: NumberInputRoundingMode
	prefix?: string | null
	suffix?: string | null
	format?: boolean
}

export type NumberInputBounds = {
	min?: number | null
	max?: number | null
	allowEmpty?: boolean
}

export type InputNumberInputEvent = {
	originalEvent: Event
	value: number | null
	formattedValue: string
}

export type InputNumberBlurEvent = {
	originalEvent: Event
	value: string
}

type LocaleSymbols = {
	decimal: string
	group: string
}

const formatters = new Map<string, Intl.NumberFormat>()

const cachedFormatter = (locale: string | undefined, options: Intl.NumberFormatOptions): Intl.NumberFormat => {
	const key = `${locale ?? ""}|${JSON.stringify(options)}`
	let formatter = formatters.get(key)

	if (!formatter) {
		formatter = new Intl.NumberFormat(locale, options)
		formatters.set(key, formatter)
	}

	return formatter
}

const isCurrencyMode = (options: NumberInputOptions): boolean => options.mode === "currency" && !!options.currency

export const numberFormatter = (options: NumberInputOptions): Intl.NumberFormat => {
	const intlOptions: Intl.NumberFormatOptions = {
		localeMatcher: options.localeMatcher,
		style: isCurrencyMode(options) ? "currency" : "decimal",
		currency: isCurrencyMode(options) ? options.currency : undefined,
		currencyDisplay: isCurrencyMode(options) ? options.currencyDisplay : undefined,
		useGrouping: options.useGrouping ?? true,
		minimumFractionDigits: options.minFractionDigits ?? undefined,
		maximumFractionDigits: options.maxFractionDigits ?? undefined,
		roundingMode: options.roundingMode ?? "halfExpand",
	} as Intl.NumberFormatOptions

	try {
		return cachedFormatter(options.locale, intlOptions)
	} catch {
		return cachedFormatter(options.locale, { ...intlOptions, style: "decimal", currency: undefined, currencyDisplay: undefined, minimumFractionDigits: undefined })
	}
}

export const fractionDigits = (options: NumberInputOptions): { min: number; max: number } => {
	const resolved = numberFormatter(options).resolvedOptions()

	return { min: resolved.minimumFractionDigits ?? 0, max: resolved.maximumFractionDigits ?? 0 }
}

export const typeableFractionDigits = (options: NumberInputOptions): number => {
	const decimalsAsked = isCurrencyMode(options) || (options.maxFractionDigits ?? 0) > 0 || (options.minFractionDigits ?? 0) > 0

	return decimalsAsked ? fractionDigits(options).max : 0
}

export const localeSymbols = (locale: string | undefined): LocaleSymbols => {
	const parts = cachedFormatter(locale, { useGrouping: true, minimumFractionDigits: 1 }).formatToParts(12345.6)

	return {
		decimal: parts.find((part) => part.type === "decimal")?.value ?? ".",
		group: parts.find((part) => part.type === "group")?.value ?? ",",
	}
}

export const roundNumber = (value: number, digits: number, roundingMode: NumberInputRoundingMode = "halfExpand"): number => {
	const text = cachedFormatter("en-US", { useGrouping: false, maximumFractionDigits: digits, roundingMode } as Intl.NumberFormatOptions).format(value)

	return Number(text)
}

export const clampNumber = (value: number | null, bounds: NumberInputBounds): number | null => {
	if (value === null || Number.isNaN(value)) {
		return null
	}
	if (bounds.min != null && value < bounds.min) {
		return bounds.min
	}
	if (bounds.max != null && value > bounds.max) {
		return bounds.max
	}

	return value
}

export const emptyAs = (value: number | null, bounds: NumberInputBounds): number | null => {
	if (value === null && bounds.allowEmpty === false) {
		return 0
	}

	return value
}

export const toNumberOrNull = (value: unknown): number | null => {
	if (typeof value === "number") {
		return Number.isFinite(value) ? value : null
	}
	if (typeof value === "string" && value.trim() !== "" && Number.isFinite(Number(value))) {
		return Number(value)
	}

	return null
}

export const formatNumber = (value: unknown, options: NumberInputOptions): string => {
	const number = toNumberOrNull(value)

	if (number === null) {
		return ""
	}
	if (options.format === false) {
		return String(number)
	}

	return `${options.prefix ?? ""}${numberFormatter(options).format(number)}${options.suffix ?? ""}`
}

export const editableNumber = (value: unknown, options: NumberInputOptions): string => {
	const number = toNumberOrNull(value)

	if (number === null) {
		return ""
	}

	const digits = typeableFractionDigits(options)
	const text = cachedFormatter("en-US", {
		useGrouping: false,
		minimumFractionDigits: Math.min(fractionDigits(options).min, digits),
		maximumFractionDigits: digits,
		roundingMode: options.roundingMode ?? "halfExpand",
	} as Intl.NumberFormatOptions).format(number)

	return text.replace(".", localeSymbols(options.locale).decimal)
}

const MINUS_SIGNS = /[-\u2212\u2012\u2013\uFE63\uFF0D]/

const DIGITS_AFTER_A_THOUSANDS_SIGN = 3

const isOtherDecimalSign = (char: string, symbols: LocaleSymbols): boolean => (char === "." || char === ",") && char !== symbols.decimal && char !== symbols.group

export const normaliseTypedNumber = (text: string, caret: number, options: NumberInputOptions, allowMinus: boolean): { text: string; caret: number } => {
	const symbols = localeSymbols(options.locale)
	const maxDigits = typeableFractionDigits(options)
	const otherSigns = [...text].filter((char) => isOtherDecimalSign(char, symbols)).length
	const keepsOtherSign = maxDigits > 0 && otherSigns === 1 && !text.includes(symbols.decimal)
	const digitsAfterOtherSign = Math.max(maxDigits, DIGITS_AFTER_A_THOUSANDS_SIGN)
	let output = ""
	let outputCaret = 0
	let hasDecimal = false
	let fractionLength = 0
	let fractionLimit = maxDigits

	for (let index = 0; index < text.length; index++) {
		const char = text[index]
		let kept = ""

		if (/\d/.test(char)) {
			if (!hasDecimal || fractionLength < fractionLimit) {
				kept = char
				fractionLength += hasDecimal ? 1 : 0
			}
		} else if (MINUS_SIGNS.test(char)) {
			if (allowMinus && output === "") {
				kept = "-"
			}
		} else if (char === symbols.decimal) {
			if (maxDigits > 0 && !hasDecimal) {
				kept = symbols.decimal
				hasDecimal = true
			}
		} else if (isOtherDecimalSign(char, symbols) && keepsOtherSign) {
			kept = char
			hasDecimal = true
			fractionLimit = digitsAfterOtherSign
		}

		output += kept
		if (index < caret) {
			outputCaret += kept.length
		}
	}

	return { text: output, caret: outputCaret }
}

export const parseTypedNumber = (text: string, options: NumberInputOptions): number | null => {
	const symbols = localeSymbols(options.locale)
	const maxDigits = typeableFractionDigits(options)
	const otherSign = [...text].find((char) => isOtherDecimalSign(char, symbols))
	let plain = text.replace(symbols.decimal, ".")

	if (otherSign) {
		const digitsAfter = text.length - text.indexOf(otherSign) - 1
		const isThousandsSign = maxDigits < DIGITS_AFTER_A_THOUSANDS_SIGN && digitsAfter === DIGITS_AFTER_A_THOUSANDS_SIGN
		plain = text.replace(otherSign, isThousandsSign ? "" : ".")
	}

	if (plain === "" || plain === "-" || plain === "." || plain === "-.") {
		return null
	}

	const number = Number(plain)

	if (!Number.isFinite(number)) {
		return null
	}

	return otherSign ? roundNumber(number, maxDigits, options.roundingMode) : number
}

export const parsePastedNumber = (text: string, locale: string | undefined): number | null => {
	const firstDigit = text.search(/\d/)

	if (firstDigit < 0) {
		return null
	}

	const isNegative = MINUS_SIGNS.test(text.slice(0, firstDigit)) || /\(\s*[^\d)]*$/.test(text.slice(0, firstDigit))
	const run = text.slice(firstDigit).match(/^\d(?:\d|[.,'’]\d|[ \u00a0\u202f](?=\d{3}(?!\d)))*/)

	if (!run) {
		return null
	}

	const startsWithSeparator = /[.,]/.test(text[firstDigit - 1] ?? "") && !/\d/.test(text[firstDigit - 2] ?? "")
	const digits = (startsWithSeparator ? "0." : "") + run[0].replace(/[ \u00a0\u202f'’]/g, "")
	const separators = digits.match(/[.,]/g) ?? []
	let integerPart = digits
	let fractionPart = ""

	if (separators.length > 0) {
		const last = Math.max(digits.lastIndexOf("."), digits.lastIndexOf(","))
		const separator = digits[last]
		const before = digits.slice(0, last)
		const after = digits.slice(last + 1)
		const mixed = new Set(separators).size > 1
		const repeated = separators.filter((item) => item === separator).length > 1
		const looksLikeThousands = after.length === 3 && !/^0*$/.test(before)
		const isDecimal = mixed || (!repeated && (separator === localeSymbols(locale).decimal || !looksLikeThousands))

		if (isDecimal) {
			integerPart = before
			fractionPart = after
		}
	}

	const number = Number(`${integerPart.replace(/[.,]/g, "") || "0"}.${fractionPart || "0"}`)

	if (!Number.isFinite(number)) {
		return null
	}

	return isNegative ? -number : number
}

export const addWithPrecision = (base: number, increment: number): number => {
	const decimals = (value: number) => (String(value).includes(".") ? String(value).split(".")[1].length : 0)
	const precision = Math.pow(10, Math.max(decimals(base), decimals(increment)))

	return Math.round((base + increment) * precision) / precision
}

export const steppedNumber = (current: number | null, step: number, direction: 1 | -1, bounds: NumberInputBounds): number | null => {
	return clampNumber(addWithPrecision(current ?? 0, step * direction), bounds)
}

export const committedNumber = (text: string, options: NumberInputOptions, bounds: NumberInputBounds): number | null => {
	return emptyAs(clampNumber(parseTypedNumber(text, options), bounds), bounds)
}

export const typedNumberWhileEditing = (text: string, options: NumberInputOptions, bounds: NumberInputBounds): number | null => {
	return emptyAs(clampNumber(parseTypedNumber(text, options), { max: bounds.max }), bounds)
}
