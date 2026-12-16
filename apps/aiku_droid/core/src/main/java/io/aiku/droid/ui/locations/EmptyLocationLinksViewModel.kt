package io.aiku.droid.ui.locations

import androidx.lifecycle.ViewModel
import androidx.lifecycle.viewModelScope
import io.aiku.droid.data.api.EmptyLocationLink
import io.aiku.droid.data.api.EmptyLocationList
import io.aiku.droid.data.api.GoodsOutResult
import io.aiku.droid.data.api.InventoryApi
import io.aiku.droid.data.session.SessionRepository
import io.aiku.droid.ui.goodsout.problem
import io.aiku.droid.ui.inventory.PagedList
import io.aiku.droid.ui.inventory.SEARCH_DEBOUNCE_MILLIS
import kotlinx.coroutines.Job
import kotlinx.coroutines.delay
import kotlinx.coroutines.flow.MutableStateFlow
import kotlinx.coroutines.flow.StateFlow
import kotlinx.coroutines.flow.asStateFlow
import kotlinx.coroutines.flow.update
import kotlinx.coroutines.launch

const val EMPTY_LOCATION_LINKS_PER_PAGE = 50

data class EmptyLocationLinksUiState(
    val list: EmptyLocationList,
    val search: String = "",
    val rows: PagedList<EmptyLocationLink> = PagedList(),
    val isSessionExpired: Boolean = false,
)

class EmptyLocationLinksViewModel(
    private val api: InventoryApi,
    private val sessions: SessionRepository,
    private val warehouseId: Long,
    list: EmptyLocationList,
    private val perPage: Int = EMPTY_LOCATION_LINKS_PER_PAGE,
    private val searchDelayMillis: Long = SEARCH_DEBOUNCE_MILLIS,
) : ViewModel() {

    private val mutableState = MutableStateFlow(EmptyLocationLinksUiState(list = list))
    val state: StateFlow<EmptyLocationLinksUiState> = mutableState.asStateFlow()

    private var listJob: Job? = null
    private var searchJob: Job? = null

    fun onStart() {
        val rows = mutableState.value.rows
        if (rows.loadingPage == null && (!rows.hasLoaded || rows.page <= 1)) {
            loadPage(1)
        }
    }

    fun show(list: EmptyLocationList) {
        if (list == mutableState.value.list) {
            return
        }
        searchJob?.cancel()
        mutableState.update { it.copy(list = list, rows = PagedList()) }
        loadPage(1)
    }

    fun search(text: String) {
        mutableState.update { it.copy(search = text) }
        searchJob?.cancel()
        searchJob = viewModelScope.launch {
            delay(searchDelayMillis)
            mutableState.update { it.copy(rows = PagedList()) }
            loadPage(1)
        }
    }

    fun loadMore() {
        val rows = mutableState.value.rows
        if (rows.canLoadMore) {
            loadPage(rows.page + 1)
        }
    }

    fun retry() {
        loadPage(mutableState.value.rows.failedPage ?: 1)
    }

    fun refresh() {
        if (sessions.session.value == null) {
            return
        }
        mutableState.update { it.copy(rows = it.rows.refreshing()) }
        loadPage(1)
    }

    fun signInAgain() {
        sessions.end()
    }

    private fun loadPage(page: Int) {
        val token = sessions.session.value?.token ?: return
        val shown = mutableState.value
        listJob?.cancel()
        mutableState.update { it.copy(rows = it.rows.loading(page)) }

        listJob = viewModelScope.launch {
            when (val result = api.emptyLocationLinks(token, warehouseId, shown.list, shown.search.trim(), page, perPage)) {
                is GoodsOutResult.Loaded -> mutableState.update { current ->
                    current.copy(rows = current.rows.loaded(result.value.rows, result.value.meta) { it.id })
                }
                GoodsOutResult.SessionExpired -> mutableState.update { it.copy(isSessionExpired = true) }
                else -> mutableState.update { it.copy(rows = it.rows.failed(page, result.problem())) }
            }
        }
    }
}
