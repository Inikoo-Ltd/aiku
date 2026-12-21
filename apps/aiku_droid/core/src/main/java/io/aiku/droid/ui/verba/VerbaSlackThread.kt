package io.aiku.droid.ui.verba

import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.ExperimentalLayoutApi
import androidx.compose.foundation.layout.PaddingValues
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.WindowInsets
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.imePadding
import androidx.compose.foundation.layout.isImeVisible
import androidx.compose.foundation.layout.navigationBarsPadding
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.rememberLazyListState
import androidx.compose.material3.HorizontalDivider
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.res.pluralStringResource
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import androidx.lifecycle.Lifecycle
import androidx.lifecycle.ViewModel
import androidx.lifecycle.compose.LifecycleStartEffect
import androidx.lifecycle.compose.LocalLifecycleOwner
import androidx.lifecycle.compose.collectAsStateWithLifecycle
import androidx.lifecycle.repeatOnLifecycle
import androidx.lifecycle.viewModelScope
import io.aiku.droid.R
import io.aiku.droid.data.api.GoodsOutResult
import io.aiku.droid.data.api.VerbaClient
import io.aiku.droid.data.api.VerbaRecordSource
import io.aiku.droid.data.api.VerbaSlackChannelHeader
import io.aiku.droid.data.api.VerbaSlackMessage
import io.aiku.droid.data.api.VerbaSlackReaction
import io.aiku.droid.data.api.VerbaSlackReactionChoice
import io.aiku.droid.ui.live.LiveReconnectEffect
import io.aiku.droid.ui.navigation.LocalStaff
import io.aiku.droid.data.api.slackMessages
import io.aiku.droid.data.api.slackThread
import io.aiku.droid.ui.components.AppHeader
import io.aiku.droid.ui.components.CheckboxRow
import io.aiku.droid.ui.components.MainBar
import io.aiku.droid.ui.components.OfflineIndicator
import io.aiku.droid.ui.goodsout.GoodsOutLoadProblem
import io.aiku.droid.ui.goodsout.GoodsOutProblem
import io.aiku.droid.ui.goodsout.problem
import io.aiku.droid.ui.live.LocalLiveChannels
import io.aiku.droid.ui.navigation.MainTab
import io.aiku.droid.ui.theme.LocalAikuColors
import kotlinx.coroutines.flow.MutableStateFlow
import kotlinx.coroutines.flow.StateFlow
import kotlinx.coroutines.flow.asStateFlow
import kotlinx.coroutines.flow.filter
import kotlinx.coroutines.flow.merge
import kotlinx.coroutines.flow.update
import kotlinx.coroutines.launch

data class VerbaSlackThreadUiState(
    val parent: VerbaSlackMessage? = null,
    val replies: List<VerbaSlackMessage> = emptyList(),
    val isLoading: Boolean = true,
    val problem: GoodsOutProblem? = null,
    val header: VerbaSlackChannelHeader? = null,
    val isSessionExpired: Boolean = false,
)

class VerbaSlackThreadViewModel(private val client: VerbaClient, drafts: VerbaDrafts, val channelId: Long, val ts: String) : ViewModel() {

    private val mutableState = MutableStateFlow(VerbaSlackThreadUiState())
    val state: StateFlow<VerbaSlackThreadUiState> = mutableState.asStateFlow()
    val records = VerbaRecordLoader(client, VerbaRecordSource.SLACK, viewModelScope)
    val writer = VerbaSlackWriter(client, channelId, viewModelScope, onChanged = ::load)
    val composer = VerbaSlackComposer(
        client = client,
        box = drafts.box(VerbaPlaces.slack(channelId, ts)),
        channelId = channelId,
        threadTs = ts,
        scope = viewModelScope,
        onSent = ::load,
        onSessionExpired = { mutableState.update { it.copy(isSessionExpired = true) } },
    )

    init {
        load()
    }

    private fun loadHeader() {
        viewModelScope.launch {
            (client.slackMessages(channelId) as? GoodsOutResult.Loaded)?.value?.channel?.let { header ->
                composer.limits = VerbaSlackLimits.of(header.write, header.memberCount)
                mutableState.update { it.copy(header = header) }
            }
        }
    }

    fun load() {
        if (mutableState.value.header == null) {
            loadHeader()
        }
        viewModelScope.launch {
            when (val result = client.slackThread(channelId, ts)) {
                is GoodsOutResult.Loaded -> {
                    mutableState.update {
                        it.copy(
                            parent = result.value.parent ?: it.parent,
                            replies = result.value.replies.sortedBy { reply -> reply.ts.toDoubleOrNull() ?: 0.0 },
                            isLoading = false,
                            problem = null,
                        )
                    }
                    records.load((listOfNotNull(result.value.parent) + result.value.replies).map { it.id to it.text })
                }
                else -> mutableState.update { it.copy(isLoading = false, problem = result.problem(), isSessionExpired = result is GoodsOutResult.SessionExpired) }
            }
        }
    }
}

