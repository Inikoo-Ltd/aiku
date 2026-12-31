package io.aiku.droid.ui.verba

import androidx.compose.foundation.layout.ExperimentalLayoutApi
import androidx.compose.foundation.Image
import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.clickable
import androidx.compose.foundation.combinedClickable
import androidx.compose.foundation.horizontalScroll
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
import androidx.compose.foundation.layout.sizeIn
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.layout.widthIn
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.lazy.rememberLazyListState
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.verticalScroll
import androidx.compose.material3.HorizontalDivider
import androidx.compose.material3.Icon
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.CompositionLocalProvider
import androidx.compose.runtime.DisposableEffect
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.derivedStateOf
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.draw.rotate
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.luminance
import androidx.compose.ui.layout.ContentScale
import androidx.compose.ui.platform.LocalClipboard
import androidx.compose.ui.platform.LocalResources
import androidx.compose.ui.res.painterResource
import androidx.compose.ui.res.pluralStringResource
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.semantics.Role
import androidx.compose.ui.text.AnnotatedString
import androidx.compose.ui.text.SpanStyle
import androidx.compose.ui.text.buildAnnotatedString
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import androidx.lifecycle.Lifecycle
import androidx.lifecycle.compose.LocalLifecycleOwner
import androidx.lifecycle.compose.LifecycleStartEffect
import androidx.lifecycle.compose.collectAsStateWithLifecycle
import androidx.lifecycle.repeatOnLifecycle
import io.aiku.droid.R
import io.aiku.droid.data.api.GoodsOutResult
import io.aiku.droid.data.api.MyWorkKind
import io.aiku.droid.data.api.VerbaConversation
import io.aiku.droid.data.api.VerbaFile
import io.aiku.droid.data.api.VerbaMessage
import io.aiku.droid.data.api.VerbaRecordAsk
import io.aiku.droid.data.api.VerbaSettings
import io.aiku.droid.data.api.VerbaUpload
import io.aiku.droid.data.live.LiveChannelNames
import io.aiku.droid.ui.components.AikuBottomSheet
import io.aiku.droid.ui.components.AppHeader
import io.aiku.droid.ui.components.HeaderIconButton
import io.aiku.droid.ui.components.LocalToasts
import io.aiku.droid.ui.components.MainBar
import io.aiku.droid.ui.components.OfflineIndicator
import io.aiku.droid.ui.components.RowDivider
import io.aiku.droid.ui.components.ToastKind
import io.aiku.droid.ui.components.rememberFileOpener
import io.aiku.droid.ui.components.rememberRemoteImage
import io.aiku.droid.ui.goodsout.GoodsOutLoadProblem
import io.aiku.droid.ui.live.LiveReconnectEffect
import io.aiku.droid.ui.live.LocalLiveChannels
import io.aiku.droid.ui.mywork.workRoute
import io.aiku.droid.ui.navigation.LocalAppNavigator
import io.aiku.droid.ui.navigation.LocalStaff
import io.aiku.droid.ui.navigation.MainTab
import io.aiku.droid.ui.navigation.PickingSessionRoute
import io.aiku.droid.ui.navigation.VerbaChatRoute
import io.aiku.droid.ui.navigation.VerbaDeskDetailsRoute
import io.aiku.droid.ui.navigation.VerbaProfileRoute
import io.aiku.droid.ui.navigation.VerbaSearchRoute
import io.aiku.droid.ui.theme.LocalAikuColors
import kotlinx.coroutines.flow.filter
import kotlinx.coroutines.launch
import java.time.LocalDate

val VERBA_QUICK_REACTIONS = listOf("👍", "❤️", "😂", "😮", "🙏", "✅")

