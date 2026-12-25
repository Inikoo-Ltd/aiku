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

    @Before
    fun useTestMainDispatcher() {
        Dispatchers.setMain(UnconfinedTestDispatcher())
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
}
