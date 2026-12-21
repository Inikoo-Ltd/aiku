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
import io.aiku.droid.data.api.sendSlackFiles
import io.aiku.droid.data.api.sendSlackMessage
import io.aiku.droid.data.api.transcribeVoice
import io.aiku.droid.data.api.VerbaSchedulePlace
import io.aiku.droid.data.api.VerbaUpload
import io.aiku.droid.data.api.VerbaAlert
import io.aiku.droid.data.api.acknowledgeAlert
import io.aiku.droid.data.api.decideApproval
import io.aiku.droid.data.api.shareAnswer
import io.aiku.droid.data.api.pinMessage
import io.aiku.droid.data.api.resolveAlert
import io.aiku.droid.data.api.pins
import io.aiku.droid.data.api.polish
import io.aiku.droid.data.api.schedule
import io.aiku.droid.data.api.conversations
import io.aiku.droid.data.api.deleteMessage
import io.aiku.droid.data.api.editMessage
import io.aiku.droid.data.api.forward
import io.aiku.droid.data.api.markRead
import io.aiku.droid.data.api.markUnread
import io.aiku.droid.data.api.VerbaMarkedUnread
import io.aiku.droid.data.api.messages
import io.aiku.droid.data.api.react
import io.aiku.droid.data.api.sendMessage
import io.aiku.droid.data.api.typing
import io.aiku.droid.data.live.LiveEvent
import io.aiku.droid.data.live.LiveEventNames
import io.aiku.droid.ui.goodsout.GoodsOutProblem
import io.aiku.droid.ui.goodsout.problem
import kotlinx.coroutines.Job
import kotlinx.coroutines.delay
import kotlinx.coroutines.flow.MutableStateFlow
import kotlinx.coroutines.flow.StateFlow
import kotlinx.coroutines.flow.asStateFlow
import kotlinx.coroutines.flow.update
import kotlinx.coroutines.launch
import kotlinx.serialization.json.JsonObject
import kotlinx.serialization.json.jsonPrimitive
import kotlinx.serialization.json.longOrNull

data class VerbaAttachmentDraft(val key: String, val upload: VerbaUpload, val isImage: Boolean)

data class VerbaTypist(val userId: Long, val name: String, val untilMillis: Long)

data class VerbaChatUiState(
    val conversation: VerbaConversation? = null,
    val messages: List<VerbaMessage> = emptyList(),
    val hasOlder: Boolean = false,
    val isLoading: Boolean = true,
    val isLoadingOlder: Boolean = false,
    val problem: GoodsOutProblem? = null,
    val draft: String = "",
    val replyTo: VerbaMessage? = null,
    val attachments: List<VerbaAttachmentDraft> = emptyList(),
    val isSending: Boolean = false,
    val sendProblem: String? = null,
    val tooBig: VerbaUpload? = null,
    val typists: List<VerbaTypist> = emptyList(),
    val isSessionExpired: Boolean = false,
    val flippedTranslationIds: Set<Long> = emptySet(),
    val earlierVersions: Map<Long, List<String>> = emptyMap(),
    val isPolishing: Boolean = false,
    val pinned: List<VerbaMessage>? = null,
    val hasPinnedProblem: Boolean = false,
    val busyAlertIds: Set<Long> = emptySet(),
    val busyAikuMessageIds: Set<Long> = emptySet(),
    val slack: VerbaDirectSlack? = null,
    val sendProgress: Float? = null,
) {

    fun isShowingTranslation(messageId: Long, isAutoTranslate: Boolean): Boolean = (messageId in flippedTranslationIds) != isAutoTranslate

    fun absorbing(incoming: List<VerbaMessage>): VerbaChatUiState =
        copy(messages = VerbaChatViewModel.merge(messages, incoming), earlierVersions = VerbaEditedVersions.track(messages, incoming, earlierVersions))

    val pinnedShown: List<VerbaMessage>
        get() {
            val loaded = messages.associateBy { it.id }
            val fromServer = pinned.orEmpty().map { loaded[it.id] ?: it }
            val pinnedHere = messages.filter { message -> message.isPinned && fromServer.none { it.id == message.id } }
            return (fromServer + pinnedHere).filter { it.isPinned }
        }

    val textLimit: VerbaTextLimit get() = if (slack?.sendsToSlack == true && replyTo == null) VerbaTextLimit.Slack else VerbaTextLimit.Verba

    val canSend: Boolean get() = !isSending && (draft.isNotBlank() || attachments.isNotEmpty())
}