@OptIn(ExperimentalLayoutApi::class)
@Composable
fun VerbaChatScreen(chat: VerbaChatViewModel, fallbackTitle: String, focusMessageId: Long? = null, tab: MainTab? = null) {
    val state by chat.state.collectAsStateWithLifecycle()
    val draft by chat.box.state.collectAsStateWithLifecycle()
    val showScheduled = rememberScheduledToast()
    val showPolished = rememberPolishToast()
    val voiceLabel = stringResource(R.string.verba_voice_message)
    val hubController = LocalVerbaHub.current
    val hub by hubController.state.collectAsStateWithLifecycle()
    val navigator = LocalAppNavigator.current
    val staff = LocalStaff.current
    val myId = hub.settings?.userId?.takeIf { it > 0 } ?: staff.userId
    val listed = hub.conversations.firstOrNull { it.ulid == chat.ulid }
    val conversation = state.conversation?.let { VerbaDeskCreatorRules.inOpenChat(it, listed) } ?: listed
    val muteTarget = listed ?: conversation
    val conversationControls = rememberConversationControls()
    val title = conversation?.let { conversationTitle(it, myId, hub) } ?: fallbackTitle
    val other = conversation?.takeIf { it.isDirect }?.participants?.firstOrNull { it.id != myId }
    val isAlertsFeed = conversation?.isAlertsFeed == true
    val isOpsClosed = VerbaJoinRules.isOpsClosed(conversation?.contextType, hub.settings?.join)
    val isDirectClosed = VerbaJoinRules.isDirectClosed(conversation, hub.settings?.join)
    var actionsFor by remember { mutableStateOf<VerbaMessage?>(null) }
    var slackActionsFor by remember { mutableStateOf<VerbaMessage?>(null) }
    var isConnectingSlack by remember { mutableStateOf(false) }
    var forwardFor by remember { mutableStateOf<VerbaMessage?>(null) }
    var editFor by remember { mutableStateOf<VerbaMessage?>(null) }
    var deleteFor by remember { mutableStateOf<VerbaMessage?>(null) }
    var seenByFor by remember { mutableStateOf<VerbaMessage?>(null) }
    var versionsFor by remember { mutableStateOf<VerbaMessage?>(null) }
    var isPinnedOpen by remember { mutableStateOf(false) }
    var isSendLaterOpen by remember { mutableStateOf(false) }
    var isScheduledOpen by remember { mutableStateOf(false) }
    var isMenuOpen by remember { mutableStateOf(false) }
    val records by chat.records.state.collectAsStateWithLifecycle()
    val askRecord = rememberVerbaRecordAsk(currentUlid = chat.ulid)
    val toasts = LocalToasts.current
    val resources = LocalResources.current
    val showOutcome = { done: Int, failed: Int ->
        { outcome: VerbaChangeOutcome ->
            when (outcome) {
                VerbaChangeOutcome.Done -> toasts.show(resources.getString(done), ToastKind.Success)
                is VerbaChangeOutcome.Refused -> toasts.show(outcome.reason ?: resources.getString(failed), ToastKind.Error)
            }
        }
    }
    val listState = rememberLazyListState()
    val live = LocalLiveChannels.current
    val lifecycleOwner = LocalLifecycleOwner.current
    val rows = remember(state.messages) { state.messages.asReversed() }
    val memberLines = remember(conversation?.memberEvents, state.messages, state.hasOlder) {
        VerbaMemberEvents.afterMessages(conversation?.memberEvents.orEmpty(), state.messages, state.hasOlder)
    }

    SessionExpiredGuard(isExpired = state.isSessionExpired)
    DisposableEffect(chat) { onDispose { chat.releaseKeptUnread() } }

    VerbaWatchEffect(
        chatKey = VerbaChatKeys.conversation(chat.ulid),
        isKeptUnread = { chat.isKeptUnread },
        onStart = chat::startWatching,
        onStop = chat::stopWatching,
    )
    val controller = LocalVerbaHub.current
    LaunchedEffect(state.slack?.channelId) { state.slack?.channelId?.let(controller::onSlackShown) }
    LiveReconnectEffect { chat.catchUp() }
    VerbaBackOnlineEffect { chat.catchUp() }
    LifecycleStartEffect(chat, controller) {
        if (controller.state.value.settings?.join?.isPending == true) {
            controller.refresh()
        }
        onStopOrDispose { }
    }
    LaunchedEffect(chat, controller) { chat.writeRefusals.collect { controller.refresh() } }
    LaunchedEffect(live, myId, lifecycleOwner) {
        lifecycleOwner.repeatOnLifecycle(Lifecycle.State.STARTED) {
            live.events(LiveChannelNames.personal(myId))
                .filter { it.event in LIVE_VERBA_CHAT_EVENTS || it.event == LIVE_STAFF_TYPING || it.event == LIVE_SLACK_DESK_COUNTS }
                .collect { if (it.event == LIVE_SLACK_DESK_COUNTS) chat.onSlackDeskCounts(VerbaLive.channelIdOf(it.data)) else chat.onLiveEvent(it, myId) }
        }
    }
    LaunchedEffect(myId) { chat.knowMe(myId) }
    val pairedDeskId = conversation?.let(hub::slackDirectOf)?.id
    LaunchedEffect(pairedDeskId) { pairedDeskId?.let(chat::knowSlackDesk) }
    val slackLive = state.slack?.liveChannel?.let { "private-$it" }
    LaunchedEffect(slackLive, lifecycleOwner) {
        slackLive ?: return@LaunchedEffect
        lifecycleOwner.repeatOnLifecycle(Lifecycle.State.STARTED) {
            live.events(slackLive)
                .filter { it.event == LIVE_SLACK_MESSAGE }
                .collect { chat.refreshSlack() }
        }
    }
    val jump = rememberVerbaJump(focusMessageId)
    LaunchedEffect(rows.firstOrNull()?.id) {
        if (jump.target == null && listState.firstVisibleItemIndex <= 2) {
            listState.animateScrollToItem(0)
        }
    }
    VerbaFollowNewestEffect(listState = listState, isSavedCopy = state.isSavedCopy || state.isSlackSavedCopy, isFocused = jump.startsAtMessage)
    VerbaJumpEffect(
        jump = jump,
        listState = listState,
        loadedCount = rows.size,
        isLoading = state.isLoading || state.isLoadingOlder || (state.isSavedCopy && !state.hasFailedToCatchUp),
        indexOf = { id -> rows.indexOfFirst { it.id == id } },
        needsOlder = { id -> VerbaChatFocus.needsOlder(id, oldestLoadedId = rows.lastOrNull { !VerbaDirectSlackRules.isSlackHalf(it.id) }?.id, hasOlder = state.hasOlder) },
        onLoadOlder = chat::loadOlder,
    )
    val pictures = remember(state.messages) { state.messages.flatMap(VerbaPictures::of) }
    val isNearTop by remember { derivedStateOf { listState.layoutInfo.visibleItemsInfo.lastOrNull()?.index?.let { it >= state.messages.size - 3 } == true } }
    LaunchedEffect(isNearTop, state.isSavedCopy) {
        if (isNearTop) {
            chat.loadOlder()
        }
    }

    val colors = LocalAikuColors.current
    Column(modifier = Modifier.fillMaxSize().background(colors.background)) {
        if (tab != null) {
            VerbaTabHeader(
                title = fallbackTitle,
                onDetails = conversation?.let { shown -> { navigator.open(VerbaDeskDetailsRoute(title = title, conversationUlid = shown.ulid)) } },
                onMenu = { isMenuOpen = true },
            )
        } else {
            AppHeader(
                title = title,
                kicker = headerKicker(conversation, other?.id, hub),
                leading = conversation?.let { shown -> { VerbaConversationAvatar(conversation = shown, myId = myId, hub = hub, size = 38.dp) } },
                actions = {
                    if (conversation?.canCall == true && hub.settings?.isCallsEnabled == true) {
                        VerbaCallButtons(conversation = conversation, title = title)
                    }
                    VerbaStarButton(starKey = VerbaStars.keyOf(conversation))
                    HeaderIconButton(icon = R.drawable.ic_ui_more, description = stringResource(R.string.verba_chat_menu), onClick = { isMenuOpen = true })
                },
                modifier = Modifier.clickable(role = Role.Button, enabled = conversation != null) {
                    when {
                        other != null -> navigator.open(VerbaProfileRoute(userId = other.id, conversationUlid = conversation?.ulid))
                        conversation != null -> navigator.open(VerbaDeskDetailsRoute(title = title, conversationUlid = conversation.ulid))
                    }
                },
            )
        }
        OfflineIndicator()
        VerbaSavedCopyNote(isShown = state.isShowingSavedOnly)
        VerbaLiveCallBanner(conversationUlid = chat.ulid, title = title, hub = hub, myId = myId)
        conversation?.takeIf { it.isOps }?.let { RecordHeader(conversation = it) }
        Box(
            modifier = Modifier
                .weight(1f)
                .fillMaxWidth()
                .verbaWallpaper(conversation?.wallpaper, hub.settings),
        ) {
            when {
                isOpsClosed -> Box(modifier = Modifier.padding(vertical = 16.dp)) { VerbaOpsClosedNotice(join = hub.settings?.join) }
                state.isLoading && rows.isEmpty() -> Unit
                state.problem != null && rows.isEmpty() -> Column(modifier = Modifier.padding(16.dp)) {
                    GoodsOutLoadProblem(problem = state.problem!!, title = stringResource(R.string.verba_chat_failed), onRetry = chat::load)
                }
                rows.isEmpty() -> Column(horizontalAlignment = Alignment.CenterHorizontally, modifier = Modifier.align(Alignment.Center).verticalScroll(rememberScrollState())) {
                    VerbaMemberLines(events = memberLines[null], hub = hub)
                    Text(text = stringResource(R.string.verba_chat_empty), color = colors.textSecondary, modifier = Modifier.padding(24.dp))
                }
                else -> WithVerbaPhotos(pictures = pictures) {
                    LazyColumn(
                        state = listState,
                        reverseLayout = true,
                        contentPadding = PaddingValues(vertical = 12.dp),
                        modifier = Modifier.fillMaxSize(),
                    ) {
                        items(rows.size, key = { rows[it].id }) { index ->
                            val message = rows[index]
                            val previous = rows.getOrNull(index + 1)
                            val isRunStart = previous == null || previous.userId != message.userId || previous.isCallEntry || previous.isGap || previous.id in memberLines || dayChanged(previous, message)
                            val isSlackHalf = VerbaDirectSlackRules.isSlackHalf(message.id)
                            Column(modifier = Modifier.verbaJumpHighlight(isHighlighted = jump.highlighted == message.id)) {
                                if (previous == null) {
                                    VerbaMemberLines(events = memberLines[null], hub = hub)
                                }
                                if (previous == null || dayChanged(previous, message)) {
                                    DayDivider(message = message)
                                }
                                if (message.isGap) {
                                    if (previous?.isGap != true) {
                                        VerbaSlackGapLine()
                                    }
                                } else VerbaMessageItem(
                                    message = message,
                                    myId = myId,
                                    hub = hub,
                                    conversation = conversation,
                                    isRunStart = isRunStart,
                                    isTranslated = state.isShowingTranslation(message.id, hub.settings?.isAutoTranslate ?: true),
                                    onReply = { if (!isSlackHalf) chat.startReply(message) },
                                    onForward = { if (!isSlackHalf || chat.canForwardSlackHalf(message)) forwardFor = message },
                                    onLongPress = { if (isSlackHalf) slackActionsFor = message else actionsFor = message },
                                    alertActions = message.alert?.takeIf { isAlertsFeed }?.let { alert ->
                                        val myName = hub.settings?.chatName?.takeIf { it.isNotBlank() } ?: staff.displayName
                                        val onAlertDone = { outcome: VerbaChangeOutcome ->
                                            if (outcome is VerbaChangeOutcome.Refused) {
                                                toasts.show(outcome.reason ?: resources.getString(R.string.verba_alert_failed), ToastKind.Error)
                                            }
                                        }
                                        VerbaAlertActions(
                                            isBusy = alert.id in state.busyAlertIds,
                                            onTake = { chat.changeAlert(message, isResolving = false, myName = myName, onDone = onAlertDone) },
                                            onResolve = { chat.changeAlert(message, isResolving = true, myName = myName, onDone = onAlertDone) },
                                        )
                                    },
                                    aikuActions = if (message.approval != null || message.assistant?.share != null) {
                                        VerbaAikuActions(
                                            isBusy = message.id in state.busyAikuMessageIds,
                                            onDecide = { isApproved ->
                                                chat.decideApproval(message, isApproved) { outcome ->
                                                    if (outcome is VerbaChangeOutcome.Refused) {
                                                        toasts.show(outcome.reason ?: resources.getString(R.string.verba_change_failed), ToastKind.Error)
                                                    }
                                                }
                                            },
                                            onShare = {
                                                chat.shareAnswer(message) { outcome ->
                                                    if (outcome is VerbaChangeOutcome.Refused) {
                                                        toasts.show(outcome.reason ?: resources.getString(R.string.verba_aiku_share_failed), ToastKind.Error)
                                                    }
                                                }
                                            },
                                        )
                                    } else {
                                        null
                                    },
                                    onAsk = askRecord,
                                    onReact = { emoji -> if (!isSlackHalf) chat.react(message, emoji, myId) },
                                    onToggleTranslation = { chat.toggleTranslation(message.id) },
                                    onOpenQuote = { quoteId -> jump.to(quoteId) },
                                    records = records,
                                )
                                VerbaMemberLines(events = memberLines[message.id], hub = hub)
                            }
                        }
                    }
                }
            }
        }
        if (state.typists.isNotEmpty()) {
            Text(
                text = stringResource(R.string.verba_chat_typing, state.typists.joinToString { hub.nameOf(it.userId, it.name).substringBefore(' ') }),
                fontSize = 12.sp,
                color = colors.textSecondary,
                modifier = Modifier.padding(horizontal = 16.dp, vertical = 4.dp),
            )
        }
        val polishButton = hub.settings?.polishButton
        if (!isAlertsFeed && !isDirectClosed) {
            VerbaDirectSlackNoteLine(note = VerbaDirectSlackRules.note(state.slack))
            other?.takeUnless { conversation?.isBotDirect == true }?.let { person -> VerbaOutsideHoursNotice(personId = person.id, name = hub.nameOf(person.id, person.name).substringBefore(' '), showsLeave = false) }
        }
        when {
            isOpsClosed -> Unit
            isDirectClosed -> Column(verticalArrangement = Arrangement.spacedBy(8.dp), modifier = Modifier.padding(vertical = 12.dp)) {
                VerbaDraftNotes(draft = draft, box = chat.box, onRetry = chat::retry)
                VerbaDirectClosedNotice(join = hub.settings?.join)
            }
            isAlertsFeed && draft.replyTo == null -> VerbaAlertsNote()
            else -> VerbaComposer(
                state = state,
                draft = draft,
                box = chat.box,
                placeholder = stringResource(R.string.verba_chat_placeholder, title.substringBefore(' ')),
                hub = hub,
                myId = myId,
                participants = conversation?.participants.orEmpty().takeUnless { conversation?.isDirect == true }.orEmpty(),
                quickReplies = VerbaQuickReplies.kindFor(VerbaQuickReplies.lastFromOthers(state.messages, myId)),
                isPolishSendingAfter = polishButton != POLISH_ONLY,
                onPolish = if (conversation?.isDirect == true) {
                    { chat.polish(isSendingAfter = polishButton != POLISH_ONLY, showPolished) }
                } else {
                    null
                },
                onSendLater = { isSendLaterOpen = true },
                onQuickReply = { reply -> chat.onDraft(VerbaQuickReplies.added(draft.text, reply)) },
                onDraft = chat::onDraft,
                onSend = { chat.send() },
                onCancelReply = chat::cancelReply,
                onAttach = { files -> chat.addAttachments(files, isSendingAtOnce = hub.settings?.isSendingPickedFiles == true) },
                onGif = chat::sendGif,
                onRetry = chat::retry,
                onVoice = { recording, seconds -> chat.sendVoice(recording, seconds, voiceLabel) },
                modifier = Modifier.imePadding(),
            )
        }
        if (!WindowInsets.isImeVisible) {
            MainBar(active = tab ?: MainTab.Verba)
        } else {
            Spacer(modifier = Modifier.navigationBarsPadding())
        }
    }

    slackActionsFor?.let { message ->
        VerbaCopyOnlySheet(
            message = message,
            onForward = if (chat.canForwardSlackHalf(message)) { { forwardFor = message } } else null,
            onDismiss = { slackActionsFor = null },
        )
    }
    if (isConnectingSlack && conversation != null) {
        VerbaAttachSlackSheet(
            conversation = conversation,
            title = title,
            onAttached = {
                hubController.refresh()
                chat.load()
            },
            onDismiss = { isConnectingSlack = false },
        )
    }
    actionsFor?.let { message ->
        VerbaMessageActionsSheet(
            message = message,
            myId = myId,
            myLanguageId = hub.settings?.languageId,
            isShowingTranslation = state.isShowingTranslation(message.id, hub.settings?.isAutoTranslate ?: true),
            onReact = { emoji -> chat.react(message, emoji, myId) },
            onReply = { chat.startReply(message) },
            onForward = { forwardFor = message },
            onToggleTranslation = { chat.toggleTranslation(message.id) },
            canEdit = VerbaMessageChanges.canEdit(message, myId, conversation),
            canDelete = VerbaMessageChanges.canDelete(message, myId, conversation),
            onEdit = { editFor = message },
            onDelete = { deleteFor = message },
            onTogglePin = if (VerbaMessageChanges.canPin(message, conversation)) {
                { chat.togglePin(message, showOutcome(if (message.isPinned) R.string.verba_unpinned else R.string.verba_pinned, R.string.verba_pin_failed)) }
            } else {
                null
            },
            onSeenBy = if (!VerbaReceipts.of(message, conversation, myId).isEmpty) { { seenByFor = message } } else null,
            onEditedVersions = if (state.earlierVersions[message.id].orEmpty().isNotEmpty()) { { versionsFor = message } } else null,
            onMarkUnread = if (VerbaUnreadRules.canMarkUnread(message, myId)) {
                {
                    chat.markUnreadFrom(message) { result ->
                        if (result is GoodsOutResult.Loaded) {
                            hubController.state.value.conversations.firstOrNull { it.ulid == chat.ulid }?.let { listed ->
                                hubController.keepUnread(listed.starKey)
                                hubController.replaceConversation(listed.asUnread(result.value.unreadCount, result.value.isMentioned))
                            }
                        } else {
                            showOutcome(R.string.verba_change_failed, R.string.verba_change_failed)(VerbaChatViewModel.changeOutcomeOf(result))
                        }
                    }
                }
            } else {
                null
            },
            onDismiss = { actionsFor = null },
        )
    }
    seenByFor?.let { message ->
        VerbaReceiptsSheet(receipts = VerbaReceipts.of(message, conversation, myId), hub = hub, onDismiss = { seenByFor = null })
    }
    versionsFor?.let { message ->
        val shown = state.messages.firstOrNull { it.id == message.id } ?: message
        VerbaEditedVersionsSheet(
            current = shown.body.orEmpty(),
            load = { state.earlierVersions[message.id].orEmpty().map { VerbaVersionLine(it) } },
            onDismiss = { versionsFor = null },
        )
    }
    if (isPinnedOpen) {
        LaunchedEffect(Unit) { chat.loadPins() }
        VerbaPinnedSheet(
            pinned = state.pinnedShown,
            isLoading = state.pinned == null && !state.hasPinnedProblem,
            hasProblem = state.hasPinnedProblem,
            hub = hub,
            onOpen = { message ->
                isPinnedOpen = false
                jump.to(message.id)
            },
            onUnpin = { message -> chat.togglePin(message, showOutcome(R.string.verba_unpinned, R.string.verba_pin_failed)) },
            onDismiss = { isPinnedOpen = false },
        )
    }
    if (isSendLaterOpen) {
        VerbaSendLaterSheet(
            book = chat.scheduledBook,
            myId = myId,
            onPick = { moment ->
                isSendLaterOpen = false
                chat.schedule(moment) { outcome -> showScheduled(moment, outcome) }
            },
            onShowScheduled = {
                isSendLaterOpen = false
                isScheduledOpen = true
            },
            onDismiss = { isSendLaterOpen = false },
        )
    }
    VerbaEveryoneQuestion(
        ask = draft.everyoneAsk,
        onSendNow = { chat.send(isNotifyingEveryone = true) },
        onSendLater = { moment -> chat.schedule(moment, isNotifyingEveryone = true) { outcome -> showScheduled(moment, outcome) } },
        onDismiss = { chat.box.change { it.copy(everyoneAsk = null) } },
    )
    if (isScheduledOpen) {
        VerbaScheduledSheet(book = chat.scheduledBook, myId = myId, onDismiss = { isScheduledOpen = false })
    }
    editFor?.let { message ->
        VerbaEditMessageSheet(
            message = message,
            onSave = { body, onDone -> chat.edit(message, body, onDone) },
            onDismiss = { editFor = null },
        )
    }
    deleteFor?.let { message ->
        VerbaDeleteMessageDialog(
            onDelete = { onDone -> chat.delete(message, onDone) },
            onDismiss = { deleteFor = null },
        )
    }
    forwardFor?.let { message ->
        VerbaForwardSheet(
            hub = hub,
            myId = myId,
            onPick = { target, keys, onDone ->
                if (VerbaDirectSlackRules.isSlackHalf(message.id)) chat.forwardSlackHalf(message, target.ulid, keys, onDone) else chat.forward(message, target.ulid, keys, onDone)
            },
            onDismiss = { forwardFor = null },
        )
    }
    if (isMenuOpen) {
        VerbaChatMenuSheet(
            conversation = conversation,
            title = title,
            starKey = VerbaStars.keyOf(conversation),
            otherUserId = other?.id,
            isMuted = muteTarget?.isMuted == true,
            onToggleMute = muteTarget?.let { target -> { conversationControls.toggleMute(target) } },
            onSearch = {
                isMenuOpen = false
                navigator.open(VerbaSearchRoute(conversationUlid = chat.ulid, title = title))
            },
            onDismiss = { isMenuOpen = false },
            onPinned = {
                isMenuOpen = false
                isPinnedOpen = true
            },
            onScheduled = {
                isMenuOpen = false
                isScheduledOpen = true
            },
            onStats = conversation?.takeUnless { it.isAlertsFeed }?.let { shown ->
                {
                    isMenuOpen = false
                    navigator.open(VerbaStatsRoute(title = title, conversationUlid = shown.ulid))
                }
            },
            onTeamVotes = conversation?.takeIf { it.team != null }?.let { team ->
                {
                    isMenuOpen = false
                    navigator.open(VerbaTeamVotesRoute(conversationUlid = team.ulid, title = title))
                }
            },
            onHistory = conversation?.takeIf { it.isNamedDesk }?.let { desk ->
                {
                    isMenuOpen = false
                    navigator.open(VerbaDeskHistoryRoute(conversationUlid = desk.ulid, title = title))
                }
            },
            onConnectSlack = conversation?.takeIf { it.canAttachSlack && !it.isSlackAttached }?.let {
                {
                    isMenuOpen = false
                    isConnectingSlack = true
                }
            },
        )
    }
}

