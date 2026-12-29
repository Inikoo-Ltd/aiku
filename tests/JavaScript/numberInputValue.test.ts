import assert from "node:assert/strict"
import test from "node:test"
import {
	addWithPrecision,
	committedNumber,
	editableNumber,
	formatNumber,
	normaliseTypedNumber,
	parsePastedNumber,
	parseTypedNumber,
	steppedNumber,
	typeableFractionDigits,
	typedNumberWhileEditing,
	type NumberInputOptions,
} from "../../resources/js/Composables/numberInputValue.ts"

const euroGb: NumberInputOptions = { mode: "currency", currency: "EUR", locale: "en-GB", currencyDisplay: "narrowSymbol", minFractionDigits: 2, maxFractionDigits: 2 }
const euroDe: NumberInputOptions = { ...euroGb, locale: "de-DE-u-nu-latn" }
const unitCost: NumberInputOptions = { mode: "currency", currency: "GBP", locale: "en-GB", currencyDisplay: "narrowSymbol", minFractionDigits: 2, maxFractionDigits: 4 }
const quantity: NumberInputOptions = {}
const kilos: NumberInputOptions = { maxFractionDigits: 3, suffix: " kg" }

const type = (keys: string, options: NumberInputOptions, allowMinus = true): { text: string; value: number | null } => {
	let text = ""
	for (const key of keys) {
		text = normaliseTypedNumber(text + key, text.length + 1, options, allowMinus).text
	}

	return { text, value: parseTypedNumber(text, options) }
}

test("the shown value is the locale's currency format, with prefix and suffix", () => {
	assert.equal(formatNumber(1234.5, euroGb), "€1,234.50")
	assert.equal(formatNumber(1234.5, euroDe), "1.234,50\u00a0€")
	assert.equal(formatNumber(0.0825, unitCost), "£0.0825")
	assert.equal(formatNumber(12.5, kilos), "12.5 kg")
	assert.equal(formatNumber(1234567, { useGrouping: false }), "1234567")
	assert.equal(formatNumber(-3.5, euroGb), "-€3.50")
	assert.equal(formatNumber(12, { prefix: "x", format: false }), "12")
	assert.equal(formatNumber(5, { mode: "currency", currency: "CZK", locale: "cs-CZ-u-nu-latn", minFractionDigits: 0, maxFractionDigits: 2 }), "5\u00a0Kč")
})

test("an empty field shows nothing, never 0", () => {
	assert.equal(formatNumber(null, euroGb), "")
	assert.equal(formatNumber(undefined, euroGb), "")
	assert.equal(formatNumber("", euroGb), "")
	assert.equal(editableNumber(null, euroGb), "")
	assert.equal(committedNumber("", euroGb, { min: 0 }), null)
	assert.equal(typedNumberWhileEditing("", euroGb, { min: 0 }), null)
})

test("allowEmpty false turns an empty field into 0", () => {
	assert.equal(committedNumber("", quantity, { allowEmpty: false }), 0)
	assert.equal(typedNumberWhileEditing("", quantity, { allowEmpty: false }), 0)
})

test("numbers the server sends as strings are read", () => {
	assert.equal(formatNumber("12.50", euroGb), "€12.50")
	assert.equal(editableNumber("12.5", euroGb), "12.50")
	assert.equal(formatNumber("abc", euroGb), "")
})

test("while editing the field holds the plain number in the locale's decimal sign", () => {
	assert.equal(editableNumber(1234.5, euroGb), "1234.50")
	assert.equal(editableNumber(1234.5, euroDe), "1234,50")
	assert.equal(editableNumber(0.0825, unitCost), "0.0825")
	assert.equal(editableNumber(3, unitCost), "3.00")
	assert.equal(editableNumber(-7.25, euroDe), "-7,25")
	assert.equal(editableNumber(12, quantity), "12")
	assert.equal(editableNumber(2.5, kilos), "2.5")
})

