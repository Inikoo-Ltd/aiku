package io.aiku.droid.data.notes

import kotlinx.serialization.json.Json
import kotlinx.serialization.json.JsonObject
import kotlinx.serialization.json.decodeFromJsonElement
import kotlinx.serialization.json.int
import kotlinx.serialization.json.jsonArray
import kotlinx.serialization.json.jsonObject
import kotlinx.serialization.json.jsonPrimitive
import org.junit.Assert.assertArrayEquals
import org.junit.Assert.assertEquals
import org.junit.Assert.assertThrows
import org.junit.Test
import java.io.File
import java.util.UUID

object NotesFixture {
    private val repository = File("../../..")
    private val json = Json { ignoreUnknownKeys = true }
    val all: JsonObject = json.parseToJsonElement(File(repository, "tests/fixtures/verba-notes-format-1.json").readText()).jsonObject
    val userId = all.getValue("user_id").jsonPrimitive.int.toLong()
    val passphrase = all.getValue("passphrase").jsonPrimitive.content
    val asTyped = all.getValue("passphrase_as_typed").jsonArray.map { it.jsonPrimitive.content }
    val recoveryKey = all.getValue("recovery_key").jsonPrimitive.content
    val key: LockedKey = json.decodeFromJsonElement(all.getValue("key"))
    val sealed: SealedNote = json.decodeFromJsonElement(all.getValue("sealed"))
    val note: JsonObject = all.getValue("note").jsonObject
    val writeProof = all.getValue("write_proof").jsonPrimitive.content
    val words = File(repository, "resources/js/VerbaNotes/words.json").readText()
}

class NoteCryptoTest {
    private val fixture = NotesFixture
    private val dataKey by lazy { NoteCrypto.openKey(fixture.key, NoteSecret.Passphrase(fixture.passphrase), fixture.userId) }

    @Test
    fun opensTheSharedExampleWithEverySecret() {
        assertEquals(fixture.note, NoteCrypto.openNote(dataKey, fixture.sealed, fixture.userId))
        (fixture.asTyped.map { NoteSecret.Passphrase(it) } + NoteSecret.Recovery(fixture.recoveryKey)).forEach {
            assertArrayEquals(dataKey, NoteCrypto.openKey(fixture.key, it, fixture.userId))
        }
    }

    @Test
    fun makesTheSharedWriteProof() {
        assertEquals(fixture.writeProof, NoteCrypto.writeProof(dataKey, fixture.key.keyId, fixture.userId))
    }

    @Test
    fun keepsTheFieldItDoesNotKnowWhenSavedAgain() {
        val edited = NoteCrypto.openNote(dataKey, fixture.sealed, fixture.userId).edited(title = "new")
        val saved = NoteCrypto.sealNote(dataKey, edited, fixture.sealed.keyId, fixture.sealed.id, fixture.userId, 2)

        assertEquals(fixture.note["from_a_newer_app"], NoteCrypto.openNote(dataKey, saved, fixture.userId)["from_a_newer_app"])
    }

    @Test
    fun refusesAnotherPlace() {
        val other = UUID.randomUUID().toString()
        listOf(
            fixture.sealed.copy(version = 2) to fixture.userId,
            fixture.sealed.copy(id = NoteCrypto.newNoteId()) to fixture.userId,
            fixture.sealed.copy(keyId = other) to fixture.userId,
            fixture.sealed to fixture.userId + 1,
        ).forEach { (sealed, userId) ->
            assertThrows(UnreadableNote::class.java) { NoteCrypto.openNote(dataKey, sealed, userId) }
        }
    }

    @Test
    fun refusesWeakOrWrongKeys() {
        assertThrows(UnsupportedKey::class.java) { NoteCrypto.openKey(fixture.key.copy(iterations = 599_999), NoteSecret.Passphrase(fixture.passphrase), fixture.userId) }
        assertThrows(UnsupportedKey::class.java) { NoteCrypto.openKey(fixture.key.copy(iterations = 10_000_001), NoteSecret.Passphrase(fixture.passphrase), fixture.userId) }
        assertThrows(UnsupportedKey::class.java) { NoteCrypto.openKey(fixture.key.copy(format = 2), NoteSecret.Recovery(fixture.recoveryKey), fixture.userId) }
        assertThrows(WrongSecret::class.java) { NoteCrypto.openKey(fixture.key, NoteSecret.Recovery(fixture.recoveryKey), fixture.userId + 1) }
        assertThrows(WrongSecret::class.java) { NoteCrypto.readRecoveryKey(fixture.recoveryKey.dropLast(1) + "0") }
    }

    @Test
    fun writesTheRecoveryKeyAsTheWebDoes() {
        val written = NoteCrypto.writeRecoveryKey(NoteCrypto.readRecoveryKey(fixture.recoveryKey.lowercase().replace("-", " ")))

        assertEquals(fixture.recoveryKey, written)
    }

    @Test
    fun offersTheSameWordsAsTheWeb() {
        assertEquals(fixture.words, File("src/main/assets/notes_words.json").readText())
    }
}