@Composable
private fun headerKicker(conversation: VerbaConversation?, otherId: Long?, hub: VerbaHubState): String? {
    conversation ?: return null
    if (otherId != null) {
        val person = hub.coworker(otherId) ?: return null
        val now = hub.rememberNow()
        val marks = hub.nameMarksOf(otherId).map { it.line(now) }
        val online = if (person.presence(now.toEpochSecond()) == VerbaPresence.Active) stringResource(R.string.verba_chat_online) else null
        return (listOfNotNull(online) + marks).joinToString(" · ").ifBlank { null }
    }
    if (conversation.isOps) {
        return stringResource(contextLabelOf(conversation.contextType))
    }
    return pluralStringResource(R.plurals.verba_chat_members, conversation.participants.size, conversation.participants.size)
}

@Composable
private fun RecordHeader(conversation: VerbaConversation) {
    val colors = LocalAikuColors.current
    val navigator = LocalAppNavigator.current
    val opener = rememberWebOpener()
    val reference = conversation.contextLabel.orEmpty()
    val route: Any? = when (conversation.contextType) {
        "DeliveryNote" -> conversation.contextId?.let { workRoute(MyWorkKind.DeliveryNote, it, reference, "", null) }
        "PickingSession" -> conversation.contextId?.let { PickingSessionRoute(id = it, reference = reference) }
        else -> null
    }
    Row(
        verticalAlignment = Alignment.CenterVertically,
        horizontalArrangement = Arrangement.spacedBy(12.dp),
        modifier = Modifier
            .fillMaxWidth()
            .background(colors.surface)
            .padding(horizontal = 16.dp, vertical = 10.dp),
    ) {
        VerbaContextBadge(contextType = conversation.contextType, size = 36.dp)
        Column(modifier = Modifier.weight(1f)) {
            Row(verticalAlignment = Alignment.CenterVertically, horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                Text(text = reference, fontWeight = FontWeight.Bold, fontSize = 15.sp, color = colors.text, maxLines = 1, overflow = TextOverflow.Ellipsis, modifier = Modifier.weight(1f, fill = false))
                conversation.task?.statusLabel?.let { VerbaTag(text = it) }
            }
            Text(text = stringResource(contextLabelOf(conversation.contextType)), fontSize = 12.sp, color = colors.textSecondary)
        }
        if (route != null || conversation.contextUrl != null) {
            Text(
                text = stringResource(R.string.verba_chat_open_record),
                fontWeight = FontWeight.SemiBold,
                color = colors.link,
                modifier = Modifier
                    .clip(RoundedCornerShape(8.dp))
                    .clickable(role = Role.Button) { if (route != null) navigator.open(route) else conversation.contextUrl?.let(opener) }
                    .padding(horizontal = 10.dp, vertical = 6.dp),
            )
        }
    }
    conversation.task?.let { VerbaTaskDetails(task = it) }
    HorizontalDivider(thickness = 1.dp, color = colors.border)
}

