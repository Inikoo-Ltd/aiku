package io.aiku.droid.ui.verba

import androidx.lifecycle.ViewModel
import androidx.lifecycle.viewModelScope
import io.aiku.droid.data.api.GoodsOutResult
import io.aiku.droid.data.api.VerbaClient
import io.aiku.droid.data.api.VerbaConversation
import io.aiku.droid.data.api.VerbaJson
import io.aiku.droid.data.api.VerbaMessage
import io.aiku.droid.data.api.VerbaOutgoing
import io.aiku.droid.data.api.VerbaRecordSource
import io.aiku.droid.data.api.VerbaSlackMessage
import io.aiku.droid.data.api.markSlackRead
import io.aiku.droid.data.api.VerbaSchedulePlace
import io.aiku.droid.data.api.VerbaUpload
import io.aiku.droid.data.api.VerbaAlert
import io.aiku.droid.data.api.acknowledgeAlert
import io.aiku.droid.data.api.decideApproval
import io.aiku.droid.data.api.shareAnswer
import io.aiku.droid.data.api.pinMessage
import io.aiku.droid.data.api.resolveAlert
import io.aiku.droid.data.api.pins
import io.aiku.droid.data.api.schedule
import io.aiku.droid.data.api.conversations
import io.aiku.droid.data.api.deleteMessage
import io.aiku.droid.data.api.editMessage
import io.aiku.droid.data.api.forward
import io.aiku.droid.data.api.forwardSlack
import io.aiku.droid.data.api.markRead
import io.aiku.droid.data.api.markUnread
import io.aiku.droid.data.api.VerbaMarkedUnread
import io.aiku.droid.data.api.messages
import io.aiku.droid.data.api.react
import io.aiku.droid.data.api.sendMessage
import io.aiku.droid.data.api.typing
import io.aiku.droid.data.cache.NoVerbaSavedChats
import io.aiku.droid.data.cache.VerbaSavedChats
import io.aiku.droid.data.cache.VerbaSavedPlaces
import io.aiku.droid.data.live.LiveEvent
import io.aiku.droid.data.live.LiveEventNames
import io.aiku.droid.ui.goodsout.GoodsOutProblem
import io.aiku.droid.ui.goodsout.problem
import kotlinx.coroutines.Job
import kotlinx.coroutines.channels.Channel
import kotlinx.coroutines.delay
import kotlinx.coroutines.flow.Flow
import kotlinx.coroutines.flow.MutableStateFlow
import kotlinx.coroutines.flow.StateFlow
import kotlinx.coroutines.flow.asStateFlow
import kotlinx.coroutines.flow.distinctUntilChanged
import kotlinx.coroutines.flow.drop
import kotlinx.coroutines.flow.filter
import kotlinx.coroutines.flow.map
import kotlinx.coroutines.flow.receiveAsFlow
import kotlinx.coroutines.flow.update
import kotlinx.coroutines.launch
import kotlinx.serialization.json.JsonObject
import kotlinx.serialization.json.jsonPrimitive
import kotlinx.serialization.json.longOrNull

data class VerbaTypist(val userId: Long, val name: String, val untilMillis: Long)

data class VerbaChatUiState(
    val conversation: VerbaConversation? = null,
    val messages: List<VerbaMessage> = emptyList(),
    val hasOlder: Boolean = false,
    val isLoading: Boolean = true,
    val isLoadingOlder: Boolean = false,
    val problem: GoodsOutProblem? = null,
    val typists: List<VerbaTypist> = emptyList(),
    val isSessionExpired: Boolean = false,
    val flippedTranslationIds: Set<Long> = emptySet(),
    val earlierVersions: Map<Long, List<String>> = emptyMap(),
    val pinned: List<VerbaMessage>? = null,
    val hasPinnedProblem: Boolean = false,
    val busyAlertIds: Set<Long> = emptySet(),
    val busyAikuMessageIds: Set<Long> = emptySet(),
    val slack: VerbaDirectSlack? = null,
    val isSavedCopy: Boolean = false,
    val isSlackSavedCopy: Boolean = false,
    val hasFailedToCatchUp: Boolean = false,
) {

    val isShowingSavedOnly: Boolean get() = (isSavedCopy || isSlackSavedCopy) && hasFailedToCatchUp

    fun isShowingTranslation(messageId: Long, isAutoTranslate: Boolean): Boolean = (messageId in flippedTranslationIds) != isAutoTranslate

    fun absorbing(incoming: List<VerbaMessage>): VerbaChatUiState =
        copy(messages = VerbaChatViewModel.merge(messages, incoming), earlierVersions = VerbaEditedVersions.track(messages, incoming, earlierVersions))

    val verbaMessages: List<VerbaMessage> get() = messages.filterNot { VerbaDirectSlackRules.isSlackHalf(it.id) }

    val pinnedShown: List<VerbaMessage>
        get() {
            val loaded = messages.associateBy { it.id }
            val fromServer = pinned.orEmpty().map { loaded[it.id] ?: it }
            val pinnedHere = messages.filter { message -> message.isPinned && fromServer.none { it.id == message.id } }
            return (fromServer + pinnedHere).filter { it.isPinned }
        }

    fun goesToSlack(draft: VerbaDraft): Boolean = slack?.sendsToSlack == true && draft.replyTo == null

    fun textLimit(draft: VerbaDraft): VerbaTextLimit = if (goesToSlack(draft)) VerbaTextLimit.Slack else VerbaTextLimit.Verba

    fun staysInVerba(draft: VerbaDraft): Boolean {
        val isRouteUnknown = slack == null && conversation?.let { VerbaDirectSlackRules.wantsSlack(it.isDirect, it.isSlackAttached, it.isOps) } == true
        return draft.replyTo != null || !(isRouteUnknown || slack?.sendsToSlack == true)
    }

    fun fileRules(draft: VerbaDraft): VerbaFileRules = if (staysInVerba(draft)) VerbaFileRules.Verba else (slack?.limits ?: VerbaSlackLimits()).files
}

