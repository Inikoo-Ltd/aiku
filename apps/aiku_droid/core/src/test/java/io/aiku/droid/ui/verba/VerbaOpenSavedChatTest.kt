package io.aiku.droid.ui.verba

import io.aiku.droid.data.api.AttachmentDownload
import io.aiku.droid.data.api.GoodsOutResult
import io.aiku.droid.data.api.VerbaApi
import io.aiku.droid.data.api.VerbaClient
import io.aiku.droid.data.api.VerbaConversation
import io.aiku.droid.data.api.VerbaCoworker
import io.aiku.droid.data.api.VerbaMessage
import io.aiku.droid.data.api.VerbaRange
import io.aiku.droid.data.api.VerbaSlackChannel
import io.aiku.droid.data.api.VerbaSlackDesks
import io.aiku.droid.data.api.VerbaSlackMessage
import io.aiku.droid.data.api.VerbaUpload
import io.aiku.droid.data.cache.DeviceVerbaSavedChats
import io.aiku.droid.data.cache.InMemoryVerbaMessageStore
import io.aiku.droid.data.cache.VerbaSavedLists
import io.aiku.droid.data.cache.VerbaSavedPlaces
import io.aiku.droid.data.cache.testSavedChats
import io.aiku.droid.data.live.LiveEvent
import io.aiku.droid.data.live.LiveEventNames
import io.aiku.droid.data.session.SavedVerbaDraft
import io.aiku.droid.data.session.VerbaDraftStore
import io.aiku.droid.ui.goodsout.problem
import io.aiku.droid.ui.inventory.FakeSessions
import kotlinx.coroutines.CompletableDeferred
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.ExperimentalCoroutinesApi
import kotlinx.coroutines.test.TestScope
import kotlinx.coroutines.test.UnconfinedTestDispatcher
import kotlinx.coroutines.test.advanceTimeBy
import kotlinx.coroutines.test.resetMain
import kotlinx.coroutines.test.runTest
import kotlinx.coroutines.test.setMain
import kotlinx.serialization.json.JsonElement
import org.junit.After
import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Assert.assertNotNull
import org.junit.Assert.assertNull
import org.junit.Assert.assertTrue
import org.junit.Before
import org.junit.Test
import java.io.File

@OptIn(ExperimentalCoroutinesApi::class)
class VerbaOpenSavedChatTest {

    private class FakeVerbaApi : VerbaApi {
        val answers = mutableMapOf<String, GoodsOutResult<String>>()
        val asked = mutableListOf<Pair<String, List<Pair<String, String>>>>()
        val posted = mutableListOf<String>()
        var answering = CompletableDeferred(Unit)

        override suspend fun get(token: String, path: String, parameters: List<Pair<String, String>>): GoodsOutResult<String> {
            asked += path to parameters
            answering.await()
            return answers[path] ?: GoodsOutResult.Unreachable
        }

        override suspend fun post(token: String, path: String, body: JsonElement): GoodsOutResult<String> {
            posted += path
            return GoodsOutResult.Loaded("{}")
        }

        override suspend fun patch(token: String, path: String, body: JsonElement): GoodsOutResult<String> = GoodsOutResult.Loaded("{}")

        override suspend fun delete(token: String, path: String, body: JsonElement?): GoodsOutResult<String> = GoodsOutResult.Loaded("{}")

        override suspend fun postParts(token: String, path: String, fields: List<Pair<String, String>>, files: List<Pair<String, VerbaUpload>>): GoodsOutResult<String> =
            GoodsOutResult.Loaded("{}")

        override suspend fun download(token: String, url: String, target: File): AttachmentDownload = AttachmentDownload.Refused(message = "")

        override suspend fun putPart(token: String, url: String, part: VerbaUpload): String? = null

        override fun readRange(token: String, url: String, start: Long, length: Int): VerbaRange? = null

        override fun urlOf(path: String): String = path
    }

    private object NoDrafts : VerbaDraftStore {
        override fun read(userId: Long): Map<String, SavedVerbaDraft> = emptyMap()
        override fun save(userId: Long, drafts: Map<String, SavedVerbaDraft>) = Unit
        override fun clear() = Unit
    }

    private val main = UnconfinedTestDispatcher()
    private val api = FakeVerbaApi()
    private val store = InMemoryVerbaMessageStore()
    private val sessions = FakeSessions()

    @Before
    fun useTestMainDispatcher() = Dispatchers.setMain(main)

    @After
    fun restoreMainDispatcher() = Dispatchers.resetMain()

