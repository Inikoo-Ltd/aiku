package io.aiku.droid.ui.locations

import io.aiku.droid.data.api.EmptyLocationLink
import io.aiku.droid.data.api.EmptyLocationLinkPage
import io.aiku.droid.data.api.EmptyLocationList
import io.aiku.droid.data.api.GoodsOutResult
import io.aiku.droid.data.api.InventoryResponses
import io.aiku.droid.data.api.ListMeta
import io.aiku.droid.ui.inventory.EmptyLocationLinkRequest
import io.aiku.droid.ui.inventory.FakeInventoryApi
import io.aiku.droid.ui.inventory.FakeSessions
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.ExperimentalCoroutinesApi
import kotlinx.coroutines.test.UnconfinedTestDispatcher
import kotlinx.coroutines.test.resetMain
import kotlinx.coroutines.test.setMain
import org.junit.After
import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Assert.assertTrue
import org.junit.Before
import org.junit.Test

@OptIn(ExperimentalCoroutinesApi::class)
class EmptyLocationLinksViewModelTest {

    private val api = FakeInventoryApi()

    @Before
    fun useTestMainDispatcher() {
        Dispatchers.setMain(UnconfinedTestDispatcher())
        api.emptyLocationLinkPages = { list, page ->
            val firstId = if (list == EmptyLocationList.Removed) 100L else 1L
            GoodsOutResult.Loaded(
                EmptyLocationLinkPage(
                    rows = listOf(link(firstId + (page - 1) * 2), link(firstId + (page - 1) * 2 + 1)),
                    meta = ListMeta(currentPage = page, lastPage = 2, perPage = 2, total = 4),
                ),
            )
        }
    }

    @After
    fun restoreMainDispatcher() {
        Dispatchers.resetMain()
    }

    @Test
    fun `the list opens on the chosen tab, pages, and switching tab starts again from page one`() {
        val links = EmptyLocationLinksViewModel(api, FakeSessions(), warehouseId = 1, list = EmptyLocationList.ToRemove, searchDelayMillis = 0)
        links.onStart()
        links.loadMore()

        assertEquals(listOf(1L, 2L, 3L, 4L), links.state.value.rows.rows.map { it.id })
        assertFalse(links.state.value.rows.hasMore)

        links.show(EmptyLocationList.Removed)

        assertEquals(listOf(100L, 101L), links.state.value.rows.rows.map { it.id })
        assertEquals(EmptyLocationLinkRequest(list = EmptyLocationList.Removed, search = "", page = 1), api.emptyLocationLinkRequests.last())
    }

    @Test
    fun `searching reloads the first page with the trimmed text`() {
        val links = EmptyLocationLinksViewModel(api, FakeSessions(), warehouseId = 1, list = EmptyLocationList.ToRemove, searchDelayMillis = 0)
        links.onStart()

        links.search(" A-01 ")

        assertEquals(EmptyLocationLinkRequest(list = EmptyLocationList.ToRemove, search = "A-01", page = 1), api.emptyLocationLinkRequests.last())
        assertEquals(" A-01 ", links.state.value.search)
    }

    @Test
    fun `an expired session asks to sign in again`() {
        api.emptyLocationLinkPages = { _, _ -> GoodsOutResult.SessionExpired }
        val links = EmptyLocationLinksViewModel(api, FakeSessions(), warehouseId = 1, list = EmptyLocationList.ToRemove, searchDelayMillis = 0)

        links.onStart()

        assertTrue(links.state.value.isSessionExpired)
    }

    @Test
    fun `the rows are read from the answer of either list`() {
        val body = """{"data":[{"id":7,"date":"2026-12-15T10:00:00.000000Z","slug":"awo-12","code":"AWO-12","name":"Lavender oil","location_slug":"a-01","location_code":"A-01"}],"meta":{"current_page":1,"last_page":3,"per_page":50,"total":120}}"""

        val result = InventoryResponses.parseEmptyLocationLinks(200, body) as GoodsOutResult.Loaded

        assertEquals(EmptyLocationLink(id = 7, date = "2026-12-15T10:00:00.000000Z", code = "AWO-12", name = "Lavender oil", locationCode = "A-01"), result.value.rows.single())
        assertEquals(3, result.value.meta.lastPage)
        assertEquals(listOf("q" to "A-01", "page" to "2", "per_page" to "50"), InventoryResponses.emptyLocationLinkParameters("A-01", 2, 50))
        assertEquals(EmptyLocationList.Removed, EmptyLocationList.fromKey("removed"))
        assertEquals(EmptyLocationList.ToRemove, EmptyLocationList.fromKey(null))
    }

    private fun link(id: Long) = EmptyLocationLink(id = id, code = "SKO-$id", name = "Sko $id", locationCode = "A-$id")
}
