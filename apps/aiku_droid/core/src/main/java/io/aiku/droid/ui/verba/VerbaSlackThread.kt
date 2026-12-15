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
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.imePadding
import androidx.compose.foundation.layout.isImeVisible
import androidx.compose.foundation.layout.navigationBarsPadding
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.rememberLazyListState
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.text.BasicTextField
import androidx.compose.material3.HorizontalDivider
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.remember
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.SolidColor
import androidx.compose.ui.res.pluralStringResource
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.text.TextStyle
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import androidx.lifecycle.Lifecycle
import androidx.lifecycle.ViewModel
import androidx.lifecycle.compose.LocalLifecycleOwner
import androidx.lifecycle.compose.collectAsStateWithLifecycle
import androidx.lifecycle.repeatOnLifecycle
import androidx.lifecycle.viewModelScope
import io.aiku.droid.R
import io.aiku.droid.data.api.GoodsOutResult
import io.aiku.droid.data.api.VerbaClient
import io.aiku.droid.data.api.VerbaRecordSource
import io.aiku.droid.data.api.VerbaSlackMessage
import io.aiku.droid.data.api.VerbaSlackReaction
import io.aiku.droid.data.api.VerbaSlackReactionChoice
import io.aiku.droid.ui.navigation.LocalStaff
import io.aiku.droid.data.api.sendSlackMessage
import io.aiku.droid.data.api.slackThread
import io.aiku.droid.ui.components.AikuButton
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
    val draft: String = "",
    val isAlsoToChannel: Boolean = false,
    val isSending: Boolean = false,
    val sendProblem: String? = null,
    val isSessionExpired: Boolean = false,
)

class VerbaSlackThreadViewModel(private val client: VerbaClient, val channelId: Long, val ts: String) : ViewModel() {

    private val mutableState = MutableStateFlow(VerbaSlackThreadUiState())
    val state: StateFlow<VerbaSlackThreadUiState> = mutableState.asStateFlow()
    val records = VerbaRecordLoader(client, VerbaRecordSource.SLACK, viewModelScope)
    val writer = VerbaSlackWriter(client, channelId, viewModelScope, onChanged = ::load)
    val outbox = VerbaSlackOutbox(client, channelId, threadTs = ts, scope = viewModelScope, onSent = ::load)

    init {
        load()
    }

