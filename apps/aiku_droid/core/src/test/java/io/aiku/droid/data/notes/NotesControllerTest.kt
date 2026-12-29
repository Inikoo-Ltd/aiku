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
import kotlinx.serialization.json.JsonElement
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

private class FakeVault(private val canKeep: Boolean = false, private val keeps: Boolean = true) : NoteKeyVault {
    val kept = mutableMapOf<Pair<Long, String>, ByteArray>()
    val only = mutableSetOf<Pair<Long, String>>()

    override fun knownKeyId(userId: Long): String? = null
    override fun remember(userId: Long, keyId: String) = Unit
    override fun forgetKnown(userId: Long) = Unit
    override fun canKeep() = canKeep
    override fun canBeTheOnlyPlace() = canKeep
    override fun holds(userId: Long, keyId: String) = userId to keyId in kept
    override fun keeping(userId: Long, keyId: String): Cipher? = if (canKeep) Cipher.getInstance("AES/GCM/NoPadding") else null
    override fun keep(userId: Long, keyId: String, dataKey: ByteArray, confirmed: Cipher, isTheOnlyPlace: Boolean): Boolean {
        if (keeps) {
            kept[userId to keyId] = dataKey.copyOf()
            if (isTheOnlyPlace) only += userId to keyId
        }
        return keeps
    }
    override fun opening(userId: Long, keyId: String): Cipher? = keeping(userId, keyId)
    override fun open(userId: Long, keyId: String, confirmed: Cipher): ByteArray? = kept[userId to keyId]?.copyOf()
    override fun drop(userId: Long, keyId: String) {
        kept.remove(userId to keyId)
        only -= userId to keyId
    }
    override fun isTheOnlyPlace(userId: Long, keyId: String) = userId to keyId in only
    override fun isAlsoElsewhere(userId: Long, keyId: String) {
        only -= userId to keyId
    }
}

private class FakeServer : NotesApi {
    val saves = mutableListOf<JsonObject>()
    var losesAnswers = 0
    var refusesProof = false
    var isOffline = false
    var hasOwnKey = false
    var ownKey: Map<String, JsonElement>? = null
    var losesKeyAnswers = 0
    var isPasswordConfirmed = true
    var onNewKey: (String) -> Unit = {}
    var keyGate: CompletableDeferred<Unit>? = null
    var listGate: CompletableDeferred<Unit>? = null
    val proofs = mutableListOf<String?>()
    var categories = "[]"
    var refusesCategories = false
    var categoryGate: CompletableDeferred<Unit>? = null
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
            hasOwnKey && path.startsWith("key") -> {
                if (method == "POST") {
                    if (ownKey != null) return NotesAnswer(409, """{"code":"changed"}""")
                    onNewKey(sent!!.getValue("key_id").jsonPrimitive.content)
                    ownKey = sent + ("revision" to JsonPrimitive(1))
                }
                val isProven = isPasswordConfirmed || (proof != null && proof == ownKey?.get("write_proof")?.jsonPrimitive?.content)
                if (method == "PATCH" && !isProven) return NotesAnswer(423, """{"message":"Confirm your password first."}""")
                if (method == "PATCH") {
                    if (number("revision") != ownKey!!.getValue("revision").jsonPrimitive.int) return NotesAnswer(409, """{"code":"changed"}""")
                    ownKey = ownKey!! + sent!! + ("revision" to JsonPrimitive(number("revision")!! + 1))
                }
                val key = ownKey?.let(::JsonObject)
                if (method != "GET" && losesKeyAnswers-- > 0) null else NotesAnswer(200, """{"user_id":${fixture.userId},"exists":${key != null},"key_id":${key?.get("key_id")},"is_open":$isPasswordConfirmed,"key":${key.takeIf { isProven }}}""")
            }
            path == "key" -> NotesAnswer(200, """{"user_id":${fixture.userId},"exists":true,"key_id":"${fixture.key.keyId}","is_open":true,"key":${fixture.all.getValue("key")}}""")
            path == "categories" -> {
                if (method == "PUT") {
                    categoryGate?.await()
                    if (refusesCategories) return NotesAnswer(500, "{}")
                    categories = sent!!.getValue("categories").toString()
                }
                NotesAnswer(200, """{"data":$categories}""")
            }
            path == "key/passphrase" -> call(token, "GET", "key", null, null)!!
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

    private suspend fun TestScope.unlocked(server: FakeServer, vault: FakeVault = FakeVault()): NotesController {
        val notes = NotesController(server, vault, { "token" }, {}, backgroundScope, { testScheduler.currentTime }, StandardTestDispatcher(testScheduler))
        notes.comeBack()
        notes.goTo(isInHidden = true)
        assertEquals(NotesResult.Done, notes.unlock(NoteSecret.Passphrase(NotesFixture.passphrase)))
        runCurrent()
        return notes
    }

