package io.aiku.droid.ui.verba

import androidx.compose.ui.semantics.semantics
import androidx.compose.ui.semantics.selected
import io.aiku.droid.ui.components.SearchField
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.runtime.setValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.foundation.background
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.remember
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.res.pluralStringResource
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.semantics.Role
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import androidx.lifecycle.ViewModel
import androidx.lifecycle.compose.collectAsStateWithLifecycle
import androidx.lifecycle.viewModelScope
import androidx.lifecycle.viewmodel.compose.viewModel
import androidx.lifecycle.viewmodel.initializer
import androidx.lifecycle.viewmodel.viewModelFactory
import io.aiku.droid.R
import io.aiku.droid.data.api.GoodsOutResult
import io.aiku.droid.data.api.VerbaClient
import io.aiku.droid.ui.components.EmptyState
import io.aiku.droid.ui.components.FilterChips
import io.aiku.droid.ui.components.FilterOption
import io.aiku.droid.ui.components.GroupLabel
import io.aiku.droid.ui.components.RowDivider
import io.aiku.droid.ui.components.SkeletonListCard
import io.aiku.droid.ui.goodsout.GoodsOutLoadProblem
import io.aiku.droid.ui.goodsout.GoodsOutProblem
import io.aiku.droid.ui.goodsout.problem
import io.aiku.droid.ui.theme.LocalAikuColors
import kotlinx.coroutines.flow.MutableStateFlow
import kotlinx.coroutines.flow.StateFlow
import kotlinx.coroutines.flow.asStateFlow
import kotlinx.coroutines.flow.update
import kotlinx.coroutines.launch
import java.time.LocalDate

data class VerbaActivityUiState(
    val filter: VerbaActivityFilter = VerbaActivityFilter.All,
    val items: List<VerbaActivityItem> = emptyList(),
    val nextBefore: String? = null,
    val hasLoaded: Boolean = false,
    val isLoading: Boolean = false,
    val isLoadingMore: Boolean = false,
    val problem: GoodsOutProblem? = null,
) {
    val unread: Int get() = items.count { it.isUnread }
}

class VerbaActivityViewModel(private val client: VerbaClient, private val onCountsChanged: () -> Unit = {}) : ViewModel() {

    private val mutableState = MutableStateFlow(VerbaActivityUiState())
    val state: StateFlow<VerbaActivityUiState> = mutableState.asStateFlow()

    fun choose(filter: VerbaActivityFilter) {
        if (filter == mutableState.value.filter && mutableState.value.hasLoaded) {
            return
        }
        mutableState.update { it.copy(filter = filter, items = emptyList(), hasLoaded = false, nextBefore = null, isLoading = false, isLoadingMore = false) }
        load()
    }

    fun load() {
        if (mutableState.value.isLoading) {
            return
        }
        val filter = mutableState.value.filter
        viewModelScope.launch {
            mutableState.update { it.copy(isLoading = true) }
            when (val result = client.activity(filter)) {
                is GoodsOutResult.Loaded -> {
                    mutableState.update {
                        if (it.filter != filter) it else it.copy(items = result.value.items, nextBefore = result.value.nextBefore, hasLoaded = true, isLoading = false, problem = null)
                    }
                    onCountsChanged()
                }
                else -> mutableState.update { if (it.filter != filter) it else it.copy(isLoading = false, problem = result.problem()) }
            }
        }
    }

    fun loadMore(includes: (VerbaActivityItem) -> Boolean = { true }) {
        if (mutableState.value.nextBefore == null || mutableState.value.isLoadingMore) {
            return
        }
        val filter = mutableState.value.filter
        viewModelScope.launch {
            mutableState.update { it.copy(isLoadingMore = true) }
            var hasFound = false
            while (!hasFound && mutableState.value.filter == filter) {
                val before = mutableState.value.nextBefore ?: break
                val page = (client.activity(filter, before) as? GoodsOutResult.Loaded)?.value ?: break
                hasFound = page.items.any(includes)
                mutableState.update {
                    if (it.filter != filter || it.nextBefore != before) it else it.copy(items = mergeActivity(it.items, page.items), nextBefore = page.nextBefore)
                }
            }
            mutableState.update { if (it.filter != filter) it else it.copy(isLoadingMore = false) }
        }
    }