test("decimals can be typed only where the field has them", () => {
	assert.equal(typeableFractionDigits(quantity), 0)
	assert.equal(typeableFractionDigits({ maxFractionDigits: 0 }), 0)
	assert.equal(typeableFractionDigits(kilos), 3)
	assert.equal(typeableFractionDigits(euroGb), 2)
	assert.equal(typeableFractionDigits(unitCost), 4)
	assert.equal(typeableFractionDigits({ mode: "currency", currency: "EUR", locale: "en-GB" }), 2)
	assert.equal(typeableFractionDigits({ mode: "currency", currency: "JPY", locale: "ja-JP" }), 0)
	assert.equal(typeableFractionDigits({ minFractionDigits: 2 }), 3)
})

test("typing in a point-decimal locale: the point is the decimal sign, a comma is a thousands sign and is dropped", () => {
	assert.deepEqual(type("12.5", euroGb), { text: "12.5", value: 12.5 })
	assert.deepEqual(type("1,234.56", euroGb), { text: "1234.56", value: 1234.56 })
	assert.deepEqual(type("12,5", euroGb), { text: "125", value: 125 })
	assert.deepEqual(type("1234.567", euroGb), { text: "1234.56", value: 1234.56 })
	assert.deepEqual(type("0.08251", unitCost), { text: "0.0825", value: 0.0825 })
})

test("typing in a comma-decimal locale: the comma is the decimal sign, a point is a thousands sign and is dropped", () => {
	assert.deepEqual(type("12,5", euroDe), { text: "12,5", value: 12.5 })
	assert.deepEqual(type("1.234,56", euroDe), { text: "1234,56", value: 1234.56 })
	assert.deepEqual(type("12.5", euroDe), { text: "125", value: 125 })
})

test("where neither sign groups thousands, the other sign is the decimal until the locale's own sign is typed", () => {
	const euroFr = { ...euroGb, locale: "fr-FR" }
	assert.deepEqual(type("12.5", euroFr), { text: "12.5", value: 12.5 })
	assert.deepEqual(type("12,5", euroFr), { text: "12,5", value: 12.5 })
	assert.deepEqual(type("1234.56", euroFr), { text: "1234.56", value: 1234.56 })
	assert.deepEqual(type("1.234,56", euroFr), { text: "1234,56", value: 1234.56 })
	assert.deepEqual(type("1.234", euroFr), { text: "1.234", value: 1234 })
	assert.deepEqual(type("1.2345", euroFr), { text: "1.234", value: 1234 })
	assert.deepEqual(type("1.234.567", euroFr), { text: "1234567", value: 1234567 })
	assert.deepEqual(type("12.567", { ...unitCost, locale: "fr-FR" }), { text: "12.567", value: 12.567 })
	assert.deepEqual(type("1.5", { ...quantity, locale: "fr-FR" }), { text: "15", value: 15 })
	const zloty = { ...euroGb, currency: "PLN", locale: "pl-PL-u-nu-latn" }
	assert.deepEqual(type("1.234,56", zloty), { text: "1234,56", value: 1234.56 })
	assert.deepEqual(type("99.9", zloty), { text: "99.9", value: 99.9 })
	const swiss = { ...euroGb, currency: "CHF", locale: "de-CH" }
	assert.deepEqual(type("12.5", swiss), { text: "12.5", value: 12.5 })
	assert.deepEqual(type("12,5", swiss), { text: "12,5", value: 12.5 })
	assert.deepEqual(type("1,234.56", swiss), { text: "1234.56", value: 1234.56 })
})

test("a second decimal sign, letters and symbols are ignored", () => {
	assert.deepEqual(type("1.2.3", kilos), { text: "1.23", value: 1.23 })
	assert.deepEqual(type("1a2b€3", kilos), { text: "123", value: 123 })
	assert.deepEqual(type("1.5", quantity), { text: "15", value: 15 })
})

test("negative amounts are typed with a leading minus, only where the field allows it", () => {
	assert.deepEqual(type("-12.5", euroGb), { text: "-12.5", value: -12.5 })
	assert.deepEqual(type("\u221212,5", euroDe), { text: "-12,5", value: -12.5 })
	assert.deepEqual(type("-12", quantity, false), { text: "12", value: 12 })
	assert.deepEqual(type("1-2", quantity), { text: "12", value: 12 })
	assert.deepEqual(type("-", euroGb), { text: "-", value: null })
	assert.deepEqual(type(".", euroGb), { text: ".", value: null })
	assert.deepEqual(type(".5", euroGb), { text: ".5", value: 0.5 })
})