    @Test
    fun categoriesFollowAnotherDeviceButNeverOverASaveStillOnItsWay() = runTest {
        val server = FakeServer()
        server.categories = """[{"id":"a","name":"Work","items":["n1"]}]"""
        val notes = NotesController(server, FakeVault(), { "token" }, {}, backgroundScope, { testScheduler.currentTime }, StandardTestDispatcher(testScheduler))
        val names = { notes.state.value.categories?.map { it.name } }

        notes.saveCategories(emptyList()) {}
        runCurrent()
        assertEquals("""[{"id":"a","name":"Work","items":["n1"]}]""", server.categories)

        notes.comeBack()
        assertEquals(listOf("Work"), names())

        server.categories = """[{"id":"a","name":"Office"}]"""
        notes.onLive("""{"note_id":null,"version":null,"key_changed":false,"plain":true,"categories":true}""")
        assertEquals(listOf("Office"), names())

        server.categoryGate = CompletableDeferred()
        notes.saveCategories(notes.state.value.categories!!.map { it.copy(name = "Mine", items = listOf("n1")) }) {}
        runCurrent()
        notes.onLive("""{"plain":true,"categories":true}""")
        assertEquals(listOf("Mine"), names())
        server.categoryGate!!.complete(Unit)
        runCurrent()
        assertEquals(listOf("Mine"), names())
        assertEquals("""[{"id":"a","name":"Mine","items":["n1"]}]""", server.categories)

        var refusals = 0
        server.refusesCategories = true
        notes.saveCategories(emptyList()) { refusals++ }
        runCurrent()
        assertEquals(listOf("Mine"), names())
        assertEquals(1, refusals)
    }

