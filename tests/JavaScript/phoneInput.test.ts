import assert from "node:assert/strict"
import test from "node:test"
import { cleanPastedPhone, cleanStoredPhone, cleanTypedPhone, hidesStoredDigits } from "../../resources/js/Composables/usePhoneInput.ts"

test("a pasted extension is dropped and never merged into the number", () => {
	for (const pasted of ["07911 123456 ext 5", "07911 123456 ext. 5", "07911 123456 extension 12", "07911 123456x5", "07911 123456 #5", "07911 123456;ext=5"]) {
		assert.equal(cleanPastedPhone(pasted), "07911 123456")
	}
})

test("a pasted number keeps its digits whatever surrounds or separates them", () => {
	assert.equal(cleanPastedPhone("tel:+421905123456"), "+421905123456")
	assert.equal(cleanPastedPhone("07911.123456"), "07911123456")
	assert.equal(cleanPastedPhone("\u202a+44 7911 123456\u202c"), "+44 7911 123456")
	assert.equal(cleanPastedPhone("030/1234567"), "0301234567")
	assert.equal(cleanPastedPhone("+44 (0) 7911-123456"), "+44 (0) 7911-123456")
})

test("only the first of two pasted numbers is kept", () => {
	assert.equal(cleanPastedPhone("07911 123456, 07911 654321"), "07911 123456")
	assert.equal(cleanPastedPhone("07911123456/07911654321"), "07911123456")
})

test("a full number after the prefilled country code replaces it", () => {
	assert.equal(cleanTypedPhone("+44+"), "+")
	assert.equal(cleanPastedPhone("+44+447911123456"), "+447911123456")
	assert.equal(cleanTypedPhone("+44 7911 123456+"), "+44 7911 123456+")
})

test("a letter typed inside a number removes only the letter", () => {
	assert.equal(cleanTypedPhone("+44 7911x 123456"), "+44 7911 123456")
})

test("a stored number without a country code is shown, not thrown away", () => {
	assert.equal(cleanStoredPhone("07911 123456"), "07911 123456")
	assert.equal(cleanStoredPhone("447911123456"), "447911123456")
	assert.equal(cleanStoredPhone("00421905123456"), "+421905123456")
	assert.equal(cleanStoredPhone("+44 20 7946 0958 ext 5"), "+44 20 7946 0958")
	assert.equal(cleanStoredPhone("http://example.test/ab9c9"), "")
	assert.equal(cleanStoredPhone(null), "")
})

test("a stored extension or second number that the field cannot show is reported", () => {
	assert.equal(hidesStoredDigits("+44 20 7946 0958 ext 5", "+44 20 7946 0958"), true)
	assert.equal(hidesStoredDigits("07911123456/07911654321", "07911123456"), true)
	assert.equal(hidesStoredDigits("00421905123456", "+421905123456"), false)
	assert.equal(hidesStoredDigits("+44.20.7946.0958", "+442079460958"), false)
})
