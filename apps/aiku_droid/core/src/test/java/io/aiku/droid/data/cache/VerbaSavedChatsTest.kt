package io.aiku.droid.data.cache

import io.aiku.droid.data.api.GoodsOutResult
import io.aiku.droid.data.api.VerbaConversation
import io.aiku.droid.data.api.VerbaMessage
import io.aiku.droid.data.api.VerbaReplyTo
import io.aiku.droid.data.api.VerbaResponses
import io.aiku.droid.data.api.VerbaJson
import io.aiku.droid.data.api.VerbaSlackChannel
import io.aiku.droid.data.api.VerbaSlackDesks
import io.aiku.droid.data.api.VerbaSlackMessage
import io.aiku.droid.data.session.SealedKeyCipher
import io.aiku.droid.ui.inventory.FakeSessions
import kotlinx.coroutines.CoroutineScope
import kotlinx.coroutines.ExperimentalCoroutinesApi
import kotlinx.coroutines.test.TestScope
import kotlinx.coroutines.test.UnconfinedTestDispatcher
import kotlinx.coroutines.test.advanceTimeBy
import kotlinx.coroutines.test.runTest
import org.junit.Assert.assertArrayEquals
import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Assert.assertNotNull
import org.junit.Assert.assertNull
import org.junit.Assert.assertTrue
import org.junit.Test
import java.time.Duration

@OptIn(ExperimentalCoroutinesApi::class)
class VerbaSavedChatsTest {

    private val store = InMemoryVerbaMessageStore()
    private val chat = VerbaSavedPlaces.conversation(CHAT)

    private fun messages(ids: Iterable<Long>) = ids.map { VerbaMessage(id = it, conversationUlid = CHAT, userName = "Ana", body = "Message $it", createdAt = "2026-11-19T09:00:00Z") }

    private fun runSaved(work: suspend TestScope.(CoroutineScope) -> Unit) = runTest(UnconfinedTestDispatcher()) { work(backgroundScope) }

    @Test
    fun `messages come back whole and in order, and are never stored readable`() = runSaved { scope ->
        val saved = testSavedChats(store, scope)
        val rich = VerbaJson.json.decodeFromString<VerbaMessage>(
            """{"id":7,"conversation_ulid":"$CHAT","user_id":3,"user_name":"Ana","body":"secret text","question":null,"reactions":{"👍":[1,2]},"translations":{"5":"halo"},
               "attachments":[{"id":"9","name":"a.pdf","url":"/vx/a"}],"nodes":[{"type":"text","text":"secret text"}],"reply_to":{"id":6,"text":"Message 6"}}""",
        )

        saved.keep(chat, listOf(rich) + messages(listOf(6L)), isWholeChat = true)

        val read = saved.read(chat)
        assertEquals(listOf(6L, 7L), read.map { it.id })
        assertEquals(rich.reactionsByEmoji, read.last().reactionsByEmoji)
        assertEquals(rich.translationsByLanguage, read.last().translationsByLanguage)
        assertEquals(rich.nodes, read.last().nodes)
        assertEquals(rich.attachments, read.last().attachments)
        assertFalse(read.last().hasQuestion)
        assertTrue(store.messages.values.none { it.toString(Charsets.UTF_8).contains("secret") })
    }

    @Test
    fun `only the newest 200 messages of a chat are kept`() = runSaved { scope ->
        val saved = testSavedChats(store, scope)

        saved.keep(chat, messages(1L..260L), isWholeChat = false)

        assertEquals((61L..260L).toList(), store.ordersOf(CHAT))
    }

    @Test
    fun `a page that joins the stored messages keeps the older ones and drops what aiku no longer has`() = runSaved { scope ->
        val saved = testSavedChats(store, scope)
        saved.keep(chat, messages(1L..60L), isWholeChat = false)

        saved.keep(chat, messages((20L..70L) - 45L), isWholeChat = false)

        assertEquals((1L..70L).toList() - 45L, store.ordersOf(CHAT))
    }

    @Test
    fun `a page that does not join replaces the stored messages, so there is never a hole`() = runSaved { scope ->
        val saved = testSavedChats(store, scope)
        saved.keep(chat, messages(1L..60L), isWholeChat = false)

        saved.keep(chat, messages(150L..199L), isWholeChat = false)

        assertEquals((150L..199L).toList(), store.ordersOf(CHAT))
    }

    @Test
    fun `a live message is added only while the chat is followed, and an edit of a stored one always counts`() = runSaved { scope ->
        val saved = testSavedChats(store, scope)
        saved.arrived(chat, messages(listOf(5L)).single())
        assertTrue(store.ordersOf(CHAT).isEmpty())

        saved.keep(chat, messages(1L..3L), isWholeChat = true)
        saved.arrived(chat, messages(listOf(4L)).single())
        saved.stopFollowingAll()
        saved.arrived(chat, messages(listOf(9L)).single())
        saved.arrived(chat, messages(listOf(2L)).single().copy(body = "Edited"))

        assertEquals(listOf(1L, 2L, 3L, 4L), store.ordersOf(CHAT))
        assertEquals("Edited", saved.read(chat)[1].body)
    }

    @Test
    fun `a deleted message goes with the quotes of it`() = runSaved { scope ->
        val saved = testSavedChats(store, scope)
        saved.keep(chat, messages(1L..2L) + messages(listOf(3L)).single().copy(replyTo = VerbaReplyTo(id = 2L, text = "Message 2")), isWholeChat = true)

        saved.removeMessage(CHAT, 2L)

        val read = saved.read(chat)
        assertEquals(listOf(1L, 3L), read.map { it.id })
        assertNull(read.last().replyTo)
    }

