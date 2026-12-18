package io.aiku.droid.ui.verba

import androidx.compose.foundation.layout.ExperimentalLayoutApi
import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.FlowRow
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
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.rememberLazyListState
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.text.BasicTextField
import androidx.compose.material3.HorizontalDivider
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.derivedStateOf
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.SolidColor
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.text.AnnotatedString
import androidx.compose.ui.semantics.Role
import androidx.compose.ui.text.TextStyle
import androidx.compose.ui.text.font.FontStyle
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextOverflow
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
import io.aiku.droid.data.api.VerbaSlackChannelHeader
import io.aiku.droid.data.api.VerbaSlackMessage
import io.aiku.droid.data.api.markSlackRead
import io.aiku.droid.data.api.sendSlackMessage
import io.aiku.droid.data.api.slackMessages
import io.aiku.droid.ui.components.AppHeader
import io.aiku.droid.ui.components.HeaderIconButton
import io.aiku.droid.ui.components.MainBar
import io.aiku.droid.ui.components.OfflineIndicator
import io.aiku.droid.ui.goodsout.GoodsOutLoadProblem
import io.aiku.droid.ui.goodsout.GoodsOutProblem
import io.aiku.droid.ui.goodsout.problem
import io.aiku.droid.ui.live.LocalLiveChannels
import io.aiku.droid.ui.navigation.LocalAppNavigator
import io.aiku.droid.ui.navigation.MainTab
import io.aiku.droid.ui.navigation.VerbaDeskDetailsRoute
import io.aiku.droid.ui.navigation.VerbaProfileRoute
import io.aiku.droid.ui.theme.LocalAikuColors
import kotlinx.coroutines.flow.MutableStateFlow
import kotlinx.coroutines.flow.StateFlow
import kotlinx.coroutines.flow.asStateFlow
import kotlinx.coroutines.flow.filter
import kotlinx.coroutines.flow.merge
import kotlinx.coroutines.flow.update
import kotlinx.coroutines.launch

data class VerbaSlackChatUiState(
    val channel: VerbaSlackChannelHeader? = null,
    val messages: List<VerbaSlackMessage> = emptyList(),
    val nextCursor: String? = null,
    val isLoading: Boolean = true,
    val isLoadingOlder: Boolean = false,
    val problem: GoodsOutProblem? = null,
    val draft: String = "",
    val isSending: Boolean = false,
    val sendProblem: String? = null,
    val isSessionExpired: Boolean = false,
)

class VerbaSlackChatViewModel(private val client: VerbaClient, val channelId: Long) : ViewModel() {

    private val mutableState = MutableStateFlow(VerbaSlackChatUiState())
    val state: StateFlow<VerbaSlackChatUiState> = mutableState.asStateFlow()

    init {
        load()
    }

    fun load() {
        viewModelScope.launch {
            when (val result = client.slackMessages(channelId)) {
                is GoodsOutResult.Loaded -> {
                    mutableState.update {
                        it.copy(
                            channel = result.value.channel ?: it.channel,
                            messages = merge(it.messages, result.value.data),
                            nextCursor = if (it.messages.isEmpty()) result.value.nextCursor else it.nextCursor,
                            isLoading = false,
                            problem = null,
                        )
                    }
                    result.value.data.maxByOrNull { it.ts }?.let { newest -> client.markSlackRead(channelId, newest.ts) }
                }
                else -> mutableState.update { it.copy(isLoading = false, problem = result.problem(), isSessionExpired = result is GoodsOutResult.SessionExpired) }
            }
        }
    }

    fun loadOlder() {
        val cursor = mutableState.value.nextCursor ?: return
        if (mutableState.value.isLoadingOlder) {
            return
        }
        viewModelScope.launch {
            mutableState.update { it.copy(isLoadingOlder = true) }
            when (val result = client.slackMessages(channelId, cursor)) {
                is GoodsOutResult.Loaded -> mutableState.update {
                    it.copy(messages = merge(it.messages, result.value.data), nextCursor = result.value.nextCursor, isLoadingOlder = false)
                }
                else -> mutableState.update { it.copy(isLoadingOlder = false) }
            }
        }
    }

    fun onDraft(text: String) {
        mutableState.update { it.copy(draft = text, sendProblem = null) }
    }

    fun send() {
        val text = mutableState.value.draft.trim()
        if (text.isEmpty() || mutableState.value.isSending) {
            return
        }
        mutableState.update { it.copy(isSending = true) }
        viewModelScope.launch {
            when (val result = client.sendSlackMessage(channelId, text)) {
                is GoodsOutResult.Loaded -> {
                    mutableState.update { it.copy(isSending = false, draft = "") }
                    load()
                }
                is GoodsOutResult.Invalid -> mutableState.update { it.copy(isSending = false, sendProblem = result.message) }
                is GoodsOutResult.Forbidden -> mutableState.update { it.copy(isSending = false, sendProblem = result.message) }
                else -> mutableState.update { it.copy(isSending = false, sendProblem = "") }
            }
        }
    }

