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
import androidx.compose.foundation.layout.imePadding
import androidx.compose.foundation.layout.isImeVisible
import androidx.compose.foundation.layout.navigationBarsPadding
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.rememberLazyListState
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material3.HorizontalDivider
import androidx.compose.material3.Icon
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.CompositionLocalProvider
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
import androidx.compose.ui.platform.LocalResources
import androidx.compose.ui.res.painterResource
import androidx.compose.ui.res.pluralStringResource
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.text.AnnotatedString
import androidx.compose.ui.semantics.Role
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
import io.aiku.droid.data.api.VerbaSlackMessages
import io.aiku.droid.data.api.VerbaSlackReaction
import io.aiku.droid.data.api.VerbaSlackReactionChoice
import io.aiku.droid.data.api.VerbaRecordSource
import io.aiku.droid.data.api.markSlackRead
import io.aiku.droid.data.api.markSlackUnread
import io.aiku.droid.data.api.VerbaMarkedUnread
import io.aiku.droid.data.api.polish
import io.aiku.droid.data.api.slackMessages
import io.aiku.droid.data.cache.NoVerbaSavedChats
import io.aiku.droid.data.cache.VerbaSavedChats
import io.aiku.droid.data.cache.VerbaSavedPlaces
import io.aiku.droid.ui.components.AppHeader
import io.aiku.droid.ui.components.ButtonLook
import io.aiku.droid.ui.components.ButtonStyle
import io.aiku.droid.ui.components.ConfirmDialog
import io.aiku.droid.ui.components.LocalToasts
import io.aiku.droid.ui.components.ToastKind
import io.aiku.droid.ui.live.LiveReconnectEffect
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
import io.aiku.droid.ui.navigation.VerbaRoute
import io.aiku.droid.data.api.VerbaSections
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

data class VerbaSlackChatUiState(
    val channel: VerbaSlackChannelHeader? = null,
    val messages: List<VerbaSlackMessage> = emptyList(),
    val nextCursor: String? = null,
    val isLoading: Boolean = true,
    val isLoadingOlder: Boolean = false,
    val problem: GoodsOutProblem? = null,
    val isSessionExpired: Boolean = false,
    val isSavedCopy: Boolean = false,
    val hasFailedToCatchUp: Boolean = false,
    val newAfterTs: String? = null,
) {
    val isShowingSavedOnly: Boolean get() = isSavedCopy && hasFailedToCatchUp
}