    @Test
    fun `unreadable rows forget that chat only`() = runSaved { scope ->
        val saved = testSavedChats(store, scope)
        saved.keep(chat, messages(1L..3L), isWholeChat = true)
        saved.keep(VerbaSavedPlaces.conversation("OTHER"), messages(1L..3L), isWholeChat = true)
        store.messages[Triple(SIGNED_IN_USER, CHAT, 2L)] = ByteArray(40)

        assertTrue(saved.read(chat).isEmpty())
        assertEquals(listOf("OTHER"), store.chats(SIGNED_IN_USER))
    }

    @Test
    fun `signing out erases the messages, the lists and the key`() = runSaved { scope ->
        val sessions = FakeSessions()
        var isKeyDeleted = false
        val saved = testSavedChats(store, scope, sessions, onKeyDeleted = { isKeyDeleted = true })
        saved.start()
        saved.keep(chat, messages(1L..3L), isWholeChat = true)
        saved.keepLists(VerbaSavedLists(conversations = listOf(VerbaConversation(ulid = CHAT))))
        saved.keepSoon(chat, messages(1L..4L), isWholeChat = true)
        assertNotNull(store.savedKey)

        sessions.end()
        advanceTimeBy(DeviceVerbaSavedChats.KEEP_AFTER_MILLIS * 2)

        assertTrue(store.messages.isEmpty())
        assertTrue(store.lists.isEmpty())
        assertNull(store.savedKey)
        assertTrue(isKeyDeleted)
        assertTrue(saved.read(chat).isEmpty())
    }

    @Test
    fun `a chat not opened for 60 days is dropped`() = runSaved { scope ->
        val clock = TestClock()
        testSavedChats(store, scope, clock = clock).run {
            keep(chat, messages(1L..3L), isWholeChat = true)
            keep(VerbaSavedPlaces.conversation("OPENED"), messages(1L..3L), isWholeChat = true)
            clock.now += Duration.ofDays(30)
            markOpened("OPENED")
            clock.now += Duration.ofDays(31)
            read(chat)
        }

        assertEquals(listOf("OPENED"), store.chats(SIGNED_IN_USER))
    }

    @Test
    fun `chats and desks the person can no longer read are deleted, each by its own list`() = runSaved { scope ->
        val saved = testSavedChats(store, scope)
        val desk = VerbaSavedPlaces.desk(8L)
        listOf(CHAT, "LEFT", "GONE").forEach { saved.keep(VerbaSavedPlaces.conversation(it), messages(1L..3L), isWholeChat = true) }
        listOf(8L, 9L).forEach { saved.keep(VerbaSavedPlaces.desk(it), listOf(VerbaSlackMessage(id = 1, ts = "1700000000.000100")), isWholeChat = true) }

        saved.forgetUnlisted(listOf(VerbaConversation(ulid = CHAT), VerbaConversation(ulid = "LEFT", myLeftAt = "2026-11-19T09:00:00Z")))
        assertEquals(setOf(CHAT, "slack:8", "slack:9"), store.chats(SIGNED_IN_USER).toSet())

        saved.forgetUnlisted(VerbaSlackDesks(directChannels = listOf(VerbaSlackChannel(id = 8L))))
        assertEquals(setOf(CHAT, desk.key), store.chats(SIGNED_IN_USER).toSet())
    }

    @Test
    fun `a full list of 100 chats deletes only a missing chat that should have been on it`() = runSaved { scope ->
        val saved = testSavedChats(store, scope)
        val listed = (1..100).map { VerbaConversation(ulid = "CHAT$it", lastMessageAt = "2026-11-10T00:00:00Z") }
        saved.keep(VerbaSavedPlaces.conversation("OLD"), listOf(VerbaMessage(id = 1, createdAt = "2026-11-01T00:00:00Z")), isWholeChat = true)
        saved.keep(VerbaSavedPlaces.conversation("NEW"), listOf(VerbaMessage(id = 1, createdAt = "2026-11-18T00:00:00Z")), isWholeChat = true)

        saved.forgetUnlisted(listed)

        assertEquals(listOf("OLD"), store.chats(SIGNED_IN_USER))
    }

    @Test
    fun `Slack messages are ordered by their time to the microsecond`() {
        assertEquals(1700000000000100L, VerbaSavedPlaces.slackOrderOf("1700000000.000100"))
        assertEquals(1700000000100000L, VerbaSavedPlaces.slackOrderOf("1700000000.1"))
        assertNull(VerbaSavedPlaces.slackOrderOf(""))
        assertEquals(12L, VerbaSavedPlaces.channelIdOf(VerbaSavedPlaces.desk(12L).key))
        assertNull(VerbaSavedPlaces.channelIdOf(CHAT))
    }

    @Test
    fun `the message key is kept sealed and opens again after a restart`() {
        var sealedKey: ByteArray? = null
        val cipher = { SealedKeyCipher(XorCipher(), { sealedKey }, { sealedKey = it }) }
        val sealed = cipher().encrypt("hello".toByteArray())

        assertArrayEquals("hello".toByteArray(), cipher().decrypt(sealed))
    }

    @Test
    fun `only a refusal by aiku itself counts, a firewall page does not`() {
        assertEquals(GoodsOutResult.Forbidden(""), VerbaResponses.failure(403, """{"message":""}"""))
        assertEquals(GoodsOutResult.NotFound("Gone"), VerbaResponses.failure(404, """{"message":"Gone"}"""))
        assertEquals(GoodsOutResult.ServerError(403), VerbaResponses.failure(403, "<html>Blocked</html>"))
        assertEquals(GoodsOutResult.SessionExpired, VerbaResponses.failure(401, ""))
    }

    private companion object {
        const val CHAT = "01CHAT"
    }
}
