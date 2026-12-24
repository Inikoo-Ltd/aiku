package io.aiku.droid.data.notes

import kotlinx.coroutines.ExperimentalCoroutinesApi
import kotlinx.coroutines.test.StandardTestDispatcher
import kotlinx.coroutines.test.TestScope
import kotlinx.coroutines.test.advanceTimeBy
import kotlinx.coroutines.test.runCurrent
import kotlinx.coroutines.test.runTest
import kotlinx.serialization.json.Json
import kotlinx.serialization.json.JsonObject
import kotlinx.serialization.json.int
import kotlinx.serialization.json.jsonObject
import kotlinx.serialization.json.jsonPrimitive
import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Assert.assertNull
import org.junit.Test
import javax.crypto.Cipher

private class FakeVault : NoteKeyVault {
    override fun knownKeyId(userId: Long): String? = null
    override fun remember(userId: Long, keyId: String) = Unit
    override fun forgetKnown(userId: Long) = Unit
    override fun canKeep() = false
    override fun holds(userId: Long, keyId: String) = false
    override fun keeping(): Cipher? = null
    override fun keep(userId: Long, keyId: String, dataKey: ByteArray, confirmed: Cipher) = false
    override fun opening(userId: Long, keyId: String): Cipher? = null
    override fun open(confirmed: Cipher): ByteArray? = null
    override fun drop() = Unit
}

private class FakeServer : NotesApi {
    val saves = mutableListOf<JsonObject>()
    var losesAnswers = 0
    var refusesProof = false
    val proofs = mutableListOf<String?>()
    private val notes = mutableMapOf<String, String>()
    private val nonces = mutableMapOf<String, String>()

    override suspend fun call(token: String, method: String, path: String, body: String?, proof: String?): NotesAnswer? {
        val fixture = NotesFixture
        return when {
            path == "key" -> NotesAnswer(200, """{"user_id":${fixture.userId},"exists":true,"key_id":"${fixture.key.keyId}","is_open":true,"key":${fixture.all.getValue("key")}}""")
            method == "PUT" -> {
                val sent = Json.parseToJsonElement(body!!).jsonObject
                saves += sent
                proofs += proof
                if (refusesProof) return NotesAnswer(403, """{"message":"Unlock your notes first."}""")
                val text = { name: String -> sent.getValue(name).jsonPrimitive.content }
                val base = sent.getValue("base_version").jsonPrimitive.int
                val current = notes[path]
                val currentVersion = current?.let { Json.parseToJsonElement(it).jsonObject.getValue("version").jsonPrimitive.int } ?: 0
                val answer = if (base == currentVersion) {
                    nonces[path] = text("nonce")
                    """{"id":"$path","key_id":"${text("key_id")}","version":${base + 1},"nonce":"${text("nonce")}","ciphertext":"${text("ciphertext")}"}""".also { notes[path] = it }
                } else {
                    current
                }
                if (losesAnswers-- > 0) {
                    null
                } else {
                    NotesAnswer(if (base == currentVersion) 200 else 409, """{"key_id":"${fixture.key.keyId}","data":$answer}""")
                }
            }
            else -> NotesAnswer(200, """{"data":[${notes.values.joinToString(",")}]}""")
        }
    }
}

@OptIn(ExperimentalCoroutinesApi::class)
class NotesControllerTest {

    private suspend fun TestScope.unlocked(server: FakeServer): NotesController {
        val notes = NotesController(server, FakeVault(), { "token" }, {}, backgroundScope, { testScheduler.currentTime }, StandardTestDispatcher(testScheduler))
        notes.load()
        assertEquals(NotesResult.Done, notes.unlock(NoteSecret.Passphrase(NotesFixture.passphrase)))
        runCurrent()
        return notes
    }

    @Test
    fun aSaveWhoseAnswerWasLostIsSentAgainAndCountsAsSaved() = runTest {
        val server = FakeServer()
        val notes = unlocked(server)

        server.losesAnswers = 1
        notes.newNote("")
        notes.edit { it.edited(title = "shopping") }
        advanceTimeBy(NotesController.SAVE_AFTER_MILLIS + 1)
        runCurrent()
        assertEquals(SaveState.FAILED, notes.state.value.open?.save)

        advanceTimeBy(NotesController.RETRY_AFTER_MILLIS + 1)
        runCurrent()

        assertEquals(2, server.saves.size)
        assertEquals(server.saves[0], server.saves[1])
        assertEquals(SaveState.SAVED, notes.state.value.open?.save)
        assertFalse(notes.state.value.open!!.isConflict)
    }

    @Test
    fun lockingSavesWhatWasTypedAndKeepsNothingReadable() = runTest {
        val server = FakeServer()
        val notes = unlocked(server)

        notes.newNote("")
        notes.edit { it.edited(title = "not yet saved") }
        notes.lock()
        runCurrent()

        assertEquals(1, server.saves.size)
        assertFalse(server.saves[0].toString().contains("not yet saved"))
        assertNull(notes.state.value.items)
        assertNull(notes.state.value.open)

        notes.unlock(NoteSecret.Passphrase(NotesFixture.passphrase))
        runCurrent()
        assertEquals("not yet saved", notes.state.value.items?.single()?.note?.noteTitle)
    }

    @Test
    fun aLockedSaveStillCarriesTheWriteProof() = runTest {
        val server = FakeServer()
        val notes = unlocked(server)

        notes.newNote("")
        notes.edit { it.edited(title = "queued") }
        notes.lock()
        runCurrent()

        assertEquals(listOf(NotesFixture.writeProof), server.proofs)
    }

    @Test
    fun aRefusedProofKeepsTheTextWithoutRetrying() = runTest {
        val server = FakeServer()
        val notes = unlocked(server)
        server.refusesProof = true

        notes.newNote("")
        notes.edit { it.edited(title = "kept") }
        advanceTimeBy(NotesController.IDLE_MILLIS - 1)
        runCurrent()

        assertEquals(1, server.saves.size)
        assertEquals(SaveState.REFUSED, notes.state.value.open?.save)
        assertEquals("kept", notes.state.value.open?.note?.noteTitle)
    }

    @Test
    fun anEmptyNewNoteIsNotSavedAndIdleLocks() = runTest {
        val server = FakeServer()
        val notes = unlocked(server)

        notes.newNote(NoteText.NEW_CHECKLIST)
        advanceTimeBy(NotesController.IDLE_MILLIS + 1)
        runCurrent()

        assertEquals(0, server.saves.size)
        assertFalse(notes.state.value.isUnlocked)
    }
}
