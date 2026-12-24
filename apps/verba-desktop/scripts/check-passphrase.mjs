import assert from "node:assert/strict"
import { readFileSync } from "node:fs"
import { cleanPassphrase } from "../src/notes/cleanPassphrase.ts"

const fixture = JSON.parse(readFileSync(new URL("../../../tests/fixtures/verba-notes-format-1.json", import.meta.url), "utf8"))

assert.ok(fixture.passphrase_as_typed.length > 1)
for (const typed of fixture.passphrase_as_typed) {
    assert.equal(cleanPassphrase(typed), fixture.passphrase)
}

const reference = readFileSync(new URL("../../../resources/js/VerbaNotes/noteCrypto.ts", import.meta.url), "utf8")
const own = readFileSync(new URL("../src/notes/cleanPassphrase.ts", import.meta.url), "utf8")
for (const line of own.split("\n").filter(Boolean)) {
    assert.ok(reference.includes(line), `differs from noteCrypto.ts: ${line}`)
}

console.log(`${fixture.passphrase_as_typed.length} typed passphrases clean to the fixture's passphrase.`)
