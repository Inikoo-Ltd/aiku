package io.aiku.droid.ui.verba

import androidx.compose.foundation.layout.ExperimentalLayoutApi
import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.clickable
import androidx.compose.foundation.combinedClickable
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
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.rememberLazyListState
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.text.BasicTextField
import androidx.compose.material3.HorizontalDivider
import androidx.compose.material3.Icon
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.DisposableEffect
import androidx.compose.runtime.derivedStateOf
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.SolidColor
import androidx.compose.ui.platform.LocalResources
import androidx.compose.ui.res.painterResource
import androidx.compose.ui.res.pluralStringResource
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.semantics.Role
import androidx.compose.ui.text.AnnotatedString
import androidx.compose.ui.text.TextStyle
import androidx.compose.ui.text.buildAnnotatedString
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
import io.aiku.droid.data.api.VerbaRecordAsk
import io.aiku.droid.data.api.VerbaSlackChannelHeader
import io.aiku.droid.data.api.VerbaSlackMessage
import io.aiku.droid.data.api.VerbaSlackReaction
import io.aiku.droid.data.api.VerbaSlackReactionChoice
import io.aiku.droid.data.api.VerbaRecordSource
import io.aiku.droid.data.api.VerbaSchedulePlace
import io.aiku.droid.data.api.markSlackRead
import io.aiku.droid.data.api.markSlackUnread
import io.aiku.droid.data.api.VerbaMarkedUnread
import io.aiku.droid.data.api.polish
import io.aiku.droid.data.api.schedule
import io.aiku.droid.data.api.sendSlackMessage
import io.aiku.droid.data.api.slackMessages
import io.aiku.droid.ui.components.AppHeader
import io.aiku.droid.ui.components.LocalToasts
import io.aiku.droid.ui.components.ToastKind
import io.aiku.droid.ui.navigation.LocalStaff
import io.aiku.droid.ui.navigation.VerbaSlackThreadRoute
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
import io.aiku.droid.ui.navigation.VerbaSearchRoute
import io.aiku.droid.ui.theme.LocalAikuColors
import kotlinx.coroutines.flow.MutableStateFlow
import kotlinx.coroutines.flow.StateFlow
import kotlinx.coroutines.flow.asStateFlow
import kotlinx.coroutines.flow.filter
import kotlinx.coroutines.flow.merge
import kotlinx.coroutines.flow.update
import kotlinx.coroutines.launch
import io.aiku.droid.data.api.VerbaSlackMentionable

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
    val isPolishing: Boolean = false,
    val mentioned: List<VerbaSlackMentionable> = emptyList(),
    val isConfirmingEveryone: Boolean = false,
)

class VerbaSlackChatViewModel(private val client: VerbaClient, val channelId: Long) : ViewModel() {

    private val mutableState = MutableStateFlow(VerbaSlackChatUiState())
    val state: StateFlow<VerbaSlackChatUiState> = mutableState.asStateFlow()
    val records = VerbaRecordLoader(client, VerbaRecordSource.SLACK, viewModelScope)
    val scheduledBook = VerbaScheduledBook(client, viewModelScope)
    val writer = VerbaSlackWriter(client, channelId, viewModelScope, onChanged = ::load)
    val outbox = VerbaSlackOutbox(client, channelId, threadTs = null, scope = viewModelScope, onSent = ::load)

    private var keptUnreadTs: String? = null

    init {
        load()
    }

    fun markUnreadFrom(message: VerbaSlackMessage, onDone: (GoodsOutResult<VerbaMarkedUnread>) -> Unit) {
        viewModelScope.launch {
            val result = client.markSlackUnread(channelId, message.ts)
            if (result is GoodsOutResult.Loaded) {
                keptUnreadTs = message.ts
            }
            onDone(result)
        }
    }

    fun releaseKeptUnread() {
        keptUnreadTs = null
    }

