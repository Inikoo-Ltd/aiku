package io.aiku.droid.data.notes

import kotlinx.coroutines.CompletableDeferred
import kotlinx.coroutines.ExperimentalCoroutinesApi
import kotlinx.coroutines.launch
import kotlinx.coroutines.test.StandardTestDispatcher
import kotlinx.coroutines.test.TestScope
import kotlinx.coroutines.test.advanceTimeBy
import kotlinx.coroutines.test.runCurrent
import kotlinx.coroutines.test.runTest
import kotlinx.serialization.json.Json
import kotlinx.serialization.json.JsonObject
import kotlinx.serialization.json.JsonPrimitive
import kotlinx.serialization.json.int
import kotlinx.serialization.json.jsonObject
import kotlinx.serialization.json.jsonPrimitive
import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Assert.assertNull
import org.junit.Assert.assertTrue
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
    var isOffline = false
    var keyGate: CompletableDeferred<Unit>? = null
    var listGate: CompletableDeferred<Unit>? = null
    val proofs = mutableListOf<String?>()
    val hidden = mutableMapOf<String, JsonObject>()
    val plain = mutableMapOf<String, JsonObject>()

    private fun versionOf(note: JsonObject?) = note?.getValue("version")?.jsonPrimitive?.int ?: 0

    override suspend fun call(token: String, method: String, path: String, body: String?, proof: String?): NotesAnswer? {
        val fixture = NotesFixture
        val isPlain = path.startsWith("plain")
        val here = if (isPlain) plain else hidden
        val there = if (isPlain) hidden else plain
        val id = path.removePrefix("plain").removePrefix("/")
        val sent = body?.let { Json.parseToJsonElement(it).jsonObject }
        val number = { name: String -> sent?.get(name)?.jsonPrimitive?.int }
        if (isOffline) return null
        if (path == "key" && method == "POST") keyGate?.await()
        return when {
            path == "key" -> NotesAnswer(200, """{"user_id":${fixture.userId},"exists":true,"key_id":"${fixture.key.keyId}","is_open":true,"key":${fixture.all.getValue("key")}}""")
            method == "PUT" -> {
                saves += sent!!
                proofs += proof
                if (refusesProof) return NotesAnswer(403, """{"message":"Unlock your notes first."}""")
                val moved = number(if (isPlain) "hidden_base_version" else "plain_base_version")
                val isAccepted = number("base_version") == versionOf(here[id]) && if (moved != null) moved == versionOf(there[id]) else there[id] == null
                if (isAccepted) {
                    there.remove(id)
                    val kept = sent.filterKeys { it in setOf("key_id", "nonce", "ciphertext", "content") }
                    here[id] = JsonObject(kept + mapOf("id" to JsonPrimitive(id), "version" to JsonPrimitive((moved ?: number("base_version")!!) + 1)))
                }
                if (losesAnswers-- > 0) null else NotesAnswer(if (isAccepted) 200 else 409, """{"code":"changed","key_id":"${fixture.key.keyId}","data":${here[id]}}""")
            }
            method == "DELETE" -> NotesAnswer(200, """{"ok":true}""").also { here.remove(id) }
            else -> {
                val answer = NotesAnswer(200, """{"data":[${here.values.joinToString(",")}]}""")
                listGate?.await()
                answer
            }
        }
    }
}

@OptIn(ExperimentalCoroutinesApi::class)
class NotesControllerTest {