    fun load() {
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

    fun onDraft(text: String) {
        mutableState.update { it.copy(draft = text, sendProblem = null) }
    }

    fun toggleAlsoToChannel() {
        mutableState.update { it.copy(isAlsoToChannel = !it.isAlsoToChannel) }
    }

    fun send() {
        val current = mutableState.value
        val text = current.draft.trim()
        if (outbox.state.value.attachments.isNotEmpty()) {
            outbox.sendFiles(text) { mutableState.update { state -> if (state.draft.trim() == text) state.copy(draft = "") else state } }
            return
        }
        if (text.isEmpty() || current.isSending) {
            return
        }
        mutableState.update { it.copy(isSending = true, sendProblem = null) }
        viewModelScope.launch {
            when (val result = client.sendSlackMessage(channelId, text, threadTs = ts, isAlsoToChannel = current.isAlsoToChannel)) {
                is GoodsOutResult.Loaded -> {
                    mutableState.update { it.copy(isSending = false, draft = "", isAlsoToChannel = false) }
                    load()
                }
                is GoodsOutResult.Invalid -> mutableState.update { it.copy(isSending = false, sendProblem = result.message) }
                is GoodsOutResult.Forbidden -> mutableState.update { it.copy(isSending = false, sendProblem = result.message) }
                else -> mutableState.update { it.copy(isSending = false, sendProblem = "", isSessionExpired = result is GoodsOutResult.SessionExpired) }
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
    val liveChannels = listOfNotNull(hub.desks.liveChannel?.let { "private-$it" })
    val sheets = remember { VerbaSlackSheets() }
    val outbox by thread.outbox.state.collectAsStateWithLifecycle()
    val pickFiles = rememberVerbaFilePicker(onPicked = thread.outbox::attach)
    val myId = hub.settings?.userId?.takeIf { it > 0 } ?: LocalStaff.current.userId
    val toggleReaction = { message: VerbaSlackMessage -> { reaction: VerbaSlackReaction -> thread.writer.react(message, VerbaSlackReactionChoice.Named(reaction.name), VerbaSlackRules.isAdding(message, reaction)) } }

    SessionExpiredGuard(isExpired = state.isSessionExpired)
    LaunchedEffect(liveChannels, lifecycleOwner) {
        if (liveChannels.isEmpty()) {
            return@LaunchedEffect
        }
        lifecycleOwner.repeatOnLifecycle(Lifecycle.State.STARTED) {
            merge(*liveChannels.map { live.events(it) }.toTypedArray())
                .filter { it.event == LIVE_SLACK_MESSAGE }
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
                            isRunStart = previous == null || previous.author.name != reply.author.name,
                            records = records,
                            onLongPress = { sheets.actionsFor = reply },
                            onToggleReaction = toggleReaction(reply),
                        )
                    }
                }
            }
        }
        Column(modifier = Modifier.fillMaxWidth().background(colors.surface).imePadding().padding(horizontal = 12.dp, vertical = 8.dp), verticalArrangement = Arrangement.spacedBy(6.dp)) {
            state.sendProblem?.let { problem ->
                Text(text = problem.ifBlank { stringResource(R.string.verba_chat_send_failed) }, fontSize = 12.sp, color = colors.danger)
            }
            VerbaSlackOutboxNotes(outbox = outbox, maxFileBytes = thread.outbox.maxFileBytes, onRemove = thread.outbox::remove)
            val shape = RoundedCornerShape(12.dp)
            BasicTextField(
                value = state.draft,
                onValueChange = thread::onDraft,
                textStyle = TextStyle(fontSize = 15.sp, color = colors.text),
                cursorBrush = SolidColor(colors.focus),
                maxLines = 5,
                decorationBox = { field ->
                    Box(contentAlignment = Alignment.CenterStart, modifier = Modifier.padding(horizontal = 12.dp, vertical = 10.dp)) {
                        if (state.draft.isEmpty()) {
                            Text(text = stringResource(R.string.verba_thread_reply_placeholder), fontSize = 15.sp, color = colors.textTertiary)
                        }
                        field()
                    }
                },
                modifier = Modifier.fillMaxWidth().heightIn(min = 44.dp).clip(shape).background(colors.background).border(1.dp, colors.border, shape),
            )
            Row(verticalAlignment = Alignment.CenterVertically, horizontalArrangement = Arrangement.spacedBy(10.dp)) {
                HeaderlessIcon(icon = R.drawable.ic_ui_plus, description = stringResource(R.string.verba_chat_add), onClick = pickFiles)
                Box(modifier = Modifier.weight(1f)) {
                    CheckboxRow(label = stringResource(R.string.verba_thread_also_channel), checked = state.isAlsoToChannel, onCheckedChange = { thread.toggleAlsoToChannel() })
                }
                AikuButton(
                    text = stringResource(R.string.verba_thread_reply),
                    enabled = (state.draft.isNotBlank() || outbox.attachments.isNotEmpty()) && !outbox.isBusy,
                    isLoading = state.isSending || outbox.isSendingFiles,
                    height = 40.dp,
                    onClick = thread::send,
                )
            }
        }
        if (!WindowInsets.isImeVisible) {
            MainBar(active = MainTab.Verba)
        } else {
            Spacer(modifier = Modifier.navigationBarsPadding())
        }
    }
    VerbaSlackMessageSheets(sheets = sheets, writer = thread.writer, myId = myId, canWrite = true, onReplyInThread = null)
}
