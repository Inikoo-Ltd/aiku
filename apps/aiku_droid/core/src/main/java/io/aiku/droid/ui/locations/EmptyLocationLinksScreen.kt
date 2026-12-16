package io.aiku.droid.ui.locations

import androidx.compose.foundation.rememberScrollState
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.ui.res.stringResource
import androidx.lifecycle.Lifecycle
import androidx.lifecycle.compose.LifecycleEventEffect
import androidx.lifecycle.compose.collectAsStateWithLifecycle
import io.aiku.droid.R
import io.aiku.droid.data.api.Ability
import io.aiku.droid.data.api.EmptyLocationLink
import io.aiku.droid.data.api.EmptyLocationList
import io.aiku.droid.ui.components.AppHeader
import io.aiku.droid.ui.components.AppScreen
import io.aiku.droid.ui.components.ItemRow
import io.aiku.droid.ui.components.ListGroup
import io.aiku.droid.ui.components.PullRefresh
import io.aiku.droid.ui.components.RequireAbility
import io.aiku.droid.ui.components.RowDivider
import io.aiku.droid.ui.components.SearchScanField
import io.aiku.droid.ui.components.SegmentedControl
import io.aiku.droid.ui.components.SkeletonListCard
import io.aiku.droid.ui.goodsout.LoadMoreOnScroll
import io.aiku.droid.ui.goodsout.LoadingMore
import io.aiku.droid.ui.goodsout.organisationZone
import io.aiku.droid.ui.inventory.BoardFootnote
import io.aiku.droid.ui.inventory.StockLoadProblem
import io.aiku.droid.ui.inventory.momentText
import io.aiku.droid.ui.navigation.MainTab
import io.aiku.droid.ui.states.SessionExpiredScreen

private val emptyLocationLists = listOf(EmptyLocationList.ToRemove, EmptyLocationList.Removed)

@Composable
fun EmptyLocationLinksScreen(links: EmptyLocationLinksViewModel) {
    val state by links.state.collectAsStateWithLifecycle()

    LifecycleEventEffect(Lifecycle.Event.ON_START) { links.onStart() }

    RequireAbility(ability = Ability.ViewLocations, title = stringResource(R.string.module_locations), activeTab = MainTab.Menu) {
        if (state.isSessionExpired) {
            SessionExpiredScreen(onSignIn = links::signInAgain)
        } else {
            EmptyLocationLinksContent(state = state, links = links)
        }
    }
}

@Composable
private fun EmptyLocationLinksContent(state: EmptyLocationLinksUiState, links: EmptyLocationLinksViewModel) {
    val scrollState = rememberScrollState()
    val rows = state.rows
    val isRemoved = state.list == EmptyLocationList.Removed

    LoadMoreOnScroll(scrollState = scrollState, itemCount = rows.rows.size, canLoadMore = rows.canLoadMoreOnScroll, onLoadMore = links::loadMore)

    AppScreen(
        header = {
            AppHeader(
                title = stringResource(R.string.locations_empty_links_title),
                kicker = stringResource(R.string.module_locations),
            )
        },
        activeTab = MainTab.Menu,
        showBar = true,
        scrollState = scrollState,
        refresh = PullRefresh(isRefreshing = rows.isRefreshing, onRefresh = links::refresh),
    ) {
        SegmentedControl(
            options = listOf(stringResource(R.string.locations_empty_links_to_remove), stringResource(R.string.locations_empty_links_removed)),
            selectedIndex = emptyLocationLists.indexOf(state.list),
            onSelect = { index -> links.show(emptyLocationLists[index]) },
        )
        SearchScanField(
            placeholder = stringResource(R.string.locations_empty_links_search),
            value = state.search,
            onValueChange = links::search,
        )
        rows.firstPageProblem?.let { problem ->
            StockLoadProblem(problem = problem, title = stringResource(R.string.locations_empty_links_failed), onRetry = links::retry)
        }
        when {
            rows.rows.isNotEmpty() -> ListGroup {
                rows.rows.forEachIndexed { index, link ->
                    if (index > 0) {
                        RowDivider()
                    }
                    EmptyLocationLinkRow(link = link, isRemoved = isRemoved)
                }
            }
            rows.isEmpty -> BoardFootnote(
                text = stringResource(if (isRemoved) R.string.locations_empty_links_none_removed else R.string.locations_empty_links_none_to_remove),
            )
            rows.problem == null -> SkeletonListCard(rows = 4)
        }
        if (rows.isLoadingMore) {
            LoadingMore()
        }
        rows.nextPageProblem?.let { problem ->
            StockLoadProblem(problem = problem, title = stringResource(R.string.locations_empty_links_more_failed), onRetry = links::loadMore)
        }
        if (!isRemoved) {
            BoardFootnote(text = stringResource(R.string.locations_empty_links_footnote))
        }
    }
}

@Composable
private fun EmptyLocationLinkRow(link: EmptyLocationLink, isRemoved: Boolean) {
    val removedAt = if (isRemoved) momentText(link.date, organisationZone()) else null
    val subtitle = listOfNotNull(
        link.locationCode.takeIf { it.isNotBlank() },
        link.name.takeIf { it.isNotBlank() },
        removedAt?.let { stringResource(R.string.locations_empty_links_removed_on, it) },
    ).joinToString(LIST_SEPARATOR)

    ItemRow(code = link.code.ifBlank { link.name }, subtitle = subtitle, showPhoto = false)
}
