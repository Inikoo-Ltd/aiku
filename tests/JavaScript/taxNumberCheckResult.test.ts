import assert from "node:assert/strict"
import test from "node:test"
import { checkVAT, countries } from "jsvat-next"
import { taxNumberCheckResult, taxNumberStatus } from "../../resources/js/Composables/useTaxNumberValidation.ts"

test("a number VIES could not check is pending, not invalid", () => {
	assert.equal(taxNumberCheckResult("unknown", false), "pending")
})

test("only a rejected number is invalid", () => {
	assert.equal(taxNumberCheckResult("invalid", false), "invalid")
	assert.equal(taxNumberCheckResult("invalid", true), "invalid")
	assert.equal(taxNumberCheckResult("na", false), "invalid")
})

test("a checked or manually validated number is valid", () => {
	assert.equal(taxNumberCheckResult("valid", true), "valid")
	assert.equal(taxNumberCheckResult("unknown", true), "valid")
})

test("an unchecked number that is not EU VAT is not checked, never pending on VIES", () => {
	assert.equal(taxNumberCheckResult("unknown", false, "other"), "not_checked")
	assert.equal(taxNumberCheckResult("unknown", false, "gb-vat"), "not_checked")
	assert.equal(taxNumberCheckResult("unknown", false, "eu-vat"), "pending")
	assert.equal(taxNumberCheckResult("valid", true, "other"), "valid")
})

const isValidVatNumber = (prefixedNumber: string) => checkVAT(prefixedNumber, countries).isValid

test("a Greek number is checked under the EL prefix, typed bare or with EL or GR", () => {
	assert.equal(taxNumberStatus("094259216", "GR", isValidVatNumber), "valid")
	assert.equal(taxNumberStatus("EL094259216", "GR", isValidVatNumber), "valid")
	assert.equal(taxNumberStatus("gr094259216", "GR", isValidVatNumber), "valid")
	assert.equal(taxNumberStatus("094259217", "GR", isValidVatNumber), "invalid")
})

test("a number typed with its country prefix is as valid as the bare number", () => {
	assert.equal(taxNumberStatus("136695976", "DE", isValidVatNumber), "valid")
	assert.equal(taxNumberStatus("DE136695976", "DE", isValidVatNumber), "valid")
	assert.equal(taxNumberStatus(" U12345675", "AT", isValidVatNumber), "valid")
	assert.equal(taxNumberStatus("DE136695977", "DE", isValidVatNumber), "invalid")
	assert.equal(taxNumberStatus("", "DE", isValidVatNumber), "empty")
	assert.equal(taxNumberStatus("136695976", "", isValidVatNumber), "country_missing")
})