    companion object {
        fun merge(current: List<VerbaSlackMessage>, incoming: List<VerbaSlackMessage>): List<VerbaSlackMessage> =
            (current.associateBy { it.id } + incoming.associateBy { it.id }).values.sortedByDescending { it.ts.toDoubleOrNull() ?: 0.0 }
    }
}

@OptIn(ExperimentalLayoutApi::class)
@Composable
fun VerbaSlackChatScreen(chat: VerbaSlackChatViewModel, fallbackTitle: String) {
    val state by chat.state.collectAsStateWithLifecycle()
    val hub by LocalVerbaHub.current.state.collectAsStateWithLifecycle()
    val navigator = LocalAppNavigator.current
    val colors = LocalAikuColors.current
    val live = LocalLiveChannels.current
    val lifecycleOwner = LocalLifecycleOwner.current
    val channel = state.channel
    val title = channel?.name?.let { if (channel.isPrivate || channel.isDirect) it else "#$it" } ?: fallbackTitle
    val listState = rememberLazyListState()
    var isMenuOpen by remember { mutableStateOf(false) }
    val liveChannels = listOfNotNull(channel?.liveChannel?.let { "private-$it" }, hub.desks.liveChannel?.let { "private-$it" }).distinct()

    SessionExpiredGuard(isExpired = state.isSessionExpired)
    LaunchedEffect(liveChannels, lifecycleOwner) {
        if (liveChannels.isEmpty()) {
            return@LaunchedEffect
        }
        lifecycleOwner.repeatOnLifecycle(Lifecycle.State.STARTED) {
            merge(*liveChannels.map { live.events(it) }.toTypedArray())
                .filter { it.event == LIVE_SLACK_MESSAGE }
                .collect { chat.load() }
        }
    }
    LaunchedEffect(state.messages.firstOrNull()?.id) {
        if (listState.firstVisibleItemIndex <= 2) {
            listState.animateScrollToItem(0)
        }
    }
    val isNearTop by remember { derivedStateOf { listState.layoutInfo.visibleItemsInfo.lastOrNull()?.index?.let { it >= state.messages.size - 3 } == true } }
    LaunchedEffect(isNearTop) {
        if (isNearTop) {
            chat.loadOlder()
        }
    }

    Column(modifier = Modifier.fillMaxSize().background(colors.background)) {
        AppHeader(
            title = title,
            kicker = channel?.let { header ->
                listOfNotNull(
                    stringResource(if (header.isPrivate) R.string.verba_desks_private_tag else R.string.verba_desks_slack_tag),
                    header.memberCount.takeIf { it > 0 }?.let { stringResource(R.string.verba_chat_members, it) },
                ).joinToString(" · ")
            },
            leading = channel?.let { header ->
                {
                    val otherId = header.otherUserId
                    if (header.isDirect && otherId != null) {
                        VerbaAvatar(name = title, url = hub.avatarOf(otherId), size = 38.dp)
                    } else {
                        VerbaChannelBadge(isPrivate = header.isPrivate, size = 38.dp)
                    }
                }
            },
            actions = { HeaderIconButton(icon = R.drawable.ic_ui_more, description = stringResource(R.string.verba_chat_menu), onClick = { isMenuOpen = true }) },
            modifier = Modifier.clickable(role = Role.Button, enabled = channel != null) {
                val header = channel ?: return@clickable
                if (header.isDirect && header.otherUserId != null) {
                    navigator.open(VerbaProfileRoute(userId = header.otherUserId))
                } else {
                    navigator.open(VerbaDeskDetailsRoute(title = title, slackChannelId = header.id))
                }
            },
        )
        OfflineIndicator()
        Box(modifier = Modifier.weight(1f).fillMaxWidth().verbaWallpaper(channel?.wallpaper, hub.settings)) {
            when {
                state.isLoading && state.messages.isEmpty() -> Unit
                state.problem != null && state.messages.isEmpty() -> Column(modifier = Modifier.padding(16.dp)) {
                    GoodsOutLoadProblem(problem = state.problem!!, title = stringResource(R.string.verba_chat_failed), onRetry = chat::load)
                }
                else -> LazyColumn(state = listState, reverseLayout = true, contentPadding = PaddingValues(vertical = 12.dp), modifier = Modifier.fillMaxSize()) {
                    items(count = state.messages.size, key = { state.messages[it].id }) { index ->
                        val message = state.messages[index]
                        val previous = state.messages.getOrNull(index + 1)
                        SlackMessageRow(message = message, isRunStart = previous == null || previous.author.name != message.author.name || previous.isSystem)
                    }
                }
            }
        }
        val write = channel?.write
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
                state.sendProblem?.let { problem ->
                    Text(text = problem.ifBlank { stringResource(R.string.verba_chat_send_failed) }, fontSize = 12.sp, color = colors.danger, modifier = Modifier.padding(horizontal = 16.dp, vertical = 4.dp))
                }
                Row(verticalAlignment = Alignment.Bottom, horizontalArrangement = Arrangement.spacedBy(4.dp), modifier = Modifier.padding(horizontal = 12.dp, vertical = 8.dp)) {
                    val shape = RoundedCornerShape(20.dp)
                    BasicTextField(
                        value = state.draft,
                        onValueChange = chat::onDraft,
                        textStyle = TextStyle(fontSize = 15.sp, color = colors.text),
                        cursorBrush = SolidColor(colors.focus),
                        maxLines = 6,
                        decorationBox = { field ->
                            Box(contentAlignment = Alignment.CenterStart, modifier = Modifier.padding(horizontal = 14.dp, vertical = 10.dp)) {
                                if (state.draft.isEmpty()) {
                                    Text(text = stringResource(R.string.verba_chat_placeholder, title), fontSize = 15.sp, color = colors.textTertiary, maxLines = 1, overflow = TextOverflow.Ellipsis)
                                }
                                field()
                            }
                        },
                        modifier = Modifier.weight(1f).heightIn(min = 40.dp).clip(shape).background(colors.background).border(1.dp, colors.border, shape),
                    )
                    HeaderlessIcon(icon = R.drawable.ic_ui_next, description = stringResource(R.string.verba_chat_send), onClick = chat::send, tint = if (state.draft.isNotBlank()) colors.link else colors.textTertiary)
                }
            }
        }
        if (!WindowInsets.isImeVisible) {
            MainBar(active = MainTab.Verba)
        } else {
            Spacer(modifier = Modifier.navigationBarsPadding())
        }
    }
    if (isMenuOpen) {
        VerbaChatMenuSheet(conversation = null, title = title, otherUserId = channel?.otherUserId, onSearch = { isMenuOpen = false }, onDismiss = { isMenuOpen = false })
    }
}