    fun load() {
        viewModelScope.launch {
            when (val result = client.slackMessages(channelId)) {
                is GoodsOutResult.Loaded -> {
                    result.value.channel?.let { header ->
                        outbox.maxFileBytes = header.write.maxFileBytes
                        outbox.maxLargeFileBytes = header.write.maxLargeFileBytes
                    }
                    mutableState.update {
                        it.copy(
                            channel = result.value.channel ?: it.channel,
                            messages = merge(it.messages, result.value.data),
                            nextCursor = if (it.messages.isEmpty()) result.value.nextCursor else it.nextCursor,
                            isLoading = false,
                            problem = null,
                        )
                    }
                    records.load(result.value.data.map { it.id to it.text })
                    if (keptUnreadTs == null) {
                        result.value.data.maxByOrNull { it.ts }?.let { newest -> client.markSlackRead(channelId, newest.ts) }
                    }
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
                is GoodsOutResult.Loaded -> {
                    mutableState.update { it.copy(messages = merge(it.messages, result.value.data), nextCursor = result.value.nextCursor, isLoadingOlder = false) }
                    records.load(result.value.data.map { it.id to it.text })
                }
                else -> mutableState.update { it.copy(isLoadingOlder = false) }
            }
        }
    }

    fun onDraft(text: String) {
        mutableState.update { it.copy(draft = text, sendProblem = null, mentioned = VerbaSlackMentions.stillChosen(text, it.mentioned)) }
    }

    fun mention(person: VerbaSlackMentionable) {
        mutableState.update { it.copy(draft = VerbaSlackMentions.insert(it.draft, person), mentioned = (it.mentioned + person).distinctBy { chosen -> chosen.id }) }
    }

    fun dismissEveryone() {
        mutableState.update { it.copy(isConfirmingEveryone = false) }
    }

    fun send(isNotifyingEveryone: Boolean = false) {
        val current = mutableState.value
        val typed = current.draft.trim()
        val text = VerbaSlackMentions.encode(typed, VerbaSlackMentions.stillChosen(typed, current.mentioned))
        if (!isNotifyingEveryone && VerbaSlackMentions.needsEveryoneConfirm(text, current.channel?.memberCount)) {
            mutableState.update { it.copy(isConfirmingEveryone = true) }
            return
        }
        mutableState.update { it.copy(isConfirmingEveryone = false) }
        if (outbox.state.value.attachments.isNotEmpty()) {
            outbox.sendFiles(text, isNotifyingEveryone) { mutableState.update { state -> if (state.draft.trim() == typed) state.copy(draft = "", mentioned = emptyList()) else state } }
            return
        }
        if (text.isEmpty() || current.isSending) {
            return
        }
        mutableState.update { it.copy(isSending = true) }
        viewModelScope.launch {
            when (val result = client.sendSlackMessage(channelId, text, isNotifyingEveryone = isNotifyingEveryone)) {
                is GoodsOutResult.Loaded -> {
                    mutableState.update { it.copy(isSending = false, draft = "", mentioned = emptyList()) }
                    load()
                }
                is GoodsOutResult.Invalid -> mutableState.update {
                    if (result.errors.containsKey(VerbaSlackMentions.NOTIFY_EVERYONE)) {
                        it.copy(isSending = false, isConfirmingEveryone = true)
                    } else {
                        it.copy(isSending = false, sendProblem = result.message)
                    }
                }
                is GoodsOutResult.Forbidden -> mutableState.update { it.copy(isSending = false, sendProblem = result.message) }
                else -> mutableState.update { it.copy(isSending = false, sendProblem = "") }
            }
        }
    }

    fun polish(isSendingAfter: Boolean, onOutcome: (VerbaPolishOutcome) -> Unit) {
        val current = mutableState.value
        val text = current.draft.trim()
        if (text.isEmpty() || current.isPolishing || current.isSending) {
            return
        }
        mutableState.update { it.copy(isPolishing = true, sendProblem = null) }
        viewModelScope.launch {
            val result = client.polish(text)
            mutableState.update { it.copy(isPolishing = false) }
            if (mutableState.value.draft.trim() != text) {
                return@launch
            }
            when (result) {
                is GoodsOutResult.Loaded -> {
                    if (result.value.isPolished) {
                        mutableState.update { it.copy(draft = result.value.text) }
                    }
                    onOutcome(if (result.value.isKept) VerbaPolishOutcome.Kept else VerbaPolishOutcome.Done)
                    if (isSendingAfter) {
                        send()
                    }
                }
                else -> onOutcome(VerbaPolishOutcome.Failed((VerbaChatViewModel.changeOutcomeOf(result) as? VerbaChangeOutcome.Refused)?.reason))
            }
        }
    }

    fun schedule(moment: java.time.ZonedDateTime, onDone: (VerbaChangeOutcome) -> Unit) {
        val text = mutableState.value.draft.trim()
        if (text.isEmpty()) {
            onDone(VerbaChangeOutcome.Refused(null))
            return
        }
        viewModelScope.launch {
            val result = client.schedule(VerbaSchedulePlace.Slack(channelId), text, VerbaSchedule.wireOf(moment, scheduledBook.accountZone))
            if (result is GoodsOutResult.Loaded) {
                scheduledBook.added(result.value)
                mutableState.update { state -> if (state.draft.trim() == text) state.copy(draft = "") else state }
            }
            onDone(VerbaChatViewModel.changeOutcomeOf(result))
        }
    }

    companion object {
        fun merge(current: List<VerbaSlackMessage>, incoming: List<VerbaSlackMessage>): List<VerbaSlackMessage> =
            (current.associateBy { it.id } + incoming.associateBy { it.id }).values.sortedByDescending { it.ts.toDoubleOrNull() ?: 0.0 }
    }
}

@OptIn(ExperimentalLayoutApi::class)
@Composable
fun VerbaSlackChatScreen(chat: VerbaSlackChatViewModel, fallbackTitle: String, focusTs: String? = null) {
    val state by chat.state.collectAsStateWithLifecycle()
    val hubController = LocalVerbaHub.current
    val hub by hubController.state.collectAsStateWithLifecycle()
    val navigator = LocalAppNavigator.current
    val colors = LocalAikuColors.current
    val live = LocalLiveChannels.current
    val lifecycleOwner = LocalLifecycleOwner.current
    val channel = state.channel
    val isPersonalNotes = hub.desks.personalNotes?.id == chat.channelId
    val notesTitle = stringResource(R.string.verba_personal_notes)
    val title = if (isPersonalNotes) notesTitle else channel?.name?.let { if (channel.isPrivate || channel.isDirect) it else "#$it" } ?: fallbackTitle
    val listState = rememberLazyListState()
    var isMenuOpen by remember { mutableStateOf(false) }
    val sheets = remember { VerbaSlackSheets() }
    val outbox by chat.outbox.state.collectAsStateWithLifecycle()
    val pickFiles = rememberVerbaFilePicker(onPicked = chat.outbox::attach)
    var isSendLaterOpen by remember { mutableStateOf(false) }
    var isScheduledOpen by remember { mutableStateOf(false) }
    var isPinnedOpen by remember { mutableStateOf(false) }
    var focus by remember(focusTs) { mutableStateOf(focusTs) }
    val records by chat.records.state.collectAsStateWithLifecycle()
    val askRecord = rememberVerbaRecordAsk(currentUlid = null)
    val toasts = LocalToasts.current
    val resources = LocalResources.current
    val myId = hub.settings?.userId?.takeIf { it > 0 } ?: LocalStaff.current.userId
    val openThread = { message: VerbaSlackMessage -> navigator.open(VerbaSlackThreadRoute(channelId = chat.channelId, ts = message.threadTs ?: message.ts, title = title)) }
    val liveChannels = listOfNotNull(channel?.liveChannel?.let { "private-$it" }, hub.desks.liveChannel?.let { "private-$it" }).distinct()

    SessionExpiredGuard(isExpired = state.isSessionExpired)
    DisposableEffect(chat) { onDispose { chat.releaseKeptUnread() } }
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
    LaunchedEffect(focus, state.messages.size, state.nextCursor) {
        val target = focus ?: return@LaunchedEffect
        val index = state.messages.indexOfFirst { it.ts == target }
        when {
            index >= 0 -> listState.scrollToItem(index)
            VerbaSlackFocus.needsOlder(target, state.messages, hasOlder = state.nextCursor != null) -> chat.loadOlder()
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
                    header.memberCount.takeIf { it > 0 }?.let { pluralStringResource(R.plurals.verba_chat_members, it, it) },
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
                        SlackMessageRow(
                            message = message,
                            isRunStart = previous == null || previous.author.name != message.author.name || previous.isSystem,
                            records = records,
                            onAsk = askRecord,
                            onLongPress = { sheets.actionsFor = message },
                            onOpenThread = { openThread(message) },
                            onToggleReaction = { reaction -> chat.writer.react(message, VerbaSlackReactionChoice.Named(reaction.name), VerbaSlackRules.isAdding(message, reaction)) },
                        )
                    }
                }
            }
        }
        val write = channel?.write
        Column(modifier = Modifier.fillMaxWidth().background(colors.surface).imePadding()) {
            HorizontalDivider(thickness = 1.dp, color = colors.border)
            channel?.let { header -> VerbaSlackGapsNotice(gaps = header.directGaps, channelId = header.id) }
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
                VerbaSlackOutboxNotes(outbox = outbox, maxFileBytes = write?.maxFileBytes, onRemove = chat.outbox::remove, maxLargeFileBytes = write?.maxLargeFileBytes)
                val mentionQuery = VerbaSlackMentions.queryOf(state.draft)
                val mentionMatches = mentionQuery?.let { VerbaSlackMentions.matches(write?.people.orEmpty(), it) }.orEmpty()
                if (mentionMatches.isNotEmpty()) {
                    VerbaSlackMentionSuggestions(matches = mentionMatches, onPick = chat::mention)
                }
                Row(verticalAlignment = Alignment.Bottom, horizontalArrangement = Arrangement.spacedBy(4.dp), modifier = Modifier.padding(horizontal = 8.dp, vertical = 8.dp)) {
                    HeaderlessIcon(icon = R.drawable.ic_ui_plus, description = stringResource(R.string.verba_chat_add), onClick = pickFiles)
                    VerbaGifButton(onPick = { url ->
                        chat.onDraft(url)
                        chat.send()
                    })
                    VerbaEmojiButton(onPick = { emoji -> chat.onDraft(state.draft + emoji) })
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
                    if (state.draft.isNotBlank() && outbox.attachments.isEmpty()) {
                        val polishButton = hub.settings?.polishButton
                        Box(modifier = Modifier.padding(bottom = 4.dp)) {
                            VerbaPolishButton(
                                isPolishing = state.isPolishing,
                                isSendingAfter = polishButton != POLISH_ONLY,
                                onClick = {
                                    chat.polish(isSendingAfter = polishButton != POLISH_ONLY) { outcome ->
                                        when (outcome) {
                                            VerbaPolishOutcome.Kept -> toasts.show(resources.getString(R.string.verba_polish_kept), ToastKind.Info)
                                            is VerbaPolishOutcome.Failed -> toasts.show(outcome.reason ?: resources.getString(R.string.verba_polish_failed), ToastKind.Error)
                                            VerbaPolishOutcome.Done -> Unit
                                        }
                                    }
                                },
                            )
                        }
                    }
                    if (state.draft.isBlank() && outbox.attachments.isEmpty()) {
                        if (!outbox.isBusy) {
                            VerbaVoiceRecorderButton(onRecorded = { recording, _ -> chat.outbox.sendVoice(recording) })
                        }
                    } else {
                        VerbaSendButton(
                            isEnabled = !state.isPolishing && !outbox.isBusy,
                            onSend = { chat.send() },
                            onSendLater = if (outbox.attachments.isEmpty()) ({ isSendLaterOpen = true }) else null,
                        )
                    }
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
        VerbaChatMenuSheet(
            conversation = null,
            title = title,
            otherUserId = channel?.otherUserId,
            onSearch = {
                isMenuOpen = false
                navigator.open(VerbaSearchRoute(slackChannelId = chat.channelId, title = title))
            },
            onDismiss = { isMenuOpen = false },
            onScheduled = {
                isMenuOpen = false
                isScheduledOpen = true
            },
            onStats = {
                isMenuOpen = false
                navigator.open(VerbaStatsRoute(title = title, slackChannelId = chat.channelId))
            },
            onPinned = if (channel?.isDirect == false) {
                {
                    isMenuOpen = false
                    isPinnedOpen = true
                }
            } else {
                null
            },
            pinnedCount = channel?.pinnedCount,
        )
    }
    if (isPinnedOpen) {
        VerbaSlackPinnedSheet(
            channelId = chat.channelId,
            canWrite = channel?.write?.allowed == true,
            onOpen = { message ->
                isPinnedOpen = false
                focus = message.ts
            },
            onDismiss = { isPinnedOpen = false },
        )
    }
    if (state.isConfirmingEveryone) {
        VerbaNotifyEveryoneDialog(onConfirm = { chat.send(isNotifyingEveryone = true) }, onDismiss = chat::dismissEveryone)
    }
    VerbaSlackMessageSheets(
        sheets = sheets,
        writer = chat.writer,
        myId = myId,
        canWrite = channel?.write?.allowed == true,
        onReplyInThread = openThread,
        onMarkUnread = { message ->
            chat.markUnreadFrom(message) { result ->
                if (result is GoodsOutResult.Loaded) {
                    hubController.updateSlackChannel(chat.channelId) { it.copy(unread = result.value.unreadCount, mentions = result.value.unreadMentions) }
                } else {
                    toasts.show((VerbaChatViewModel.changeOutcomeOf(result) as? VerbaChangeOutcome.Refused)?.reason ?: resources.getString(R.string.verba_change_failed), ToastKind.Error)
                }
            }
        },
    )
    if (isSendLaterOpen) {
        VerbaSendLaterSheet(
            book = chat.scheduledBook,
            myId = myId,
            onPick = { moment ->
                isSendLaterOpen = false
                chat.schedule(moment) { outcome ->
                    when (outcome) {
                        VerbaChangeOutcome.Done -> toasts.show(resources.getString(R.string.verba_scheduled_for, VerbaSchedule.label(moment, java.time.LocalDate.now(), resources.getString(R.string.verba_today))), ToastKind.Success)
                        is VerbaChangeOutcome.Refused -> toasts.show(outcome.reason ?: resources.getString(R.string.verba_scheduled_failed), ToastKind.Error)
                    }
                }
            },
            onShowScheduled = {
                isSendLaterOpen = false
                isScheduledOpen = true
            },
            onDismiss = { isSendLaterOpen = false },
        )
    }
    if (isScheduledOpen) {
        VerbaScheduledSheet(book = chat.scheduledBook, myId = myId, onDismiss = { isScheduledOpen = false })
    }
}