@OptIn(ExperimentalLayoutApi::class)
@Composable
fun VerbaSlackThreadScreen(thread: VerbaSlackThreadViewModel, channelTitle: String) {
    val state by thread.state.collectAsStateWithLifecycle()
    val records by thread.records.state.collectAsStateWithLifecycle()
    val hub by LocalVerbaHub.current.state.collectAsStateWithLifecycle()
    val colors = LocalAikuColors.current
    val live = LocalLiveChannels.current
    val lifecycleOwner = LocalLifecycleOwner.current
    val listState = rememberLazyListState()
    val sheets = remember { VerbaSlackSheets() }
    val draft by thread.composer.box.state.collectAsStateWithLifecycle()
    var isScheduledOpen by remember { mutableStateOf(false) }
    val myId = hub.settings?.userId?.takeIf { it > 0 } ?: LocalStaff.current.userId
    val liveChannels = VerbaLive.channelsOf(myId, state.header?.liveChannel, hub.desks.liveChannel)
    val toggleReaction = { message: VerbaSlackMessage -> { reaction: VerbaSlackReaction -> thread.writer.react(message, VerbaSlackReactionChoice.Named(reaction.name), VerbaSlackRules.isAdding(message, reaction)) } }

    SessionExpiredGuard(isExpired = state.isSessionExpired)
    LiveReconnectEffect { thread.load() }
    val controller = LocalVerbaHub.current
    LifecycleStartEffect(thread.channelId, thread.ts, controller) {
        controller.openThread(thread.channelId, thread.ts)
        onStopOrDispose { controller.closeThread(thread.channelId, thread.ts) }
    }
    LaunchedEffect(liveChannels, lifecycleOwner) {
        if (liveChannels.isEmpty()) {
            return@LaunchedEffect
        }
        lifecycleOwner.repeatOnLifecycle(Lifecycle.State.STARTED) {
            merge(*liveChannels.map { live.events(it) }.toTypedArray())
                .filter { it.event == LIVE_SLACK_MESSAGE && VerbaLive.isAboutSlackChannel(it.data, thread.channelId) }
                .collect { thread.load() }
        }
    }
    LaunchedEffect(state.replies.size) {
        if (state.replies.isNotEmpty()) {
            listState.animateScrollToItem(state.replies.size + 1)
        }
    }

    Column(modifier = Modifier.fillMaxSize().background(colors.background)) {
        AppHeader(title = stringResource(R.string.verba_thread_title), kicker = channelTitle)
        OfflineIndicator()
        Box(modifier = Modifier.weight(1f).fillMaxWidth()) {
            val parent = state.parent
            when {
                state.isLoading && parent == null -> Unit
                state.problem != null && parent == null -> Column(modifier = Modifier.padding(16.dp)) {
                    GoodsOutLoadProblem(problem = state.problem!!, title = stringResource(R.string.verba_chat_failed), onRetry = thread::load)
                }
                parent == null -> Text(text = stringResource(R.string.verba_thread_gone), color = colors.textSecondary, modifier = Modifier.align(Alignment.Center).padding(24.dp))
                else -> LazyColumn(state = listState, contentPadding = PaddingValues(vertical = 12.dp), modifier = Modifier.fillMaxSize()) {
                    item(key = "parent") {
                        SlackMessageRow(message = parent.copy(replyCount = 0), isRunStart = true, records = records, onLongPress = { sheets.actionsFor = parent }, onToggleReaction = toggleReaction(parent))
                    }
                    item(key = "count") {
                        Row(verticalAlignment = Alignment.CenterVertically, horizontalArrangement = Arrangement.spacedBy(10.dp), modifier = Modifier.fillMaxWidth().padding(start = 16.dp, end = 16.dp, top = 14.dp, bottom = 2.dp)) {
                            Text(
                                text = if (state.replies.isEmpty()) stringResource(R.string.verba_thread_empty) else pluralStringResource(R.plurals.verba_chat_replies, state.replies.size, state.replies.size),
                                fontSize = 12.sp,
                                color = colors.textSecondary,
                            )
                            HorizontalDivider(thickness = 1.dp, color = colors.border, modifier = Modifier.weight(1f))
                        }
                    }
                    items(count = state.replies.size, key = { state.replies[it].id }) { index ->
                        val reply = state.replies[index]
                        val previous = state.replies.getOrNull(index - 1)
                        SlackMessageRow(
                            message = reply,
                            isRunStart = previous == null || previous.author.name != reply.author.name || previous.isGap,
                            isGapStart = previous?.isGap != true,
                            records = records,
                            onLongPress = { sheets.actionsFor = reply },
                            onToggleReaction = toggleReaction(reply),
                        )
                    }
                }
            }
        }
        val write = state.header?.write
        Column(modifier = Modifier.fillMaxWidth().background(colors.surface).imePadding()) {
            HorizontalDivider(thickness = 1.dp, color = colors.border)
            if (write != null && !write.allowed) {
                Text(
                    text = write.reason ?: stringResource(R.string.verba_chat_closed),
                    fontSize = 13.sp,
                    color = colors.textSecondary,
                    modifier = Modifier.padding(horizontal = 16.dp, vertical = 12.dp),
                )
            } else {
                if (draft.attachments.isEmpty()) {
                    CheckboxRow(
                        label = stringResource(R.string.verba_thread_also_channel),
                        checked = draft.isAlsoToChannel,
                        onCheckedChange = { isChecked -> thread.composer.box.change { it.copy(isAlsoToChannel = isChecked) } },
                        modifier = Modifier.padding(horizontal = 12.dp),
                    )
                }
                VerbaSlackComposerBox(
                    composer = thread.composer,
                    write = write,
                    placeholder = stringResource(R.string.verba_thread_reply_placeholder),
                    myId = myId,
                    onShowScheduled = { isScheduledOpen = true },
                )
            }
        }
        if (!WindowInsets.isImeVisible) {
            MainBar(active = MainTab.Verba)
        } else {
            Spacer(modifier = Modifier.navigationBarsPadding())
        }
    }
    VerbaSlackMessageSheets(sheets = sheets, writer = thread.writer, myId = myId, write = state.header?.write, onReplyInThread = null)
    if (isScheduledOpen) {
        VerbaScheduledSheet(book = thread.composer.scheduledBook, myId = myId, onDismiss = { isScheduledOpen = false })
    }
}
