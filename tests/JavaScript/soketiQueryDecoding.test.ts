import assert from "node:assert/strict"
import test from "node:test"
import decode from "../../devops/soketi/decode-uri-component/index.js"

test("soketi decodes a signed request's query values", () => {
	assert.equal(decode("presence-%E4%BD%A0%20%26%20me"), "presence-你 & me")
})

test("a malformed query string comes back as it is, without stalling soketi", () => {
	const malformed = "%ab".repeat(20000)
	const started = performance.now()
	assert.equal(decode(malformed), malformed)
	assert.ok(performance.now() - started < 100)
})
