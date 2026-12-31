package io.aiku.droid.ui.verba

import io.aiku.droid.data.api.AttachmentDownload
import io.aiku.droid.data.api.GoodsOutResult
import io.aiku.droid.data.api.VerbaApi
import io.aiku.droid.data.api.VerbaClient
import io.aiku.droid.data.api.VerbaRange
import io.aiku.droid.data.api.VerbaUpload
import io.aiku.droid.data.session.SavedVerbaDraft
import io.aiku.droid.data.session.VerbaDraftStore
import io.aiku.droid.ui.inventory.FakeSessions
import kotlinx.coroutines.CompletableDeferred
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.ExperimentalCoroutinesApi
import kotlinx.coroutines.test.UnconfinedTestDispatcher
import kotlinx.coroutines.test.resetMain
import kotlinx.coroutines.test.runTest
import kotlinx.coroutines.test.setMain
import kotlinx.serialization.json.JsonElement
import org.junit.After
import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Assert.assertNotNull
import org.junit.Assert.assertNull
import org.junit.Before
import org.junit.Test
import java.io.File

@OptIn(ExperimentalCoroutinesApi::class)
class VerbaSlackThreadPagesTest {

    private class ThreadApi(var replyCount: Int) : VerbaApi {
        val askedCursors = mutableListOf<String?>()
        var isReachable = true
        var answering = CompletableDeferred(Unit)

        override suspend fun get(token: String, path: String, parameters: List<Pair<String, String>>): GoodsOutResult<String> {
            if (path != "slack/8/thread") {
                return GoodsOutResult.Unreachable
            }
            val cursor = parameters.firstOrNull { it.first == "cursor" }?.second
            askedCursors += cursor
            answering.await()
            if (!isReachable) {
                return GoodsOutResult.Unreachable
            }
            val from = cursor?.toInt() ?: 1
            val to = minOf(from + PER_PAGE - 1, replyCount)
            val replies = (from..to).joinToString(",") { """{"id":$it,"ts":"${1000 + it}.000100","thread_ts":"1000.000100"}""" }
            val parent = if (cursor == null) """{"id":900,"ts":"1000.000100","reply_count":$replyCount}""" else "null"
            val next = if (to < replyCount) "\"${to + 1}\"" else "null"
            return GoodsOutResult.Loaded("""{"parent":$parent,"replies":[$replies],"next_cursor":$next}""")
        }

        override suspend fun post(token: String, path: String, body: JsonElement): GoodsOutResult<String> {
            if (path == "slack/8/messages") {
                replyCount++
            }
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
    private val sessions = FakeSessions()

    @Before
    fun useTestMainDispatcher() = Dispatchers.setMain(main)

    @After
    fun restoreMainDispatcher() = Dispatchers.resetMain()

    private fun runThread(replies: Int, work: suspend (ThreadApi, VerbaSlackThreadViewModel) -> Unit) = runTest(main) {
        val api = ThreadApi(replies)
        work(api, VerbaSlackThreadViewModel(VerbaClient(api, sessions), VerbaDrafts(NoDrafts, sessions, backgroundScope), 8, "1000.000100"))
    }

    private fun shownIn(thread: VerbaSlackThreadViewModel) = thread.state.value.replies.map { it.id }

    @Test
    fun `show more adds the replies after the 50th until the thread is complete`() = runThread(120) { api, thread ->
        assertEquals((1L..50L).toList(), shownIn(thread))
        assertEquals(120, thread.state.value.replyCount)

        thread.loadMore()
        assertEquals((1L..100L).toList(), shownIn(thread))

        thread.loadMore()
        assertEquals((1L..120L).toList(), shownIn(thread))
        assertNull(thread.state.value.nextCursor)

        thread.loadMore()
        assertEquals(listOf(null, "51", "101"), api.askedCursors)
    }

    @Test
    fun `a short thread has nothing more to show`() = runThread(50) { _, thread ->
        assertEquals(50, thread.state.value.replies.size)
        assertNull(thread.state.value.nextCursor)
    }

    @Test
    fun `a reload keeps the pages that were open and does not open more`() = runThread(170) { _, thread ->
        thread.loadMore()

        thread.load()

        assertEquals((1L..100L).toList(), shownIn(thread))
        assertEquals("101", thread.state.value.nextCursor)
    }

    @Test
    fun `a new reply shows in a complete thread even when it starts a page`() = runThread(100) { api, thread ->
        thread.loadMore()

        api.replyCount = 101
        thread.load()

        assertEquals((1L..101L).toList(), shownIn(thread))
    }

    @Test
    fun `sending a reply loads to the end so it shows`() = runThread(120) { _, thread ->
        thread.composer.box.change { it.typed("On my way") }
        thread.composer.send()

        assertEquals((1L..121L).toList(), shownIn(thread))
    }

    @Test
    fun `only a reload moves the list to the newest reply`() = runThread(120) { _, thread ->
        val opened = thread.state.value.newestShownTs

        thread.loadMore()

        assertEquals(opened, thread.state.value.newestShownTs, 0.0)
    }

    @Test
    fun `a page that fails keeps the replies and can be tried again`() = runThread(120) { api, thread ->
        api.isReachable = false
        thread.loadMore()

        assertEquals(50, thread.state.value.replies.size)
        assertFalse(thread.state.value.isLoadingMore)
        assertNotNull(thread.state.value.moreProblem)

        api.isReachable = true
        thread.loadMore()

        assertEquals(100, thread.state.value.replies.size)
        assertNull(thread.state.value.moreProblem)
    }

    @Test
    fun `show more during a reload waits for it and adds nothing twice`() = runThread(120) { api, thread ->
        api.answering = CompletableDeferred()
        thread.load()
        thread.loadMore()
        thread.loadMore()
        api.answering.complete(Unit)

        assertEquals((1L..100L).toList(), shownIn(thread))
        assertFalse(thread.state.value.isLoadingMore)
    }

    private companion object {
        const val PER_PAGE = 50
    }
}