private fun dayChanged(older: VerbaMessage, newer: VerbaMessage): Boolean = VerbaTime.dayOf(older.createdAt) != VerbaTime.dayOf(newer.createdAt)

@Composable
private fun DayDivider(message: VerbaMessage) {
    val colors = LocalAikuColors.current
    val day = VerbaTime.dayOf(message.createdAt) ?: return
    val label = VerbaTime.dayLabel(day, LocalDate.now(), stringResource(R.string.verba_today), stringResource(R.string.verba_yesterday))
    Box(modifier = Modifier.fillMaxWidth().padding(vertical = 8.dp), contentAlignment = Alignment.Center) {
        Text(
            text = label,
            fontSize = 12.sp,
            fontWeight = FontWeight.SemiBold,
            color = colors.textSecondary,
            modifier = Modifier
                .clip(RoundedCornerShape(999.dp))
                .background(colors.surface)
                .border(1.dp, colors.border, RoundedCornerShape(999.dp))
                .padding(horizontal = 10.dp, vertical = 3.dp),
        )
    }
}

@Composable
fun VerbaMessageItem(
    message: VerbaMessage,
    myId: Long,
    hub: VerbaHubState,
    conversation: VerbaConversation?,
    isRunStart: Boolean,
    isTranslated: Boolean,
    onReply: () -> Unit,
    onForward: () -> Unit,
    onLongPress: () -> Unit,
    onReact: (String) -> Unit,
    onToggleTranslation: () -> Unit,
    onOpenQuote: (Long) -> Unit,
    records: VerbaRecordState = VerbaRecordState(),
    alertActions: VerbaAlertActions? = null,
    aikuActions: VerbaAikuActions? = null,
    onAsk: ((VerbaRecordAsk) -> Unit)? = null,
) {
    val settings = hub.settings
    val isMine = message.userId == myId
    val isBubbles = settings?.isBubbles == true
    val name = if (isMine) settings?.chatName?.takeIf { it.isNotBlank() } ?: message.userName else hub.nameOf(message.userId, message.userName)
    val avatarUrl = hub.avatarOf(message.userId) ?: conversation?.participants?.firstOrNull { it.id == message.userId }?.avatar?.url
    val marks = if (isRunStart) hub.nameMarksOf(message.userId) else emptyList()
    val navigator = LocalAppNavigator.current

    VerbaSwipe(
        toRight = VerbaSwipeAction(R.drawable.ic_verba_reply, stringResource(R.string.verba_action_reply), onReply),
        toLeft = VerbaSwipeAction(R.drawable.ic_verba_forward, stringResource(R.string.verba_action_forward), onForward),
        background = Color.Transparent,
    ) {
        val body: @Composable () -> Unit = {
            MessageContent(
                message = message,
                myId = myId,
                hub = hub,
                isMine = isMine,
                isOnColour = isBubbles && isMine,
                isTranslated = isTranslated,
                onToggleTranslation = onToggleTranslation,
                onOpenQuote = onOpenQuote,
                records = records,
                participants = conversation?.participants.orEmpty(),
                aikuActions = aikuActions,
                onAsk = onAsk,
            )
        }
        val messageContent: @Composable () -> Unit = message.alert?.let { alert ->
            { VerbaAlertCard(alert = alert, actions = alertActions, onReply = onReply, content = body) }
        } ?: body
        val content: @Composable () -> Unit = { CompositionLocalProvider(LocalVerbaMessagePress provides onLongPress, content = messageContent) }
        val openProfile = { if (!isMine) navigator.open(VerbaProfileRoute(userId = message.userId, conversationUlid = conversation?.ulid)) }
        Column(modifier = Modifier.fillMaxWidth().combinedClickable(onClick = {}, onLongClick = onLongPress, onLongClickLabel = stringResource(R.string.verba_message_actions))) {
            if (isBubbles) {
                BubbleMessage(
                    message = message,
                    name = name,
                    marks = marks,
                    avatarUrl = avatarUrl,
                    isMine = isMine,
                    isRunStart = isRunStart,
                    settings = settings,
                    ticks = { if (isMine) ReadTicks(message, conversation, myId) },
                    onAvatar = openProfile,
                    content = content,
                )
            } else {
                RowMessage(
                    message = message,
                    name = name,
                    marks = marks,
                    avatarUrl = avatarUrl,
                    isRunStart = isRunStart,
                    ticks = { if (isMine) ReadTicks(message, conversation, myId) },
                    onAvatar = openProfile,
                    content = content,
                )
            }
            Reactions(message = message, myId = myId, isMine = isMine && isBubbles && settings?.isOwnOnRight == true, onReact = onReact)
        }
    }
}

