package io.aiku.droid.ui.verba

import androidx.compose.foundation.background
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.lazy.LazyListState
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberUpdatedState
import androidx.compose.runtime.setValue
import androidx.compose.runtime.snapshotFlow
import androidx.compose.runtime.staticCompositionLocalOf
import androidx.compose.ui.Modifier
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.semantics.LiveRegionMode
import androidx.compose.ui.semantics.liveRegion
import androidx.compose.ui.semantics.semantics
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import io.aiku.droid.R
import io.aiku.droid.data.api.GoodsOutResult
import io.aiku.droid.data.api.VerbaClient
import io.aiku.droid.data.api.VerbaSlackChannel
import io.aiku.droid.data.api.VerbaSlackDesks
import io.aiku.droid.data.api.messages
import io.aiku.droid.data.api.slackMessages
import io.aiku.droid.data.cache.NoVerbaSavedChats
import io.aiku.droid.data.cache.VerbaSavedChats
import io.aiku.droid.data.cache.VerbaSavedLists
import io.aiku.droid.data.cache.VerbaSavedPlaces
import io.aiku.droid.ui.components.LocalOfflineIndicator
import io.aiku.droid.ui.theme.LocalAikuColors
import kotlinx.coroutines.coroutineScope
import kotlinx.coroutines.flow.StateFlow
import kotlinx.coroutines.flow.drop
import kotlinx.coroutines.flow.filter
import kotlinx.coroutines.launch
import java.time.Instant

val LocalVerbaSavedChats = staticCompositionLocalOf<VerbaSavedChats> { NoVerbaSavedChats }

val GoodsOutResult<*>.isRefusal: Boolean get() = this is GoodsOutResult.Forbidden || this is GoodsOutResult.NotFound

data class VerbaJoinedMessages<T>(val messages: List<T>, val isJoined: Boolean)

object VerbaSavedRules {
    fun <T> joined(
        shown: List<T>,
        page: List<T>,
        isWholeChat: Boolean,
        isSavedCopy: Boolean,
        knownBefore: Set<Long>,
        orderOf: (T) -> Long,
    ): VerbaJoinedMessages<T> {
        val oldest = page.minOfOrNull(orderOf)
        val newest = page.maxOfOrNull(orderOf) ?: Long.MIN_VALUE
        val arrivedMeanwhile = shown.filter { orderOf(it) > newest && orderOf(it) !in knownBefore }
        val isJoined = !isWholeChat && !isSavedCopy && oldest != null && shown.any { orderOf(it) == oldest }
        val older = if (isJoined) shown.filter { orderOf(it) < oldest } else emptyList()
        return VerbaJoinedMessages(messages = older + page + arrivedMeanwhile, isJoined = isJoined)
    }

    fun restored(hub: VerbaHubState, lists: VerbaSavedLists): VerbaHubState {
        if (hub.hasLoaded && hub.problem == null) {
            return hub
        }
        return hub.copy(
            settings = hub.settings ?: lists.settings,
            conversations = hub.conversations.ifEmpty { lists.conversations },
            listAvatars = hub.listAvatars.ifEmpty { lists.avatars },
            desks = if (hub.desks == VerbaSlackDesks()) lists.desks else hub.desks,
            coworkers = hub.coworkers.ifEmpty { lists.coworkers.map { it.copy(isOnCall = false) } },
            hasLoaded = true,
        )
    }
}

enum class VerbaChatFetch { DONE, OVERTAKEN, FAILED, UNREACHABLE }

data class VerbaFetchedChat(val newest: Instant, val fetchedAtMillis: Long)