class VerbaChatViewModel(
    private val client: VerbaClient,
    val ulid: String,
    private val now: () -> Long = { System.currentTimeMillis() },
) : ViewModel() {

    private val mutableState = MutableStateFlow(VerbaChatUiState())
    private val deletedIds = mutableSetOf<Long>()
    val state: StateFlow<VerbaChatUiState> = mutableState.asStateFlow()
    val records = VerbaRecordLoader(client, VerbaRecordSource.VERBA, viewModelScope)
    val scheduledBook = VerbaScheduledBook(client, viewModelScope)

    private var lastTypingSentAt = 0L
    private var refreshJob: Job? = null
    private var keptUnreadFrom: Long? = null
    private var slackMessages: List<VerbaSlackMessage> = emptyList()
    private var myId = 0L

    init {
        load()
    }

    fun load() {
        viewModelScope.launch {
            mutableState.update { it.copy(isLoading = true, problem = null) }
            loadConversation()
            when (val result = client.messages(ulid)) {
                is GoodsOutResult.Loaded -> {
                    absorb(result.value) { it.copy(hasOlder = result.value.size >= PAGE_SIZE, isLoading = false) }
                    keepUnread()
                }
                else -> mutableState.update { it.copy(isLoading = false, problem = result.problem(), isSessionExpired = result is GoodsOutResult.SessionExpired) }
            }
            loadSlack()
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

    private suspend fun loadSlack(beforeTs: String? = null) {
        val conversation = mutableState.value.conversation ?: return
        if (!VerbaDirectSlackRules.wantsSlack(conversation.isDirect, conversation.isSlackAttached, conversation.isOps)) {
            return
        }
        val result = client.directSlackPage(ulid, beforeTs)
        if (result is GoodsOutResult.Loaded) {
            absorbSlack(result.value, isOlderPage = beforeTs != null)
        }
    }

    private suspend fun absorbSlack(page: VerbaDirectSlackPage, isOlderPage: Boolean) {
        slackMessages = VerbaDirectSlackRules.merge(slackMessages, page.messages)
        mutableState.update { it.copy(slack = VerbaDirectSlackRules.stateOf(page, it.slack, isOlderPage)) }
        showSlackHalf()
        val slack = mutableState.value.slack
        val channelId = slack?.channelId ?: return
        if (keptUnreadFrom == null && !isOlderPage) {
            VerbaDirectSlackRules.newestUnreadTs(slack, slackMessages)?.let { ts ->
                if (client.markSlackRead(channelId, ts) is GoodsOutResult.Loaded) {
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
                else -> return VerbaSendRoute.Blocked((changeOutcomeOf(opened) as? VerbaChangeOutcome.Refused)?.reason)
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
            when (val result = client.messages(ulid)) {
                is GoodsOutResult.Loaded -> {
                    absorb(result.value) { it.copy(problem = null) }
                    keepUnread()
                }
                else -> Unit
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
        if (!current.hasOlder) {
            return
        }
        viewModelScope.launch {
            mutableState.update { it.copy(isLoadingOlder = true) }
            when (val result = client.messages(ulid, beforeId = oldestId)) {
                is GoodsOutResult.Loaded -> {
                    absorb(result.value) { it.copy(hasOlder = result.value.size >= PAGE_SIZE, isLoadingOlder = false) }
                    keepUnread()
                }
                else -> mutableState.update { it.copy(isLoadingOlder = false) }
            }
        }
    }

    fun onDraft(text: String) {
        mutableState.update { it.copy(draft = text, sendProblem = null) }
        val moment = now()
        if (text.isNotBlank() && moment - lastTypingSentAt > TYPING_EVERY_MILLIS) {
            lastTypingSentAt = moment
            viewModelScope.launch { client.typing(ulid) }
        }
    }

    fun startReply(message: VerbaMessage) {
        mutableState.update { it.copy(replyTo = message) }
    }

    fun cancelReply() {
        mutableState.update { it.copy(replyTo = null) }
    }

    fun addAttachments(files: List<VerbaAttachmentDraft>) {
        val (tooBig, fitting) = files.partition { file -> file.upload.isTooBig }
        mutableState.update {
            it.copy(
                attachments = (it.attachments + fitting).distinctBy { file -> file.key }.take(MAX_ATTACHMENTS),
                tooBig = tooBig.firstOrNull()?.upload,
                sendProblem = null,
            )
        }
    }

    fun removeAttachment(key: String) {
        mutableState.update { it.copy(attachments = it.attachments.filterNot { file -> file.key == key }) }
    }

    fun toggleTranslation(messageId: Long) {
        mutableState.update {
            it.copy(flippedTranslationIds = if (messageId in it.flippedTranslationIds) it.flippedTranslationIds - messageId else it.flippedTranslationIds + messageId)
        }
    }

    fun send(text: String? = null) {
        val current = mutableState.value
        val body = (text ?: current.draft).trim()
        if (current.isSending || current.textLimit.isTooLong(body) || (body.isEmpty() && current.attachments.isEmpty())) {
            return
        }
        sendOutgoing(VerbaOutgoing(body = body.ifEmpty { null }, parentId = current.replyTo?.id, attachments = current.attachments.map { it.upload }), clearsDraft = text == null)
    }

    fun sendVoice(voice: VerbaUpload, seconds: Double) {
        sendOutgoing(VerbaOutgoing(voice = voice, voiceSeconds = seconds, parentId = mutableState.value.replyTo?.id), clearsDraft = false)
    }

    private fun sendOutgoing(outgoing: VerbaOutgoing, clearsDraft: Boolean) {
        mutableState.update { it.copy(isSending = true, sendProblem = null, tooBig = null, sendProgress = null) }
        viewModelScope.launch {
            when (val route = sendRoute(outgoing.parentId)) {
                is VerbaSendRoute.Slack -> {
                    sendThroughSlack(route.channelId, outgoing, clearsDraft)
                    return@launch
                }
                is VerbaSendRoute.Blocked -> {
                    mutableState.update { it.copy(isSending = false, sendProblem = route.reason.orEmpty()) }
                    return@launch
                }
                VerbaSendRoute.Verba -> Unit
            }
            val result = client.sendMessage(ulid, outgoing) { fraction -> mutableState.update { it.copy(sendProgress = fraction) } }
            mutableState.update { it.copy(sendProgress = null) }
            when (result) {
                is GoodsOutResult.Loaded -> absorb(listOf(result.value)) {
                    it.copy(
                        isSending = false,
                        draft = if (clearsDraft) "" else it.draft,
                        attachments = if (outgoing.attachments.isNotEmpty()) emptyList() else it.attachments,
                        replyTo = null,
                    )
                }
                is GoodsOutResult.Invalid -> mutableState.update { it.copy(isSending = false, sendProblem = result.message) }
                is GoodsOutResult.Forbidden -> mutableState.update { it.copy(isSending = false, sendProblem = result.message) }
                else -> if (result is GoodsOutResult.ServerError && result.statusCode == HTTP_TOO_LARGE && outgoing.attachments.isNotEmpty()) {
                    mutableState.update { it.copy(isSending = false, tooBig = outgoing.attachments.maxBy { file -> file.sizeBytes ?: 0L }) }
                } else {
                    mutableState.update { it.copy(isSending = false, sendProblem = "", isSessionExpired = result is GoodsOutResult.SessionExpired) }
                }
            }
        }
    }

    private suspend fun sendThroughSlack(channelId: Long, outgoing: VerbaOutgoing, clearsDraft: Boolean) {
        val slack = mutableState.value.slack
        val onProgress: (Float) -> Unit = { fraction -> mutableState.update { it.copy(sendProgress = fraction) } }
        val result = when {
            outgoing.voice != null -> {
                val voice = VerbaSlackRules.voiceNoteOf(outgoing.voice, java.time.LocalDateTime.now())
                val transcript = (client.transcribeVoice(voice) as? GoodsOutResult.Loaded)?.value.orEmpty()
                client.sendSlackFiles(channelId, listOf(voice), transcript)
            }
            outgoing.attachments.isNotEmpty() -> client.sendSlackFiles(
                channelId,
                outgoing.attachments,
                outgoing.body,
                largeAbove = VerbaSlackRules.largeAbove(slack?.maxFileBytes, slack?.maxLargeFileBytes),
                onProgress = onProgress,
            )
            else -> client.sendSlackMessage(channelId, outgoing.body.orEmpty())
        }
        if (result is GoodsOutResult.Loaded) {
            mutableState.update {
                it.copy(
                    isSending = false,
                    sendProgress = null,
                    draft = if (clearsDraft) "" else it.draft,
                    attachments = if (outgoing.attachments.isNotEmpty()) emptyList() else it.attachments,
                    replyTo = null,
                )
            }
            loadSlack()
        } else {
            val reason = (changeOutcomeOf(result) as? VerbaChangeOutcome.Refused)?.reason.orEmpty()
            mutableState.update { it.copy(isSending = false, sendProgress = null, sendProblem = reason, isSessionExpired = result is GoodsOutResult.SessionExpired) }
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

    fun forward(message: VerbaMessage, conversationUlid: String, onDone: (Boolean) -> Unit) {
        viewModelScope.launch { onDone(client.forward(message.id, conversationUlid) is GoodsOutResult.Loaded) }
    }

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
                deletedIds += message.id
                mutableState.update { state -> state.copy(messages = withoutMessage(state.messages, message.id), replyTo = state.replyTo?.takeUnless { it.id == message.id }) }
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
                else -> onOutcome(VerbaPolishOutcome.Failed((changeOutcomeOf(result) as? VerbaChangeOutcome.Refused)?.reason))
            }
        }
    }

    fun schedule(moment: java.time.ZonedDateTime, onDone: (VerbaChangeOutcome) -> Unit) {
        val current = mutableState.value
        val text = current.draft.trim()
        if (text.isEmpty()) {
            onDone(VerbaChangeOutcome.Refused(null))
            return
        }
        viewModelScope.launch {
            val place = when (val route = sendRoute(current.replyTo?.id)) {
                is VerbaSendRoute.Slack -> VerbaSchedulePlace.Slack(route.channelId)
                is VerbaSendRoute.Blocked -> {
                    onDone(VerbaChangeOutcome.Refused(route.reason))
                    return@launch
                }
                VerbaSendRoute.Verba -> VerbaSchedulePlace.Conversation(ulid)
            }
            val result = client.schedule(place, text, VerbaSchedule.wireOf(moment, scheduledBook.accountZone), current.replyTo?.id)
            if (result is GoodsOutResult.Loaded) {
                scheduledBook.added(result.value)
                mutableState.update { state -> if (state.draft.trim() == text) state.copy(draft = "", replyTo = null) else state }
            }
            onDone(changeOutcomeOf(result))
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
                deletedIds += id
                mutableState.update { state -> state.copy(messages = withoutMessage(state.messages, id), replyTo = state.replyTo?.takeUnless { it.id == id }) }
            }
            LiveEventNames.STAFF_MESSAGE, LIVE_STAFF_REACTION, LIVE_STAFF_TRANSLATED, LIVE_STAFF_UPDATED -> {
                val message = runCatching { VerbaJson.json.decodeFromJsonElement(VerbaMessage.serializer(), payload) }.getOrNull()
                if (message == null) {
                    refreshNewest()
                    return
                }
                absorb(listOf(message)) { state -> state.copy(typists = state.typists.filterNot { it.userId == message.userId }) }
                if (event.event == LiveEventNames.STAFF_MESSAGE && message.userId != myId && keptUnreadFrom == null) {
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
        records.load(kept.filterNot { VerbaDirectSlackRules.isSlackHalf(it.id) }.map { it.id to it.body })
    }

    companion object {
        const val PAGE_SIZE = 50
        const val MAX_ATTACHMENTS = 5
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