private data class VerbaKeptMessages(val messages: List<VerbaMessage>, val isWholeChat: Boolean)

class VerbaChatViewModel(
    private val client: VerbaClient,
    private val drafts: VerbaDrafts,
    val ulid: String,
    private val now: () -> Long = { System.currentTimeMillis() },
    private val saved: VerbaSavedChats = NoVerbaSavedChats,
) : ViewModel() {

    private val mutableState = MutableStateFlow(VerbaChatUiState())
    private val deletedIds = mutableSetOf<Long>()
    val state: StateFlow<VerbaChatUiState> = mutableState.asStateFlow()
    private val refusals = Channel<Unit>(Channel.CONFLATED)
    val writeRefusals: Flow<Unit> = refusals.receiveAsFlow()
    val records = VerbaRecordLoader(client, VerbaRecordSource.VERBA, viewModelScope)
    val scheduledBook = VerbaScheduledBook(client, viewModelScope)
    val box = drafts.box(VerbaPlaces.conversation(ulid))
    private val savedPlace = VerbaSavedPlaces.conversation(ulid)
    private var savedIds: Set<Long> = emptySet()

    private var lastTypingSentAt = 0L
    private var refreshJob: Job? = null
    private var keptUnreadFrom: Long? = null
    private var slackMessages: List<VerbaSlackMessage> = emptyList()
    private var haveSlackThreadsBeenRead = false
    private var myId = 0L
    private var shownDeliveries = 0
    private var loadJob: Job? = null
    private var hasLoaded = false
    private var isWatched = false

    val isKeptUnread: Boolean get() = keptUnreadFrom != null

    private val isMarkingRead: Boolean get() = isWatched && !isKeptUnread

    init {
        refreshAfterEarlierDeliveries()
        keepWhatIsLoaded()
    }

    private fun keepWhatIsLoaded() {
        viewModelScope.launch {
            mutableState
                .filter { hasLoaded && !it.isSavedCopy }
                .map { state -> VerbaKeptMessages(state.verbaMessages, isWholeChat = !state.hasOlder) }
                .distinctUntilChanged()
                .collect { kept ->
                    if (mutableState.value.conversation?.myLeftAt == null) {
                        saved.keepSoon(savedPlace, kept.messages, kept.isWholeChat)
                    }
                }
        }
    }

    fun startWatching() {
        isWatched = true
        saved.markOpened(savedPlace.key)
        catchUp()
    }

    fun catchUp() {
        haveSlackThreadsBeenRead = false
        if (!hasLoaded) {
            load()
            return
        }
        refreshJob?.cancel()
        refreshJob = null
        refreshNewest()
        viewModelScope.launch { loadConversation() }
    }

    fun stopWatching() {
        isWatched = false
    }

    private fun refreshAfterEarlierDeliveries() {
        viewModelScope.launch {
            box.state.map { it.sentCount }.distinctUntilChanged().drop(1).collect {
                if (shownDeliveries > 0) shownDeliveries -= 1 else refreshNewest()
            }
        }
    }

    fun load() {
        loadJob?.cancel()
        loadJob = viewModelScope.launch {
            mutableState.update { it.copy(isLoading = true, problem = null) }
            val showingSaved = launch { showSaved() }
            loadConversation()
            val knownBefore = mutableState.value.verbaMessages.map { it.id }.toSet()
            when (val result = client.messages(ulid, isMarkingRead)) {
                is GoodsOutResult.Loaded -> {
                    showingSaved.cancel()
                    takeNewest(result.value, knownBefore)
                    keepUnread()
                }
                else -> {
                    showingSaved.join()
                    onNewestFailed(result)
                    mutableState.update { it.copy(isLoading = false, problem = result.problem(), isSessionExpired = result is GoodsOutResult.SessionExpired) }
                }
            }
            loadSlack()
        }
    }

    private suspend fun showSaved() {
        if (hasLoaded || mutableState.value.isSavedCopy) {
            return
        }
        val stored = saved.read(savedPlace).filterNot { it.id in deletedIds }
        if (hasLoaded || stored.isEmpty()) {
            return
        }
        savedIds = stored.map { it.id }.toSet()
        mutableState.update { it.copy(messages = merge(stored, it.messages), hasOlder = true, isSavedCopy = true) }
        loadRecords(stored)
    }

    private fun takeNewest(page: List<VerbaMessage>, knownBefore: Set<Long>) {
        val isWholeChat = page.size < PAGE_SIZE
        val fresh = page.filterNot { it.id in deletedIds }
        val known = knownBefore + savedIds
        hasLoaded = true
        savedIds = emptySet()
        mutableState.update { state ->
            val joined = VerbaSavedRules.joined(state.verbaMessages, fresh, isWholeChat, state.isSavedCopy, known) { it.id }
            state.copy(
                messages = VerbaDirectSlackRules.ordered(state.messages.filter { VerbaDirectSlackRules.isSlackHalf(it.id) } + joined.messages),
                earlierVersions = VerbaEditedVersions.track(state.messages, fresh, state.earlierVersions),
                hasOlder = if (joined.isJoined) state.hasOlder else !isWholeChat,
                isLoading = false,
                problem = null,
                isSavedCopy = false,
                hasFailedToCatchUp = state.hasFailedToCatchUp && state.isSlackSavedCopy,
            )
        }
        loadRecords(fresh)
    }

    private fun onNewestFailed(result: GoodsOutResult<*>) {
        if (!result.isRefusal) {
            mutableState.update { it.copy(hasFailedToCatchUp = true) }
            return
        }
        hasLoaded = false
        savedIds = emptySet()
        saved.forget(savedPlace.key)
        mutableState.update { state ->
            state.copy(messages = state.messages.filter { VerbaDirectSlackRules.isSlackHalf(it.id) }, hasOlder = false, isSavedCopy = false, problem = result.problem())
        }
    }

    fun knowSlackDesk(channelId: Long) {
        viewModelScope.launch {
            if (slackMessages.isNotEmpty() || mutableState.value.slack != null) {
                return@launch
            }
            val stored = saved.read(VerbaSavedPlaces.desk(channelId))
            if (stored.isEmpty() || slackMessages.isNotEmpty() || mutableState.value.slack != null) {
                return@launch
            }
            slackMessages = VerbaDirectSlackRules.merge(emptyList(), stored)
            mutableState.update { it.copy(isSlackSavedCopy = true) }
            showSlackHalf()
        }
    }

    fun knowMe(id: Long) {
        if (id <= 0L || id == myId) {
            return
        }
        myId = id
        showSlackHalf()
    }

    fun refreshSlack() {
        viewModelScope.launch { loadSlack() }
    }

    fun onSlackDeskCounts(channelId: Long?) {
        if (channelId != null && channelId == mutableState.value.slack?.channelId) {
            haveSlackThreadsBeenRead = false
            refreshSlack()
        }
    }

    private suspend fun reloadRoute() {
        loadConversation()
        loadSlack()
    }

    private suspend fun loadSlack(beforeTs: String? = null) {
        val conversation = mutableState.value.conversation ?: return
        if (!VerbaDirectSlackRules.wantsSlack(conversation.isDirect, conversation.isSlackAttached, conversation.isOps)) {
            return
        }
        val knownBefore = slackOrders()
        val result = client.directSlackPage(ulid, beforeTs)
        if (result is GoodsOutResult.Loaded) {
            absorbSlack(result.value, isOlderPage = beforeTs != null, knownBefore)
        } else if (mutableState.value.isSlackSavedCopy) {
            onSavedSlackFailed(isRefused = result.isRefusal)
        }
    }

    private suspend fun onSavedSlackFailed(isRefused: Boolean) {
        if (!isRefused) {
            mutableState.update { it.copy(hasFailedToCatchUp = true) }
            return
        }
        slackMessages = emptyList()
        mutableState.update { state ->
            state.copy(
                messages = state.verbaMessages,
                isSlackSavedCopy = false,
                hasFailedToCatchUp = state.hasFailedToCatchUp && state.isSavedCopy,
            )
        }
    }

    private fun slackOrders(): Set<Long> = slackMessages.map(VerbaDirectSlackRules::orderOf).toSet()

    private suspend fun absorbSlack(page: VerbaDirectSlackPage, isOlderPage: Boolean, knownBefore: Set<Long> = slackOrders()) {
        val previous = mutableState.value.slack
        val isSavedCopy = mutableState.value.isSlackSavedCopy
        var isJoined = true
        slackMessages = if (isOlderPage) {
            VerbaDirectSlackRules.merge(slackMessages, page.messages)
        } else {
            val joined = VerbaSavedRules.joined(slackMessages, page.messages, isWholeChat = !page.hasMore, isSavedCopy, knownBefore, VerbaDirectSlackRules::orderOf)
            isJoined = joined.isJoined
            VerbaDirectSlackRules.merge(emptyList(), joined.messages)
        }
        mutableState.update { state ->
            state.copy(
                slack = VerbaDirectSlackRules.stateOf(page, previous?.takeIf { isJoined } ?: previous?.copy(hasOlder = false), isOlderPage),
                isSlackSavedCopy = false,
                hasFailedToCatchUp = state.hasFailedToCatchUp && state.isSavedCopy,
            )
        }
        showSlackHalf()
        val slack = mutableState.value.slack
        val channelId = slack?.channelId ?: return
        saved.keepSoon(VerbaSavedPlaces.desk(channelId), slackMessages, isWholeChat = !slack.hasOlder)
        if (isMarkingRead && !isOlderPage) {
            val isForThreads = mutableState.value.conversation?.isSlackAttached == true && !haveSlackThreadsBeenRead
            val readUpTo = if (isForThreads) VerbaDirectSlackRules.newestTs(slackMessages) else VerbaDirectSlackRules.newestUnreadTs(slack, slackMessages)
            readUpTo?.let { ts ->
                if (client.markSlackRead(channelId, ts) is GoodsOutResult.Loaded) {
                    haveSlackThreadsBeenRead = true
                    mutableState.update { state -> state.copy(slack = state.slack?.copy(lastReadTs = ts)) }
                }
            }
        }
    }

    private fun showSlackHalf() {
        val slackHalf = slackMessages.mapNotNull { VerbaDirectSlackRules.asMessage(it, ulid, myId) }
        mutableState.update { state ->
            state.copy(messages = VerbaDirectSlackRules.ordered(state.messages.filterNot { VerbaDirectSlackRules.isSlackHalf(it.id) } + slackHalf))
        }
    }

    private suspend fun sendRoute(parentId: Long?): VerbaSendRoute {
        if (parentId != null) {
            return VerbaSendRoute.Verba
        }
        if (mutableState.value.conversation == null) {
            loadConversation()
        }
        val conversation = mutableState.value.conversation ?: return VerbaSendRoute.Blocked(null)
        if (!VerbaDirectSlackRules.wantsSlack(conversation.isDirect, conversation.isSlackAttached, conversation.isOps)) {
            return VerbaSendRoute.Verba
        }
        if (mutableState.value.slack == null) {
            loadSlack()
        }
        if (mutableState.value.slack?.needsOpening == true) {
            when (val opened = client.openSlackDirect(ulid)) {
                is GoodsOutResult.Loaded -> absorbSlack(opened.value, isOlderPage = false)
                else -> {
                    noteRefusal(opened)
                    return VerbaSendRoute.Blocked((changeOutcomeOf(opened) as? VerbaChangeOutcome.Refused)?.reason)
                }
            }
        }
        if (mutableState.value.slack?.let { it.sendsToSlack && !it.canSend } == true) {
            loadSlack()
        }
        return VerbaDirectSlackRules.routeOf(mutableState.value.slack)
    }

    fun refreshNewest() {
        if (refreshJob?.isActive == true) {
            return
        }
        refreshJob = viewModelScope.launch {
            val knownBefore = mutableState.value.verbaMessages.map { it.id }.toSet()
            when (val result = client.messages(ulid, isMarkingRead)) {
                is GoodsOutResult.Loaded -> {
                    takeNewest(result.value, knownBefore)
                    keepUnread()
                }
                else -> onNewestFailed(result)
            }
            loadSlack()
        }
    }

    fun loadOlder() {
        val current = mutableState.value
        if (current.isLoadingOlder) {
            return
        }
        val oldestVerba = current.messages.firstOrNull { !VerbaDirectSlackRules.isSlackHalf(it.id) }
        if (VerbaDirectSlackRules.loadsSlackNext(current.slack, slackMessages, current.hasOlder && oldestVerba != null, oldestVerba?.createdAt)) {
            viewModelScope.launch {
                mutableState.update { it.copy(isLoadingOlder = true) }
                loadSlack(beforeTs = VerbaDirectSlackRules.oldestTs(slackMessages))
                mutableState.update { it.copy(isLoadingOlder = false) }
            }
            return
        }
        val oldestId = oldestVerba?.id ?: return
        if (!current.hasOlder || current.isSavedCopy) {
            return
        }
        viewModelScope.launch {
            mutableState.update { it.copy(isLoadingOlder = true) }
            when (val result = client.messages(ulid, isMarkingRead, beforeId = oldestId)) {
                is GoodsOutResult.Loaded -> {
                    absorb(result.value) { it.copy(hasOlder = result.value.size >= PAGE_SIZE, isLoadingOlder = false) }
                    keepUnread()
                }
                else -> mutableState.update { it.copy(isLoadingOlder = false) }
            }
        }
    }

    fun onDraft(text: String) {
        box.change { it.typed(text) }
        val moment = now()
        if (text.isNotBlank() && moment - lastTypingSentAt > TYPING_EVERY_MILLIS) {
            lastTypingSentAt = moment
            viewModelScope.launch { client.typing(ulid) }
        }
    }

    fun startReply(message: VerbaMessage) {
        box.change { it.copy(replyTo = message) }
        box.change { it.attaching(emptyList(), mutableState.value.fileRules(it)) }
    }

    fun cancelReply() {
        box.change { it.copy(replyTo = null) }
    }

    fun addAttachments(files: List<VerbaAttachmentDraft>, isSendingAtOnce: Boolean = false) {
        box.change { it.attaching(files, mutableState.value.fileRules(it)) }
        val draft = box.state.value
        val chat = mutableState.value
        if (isSendingAtOnce && files.isNotEmpty() && draft.attachments.isNotEmpty() && chat.conversation != null && chat.staysInVerba(draft)) {
            send()
            box.change { it.copy(fitted = draft.fitted) }
        }
    }

    fun toggleTranslation(messageId: Long) {
        mutableState.update {
            it.copy(flippedTranslationIds = if (messageId in it.flippedTranslationIds) it.flippedTranslationIds - messageId else it.flippedTranslationIds + messageId)
        }
    }

    fun send(isNotifyingEveryone: Boolean = false) = box.send(mutableState.value.textLimit(box.state.value), isNotifyingEveryone, ::deliver)

    fun sendGif(url: String) = box.sendGif(url, ::deliver)

    fun sendVoice(voice: VerbaUpload, seconds: Double, label: String) = box.sendVoice(voice, seconds, label, ::deliver)

    fun retry(parcel: VerbaParcel) = box.post(parcel, ::deliver)

    fun polish(isSendingAfter: Boolean, onOutcome: (VerbaPolishOutcome) -> Unit) = box.polish(client, onOutcome, sendAfter = if (isSendingAfter) ({ send() }) else null)

    private suspend fun deliver(parcel: VerbaParcel): VerbaDelivery = when (val route = sendRoute(parcel.parentId)) {
        is VerbaSendRoute.Blocked -> VerbaDelivery.Refused(route.reason)
        is VerbaSendRoute.Slack -> deliverToSlack(route.channelId, parcel)
        VerbaSendRoute.Verba -> deliverToVerba(parcel)
    }

    private suspend fun deliverToSlack(channelId: Long, parcel: VerbaParcel): VerbaDelivery {
        val limits = mutableState.value.slack?.limits ?: VerbaSlackLimits()
        limits.objectionTo(parcel)?.let { return it }
        val result = client.sendToSlack(channelId, threadTs = null, parcel, limits, box::showProgress)
        if (result is GoodsOutResult.Loaded) {
            shownDeliveries += 1
            viewModelScope.launch { loadSlack() }
        }
        return watched(result)
    }

    private suspend fun deliverToVerba(parcel: VerbaParcel): VerbaDelivery {
        val fitted = VerbaFileRules.Verba.fit(parcel.attachments)
        if (!fitted.isComplete) {
            return VerbaDelivery.DoesNotFit(fitted)
        }
        val outgoing = VerbaOutgoing(
            idempotencyKey = parcel.key,
            body = parcel.text.ifEmpty { null },
            parentId = parcel.parentId,
            attachments = parcel.attachments.map { it.upload },
            voice = parcel.voice,
            voiceSeconds = parcel.voiceSeconds,
        )
        val result = client.sendMessage(ulid, outgoing, box::showProgress)
        if (result is GoodsOutResult.Loaded) {
            shownDeliveries += 1
            absorb(listOf(result.value))
        }
        if (result is GoodsOutResult.ServerError && result.statusCode == HTTP_TOO_LARGE && parcel.attachments.isNotEmpty()) {
            val largest = parcel.attachments.maxBy { it.upload.sizeBytes ?: 0L }.upload
            return VerbaDelivery.DoesNotFit(fitted.copy(tooBig = VerbaTooBig(largest.name, largest.maxBytes)))
        }
        if (VerbaDirectSlackRules.hasRouteMoved(result, parcel.parentId)) {
            reloadRoute()
        }
        return watched(result)
    }

    private fun watched(result: GoodsOutResult<*>): VerbaDelivery {
        if (result is GoodsOutResult.SessionExpired) {
            mutableState.update { it.copy(isSessionExpired = true) }
        }
        noteRefusal(result)
        return VerbaDelivery.of(result)
    }

    private fun noteRefusal(result: GoodsOutResult<*>) {
        if (result is GoodsOutResult.Forbidden) {
            refusals.trySend(Unit)
        }
    }

    fun react(message: VerbaMessage, emoji: String, myId: Long) {
        val reactions = message.reactionsByEmoji
        val mine = reactions[emoji].orEmpty().contains(myId)
        val optimistic = reactions.toMutableMap().apply {
            val people = get(emoji).orEmpty()
            val next = if (mine) people - myId else people + myId
            if (next.isEmpty()) remove(emoji) else put(emoji, next)
        }
        replaceMessage(message.copy(reactions = reactionsJson(optimistic)))
        viewModelScope.launch {
            if (client.react(message.id, emoji) !is GoodsOutResult.Loaded) {
                replaceMessage(message)
            }
        }
    }

    fun forward(message: VerbaMessage, conversationUlid: String, keys: VerbaForwardKeys, onDone: (VerbaChangeOutcome) -> Unit) {
        val key = keys.keyFor(conversationUlid)
        drafts.work.launch {
            val result = client.forward(message.id, conversationUlid, key)
            keys.settle(conversationUlid, result)
            onDone(changeOutcomeOf(result))
        }
    }

    fun canForwardSlackHalf(message: VerbaMessage): Boolean =
        mutableState.value.slack?.channelId != null && slackMessageOf(message)?.let(VerbaSlackRules::canForward) == true

    fun forwardSlackHalf(message: VerbaMessage, conversationUlid: String, keys: VerbaForwardKeys, onDone: (VerbaChangeOutcome) -> Unit) {
        val slackMessage = slackMessageOf(message)
        val channelId = mutableState.value.slack?.channelId
        if (slackMessage == null || channelId == null) {
            onDone(VerbaChangeOutcome.Refused(null))
            return
        }
        val key = keys.keyFor(conversationUlid)
        drafts.work.launch {
            val result = client.forwardSlack(channelId, slackMessage.ts, conversationUlid, key)
            keys.settle(conversationUlid, result)
            if (result is GoodsOutResult.Loaded && conversationUlid == ulid) {
                result.value.addedMessage?.let { absorb(listOf(it)) }
            }
            onDone(changeOutcomeOf(result))
        }
    }

    private fun slackMessageOf(message: VerbaMessage): VerbaSlackMessage? =
        VerbaDirectSlackRules.slackIdOf(message.id)?.let { slackId -> slackMessages.firstOrNull { it.id == slackId } }

    fun edit(message: VerbaMessage, body: String, onDone: (VerbaChangeOutcome) -> Unit) {
        val text = body.trim()
        if (text.isEmpty()) {
            onDone(VerbaChangeOutcome.Refused(null))
            return
        }
        viewModelScope.launch {
            val result = client.editMessage(message.id, text)
            if (result is GoodsOutResult.Loaded) {
                replaceMessage(result.value)
            }
            if (result is GoodsOutResult.SessionExpired) {
                mutableState.update { it.copy(isSessionExpired = true) }
            }
            onDone(changeOutcomeOf(result, field = "body"))
        }
    }

    fun delete(message: VerbaMessage, onDone: (VerbaChangeOutcome) -> Unit) {
        viewModelScope.launch {
            val result = client.deleteMessage(message.id)
            if (result is GoodsOutResult.Loaded) {
                forget(message.id)
            }
            if (result is GoodsOutResult.SessionExpired) {
                mutableState.update { it.copy(isSessionExpired = true) }
            }
            onDone(changeOutcomeOf(result, field = "message"))
        }
    }

    fun togglePin(message: VerbaMessage, onDone: (VerbaChangeOutcome) -> Unit) {
        val isPinned = !message.isPinned
        replaceMessage(message.copy(isPinned = isPinned))
        viewModelScope.launch {
            val result = client.pinMessage(message.id, isPinned)
            if (result is GoodsOutResult.Loaded) {
                mutableState.update { state ->
                    state.copy(
                        conversation = state.conversation?.copy(pinnedCount = result.value.pinnedCount),
                        pinned = state.pinned?.let { list -> if (isPinned) listOf(message.copy(isPinned = true)) + list.filterNot { it.id == message.id } else list.filterNot { it.id == message.id } },
                    )
                }
            } else {
                replaceMessage(message)
            }
            onDone(changeOutcomeOf(result))
        }
    }

    fun changeAlert(message: VerbaMessage, isResolving: Boolean, myName: String, onDone: (VerbaChangeOutcome) -> Unit) {
        val alert = message.alert ?: return
        if (alert.isResolved || alert.id in mutableState.value.busyAlertIds) {
            return
        }
        val at = java.time.Instant.ofEpochMilli(now()).toString()
        val hoped = if (isResolving) {
            alert.copy(status = VerbaAlert.RESOLVED, resolvedBy = myName, resolvedAt = at)
        } else {
            alert.copy(status = VerbaAlert.ACKNOWLEDGED, acknowledgedBy = myName, acknowledgedAt = at)
        }
        mutableState.update { it.copy(busyAlertIds = it.busyAlertIds + alert.id) }
        replaceAlert(message.id, hoped)
        viewModelScope.launch {
            val result = if (isResolving) client.resolveAlert(alert.id) else client.acknowledgeAlert(alert.id)
            replaceAlert(message.id, (result as? GoodsOutResult.Loaded)?.value ?: alert)
            mutableState.update { it.copy(busyAlertIds = it.busyAlertIds - alert.id, isSessionExpired = it.isSessionExpired || result is GoodsOutResult.SessionExpired) }
            onDone(changeOutcomeOf(result))
        }
    }

    fun decideApproval(message: VerbaMessage, isApproved: Boolean, onDone: (VerbaChangeOutcome) -> Unit) {
        val approval = message.approval ?: return
        if (!approval.isPending || message.id in mutableState.value.busyAikuMessageIds) {
            return
        }
        mutableState.update { it.copy(busyAikuMessageIds = it.busyAikuMessageIds + message.id) }
        replaceInMessage(message.id) { it.copy(approval = VerbaAikuNotes.decided(approval, isApproved)) }
        viewModelScope.launch {
            val result = client.decideApproval(approval.ulid, isApproved)
            val decided = (result as? GoodsOutResult.Loaded)?.let { approval.copy(status = it.value, details = null) } ?: approval
            replaceInMessage(message.id) { it.copy(approval = decided) }
            mutableState.update { it.copy(busyAikuMessageIds = it.busyAikuMessageIds - message.id, isSessionExpired = it.isSessionExpired || result is GoodsOutResult.SessionExpired) }
            onDone(changeOutcomeOf(result))
        }
    }

    fun shareAnswer(message: VerbaMessage, onDone: (VerbaChangeOutcome) -> Unit) {
        val assistant = message.assistant ?: return
        val questionUlid = assistant.share?.takeIf { it.isNotBlank() } ?: return
        if (message.id in mutableState.value.busyAikuMessageIds) {
            return
        }
        mutableState.update { it.copy(busyAikuMessageIds = it.busyAikuMessageIds + message.id) }
        replaceInMessage(message.id) { it.copy(assistant = assistant.copy(share = null)) }
        viewModelScope.launch {
            val result = client.shareAnswer(questionUlid)
            val isShared = (result as? GoodsOutResult.Loaded)?.value == true
            if (!isShared) {
                replaceInMessage(message.id) { it.copy(assistant = assistant) }
            }
            mutableState.update { it.copy(busyAikuMessageIds = it.busyAikuMessageIds - message.id, isSessionExpired = it.isSessionExpired || result is GoodsOutResult.SessionExpired) }
            if (isShared) {
                refreshNewest()
            }
            onDone(if (isShared) VerbaChangeOutcome.Done else VerbaChangeOutcome.Refused(null))
        }
    }

    private fun replaceInMessage(messageId: Long, change: (VerbaMessage) -> VerbaMessage) {
        mutableState.update { state -> state.copy(messages = state.messages.map { if (it.id == messageId) change(it) else it }) }
    }

    private fun replaceAlert(messageId: Long, alert: VerbaAlert) {
        mutableState.update { state -> state.copy(messages = state.messages.map { if (it.id == messageId) it.copy(alert = alert) else it }) }
    }

    fun loadPins() {
        viewModelScope.launch {
            when (val result = client.pins(ulid)) {
                is GoodsOutResult.Loaded -> mutableState.update { state -> state.copy(pinned = result.value.map { it.copy(isPinned = true) }, hasPinnedProblem = false) }
                else -> mutableState.update { it.copy(hasPinnedProblem = true, isSessionExpired = result is GoodsOutResult.SessionExpired) }
            }
        }
    }

    fun schedule(moment: java.time.ZonedDateTime, isNotifyingEveryone: Boolean = false, onDone: (VerbaChangeOutcome) -> Unit) = box.schedule(moment, isNotifyingEveryone, onDone) { parcel ->
        val sendAt = VerbaSchedule.wireOf(moment, scheduledBook.accountZone)
        when (val route = sendRoute(parcel.parentId)) {
            is VerbaSendRoute.Blocked -> VerbaDelivery.Refused(route.reason)
            is VerbaSendRoute.Slack -> (mutableState.value.slack?.limits ?: VerbaSlackLimits()).objectionTo(parcel)
                ?: watched(scheduleInSlack(client, route.channelId, threadTs = null, parcel, sendAt, scheduledBook::added))
            VerbaSendRoute.Verba -> {
                val result = client.schedule(VerbaSchedulePlace.Conversation(ulid), parcel.text, sendAt, parcel.key, parcel.parentId)
                if (result is GoodsOutResult.Loaded) {
                    scheduledBook.added(result.value)
                }
                if (VerbaDirectSlackRules.hasRouteMoved(result, parcel.parentId)) {
                    reloadRoute()
                }
                watched(result)
            }
        }
    }

    fun onLiveEvent(event: LiveEvent, myId: Long) {
        val payload = runCatching { VerbaJson.json.parseToJsonElement(event.data) as? JsonObject }.getOrNull() ?: return
        val conversationUlid = (payload["conversation_ulid"])?.jsonPrimitive?.content
        if (conversationUlid != ulid) {
            return
        }
        when (event.event) {
            LIVE_STAFF_TYPING -> {
                val userId = payload["user_id"]?.jsonPrimitive?.longOrNull ?: return
                if (userId == myId) {
                    return
                }
                val name = payload["user_name"]?.jsonPrimitive?.content.orEmpty()
                mutableState.update { state ->
                    state.copy(typists = state.typists.filterNot { it.userId == userId } + VerbaTypist(userId, name, now() + TYPING_SHOWN_MILLIS))
                }
                viewModelScope.launch {
                    delay(TYPING_SHOWN_MILLIS)
                    mutableState.update { state -> state.copy(typists = state.typists.filter { it.untilMillis > now() }) }
                }
            }
            LIVE_STAFF_READ, LIVE_STAFF_DELIVERED -> viewModelScope.launch { loadConversation() }
            LIVE_STAFF_DELETED -> {
                val id = payload["id"]?.jsonPrimitive?.longOrNull ?: return
                forget(id)
            }
            LiveEventNames.STAFF_MESSAGE, LIVE_STAFF_REACTION, LIVE_STAFF_TRANSLATED, LIVE_STAFF_UPDATED -> {
                val message = runCatching { VerbaJson.json.decodeFromJsonElement(VerbaMessage.serializer(), payload) }.getOrNull()
                if (message == null) {
                    refreshNewest()
                    return
                }
                absorb(listOf(message)) { state -> state.copy(typists = state.typists.filterNot { it.userId == message.userId }) }
                if (event.event == LiveEventNames.STAFF_MESSAGE && message.userId != myId && isMarkingRead && !mutableState.value.isSavedCopy) {
                    viewModelScope.launch { client.markRead(ulid) }
                }
            }
        }
    }

    fun markUnreadFrom(message: VerbaMessage, onDone: (GoodsOutResult<VerbaMarkedUnread>) -> Unit) {
        viewModelScope.launch {
            val result = client.markUnread(ulid, message.id)
            if (result is GoodsOutResult.Loaded) {
                keptUnreadFrom = message.id
            }
            onDone(result)
        }
    }

    fun releaseKeptUnread() {
        keptUnreadFrom = null
    }

    private suspend fun keepUnread() {
        keptUnreadFrom?.let { messageId -> client.markUnread(ulid, messageId) }
    }

    private suspend fun loadConversation() {
        val result = client.conversations()
        if (result is GoodsOutResult.Loaded) {
            result.value.data.firstOrNull { it.ulid == ulid }?.let { conversation -> mutableState.update { it.copy(conversation = conversation) } }
        }
    }

    private fun forget(messageId: Long) {
        deletedIds += messageId
        saved.removeMessage(ulid, messageId)
        mutableState.update { state -> state.copy(messages = withoutMessage(state.messages, messageId)) }
        box.change { draft -> draft.copy(replyTo = draft.replyTo?.takeUnless { it.id == messageId }) }
    }

    private fun replaceMessage(message: VerbaMessage) {
        mutableState.update { state ->
            state.copy(
                messages = state.messages.map { if (it.id == message.id) message else it },
                earlierVersions = VerbaEditedVersions.track(state.messages, listOf(message), state.earlierVersions),
                pinned = state.pinned?.map { if (it.id == message.id) message else it },
            )
        }
    }

    private fun absorb(incoming: List<VerbaMessage>, change: (VerbaChatUiState) -> VerbaChatUiState = { it }) {
        val kept = incoming.filterNot { it.id in deletedIds }
        mutableState.update { change(it.absorbing(kept)) }
        loadRecords(kept)
    }

    private fun loadRecords(messages: List<VerbaMessage>) =
        records.load(messages.filterNot { VerbaDirectSlackRules.isSlackHalf(it.id) }.map { it.id to it.body })

    companion object {
        const val PAGE_SIZE = 50
        const val HTTP_TOO_LARGE = 413
        const val TYPING_EVERY_MILLIS = 4_000L
        const val TYPING_SHOWN_MILLIS = 6_000L

        fun merge(current: List<VerbaMessage>, incoming: List<VerbaMessage>): List<VerbaMessage> =
            VerbaDirectSlackRules.ordered((current.associateBy { it.id } + incoming.associateBy { it.id }).values.toList())

        fun changeOutcomeOf(result: GoodsOutResult<*>, field: String): VerbaChangeOutcome = when (result) {
            is GoodsOutResult.Loaded -> VerbaChangeOutcome.Done
            is GoodsOutResult.Invalid -> VerbaChangeOutcome.Refused(result.errors[field]?.firstOrNull() ?: result.message.ifBlank { null })
            else -> VerbaChangeOutcome.Refused(null)
        }

        fun changeOutcomeOf(result: GoodsOutResult<*>): VerbaChangeOutcome = when (result) {
            is GoodsOutResult.Loaded -> VerbaChangeOutcome.Done
            is GoodsOutResult.Invalid -> VerbaChangeOutcome.Refused(result.errors.values.flatten().firstOrNull() ?: result.message.ifBlank { null })
            is GoodsOutResult.Forbidden -> VerbaChangeOutcome.Refused(result.message.ifBlank { null })
            else -> VerbaChangeOutcome.Refused(null)
        }

        fun withoutMessage(messages: List<VerbaMessage>, id: Long): List<VerbaMessage> =
            messages.filterNot { it.id == id }.map { if (it.replyTo?.id == id) it.copy(replyTo = null) else it }

        fun reactionsJson(reactions: Map<String, List<Long>>): JsonObject = JsonObject(
            reactions.mapValues { (_, people) -> kotlinx.serialization.json.JsonArray(people.map { kotlinx.serialization.json.JsonPrimitive(it) }) },
        )
    }
}

sealed interface VerbaPolishOutcome {
    data object Done : VerbaPolishOutcome
    data object Kept : VerbaPolishOutcome
    data class Failed(val reason: String?) : VerbaPolishOutcome
}

sealed interface VerbaChangeOutcome {
    data object Done : VerbaChangeOutcome
    data class Refused(val reason: String?) : VerbaChangeOutcome
}