    private suspend fun TestScope.unlocked(server: FakeServer): NotesController {
        val notes = NotesController(server, FakeVault(), { "token" }, {}, backgroundScope, { testScheduler.currentTime }, StandardTestDispatcher(testScheduler))
        notes.comeBack()
        notes.goTo(isInHidden = true)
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
        assertNull(notes.state.value.hiddenItems)
        assertNull(notes.state.value.open)

        notes.unlock(NoteSecret.Passphrase(NotesFixture.passphrase))
        runCurrent()
        assertEquals("not yet saved", notes.state.value.hiddenItems?.single()?.note?.noteTitle)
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

    private suspend fun TestScope.opened(server: FakeServer): NotesController {
        val notes = NotesController(server, FakeVault(), { "token" }, {}, backgroundScope, { testScheduler.currentTime }, StandardTestDispatcher(testScheduler))
        notes.belongTo(NotesFixture.userId)
        notes.comeBack()
        return notes
    }

    private fun TestScope.write(notes: NotesController, title: String): String {
        notes.newNote("")
        notes.edit { JsonObject(it.edited(title = title, text = "- [ ] ") + ("colour" to JsonPrimitive("teal"))) }
        advanceTimeBy(NotesController.SAVE_AFTER_MILLIS + 1)
        runCurrent()
        return notes.state.value.open!!.id
    }

    private fun FakeServer.contentOf(id: String) = Json.parseToJsonElement(plain.getValue(id).getValue("content").jsonPrimitive.content).jsonObject

    @Test
    fun normalNotesNeedNoKeyAndStayWhenTheFolderLocks() = runTest {
        val server = FakeServer()
        val notes = opened(server)

        server.losesAnswers = 1
        val id = write(notes, "shopping")
        advanceTimeBy(NotesController.RETRY_AFTER_MILLIS + 1)
        runCurrent()

        assertEquals(SaveState.SAVED, notes.state.value.open?.save)
        assertEquals("- [ ] ", server.contentOf(id).noteText)
        assertTrue(server.proofs.all { it == null })

        notes.onBackground()
        runCurrent()
        assertEquals("shopping", notes.state.value.open?.note?.noteTitle)
        assertEquals("shopping", notes.state.value.items?.single()?.note?.noteTitle)
    }

    @Test
    fun aNoteHiddenWhileTheFolderIsLockedMovesOnceItIsOpenAndComesBackWhole() = runTest {
        val server = FakeServer()
        val notes = opened(server)
        val id = write(notes, "router")

        notes.hide(id)
        notes.onBackground()
        assertTrue(notes.state.value.isInHidden)
        assertEquals(1, server.plain.size)
        assertEquals(NotesResult.Done, notes.unlock(NoteSecret.Passphrase(NotesFixture.passphrase)))
        runCurrent()

        assertTrue(server.plain.isEmpty())
        assertFalse(server.hidden.toString().contains("router"))
        assertEquals("router", notes.state.value.hiddenItems?.single()?.note?.noteTitle)
        assertTrue(notes.state.value.items!!.isEmpty())

        notes.unhide(id)
        assertTrue(server.hidden.isEmpty())
        assertEquals("teal", server.contentOf(id).getValue("colour").jsonPrimitive.content)
        assertEquals(3, server.plain.getValue(id).getValue("version").jsonPrimitive.int)
        assertNull(notes.state.value.moved)
    }

    @Test
    fun aMoveWhoseAnswerWasLostCountsAsMoved() = runTest {
        val server = FakeServer()
        val notes = opened(server)
        val id = write(notes, "router")
        notes.goTo(isInHidden = true)
        notes.unlock(NoteSecret.Passphrase(NotesFixture.passphrase))
        notes.goTo(isInHidden = false)
        runCurrent()

        server.losesAnswers = 1
        notes.hide(id)

        assertNull(notes.state.value.moved)
        assertEquals("router", notes.state.value.hiddenItems?.single()?.note?.noteTitle)
        assertTrue(notes.state.value.items!!.isEmpty())
    }

    @Test
    fun aListAskedForBeforeADeleteNeverBringsTheNoteBack() = runTest {
        val server = FakeServer()
        val notes = opened(server)
        val id = write(notes, "old")
        notes.closeNote()
        runCurrent()

        val gate = CompletableDeferred<Unit>()
        server.listGate = gate
        backgroundScope.launch { notes.refreshAll() }
        runCurrent()
        assertEquals(NotesResult.Done, notes.delete(id))
        server.listGate = null
        gate.complete(Unit)
        runCurrent()

        assertTrue(notes.state.value.items!!.isEmpty())
    }

    @Test
    fun leavingMyNotesLocksTheFolder() = runTest {
        val server = FakeServer()
        val notes = unlocked(server)

        notes.leave()

        assertFalse(notes.state.value.isUnlocked)
        assertFalse(notes.state.value.isInHidden)
        assertNull(notes.state.value.hiddenItems)
    }

    @Test
    fun aNewNoteStillBeingRetriedCannotBeDeleted() = runTest {
        val server = FakeServer()
        val notes = opened(server)
        server.losesAnswers = 9
        val id = write(notes, "waiting")

        assertEquals(NotesResult.StillSaving, notes.delete(id))
        assertEquals("waiting", notes.state.value.open?.note?.noteTitle)
    }

    @Test
    fun leavingTheAppWhileTheKeyIsBeingSavedKeepsTheFolderLocked() = runTest {
        val server = FakeServer()
        val notes = opened(server)
        notes.goTo(isInHidden = true)
        val made = notes.prepareKey(NotesFixture.passphrase)!!
        notes.newKey = made
        val gate = CompletableDeferred<Unit>()
        server.keyGate = gate
        backgroundScope.launch { notes.create(made) }
        runCurrent()

        notes.onBackground()
        gate.complete(Unit)
        runCurrent()

        assertFalse(notes.state.value.isUnlocked)
        assertNull(notes.state.value.hiddenItems)
    }

    @Test
    fun typingStaysInTheListWhenAnotherDeviceHidesTheNote() = runTest {
        val server = FakeServer()
        val notes = opened(server)
        val id = write(notes, "router")
        notes.edit { it.edited(title = "typed here") }
        server.hidden[id] = server.plain.remove(id)!!
        notes.refreshAll()
        notes.closeNote()
        runCurrent()

        assertEquals("typed here", notes.state.value.items?.single()?.note?.noteTitle)
        notes.openNote(id)
        assertTrue(notes.state.value.open!!.isConflict)
        assertEquals("typed here", notes.state.value.open?.note?.noteTitle)
    }

    @Test
    fun aSaveIsStillRetriedAfterADeleteThatCouldNotReachAiku() = runTest {
        val server = FakeServer()
        val notes = opened(server)
        val id = write(notes, "router")
        server.isOffline = true
        notes.edit { it.edited(title = "changed offline") }
        assertEquals(NotesResult.Offline, notes.delete(id))
        server.isOffline = false
        advanceTimeBy(NotesController.RETRY_AFTER_MILLIS + 1)
        runCurrent()

        assertEquals("changed offline", server.contentOf(id).noteTitle)
    }
}