    private fun runChat(work: suspend TestScope.(DeviceVerbaSavedChats, VerbaDrafts) -> Unit) = runTest(main) {
        work(testSavedChats(store, backgroundScope, sessions), VerbaDrafts(NoDrafts, sessions, backgroundScope))
    }

    private fun message(id: Long, text: String = "Message $id") = VerbaMessage(id = id, conversationUlid = CHAT, userId = 3, body = text, createdAt = "2026-11-19T09:00:00Z")

    private fun page(ids: Iterable<Long>) =
        GoodsOutResult.Loaded("""{"data":[${ids.joinToString(",") { """{"id":$it,"conversation_ulid":"$CHAT","user_id":3,"body":"Message $it"}""" }}]}""")

    private fun deskPage(seconds: Iterable<Long>, nextCursor: String?) = GoodsOutResult.Loaded(
        """{"channel":{"id":8,"name":"qa"},"data":[${seconds.joinToString(",") { """{"id":$it,"ts":"$it.000100"}""" }}],"next_cursor":${nextCursor?.let { "\"$it\"" } ?: "null"}}""",
    )

    private fun chatOf(saved: DeviceVerbaSavedChats, drafts: VerbaDrafts) = VerbaChatViewModel(VerbaClient(api, sessions), drafts, CHAT, saved = saved)

    private fun liveMessage(id: Long) = LiveEvent("personal", LiveEventNames.STAFF_MESSAGE, """{"id":$id,"conversation_ulid":"$CHAT","user_id":3,"body":"Message $id"}""")

    @Test
    fun `offline the saved copy shows, says so, and marks and saves nothing`() = runChat { saved, drafts ->
        saved.keep(VerbaSavedPlaces.conversation(CHAT), (1L..3L).map { message(it) }, isWholeChat = false)
        val chat = chatOf(saved, drafts)

        chat.startWatching()
        chat.onLiveEvent(liveMessage(9), myId = 1)
        advanceTimeBy(DeviceVerbaSavedChats.KEEP_AFTER_MILLIS * 2)

        assertEquals(listOf(1L, 2L, 3L, 9L), chat.state.value.messages.map { it.id })
        assertTrue(chat.state.value.isShowingSavedOnly)
        assertFalse(chat.state.value.isLoading)
        assertEquals(listOf(1L, 2L, 3L), store.ordersOf(CHAT))
        assertTrue(api.posted.none { it.endsWith("/read") })
    }

    @Test
    fun `once aiku answers the fresh page replaces the saved copy and joins it in the store`() = runChat { saved, drafts ->
        saved.keep(VerbaSavedPlaces.conversation(CHAT), (1L..60L).map { message(it, "Old $it") }, isWholeChat = false)
        val chat = chatOf(saved, drafts)
        chat.startWatching()
        assertEquals(60, chat.state.value.messages.size)

        api.answers["conversations/$CHAT/messages"] = page((21L..71L) - 50L)
        chat.catchUp()
        advanceTimeBy(DeviceVerbaSavedChats.KEEP_AFTER_MILLIS * 2)

        assertEquals((21L..71L).toList() - 50L, chat.state.value.messages.map { it.id })
        assertFalse(chat.state.value.isShowingSavedOnly)
        assertTrue(chat.state.value.hasOlder)
        assertEquals((1L..71L).toList() - 50L, store.ordersOf(CHAT))
        assertEquals("Message 21", saved.read(VerbaSavedPlaces.conversation(CHAT))[20].body)
    }

    @Test
    fun `messages missed while away never leave a hole in the chat`() = runChat { saved, drafts ->
        api.answers["conversations/$CHAT/messages"] = page(1L..50L)
        val chat = chatOf(saved, drafts)
        chat.startWatching()

        api.answers["conversations/$CHAT/messages"] = page(101L..150L)
        chat.onLiveEvent(liveMessage(150), myId = 1)
        chat.catchUp()
        advanceTimeBy(DeviceVerbaSavedChats.KEEP_AFTER_MILLIS * 2)

        assertEquals((101L..150L).toList(), chat.state.value.messages.map { it.id })
        assertTrue(chat.state.value.hasOlder)
        assertEquals((101L..150L).toList(), store.ordersOf(CHAT))
    }

    @Test
    fun `a chat aiku refuses is deleted from the phone and leaves the screen`() = runChat { saved, drafts ->
        saved.keep(VerbaSavedPlaces.conversation(CHAT), (1L..3L).map { message(it) }, isWholeChat = false)
        api.answers["conversations/$CHAT/messages"] = GoodsOutResult.Forbidden("")
        val chat = chatOf(saved, drafts)

        chat.startWatching()

        assertTrue(chat.state.value.messages.isEmpty())
        assertNotNull(chat.state.value.problem)
        assertTrue(store.messages.isEmpty())
    }