class VerbaRecentChats(
    private val client: VerbaClient,
    private val saved: VerbaSavedChats,
    private val isListed: (key: String) -> Boolean,
) {
    suspend fun fetchAll(keys: List<String>): Map<String, VerbaChatFetch> {
        val waiting = ArrayDeque(keys)
        val outcomes = mutableMapOf<String, VerbaChatFetch>()
        coroutineScope {
            repeat(FETCHED_AT_ONCE) {
                launch {
                    while (waiting.isNotEmpty()) {
                        val key = waiting.removeFirst()
                        val outcome = fetch(key)
                        outcomes[key] = outcome
                        if (outcome == VerbaChatFetch.UNREACHABLE) {
                            waiting.clear()
                        }
                    }
                }
            }
        }
        return outcomes
    }

    suspend fun fetch(key: String): VerbaChatFetch {
        val changesBefore = saved.changesOf(key)
        val channelId = VerbaSavedPlaces.channelIdOf(key)
        val isStillWanted = { saved.changesOf(key) == changesBefore && isListed(key) }
        val result = if (channelId == null) {
            client.messages(key, isMarkingRead = false).also { page ->
                if (page is GoodsOutResult.Loaded && isStillWanted()) {
                    saved.keep(VerbaSavedPlaces.conversation(key), page.value, isWholeChat = page.value.size < VerbaChatViewModel.PAGE_SIZE)
                }
            }
        } else {
            client.slackMessages(channelId).also { page ->
                if (page is GoodsOutResult.Loaded && isStillWanted()) {
                    saved.keep(VerbaSavedPlaces.desk(channelId), page.value.data, isWholeChat = page.value.nextCursor == null)
                }
            }
        }
        if (result.isRefusal) {
            saved.forget(key)
        }
        return when {
            result.isRefusal -> VerbaChatFetch.DONE
            result == GoodsOutResult.Unreachable -> VerbaChatFetch.UNREACHABLE
            result !is GoodsOutResult.Loaded -> VerbaChatFetch.FAILED
            saved.changesOf(key) != changesBefore -> VerbaChatFetch.OVERTAKEN
            else -> VerbaChatFetch.DONE
        }
    }

    companion object {
        const val FETCH_AFTER_MILLIS = 3_000L
        const val FETCH_AGAIN_AFTER_MILLIS = 5_000L
        const val SPREAD_RECONNECTS_MILLIS = 5_000L
        const val UNCHANGED_AGAIN_AFTER_MILLIS = 300_000L
        val RETRY_AFTER_MILLIS = listOf(30_000L, 60_000L, 120_000L, 300_000L)
        private const val RECENT_CHATS = 20
        private const val FETCHED_AT_ONCE = 2

        fun isDue(fetched: VerbaFetchedChat?, newest: Instant, nowMillis: Long): Boolean =
            fetched == null || fetched.newest != newest || nowMillis - fetched.fetchedAtMillis !in 0 until UNCHANGED_AGAIN_AFTER_MILLIS

        fun keysOf(hub: VerbaHubState): List<String> = newestOf(hub).map { it.first }

        fun newestOf(hub: VerbaHubState): List<Pair<String, Instant>> {
            val chats = hub.conversations.filter { it.myLeftAt == null }.map { it.ulid to it.lastMessageAt }
            val desks = listedDesksOf(hub).filter { isKeptReady(hub, it) }.map { VerbaSavedPlaces.desk(it.id).key to it.lastMessageAt }
            return (chats + desks)
                .mapNotNull { (key, at) -> VerbaTime.instantOf(at)?.let { key to it } }
                .sortedByDescending { it.second }
                .take(RECENT_CHATS)
        }

        fun isKeptReady(hub: VerbaHubState, channelId: Long): Boolean =
            listedDesksOf(hub).firstOrNull { it.id == channelId }?.let { isKeptReady(hub, it) } ?: true

        private fun isKeptReady(hub: VerbaHubState, desk: VerbaSlackChannel): Boolean =
            !desk.isArchived && !desk.isClosed && (desk.isInList || ((desk.unread > 0 || desk.mentions > 0) && !hub.isQuiet(desk)))

        fun isListed(hub: VerbaHubState, key: String): Boolean = when (val channelId = VerbaSavedPlaces.channelIdOf(key)) {
            null -> hub.conversations.any { it.ulid == key && it.myLeftAt == null }
            else -> listedDesksOf(hub).any { it.id == channelId }
        }

        private fun listedDesksOf(hub: VerbaHubState) = hub.desks.channels + hub.desks.privateChannels + hub.desks.directChannels
    }
}

@Composable
fun VerbaSavedCopyNote(isShown: Boolean) {
    if (!isShown) {
        return
    }
    val colors = LocalAikuColors.current
    Text(
        text = stringResource(R.string.verba_saved_offline),
        fontSize = 12.sp,
        lineHeight = 16.sp,
        color = colors.textSecondary,
        textAlign = TextAlign.Center,
        modifier = Modifier
            .fillMaxWidth()
            .background(colors.surfaceMuted)
            .semantics { liveRegion = LiveRegionMode.Polite }
            .padding(horizontal = 16.dp, vertical = 6.dp),
    )
}

@Composable
fun VerbaBackOnlineEffect(isOnline: StateFlow<Boolean> = LocalOfflineIndicator.current.isOnline, onBackOnline: () -> Unit) {
    val latest by rememberUpdatedState(onBackOnline)
    LaunchedEffect(isOnline) { isOnline.drop(1).filter { it }.collect { latest() } }
}

@Composable
fun VerbaFollowNewestEffect(listState: LazyListState, isSavedCopy: Boolean, isFocused: Boolean) {
    var wasSavedCopy by remember { mutableStateOf(false) }
    var isAtNewest by remember { mutableStateOf(true) }
    LaunchedEffect(isSavedCopy) {
        if (isSavedCopy) {
            wasSavedCopy = true
            snapshotFlow { listState.firstVisibleItemIndex <= NEWEST_ROWS }.collect { isAtNewest = it }
        } else if (wasSavedCopy) {
            wasSavedCopy = false
            if (isAtNewest && !isFocused) {
                listState.scrollToItem(0)
            }
        }
    }
}

private const val NEWEST_ROWS = 2