    fun open(item: VerbaActivityItem) {
        val key = item.readKey ?: return
        if (!item.isUnread) {
            return
        }
        mutableState.update { it.copy(items = it.items.markedRead(item.key)) }
        viewModelScope.launch {
            client.markActivityRead(key)
            onCountsChanged()
        }
    }

    fun markAllRead() {
        mutableState.update { it.copy(items = it.items.allRead()) }
        viewModelScope.launch {
            client.markAllActivitySeen()
            onCountsChanged()
        }
    }
}

@Composable
fun VerbaActivityContent() {
    val client = LocalVerbaClient.current
    val hubController = LocalVerbaHub.current
    val activity: VerbaActivityViewModel = viewModel(key = "verba-activity", factory = viewModelFactory { initializer { VerbaActivityViewModel(client, hubController::refreshCounts) } })
    val state by activity.state.collectAsStateWithLifecycle()
    val hub by hubController.state.collectAsStateWithLifecycle()
    val colors = LocalAikuColors.current
    val opener = rememberVerbaLinkOpener()
    val today = remember { LocalDate.now() }
    val yesterday = stringResource(R.string.verba_yesterday)
    var query by rememberSaveable { mutableStateOf("") }
    var showsOnlyUnread by rememberSaveable { mutableStateOf(false) }
    val includes: (VerbaActivityItem) -> Boolean = { item -> VerbaActivityRules.includes(item, query, showsOnlyUnread, shownName = shownNameOf(item, hub)) }
    val shown = state.items.filter(includes)

    LaunchedEffect(Unit) { activity.load() }
    LaunchedEffect(hub.isLoading) {
        if (hub.isLoading) {
            activity.load()
        }
    }

    Row(verticalAlignment = Alignment.CenterVertically, modifier = Modifier.fillMaxWidth().padding(horizontal = 16.dp)) {
        GroupLabel(text = pluralStringResource(R.plurals.verba_activity_kicker, state.unread, state.unread), modifier = Modifier.weight(1f))
        if (state.unread > 0) {
            Text(
                text = stringResource(R.string.verba_activity_mark_all),
                fontSize = 13.sp,
                fontWeight = FontWeight.SemiBold,
                color = colors.link,
                modifier = Modifier.clickable(role = Role.Button) {
                    hubController.clearActivityCount()
                    activity.markAllRead()
                }.padding(6.dp),
            )
        }
    }
    Row(verticalAlignment = Alignment.CenterVertically, horizontalArrangement = Arrangement.spacedBy(8.dp), modifier = Modifier.fillMaxWidth().padding(horizontal = 16.dp)) {
        SearchField(value = query, onValueChange = { query = it }, placeholder = stringResource(R.string.verba_activity_filter), modifier = Modifier.weight(1f))
        HeaderlessIcon(
            icon = R.drawable.ic_ui_mail,
            description = stringResource(R.string.verba_activity_only_unread),
            onClick = { showsOnlyUnread = !showsOnlyUnread },
            tint = if (showsOnlyUnread) colors.softInk else colors.textSecondary,
            modifier = Modifier.background(if (showsOnlyUnread) colors.soft else colors.background, CircleShape).semantics { selected = showsOnlyUnread },
        )
    }
    FilterChips(
        options = VerbaActivityFilter.entries.map { FilterOption(stringResource(activityFilterLabel(it))) },
        selectedIndex = state.filter.ordinal,
        onSelect = { activity.choose(VerbaActivityFilter.entries[it]) },
        modifier = Modifier.padding(horizontal = 16.dp),
    )
    when {
        !state.hasLoaded && state.problem != null -> Column(modifier = Modifier.padding(horizontal = 16.dp)) {
            GoodsOutLoadProblem(problem = state.problem!!, title = stringResource(R.string.verba_activity_failed), onRetry = activity::load)
        }
        !state.hasLoaded -> Column(modifier = Modifier.padding(horizontal = 16.dp)) { SkeletonListCard() }
        else -> {
            if (shown.isEmpty()) {
                val words = query.trim()
                EmptyState(
                    icon = R.drawable.ic_ui_bell,
                    title = if (words.isEmpty()) stringResource(R.string.verba_activity_empty_title) else stringResource(R.string.verba_filter_no_match, words),
                    body = stringResource(R.string.verba_activity_empty_body),
                    modifier = Modifier.padding(horizontal = 16.dp),
                )
            }
            Column(modifier = Modifier.fillMaxWidth().background(colors.surface)) {
                shown.forEachIndexed { index, item ->
                    if (index > 0) {
                        RowDivider()
                    }
                    VerbaActivityRow(
                        item = item,
                        hub = hub,
                        time = VerbaTime.listLabel(item.at, today, yesterday),
                        onClick = {
                            activity.open(item)
                            opener(item.url, item.where ?: item.who)
                        },
                    )
                }
            }
            if (state.nextBefore != null) {
                Text(
                    text = stringResource(R.string.verba_load_more),
                    fontWeight = FontWeight.SemiBold,
                    color = colors.link,
                    modifier = Modifier.padding(horizontal = 16.dp).clickable(role = Role.Button, enabled = !state.isLoadingMore, onClick = { activity.loadMore(includes) }).padding(vertical = 8.dp),
                )
            }
        }
    }
}

