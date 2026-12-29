export type NumberInputRoundingMode = "ceil" | "floor" | "expand" | "trunc" | "halfCeil" | "halfFloor" | "halfExpand" | "halfTrunc" | "halfEven"

export interface NumberInputOptions {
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
	anyDecimalSign?: boolean
}

export interface NumberAffixes {
	prefix: string
	suffix: string
}

export interface NumberInputBounds {
	min?: number | null
	max?: number | null
	allowEmpty?: boolean
}

export interface InputNumberInputEvent {
	originalEvent: Event
	value: number | null
	formattedValue: string
}

export interface InputNumberBlurEvent {
	originalEvent: Event
	value: string
}

interface LocaleSymbols {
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

const styleOptions = (options: NumberInputOptions): Intl.NumberFormatOptions => {
	if (isCurrencyMode(options)) {
		return { style: "currency", currency: options.currency, currencyDisplay: options.currencyDisplay }
	}

	return { style: "decimal", currency: undefined, currencyDisplay: undefined }
}

export const numberFormatter = (options: NumberInputOptions): Intl.NumberFormat => {
	const intlOptions: Intl.NumberFormatOptions = {
		localeMatcher: options.localeMatcher,
		...styleOptions(options),
		useGrouping: options.useGrouping ?? true,
		minimumFractionDigits: options.minFractionDigits,
		maximumFractionDigits: options.maxFractionDigits,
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

export const numberAffixes = (options: NumberInputOptions): NumberAffixes => {
	if (options.format === false) {
		return { prefix: "", suffix: "" }
	}

	const parts = numberFormatter(options).formatToParts(1)
	const types = parts.map((part) => part.type)
	const first = types.indexOf("integer")
	const last = Math.max(types.lastIndexOf("integer"), types.lastIndexOf("fraction"))
	const joined = (from: number, to?: number) => parts.slice(from, to).map((part) => part.value).join("")

	return {
		prefix: (options.prefix ?? "") + joined(0, first),
		suffix: joined(last + 1) + (options.suffix ?? ""),
	}
}

const withoutAffixes = (text: string, affixes: NumberAffixes): string => {
	const start = text.startsWith(affixes.prefix) ? affixes.prefix.length : 0
	const end = text.endsWith(affixes.suffix) ? text.length - affixes.suffix.length : text.length

	return text.slice(start, end)
}

export const editInsideAffixes = (previous: string, next: string, caret: number, affixes: NumberAffixes): { text: string; caret: number } => {
	const tail = next.slice(caret)

	if (previous === "" || !previous.endsWith(tail)) {
		const text = withoutAffixes(next, affixes)

		return { text, caret: Math.min(Math.max(caret - (next.startsWith(affixes.prefix) ? affixes.prefix.length : 0), 0), text.length) }
	}

	const low = affixes.prefix.length
	const high = previous.length - affixes.suffix.length
	const number = previous.slice(low, high)
	const removedEnd = previous.length - tail.length
	const limit = Math.min(caret, removedEnd)
	let start = 0

	while (start < limit && previous.charAt(start) === next.charAt(start)) {
		start++
	}

	const inNumber = (index: number) => Math.min(Math.max(index, low), high) - low
	const inserted = next.slice(start, caret)

	return {
		text: number.slice(0, inNumber(start)) + inserted + number.slice(inNumber(removedEnd)),
		caret: inNumber(start) + inserted.length,
	}
}

const MINUS_SIGNS = /[-\u2212\u2012\u2013\uFE63\uFF0D]/

const DIGITS_AFTER_A_THOUSANDS_SIGN = 3

const isOtherDecimalSign = (char: string, symbols: LocaleSymbols): boolean => (char === "." || char === ",") && char !== symbols.decimal && char !== symbols.group

interface TypedNumberRules {
	symbols: LocaleSymbols
	maxDigits: number
	allowMinus: boolean
	keepsOtherSign: boolean
	digitsAfterOtherSign: number
}

interface TypedNumberState {
	output: string
	hasDecimal: boolean
	fractionLength: number
	fractionLimit: number
}

const keptDigit = (char: string, state: TypedNumberState): string => {
	if (!state.hasDecimal) {
		return char
	}
	if (state.fractionLength >= state.fractionLimit) {
		return ""
	}
	state.fractionLength++

	return char
}

const startDecimal = (sign: string, state: TypedNumberState): string => {
	state.hasDecimal = true

	return sign
}

const isGroupSignAfterZero = (char: string, state: TypedNumberState, rules: TypedNumberRules): boolean =>
	char === rules.symbols.group && /[.,]/.test(char) && rules.maxDigits > 0 && !state.hasDecimal && /^-?0+$/.test(state.output)

const keptSeparator = (char: string, state: TypedNumberState, rules: TypedNumberRules): string => {
	if (char === rules.symbols.decimal) {
		return rules.maxDigits > 0 && !state.hasDecimal ? startDecimal(rules.symbols.decimal, state) : ""
	}
	if (isGroupSignAfterZero(char, state, rules)) {
		return startDecimal(rules.symbols.decimal, state)
	}
	if (isOtherDecimalSign(char, rules.symbols) && rules.keepsOtherSign) {
		state.fractionLimit = /^-?0*$/.test(state.output) ? rules.maxDigits : rules.digitsAfterOtherSign

		return startDecimal(char, state)
	}

	return ""
}

const keptCharacter = (char: string, state: TypedNumberState, rules: TypedNumberRules): string => {
	if (/\d/.test(char)) {
		return keptDigit(char, state)
	}
	if (MINUS_SIGNS.test(char)) {
		return rules.allowMinus && state.output === "" ? "-" : ""
	}

	return keptSeparator(char, state, rules)
}

export const normaliseTypedNumber = (text: string, caret: number, options: NumberInputOptions, allowMinus: boolean): { text: string; caret: number } => {
	const symbols = localeSymbols(options.locale)
	const maxDigits = typeableFractionDigits(options)
	const typed = options.anyDecimalSign ? text.replace(/[.,]/g, symbols.decimal) : text
	const otherSigns = [...typed].filter((char) => isOtherDecimalSign(char, symbols)).length
	const rules: TypedNumberRules = {
		symbols,
		maxDigits,
		allowMinus,
		keepsOtherSign: maxDigits > 0 && otherSigns === 1 && !typed.includes(symbols.decimal),
		digitsAfterOtherSign: Math.max(maxDigits, DIGITS_AFTER_A_THOUSANDS_SIGN),
	}
	const state: TypedNumberState = { output: "", hasDecimal: false, fractionLength: 0, fractionLimit: maxDigits }
	let outputCaret = 0

	for (let index = 0; index < typed.length; index++) {
		const kept = keptCharacter(typed.charAt(index), state, rules)

		state.output += kept
		if (index < caret) {
			outputCaret += kept.length
		}
	}

	return { text: state.output, caret: outputCaret }
}

const EMPTY_NUMBER_TEXTS = new Set(["", "-", ".", "-."])

const plainTypedNumber = (text: string, otherSign: string | undefined, symbols: LocaleSymbols, maxDigits: number): string => {
	if (!otherSign) {
		return text.replace(symbols.decimal, ".")
	}

	const digitsAfter = text.length - text.indexOf(otherSign) - 1
	const isThousandsSign = maxDigits < DIGITS_AFTER_A_THOUSANDS_SIGN && digitsAfter === DIGITS_AFTER_A_THOUSANDS_SIGN

	return text.replace(otherSign, isThousandsSign ? "" : ".")
}

export const parseTypedNumber = (text: string, options: NumberInputOptions): number | null => {
	const symbols = localeSymbols(options.locale)
	const maxDigits = typeableFractionDigits(options)
	const otherSign = [...text].find((char) => isOtherDecimalSign(char, symbols))
	const plain = plainTypedNumber(text, otherSign, symbols, maxDigits)

	if (EMPTY_NUMBER_TEXTS.has(plain)) {
		return null
	}

	const number = Number(plain)

	if (!Number.isFinite(number)) {
		return null
	}

	return otherSign ? roundNumber(number, maxDigits, options.roundingMode) : number
}

const NATIVE_DIGIT_ZEROES = [0x0660, 0x06f0, 0x0966, 0x09e6, 0x0e50]

const BIDI_MARKS = /[\u061c\u200e\u200f]/g

const ARABIC_DECIMAL_SIGN = "\u066b"

const toLatinNumber = (text: string): string =>
	text
		.replace(BIDI_MARKS, "")
		.replace(/\u066c/g, "")
		.replace(/\u066b/g, ".")
		.replace(/[^ -~]/g, (char) => {
			const code = char.charCodeAt(0)
			const zero = NATIVE_DIGIT_ZEROES.find((start) => code >= start && code <= start + 9)

			return zero === undefined ? char : String(code - zero)
		})

const OPENING_BRACKET = /\(\s*\p{L}{0,3}\s*[.,]?$/u

const CLOSING_BRACKET = /^[\d.,'\u2019\s]*\p{L}{0,3}\s*\)/u

const MINUS_NOT_INSIDE_A_WORD = /(^|[^\p{L}\p{N}])([-\u2212\u2012\u2013\uFE63\uFF0D]|\p{L}{1,3}[-\u2212\u2012\u2013\uFE63\uFF0D]\s*[.,]?$)/u

const isPastedNegative = (text: string, firstDigit: number): boolean => {
	const withoutCurrency = (part: string) => part.replace(/\p{Sc}|\b[A-Z]{3}\b/gu, " ")
	const before = withoutCurrency(text.slice(0, firstDigit))

	return MINUS_NOT_INSIDE_A_WORD.test(before)
		|| (OPENING_BRACKET.test(before) && CLOSING_BRACKET.test(withoutCurrency(text.slice(firstDigit))))
}

const numberRunStep = (text: string, index: number): number => {
	const char = text.charAt(index)

	if (/\d/.test(char)) {
		return 1
	}
	if (/[.,'’]/.test(char) && /\d/.test(text.charAt(index + 1))) {
		return 2
	}

	return /[ \u00a0\u202f]/.test(char) && /^\d{3}(?!\d)/.test(text.slice(index + 1, index + 5)) ? 1 : 0
}

const leadingNumberRun = (text: string): string => {
	let end = 1
	let step = numberRunStep(text, end)

	while (end < text.length && step > 0) {
		end += step
		step = numberRunStep(text, end)
	}

	return text.slice(0, end)
}

const startsWithBareSeparator = (text: string, firstDigit: number): boolean =>
	/[.,]/.test(text.charAt(firstDigit - 1)) && !/\d/.test(text.charAt(firstDigit - 2))

interface SplitNumber {
	integerPart: string
	fractionPart: string
}

const isDecimalSeparator = (separators: string[], separator: string, before: string, after: string, decimalSign: string): boolean => {
	if (new Set(separators).size > 1) {
		return true
	}
	if (separators.filter((item) => item === separator).length > 1) {
		return false
	}
	const looksLikeThousands = after.length === 3 && !/^0*$/.test(before)

	return separator === decimalSign || !looksLikeThousands
}

const splitAtDecimalSign = (digits: string, decimalSign: string): SplitNumber => {
	const separators = digits.match(/[.,]/g) ?? []

	if (separators.length === 0) {
		return { integerPart: digits, fractionPart: "" }
	}

	const last = Math.max(digits.lastIndexOf("."), digits.lastIndexOf(","))
	const before = digits.slice(0, last)
	const after = digits.slice(last + 1)

	if (isDecimalSeparator(separators, digits.charAt(last), before, after, decimalSign)) {
		return { integerPart: before, fractionPart: after }
	}

	return { integerPart: digits, fractionPart: "" }
}

export const parsePastedNumber = (pasted: string, locale: string | undefined): number | null => {
	const decimalSign = pasted.includes(ARABIC_DECIMAL_SIGN) ? "." : localeSymbols(locale).decimal
	const text = toLatinNumber(pasted)
	const firstDigit = text.search(/\d/)

	if (firstDigit < 0) {
		return null
	}

	const isNegative = isPastedNegative(text, firstDigit)
	const run = leadingNumberRun(text.slice(firstDigit))
	const digits = (startsWithBareSeparator(text, firstDigit) ? "0." : "") + run.replace(/[ \u00a0\u202f'’]/g, "")
	const { integerPart, fractionPart } = splitAtDecimalSign(digits, decimalSign)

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