@Composable
@OptIn(ExperimentalLayoutApi::class)
private fun SlackMessageRow(message: VerbaSlackMessage, isRunStart: Boolean) {
    val colors = LocalAikuColors.current
    if (message.isSystem) {
        Text(
            text = message.text,
            fontSize = 12.sp,
            color = colors.textSecondary,
            fontStyle = FontStyle.Italic,
            modifier = Modifier.fillMaxWidth().padding(horizontal = 16.dp, vertical = 4.dp),
        )
        return
    }
    val name = message.author.name.orEmpty()
    val hub by LocalVerbaHub.current.state.collectAsStateWithLifecycle()
    val richText = verbaRichText(message.nodes, hub, verbaTextStyles(isOnColour = false, textColour = colors.text))
    Row(horizontalArrangement = Arrangement.spacedBy(10.dp), modifier = Modifier.fillMaxWidth().padding(start = 14.dp, end = 14.dp, top = if (isRunStart) 8.dp else 1.dp)) {
        if (isRunStart) {
            VerbaAvatar(name = name, url = message.author.avatar?.url, size = 36.dp)
        } else {
            Spacer(modifier = Modifier.width(36.dp))
        }
        Column(modifier = Modifier.weight(1f), verticalArrangement = Arrangement.spacedBy(2.dp)) {
            if (isRunStart) {
                Row(verticalAlignment = Alignment.CenterVertically, horizontalArrangement = Arrangement.spacedBy(6.dp)) {
                    Text(text = name, fontWeight = FontWeight.Bold, fontSize = 14.sp, color = colors.text, maxLines = 1, overflow = TextOverflow.Ellipsis)
                    Text(text = VerbaTime.clockOf(message.sentAt), fontSize = 12.sp, color = colors.textTertiary)
                }
            }
            Text(
                text = if (message.isDeleted) AnnotatedString(stringResource(R.string.verba_slack_deleted)) else richText ?: AnnotatedString(message.text),
                fontSize = 15.sp,
                color = if (message.isDeleted) colors.textTertiary else colors.text,
                fontStyle = if (message.isDeleted) FontStyle.Italic else FontStyle.Normal,
            )
            if (message.reactions.isNotEmpty()) {
                FlowRow(horizontalArrangement = Arrangement.spacedBy(6.dp), verticalArrangement = Arrangement.spacedBy(4.dp)) {
                    message.reactions.forEach { reaction ->
                        val shape = RoundedCornerShape(999.dp)
                        Text(
                            text = "${reaction.unicode ?: ":${reaction.name}:"} ${reaction.count}",
                            fontSize = 12.sp,
                            color = colors.textSecondary,
                            modifier = Modifier.clip(shape).background(colors.surface).border(1.dp, colors.border, shape).padding(horizontal = 8.dp, vertical = 2.dp),
                        )
                    }
                }
            }
            if (message.replyCount > 0) {
                Text(text = stringResource(R.string.verba_chat_replies, message.replyCount), fontSize = 12.sp, fontWeight = FontWeight.SemiBold, color = colors.link)
            }
        }
    }
}