@Composable
private fun RowMessage(
    message: VerbaMessage,
    name: String,
    marks: List<VerbaNameMark>,
    avatarUrl: String?,
    isRunStart: Boolean,
    ticks: @Composable () -> Unit,
    onAvatar: () -> Unit,
    content: @Composable () -> Unit,
) {
    val colors = LocalAikuColors.current
    Row(
        horizontalArrangement = Arrangement.spacedBy(10.dp),
        modifier = Modifier.fillMaxWidth().padding(start = 14.dp, end = 14.dp, top = if (isRunStart) 8.dp else 1.dp),
    ) {
        if (isRunStart) {
            VerbaAvatar(name = name, url = avatarUrl, size = 36.dp, modifier = Modifier.clickable(role = Role.Button, onClick = onAvatar))
        } else {
            Spacer(modifier = Modifier.width(36.dp))
        }
        Column(modifier = Modifier.weight(1f), verticalArrangement = Arrangement.spacedBy(2.dp)) {
            if (isRunStart) {
                Row(verticalAlignment = Alignment.CenterVertically, horizontalArrangement = Arrangement.spacedBy(6.dp)) {
                    Text(text = name, fontWeight = FontWeight.Bold, fontSize = 14.sp, color = colors.text, maxLines = 1, overflow = TextOverflow.Ellipsis, modifier = Modifier.weight(1f, fill = false))
                    VerbaStatusMarks(marks = marks)
                    Text(text = VerbaTime.clockOf(message.createdAt), fontSize = 12.sp, color = colors.textTertiary)
                    ImportantFlag(message)
                }
            }
            Row(verticalAlignment = Alignment.Bottom, horizontalArrangement = Arrangement.spacedBy(6.dp)) {
                Box(modifier = Modifier.weight(1f, fill = false)) { content() }
                if (!isRunStart) {
                    Text(text = VerbaTime.clockOf(message.createdAt), fontSize = 11.sp, color = colors.textQuaternary)
                }
                ticks()
            }
        }
    }
}

@Composable
private fun BubbleMessage(
    message: VerbaMessage,
    name: String,
    marks: List<VerbaNameMark>,
    avatarUrl: String?,
    isMine: Boolean,
    isRunStart: Boolean,
    settings: VerbaSettings?,
    ticks: @Composable () -> Unit,
    onAvatar: () -> Unit,
    content: @Composable () -> Unit,
) {
    val colors = LocalAikuColors.current
    val onRight = isMine && settings?.isOwnOnRight == true
    val fill = if (isMine) ownBubbleColour(settings) else colors.surface
    val textColour = if (isMine) textOn(fill) else colors.text
    val shape = RoundedCornerShape(14.dp)
    Row(
        horizontalArrangement = if (onRight) Arrangement.End else Arrangement.Start,
        verticalAlignment = Alignment.Top,
        modifier = Modifier.fillMaxWidth().padding(start = 12.dp, end = 12.dp, top = if (isRunStart) 8.dp else 2.dp),
    ) {
        val avatar: @Composable () -> Unit = {
            if (isRunStart) {
                VerbaAvatar(name = name, url = avatarUrl, size = 32.dp, modifier = Modifier.clickable(role = Role.Button, onClick = onAvatar))
            } else {
                Spacer(modifier = Modifier.width(32.dp))
            }
        }
        if (!onRight) {
            avatar()
            Spacer(modifier = Modifier.width(8.dp))
        }
        Column(
            verticalArrangement = Arrangement.spacedBy(3.dp),
            modifier = Modifier
                .widthIn(max = 300.dp)
                .clip(shape)
                .background(fill)
                .border(1.dp, if (isMine) fill else colors.border, shape)
                .padding(horizontal = 12.dp, vertical = 8.dp),
        ) {
            if (isRunStart) {
                Row(verticalAlignment = Alignment.CenterVertically, horizontalArrangement = Arrangement.spacedBy(6.dp)) {
                    Text(text = name, fontWeight = FontWeight.Bold, fontSize = 13.sp, color = textColour, maxLines = 1, overflow = TextOverflow.Ellipsis, modifier = Modifier.weight(1f, fill = false))
                    VerbaStatusMarks(marks = marks)
                    Text(text = VerbaTime.clockOf(message.createdAt), fontSize = 11.sp, color = textColour.copy(alpha = 0.7f))
                    ImportantFlag(message)
                }
            }
            content()
            Row(modifier = Modifier.align(Alignment.End), verticalAlignment = Alignment.CenterVertically, horizontalArrangement = Arrangement.spacedBy(4.dp)) {
                if (!isRunStart) {
                    Text(text = VerbaTime.clockOf(message.createdAt), fontSize = 11.sp, color = textColour.copy(alpha = 0.7f))
                }
                ticks()
            }
        }
        if (onRight) {
            Spacer(modifier = Modifier.width(8.dp))
            avatar()
        }
    }
}

@Composable
private fun ImportantFlag(message: VerbaMessage) {
    if (message.isImportant) {
        val colors = LocalAikuColors.current
        Row(verticalAlignment = Alignment.CenterVertically, horizontalArrangement = Arrangement.spacedBy(2.dp)) {
            Icon(painter = painterResource(R.drawable.ic_verba_flag), contentDescription = null, tint = colors.danger, modifier = Modifier.size(12.dp))
            Text(text = stringResource(R.string.verba_chat_important), fontSize = 11.sp, fontWeight = FontWeight.SemiBold, color = colors.danger)
        }
    }
}

@Composable
fun ownBubbleColour(settings: VerbaSettings?): Color {
    val colors = LocalAikuColors.current
    val custom = settings?.wallpaper?.stored?.bubbleColour
    return custom?.takeIf { it.startsWith("#") && it.length == HEX_COLOUR_LENGTH }?.let { hex ->
        runCatching { Color(android.graphics.Color.parseColor(hex)) }.getOrNull()
    } ?: colors.soft
}

@Composable
fun textOn(fill: Color): Color = if (fill.luminance() < DARK_LUMINANCE) Color.White else LocalAikuColors.current.text

private const val HEX_COLOUR_LENGTH = 7
private const val DARK_LUMINANCE = 0.45f