    @Test
    fun `a saved Slack half shows in its direct chat before aiku answers`() = runChat { saved, drafts ->
        saved.keep(VerbaSavedPlaces.conversation(CHAT), listOf(message(1)), isWholeChat = true)
        saved.keep(VerbaSavedPlaces.desk(8), listOf(VerbaSlackMessage(id = 5, ts = "1700000000.000100", sentAt = "2026-11-19T10:00:00Z")), isWholeChat = true)
        val chat = chatOf(saved, drafts)

        chat.startWatching()
        chat.knowSlackDesk(8)

        assertEquals(listOf(1L, VerbaDirectSlackRules.localIdOf(5)), chat.state.value.messages.map { it.id })
        assertEquals(listOf(1L), chat.state.value.verbaMessages.map { it.id })
    }

    @Test
    fun `a saved Slack half leaves the chat when aiku refuses it`() = runChat { saved, drafts ->
        saved.keep(VerbaSavedPlaces.desk(8), listOf(VerbaSlackMessage(id = 5, ts = "1700000000.000100", sentAt = "2026-11-19T10:00:00Z")), isWholeChat = true)
        api.answers["conversations"] = GoodsOutResult.Loaded("""{"data":[{"ulid":"$CHAT","type":"dm"}]}""")
        api.answers["conversations/$CHAT/messages"] = page(1L..3L)
        val chat = chatOf(saved, drafts)
        chat.startWatching()
        chat.knowSlackDesk(8)
        assertEquals(4, chat.state.value.messages.size)

        api.answers["conversations/$CHAT/slack-messages"] = GoodsOutResult.Forbidden("")
        chat.catchUp()

        assertEquals(listOf(1L, 2L, 3L), chat.state.value.messages.map { it.id })
        assertFalse(chat.state.value.isShowingSavedOnly)
    }

    @Test
    fun `a V·Desk opens from its saved copy and catches up`() = runChat { saved, drafts ->
        saved.keep(VerbaSavedPlaces.desk(8), (101L..103L).map { VerbaSlackMessage(id = it, ts = "$it.000100") }, isWholeChat = false)
        val desk = VerbaSlackChatViewModel(VerbaClient(api, sessions), drafts, 8, saved)

        desk.startWatching()

        assertEquals(listOf(103L, 102L, 101L), desk.state.value.messages.map { it.id })
        assertTrue(desk.state.value.isShowingSavedOnly)
        assertTrue(api.posted.none { it.endsWith("/read") })

        api.answers["slack/8/messages"] = deskPage(102L..105L, nextCursor = "older")
        desk.load()
        advanceTimeBy(DeviceVerbaSavedChats.KEEP_AFTER_MILLIS * 2)

        assertEquals(listOf(105L, 104L, 103L, 102L), desk.state.value.messages.map { it.id })
        assertEquals("older", desk.state.value.nextCursor)
        assertFalse(desk.state.value.isShowingSavedOnly)
        assertEquals((101L..105L).map { it * 1_000_000 + 100 }, store.ordersOf("slack:8"))
        assertTrue("slack/8/read" in api.posted)
    }

    @Test
    fun `recent chats are fetched without marking them read, and stop when the connection is lost`() = runChat { saved, _ ->
        val recent = VerbaRecentChats(VerbaClient(api, sessions), saved) { it != "UNLISTED" }
        api.answers["conversations/$CHAT/messages"] = page(1L..3L)
        api.answers["conversations/UNLISTED/messages"] = page(1L..3L)

        recent.fetchAll(listOf(CHAT, "UNLISTED"))
        assertEquals(listOf(CHAT), store.chats(io.aiku.droid.data.cache.SIGNED_IN_USER))
        assertTrue(api.asked.all { ("mark_read" to "0") in it.second })

        api.asked.clear()
        recent.fetchAll(listOf("LOST1", "LOST2", "LOST3", "LOST4", "LOST5"))
        assertTrue(api.asked.size <= 2)
    }

    @Test
    fun `the 20 most recently active chats and desks are chosen, closed and left ones not`() {
        val hub = VerbaHubState(
            conversations = (10..30).map { VerbaConversation(ulid = "CHAT$it", lastMessageAt = "2026-11-${it}T09:00:00Z") } +
                VerbaConversation(ulid = "LEFT", lastMessageAt = "2026-12-01T09:00:00Z", myLeftAt = "2026-12-01T10:00:00Z"),
            desks = VerbaSlackDesks(
                channels = listOf(VerbaSlackChannel(id = 8, lastMessageAt = "2026-12-01T09:00:00Z"), VerbaSlackChannel(id = 9, isClosed = true, lastMessageAt = "2026-12-01T09:00:00Z")),
            ),
        )

        val keys = VerbaRecentChats.keysOf(hub)

        assertEquals(20, keys.size)
        assertEquals(listOf("slack:8", "CHAT30", "CHAT29"), keys.take(3))
        assertFalse("LEFT" in keys)
    }