@Composable
private fun VerbaActivityRow(item: VerbaActivityItem, hub: VerbaHubState, time: String, onClick: () -> Unit) {
    val colors = LocalAikuColors.current
    val who = shownNameOf(item, hub)
    val where = item.where.orEmpty()
    val heading = when (item.kind) {
        VerbaActivityItem.KIND_MENTION -> stringResource(R.string.verba_activity_mention_in, where)
        VerbaActivityItem.KIND_DIRECT -> stringResource(R.string.verba_activity_direct)
        VerbaActivityItem.KIND_THREAD -> if (item.replies > 1) stringResource(R.string.verba_activity_replies_in, item.replies, where) else stringResource(R.string.verba_activity_thread_in, where)
        VerbaActivityItem.KIND_SUMMARY -> stringResource(R.string.verba_activity_summary)
        else -> where
    }
    val avatarUrl = item.avatar?.url ?: item.userId?.let { hub.coworker(it)?.avatar?.url }
    Row(
        horizontalArrangement = Arrangement.spacedBy(12.dp),
        modifier = Modifier
            .fillMaxWidth()
            .background(if (item.isUnread) colors.soft else colors.surface)
            .clickable(role = Role.Button, onClick = onClick)
            .padding(horizontal = 14.dp, vertical = 12.dp),
    ) {
        VerbaAvatar(name = who, url = avatarUrl, size = 40.dp)
        Column(modifier = Modifier.weight(1f), verticalArrangement = Arrangement.spacedBy(2.dp)) {
            Row(verticalAlignment = Alignment.CenterVertically, horizontalArrangement = Arrangement.spacedBy(6.dp)) {
                Text(text = heading, fontSize = 12.sp, fontWeight = FontWeight.SemiBold, color = colors.textSecondary, maxLines = 1, overflow = TextOverflow.Ellipsis, modifier = Modifier.weight(1f))
                Text(text = time, fontSize = 12.sp, color = if (item.isUnread) colors.link else colors.textTertiary)
                if (item.isUnread) {
                    Box(
                        modifier = Modifier
                            .size(8.dp)
                            .clip(CircleShape)
                            .background(colors.dangerDot)
                            .verbaDescription(stringResource(R.string.verba_activity_new)),
                    )
                }
            }
            Text(
                text = if (item.isSummary) who else "$who: ${item.text.orEmpty()}",
                fontSize = 14.sp,
                fontWeight = if (item.isUnread) FontWeight.SemiBold else FontWeight.Normal,
                color = colors.text,
                maxLines = 2,
                overflow = TextOverflow.Ellipsis,
            )
            if (item.isSummary && !item.text.isNullOrBlank()) {
                Text(text = item.text, fontSize = 13.sp, color = colors.textSecondary, maxLines = 2, overflow = TextOverflow.Ellipsis)
            }
        }
    }
}

private fun shownNameOf(item: VerbaActivityItem, hub: VerbaHubState): String = item.userId?.let { hub.nameOf(it, item.who) } ?: item.who

fun activityFilterLabel(filter: VerbaActivityFilter): Int = when (filter) {
    VerbaActivityFilter.All -> R.string.verba_activity_all
    VerbaActivityFilter.Directs -> R.string.verba_activity_dms
    VerbaActivityFilter.Mentions -> R.string.verba_activity_mentions
    VerbaActivityFilter.Threads -> R.string.verba_activity_threads
}