    @Test
    fun aWaitingCategorySaveNeverGoesOutForTheNextPerson() = runTest {
        val server = FakeServer()
        server.categories = """[{"id":"a","name":"Mine"}]"""
        var signIn = "token"
        val notes = NotesController(server, FakeVault(), { signIn }, {}, backgroundScope, { testScheduler.currentTime }, StandardTestDispatcher(testScheduler))
        notes.belongTo(1)
        notes.comeBack()
        server.categoryGate = CompletableDeferred()
        listOf("First", "Second").forEach { name -> notes.saveCategories(notes.state.value.categories!!.map { it.copy(name = name) }) {} }
        runCurrent()
        signIn = "next"
        server.categoryGate!!.complete(Unit)
        runCurrent()
        notes.belongTo(2)
        runCurrent()
        assertEquals("""[{"id":"a","name":"First"}]""", server.categories)
        assertEquals(null, notes.state.value.categories)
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

    @Test
    fun signingOutKeepsTheOnlyKeyOnThisPhone() = runTest {
        val vault = FakeVault(canKeep = true)
        val notes = unlocked(FakeServer(), vault)
        notes.keepOnDevice(notes.keepCipher()!!)
        val place = NotesFixture.userId to NotesFixture.key.keyId
        vault.only += place

        notes.belongTo(null)
        notes.belongTo(NotesFixture.userId + 1)
        notes.belongTo(NotesFixture.userId)
        notes.goTo(isInHidden = true)

        assertEquals(setOf(place), vault.kept.keys.toSet())
        assertEquals(true, notes.state.value.canUseDevice)
        assertEquals(true, notes.state.value.isTheOnlyPlace)
        notes.unlockWithDevice(notes.deviceUnlockCipher()!!)
        runCurrent()
        assertEquals(true, notes.state.value.isUnlocked)
    }

    @Test
    fun aCancelledSetUpKeepsNoKeyAndAsksAikuNothing() = runTest {
        val vault = FakeVault(canKeep = true)
        val server = FakeServer().apply { hasOwnKey = true }
        val notes = NotesController(server, vault, { "token" }, {}, backgroundScope, { testScheduler.currentTime }, StandardTestDispatcher(testScheduler))
        notes.belongTo(NotesFixture.userId)
        val made = notes.prepareKey("one two three four five six seven")!!

        assertEquals(NotesResult.Done, notes.setUpWithDevice(made, confirmed = null))
        assertNull(server.ownKey)
        assertEquals(0, vault.kept.size)
        assertEquals(0, vault.only.size)
    }

    @Test
    fun savingTheWordsNeedsTheOpenFolderAndEndsTheWarning() = runTest {
        val vault = FakeVault(canKeep = true)
        val notes = unlocked(FakeServer(), vault)
        notes.keepOnDevice(notes.keepCipher()!!)
        vault.only += NotesFixture.userId to NotesFixture.key.keyId

        assertEquals(NotesResult.Done, notes.changePassphrase(NoteSecret.OnThisPhone, "one two three four five six seven"))
        assertEquals(0, vault.only.size)
        notes.lock()
        assertEquals(NotesResult.Wrong, notes.changePassphrase(NoteSecret.OnThisPhone, "one two three four five six seven"))
    }

    private suspend fun TestScope.setUp(server: FakeServer, vault: FakeVault): Pair<NotesController, NotesResult> {
        server.hasOwnKey = true
        val notes = NotesController(server, vault, { "token" }, {}, backgroundScope, { testScheduler.currentTime }, StandardTestDispatcher(testScheduler))
        notes.belongTo(NotesFixture.userId)
        notes.goTo(isInHidden = true)
        val made = notes.prepareKey("one two three four five six seven")!!
        val result = notes.setUpWithDevice(made, notes.setUpCipher(made)!!)
        runCurrent()
        return notes to result
    }

    @Test
    fun thePhoneHoldsTheMarkedKeyBeforeAikuHearsOfItAlsoWhenTheAnswerIsLost() = runTest {
        for (lost in 0..1) {
            val vault = FakeVault(canKeep = true)
            val server = FakeServer().apply { losesKeyAnswers = lost }
            var wasKept = false
            server.onNewKey = { keyId -> wasKept = (NotesFixture.userId to keyId).let { it in vault.kept && it in vault.only } }
            val (notes, result) = setUp(server, vault)

            assertEquals(NotesResult.Done, result)
            assertTrue(wasKept)
            assertTrue(notes.state.value.isUnlocked)
            assertTrue(notes.state.value.isTheOnlyPlace)
        }
    }

    @Test
    fun aPhoneThatCannotKeepTheKeyTellsAikuNothing() = runTest {
        val server = FakeServer()
        val (_, result) = setUp(server, FakeVault(canKeep = true, keeps = false))

        assertEquals(NotesResult.Unsupported, result)
        assertNull(server.ownKey)
    }

    @Test
    fun aSecondPhoneSettingUpDoesNotReplaceTheKeyOfTheFirst() = runTest {
        val server = FakeServer()
        setUp(server, FakeVault(canKeep = true))
        val first = server.ownKey
        val (second, result) = setUp(server, FakeVault(canKeep = true))

        assertEquals(NotesResult.Changed, result)
        assertEquals(first, server.ownKey)
        assertFalse(second.state.value.isUnlocked)
        assertFalse(second.state.value.isTheOnlyPlace)
    }

    @Test
    fun leavingTheAppToSaveTheWordsShowsTheSameWordsAgainAndTheyOpenTheFolder() = runTest {
        val list = List(499) { "word$it" }
        val server = FakeServer().apply { isPasswordConfirmed = false }
        val (notes, _) = setUp(server, FakeVault(canKeep = true))
        notes.load()
        val shown = notes.backupWords(list)!!

        notes.onBackground()
        assertNull(notes.backupWords(list))
        notes.load()
        assertNull(notes.state.value.info?.key)
        notes.unlockWithDevice(notes.deviceUnlockCipher()!!)
        runCurrent()
        notes.load()
        assertEquals(shown, notes.backupWords(list))

        server.losesKeyAnswers = 1
        assertEquals(NotesResult.Done, notes.changePassphrase(NoteSecret.OnThisPhone, shown))
        assertFalse(notes.state.value.isTheOnlyPlace)
        assertFalse(notes.backupWords(list) == shown)
        notes.lock()
        server.isPasswordConfirmed = true
        notes.load()
        assertEquals(NotesResult.Done, notes.unlock(NoteSecret.Passphrase(shown)))
    }

    @Test
    fun leavingTheAppToSaveTheRecoveryKeyLetsTheResetGoOnAfterTheDeviceUnlock() = runTest {
        val (notes, _) = setUp(FakeServer(), FakeVault(canKeep = true))
        assertEquals(NotesResult.Done, notes.checkReset(NoteSecret.OnThisPhone))
        val made = notes.prepareKey("one two three four five six seven")!!
        notes.newKey = made
        notes.isNewKeyForReset = true
        val generation = notes.state.value.generation

        notes.onBackground()
        assertFalse(notes.state.value.isUnlocked)
        assertEquals(NotesResult.Wrong, notes.checkReset(NoteSecret.OnThisPhone))

        assertTrue(notes.isOpenedByDevice(notes.deviceUnlockCipher()!!))
        assertEquals(NotesResult.Done, notes.checkReset(NoteSecret.OnThisPhone))
        assertTrue(notes.isOpenedByDevice(notes.deviceUnlockCipher()!!))
        assertEquals(made, notes.newKey)
        assertEquals(generation, notes.state.value.generation)
    }

    @Test
    fun theUnlockPromptComesOnlyOnceAndNeverAfterALock() = runTest {
        val (notes, _) = setUp(FakeServer(), FakeVault(canKeep = true))
        notes.lock()
        assertFalse(notes.takeJustEntered())

        notes.goTo(isInHidden = false)
        notes.goTo(isInHidden = true)
        assertTrue(notes.takeJustEntered())
        assertFalse(notes.takeJustEntered())
    }
}