@Composable
private fun MessageContent(
    message: VerbaMessage,
    myId: Long,
    hub: VerbaHubState,
    isMine: Boolean,
    isOnColour: Boolean,
    isTranslated: Boolean,
    onToggleTranslation: () -> Unit,
    onOpenQuote: (Long) -> Unit,
    records: VerbaRecordState,
    participants: List<io.aiku.droid.data.api.VerbaParticipant>,
    aikuActions: VerbaAikuActions?,
    onAsk: ((VerbaRecordAsk) -> Unit)?,
) {
    val colors = LocalAikuColors.current
    val textColour = if (isOnColour) textOn(ownBubbleColour(hub.settings)) else colors.text
    val translation = message.translationFor(hub.settings?.languageId).takeIf { message.userId != myId }
    val mentionHandles = message.mentions.mapNotNull { id -> participants.firstOrNull { it.id == id }?.handle }
    val shownBody = if (isTranslated && translation != null) translation else message.body
    val web = rememberWebOpener()
    val openLink = LocalVerbaLinkOpener.current ?: web
    val linkColour = if (isOnColour) textColour else colors.link
    val translationKey = hub.settings?.languageId?.toString()
    val shownNodes = if (isTranslated && translation != null && translationKey != null) message.translationNodesFor(translationKey) else message.nodes
    val richText = verbaRichText(shownNodes, hub, verbaTextStyles(isOnColour, textColour), openLink)

    Column(verticalArrangement = Arrangement.spacedBy(4.dp)) {
        if (message.isPinned) {
            Row(verticalAlignment = Alignment.CenterVertically, horizontalArrangement = Arrangement.spacedBy(4.dp)) {
                Icon(painter = painterResource(R.drawable.ic_verba_pin), contentDescription = null, tint = textColour.copy(alpha = 0.6f), modifier = Modifier.size(12.dp))
                Text(text = stringResource(R.string.verba_pinned), fontSize = 11.sp, color = textColour.copy(alpha = 0.6f))
            }
        }
        if (message.isForwarded) {
            Row(verticalAlignment = Alignment.CenterVertically, horizontalArrangement = Arrangement.spacedBy(4.dp)) {
                Icon(painter = painterResource(R.drawable.ic_verba_forward), contentDescription = null, tint = textColour.copy(alpha = 0.6f), modifier = Modifier.size(12.dp))
                Text(text = stringResource(R.string.verba_chat_forwarded), fontSize = 11.sp, color = textColour.copy(alpha = 0.6f))
            }
        }
        message.replyTo?.let { quote ->
            Column(
                modifier = Modifier
                    .clip(RoundedCornerShape(8.dp))
                    .background(colors.background.copy(alpha = 0.7f))
                    .clickable(role = Role.Button) { onOpenQuote(quote.id) }
                    .padding(horizontal = 8.dp, vertical = 4.dp),
            ) {
                Text(text = hub.nameOf(quote.userId, quote.userName.orEmpty()), fontSize = 12.sp, fontWeight = FontWeight.Bold, color = colors.link)
                Text(text = quote.text, fontSize = 12.sp, color = colors.textSecondary, maxLines = 2, overflow = TextOverflow.Ellipsis)
            }
        }
        message.gifUrl?.let { url -> RemoteMessageImage(url = url) }
        message.image?.url?.let { url -> RemoteMessageImage(url = url) }
        val imageAttachments = message.attachments.filter { it.isImage }
        if (imageAttachments.isNotEmpty()) {
            VerbaAttachmentImages(files = imageAttachments)
        }
        (listOfNotNull(message.file) + message.attachments.filterNot { it.isImage }).forEach { file ->
            if (file.isVideo) {
                VerbaVideoTile(file = file)
            } else {
                VerbaFileChip(file = file, textColour = textColour)
            }
        }
        message.voice?.let { voice -> VerbaVoiceNote(message = message, voice = voice, textColour = textColour) }
        if (!shownBody.isNullOrBlank() && message.gifUrl == null) {
            Text(
                text = VerbaCustomEmoji.withPictures(
                    richText ?: highlighted(
                        text = shownBody,
                        mentionNames = message.mentions.mapNotNull { id -> hub.coworker(id)?.name } + listOfNotNull(hub.settings?.chatName) + mentionHandles,
                        linkColour = linkColour,
                        onLink = openLink,
                    ),
                ),
                inlineContent = VerbaCustomEmoji.inlinePictures,
                fontSize = 15.sp,
                color = textColour,
            )
        }
        VerbaRecordCards(cards = records.cardsFor(message.body), onAsk = onAsk)
        VerbaRecordChips(chips = records.chipsFor(message.id))
        VerbaAikuNotes.of(message)?.let { note -> VerbaAikuLine(note = note, actions = aikuActions) }
        message.approval?.let { approval -> VerbaApprovalCard(approval = approval, actions = aikuActions) }
        if (message.isEdited) {
            Text(text = stringResource(R.string.verba_chat_edited), fontSize = 11.sp, color = textColour.copy(alpha = 0.6f))
        }
        if (translation != null) {
            Text(
                text = stringResource(if (isTranslated) R.string.verba_chat_translated else R.string.verba_chat_show_translation),
                fontSize = 12.sp,
                color = if (isOnColour) textColour.copy(alpha = 0.7f) else colors.link,
                modifier = Modifier.clickable(role = Role.Button, onClick = onToggleTranslation),
            )
        }
    }
}

@Composable
private fun highlighted(text: String, mentionNames: List<String>, linkColour: Color, onLink: (String) -> Unit): AnnotatedString {
    val colors = LocalAikuColors.current
    return buildAnnotatedString {
        append(text)
        addVerbaLinks(text, linkColour, onLink)
        mentionNames.filter { it.isNotBlank() }.forEach { name ->
            var start = text.indexOf("@${name.substringBefore(' ')}", ignoreCase = true)
            while (start >= 0) {
                val end = (start + 1 + name.substringBefore(' ').length).coerceAtMost(text.length)
                addStyle(SpanStyle(color = colors.link, fontWeight = FontWeight.SemiBold, background = colors.soft), start, end)
                start = text.indexOf("@${name.substringBefore(' ')}", end, ignoreCase = true)
            }
        }
    }
}

@Composable
fun RemoteMessageImage(url: String) {
    val image = rememberRemoteImage(url)
    val colors = LocalAikuColors.current
    val opener = rememberWebOpener()
    val board = LocalVerbaPhotoBoard.current
    if (image != null) {
        Image(
            bitmap = image,
            contentDescription = stringResource(R.string.verba_photo),
            contentScale = ContentScale.Fit,
            modifier = Modifier
                .sizeIn(maxWidth = 260.dp, maxHeight = 260.dp)
                .clip(RoundedCornerShape(10.dp))
                .verbaPictureClick { if (board?.open(url) != true) opener(url) },
        )
    } else {
        Box(modifier = Modifier.size(160.dp, 120.dp).clip(RoundedCornerShape(10.dp)).background(colors.surfaceMuted))
    }
}

@Composable
fun VerbaAttachmentImages(files: List<VerbaFile>) {
    val client = LocalVerbaClient.current
    val opener = rememberFileOpener()
    val colors = LocalAikuColors.current
    val board = LocalVerbaPhotoBoard.current
    Row(horizontalArrangement = Arrangement.spacedBy(6.dp), modifier = Modifier.horizontalScroll(rememberScrollState())) {
        files.forEach { file ->
            Box(
                contentAlignment = Alignment.Center,
                modifier = Modifier
                    .size(120.dp)
                    .clip(RoundedCornerShape(10.dp))
                    .background(colors.surfaceMuted)
                    .verbaPictureClick {
                        if (board?.open(VerbaPictures.of(file).key) != true) {
                            opener.open(file.id, "verba", file.name, download = { target -> client.download(file.url, target) })
                        }
                    },
            ) {
                val image = rememberVerbaAttachmentImage(file)
                if (image != null) {
                    Image(bitmap = image, contentDescription = file.name, contentScale = ContentScale.Crop, modifier = Modifier.matchParentSize())
                } else {
                    Icon(painter = painterResource(R.drawable.ic_ui_photo), contentDescription = file.name, tint = colors.textSecondary, modifier = Modifier.size(28.dp))
                }
            }
        }
    }
}

@Composable
fun VerbaFileChip(file: VerbaFile, textColour: Color) {
    val client = LocalVerbaClient.current
    val opener = rememberFileOpener()
    val colors = LocalAikuColors.current
    Row(
        verticalAlignment = Alignment.CenterVertically,
        horizontalArrangement = Arrangement.spacedBy(8.dp),
        modifier = Modifier
            .clip(RoundedCornerShape(10.dp))
            .background(colors.background.copy(alpha = 0.7f))
            .clickable(role = Role.Button) { opener.open(file.id, "verba", file.name, download = { target -> client.download(file.url, target) }) }
            .padding(horizontal = 10.dp, vertical = 8.dp),
    ) {
        Text(text = file.type ?: "FILE", fontSize = 11.sp, fontWeight = FontWeight.Bold, color = colors.danger)
        Column {
            Text(text = file.name, fontSize = 13.sp, color = textColour, maxLines = 1, overflow = TextOverflow.Ellipsis)
            file.size?.let { Text(text = readableSize(it), fontSize = 11.sp, color = textColour.copy(alpha = 0.7f)) }
        }
        if (opener.openingKey == file.id) {
            Text(text = "…", color = textColour)
        }
    }
}

fun readableSize(bytes: Long): String = when {
    bytes >= BYTES_IN_MEGABYTE -> String.format(java.util.Locale.getDefault(), "%.1f MB", bytes / BYTES_IN_MEGABYTE.toDouble())
    bytes >= BYTES_IN_KILOBYTE -> "${bytes / BYTES_IN_KILOBYTE} KB"
    else -> "$bytes B"
}

