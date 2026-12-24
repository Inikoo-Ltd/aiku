import assert from "node:assert/strict"
import { readFileSync } from "node:fs"
import test from "node:test"
import { openKey, openNote, sealNote, RefusedKey, WrongSecret, type Secret } from "../../resources/js/VerbaNotes/noteCrypto.ts"

const fixture = JSON.parse(readFileSync(new URL("../fixtures/verba-notes-format-1.json", import.meta.url), "utf8"))
const { key: locked, sealed, user_id: userId } = fixture

const secrets: Secret[] = [
    { passphrase: fixture.passphrase },
    ...fixture.passphrase_as_typed.map((passphrase: string) => ({ passphrase })),
    { recoveryKey: fixture.recovery_key },
]

test("every secret of the fixture opens the note, and a save keeps the fields this app does not know", async () => {
    for (const secret of secrets) {
        const { key, proof } = await openKey(locked, secret, userId)
        assert.equal(proof, fixture.write_proof ?? fixture.key.write_proof)
        assert.deepEqual(await openNote(key, sealed, userId), fixture.note)

        const again = await sealNote(key, await openNote(key, sealed, userId), sealed.key_id, sealed.id, userId, 2)
        assert.deepEqual(await openNote(key, { ...sealed, ...again, version: 2 }, userId), fixture.note)
    }
})

test("another version, note, key or person, and a weak lock, are refused", async () => {
    const { key } = await openKey(locked, { passphrase: fixture.passphrase }, userId)
    const otherKeyId = "00000000-0000-4000-8000-000000000000"

    for (const change of [{ version: 2 }, { id: "01mamcgebc6rptv1m556mwmd49" }, { key_id: otherKeyId }]) {
        await assert.rejects(openNote(key, { ...sealed, ...change }, userId))
    }
    await assert.rejects(openNote(key, sealed, userId + 1))

    for (const secret of [secrets[0], secrets.at(-1)!]) {
        await assert.rejects(openKey(locked, secret, userId + 1), WrongSecret)
        await assert.rejects(openKey({ ...locked, key_id: otherKeyId }, secret, userId), WrongSecret)
    }
    for (const iterations of [599_999, 10_000_001]) {
        await assert.rejects(openKey({ ...locked, iterations }, secrets[0], userId), RefusedKey)
    }
})