@Composable
@OptIn(ExperimentalLayoutApi::class, androidx.compose.foundation.ExperimentalFoundationApi::class)
fun SlackMessageRow(
    message: VerbaSlackMessage,
    isRunStart: Boolean,
    records: VerbaRecordState = VerbaRecordState(),
    onAsk: ((VerbaRecordAsk) -> Unit)? = null,
    onLongPress: (() -> Unit)? = null,
    onOpenThread: (() -> Unit)? = null,
    onToggleReaction: ((VerbaSlackReaction) -> Unit)? = null,
) {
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
    val pressing = if (onLongPress != null && !message.isDeleted) {
        Modifier.combinedClickable(onClick = {}, onLongClick = onLongPress, onLongClickLabel = stringResource(R.string.verba_message_actions))
    } else {
        Modifier
    }
    Row(horizontalArrangement = Arrangement.spacedBy(10.dp), modifier = Modifier.fillMaxWidth().then(pressing).padding(start = 14.dp, end = 14.dp, top = if (isRunStart) 8.dp else 1.dp)) {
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
            val web = rememberWebOpener()
            val openLink = LocalVerbaLinkOpener.current ?: web
            val deletedText = stringResource(R.string.verba_slack_deleted)
            Text(
                text = if (message.isDeleted) {
                    AnnotatedString(deletedText)
                } else {
                    buildAnnotatedString {
                        append(message.text)
                        addVerbaLinks(message.text, colors.link, openLink)
                    }
                },
                fontSize = 15.sp,
                color = if (message.isDeleted) colors.textTertiary else colors.text,
                fontStyle = if (message.isDeleted) FontStyle.Italic else FontStyle.Normal,
            )
            if (message.isEdited && !message.isDeleted) {
                Text(text = stringResource(R.string.verba_chat_edited), fontSize = 11.sp, color = colors.textTertiary)
            }
            if (message.isPinned && !message.isDeleted) {
                Row(verticalAlignment = Alignment.CenterVertically, horizontalArrangement = Arrangement.spacedBy(3.dp)) {
                    Icon(painter = painterResource(R.drawable.ic_verba_pin), contentDescription = null, tint = colors.textTertiary, modifier = Modifier.size(12.dp))
                    Text(text = stringResource(R.string.verba_pinned), fontSize = 11.sp, color = colors.textTertiary)
                }
            }
            if (!message.isDeleted) {
                VerbaSlackFiles(message = message)
                VerbaRecordCards(cards = records.cardsFor(message.text), onAsk = onAsk)
                VerbaRecordChips(chips = records.chipsFor(message.id))
            }
            if (message.reactions.isNotEmpty()) {
                FlowRow(horizontalArrangement = Arrangement.spacedBy(6.dp), verticalArrangement = Arrangement.spacedBy(4.dp)) {
                    message.reactions.forEach { reaction ->
                        val shape = RoundedCornerShape(999.dp)
                        val isMine = reaction.name in message.myReactions
                        val toggling = onToggleReaction?.let { toggle -> Modifier.clickable(role = Role.Button) { toggle(reaction) } } ?: Modifier
                        Text(
                            text = "${reaction.unicode ?: ":${reaction.name}:"} ${reaction.count}",
                            fontSize = 12.sp,
                            color = if (isMine) colors.link else colors.textSecondary,
                            modifier = Modifier.clip(shape).background(colors.surface).border(1.dp, if (isMine) colors.link else colors.border, shape).then(toggling).padding(horizontal = 8.dp, vertical = 2.dp),
                        )
                    }
                }
            }
            if (message.replyCount > 0) {
                Text(
                    text = pluralStringResource(R.plurals.verba_chat_replies, message.replyCount, message.replyCount),
                    fontSize = 12.sp,
                    fontWeight = FontWeight.SemiBold,
                    color = colors.link,
                    modifier = if (onOpenThread != null) Modifier.clip(RoundedCornerShape(6.dp)).clickable(role = Role.Button, onClick = onOpenThread).padding(vertical = 4.dp) else Modifier,
                )
            }
        }
    }
}