test("the caret stays after the character it was after when text is cleaned", () => {
	assert.deepEqual(normaliseTypedNumber("1,2|34".replace("|", ""), 3, euroGb, true), { text: "1234", caret: 2 })
	assert.deepEqual(normaliseTypedNumber("12a3", 3, quantity, true), { text: "123", caret: 2 })
	assert.deepEqual(normaliseTypedNumber("12.345", 6, euroGb, true), { text: "12.34", caret: 5 })
})

test("pasting reads amounts copied from bank statements, emails and spreadsheets", () => {
	assert.equal(parsePastedNumber("146,17", "en-GB"), 146.17)
	assert.equal(parsePastedNumber("146.17", "de-DE"), 146.17)
	assert.equal(parsePastedNumber("1.234,56", "en-GB"), 1234.56)
	assert.equal(parsePastedNumber("1,234.56", "de-DE"), 1234.56)
	assert.equal(parsePastedNumber("1 234,56 €", "en-GB"), 1234.56)
	assert.equal(parsePastedNumber("1\u202f234,56\u00a0€", "fr-FR"), 1234.56)
	assert.equal(parsePastedNumber("1’234.50", "de-CH"), 1234.5)
	assert.equal(parsePastedNumber("12,34,567.00", "en-IN"), 1234567)
	assert.equal(parsePastedNumber("1,234", "en-GB"), 1234)
	assert.equal(parsePastedNumber("1.234", "de-DE"), 1234)
	assert.equal(parsePastedNumber("1,234", "de-DE"), 1.234)
	assert.equal(parsePastedNumber("1.234", "en-GB"), 1.234)
	assert.equal(parsePastedNumber("1.234.567", "en-GB"), 1234567)
	assert.equal(parsePastedNumber("0,500", "en-GB"), 0.5)
	assert.equal(parsePastedNumber(".5", "en-GB"), 0.5)
	assert.equal(parsePastedNumber("€12.50", "en-GB"), 12.5)
	assert.equal(parsePastedNumber("GBP 12.50", "en-GB"), 12.5)
	assert.equal(parsePastedNumber("146,17 ref 123456", "en-GB"), 146.17)
	assert.equal(parsePastedNumber("12", "en-GB"), 12)
})

test("pasting a negative amount keeps the sign", () => {
	assert.equal(parsePastedNumber("-12.50", "en-GB"), -12.5)
	assert.equal(parsePastedNumber("-€12.50", "en-GB"), -12.5)
	assert.equal(parsePastedNumber("\u221212,50 kr", "sv-SE"), -12.5)
	assert.equal(parsePastedNumber("(12.50)", "en-GB"), -12.5)
})

test("pasting text without a number changes nothing", () => {
	assert.equal(parsePastedNumber("", "en-GB"), null)
	assert.equal(parsePastedNumber("abc", "en-GB"), null)
	assert.equal(parsePastedNumber("€", "en-GB"), null)
})

test("a shown amount copied and pasted back gives the same number in every locale we use", () => {
	const locales = ["en-GB", "en-US", "de-DE-u-nu-latn", "fr-FR", "es-ES", "it-IT", "nl-NL", "pl-PL-u-nu-latn", "cs-CZ-u-nu-latn", "sk-SK", "hu-HU", "sv-SE", "pt-PT", "ro-RO", "id-ID", "de-CH", "en-IN"]
	const currencies: Record<string, string> = { "en-GB": "GBP", "en-US": "USD", "pl-PL-u-nu-latn": "PLN", "cs-CZ-u-nu-latn": "CZK", "hu-HU": "HUF", "sv-SE": "SEK", "ro-RO": "RON", "id-ID": "IDR", "de-CH": "CHF", "en-IN": "INR" }
	for (const locale of locales) {
		const options: NumberInputOptions = { mode: "currency", currency: currencies[locale] ?? "EUR", locale, currencyDisplay: "narrowSymbol", minFractionDigits: 2, maxFractionDigits: 2 }
		for (const amount of [0.5, 12.34, 1234.56, 1234567.89, -45.6]) {
			assert.equal(parsePastedNumber(formatNumber(amount, options), locale), amount, `${locale} ${formatNumber(amount, options)}`)
			assert.equal(parseTypedNumber(editableNumber(amount, options), options), amount, `${locale} editable ${editableNumber(amount, options)}`)
		}
	}
})