class VerbaSlackChatViewModel(
    private val client: VerbaClient,
    drafts: VerbaDrafts,
    val channelId: Long,
    private val saved: VerbaSavedChats = NoVerbaSavedChats,
) : ViewModel() {

    private val mutableState = MutableStateFlow(VerbaSlackChatUiState())
    val state: StateFlow<VerbaSlackChatUiState> = mutableState.asStateFlow()
    val records = VerbaRecordLoader(client, VerbaRecordSource.SLACK, viewModelScope)
    val writer = VerbaSlackWriter(client, channelId, viewModelScope, onChanged = ::load)
    val composer = VerbaSlackComposer(
        client = client,
        box = drafts.box(VerbaPlaces.slack(channelId)),
        channelId = channelId,
        threadTs = null,
        scope = viewModelScope,
        onSent = ::load,
        onSessionExpired = { mutableState.update { it.copy(isSessionExpired = true) } },
    )

    private val savedPlace = VerbaSavedPlaces.desk(channelId)
    private var savedOrders: Set<Long> = emptySet()
    private var hasLoaded = false
    private var keptUnreadTs: String? = null
    private var isWatched = false
    private var isOpening = false

    val isKeptUnread: Boolean get() = keptUnreadTs != null

    fun startWatching() {
        isWatched = true
        isOpening = true
        saved.markOpened(savedPlace.key)
        load()
    }

    fun stopWatching() {
        isWatched = false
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
            val showingSaved = launch { showSaved() }
            val knownBefore = mutableState.value.messages.map(VerbaDirectSlackRules::orderOf).toSet()
            when (val result = client.slackMessages(channelId)) {
                is GoodsOutResult.Loaded -> {
                    showingSaved.cancel()
                    result.value.channel?.let { header -> composer.limits = VerbaSlackLimits.of(header.write, header.memberCount) }
                    takeNewest(result.value, knownBefore)
                    markWhereNewStarts(result.value)
                    records.load(result.value.data.map { it.id to it.text })
                    if (isWatched && !isKeptUnread) {
                        result.value.data.maxByOrNull { it.ts }?.let { newest -> client.markSlackRead(channelId, newest.ts) }
                    }
                }
                else -> {
                    showingSaved.join()
                    if (result.isRefusal) {
                        forgetSaved()
                    }
                    mutableState.update {
                        it.copy(isLoading = false, problem = result.problem(), hasFailedToCatchUp = true, isSessionExpired = result is GoodsOutResult.SessionExpired)
                    }
                }
            }
        }
    }

    private fun markWhereNewStarts(page: VerbaSlackMessages) {
        if (!isOpening) {
            return
        }
        isOpening = false
        val lastReadTs = page.channel?.lastReadTs ?: return
        if (page.data.any { it.ts > lastReadTs }) {
            mutableState.update { it.copy(newAfterTs = lastReadTs) }
        }
    }

    private suspend fun showSaved() {
        if (hasLoaded || mutableState.value.isSavedCopy) {
            return
        }
        val stored = saved.read(savedPlace)
        if (hasLoaded || stored.isEmpty() || mutableState.value.isSavedCopy) {
            return
        }
        savedOrders = stored.map(VerbaDirectSlackRules::orderOf).toSet()
        mutableState.update { it.copy(messages = merge(emptyList(), stored), isSavedCopy = true) }
        records.load(stored.map { it.id to it.text })
    }

    private fun takeNewest(page: VerbaSlackMessages, knownBefore: Set<Long>) {
        val known = knownBefore + savedOrders
        hasLoaded = true
        savedOrders = emptySet()
        mutableState.update { state ->
            val joined = VerbaSavedRules.joined(state.messages, page.data, isWholeChat = page.nextCursor == null, state.isSavedCopy, known, VerbaDirectSlackRules::orderOf)
            state.copy(
                channel = page.channel ?: state.channel,
                messages = merge(emptyList(), joined.messages),
                nextCursor = if (joined.isJoined) state.nextCursor else page.nextCursor,
                isLoading = false,
                problem = null,
                isSavedCopy = false,
                hasFailedToCatchUp = false,
            )
        }
        keepLoaded()
    }

    private fun keepLoaded() {
        val loaded = mutableState.value
        saved.keepSoon(savedPlace, loaded.messages, isWholeChat = loaded.nextCursor == null)
    }

    private fun forgetSaved() {
        hasLoaded = false
        savedOrders = emptySet()
        saved.forget(savedPlace.key)
        mutableState.update { it.copy(messages = emptyList(), nextCursor = null, isSavedCopy = false) }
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
                    keepLoaded()
                    records.load(result.value.data.map { it.id to it.text })
                }
                else -> mutableState.update { it.copy(isLoadingOlder = false) }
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
fun VerbaSlackChatScreen(chat: VerbaSlackChatViewModel, fallbackTitle: String, focusTs: String? = null) {
    val state by chat.state.collectAsStateWithLifecycle()
    val hubController = LocalVerbaHub.current
    val hub by hubController.state.collectAsStateWithLifecycle()
    val navigator = LocalAppNavigator.current
    val colors = LocalAikuColors.current
    val live = LocalLiveChannels.current
    val lifecycleOwner = LocalLifecycleOwner.current
    val channel = state.channel
    val deskControls = rememberConversationControls()
    val isPersonalNotes = hub.desks.personalNotes?.id == chat.channelId
    val notesTitle = stringResource(R.string.verba_personal_notes)
    val otherPersonId = channel?.takeIf { it.isDirect }?.otherUserId
    val title = when {
        isPersonalNotes -> notesTitle
        channel?.name == null -> fallbackTitle
        otherPersonId != null -> hub.nameOf(otherPersonId, channel.name)
        channel.isPrivate || channel.isDirect -> channel.name
        else -> "#${channel.name}"
    }
    val listState = rememberLazyListState()
    var isMenuOpen by remember { mutableStateOf(false) }
    var isLeaving by remember { mutableStateOf(false) }
    val group = hub.desks.directs.firstOrNull { it.id == chat.channelId && it.canLeaveGroup }
    val sheets = remember { VerbaSlackSheets() }
    var isScheduledOpen by remember { mutableStateOf(false) }
    var isPinnedOpen by remember { mutableStateOf(false) }
    val jump = rememberVerbaJump(focusTs)
    val records by chat.records.state.collectAsStateWithLifecycle()
    val askRecord = rememberVerbaRecordAsk(currentUlid = null)
    val toasts = LocalToasts.current
    val resources = LocalResources.current
    val myId = hub.settings?.userId?.takeIf { it > 0 } ?: LocalStaff.current.userId
    val openThread = { message: VerbaSlackMessage -> navigator.open(VerbaSlackThreadRoute(channelId = chat.channelId, ts = message.threadTs ?: message.ts, title = title)) }
    val liveChannels = VerbaLive.channelsOf(myId, channel?.liveChannel, hub.desks.liveChannel)

    SessionExpiredGuard(isExpired = state.isSessionExpired)
    DisposableEffect(chat) { onDispose { chat.releaseKeptUnread() } }
    VerbaWatchEffect(
        chatKey = VerbaChatKeys.slack(chat.channelId),
        isKeptUnread = { chat.isKeptUnread },
        onStart = chat::startWatching,
        onStop = chat::stopWatching,
    )
    LiveReconnectEffect { chat.load() }
    VerbaBackOnlineEffect { chat.load() }
    LaunchedEffect(liveChannels, lifecycleOwner) {
        if (liveChannels.isEmpty()) {
            return@LaunchedEffect
        }
        lifecycleOwner.repeatOnLifecycle(Lifecycle.State.STARTED) {
            merge(*liveChannels.map { live.events(it) }.toTypedArray())
                .filter { it.event == LIVE_SLACK_MESSAGE && VerbaLive.isAboutSlackChannel(it.data, chat.channelId) }
                .collect { chat.load() }
        }
    }
    LaunchedEffect(state.messages.firstOrNull()?.id) {
        if (jump.target == null && listState.firstVisibleItemIndex <= 2) {
            listState.animateScrollToItem(0)
        }
    }
    VerbaFollowNewestEffect(listState = listState, isSavedCopy = state.isSavedCopy, isFocused = jump.startsAtMessage)
    VerbaJumpEffect(
        jump = jump,
        listState = listState,
        loadedCount = state.messages.size,
        isLoading = state.isLoading || state.isLoadingOlder || (state.isSavedCopy && !state.hasFailedToCatchUp),
        indexOf = { ts -> state.messages.indexOfFirst { it.ts == ts } },
        needsOlder = { ts -> VerbaSlackFocus.needsOlder(ts, state.messages, hasOlder = state.nextCursor != null) },
        onLoadOlder = chat::loadOlder,
    )
    val pictures = remember(state.messages) { state.messages.asReversed().flatMap(VerbaPictures::of) }
    val firstNewTs = remember(state.messages, state.newAfterTs, myId) { VerbaNewLine.firstNewTs(state.messages, state.newAfterTs, myId) }
    val isNearTop by remember { derivedStateOf { listState.layoutInfo.visibleItemsInfo.lastOrNull()?.index?.let { it >= state.messages.size - 3 } == true } }
    LaunchedEffect(isNearTop, state.isSavedCopy) {
        if (isNearTop) {
            chat.loadOlder()
        }
    }

    Column(modifier = Modifier.fillMaxSize().background(colors.background)) {
        AppHeader(
            title = title,
            kicker = channel?.let { header ->
                val now = hub.rememberNow()
                val otherMark = hub.nameMarksOf(otherPersonId.takeUnless { isPersonalNotes }).firstOrNull { it !is VerbaNameMark.Leave }
                listOfNotNull(
                    stringResource(if (header.isPrivate) R.string.verba_desks_private_tag else R.string.verba_desks_slack_tag),
                    otherMark?.line(now),
                    header.memberCount.takeIf { it > 0 }?.let { pluralStringResource(R.plurals.verba_chat_members, it, it) },
                ).joinToString(" · ")
            },
            leading = channel?.let { header ->
                {
                    val otherId = header.otherUserId
                    if (header.isDirect && otherId != null) {
                        VerbaAvatar(name = title, url = hub.avatarOf(otherId), size = 38.dp, presence = hub.presenceOf(otherId, java.time.Instant.now().epochSecond))
                    } else {
                        VerbaChannelBadge(isPrivate = header.isPrivate, size = 38.dp)
                    }
                }
            },
            actions = {
                VerbaStarButton(starKey = VerbaStars.keyOf(channel, isPersonalNotes))
                HeaderIconButton(icon = R.drawable.ic_ui_more, description = stringResource(R.string.verba_chat_menu), onClick = { isMenuOpen = true })
            },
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
        VerbaSavedCopyNote(isShown = state.isShowingSavedOnly)
        Box(modifier = Modifier.weight(1f).fillMaxWidth().verbaWallpaper(channel?.wallpaper, hub.settings)) {
            when {
                state.isLoading && state.messages.isEmpty() -> Unit
                state.problem != null && state.messages.isEmpty() -> Column(modifier = Modifier.padding(16.dp)) {
                    GoodsOutLoadProblem(problem = state.problem!!, title = stringResource(R.string.verba_chat_failed), onRetry = chat::load)
                }
                else -> WithVerbaPhotos(pictures = pictures) {
                    LazyColumn(state = listState, reverseLayout = true, contentPadding = PaddingValues(vertical = 12.dp), modifier = Modifier.fillMaxSize()) {
                        items(count = state.messages.size, key = { state.messages[it].id }) { index ->
                            val message = state.messages[index]
                            val previous = state.messages.getOrNull(index + 1)
                            Column(modifier = Modifier.verbaJumpHighlight(isHighlighted = jump.highlighted == message.ts)) {
                                if (message.ts == firstNewTs) {
                                    VerbaNewMessagesLine()
                                }
                                SlackMessageRow(
                                    message = message,
                                    isRunStart = previous == null || previous.author.name != message.author.name || previous.isSystem || previous.isGap || message.ts == firstNewTs,
                                    isGapStart = previous?.isGap != true,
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
            }
        }
        val write = channel?.write
        Column(modifier = Modifier.fillMaxWidth().background(colors.surface).imePadding()) {
            HorizontalDivider(thickness = 1.dp, color = colors.border)
            channel?.let { header -> VerbaSlackGapsNotice(gaps = header.directGaps, channelId = header.id) }
            otherPersonId?.takeUnless { isPersonalNotes }?.let { personId -> VerbaOutsideHoursNotice(personId = personId, name = title.substringBefore(' '), showsLeave = true) }
            if (write != null && !write.allowed) {
                Text(
                    text = write.reason ?: stringResource(R.string.verba_chat_closed),
                    fontSize = 13.sp,
                    color = colors.textSecondary,
                    modifier = Modifier.padding(horizontal = 16.dp, vertical = 12.dp),
                )
            } else {
                VerbaSlackComposerBox(
                    composer = chat.composer,
                    write = write,
                    placeholder = stringResource(R.string.verba_chat_placeholder, title),
                    myId = myId,
                    onShowScheduled = { isScheduledOpen = true },
                ) { draft ->
                    if (draft.text.isNotBlank() && draft.attachments.isEmpty()) {
                        val isSendingAfter = hub.settings?.polishButton != POLISH_ONLY
                        val showPolished = rememberPolishToast()
                        Box(modifier = Modifier.padding(end = 6.dp)) {
                            VerbaPolishButton(isPolishing = draft.isPolishing, isSendingAfter = isSendingAfter, onClick = { chat.composer.polish(isSendingAfter, showPolished) })
                        }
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
            starKey = VerbaStars.keyOf(channel, isPersonalNotes),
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
            isMuted = hub.isDeskMuted(chat.channelId),
            onToggleMute = if (channel?.let { VerbaDeskMutes.canMute(it) } == true) {
                { deskControls.toggleDeskMute(chat.channelId, hub.isDeskMuted(chat.channelId)) }
            } else {
                null
            },
            onLeave = if (group != null) {
                {
                    isMenuOpen = false
                    isLeaving = true
                }
            } else {
                null
            },
        )
    }
    if (isLeaving && group != null) {
        ConfirmDialog(
            title = stringResource(R.string.verba_leave_title, title),
            body = stringResource(R.string.verba_leave_note_slack),
            confirmLabel = stringResource(R.string.verba_desk_leave),
            confirmLook = ButtonLook(ButtonStyle.Danger, R.drawable.ic_fa_sign_out),
            onConfirm = {
                isLeaving = false
                deskControls.leave(group) { navigator.switchSection(VerbaRoute(VerbaSections.VERBS)) }
            },
            onDismiss = { isLeaving = false },
        )
    }
    if (isPinnedOpen) {
        VerbaSlackPinnedSheet(
            channelId = chat.channelId,
            canWrite = channel?.write?.allowed == true,
            onOpen = { message ->
                isPinnedOpen = false
                jump.to(message.ts)
            },
            onDismiss = { isPinnedOpen = false },
        )
    }
    VerbaSlackMessageSheets(
        sheets = sheets,
        writer = chat.writer,
        myId = myId,
        write = channel?.write,
        onReplyInThread = openThread,
        onMarkUnread = { message ->
            chat.markUnreadFrom(message) { result ->
                if (result is GoodsOutResult.Loaded) {
                    hubController.keepUnread(VerbaChatKeys.slack(chat.channelId))
                    hubController.updateSlackChannel(chat.channelId) { it.copy(unread = result.value.unreadCount, mentions = result.value.unreadMentions) }
                } else {
                    toasts.show((VerbaChatViewModel.changeOutcomeOf(result) as? VerbaChangeOutcome.Refused)?.reason ?: resources.getString(R.string.verba_change_failed), ToastKind.Error)
                }
            }
        },
    )
    if (isScheduledOpen) {
        VerbaScheduledSheet(book = chat.composer.scheduledBook, myId = myId, onDismiss = { isScheduledOpen = false })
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
    isGapStart: Boolean = true,
) {
    val colors = LocalAikuColors.current
    if (message.isGap) {
        if (isGapStart) {
            VerbaSlackGapLine()
        }
        return
    }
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
    val hub by LocalVerbaHub.current.state.collectAsStateWithLifecycle()
    val name = message.author.userId?.let { hub.nameOf(it, message.author.name.orEmpty()) } ?: message.author.name.orEmpty()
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
                    Text(text = name, fontWeight = FontWeight.Bold, fontSize = 14.sp, color = colors.text, maxLines = 1, overflow = TextOverflow.Ellipsis, modifier = Modifier.weight(1f, fill = false))
                    VerbaStatusMarks(marks = hub.nameMarksOf(message.author.userId))
                    Text(text = VerbaTime.clockOf(message.sentAt), fontSize = 12.sp, color = colors.textTertiary)
                }
            }
            val web = rememberWebOpener()
            val openLink = LocalVerbaLinkOpener.current ?: web
            val deletedText = stringResource(R.string.verba_slack_deleted)
            val richText = verbaRichText(message.nodes, hub, verbaTextStyles(isOnColour = false, textColour = colors.text), openLink)
            val gifUrl = if (message.isDeleted) null else VerbaSlackGif.urlOf(message.nodes)
            if (gifUrl != null) {
                CompositionLocalProvider(LocalVerbaMessagePress provides onLongPress) { RemoteMessageImage(url = gifUrl) }
            } else Text(
                text = if (message.isDeleted) {
                    AnnotatedString(deletedText)
                } else {
                    VerbaCustomEmoji.withPictures(
                        richText ?: buildAnnotatedString {
                            append(message.text)
                            addVerbaLinks(message.text, colors.link, openLink)
                        },
                    )
                },
                inlineContent = VerbaCustomEmoji.inlinePictures,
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
                CompositionLocalProvider(LocalVerbaMessagePress provides onLongPress) { VerbaSlackFiles(message = message) }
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
                            text = VerbaCustomEmoji.withPictures(AnnotatedString("${reaction.unicode ?: ":${reaction.name}:"} ${reaction.count}")),
                            inlineContent = VerbaCustomEmoji.inlinePictures,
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