    @Test
    fun `saved lists show offline also when aiku could not be reached before they were read`() {
        val lists = VerbaSavedLists(conversations = listOf(VerbaConversation(ulid = CHAT)), coworkers = listOf(VerbaCoworker(id = 3, isOnCall = true)))
        val fresh = VerbaHubState(hasLoaded = true, conversations = listOf(VerbaConversation(ulid = "FRESH")))

        val failedFirst = VerbaSavedRules.restored(VerbaHubState(hasLoaded = true, problem = GoodsOutResult.Unreachable.problem()), lists)
        val savedFirst = VerbaSavedRules.restored(VerbaHubState(isLoading = true), lists)

        assertEquals(listOf(CHAT), failedFirst.conversations.map { it.ulid })
        assertNotNull(failedFirst.problem)
        assertEquals(listOf(CHAT), savedFirst.conversations.map { it.ulid })
        assertTrue(savedFirst.hasLoaded)
        assertFalse(savedFirst.coworkers.single().isOnCall)
        assertEquals(fresh, VerbaSavedRules.restored(fresh, lists))
    }

    private fun listed(lastMessageAt: String) =
        GoodsOutResult.Loaded("""{"data":[{"ulid":"$CHAT","last_message_at":"$lastMessageAt"}],"avatars":{}}""")

    private fun answerLists() {
        api.answers["settings"] = GoodsOutResult.Loaded("""{"data":{}}""")
        api.answers["conversations"] = listed("2026-12-29T09:00:00Z")
        api.answers["slack-desks"] = GoodsOutResult.Loaded("""{"data":{}}""")
        api.answers["coworkers"] = GoodsOutResult.Loaded("""{"data":[]}""")
    }

    @Test
    fun `after a reconnect a chat that is not open is fetched again, also when the first try fails`() = runChat { saved, _ ->
        answerLists()
        api.answers["conversations/$CHAT/messages"] = page(1L..3L)
        val hub = VerbaHubViewModel(VerbaClient(api, sessions), 1, VerbaFront(), saved)
        hub.refresh()
        advanceTimeBy(VerbaRecentChats.FETCH_AFTER_MILLIS + 1)
        assertEquals(listOf(1L, 2L, 3L), store.ordersOf(CHAT))

        api.answers["conversations"] = listed("2026-12-29T10:00:00Z")
        api.answers["conversations/$CHAT/messages"] = GoodsOutResult.ServerError(500)
        hub.onReconnected()
        advanceTimeBy(VerbaRecentChats.FETCH_AFTER_MILLIS + VerbaRecentChats.SPREAD_RECONNECTS_MILLIS + 1)
        assertEquals(listOf(1L, 2L, 3L), store.ordersOf(CHAT))

        api.answers["conversations/$CHAT/messages"] = page(1L..5L)
        advanceTimeBy(VerbaRecentChats.RETRY_AFTER_MILLIS.first())
        assertEquals(listOf(1L, 2L, 3L, 4L, 5L), store.ordersOf(CHAT))
    }

    @Test
    fun `each minute only presence is asked again`() = runChat { saved, _ ->
        answerLists()
        api.answers["conversations/$CHAT/messages"] = page(1L..3L)
        api.answers["coworkers"] = GoodsOutResult.Loaded("""{"data":[{"id":2,"name":"Ani","status":{"emoji":"🎧","text":"Focus","until":null}}],"me":{"staff_status":{"text":"At lunch"}}}""")
        val hub = VerbaHubViewModel(VerbaClient(api, sessions), 1, VerbaFront(), saved)
        hub.refresh()
        advanceTimeBy(1)
        val minuteBefore = hub.state.value.minute
        assertEquals("Focus", hub.state.value.coworker(2)?.status?.text)
        assertEquals("At lunch", hub.state.value.myPresence?.status?.text)
        api.asked.clear()

        api.answers["coworkers"] = GoodsOutResult.Loaded("""{"data":[{"id":2,"name":"Ani","status":null,"leave_until":"2099-01-01"}],"me":{"staff_status":null}}""")
        hub.refreshPresence()
        advanceTimeBy(1)

        assertEquals(listOf("coworkers"), api.asked.map { it.first })
        assertEquals(minuteBefore + 1, hub.state.value.minute)
        assertNull(hub.state.value.coworker(2)?.status)
        assertEquals("2099-01-01", hub.state.value.coworker(2)?.leaveUntil)
        assertNull(hub.state.value.myPresence?.status)

        api.answers["coworkers"] = GoodsOutResult.Unreachable
        hub.refreshPresence()
        advanceTimeBy(1)

        assertEquals("Ani", hub.state.value.coworker(2)?.name)
        assertNull(hub.state.value.problem)
    }

