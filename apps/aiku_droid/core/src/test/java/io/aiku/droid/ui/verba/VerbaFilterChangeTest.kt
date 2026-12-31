package io.aiku.droid.ui.verba

import io.aiku.droid.data.api.AttachmentDownload
import io.aiku.droid.data.api.GoodsOutResult
import io.aiku.droid.data.api.VerbaApi
import io.aiku.droid.data.api.VerbaClient
import io.aiku.droid.data.api.VerbaRange
import io.aiku.droid.data.api.VerbaUpload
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
import org.junit.Assert.assertTrue
import org.junit.Before
import org.junit.Test
import java.io.File

@OptIn(ExperimentalCoroutinesApi::class)
class VerbaFilterChangeTest {

    private class GatedApi(private val listPath: String, private val filterOf: (List<Pair<String, String>>) -> String) : VerbaApi {
        val asked = mutableListOf<String>()
        private val answers = mutableMapOf<String, CompletableDeferred<GoodsOutResult<String>>>()

        fun answer(filter: String, body: String) {
            answers.getOrPut(filter) { CompletableDeferred() }.complete(GoodsOutResult.Loaded(body))
        }

        override suspend fun get(token: String, path: String, parameters: List<Pair<String, String>>): GoodsOutResult<String> {
            if (path != listPath) {
                return GoodsOutResult.Loaded("{}")
            }
            val filter = filterOf(parameters)
            asked += filter
            return answers.getOrPut(filter) { CompletableDeferred() }.await()
        }

        override suspend fun post(token: String, path: String, body: JsonElement): GoodsOutResult<String> = GoodsOutResult.Loaded("{}")

        override suspend fun patch(token: String, path: String, body: JsonElement): GoodsOutResult<String> = GoodsOutResult.Loaded("{}")

        override suspend fun delete(token: String, path: String, body: JsonElement?): GoodsOutResult<String> = GoodsOutResult.Loaded("{}")

        override suspend fun postParts(token: String, path: String, fields: List<Pair<String, String>>, files: List<Pair<String, VerbaUpload>>): GoodsOutResult<String> =
            GoodsOutResult.Loaded("{}")

        override suspend fun download(token: String, url: String, target: File): AttachmentDownload = AttachmentDownload.Refused(message = "")

        override suspend fun putPart(token: String, url: String, part: VerbaUpload): String? = null

        override fun readRange(token: String, url: String, start: Long, length: Int): VerbaRange? = null

        override fun urlOf(path: String): String = path
    }

    private val dispatcher = UnconfinedTestDispatcher()

    @Before
    fun useTestMainDispatcher() {
        Dispatchers.setMain(dispatcher)
    }

    @After
    fun restoreMainDispatcher() {
        Dispatchers.resetMain()
    }

    @Test
    fun `a filter chosen while Activity loads is asked for and the first answer does not fill it`() {
        val api = GatedApi(listPath = "activity/items") { parameters -> parameters.first { it.first == "kind" }.second }
        val activity = VerbaActivityViewModel(VerbaClient(api, FakeSessions()))

        activity.load()
        activity.choose(VerbaActivityFilter.Mentions)
        api.answer("all", """{"items":[{"key":"direct-1"}]}""")

        assertEquals(listOf("all", "mentions"), api.asked)
        assertTrue(activity.state.value.items.isEmpty())
        assertFalse(activity.state.value.hasLoaded)

        api.answer("mentions", """{"items":[{"key":"mention-1"}]}""")

        assertEquals(listOf("mention-1"), activity.state.value.items.map { it.key })
        assertTrue(activity.state.value.hasLoaded)
        assertFalse(activity.state.value.isLoading)
    }

    @Test
    fun `a filter chosen while Calls loads is asked for and the first answer does not fill it`() {
        val api = GatedApi(listPath = "calls/items") { parameters -> if (parameters.any { it.first == "filter[missed]" }) "missed" else "all" }
        val calls = VerbaCallListViewModel(VerbaClient(api, FakeSessions()))

        calls.load()
        calls.choose(VerbaCallFilter.Missed)
        api.answer("all", """{"data":[{"ulid":"answered-1"}]}""")

        assertEquals(listOf("all", "missed"), api.asked)
        assertTrue(calls.state.value.calls.isEmpty())
        assertFalse(calls.state.value.hasLoaded)

        api.answer("missed", """{"data":[{"ulid":"missed-1","status":"missed"}]}""")

        assertEquals(listOf("missed-1"), calls.state.value.calls.map { it.ulid })
        assertFalse(calls.state.value.isLoading)
    }