test("the value sent to the server is clamped to min and max when the field is left", () => {
	assert.equal(committedNumber("15", quantity, { min: 0, max: 10 }), 10)
	assert.equal(committedNumber("-5", quantity, { min: 0, max: 10 }), 0)
	assert.equal(committedNumber("7", quantity, { min: 0, max: 10 }), 7)
	assert.equal(committedNumber("1234,56", euroDe, { min: 0 }), 1234.56)
	assert.equal(committedNumber("-", euroGb, {}), null)
})

test("while typing only max is applied, so a number can be typed up to a min", () => {
	assert.equal(typedNumberWhileEditing("1", quantity, { min: 10, max: 100 }), 1)
	assert.equal(typedNumberWhileEditing("150", quantity, { min: 10, max: 100 }), 100)
})

test("the plus and minus buttons step without floating point noise and stop at min and max", () => {
	assert.equal(addWithPrecision(0.1, 0.2), 0.3)
	assert.equal(addWithPrecision(1.15, 0.25), 1.4)
	assert.equal(steppedNumber(null, 1, 1, {}), 1)
	assert.equal(steppedNumber(0, 1, -1, { min: 0 }), 0)
	assert.equal(steppedNumber(9.75, 0.5, 1, { max: 10 }), 10)
	assert.equal(steppedNumber(2.5, 0.25, -1, {}), 2.25)
})

test("a currency the browser does not know still formats the number", () => {
	assert.equal(formatNumber(12.5, { mode: "currency", currency: "", locale: "en-GB", minFractionDigits: 2 }), "12.50")
	assert.equal(formatNumber(12.5, { mode: "currency", currency: "NOTACURRENCY", locale: "en-GB", maxFractionDigits: 2 }), "12.5")
})

test("a typed zero followed by the other sign takes only the field's decimals", () => {
	const zloty: NumberInputOptions = { mode: "currency", currency: "PLN", locale: "pl-PL", minFractionDigits: 2, maxFractionDigits: 2 }

	assert.deepEqual(type("0.125", zloty), { text: "0.12", value: 0.12 })
	assert.deepEqual(type("-0.125", zloty), { text: "-0.12", value: -0.12 })
	assert.deepEqual(type("1.234", zloty), { text: "1.234", value: 1234 })
})

test("a pasted dash is a minus only when it does not join two words", () => {
	for (const [pasted, expected] of [["Top-up 20", 20], ["-US$45.60", -45.6], ["CHF-45.60", -45.6], ["€ -45.60", -45.6], ["(45.60)", -45.6], ["Balance: -£45.60", -45.6], ["Qty (20 units)", 20], ["45.00 (was 50)", 45], ["£120.00 (VAT 20)", 120], ["12.50 (2)", 12.5], ["(US$45.60)", -45.6], ["(45.60 kr)", -45.6], ["zł-45.60", -45.6], ["kr-45", -45], ["Rp-45,000", -45000], ["Price-list 20", 20]] as const) {
		assert.equal(parsePastedNumber(pasted, "en-GB"), expected, pasted)
	}
})

test("amounts written with native digits can be pasted", () => {
	for (const locale of ["ar-EG", "ar-SA", "fa-IR", "bn-BD"]) {
		for (const amount of [12.34, 1234.56, -45.6]) {
			const shown = new Intl.NumberFormat(locale, { minimumFractionDigits: 2 }).format(amount)
			assert.equal(parsePastedNumber(shown, locale), amount, `${locale} ${shown}`)
		}
	}
})