    private fun fetchesOf(chat: String) = api.asked.count { it.first == "conversations/$chat/messages" }

    @Test
    fun `a message deleted while disconnected leaves the saved copy, though the chat has nothing newer`() = runChat { saved, _ ->
        answerLists()
        api.answers["conversations/$CHAT/messages"] = page(1L..3L)
        val hub = VerbaHubViewModel(VerbaClient(api, sessions), 1, VerbaFront(), saved) { testScheduler.currentTime }
        hub.refresh()
        advanceTimeBy(VerbaRecentChats.FETCH_AFTER_MILLIS + VerbaRecentChats.UNCHANGED_AGAIN_AFTER_MILLIS + 1)
        assertEquals(1, fetchesOf(CHAT))

        api.answers["conversations/$CHAT/messages"] = page(listOf(1L, 3L))
        hub.onReconnected()
        advanceTimeBy(VerbaRecentChats.FETCH_AFTER_MILLIS + VerbaRecentChats.SPREAD_RECONNECTS_MILLIS + 1)

        assertEquals(listOf(1L, 3L), store.ordersOf(CHAT))
    }

    @Test
    fun `reconnecting again and again fetches an unchanged chat once, when its five minutes are over`() = runChat { saved, _ ->
        answerLists()
        api.answers["conversations/$CHAT/messages"] = page(1L..3L)
        val hub = VerbaHubViewModel(VerbaClient(api, sessions), 1, VerbaFront(), saved) { testScheduler.currentTime }
        hub.refresh()
        advanceTimeBy(VerbaRecentChats.FETCH_AFTER_MILLIS + 1)

        api.answers["conversations/$CHAT/messages"] = page(listOf(1L, 3L))
        repeat(3) {
            hub.onReconnected()
            advanceTimeBy(VerbaRecentChats.FETCH_AFTER_MILLIS + VerbaRecentChats.SPREAD_RECONNECTS_MILLIS + 1)
        }
        assertEquals(1, fetchesOf(CHAT))
        assertEquals(listOf(1L, 2L, 3L), store.ordersOf(CHAT))

        advanceTimeBy(VerbaRecentChats.UNCHANGED_AGAIN_AFTER_MILLIS)
        assertEquals(2, fetchesOf(CHAT))
        assertEquals(listOf(1L, 3L), store.ordersOf(CHAT))

        advanceTimeBy(VerbaRecentChats.UNCHANGED_AGAIN_AFTER_MILLIS * 3)
        assertEquals(2, fetchesOf(CHAT))
    }

    @Test
    fun `a new message in a chat that is not kept up to date fetches that chat`() = runChat { saved, _ ->
        answerLists()
        api.answers["conversations/$CHAT/messages"] = page(1L..3L)
        val hub = VerbaHubViewModel(VerbaClient(api, sessions), 1, VerbaFront(), saved)
        hub.refresh()
        advanceTimeBy(VerbaRecentChats.FETCH_AFTER_MILLIS + 1)

        saved.stopFollowingAll()
        api.answers["conversations/$CHAT/messages"] = page(1L..9L)
        hub.onChatEvent(liveMessage(9))
        assertEquals(listOf(1L, 2L, 3L), store.ordersOf(CHAT))
        advanceTimeBy(VerbaRecentChats.FETCH_AGAIN_AFTER_MILLIS + 1)
        assertEquals((1L..9L).toList(), store.ordersOf(CHAT))
    }

    @Test
    fun `only a refresh asked for by hand shows as refreshing, not one after a push`() = runChat { saved, _ ->
        answerLists()
        val hub = VerbaHubViewModel(VerbaClient(api, sessions), 1, VerbaFront(), saved)
        hub.refresh()

        api.answering = CompletableDeferred()
        hub.refresh()
        assertTrue(hub.state.value.isLoading)
        assertFalse(hub.state.value.isRefreshingByHand)

        hub.refreshByHand()
        assertTrue(hub.state.value.isRefreshingByHand)

        api.answering.complete(Unit)
        assertFalse(hub.state.value.isLoading)
        assertFalse(hub.state.value.isRefreshingByHand)
    }

    private companion object {
        const val CHAT = "01CHAT"
    }
}