private const val BYTES_IN_KILOBYTE = 1024L
private const val BYTES_IN_MEGABYTE = 1024L * 1024L

@Composable
private fun ReadTicks(message: VerbaMessage, conversation: VerbaConversation?, myId: Long) {
    val colors = LocalAikuColors.current
    val sentAt = VerbaTime.instantOf(message.createdAt) ?: return
    val others = conversation?.participants?.filter { it.id != myId }.orEmpty()
    val hasRead = others.isNotEmpty() && others.all { participant -> VerbaTime.instantOf(participant.lastReadAt)?.let { !it.isBefore(sentAt) } == true }
    val hasDelivered = hasRead || (others.isNotEmpty() && others.all { participant -> VerbaTime.instantOf(participant.lastDeliveredAt)?.let { !it.isBefore(sentAt) } == true })
    val (icon, tint, label) = when {
        hasRead -> Triple(R.drawable.ic_ui_check_double, colors.link, R.string.verba_chat_read)
        hasDelivered -> Triple(R.drawable.ic_ui_check_double, colors.textTertiary, R.string.verba_chat_delivered)
        else -> Triple(R.drawable.ic_ui_check, colors.textTertiary, R.string.verba_chat_sent)
    }
    Icon(painter = painterResource(icon), contentDescription = stringResource(label), tint = tint, modifier = Modifier.size(14.dp))
}

@Composable
@OptIn(ExperimentalLayoutApi::class)
private fun Reactions(message: VerbaMessage, myId: Long, isMine: Boolean, onReact: (String) -> Unit) {
    val reactions = message.reactionsByEmoji
    if (reactions.isEmpty()) {
        return
    }
    val colors = LocalAikuColors.current
    FlowRow(
        horizontalArrangement = Arrangement.spacedBy(6.dp, if (isMine) Alignment.End else Alignment.Start),
        verticalArrangement = Arrangement.spacedBy(4.dp),
        modifier = Modifier.fillMaxWidth().padding(start = 60.dp, end = 14.dp, top = 4.dp),
    ) {
        reactions.forEach { (emoji, people) ->
            val isOwn = myId in people
            val shape = RoundedCornerShape(999.dp)
            Row(
                verticalAlignment = Alignment.CenterVertically,
                horizontalArrangement = Arrangement.spacedBy(4.dp),
                modifier = Modifier
                    .clip(shape)
                    .background(if (isOwn) colors.soft else colors.surface)
                    .border(1.dp, if (isOwn) colors.softBorder else colors.border, shape)
                    .clickable(role = Role.Button) { onReact(emoji) }
                    .padding(horizontal = 8.dp, vertical = 2.dp),
            ) {
                VerbaEmojiGlyph(emoji = emoji, fontSize = 14.sp)
                Text(text = people.size.toString(), fontSize = 12.sp, fontWeight = FontWeight.SemiBold, color = if (isOwn) colors.softInk else colors.textSecondary)
            }
        }
    }
}

@Composable
fun HeaderlessIcon(icon: Int, description: String, onClick: () -> Unit, modifier: Modifier = Modifier, rotation: Float = 0f, tint: Color = LocalAikuColors.current.textSecondary) {
    Box(
        contentAlignment = Alignment.Center,
        modifier = modifier
            .size(40.dp)
            .clip(CircleShape)
            .clickable(role = Role.Button, onClickLabel = description, onClick = onClick),
    ) {
        Icon(
            painter = painterResource(icon),
            contentDescription = description,
            tint = tint,
            modifier = Modifier.size(22.dp).then(if (rotation != 0f) Modifier.graphicsRotation(rotation) else Modifier),
        )
    }
}

private fun Modifier.graphicsRotation(degrees: Float): Modifier = this.rotate(degrees)

@Composable
private fun VerbaComposer(
    state: VerbaChatUiState,
    draft: VerbaDraft,
    box: VerbaDraftBox,
    placeholder: String,
    hub: VerbaHubState,
    myId: Long,
    participants: List<io.aiku.droid.data.api.VerbaParticipant>,
    quickReplies: VerbaQuickReplies.Kind?,
    isPolishSendingAfter: Boolean,
    onPolish: (() -> Unit)?,
    onSendLater: () -> Unit,
    onQuickReply: (String) -> Unit,
    onDraft: (String) -> Unit,
    onSend: () -> Unit,
    onCancelReply: () -> Unit,
    onAttach: (List<VerbaAttachmentDraft>) -> Unit,
    onGif: (String) -> Unit,
    onRetry: (VerbaParcel) -> Unit,
    onVoice: (VerbaUpload, Double) -> Unit,
    modifier: Modifier = Modifier,
) {
    val colors = LocalAikuColors.current
    val pickFiles = rememberVerbaFilePicker(onPicked = onAttach)
    val goesToSlack = state.goesToSlack(draft)
    val limit = state.textLimit(draft)

    Column(modifier = modifier.fillMaxWidth().background(colors.surface)) {
        HorizontalDivider(thickness = 1.dp, color = colors.border)
        val mentionQuery = VerbaMentions.queryOf(draft.text)
        val slackMatches = if (goesToSlack) VerbaSlackMentions.suggestionsFor(draft.text, state.slack?.people.orEmpty(), state.slack?.channels.orEmpty()) { hub.nameOf(null, it) } else emptyList()
        val mentionMatches = mentionQuery?.takeUnless { goesToSlack }?.let { query -> VerbaMentions.matches(participants, myId, query) { hub.nameOf(it.id, it.name) } }.orEmpty()
        if (slackMatches.isNotEmpty()) {
            VerbaSlackMentionSuggestions(matches = slackMatches, hub = hub, onPick = { person -> box.change { it.mentioning(person) } })
        } else if (mentionMatches.isNotEmpty()) {
            VerbaMentionSuggestions(matches = mentionMatches, hub = hub, onPick = { onDraft(VerbaMentions.insert(draft.text, it)) })
        } else if (!draft.hasContent && draft.replyTo == null && !draft.isSending) {
            VerbaQuickReplyRow(kind = quickReplies, onPick = onQuickReply)
        } else {
            VerbaEmojiSuggestions(draft = draft.text, onDraft = onDraft)
        }
        draft.replyTo?.let { reply ->
            Row(
                verticalAlignment = Alignment.CenterVertically,
                modifier = Modifier.fillMaxWidth().padding(start = 16.dp, end = 4.dp, top = 8.dp),
            ) {
                Box(modifier = Modifier.width(3.dp).heightIn(min = 32.dp).background(colors.link))
                Column(modifier = Modifier.weight(1f).padding(start = 8.dp)) {
                    Text(text = stringResource(R.string.verba_chat_replying_to, hub.nameOf(reply.userId, reply.userName).substringBefore(' ')), fontSize = 12.sp, fontWeight = FontWeight.Bold, color = colors.link)
                    Text(text = reply.body ?: stringResource(R.string.verba_attachment), fontSize = 12.sp, color = colors.textSecondary, maxLines = 1, overflow = TextOverflow.Ellipsis)
                }
                HeaderlessIcon(icon = R.drawable.ic_ui_close, description = stringResource(R.string.verba_chat_cancel_reply), onClick = onCancelReply)
            }
        }
        VerbaDraftNotes(draft = draft, box = box, onRetry = onRetry)
        VerbaMessageBox(
            draft = draft.text,
            onDraft = onDraft,
            placeholder = placeholder,
            flavour = if (goesToSlack) VerbaFormatFlavour.Slack else VerbaFormatFlavour.Verba,
            limit = limit,
            onAttach = pickFiles,
            onGif = onGif,
        ) {
            if (onPolish != null && draft.text.isNotBlank() && draft.attachments.isEmpty()) {
                Box(modifier = Modifier.padding(end = 6.dp)) {
                    VerbaPolishButton(isPolishing = draft.isPolishing, isSendingAfter = isPolishSendingAfter, onClick = onPolish)
                }
            }
            VerbaDraftSendButton(draft = draft, limit = limit, onSend = onSend, onSendLater = onSendLater, onVoice = onVoice)
        }
    }
}

const val POLISH_ONLY = "polish"

internal fun android.content.Context.displayNameOf(uri: android.net.Uri): String =
    contentResolver.query(uri, arrayOf(android.provider.OpenableColumns.DISPLAY_NAME), null, null, null)?.use { cursor ->
        if (cursor.moveToFirst()) cursor.getString(0) else null
    } ?: uri.lastPathSegment ?: "file"