    @Test
    fun `typing in Calls asks aiku once for the last words and keeps the list until the answer`() {
        val api = GatedApi(listPath = "calls/items") { parameters -> parameters.firstOrNull { it.first == "filter[global]" }?.second ?: "all" }
        val calls = VerbaCallListViewModel(VerbaClient(api, FakeSessions()))
        calls.load()
        api.answer("all", """{"data":[{"ulid":"answered-1"}]}""")

        calls.onQuery("sa")
        calls.onQuery("sarah ")
        assertEquals(listOf("all"), api.asked)
        dispatcher.scheduler.advanceUntilIdle()

        assertEquals(listOf("all", "sarah"), api.asked)
        assertEquals(listOf("answered-1"), calls.state.value.calls.map { it.ulid })

        api.answer("sarah", """{"data":[]}""")

        assertTrue(calls.state.value.calls.isEmpty())
        assertEquals("sarah", calls.state.value.shownWords)
        assertFalse(calls.state.value.isLoading)
    }

    @Test
    fun `more calls are asked for by the page name aiku reads`() {
        val api = GatedApi(listPath = "calls/items") { parameters -> parameters.joinToString("&") { "${it.first}=${it.second}" } }
        val calls = VerbaCallListViewModel(VerbaClient(api, FakeSessions()))
        calls.load()
        api.answer("callsPage=1", """{"data":[{"ulid":"new"}],"meta":{"current_page":1,"last_page":2}}""")

        calls.loadMore()
        api.answer("callsPage=2", """{"data":[{"ulid":"old"}],"meta":{"current_page":2,"last_page":2}}""")

        assertEquals(listOf("callsPage=1", "callsPage=2"), api.asked)
        assertEquals(listOf("new", "old"), calls.state.value.calls.map { it.ulid })
        assertFalse(calls.state.value.hasMore)
    }

    @Test
    fun `more activity is loaded until something matches the filter`() {
        val api = GatedApi(listPath = "activity/items") { parameters -> parameters.firstOrNull { it.first == "before" }?.second ?: "first" }
        val activity = VerbaActivityViewModel(VerbaClient(api, FakeSessions()))
        activity.load()
        api.answer("first", """{"items":[{"key":"1","who":"Tom"}],"next_before":"b1"}""")
        api.answer("b1", """{"items":[{"key":"2","who":"Tom"}],"next_before":"b2"}""")
        api.answer("b2", """{"items":[{"key":"3","who":"Sarah"}],"next_before":"b3"}""")

        activity.loadMore { VerbaActivityRules.includes(it, "sarah", onlyUnread = false) }

        assertEquals(listOf("first", "b1", "b2"), api.asked)
        assertEquals(listOf("1", "2", "3"), activity.state.value.items.map { it.key })
        assertEquals("b3", activity.state.value.nextBefore)
        assertFalse(activity.state.value.isLoadingMore)
    }

    @Test
    fun `activity is filtered by name, place, text and unread`() {
        val item = VerbaActivityItem(key = "1", who = "Sarah Jones", where = "Packing team", text = "The pallet is ready")

        assertTrue(VerbaActivityRules.includes(item, " packing ", onlyUnread = false))
        assertTrue(VerbaActivityRules.includes(item, "PALLET", onlyUnread = false))
        assertTrue(VerbaActivityRules.includes(item, "sazza", onlyUnread = false, shownName = "Sazza"))
        assertTrue(VerbaActivityRules.includes(item, "jones", onlyUnread = false, shownName = "Sazza"))
        assertFalse(VerbaActivityRules.includes(item, "tom", onlyUnread = false))
        assertFalse(VerbaActivityRules.includes(item, "", onlyUnread = true))
        assertTrue(VerbaActivityRules.includes(item.copy(isUnread = true), "", onlyUnread = true))
    }

    @Test
    fun `shared files are asked for by kind, order and words`() = runTest(dispatcher) {
        val api = GatedApi(listPath = "conversations/01J/files-links") { parameters -> parameters.joinToString("&") { "${it.first}=${it.second}" } }
        api.answer("kind=files&sort=oldest&q=invoice&cursor=9", """{"items":[]}""")
        api.answer("kind=all", """{"items":[]}""")
        val client = VerbaClient(api, FakeSessions())

        client.sharedInChat("01J", null, kind = VerbaMediaKind.Files.key, cursor = "9", words = "invoice", isOldestFirst = true)
        client.sharedInChat("01J", null)

        assertEquals(listOf("kind=files&sort=oldest&q=invoice&cursor=9", "kind=all"), api.asked)
        assertEquals(VerbaMediaKind.Files, VerbaMediaKind.of("file"))
        assertEquals(VerbaMediaKind.Links, VerbaMediaKind.of("link"))
        assertEquals(VerbaMediaKind.All, VerbaMediaKind.of("all"))
    }
}