internal fun android.content.Context.sizeOf(uri: android.net.Uri): Long? =
    contentResolver.query(uri, arrayOf(android.provider.OpenableColumns.SIZE), null, null, null)?.use { cursor ->
        if (cursor.moveToFirst() && !cursor.isNull(0)) cursor.getLong(0) else null
    }

@Composable
fun VerbaMessageActionsSheet(
    message: VerbaMessage,
    myId: Long,
    myLanguageId: Long?,
    isShowingTranslation: Boolean,
    onReact: (String) -> Unit,
    onReply: () -> Unit,
    onForward: () -> Unit,
    onToggleTranslation: () -> Unit,
    onDismiss: () -> Unit,
    canEdit: Boolean = false,
    canDelete: Boolean = false,
    onEdit: () -> Unit = {},
    onDelete: () -> Unit = {},
    onTogglePin: (() -> Unit)? = null,
    onSeenBy: (() -> Unit)? = null,
    onEditedVersions: (() -> Unit)? = null,
    onMarkUnread: (() -> Unit)? = null,
) {
    val colors = LocalAikuColors.current
    val clipboard = LocalClipboard.current
    val toasts = LocalToasts.current
    val resources = LocalResources.current
    val scope = rememberCoroutineScope()
    val close = { action: () -> Unit -> { action(); onDismiss() } }
    var isPickingReaction by remember { mutableStateOf(false) }

    AikuBottomSheet(title = message.body?.take(80)?.ifBlank { null } ?: stringResource(R.string.verba_message_actions), onDismiss = onDismiss) {
        if (isPickingReaction) {
            VerbaReactionPicker(onPick = { emoji -> close { onReact(emoji) }() })
            return@AikuBottomSheet
        }
        Row(horizontalArrangement = Arrangement.SpaceEvenly, verticalAlignment = Alignment.CenterVertically, modifier = Modifier.fillMaxWidth().padding(vertical = 8.dp)) {
            VERBA_QUICK_REACTIONS.forEach { emoji ->
                Text(
                    text = emoji,
                    fontSize = 26.sp,
                    modifier = Modifier.clip(CircleShape).clickable(role = Role.Button, onClick = close { onReact(emoji) }).padding(8.dp),
                )
            }
            Box(
                contentAlignment = Alignment.Center,
                modifier = Modifier
                    .size(44.dp)
                    .clip(CircleShape)
                    .background(colors.surfaceMuted)
                    .clickable(role = Role.Button, onClickLabel = stringResource(R.string.verba_reaction_more)) { isPickingReaction = true },
            ) {
                Icon(painter = painterResource(R.drawable.ic_ui_plus), contentDescription = stringResource(R.string.verba_reaction_more), tint = colors.textSecondary, modifier = Modifier.size(22.dp))
            }
        }
        RowDivider()
        VerbaSheetAction(icon = R.drawable.ic_verba_reply, label = stringResource(R.string.verba_action_reply), onClick = close(onReply))
        VerbaSheetAction(icon = R.drawable.ic_verba_forward, label = stringResource(R.string.verba_action_forward), onClick = close(onForward))
        if (message.translationFor(myLanguageId) != null && message.userId != myId) {
            VerbaSheetAction(
                icon = R.drawable.ic_verba_translate,
                label = stringResource(if (isShowingTranslation) R.string.verba_action_show_original else R.string.verba_action_translate),
                onClick = close(onToggleTranslation),
            )
        }
        onMarkUnread?.let { mark -> VerbaSheetAction(icon = R.drawable.ic_ui_mail, label = stringResource(R.string.verba_mark_unread), onClick = close(mark)) }
        onTogglePin?.let { toggle ->
            VerbaSheetAction(icon = R.drawable.ic_verba_pin, label = stringResource(if (message.isPinned) R.string.verba_action_unpin else R.string.verba_action_pin), onClick = close(toggle))
        }
        VerbaMessageExtraActions(message = message, onDone = onDismiss)
        onSeenBy?.let { open -> VerbaSheetAction(icon = R.drawable.ic_ui_check_double, label = stringResource(R.string.verba_action_seen_by), onClick = close(open)) }
        onEditedVersions?.let { open -> VerbaSheetAction(icon = R.drawable.ic_fa_history, label = stringResource(R.string.verba_versions_title), onClick = close(open)) }
        if (!message.body.isNullOrBlank()) {
            VerbaSheetAction(
                icon = R.drawable.ic_verba_copy,
                label = stringResource(R.string.verba_action_copy),
                onClick = close {
                    scope.launch {
                        clipboard.setClipEntry(androidx.compose.ui.platform.ClipEntry(android.content.ClipData.newPlainText("verba", message.body)))
                        toasts.show(resources.getString(R.string.verba_copied), ToastKind.Info)
                    }
                },
            )
        }
        VerbaCopyImageAction(pictures = VerbaPictures.of(message), onDone = onDismiss)
        if (canEdit) {
            VerbaSheetAction(icon = R.drawable.ic_ui_edit, label = stringResource(R.string.verba_action_edit), onClick = close(onEdit))
        }
        if (canDelete) {
            VerbaSheetAction(icon = R.drawable.ic_ui_trash, label = stringResource(R.string.verba_action_delete), onClick = close(onDelete), tint = colors.danger)
        }
        Spacer(modifier = Modifier.padding(bottom = 8.dp))
        Text(text = "", color = colors.text)
    }
}

@Composable
fun VerbaSheetAction(icon: Int, label: String, onClick: () -> Unit, tint: Color = LocalAikuColors.current.text) {
    val colors = LocalAikuColors.current
    Row(
        verticalAlignment = Alignment.CenterVertically,
        horizontalArrangement = Arrangement.spacedBy(14.dp),
        modifier = Modifier
            .fillMaxWidth()
            .clip(RoundedCornerShape(10.dp))
            .clickable(role = Role.Button, onClick = onClick)
            .heightIn(min = 48.dp)
            .padding(horizontal = 8.dp),
    ) {
        Icon(painter = painterResource(icon), contentDescription = null, tint = colors.textSecondary, modifier = Modifier.size(22.dp))
        Text(text = label, fontSize = 15.sp, color = tint)
    }
}

@Composable
fun VerbaForwardSheet(hub: VerbaHubState, myId: Long, onPick: (VerbaConversation, VerbaForwardKeys, (VerbaChangeOutcome) -> Unit) -> Unit, onDismiss: () -> Unit) {
    val toasts = LocalToasts.current
    val resources = LocalResources.current
    val keys = remember { VerbaForwardKeys() }
    var sendingTo by remember { mutableStateOf<String?>(null) }
    var query by remember { mutableStateOf("") }
    val targets = hub.conversations.filter { it.myLeftAt == null && !it.isAlertsFeed }
    AikuBottomSheet(title = stringResource(R.string.verba_forward_title), onDismiss = onDismiss) {
        io.aiku.droid.ui.components.SearchField(value = query, onValueChange = { query = it }, placeholder = stringResource(R.string.verba_forward_search))
        Spacer(modifier = Modifier.padding(top = 8.dp))
        targets
            .map { it to conversationTitle(it, myId, hub) }
            .filter { (conversation, title) -> query.isBlank() || title.contains(query, ignoreCase = true) || VerbaListing.matches(conversation, query, hub) }
            .take(MAX_FORWARD_TARGETS)
            .forEach { (conversation, title) ->
                VerbaSheetAction(
                    icon = if (conversation.isDirect) R.drawable.ic_ui_person else if (conversation.isOps) R.drawable.ic_ui_chat else R.drawable.ic_verba_hashtag,
                    label = title,
                    onClick = {
                        if (sendingTo != null) {
                            return@VerbaSheetAction
                        }
                        sendingTo = conversation.ulid
                        onPick(conversation, keys) { outcome ->
                            sendingTo = null
                            when (outcome) {
                                VerbaChangeOutcome.Done -> {
                                    toasts.show(resources.getString(R.string.verba_forwarded_toast), ToastKind.Success)
                                    onDismiss()
                                }
                                is VerbaChangeOutcome.Refused -> toasts.show(outcome.reason ?: resources.getString(R.string.verba_forward_failed), ToastKind.Error)
                            }
                        }
                    },
                )
            }
    }
}

private const val MAX_FORWARD_TARGETS = 40

@Composable
fun openChatFor(conversation: VerbaConversation, title: String): () -> Unit {
    val navigator = LocalAppNavigator.current
    return { navigator.open(VerbaChatRoute(ulid = conversation.ulid, title = title)) }
}
